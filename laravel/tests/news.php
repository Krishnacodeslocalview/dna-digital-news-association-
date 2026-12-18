<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/sqlite-schema.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$views = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dna-views-'.bin2hex(random_bytes(8));
mkdir($views);
register_shutdown_function(static function () use ($views): void {
    foreach (glob($views.DIRECTORY_SEPARATOR.'*.php') as $file) {
        unlink($file);
    }
    rmdir($views);
});
config([
    'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    'app.debug' => true,
    'app.url' => 'http://localhost',
    'cache.default' => 'array',
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.foreign_key_constraints' => true,
    'logging.default' => 'stderr',
    'session.driver' => 'array',
    'session.secure' => false,
    'view.compiled' => $views,
    'services.dna_translation.key' => '',
    'services.recaptcha.mode' => 'google',
]);

$mariaDb = in_array('--mariadb-fixture', $argv, true);
if ($mariaDb) {
    $port = (int) getenv('DNA_TEST_MARIADB_PORT');
    $expected = realpath((string) getenv('DNA_TEST_MARIADB_DATA'));
    $password = getenv('DNA_TEST_MARIADB_PASSWORD');
    if ($port < 40000 || $port > 65535 || !$expected || !str_starts_with(basename($expected), 'dna-mariadb-test-') || !$password) {
        throw new RuntimeException('A disposable MariaDB fixture is required.');
    }

    $fixture = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', $password);
    $server = $fixture->query('SELECT @@port AS port, @@datadir AS datadir')->fetch(PDO::FETCH_ASSOC);
    if ((int) $server['port'] !== $port || realpath($server['datadir']) !== $expected) {
        throw new RuntimeException('Unexpected MariaDB fixture identity.');
    }
    $baseline = file_get_contents(__DIR__.'/../../backend/database.sql');
    foreach (explode(';', $baseline) as $sql) {
        if (trim($sql) !== '') $fixture->exec($sql);
    }
    config([
        'database.default' => 'dna_fixture',
        'database.connections.dna_fixture' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => $port,
            'database' => 'dna_news_db', 'username' => 'root', 'password' => $password,
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true,
        ],
    ]);
} else {
    createSqliteFixture();
}

$password = 'fixture-password-only';
$hash = password_hash($password, PASSWORD_BCRYPT);
DB::table('users')->insert([
    'id' => 1, 'name' => 'Test Editor', 'email' => 'Test@Example.Test', 'password' => $hash,
    'role' => 'admin',
] + ($mariaDb ? [] : ['dna_admin_slot' => 1]));
$originalId = DB::table('news')->insertGetId([
    'title' => 'Existing draft', 'content' => 'Existing content', 'author_id' => 1,
    'status' => 'draft', 'revision' => 1,
]);
if ($mariaDb) {
    (require __DIR__.'/../database/migrations/2026_12_08_000001_enforce_single_admin.php')->up();
}
foreach (glob(__DIR__.'/../database/migrations/2026_12_08_00000[23456]_*.php') as $file) {
    $migration = require $file;
    $migration->up();
    if (str_contains($file, '000003')) {
        DB::table('news_translations')->insert([
            ['news_id' => $originalId, 'language_code' => 'gu', 'translated_title' => 'Previously approved', 'translated_content' => 'Preserved approved text', 'approved_at' => now()],
            ['news_id' => $originalId, 'language_code' => 'bn', 'translated_title' => 'Previously pending', 'translated_content' => 'Preserved draft text', 'approved_at' => null],
        ]);
    }
    $migration->up();
}
(require __DIR__.'/../database/migrations/2026_12_15_000002_newsroom_access.php')->up();
verify(DB::table('users')->value('password') === $hash, 'Migrations altered the existing fixture password hash.');
verify(DB::table('news_translations')->where('language_code', 'gu')->value('translated_content') === 'Preserved approved text', 'Previously approved text changed.');
verify((int) DB::table('news_translations')->where('language_code', 'gu')->value('source_revision') === 1, 'Existing approval was not tied to its source revision.');
verify(DB::table('news_translation_reviews')->where('language_code', 'bn')->value('status') === 'pending', 'An existing pending translation was omitted from the queue.');
verify(DB::table('news')->where('id', $originalId)->value('content') === 'Existing content', 'Migrations altered existing article content.');
Carbon::setTestNow('2026-12-08 12:00:00 UTC');

