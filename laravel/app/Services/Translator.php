<?php
namespace App\Services;

use Illuminate\Support\Facades\Http;

class Translator
{
    public const LANGUAGES = ['en','te','hi','ta','kn','ml','mr','bn','ur','gu'];

    public function texts(array $texts, string $language, int $batchSize = 4): array
    {
        $key = trim((string) config('services.dna_translation.key'));
        abort_if($key === '', 503, 'The translation provider is not configured.');
        $result = [];
        foreach (array_chunk($texts, $batchSize) as $batch) {
            try {
                $reply = Http::withHeaders(['X-Goog-Api-Key' => $key])->connectTimeout(5)->timeout(20)
                    ->post('https://translation.googleapis.com/language/translate/v2',
                        ['q' => array_values($batch), 'target' => $language, 'format' => 'text']);
                $values = $reply->json('data.translations');
            } catch (\Throwable) {
                abort(502, 'The translation service could not be reached.');
            }
            abort_unless($reply->successful() && is_array($values) && count($values) === count($batch), 502, 'The translation service could not complete the request.');
            foreach ($values as $value) {
                abort_unless(is_string($value['translatedText'] ?? null), 502, 'The translation response was incomplete.');
                $result[] = $value['translatedText'];
            }
        }
        return $result;
    }

    public function article(string $title, string $content, string $language): array
    {
        $plain = ArticleContent::plain($content);
        $parts = preg_split('/(\s+)/u', $plain, -1, PREG_SPLIT_DELIM_CAPTURE);
        $pieces = [$title];
        $separators = [];
        $chunk = '';
        foreach ($parts as $part) {
            if (mb_strlen($chunk.$part) > 4000 && $chunk !== '') {
                $pieces[] = rtrim($chunk);
                $separators[] = substr($chunk, strlen(rtrim($chunk)));
                $chunk = '';
            }
            while (mb_strlen($part) > 4000) {
                $pieces[] = mb_substr($part, 0, 4000);
                $separators[] = '';
                $part = mb_substr($part, 4000);
            }
            $chunk .= $part;
        }
        if ($chunk !== '') $pieces[] = $chunk;
        $output = $this->texts($pieces, $language);
        $translatedTitle = array_shift($output);
        $translatedBody = '';
        foreach ($output as $index => $value) $translatedBody .= $value.($separators[$index] ?? '');
        return ['title' => $translatedTitle, 'content' => $translatedBody];
    }
}

