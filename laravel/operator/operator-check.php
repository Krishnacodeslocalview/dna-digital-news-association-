<?php

declare(strict_types=1);

// This helper emits fingerprints to its PowerShell parent and only redacted database diagnostics.
const HOST = '127.0.0.1';
const LIVE_PORT = 33437;
const RESTORE_PORT = 33435;
const SCHEMA = 'dna_news_db';
const MIGRATIONS = [
    '2026_12_08_000001_enforce_single_admin' => '93e3211ad581eb7b68347c03f9d602e8e429318115c4ceeeaea18ced5f46dcdf',
    '2026_12_08_000002_add_news_categories_and_featured' => '6ed586b6ef0b023368c5fbc52435a42b890b68c48bdb432ba6ea67048651b5e9',
    '2026_12_08_000003_add_news_translation_approval' => '461286881be9df9fe3f2192c19729599483152967c18dc07360ca36608f35793',
    '2026_12_08_000004_create_contact_messages' => '865359ef3055b437f9ba97cc75afb530343c32e34c4b550e767049f7b3830757',
    '2026_12_08_000005_create_news_translation_reviews' => '5a9e415201f334ecfe64e30a12dfe928b27b0a0dffcff0b99950844fe7419bd5',
    '2026_12_08_000006_create_page_translations' => '994ad50cf7baf53d48f7262b691dc1a70e31a13b4648d8074f9875a4a88ffdda',
];

function db(int $port, string $user, string $password, bool $selectSchema): PDO
{
    $dsn = 'mysql:host='.HOST.';port='.$port.';charset=utf8mb4'.($selectSchema ? ';dbname='.SCHEMA : '');
    $db = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $identity = $db->query('SELECT DATABASE() AS db_name, @@port AS port')->fetch(PDO::FETCH_ASSOC);
    if ((int) $identity['port'] !== $port || ($selectSchema && $identity['db_name'] !== SCHEMA)) {
        throw new RuntimeException('Unexpected database target.');
    }
    if ($port === RESTORE_PORT) {
        $expected = realpath((string) getenv('DNA_RESTORE_DATADIR'));
        $actual = realpath((string) $db->query('SELECT @@datadir')->fetchColumn());
        if (!$expected || !$actual || strcasecmp($expected, $actual) !== 0) {
            throw new RuntimeException('Unexpected disposable database data directory.');
        }
    }
    return $db;
}

function fingerprint(PDOStatement $statement): array
{
    $hash = hash_init('sha256');
    $rows = 0;
    while ($row = $statement->fetch(PDO::FETCH_NUM)) {
        hash_update($hash, serialize($row)."\n");
        $rows++;
    }
    return ['rows' => $rows, 'sha256' => hash_final($hash)];
}

function snapshot(PDO $db): array
{
    $queries = [
        'users' => 'SELECT id,name,email,password,role,auth_version,created_at FROM users ORDER BY id',
        'admin_profiles' => 'SELECT * FROM admin_profiles ORDER BY id',
        'news' => 'SELECT * FROM news ORDER BY id',
        'news_translations' => 'SELECT * FROM news_translations ORDER BY id',
        'administrator' => "SELECT id,name,email,password,role,auth_version,created_at FROM users WHERE role='admin' ORDER BY id",
        'password' => "SELECT password FROM users WHERE role='admin' ORDER BY id",
    ];
    $result = [];
    foreach ($queries as $name => $sql) {
        $result[$name] = fingerprint($db->query($sql));
    }
    if ($result['administrator']['rows'] !== 1) {
        throw new RuntimeException('Expected exactly one existing administrator.');
    }
    $result['optional_tables'] = [];
    foreach (['news_categories', 'dna_contact_messages', 'news_translation_reviews', 'dna_page_translations'] as $table) {
        $exists = $db->prepare("SELECT EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?)");
        $exists->execute([$table]);
        if ($exists->fetchColumn()) {
            $result['optional_tables'][$table] = fingerprint($db->query("SELECT * FROM `$table` ORDER BY id"));
        }
    }
    return $result;
}

