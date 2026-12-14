<?php
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\ArticleContent;
use App\Services\Translator;
use App\Services\PageTranslations;
use App\Http\Controllers\WebsiteController;
use Illuminate\Http\Request as WebRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

config(['services.dna_translation.key' => 'fixture-only', 'cache.default' => 'array']);
Http::preventStrayRequests();
Http::fake(['https://translation.googleapis.com/language/translate/v2' => function (Request $request) {
    if (!$request->hasHeader('X-Goog-Api-Key', 'fixture-only')) throw new RuntimeException('Missing provider header.');
    $data = $request->data();
    if ($data['format'] !== 'text' || !in_array($data['target'], Translator::LANGUAGES, true)) {
        throw new RuntimeException('Invalid translation payload.');
    }
    return Http::response(['data' => ['translations' => array_map(fn ($text) => ['translatedText' => $text], $data['q'])]]);
}]);
$provider = new Translator;
foreach (Translator::LANGUAGES as $language) {
    $result = $provider->article('Title', ArticleContent::pack("## Heading\n**Original content**", 'markdown'), $language);
    if ($result !== ['title' => 'Title', 'content' => "Heading\nOriginal content"]) throw new RuntimeException('Unexpected output.');
}
$website = new WebsiteController;
$beforeInterface = Http::recorded()->count();
$interface = $website->publicLabels(WebRequest::create('/api/site-translations?page=public-interface&language=ur'), new PageTranslations())->getData(true);
if (!isset($interface['News'], $interface['Send message']) || Http::recorded()->count() !== $beforeInterface) {
    throw new RuntimeException('Public interface labels must be available without a translation provider.');
}
$admin = $website->adminLabels(WebRequest::create('/api/admin/site-translations?page=admin&language=ur'), $provider)->getData(true);
if (!isset($admin['Dashboard'], $admin['Manage News'])) throw new RuntimeException('Admin template strings are missing.');
config(['services.dna_translation.key' => '']);
try {
    $provider->article('Title', 'Content', 'te');
    throw new RuntimeException('Expected missing-key error.');
} catch (HttpExceptionInterface $error) {
    if ($error->getStatusCode() !== 503) throw $error;
}
echo "Passed translation-provider request, article format, public/admin template coverage and missing-key tests.\n";

