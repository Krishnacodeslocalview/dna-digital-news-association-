<?php

declare(strict_types=1);

use App\Models\News;
use App\Models\NewsCategory;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

function inspectDna(Connection $connection): array
{
    $schema = $connection->getSchemaBuilder();
    $tables = $connection->select(
        'SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_COLLATION AS collation
         FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = ? ORDER BY TABLE_NAME',
        ['BASE TABLE']
    );
    $result = ['tables' => $tables, 'schema' => [], 'counts' => []];
    $known = array_intersect(array_column($tables, 'name'), [
        'users', 'admin_profiles', 'news', 'news_categories', 'news_translations',
        'news_translation_reviews', 'dna_page_translations', 'dna_contact_messages', 'migrations',
    ]);
    $columns = [];
    foreach ($known as $table) {
        $metadata = $connection->select(
            'SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable, EXTRA AS extra
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$table]
        );
        $columns[$table] = array_column($metadata, 'name');
        $result['schema'][$table] = [
            'columns' => $metadata,
            'indexes' => $schema->getIndexes($table),
            'foreign_keys' => $schema->getForeignKeys($table),
        ];
        if ($table !== 'migrations') $result['counts'][$table] = $connection->table($table)->count();
    }

    $has = static fn (string $table, array $required): bool => isset($columns[$table]) && !array_diff($required, $columns[$table]);
    $expected = array_map(fn ($path) => basename($path, '.php'), glob(__DIR__.'/../database/migrations/*.php'));
    $recorded = $has('migrations', ['migration'])
        ? $connection->table('migrations')->whereIn('migration', $expected)->pluck('migration')->all() : [];
    $result['migrations'] = [
        'ledger_exists' => isset($columns['migrations']),
        'recorded' => $recorded,
        'not_recorded' => array_values(array_diff($expected, $recorded)),
        'duplicate_ledger_names' => count($recorded) !== count(array_unique($recorded)),
    ];

    if ($has('users', ['id', 'role', 'password', 'auth_version'])) {
        $result['authentication'] = [
            'role_counts' => User::query()->groupBy('role')->selectRaw('role, COUNT(*) AS total')->get()->toArray(),
            'administrators_with_bcrypt_shape' => User::where('role', 'admin')->whereRaw(
                'CHAR_LENGTH(password) = 60 AND LEFT(password, 4) IN (?, ?, ?)
                 AND SUBSTRING(password, 5, 3) REGEXP ? AND SUBSTRING(password, 8) REGEXP ?',
                ['$2a$', '$2b$', '$2y$', '^(0[4-9]|[12][0-9]|3[01])[$]$', '^[./A-Za-z0-9]{53}$']
            )->count(),
            'administrators_with_slot_one' => $has('users', ['dna_admin_slot'])
                ? User::where('role', 'admin')->where('dna_admin_slot', 1)->count() : null,
        ];
        if ($has('users', ['dna_admin_slot'])) {
            $generation = $connection->selectOne(
                'SELECT GENERATION_EXPRESSION AS expression FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['users', 'dna_admin_slot']
            );
            $expression = preg_replace('/[\s\x60]+/', '', strtolower((string) $generation?->expression));
            $result['authentication']['administrator_slot_expression_matches'] =
                in_array($expression, ["casewhenrole='admin'then1elsenullend", "casewhen(role='admin')then1elsenullend"], true);
        }
    }
    if ($has('news', ['id', 'status', 'published_at'])) {
        $result['news'] = [
            'published_now' => News::query()->published()->count(),
            'draft' => News::where('status', 'draft')->count(),
            'future_dated' => News::where('status', 'published')->where('published_at', '>', now())->count(),
        ];
        if ($has('news', ['category_id']) && $has('news_categories', ['id'])) {
            $result['news']['categories'] = NewsCategory::query()->count();
            $result['news']['assigned_category'] = News::whereNotNull('category_id')->count();
            $result['news']['unmatched_category'] = News::whereNotNull('category_id')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('news_categories')
                    ->whereColumn('news_categories.id', 'news.category_id'))->count();
        }
    }
    foreach (['news' => 'image', 'admin_profiles' => 'profile_photo'] as $table => $image) {
        if (!$has($table, [$image])) continue;
        $base = $connection->table($table)->whereNotNull($image);
        $result['media'][$table] = [
            'stored' => (clone $base)->count(),
            'webp_signature' => $base->whereRaw(
                'SUBSTRING('.$image.', 1, 4) = ? AND SUBSTRING('.$image.', 9, 4) = ?', ['RIFF', 'WEBP']
            )->count(),
        ];
    }

    return $result;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;

$stage = 'Laravel bootstrap';
$pdo = null;
$transaction = false;
$result = [];
$status = 0;

try {
    require __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    $stage = 'configured target check';
    $rawConfig = config('database.connections.'.DB::getDefaultConnection(), []);
    $connection = DB::connection();
    $config = $connection->getConfig();
    $result['configuration'] = [
        'driver_is_mysql' => ($config['driver'] ?? null) === 'mysql',
        'host_is_loopback' => ($config['host'] ?? null) === '127.0.0.1',
        'port_matches' => (int) ($config['port'] ?? 0) === 33437,
        'schema_matches' => ($config['database'] ?? null) === 'dna_news_db',
        'ordinary_tcp_connection' => empty($config['unix_socket']) && empty($rawConfig['read']) && empty($rawConfig['write']),
    ];
    if (in_array(false, $result['configuration'], true)) {
        throw new RuntimeException('Laravel is not configured for the exact DNA inspection target.');
    }

    $stage = 'Laravel PDO connection';
    $pdo = $connection->getPdo();
    $identity = $connection->selectOne(
        'SELECT DATABASE() AS schema_name, @@port AS port, VERSION() AS server_version, @@session.time_zone AS session_time_zone'
    );
    if ($identity->schema_name !== 'dna_news_db' || (int) $identity->port !== 33437) {
        throw new RuntimeException('The server did not identify as the exact DNA inspection target.');
    }

    $stage = 'read-only transaction';
    $pdo->exec('START TRANSACTION READ ONLY');
    $transaction = true;
    $result['server'] = ['version' => $identity->server_version, 'session_time_zone' => $identity->session_time_zone];

    $stage = 'schema and aggregate inventory';
    $result += inspectDna($connection);
} catch (Throwable $error) {
    $status = 1;
    $result['failure'] = ['stage' => $stage];
    if (preg_match('/SQLSTATE\[([0-9A-Z]{5})\](?:\s*\[(\d+)\])?/', $error->getMessage(), $match)) {
        $result['failure']['sqlstate'] = $match[1];
        $driverCode = $match[2] ?? (string) ($error->errorInfo[1] ?? '');
        if (ctype_digit($driverCode)) $result['failure']['driver_code'] = $driverCode;
    }
} finally {
    if ($transaction) {
        try {
            $pdo->exec('ROLLBACK');
        } catch (PDOException) {
            $status = 1;
            $result['failure'] ??= ['stage' => 'closing the read-only transaction'];
        }
    }
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR).PHP_EOL;
exit($status);
