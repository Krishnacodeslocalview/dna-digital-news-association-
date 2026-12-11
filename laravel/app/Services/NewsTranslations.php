<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NewsTranslations
{
    public function forCards(iterable $entries, string $language): array
    {
        $cards = collect($entries)->keyBy('id');
        if ($language === 'en' || $cards->isEmpty()) return $cards->values()->all();

        $translations = $this->publicQuery($language)->whereIn('news_id', $cards->keys())->get()->keyBy('news_id');
        return $cards->map(function (array $entry) use ($translations, $language) {
            $translated = $translations->get($entry['id']);
            if ($translated && (int) $translated->source_revision === (int) $entry['revision']) {
                $entry['title'] = $translated->translated_title;
                $entry['summary'] = Str::limit(Str::squish($translated->translated_content), 180);
                $entry['language'] = $language;
            }
            return $entry;
        })->values()->all();
    }

    public function approved(int $id, string $language, ?int $revision = null): ?object
    {
        $query = $this->publicQuery($language)->where('news_id', $id);
        if ($revision !== null) $query->where('news_translations.source_revision', $revision);
        return $query->first();
    }

    private function publicQuery(string $language)
    {
        return DB::table('news_translations')->join('news', 'news.id', '=', 'news_translations.news_id')
            ->where('language_code', $language)->whereNotNull('approved_at')
            ->whereColumn('news.revision', 'news_translations.source_revision')
            ->select('news_id', 'news_translations.source_revision', 'translated_title', 'translated_content');
    }

    public function publish(int $id, string $language, int $revision, string $title, string $content): void
    {
        DB::table('news_translations')->updateOrInsert(['news_id' => $id, 'language_code' => $language], [
            'translated_title' => $title, 'translated_content' => $content, 'approved_at' => now(),
            'source_revision' => $revision,
        ]);
    }
}
