<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Send a POST request to translate an article.']);
}

$mediaType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($mediaType !== 'application/json') {
    respond(415, ['error' => 'Send the translation request as JSON.']);
}

$requestBody = file_get_contents('php://input', false, null, 0, 65537);
if ($requestBody === false || strlen($requestBody) > 65536) {
    respond(413, ['error' => 'The translation request is too large.']);
}

$request = json_decode($requestBody, true);
$index = $request['articleIndex'] ?? null;
$language = $request['language'] ?? null;
$languages = ['en', 'te', 'hi', 'ta', 'kn', 'ml', 'mr', 'bn', 'ur', 'gu'];
if (!is_int($index) || $index < 0 || !in_array($language, $languages, true)
    || !is_string($request['title'] ?? null) || !is_string($request['publishedAt'] ?? null)) {
    respond(400, ['error' => 'Choose a published article and a supported language.']);
}

// Resolve the text from the public feed so this endpoint accepts only published DNA news.
$feed = @file_get_contents(__DIR__ . '/news.json');
$articles = $feed === false ? null : json_decode($feed, true);
if (!is_array($articles) || !array_is_list($articles)) {
    respond(503, ['error' => 'Published news is temporarily unavailable.']);
}

$article = $articles[$index] ?? null;
$publishedAt = $article['publishedAt'] ?? null;
$publishedTime = is_string($publishedAt) ? strtotime($publishedAt) : false;
if (($article['status'] ?? null) !== 'published' || $publishedTime === false || $publishedTime > time()
    || ($article['title'] ?? null) !== $request['title'] || $publishedAt !== $request['publishedAt']
    || !is_string($article['content'] ?? null)) {
    respond(404, ['error' => 'This article is no longer available for translation.']);
}

$key = getenv('DNA_TRANSLATION_API_KEY');
if (!$key || !extension_loaded('curl') || !extension_loaded('mbstring')) {
    respond(503, ['error' => 'The news translation service is currently unavailable.']);
}

// Keep long articles within provider limits, preferring paragraph and word boundaries.
function translateText(string $text, string $language, string $key, float $deadline): string
{
    $translated = '';
    while ($text !== '') {
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) {
            respond(504, ['error' => 'Translation timed out. Please try again.']);
        }

        $chunk = mb_strcut($text, 0, 16000, 'UTF-8');
        if (strlen($chunk) < strlen($text)) {
            $boundary = strrpos($chunk, "\n");
            if ($boundary === false || $boundary < 8000) {
                $boundary = strrpos($chunk, ' ');
            }
            if ($boundary !== false && $boundary >= 8000) {
                $chunk = substr($chunk, 0, $boundary);
            }
        }
        $text = substr($text, strlen($chunk));
        preg_match('/\A(\s*)(.*?)(\s*)\z/su', $chunk, $parts);
        [, $leading, $body, $trailing] = $parts;
        if ($body === '') {
            $translated .= $chunk;
            continue;
        }

        $connection = curl_init('https://translation.googleapis.com/language/translate/v2');
        curl_setopt_array($connection, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['q' => [$body], 'target' => $language, 'format' => 'text'], JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8', 'X-Goog-Api-Key: ' . $key],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT_MS => max(1, (int) ($remaining * 1000)),
        ]);
        $result = curl_exec($connection);
        $status = curl_getinfo($connection, CURLINFO_RESPONSE_CODE);
        curl_close($connection);

        $data = is_string($result) ? json_decode($result, true) : null;
        $translation = $data['data']['translations'][0]['translatedText'] ?? null;
        if ($status !== 200 || !is_string($translation) || $translation === '') {
            respond(502, ['error' => 'The translation service could not translate this article. Please try again.']);
        }
        $translated .= $leading . $translation . $trailing;
    }
    return $translated;
}

$deadline = microtime(true) + 25;
respond(200, [
    'title' => translateText($article['title'], $language, $key, $deadline),
    'content' => translateText($article['content'], $language, $key, $deadline),
]);
