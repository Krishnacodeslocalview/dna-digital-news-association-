<?php

declare(strict_types=1);

use App\Http\Controllers\AuthController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NewsController;
use App\Models\User;
use App\Services\PageTranslations;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') exit(1);

$port = (int) getenv('DNA_TEST_MARIADB_PORT');
$directory = realpath((string) getenv('DNA_TEST_MARIADB_DATA'));
$password = getenv('DNA_TEST_MARIADB_PASSWORD');
if ($port < 40000 || $port > 65535 || !$directory || !str_starts_with(basename($directory), 'dna-mariadb-test-') || !$password) {
    fwrite(STDERR, "A fresh disposable MariaDB fixture is required.\n");
    exit(1);
}

$stage = 'fixture identity';
try {
    $server = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password, [PDO::MYSQL_ATTR_MULTI_STATEMENTS => false]);
    $identity = $server->query('SELECT @@port AS port, @@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
    if ((int) $identity['port'] !== $port || realpath($identity['datadir']) !== $directory) {
        throw new RuntimeException('Unexpected MariaDB fixture identity.');
    }

    $stage = 'historical dump inspection';
    $path = getenv('DNA_TEST_HISTORICAL_DUMP');
    $expected = 'db9806fb6abf1426bfa7c4c9f668a3f7db13988c9b24cd6ff99a4ffd8745c286';
    if (!$path || !is_file($path)) throw new RuntimeException('Historical dump unavailable.');
    $dump = file_get_contents($path);
    if (!is_string($dump) || !hash_equals($expected, hash('sha256', $dump))) {
        throw new RuntimeException('Unexpected historical dump digest.');
    }

    $stage = 'additive historical fixture import';
    $server->exec('CREATE DATABASE dna_news_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $server->exec('USE dna_news_db');
    $tables = ['users', 'admin_profiles', 'news', 'news_translations'];
    foreach ($tables as $table) {
        $quoted = chr(96).$table.chr(96);
        $createPattern = '~^CREATE TABLE '.preg_quote($quoted, '~').' \(\R[\s\S]*?^\) ENGINE=[^;\r\n]+;~m';
        if (preg_match($createPattern, $dump, $create) !== 1) throw new RuntimeException('Missing historical table.');
        $server->exec($create[0]);
    }
    foreach ($tables as $table) {
        $quoted = chr(96).$table.chr(96);
        preg_match_all('~^INSERT INTO '.preg_quote($quoted, '~').' VALUES [^\r\n]+;\r?$~m', $dump, $insert);
        foreach ($insert[0] as $statement) $server->exec($statement);
    }
    unset($dump, $insert, $statement);

    $stage = 'Laravel fixture configuration';
    require __DIR__.'/../vendor/autoload.php';
    require __DIR__.'/../operator/inspect-dna.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config([
        'database.default' => 'dna_fixture',
        'database.connections.dna_fixture' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => $port,
            'database' => 'dna_news_db', 'username' => 'root', 'password' => $password,
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
            'timezone' => '+00:00',
        ],
        'logging.default' => 'null',
        'services.dna_translation.key' => '',
    ]);
    $connection = DB::connection();
    $identity = $connection->selectOne('SELECT DATABASE() AS schema_name, @@port AS port, @@datadir AS datadir, VERSION() AS version');
    if ($identity->schema_name !== 'dna_news_db' || (int) $identity->port !== $port || realpath($identity->datadir) !== $directory) {
        throw new RuntimeException('Laravel did not connect to the disposable fixture.');
    }

    $stage = 'historical read-only inventory';
    $pdo = $connection->getPdo();
    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $before = inspectDna($connection);
        $original = [];
        foreach ($tables as $table) {
            $original[$table] = $connection->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
    } finally {
        $pdo->exec('ROLLBACK');
    }
    $stage = 'historical bcrypt shape check';
    if ($before['authentication']['administrators_with_bcrypt_shape'] !== 1) {
        throw new RuntimeException('Historical authentication format was unexpected.');
    }

    $stage = 'forward-only Laravel migrations in disposable database';
    if (Artisan::call('migrate', ['--database' => 'dna_fixture', '--force' => true]) !== 0) {
        throw new RuntimeException('The fixture migration command failed.');
    }
    foreach ($tables as $table) {
        $columns = array_column($before['schema'][$table]['columns'], 'name');
        $rows = $connection->table($table)->orderBy('id')->get($columns)->map(fn ($row) => (array) $row)->all();
        if ($rows !== $original[$table]) throw new RuntimeException('An original fixture row changed.');
    }
    unset($original, $rows);

    $stage = 'Laravel fixture retrieval';
    $author = User::where('role', 'admin')->sole();
    $category = $connection->table('news_categories')->insertGetId(['name' => 'Fixture category', 'slug' => 'fixture-category']);
    $picture = imagecreatetruecolor(16, 16);
    ob_start();
    imagewebp($picture);
    $image = ob_get_clean();
    if (!$image) throw new RuntimeException('Fixture WebP creation failed.');
    $article = $connection->table('news')->insertGetId([
        'title' => 'Compatibility fixture', 'content' => 'Synthetic verification article',
        'author_id' => $author->id, 'category_id' => $category, 'status' => 'published',
        'published_at' => now()->subMinute(), 'image' => $image,
    ]);
    $connection->table('dna_contact_messages')->insert([
        'name' => 'Fixture reader', 'email' => 'reader@example.test', 'message' => 'Fixture message', 'created_at' => now(),
    ]);

    $connection->table('admin_profiles')->insert([
        'user_id' => $author->id, 'admin_name' => 'Fixture editor', 'profile_photo' => $image,
    ]);
    $translations = app(PageTranslations::class);
    $source = array_key_first($translations->slots('index', 'hi'));
    $translations->store('index', 'hi', 'approved', [$source => 'Approved fixture text']);
    $translations->store('index', 'hi', 'pending', [$source => 'Pending fixture text']);

    $pdo->exec('START TRANSACTION READ ONLY');
    try {
        $after = inspectDna($connection);
        $news = app(NewsController::class)->details($article);
        $media = app(MediaController::class)->show(Request::create('/media/news/'.$article), 'news', $article);
        $authorMedia = app(MediaController::class)->show(Request::create('/media/authors/'.$author->id), 'authors', $author->id);
        $approved = $translations->published('index', 'hi');
        if ($news['categorySlug'] !== 'fixture-category' || $news['imageUrl'] !== '/media/news/'.$article
            || $media->getContent() !== $image || $media->headers->get('Content-Type') !== 'image/webp'
            || $authorMedia->getContent() !== $image || $news['authorPhotoUrl'] !== '/media/authors/'.$author->id
            || array_values($approved) !== ['Approved fixture text']
            || $after['counts']['dna_contact_messages'] !== 1
            || $after['authentication']['administrators_with_slot_one'] !== 1
            || !$after['authentication']['administrator_slot_expression_matches']
            || $after['migrations']['not_recorded'] !== []) {
            throw new RuntimeException('An isolated Laravel compatibility check failed.');
        }
    } finally {
        $pdo->exec('ROLLBACK');
    }

    $stage = 'synthetic password verifier';
    $method = new ReflectionMethod(AuthController::class, 'verify');
    $sample = 'disposable-compatibility-fixture';
    $bcrypt = password_hash($sample, PASSWORD_BCRYPT);
    if (!$method->invoke(null, $sample, $bcrypt) || !$method->invoke(null, $sample, '$2b$'.substr($bcrypt, 4))
        || $method->invoke(null, 'different synthetic password', $bcrypt)) {
        throw new RuntimeException('The Laravel bcrypt verifier was incompatible.');
    }

    echo json_encode([
        'disposable_server' => $identity->version,
        'historical_tables' => $before['tables'],
        'historical_counts' => $before['counts'],
        'historical_authentication' => $before['authentication'],
        'historical_migrations' => $before['migrations'],
        'all_original_rows_unchanged' => true,
        'fixture_migrations_recorded' => $after['migrations']['recorded'],
        'fixture_checks' => ['Eloquent admin and news', 'Category join', 'Contact retrieval', 'News and author WebP paths and bytes', 'Page draft and approval isolation', 'Single administrator slot', 'Synthetic bcrypt compatibility'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $error) {
    preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $error->getMessage(), $match);
    fwrite(STDERR, 'Database compatibility fixture failed at '.$stage.' ('.get_class($error).' in '.basename($error->getFile()).':'.$error->getLine().')'.(isset($match[1]) ? ' SQLSTATE '.$match[1] : '').".\n");
    exit(1);
}
