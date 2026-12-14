<?php
namespace App\Http\Controllers;

use App\Models\News;
use App\Services\ArticleContent;
use App\Services\NewsTranslations;
use App\Services\Translator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TranslationController
{
    private function cacheTable(int $id, string $language)
    {
        return DB::table('news_translations')->where('news_id', $id)->where('language_code', $language);
    }

    private function findNews(int $id, bool $admin, bool $lock = false): News
    {
        $query = $admin ? News::query() : News::published();
        if ($lock) $query->lockForUpdate();
        return $query->select('id', 'title', 'content', 'revision')->findOrFail($id);
    }

    public function publicArticle(Request $request, NewsTranslations $translations, int $id)
    {
        $data = $request->validate([
            'language' => ['required', Rule::in(Translator::LANGUAGES)],
            'revision' => 'sometimes|integer|min:1',
        ]);

        return DB::transaction(function () use ($id, $data, $translations) {
            $news = $this->findNews($id, false, true);
            abort_if(isset($data['revision']) && (int) $data['revision'] !== $news->revision, 409, 'The original article changed.');
            if ($data['language'] === 'en') {
                return ['title' => $news->title, 'content' => ArticleContent::plain($news->content)];
            }
            $approved = $translations->approved($id, $data['language'], (int) $news->revision);
            abort_unless($approved, 404, 'An approved translation is unavailable.');
            return ['title' => $approved->translated_title, 'content' => $approved->translated_content];
        });
    }


    public function enqueue(Request $request, Translator $provider, int $id)
    {
        $data = $request->validate([
            'language' => ['required', Rule::in(array_diff(Translator::LANGUAGES, ['en']))],
            'revision' => 'required|integer|min:1',
        ]);
        try {
            $this->article($request, $provider, $id);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
            if (!in_array($error->getStatusCode(), [502, 503], true)) throw $error;
            return redirect()->route('translation.review', ['id' => $id, 'language' => $data['language']])
                ->withErrors(['translation' => $error->getMessage()]);
        }

        return redirect()->route('translation.review', ['id' => $id, 'language' => $data['language']]);
    }

    public function draftArticle(Request $request, Translator $provider, int $id)
    {
        return $this->article($request, $provider, $id);
    }

    private function article(Request $request, Translator $provider, int $id)
    {
        $data = $request->validate(['language' => ['required', Rule::in(Translator::LANGUAGES)], 'revision' => 'sometimes|integer|min:1']);
        $language = $data['language'];
        $news = $this->findNews($id, true);
        abort_if(isset($data['revision']) && (int) $data['revision'] !== $news->revision, 409, 'Reopen the article to translate its latest version.');
        if ($language === 'en') {
            return ['title' => $news->title, 'content' => ArticleContent::plain($news->content)];
        }
        $key = "dna-translation-draft:$id:{$news->revision}:$language";
        return Cache::lock($key.':lock', 120)->block(20, function () use ($key, $news, $id, $language, $provider) {
            $identity = ['news_id' => $id, 'language_code' => $language, 'source_revision' => $news->revision];
            $review = DB::table('news_translation_reviews')->where($identity)->first();
            if ($review) return ['title' => $review->title, 'content' => $review->content];

            $stored = $this->cacheTable($id, $language)->where('source_revision', $news->revision)->first();
            if ($stored) return ['title' => $stored->translated_title, 'content' => $stored->translated_content];

            $result = Cache::remember($key, now()->addDays(7), fn () => $provider->article($news->title, $news->content, $language));
            return DB::transaction(function () use ($news, $id, $identity, $result) {
                abort_if($this->findNews($id, true, true)->revision !== $news->revision, 409, 'The original article changed.');
                $review = DB::table('news_translation_reviews')->where($identity)->first();
                if ($review) return ['title' => $review->title, 'content' => $review->content];
                DB::table('news_translation_reviews')->insert($identity + $result + [
                    'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
                return $result;
            });
        });
    }

    public function preview(Request $request, Translator $provider)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'content' => 'required|string|max:100000',
            'contentFormat' => 'sometimes|in:markdown,text', 'language' => ['required', Rule::in(Translator::LANGUAGES)],
        ]);
        return $provider->article($data['title'], ArticleContent::pack($data['content'], $data['contentFormat'] ?? 'text'), $data['language']);
    }

    public function listing(int $id)
    {
        return DB::table('news_translations')->where('news_id', $id)->orderBy('language_code')->pluck('language_code');
    }

    public function save(Request $request, NewsTranslations $translations, int $id, string $language)
    {
        abort_unless($language !== 'en' && in_array($language, Translator::LANGUAGES, true), 422, 'Choose a language other than the original English.');
        $data = $request->validate(['title' => 'required|string|max:1000', 'content' => 'required|string|max:250000', 'revision' => 'required|integer|min:1']);
        DB::transaction(function () use ($id, $language, $data, $translations) {
            abort_if($this->findNews($id, true, true)->revision !== (int) $data['revision'], 409, 'The original article changed.');
            $revision = (int) $data['revision'];
            $translations->publish($id, $language, $revision, $data['title'], $data['content']);
            DB::table('news_translation_reviews')->updateOrInsert(
                ['news_id' => $id, 'language_code' => $language, 'source_revision' => $revision],
                ['title' => $data['title'], 'content' => $data['content'], 'status' => 'approved', 'updated_at' => now()]
            );
        });
        return ['title' => $data['title'], 'content' => $data['content']];
    }
}

