<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$directory = realpath((string) getenv('DNA_BROWSER_FIXTURE'));
$temp = rtrim(str_replace('\\', '/', realpath(sys_get_temp_dir())), '/').'/';
if (!$directory || !str_starts_with(str_replace('\\', '/', $directory).'/', $temp)
    || !preg_match('/^dna-browser-[a-zA-Z0-9]+$/D', basename($directory))
    || !getenv('DNA_BROWSER_KEY')) {
    http_response_code(500);
    exit('A private browser fixture directory and runtime key are required.');
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->useStoragePath($directory);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'app.key' => getenv('DNA_BROWSER_KEY'),
    'app.url' => (string) getenv('DNA_BROWSER_URL'),
    'app.debug' => true,
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => $directory.'/fixture.sqlite',
    'database.connections.sqlite.foreign_key_constraints' => true,
    'logging.default' => 'stderr',
    'cache.default' => 'file',
    'session.driver' => 'file',
    'session.secure' => false,
    'session.cookie' => 'dna_browser_session',
    'view.compiled' => $directory.'/framework/views',
    'services.dna_translation.key' => '',
]);

if ($recaptchaToken = getenv('DNA_BROWSER_RECAPTCHA_TOKEN')) {
    config(['services.recaptcha.mode' => 'google', 'services.recaptcha.site_key' => 'browser-fixture-site-key', 'services.recaptcha.secret_key' => 'browser-fixture-secret-key']);
    \Illuminate\Support\Facades\Http::fake([
        'www.google.com/recaptcha/api/siteverify' => static fn ($request) => \Illuminate\Support\Facades\Http::response([
            'success' => hash_equals($recaptchaToken, (string) $request['response']),
            'hostname' => '127.0.0.1',
        ]),
    ]);
}

if (PHP_SAPI === 'cli') {
    $db = fopen($directory.'/fixture.sqlite', 'x');
    if (!$db) exit(1);
    fclose($db);
    require __DIR__.'/sqlite-schema.php';
    createSqliteFixture();
    foreach (glob(__DIR__.'/../database/migrations/2026_12_08_00000[23456]_*.php') as $file) {
        (require $file)->up();
    }
    DB::table('users')->insert([
        'id' => 1, 'name' => 'Demo Editor', 'email' => 'editor@example.test',
        'password' => password_hash((string) getenv('DNA_BROWSER_PASSWORD'), PASSWORD_BCRYPT),
        'role' => 'admin', 'dna_admin_slot' => 1,
    ]);
    (require __DIR__.'/../database/migrations/2026_12_15_000002_newsroom_access.php')->up();
    $category = DB::table('news_categories')->insertGetId(['name' => 'Community', 'slug' => 'community']);
    $image = imagecreatetruecolor(720, 405);
    imagefilledrectangle($image, 0, 0, 720, 405, 0x203e60);
    imagefilledrectangle($image, 0, 285, 720, 405, 0x356f78);
    imagefilledellipse($image, 530, 100, 155, 155, 0xffcc72);
    ob_start();
    imagewebp($image);
    $picture = ob_get_clean();
    for ($i = 1; $i <= 16; $i++) {
        DB::table('news')->insert([
            'id' => $i, 'title' => $i === 1 ? 'Community newsroom opens' : 'Community update '.$i,
            'content' => 'The community newsroom welcomes members and readers. This article belongs to the browser test fixture.',
            'category_id' => $category, 'author_id' => 1, 'status' => 'published', 'revision' => 1,
            'published_at' => now()->subMinutes($i), 'created_at' => now(), 'updated_at' => now(),
            'is_featured' => $i <= 3, 'image' => $i <= 3 ? $picture : null,
        ]);
    }
    $phrases = [
        'te' => 'సమాజ వార్తా కేంద్రం ప్రారంభం', 'hi' => 'सामुदायिक समाचार कक्ष खुला', 'ta' => 'சமூகச் செய்தியகம் திறக்கப்பட்டது',
        'kn' => 'ಸಮುದಾಯ ಸುದ್ದಿಕೇಂದ್ರ ಆರಂಭ', 'ml' => 'കമ്മ്യൂണിറ്റി വാർത്താമുറി തുറന്നു', 'mr' => 'समुदाय वृत्तकक्ष सुरू झाला',
        'bn' => 'কমিউনিটি সংবাদকক্ষ চালু হয়েছে', 'ur' => 'کمیونٹی نیوز روم کھل گیا', 'gu' => 'સમુદાય સમાચાર કક્ષ શરૂ થયો',
    ];
    foreach ($phrases as $language => $phrase) {
        DB::table('news_translations')->insert([
            'news_id' => 1, 'language_code' => $language, 'translated_title' => $phrase,
            'translated_content' => $phrase.'. '.$phrase.'.', 'approved_at' => now(), 'source_revision' => 1,
        ]);
        $pages = app(\App\Services\PageTranslations::class);
        foreach (array_keys(\App\Services\PageTranslations::PAGES) as $page) {
            $ids = array_slice(array_keys($pages->slots($page, $language)), 0, 2);
            $pages->store($page, $language, 'approved', array_fill_keys($ids, $phrase));
        }
    }
    DB::table('news_translation_reviews')->insert([
        ['news_id' => 2, 'language_code' => 'hi', 'source_revision' => 1, 'status' => 'pending', 'title' => 'समुदाय की खबर', 'content' => 'समीक्षा के लिए तैयार है।'],
        ['news_id' => 3, 'language_code' => 'ur', 'source_revision' => 1, 'status' => 'pending', 'title' => 'زیرِ غور خبر', 'content' => 'یہ زیرِ غور مسودہ ہے۔'],
    ]);
    DB::table('dna_contact_messages')->insert([
        'name' => 'Browser Reader', 'email' => 'reader@example.test', 'message' => 'A fixture inbox message.', 'created_at' => now(),
    ]);
    exit(0);
}

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit;
}
$public = realpath(__DIR__.'/../public');
$file = realpath($public.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($file && str_starts_with($file, $public.DIRECTORY_SEPARATOR) && is_file($file) && pathinfo($file, PATHINFO_EXTENSION) !== 'php') {
    return false;
}
$app->handleRequest(Request::capture());