function preservationSnapshot(PDO $db, ?array $baseline = null): array
{
    $queries = [
        'users' => 'SELECT id,name,email,password,role,auth_version,created_at FROM users ORDER BY id',
        'admin_profiles' => 'SELECT * FROM admin_profiles ORDER BY id',
        'news' => 'SELECT id,title,content,image,author_id,status,published_at,revision,created_at,updated_at FROM news ORDER BY id',
        'news_translations' => 'SELECT id,news_id,language_code,translated_title,translated_content,created_at FROM news_translations ORDER BY id',
    ];
    $result = [];
    foreach ($queries as $name => $sql) {
        $result[$name] = fingerprint($db->query($sql));
    }

    $optional = [
        'news_categories' => 'id,name,slug',
        'dna_contact_messages' => 'id,name,email,message,created_at',
        'news_translation_reviews' => 'id,news_id,language_code,source_revision,status,title,content,created_at,updated_at',
        'dna_page_translations' => 'id,page,language,draft,approved,status,created_at,updated_at',
    ];
    foreach ($optional as $table => $columns) {
        $exists = $db->prepare("SELECT EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?)");
        $exists->execute([$table]);
        $present = (bool) $exists->fetchColumn();
        $expected = $baseline[$table] ?? null;
        if ($baseline !== null && (!$expected || !$expected['exists'])) {
            $result[$table] = ['exists' => false];
            continue;
        }
        if (!$present) {
            if ($baseline !== null && $expected && $expected['exists']) {
                throw new RuntimeException("A pre-existing `$table` table disappeared.");
            }
            $result[$table] = ['exists' => false];
            continue;
        }

        $maxId = $expected['max_id'] ?? (int) $db->query("SELECT COALESCE(MAX(id), 0) FROM `$table`")->fetchColumn();
        $where = $baseline !== null ? ' WHERE id <= ?' : '';
        $statement = $db->prepare("SELECT $columns FROM `$table`$where ORDER BY id");
        $statement->execute($baseline !== null ? [$maxId] : []);
        $result[$table] = [
            'exists' => true,
            'max_id' => $maxId,
            'rows' => fingerprint($statement),
        ];
    }
    return $result;
}