$kernel = $app->make(Kernel::class);
$cookies = [];
function sendRequest(string $method, string $path, ?array $payload = null, bool $csrf = true, bool $json = true, array $files = [], ?string $acceptLanguage = null)
{
    global $kernel, $cookies;
    Auth::forgetGuards();
    $headers = ['HTTP_ACCEPT' => $json ? 'application/json' : 'text/html'];
    if ($acceptLanguage !== null) $headers['HTTP_ACCEPT_LANGUAGE'] = $acceptLanguage;
    if ($csrf && isset($cookies['XSRF-TOKEN'])) $headers['HTTP_X_XSRF_TOKEN'] = $cookies['XSRF-TOKEN'];
    $body = null;
    if ($payload !== null && !$files) {
        $headers['CONTENT_TYPE'] = 'application/json';
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $payload = [];
    }
    $request = Request::create('http://localhost'.$path, $method, $payload ?? [], $cookies, $files, $headers, $body);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    return $response;
}
function verify(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function status($response, int $expected, string $label): void
{
    $actual = $response->getStatusCode();
    if ($actual !== $expected) throw new RuntimeException("$label expected $expected, received $actual.");
}
function json($response): array
{
    return json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
}

foreach (['/', '/members', '/news', '/about', '/the-srb', '/why-join-dna', '/board', '/contact', '/admin/login', '/dna-news.css', '/dna-news-admin.js', '/dna-public-language.js',
    '/style.css', '/dna-admin.css', '/dna-design.css', '/admin-layout.js'] as $path) {
    status(sendRequest('GET', $path, json: false), 200, $path);
}
foreach (['/style.css', '/dna-admin.css', '/dna-design.css'] as $path) {
    $asset = sendRequest('GET', $path, json: false);
    verify(str_contains((string) $asset->headers->get('Content-Type'), 'text/css'), "$path did not return a CSS content type.");
}
$languageCodes = ['en', 'te', 'hi', 'ta', 'kn', 'ml', 'mr', 'bn', 'ur', 'gu'];
verify(array_keys(config('news.languages')) === $languageCodes && \App\Services\Translator::LANGUAGES === $languageCodes, 'Language configuration drifted.');
foreach ($languageCodes as $code) {
    verify(array_keys(trans('public', [], $code)) === array_keys(trans('public', [], 'en')), "Missing interface strings in $code.");
    $home = sendRequest('GET', '/?language='.$code, json: false);
    status($home, 200, "Home $code");
    verify($home->headers->get('Content-Language') === $code, "Content-Language is missing for $code.");
    $html = html_entity_decode($home->getContent(), ENT_QUOTES, 'UTF-8');
    $direction = $code === 'ur' ? 'rtl' : 'ltr';
    verify(str_contains($html, 'lang="'.$code.'" dir="'.$direction.'"'), "Document language or direction missing for $code.");
    verify(substr_count($html, 'class="dna-language-picker"') === 3, "Desktop, mobile or footer picker missing for $code.");
    verify(str_contains($html, 'Ratnakar Goundi'), "A personal name was changed for $code.");
    $landingPages = [
        '/about' => ['/about', 'About the Digital News Association'],
        '/the-srb' => ['/the-srb', 'The Self-Regulatory Body | Digital News Association'],
        '/why-join-dna' => ['/why-join-dna', 'Why Join the Digital News Association'],
        '/board' => ['/board', 'Board of Directors | Digital News Association'],
    ];
    foreach ($landingPages as $route => [$canonical, $title]) {
        $page = sendRequest('GET', $route, json: false);
        status($page, 200, "$route $code");
        $html = $page->getContent();
        verify(substr_count($html, '<link rel="canonical" href="https://digitalnewsassociation.com'.$canonical.'">') === 1, "Wrong canonical for $route.");
        verify(str_contains($html, '<title>'.$title.'</title>') && str_contains($html, '<meta name="description" content="')
            && str_contains($html, '<meta name="robots" content="index,follow">') && str_contains($html, '<meta property="og:title"'), "SEO metadata missing for $route.");
    }
    status(sendRequest('GET', '/srb', json: false), 301, "Legacy SRB URL $code");
    foreach (['/members', '/members2', '/news', '/contact'] as $route) {
        $pagePath = $route;
        $page = sendRequest('GET', $pagePath, json: false);
        status($page, 200, "$route $code");
        verify($page->headers->get('Content-Language') === $code, "Preference did not survive navigation to $route.");
        $label = trans('public.contact_us', [], $code);
        verify(str_contains(html_entity_decode($page->getContent(), ENT_QUOTES, 'UTF-8'), $label), "Localized footer or heading missing at $route.");
        if ($route === '/news') {
            verify(substr_count($page->getContent(), 'class="dna-language-picker"') === 2, 'News should show both masthead and footer language pickers.');
        }
    }
}
$savedLocale = $cookies['dna_language'];
unset($cookies['dna_language']);
foreach ([
    'hi-IN,hi;q=0.9,en;q=0.8' => 'hi',
    'ur-PK,ur;q=0.9,en;q=0.8' => 'ur',
    'en-US,en;q=0.9' => 'en',
    'fr-FR,fr;q=0.9' => 'en',
] as $preference => $expected) {
    $page = sendRequest('GET', '/news', json: false, acceptLanguage: $preference);
    verify($page->headers->get('Content-Language') === $expected, "News did not select the expected locale for $preference.");
    verify(str_contains($page->getContent(), 'lang="'.$expected.'"'), "News document language is wrong for $preference.");
    verify(str_contains((string) $page->headers->get('Vary'), 'Accept-Language'), "News response is not varied by browser language for $preference.");
}
$cookies['dna_language'] = $savedLocale;
$invalidLocale = sendRequest('GET', '/contact?language[]=garbage', json: false);
verify($invalidLocale->headers->get('Content-Language') === 'gu', 'An invalid locale replaced the selected language.');
$offline = sendRequest('GET', '/?language=ur', json: false);
verify(str_contains(html_entity_decode($offline->getContent(), ENT_QUOTES, 'UTF-8'), trans('public.page_fallback', [], 'ur')), 'Provider-unavailable notice is missing.');
$expired = sendRequest('POST', '/contact', csrf: false, json: false);
status($expired, 419, 'Expired form');
verify(str_contains($expired->getContent(), trans('public.unavailable', [], 'ur')), 'CSRF error was not localized.');
sendRequest('GET', '/?language=en', json: false);

foreach (['/admin', '/admin/news', '/admin/contact', '/admin/profile', '/admin/translations'] as $path) {
    status(sendRequest('GET', $path, json: false), 302, "Guest $path");
}
status(sendRequest('GET', '/api/admin/news'), 401, 'Guest admin API');
status(sendRequest('POST', '/api/auth/login', ['email' => 'test@example.test', 'password' => $password], csrf: false), 419, 'Missing CSRF');
$credentials = ['email' => '  TEST@example.test  ', 'password' => $password];
$captchaRequest = ['g-recaptcha-response' => 'valid-token'];
config(['services.recaptcha.site_key' => '', 'services.recaptcha.secret_key' => '']);
$unconfiguredPage = sendRequest('GET', '/admin/login', json: false)->getContent();
verify(substr_count($unconfiguredPage, 'reCAPTCHA is unavailable.') === 1
    && str_contains($unconfiguredPage, 'type="submit" class="btn btn-primary" disabled')
    && !str_contains($unconfiguredPage, 'data-admin-recaptcha'), 'Unconfigured reCAPTCHA state was not rendered correctly.');
status(sendRequest('POST', '/api/auth/login', $credentials + $captchaRequest), 503, 'Unconfigured reCAPTCHA');
config(['services.recaptcha.site_key' => 'fixture-site-key', 'services.recaptcha.secret_key' => 'fixture-secret-key']);
$loginPage = sendRequest('GET', '/admin/login', json: false)->getContent();
verify(str_contains($loginPage, 'data-sitekey="fixture-site-key"') && !str_contains($loginPage, 'fixture-secret-key'), 'Login widget exposed the wrong configuration.');
Http::preventStrayRequests();
Http::fake(['www.google.com/recaptcha/api/siteverify' => static function ($request) {
    verify($request['secret'] === 'fixture-secret-key', 'Wrong verification secret.');
    return match ($request['response']) {
        'valid-token' => Http::response(['success' => true, 'hostname' => 'localhost']),
        'wrong-host' => Http::response(['success' => true, 'hostname' => 'other.example.test']),
        'duplicate' => Http::response(['success' => false, 'error-codes' => ['timeout-or-duplicate']]),
        'malformed' => Http::response('unexpected'),
        'offline' => Http::failedConnection(),
        default => Http::response(['success' => false]),
    };
}]);
status(sendRequest('POST', '/api/auth/login', $credentials), 422, 'Missing reCAPTCHA');
verify(Http::recorded()->isEmpty(), 'Missing reCAPTCHA called Google.');
foreach (['invalid' => 422, 'duplicate' => 422, 'wrong-host' => 422, 'malformed' => 503, 'offline' => 503] as $token => $expected) {
    status(sendRequest('POST', '/api/auth/login', $credentials + ['g-recaptcha-response' => $token]), $expected, "reCAPTCHA $token");
}
status(sendRequest('GET', '/api/admin/news'), 401, 'reCAPTCHA failures kept session unauthenticated');
status(sendRequest('POST', '/api/auth/login', array_replace($credentials, ['password' => 'wrong-password']) + $captchaRequest), 401, 'Invalid credentials after reCAPTCHA');
status(sendRequest('POST', '/api/auth/login', $credentials + $captchaRequest), 200, 'Login');
verify(DB::table('users')->value('password') === $hash, 'Login altered the fixture password hash.');
$newsScreen = sendRequest('GET', '/admin/news', json: false);
status($newsScreen, 200, 'Protected news screen');
verify(str_contains($newsScreen->getContent(), 'id="dashboard"')
    && str_contains($newsScreen->getContent(), 'href="/dna-admin.css"')
    && str_contains($newsScreen->getContent(), 'src="/admin-layout.js"'),
    'News management did not load the shared admin layout and assets.');
$emptyInbox = sendRequest('GET', '/admin/contact', json: false);
verify(str_contains($emptyInbox->getContent(), 'No contact messages yet')
    && str_contains($emptyInbox->getContent(), 'id="total-contact-messages" data-count="0"')
    && str_contains($emptyInbox->getContent(), '0 total in the inbox.'),
    'The empty contact inbox did not explain its state and count.');
DB::table('news_translation_reviews')->delete();
$emptyQueue = sendRequest('GET', '/admin/translations', json: false);
verify(str_contains($emptyQueue->getContent(), 'No translations awaiting review')
    && str_contains($emptyQueue->getContent(), 'Newly submitted translations will appear here when they require approval.')
    && str_contains($emptyQueue->getContent(), 'data-status-count="0"'),
    'The empty translation queue did not explain its state and counts.');
status(sendRequest('PUT', '/api/admin/profile', ['name' => 'Fixture Profile', 'description' => 'Fixture bio']), 200, 'Edit profile');
verify(json(sendRequest('GET', '/api/admin/profile'))['name'] === 'Fixture Profile', 'Profile changes were not saved.');

$category = sendRequest('POST', '/api/admin/news-categories', ['name' => 'Local News']);
status($category, 201, 'Create category');
$categoryId = json($category)['id'];
status(sendRequest('POST', '/api/admin/news-categories', ['name' => 'Local News']), 422, 'Reject duplicate category');
status(sendRequest('PUT', '/api/admin/news-categories/'.$categoryId, ['name' => 'City News']), 200, 'Rename category');

$draft = sendRequest('POST', '/api/news', [
    'title' => 'An <em>editorial</em>', 'content' => 'A searchable local report.',
    'categoryId' => $categoryId, 'featured' => true, 'status' => 'draft',
]);
status($draft, 201, 'Save draft');
$article = json($draft);
$id = $article['id'];
status(sendRequest('GET', $article['url'], json: false), 404, 'Hide draft article');
status(sendRequest('PUT', '/api/news/'.$id, ['status' => 'scheduled']), 422, 'Reject missing schedule');
$schedule = sendRequest('PUT', '/api/news/'.$id, ['status' => 'scheduled', 'publishAt' => '2026-12-08T18:30:00+05:30']);
status($schedule, 200, 'Schedule article');
verify(json($schedule)['status'] === 'scheduled', 'Expected scheduled status.');
status(sendRequest('GET', '/api/news/'.$id), 404, 'Hide article before publication');
status(sendRequest('GET', '/media/news/'.$id), 404, 'Missing image');
verify(function_exists('imagewebp'), 'Run this test with PHP GD and WebP enabled.');
$upload = static function (int $color) use ($id): void {
    $path = tempnam(sys_get_temp_dir(), 'dna-image-');
    try {
        $image = imagecreatetruecolor(8, 8);
        imagefill($image, 0, 0, $color);
        imagepng($image, $path);
        $file = new \Illuminate\Http\UploadedFile($path, 'fixture.png', 'image/png', null, true);
        status(sendRequest('POST', '/api/news/'.$id, ['_method' => 'PUT'], files: ['image' => $file]), 200, 'Upload or replace image');
    } finally {
        unlink($path);
    }
};
$upload(0xcc1111);
$firstImage = DB::table('news')->where('id', $id)->value('image');
$upload(0x1111cc);
$secondImage = DB::table('news')->where('id', $id)->value('image');
verify(is_string($firstImage) && is_string($secondImage) && $firstImage !== $secondImage, 'Image replacement did not persist.');
$publicImage = sendRequest('GET', '/media/news/'.$id);
status($publicImage, 200, 'Authorized image preview');
verify($publicImage->headers->get('Content-Type') === 'image/webp', 'Image was not normalized to WebP.');
status(sendRequest('PUT', '/api/news/'.$id, ['removeImage' => 'true']), 200, 'Remove image');
status(sendRequest('GET', '/media/news/'.$id), 404, 'Removed image');

Carbon::setTestNow('2026-12-08 13:01:00 UTC');
$page = sendRequest('GET', $article['url'], json: false);
status($page, 200, 'Publish automatically at scheduled time');
verify(str_contains($page->getContent(), '&lt;em&gt;editorial&lt;/em&gt;'), 'The article title was not escaped.');
verify(str_contains($article['url'], '/news/an-editorial-'.$id), 'Article URL is not a readable unique slug.');
status(sendRequest('GET', '/news/'.$id.'/an-emeditorialem', json: false), 200, 'Preserve legacy article URL');
status(sendRequest('GET', '/news/'.$id.'/old-slug', json: false), 301, 'Canonical article URL');

for ($index = 0; $index < 12; $index++) {
    DB::table('news')->insert([
        'title' => 'Local report '.$index, 'content' => 'Another searchable report', 'author_id' => 1,
        'status' => 'published', 'published_at' => now(), 'revision' => 1, 'category_id' => $categoryId,
    ]);
}
$search = json(sendRequest('GET', '/api/news-catalog?q=searchable&category=city-news&page=2'));
verify($search['articles']['total'] === 13 && count($search['articles']['data']) === 1, 'Search, filter or pagination failed.');
verify(count(json(sendRequest('GET', '/api/news-catalog'))['featured']) === 1, 'Featured article is missing.');
$detailHtml = sendRequest('GET', $article['url'], json: false)->getContent();
verify(str_contains($detailHtml, 'Related News'), 'Related articles are missing.');
$canonicalUrl = secure_url($article['url']);
verify(str_contains($detailHtml, 'property="og:url" content="'.$canonicalUrl.'"'), 'Missing article URL.');
verify(str_contains($detailHtml, 'https://wa.me/?text='.rawurlencode($article['title']."\nRead the full article: ".$canonicalUrl)), 'Wrong WhatsApp text.');
$sitemap = sendRequest('GET', '/sitemap.xml', json: false);
status($sitemap, 200, 'XML sitemap');
verify(str_contains($sitemap->getContent(), '<loc>https://digitalnewsassociation.com'.$article['url'].'</loc>'), 'Sitemap omits a published article.');
foreach (['/', '/news', '/about', '/the-srb', '/why-join-dna', '/members', '/board', '/contact'] as $publicPath) {
    verify(str_contains($sitemap->getContent(), '<loc>https://digitalnewsassociation.com'.$publicPath.'</loc>'), "Sitemap omits $publicPath.");
}

config(['services.dna_translation.key' => 'fixture-only']);
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::fake([
    'https://translation.googleapis.com/language/translate/v2' => \Illuminate\Support\Facades\Http::response([
        'data' => ['translations' => [['translatedText' => 'Machine headline'], ['translatedText' => 'Machine body']]],
    ]),
]);
status(sendRequest('POST', '/api/admin/news/'.$id.'/translate', ['language' => 'hi']), 200, 'Review machine translation');
status(sendRequest('POST', '/api/admin/news/'.$id.'/translate', ['language' => 'hi']), 200, 'Reuse cached machine translation');
verify(\Illuminate\Support\Facades\Http::recorded()->count() === 1, 'The draft cache called the provider more than once.');
verify(DB::table('news_translations')->where('language_code', 'hi')->doesntExist(), 'Machine preview entered the shared translations table.');
$draftReview = DB::table('news_translation_reviews')->where('language_code', 'hi')->first();
verify($draftReview?->status === 'pending', 'Machine draft is missing from the review queue.');
$queue = sendRequest('GET', '/admin/translations?language=hi&status=pending&q=Machine', json: false);
status($queue, 200, 'Filter review queue');
verify(str_contains($queue->getContent(), 'Machine headline'), 'Filtered queue omitted the matching pending translation.');
$editor = sendRequest('GET', '/admin/translations/'.$id.'?language=hi', json: false);
status($editor, 200, 'Open translation editor');
verify(str_contains($editor->getContent(), 'Machine body') && str_contains($editor->getContent(), 'A searchable local report.'), 'Review does not show both versions.');
status(sendRequest('POST', '/admin/translations/'.$id, ['action' => 'rejected', 'language' => 'hi', 'revision' => 1]), 302, 'Reject machine draft');
verify(DB::table('news_translation_reviews')->where('id', $draftReview->id)->value('status') === 'rejected', 'Reject did not update the review.');
status(sendRequest('POST', '/api/news/'.$id.'/translate', ['language' => 'hi']), 404, 'Hide cached machine preview');

DB::table('news_translations')->insert([
    'news_id' => $id, 'language_code' => 'ur', 'translated_title' => 'Machine draft', 'translated_content' => 'Draft text',
]);
status(sendRequest('POST', '/api/news/'.$id.'/translate', ['language' => 'ur']), 404, 'Hide unapproved translation');
verify(str_contains(sendRequest('GET', $article['url'].'?language=ur', json: false)->getContent(), trans('public.article_fallback', [], 'ur')), 'English fallback is missing.');
status(sendRequest('PUT', '/api/admin/news/'.$id.'/translations/ur', [
    'title' => 'منظور شدہ خبر', 'content' => 'منظور شدہ متن', 'revision' => 1,
]), 200, 'Approve translation');
$translated = sendRequest('GET', $article['url'].'?language=ur', json: false)->getContent();
verify(str_contains($translated, 'dir="rtl"') && str_contains($translated, 'منظور شدہ خبر'), 'Approved Urdu layout is missing.');
status(sendRequest('POST', '/api/news/'.$id.'/translate', ['language' => 'ur']), 200, 'Read approved translation via API');
$catalogPage = sendRequest('GET', '/news?q='.rawurlencode('منظور شدہ'), json: false);
verify(str_contains($catalogPage->getContent(), 'منظور شدہ خبر'), 'Localized search or language persistence failed.');
status(sendRequest('POST', '/admin/translations/'.$id, [
    'action' => 'pending', 'language' => 'ur', 'revision' => 1,
    'title' => 'Private replacement', 'content' => 'Private revision',
]), 302, 'Save a correction for review');
verify(json(sendRequest('POST', '/api/news/'.$id.'/translate', ['language' => 'ur']))['title'] === 'منظور شدہ خبر', 'A pending correction replaced the public text.');
status(sendRequest('POST', '/admin/translations/'.$id, [
    'action' => 'approved', 'language' => 'ur', 'revision' => 1,
    'title' => 'تم درست خبر', 'content' => 'درست متن',
]), 302, 'Approve edited translation');
verify(json(sendRequest('POST', '/api/news/'.$id.'/translate', ['language' => 'ur']))['title'] === 'تم درست خبر', 'Explicit approval did not publish the correction.');
status(sendRequest('PUT', '/api/news/'.$id, ['title' => 'Updated article']), 200, 'Edit English original');
status(sendRequest('POST', '/api/news/'.$id.'/translate', ['language' => 'ur']), 404, 'Hide stale translation');
verify(DB::table('news_translations')->where('news_id', $id)->where('language_code', 'ur')->value('translated_title') === 'تم درست خبر', 'Editing English removed a reviewed translation.');
status(sendRequest('POST', '/admin/translations/'.$id, [
    'action' => 'approved', 'language' => 'ur', 'revision' => 1,
    'title' => 'Stale', 'content' => 'Stale text',
]), 409, 'Reject stale translation approval');
status(sendRequest('DELETE', '/api/admin/news-categories/'.$categoryId), 204, 'Delete category');
verify(DB::table('news')->where('id', $id)->value('category_id') === null, 'Deleting a category altered or removed its articles.');
status(sendRequest('DELETE', '/api/news/'.$id), 204, 'Delete article');

$invalid = sendRequest('POST', '/contact', ['name' => 'Reader', 'email' => 'bad', 'message' => 'Hello']);
status($invalid, 422, 'Contact validation');
verify(json($invalid)['errors']['email'][0] === trans('public.invalid_email', [], 'ur'), 'Contact validation used the wrong locale.');
status(sendRequest('POST', '/contact', ['name' => 'Reader', 'email' => 'reader@example.test', 'message' => '<script>Reader message</script>']), 302, 'Submit contact form');
verify(DB::table('dna_contact_messages')->count() === 1, 'Contact message was not stored.');
$inbox = sendRequest('GET', '/admin/contact', json: false);
status($inbox, 200, 'Read protected contact inbox');
verify(str_contains($inbox->getContent(), '&lt;script&gt;Reader message&lt;/script&gt;'), 'The contact message was not escaped.');
$searchedInbox = sendRequest('GET', '/admin/contact?q=reader', json: false);
verify(str_contains($searchedInbox->getContent(), 'Reader</strong>')
    && str_contains($searchedInbox->getContent(), '1 total in the inbox.'),
    'Contact inbox search did not return the matching record and accurate total.');
$recentInbox = sendRequest('GET', '/admin/contact?period=7', json: false);
verify(str_contains($recentInbox->getContent(), 'Reader</strong>')
    && str_contains($recentInbox->getContent(), '1 total in the inbox.'),
    'Contact inbox date filtering omitted a recent record or misreported its total.');
$noMatchInbox = sendRequest('GET', '/admin/contact?q=not-a-real-message', json: false);
verify(str_contains($noMatchInbox->getContent(), 'No messages match these filters')
    && str_contains($noMatchInbox->getContent(), '1 total in the inbox.'),
    'Contact inbox did not explain an empty filtered result.');
for ($attempt = 0; $attempt < 3; $attempt++) {
    status(sendRequest('POST', '/contact', ['name' => 'Reader', 'email' => 'bad', 'message' => 'Hello']), 422, 'Contact validation within limit');
}
status(sendRequest('POST', '/contact', ['name' => 'Reader', 'email' => 'bad', 'message' => 'Hello']), 429, 'Isolated contact throttle');
status(sendRequest('POST', '/api/auth/logout'), 204, 'Logout');
status(sendRequest('GET', '/api/admin/news'), 401, 'Logged-out admin API');

status(sendRequest('GET', '/admin/translations/pages', json: false), 302, 'Guest page translation review');
status(sendRequest('POST', '/api/auth/login', $credentials + $captchaRequest), 200, 'Login for page review');

$provider = new \Illuminate\Http\Client\Factory();
\Illuminate\Support\Facades\Http::swap($provider);
$provider->preventStrayRequests();
$provider->fake(['https://translation.googleapis.com/language/translate/v2' => static function ($request) {
    $data = $request->data();
    foreach ($data['q'] as $source) {
        verify(!in_array($source, ['Ratnakar Goundi', 'Localview News', 'news.localview.in', 'fixture-password-only'], true),
            'Public template sent protected content to the translation provider.');
    }
    return \Illuminate\Support\Facades\Http::response(['data' => [
        'translations' => array_map(fn (string $source) => ['translatedText' => 'Fixture '.$data['target'].' '.$source], $data['q']),
    ]]);
}]);
$reviewPath = '/admin/translations/pages';
$selection = ['page' => 'index', 'language' => 'hi'];
status(sendRequest('GET', $reviewPath.'?page=index&language=hi', json: false), 200, 'Open page review');
$before = sendRequest('GET', '/?language=hi', json: false)->getContent();
verify($provider->recorded()->isEmpty(), 'A public page requested machine translation.');
status(sendRequest('POST', $reviewPath, $selection + ['action' => 'generate']), 302, 'Generate private draft');
verify($provider->recorded()->isNotEmpty(), 'Private draft generation did not use the fixture provider.');
$draft = DB::table('dna_page_translations')->where($selection)->first();
verify($draft?->status === 'pending' && $draft?->approved === null, 'A machine draft was approved automatically.');
verify(!str_contains(sendRequest('GET', '/?language=hi', json: false)->getContent(), 'Fixture hi'), 'A pending draft reached the public page.');
verify(!str_contains(sendRequest('GET', '/api/site-translations?page=index&language=hi')->getContent(), 'Fixture hi'), 'A pending draft reached the public labels API.');
$slots = app(\App\Services\PageTranslations::class)->slots('index', 'hi');
$entry = array_key_first($slots);
status(sendRequest('POST', $reviewPath, $selection + ['action' => 'approved', 'entries' => [$entry => 'समीक्षित सार्वजनिक पाठ']]), 302, 'Approve reviewed page text');
$translated = html_entity_decode(sendRequest('GET', '/?language=hi', json: false)->getContent(), ENT_QUOTES, 'UTF-8');
verify(str_contains($translated, 'समीक्षित सार्वजनिक पाठ'), 'Approved text is missing from the public template.');
verify(str_contains($translated, trans('public.page_fallback', [], 'hi')), 'A partial approval hid the fallback notice.');
status(sendRequest('POST', $reviewPath, $selection + ['action' => 'pending', 'entries' => [$entry => 'Private correction']]), 302, 'Save page correction');
status(sendRequest('POST', $reviewPath, $selection + ['action' => 'rejected']), 302, 'Reject page correction');
$after = html_entity_decode(sendRequest('GET', '/?language=hi', json: false)->getContent(), ENT_QUOTES, 'UTF-8');
verify(str_contains($after, 'समीक्षित सार्वजनिक पाठ') && !str_contains($after, 'Private correction'), 'Rejecting a draft altered the approval.');
$english = html_entity_decode(sendRequest('GET', '/?language=en', json: false)->getContent(), ENT_QUOTES, 'UTF-8');
verify(str_contains($english, $slots[$entry]) && !str_contains($before, 'समीक्षित सार्वजनिक पाठ'), 'The English source changed.');
$translatedMembers = sendRequest('GET', '/members?language=hi', json: false);
status($translatedMembers, 200, 'Localize member template');
verify(str_contains($translatedMembers->getContent(), 'Localview News'), 'Member portal names were changed.');

$newPassword = '  fixture-new-password  ';
$previousHash = DB::table('users')->value('password');
status(sendRequest('PUT', '/api/admin/password', ['currentPassword' => $password, 'newPassword' => $newPassword]), 204, 'Change password');
status(sendRequest('GET', '/api/admin/news'), 401, 'Password change revoked session');
$updatedHash = DB::table('users')->value('password');
verify($previousHash !== $updatedHash && password_verify($newPassword, $updatedHash)
    && !password_verify(trim($newPassword), $updatedHash), 'Password change must preserve significant whitespace and store a bcrypt hash.');

require __DIR__.'/newsroom.php';

$database = $mariaDb ? 'disposable MariaDB' : 'isolated SQLite';
echo "Passed Laravel news, scheduling, ten-language templates, locale persistence, RTL, translation review, contact and authentication tests ($database).\n";