function schemaState(PDO $db): array
{
    $tables = [
        'migrations', 'users', 'admin_profiles', 'news', 'news_translations',
        'news_categories', 'dna_contact_messages', 'news_translation_reviews', 'dna_page_translations',
    ];
    $tableState = [];
    $columns = [];
    $indexes = [];
    foreach ($tables as $table) {
        $query = $db->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $query->execute([$table]);
        $tableState[$table] = (bool) $query->fetchColumn();
        $columns[$table] = [];
        $indexes[$table] = [];
        if (!$tableState[$table]) continue;

        $query = $db->prepare('SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,EXTRA,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION');
        $query->execute([$table]);
        $columns[$table] = $query->fetchAll(PDO::FETCH_ASSOC);
        $query = $db->prepare('SELECT INDEX_NAME,NON_UNIQUE,COLUMN_NAME,SEQ_IN_INDEX FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX');
        $query->execute([$table]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $index) {
            $indexes[$table][$index['INDEX_NAME']][] = $index;
        }
    }

    $foreignKeys = [];
    $query = $db->query("SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE
        FROM information_schema.KEY_COLUMN_USAGE k
        LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
        WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.REFERENCED_TABLE_NAME IS NOT NULL
        ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION");
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $key) {
        $foreignKeys[$key['TABLE_NAME']][] = $key;
    }

    $column = static function (string $table, string $name) use ($columns): ?array {
        foreach ($columns[$table] ?? [] as $candidate) {
            if ($candidate['COLUMN_NAME'] === $name) return $candidate;
        }
        return null;
    };
    $singleUniqueIndex = static function (string $table, string $name, string $columnName) use ($indexes): bool {
        $index = $indexes[$table][$name] ?? [];
        return count($index) === 1 && (int) $index[0]['NON_UNIQUE'] === 0 && $index[0]['COLUMN_NAME'] === $columnName;
    };
    $uniqueIndex = static function (string $table, string $name, array $expectedColumns) use ($indexes): bool {
        $index = $indexes[$table][$name] ?? [];
        if (!$index || array_filter($index, static fn (array $column): bool => (int) $column['NON_UNIQUE'] !== 0)) return false;
        usort($index, static fn (array $left, array $right): int => (int) $left['SEQ_IN_INDEX'] <=> (int) $right['SEQ_IN_INDEX']);
        return array_column($index, 'COLUMN_NAME') === $expectedColumns;
    };
    $slot = $column('users', 'dna_admin_slot');
    $categoryForeignKey = false;
    $hasCategoryForeignKeyName = false;
    $hasOtherCategoryForeignKey = false;
    foreach ($foreignKeys['news'] ?? [] as $key) {
        if ($key['COLUMN_NAME'] === 'category_id') {
            if ($key['CONSTRAINT_NAME'] === 'news_category_id_foreign') {
                $hasCategoryForeignKeyName = true;
                $categoryForeignKey = $key['REFERENCED_TABLE_NAME'] === 'news_categories' &&
                    $key['REFERENCED_COLUMN_NAME'] === 'id' && strtoupper((string) $key['DELETE_RULE']) === 'SET NULL';
            } else $hasOtherCategoryForeignKey = true;
        }
    }
    $hasColumns = static function (string $table, array $names) use ($columns): bool {
        $present = array_column($columns[$table] ?? [], 'COLUMN_NAME');
        return count(array_intersect($names, $present)) === count($names);
    };
    $slotExpression = $slot ? preg_replace('/[\s`]+/', '', strtolower((string) $slot['GENERATION_EXPRESSION'])) : null;
    $checks = [
        'users.dna_admin_slot' => $slot !== null,
        'users.dna_admin_slot_stored_generated' => $slot !== null && str_contains(strtoupper($slot['EXTRA']), 'STORED GENERATED'),
        'users.dna_admin_slot_expression' => $slotExpression,
        'users.dna_only_one_admin_unique_index' => $singleUniqueIndex('users', 'dna_only_one_admin', 'dna_admin_slot'),
        'news_categories' => $tableState['news_categories'],
        'news_categories.columns' => $hasColumns('news_categories', ['id', 'name', 'slug']),
        'news_categories.name_unique_index' => $uniqueIndex('news_categories', 'news_categories_name_unique', ['name']),
        'news_categories.slug_unique_index' => $uniqueIndex('news_categories', 'news_categories_slug_unique', ['slug']),
        'news.category_id' => $column('news', 'category_id') !== null,
        'news.category_id.column_type' => $column('news', 'category_id')['COLUMN_TYPE'] ?? null,
        'news.is_featured' => $column('news', 'is_featured') !== null,
        'news.is_featured.column_type' => $column('news', 'is_featured')['COLUMN_TYPE'] ?? null,
        'news.category_foreign_key' => $categoryForeignKey,
        'news_translations.approved_at' => $column('news_translations', 'approved_at') !== null,
        'news_translations.approved_at.column_type' => $column('news_translations', 'approved_at')['COLUMN_TYPE'] ?? null,
        'news_translations.source_revision' => $column('news_translations', 'source_revision') !== null,
        'news_translations.source_revision.column_type' => $column('news_translations', 'source_revision')['COLUMN_TYPE'] ?? null,
        'dna_contact_messages' => $tableState['dna_contact_messages'],
        'dna_contact_messages.columns' => $hasColumns('dna_contact_messages', ['id', 'name', 'email', 'message', 'created_at']),
        'news_translation_reviews' => $tableState['news_translation_reviews'],
        'news_translation_reviews.columns' => $hasColumns('news_translation_reviews', [
            'id', 'news_id', 'language_code', 'source_revision', 'status', 'title', 'content', 'created_at', 'updated_at',
        ]),
        'news_translation_reviews.unique_index' => $uniqueIndex(
            'news_translation_reviews', 'dna_translation_review_revision', ['news_id', 'language_code', 'source_revision']
        ),
        'dna_page_translations' => $tableState['dna_page_translations'],
        'dna_page_translations.columns' => $hasColumns('dna_page_translations', [
            'id', 'page', 'language', 'draft', 'approved', 'status', 'created_at', 'updated_at',
        ]),
        'dna_page_translations.unique_index' => $uniqueIndex(
            'dna_page_translations', 'dna_page_translations_page_language_unique', ['page', 'language']
        ),
    ];
    $issues = [];
    $slotIndexExists = isset($indexes['users']['dna_only_one_admin']);
    if ($slot && (!$checks['users.dna_admin_slot_stored_generated'] ||
        $slotExpression !== "casewhenrole='admin'then1elsenullend")) {
        $issues[] = 'users.dna_admin_slot exists with an unexpected definition.';
    }
    if ($slotIndexExists && !$checks['users.dna_only_one_admin_unique_index']) {
        $issues[] = 'users.dna_only_one_admin exists with an unexpected definition.';
    }
    if (($slot === null) !== !$slotIndexExists) {
        $issues[] = 'The administrator slot column and unique index are only partially present.';
    }
    foreach ([
        'news_categories' => ['id', 'name', 'slug'],
        'dna_contact_messages' => ['id', 'name', 'email', 'message', 'created_at'],
        'news_translation_reviews' => ['id', 'news_id', 'language_code', 'source_revision', 'status', 'title', 'content', 'created_at', 'updated_at'],
        'dna_page_translations' => ['id', 'page', 'language', 'draft', 'approved', 'status', 'created_at', 'updated_at'],
    ] as $table => $requiredColumns) {
        if ($tableState[$table] && !$hasColumns($table, $requiredColumns)) {
            $issues[] = "Pre-existing `$table` has an unexpected column set.";
        }
    }
    foreach ([
        ['news_categories', 'news_categories_name_unique', ['name']],
        ['news_categories', 'news_categories_slug_unique', ['slug']],
        ['news_translation_reviews', 'dna_translation_review_revision', ['news_id', 'language_code', 'source_revision']],
        ['dna_page_translations', 'dna_page_translations_page_language_unique', ['page', 'language']],
    ] as [$table, $name, $expectedColumns]) {
        if ($tableState[$table] && isset($indexes[$table][$name]) && !$uniqueIndex($table, $name, $expectedColumns)) {
            $issues[] = "Pre-existing `$table.$name` has an unexpected definition.";
        }
    }
    if ($tableState['news_categories'] && (!$checks['news_categories.name_unique_index'] || !$checks['news_categories.slug_unique_index'])) {
        $issues[] = 'Pre-existing news_categories is missing a required unique index.';
    }
    if ($tableState['news_translation_reviews'] && !$checks['news_translation_reviews.unique_index']) {
        $issues[] = 'Pre-existing news_translation_reviews is missing its required unique index.';
    }
    if ($tableState['dna_page_translations'] && !$checks['dna_page_translations.unique_index']) {
        $issues[] = 'Pre-existing dna_page_translations is missing its required unique index.';
    }
    if ($hasCategoryForeignKeyName && !$categoryForeignKey) {
        $issues[] = 'news_category_id_foreign exists with an unexpected target or delete rule.';
    }
    if ($hasOtherCategoryForeignKey) {
        $issues[] = 'news.category_id has an unrecognized foreign key.';
    }
    $categoryColumn = $column('news', 'category_id');
    if ($categoryColumn && (!preg_match('/^int\(\d+\) unsigned$/i', $categoryColumn['COLUMN_TYPE']) || $categoryColumn['IS_NULLABLE'] !== 'YES')) {
        $issues[] = 'news.category_id exists with an unexpected type or nullability.';
    }
    $featuredColumn = $column('news', 'is_featured');
    if ($featuredColumn && !preg_match('/^tinyint\(1\)$/i', $featuredColumn['COLUMN_TYPE'])) {
        $issues[] = 'news.is_featured exists with an unexpected type.';
    }
    $approvedAtColumn = $column('news_translations', 'approved_at');
    if ($approvedAtColumn && (!str_starts_with(strtolower($approvedAtColumn['COLUMN_TYPE']), 'timestamp') || $approvedAtColumn['IS_NULLABLE'] !== 'YES')) {
        $issues[] = 'news_translations.approved_at exists with an unexpected type or nullability.';
    }
    $sourceRevisionColumn = $column('news_translations', 'source_revision');
    if ($sourceRevisionColumn && (!preg_match('/^int\(\d+\) unsigned$/i', $sourceRevisionColumn['COLUMN_TYPE']) || $sourceRevisionColumn['IS_NULLABLE'] !== 'YES')) {
        $issues[] = 'news_translations.source_revision exists with an unexpected type or nullability.';
    }
    if ($tableState['news_categories'] === false && $column('news', 'category_id') !== null) {
        $nonNullCategoryIds = (int) $db->query('SELECT COUNT(*) FROM news WHERE category_id IS NOT NULL')->fetchColumn();
        if ($nonNullCategoryIds > 0) $issues[] = 'news.category_id contains values but news_categories is absent.';
    }

    return [
        'tables' => $tableState,
        'columns' => $columns,
        'indexes' => $indexes,
        'foreign_keys' => $foreignKeys,
        'checks' => $checks,
        'issues' => $issues,
    ];
}

function migrationState(PDO $db): array
{
    $ledger = (bool) $db->query("SELECT EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='migrations')")->fetchColumn();
    $applied = [];
    $pending = [];
    $batches = [];
    if ($ledger) {
        $query = $db->query('SELECT migration,batch FROM migrations ORDER BY migration');
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $entry) {
            $batches[$entry['migration']][] = (int) $entry['batch'];
        }
    }
    $entries = [];
    foreach (array_keys(MIGRATIONS) as $name) {
        $found = $batches[$name] ?? [];
        if (count($found) > 1) throw new RuntimeException('Unexpected duplicate migration ledger entries.');
        $batch = $found ? $found[0] : null;
        $entries[] = ['name' => $name, 'file' => 'database/migrations/'.$name.'.php', 'batch' => $batch];
        if ($batch === null) $pending[] = $name;
        else $applied[] = $name;
    }
    return [
        'ledger' => $ledger,
        'entries' => $entries,
        'applied' => $applied,
        'pending' => $pending,
    ];
}

$stage = 'database request';
try {
    $action = $argv[1] ?? '';
    if ($action === 'restore-init') {
        $restore = db(RESTORE_PORT, 'root', '', false);
        $password = getenv('DNA_RESTORE_PASSWORD');
        if (!is_string($password) || !preg_match('/^[a-f0-9]{64}$/D', $password)) throw new RuntimeException('Invalid disposable connection setup.');
        $restore->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY ".$restore->quote($password));
        $restore->exec('CREATE DATABASE dna_news_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        echo '{}';
    } elseif ($action === 'restore-check') {
        $restore = db(RESTORE_PORT, 'root', (string) getenv('DNA_RESTORE_PASSWORD'), true);
        echo json_encode(['snapshot' => snapshot($restore)], JSON_THROW_ON_ERROR);
    } elseif ($action === 'live-check') {
        $user = (string) getenv('DNA_OPERATOR_USERNAME');
        if ($user === '' || strcasecmp($user, 'dna_preview') === 0) throw new RuntimeException('Use the existing authorized database operator account.');
        $stage = 'connecting to 127.0.0.1:33437/dna_news_db and checking server identity';
        $live = db(LIVE_PORT, $user, (string) getenv('DNA_OPERATOR_PASSWORD'), true);
        $stage = 'checking the authenticated operator account';
        $current = (string) $live->query('SELECT CURRENT_USER()')->fetchColumn();
        if (preg_match('/^dna_preview@/i', $current)) throw new RuntimeException('The authenticated account is the normal application account.');
        $stage = 'reading DNA records for the backup baseline';
        $records = snapshot($live);
        $baseline = getenv('DNA_PRESERVATION_BASELINE');
        $baseline = is_string($baseline) && $baseline !== ''
            ? json_decode($baseline, true, 512, JSON_THROW_ON_ERROR)
            : null;
        if ($baseline !== null && !is_array($baseline)) throw new RuntimeException('Invalid pre-migration preservation baseline.');
        $preservation = preservationSnapshot($live, $baseline);
        $stage = 'reading the migration ledger and schema metadata';
        $migration = migrationState($live);
        $schema = schemaState($live);
        echo json_encode([
            'host' => HOST, 'port' => LIVE_PORT, 'schema' => SCHEMA,
            'snapshot' => $records, 'preservation' => $preservation,
            'migration' => $migration, 'database_schema' => $schema,
        ], JSON_THROW_ON_ERROR);
    } elseif ($action === 'migrate') {
        if (getenv('DNA_MIGRATION_APPROVAL') !== 'APPLY DNA MIGRATION') {
            throw new RuntimeException('Explicit operator approval is required.');
        }
        $approved = json_decode((string) getenv('DNA_MIGRATION_FILES'), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($approved) || !array_is_list($approved) || !$approved) {
            throw new RuntimeException('An explicit ordered migration file list is required.');
        }
        $approved = array_values($approved);
        if ($approved !== array_values(array_intersect(array_keys(MIGRATIONS), $approved))) {
            throw new RuntimeException('The approved migration file list is invalid or out of order.');
        }
        foreach ($approved as $name) {
            $migrationFile = 'database/migrations/'.$name.'.php';
            $path = __DIR__.'/../'.$migrationFile;
            if (!is_file($path) || !hash_equals(MIGRATIONS[$name], hash_file('sha256', $path))) {
                throw new RuntimeException('A reviewed migration file changed after approval.');
            }
        }
        require __DIR__.'/../vendor/autoload.php';
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $connection = Illuminate\Support\Facades\DB::connection('mysql');
        $settings = $connection->getConfig();
        $identity = $connection->selectOne('SELECT DATABASE() AS db_name, @@port AS port, CURRENT_USER() AS account');
        if (($settings['host'] ?? null) !== HOST || (int) ($settings['port'] ?? 0) !== LIVE_PORT ||
            (int) $identity->port !== LIVE_PORT || $identity->db_name !== SCHEMA ||
            preg_match('/^dna_preview@/i', $identity->account)) {
            throw new RuntimeException('Laravel is not using the approved target and operator account.');
        }
        $liveState = migrationState(db(LIVE_PORT, (string) getenv('DNA_OPERATOR_USERNAME'), (string) getenv('DNA_OPERATOR_PASSWORD'), true));
        if ($approved !== $liveState['pending']) {
            throw new RuntimeException('The live pending migration list changed after approval.');
        }
        $paths = array_map(static fn (string $name): string => 'database/migrations/'.$name.'.php', $approved);
        $output = new Symfony\Component\Console\Output\BufferedOutput;
        $exit = Illuminate\Support\Facades\Artisan::call('migrate', [
            '--database' => 'mysql', '--path' => $paths, '--force' => true, '--no-ansi' => true,
        ], $output);
        if ($exit !== 0) {
            if (preg_match('/SQLSTATE\[[0-9A-Z]+\]/', $output->fetch(), $state)) fwrite(STDERR, $state[0].PHP_EOL);
            exit($exit);
        }
        echo "Approved migration command completed.\n";
        $verified = migrationState($connection->getPdo());
        if ($verified['pending']) throw new RuntimeException('One or more approved migrations remain pending.');
        $postSchema = schemaState($connection->getPdo());
        if ($postSchema['issues']) throw new RuntimeException('Post-migration schema has incompatible or partial definitions.');
        $checks = $postSchema['checks'];
        foreach ([
            'users.dna_admin_slot_stored_generated',
            'users.dna_only_one_admin_unique_index',
            'news_categories',
            'news_categories.columns',
            'news_categories.name_unique_index',
            'news_categories.slug_unique_index',
            'news.category_id',
            'news.is_featured',
            'news.category_foreign_key',
            'news_translations.approved_at',
            'news_translations.source_revision',
            'dna_contact_messages',
            'dna_contact_messages.columns',
            'news_translation_reviews',
            'news_translation_reviews.columns',
            'news_translation_reviews.unique_index',
            'dna_page_translations',
            'dna_page_translations.columns',
            'dna_page_translations.unique_index',
        ] as $check) {
            if (empty($checks[$check])) throw new RuntimeException("Post-migration schema verification failed for $check.");
        }
        if ($checks['users.dna_admin_slot_expression'] !== "casewhenrole='admin'then1elsenullend") {
            throw new RuntimeException('Post-migration administrator slot expression verification failed.');
        }
    } else {
        throw new RuntimeException('Unknown verification action.');
    }
} catch (PDOException $error) {
    // PDO messages may include the account name, client host or SQL. Output only validated codes and fixed text.
    preg_match('/SQLSTATE\[([0-9A-Z]{5})\](?:\s*\[(\d+)\])?/', $error->getMessage(), $parsed);
    $state = (string) ($error->errorInfo[0] ?? $parsed[1] ?? $error->getCode());
    $code = (string) ($error->errorInfo[1] ?? $parsed[2] ?? (ctype_digit((string) $error->getCode()) ? $error->getCode() : ''));
    $state = preg_match('/^[0-9A-Z]{5}$/D', $state) ? $state : 'unknown';
    $code = preg_match('/^\d{1,6}$/D', $code) ? $code : 'unknown';
    $reason = match ((int) $code) {
        1044 => 'MariaDB denied this account access to the selected schema.',
        1045 => 'MariaDB rejected authentication for the supplied account and client host.',
        1049 => 'MariaDB reports that the selected schema does not exist.',
        1130 => 'MariaDB does not allow connections from this client host.',
        1142, 1143, 1227 => 'The authenticated account lacks permission for the requested operation.',
        1146 => 'A table required by the verification query is missing.',
        1203, 1040 => 'MariaDB reached a connection limit.',
        1251, 1524, 2054, 2059 => 'MariaDB and the PHP client could not use the configured authentication method.',
        2002, 2003 => 'The PHP client could not establish the database connection.',
        2006, 2013 => 'The database connection closed during negotiation or a query.',
        2026 => 'The PHP client could not complete TLS negotiation.',
        default => 'The database driver reported an error. Use these codes to investigate.',
    };
    fwrite(STDERR, "Database error while {$stage}. SQLSTATE {$state}; MariaDB/client error {$code}. {$reason}\n");
    exit(1);
} catch (RuntimeException $error) {
    if ($action === 'migrate') {
        if (preg_match('/SQLSTATE\[[0-9A-Z]+\]/', $error->getMessage(), $state)) fwrite(STDERR, $state[0].PHP_EOL);
        else fwrite(STDERR, "Migration execution or target verification failed.\n");
    } else {
        fwrite(STDERR, $error->getMessage().PHP_EOL);
    }
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Operator workflow verification failed.\n");
    exit(1);
}
