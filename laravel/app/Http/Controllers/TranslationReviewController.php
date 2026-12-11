<?php

namespace App\Http\Controllers;

use App\Models\News;
use App\Services\ArticleContent;
use App\Services\NewsTranslations;
use App\Services\Translator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TranslationReviewController
{
    public function index(Request $request)
    {
        $languages = array_diff(Translator::LANGUAGES, ['en']);
        $data = $request->validate([
            'language' => ['nullable', Rule::in($languages)],
            'status' => 'nullable|in:pending,approved,rejected,stale,all',
            'q' => 'nullable|string|max:160',
        ]);
        $status = $data['status'] ?? 'pending';
        $query = DB::table('news_translation_reviews as review')->join('news', 'news.id', '=', 'review.news_id')
            ->select('review.*', 'news.title as original_title', 'news.revision as current_revision');
        if ($status === 'stale') {
            $query->whereColumn('review.source_revision', '<>', 'news.revision');
        } elseif ($status !== 'all') {
            $query->where('review.status', $status)->whereColumn('review.source_revision', '=', 'news.revision');
        }
        if (!empty($data['language'])) $query->where('review.language_code', $data['language']);
        if (($data['q'] ?? '') !== '') {
            $term = '%'.strtr($data['q'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($search) => $search->whereRaw("news.title LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("review.title LIKE ? ESCAPE '!'", [$term]));
        }
        $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
        $countRows = DB::table('news_translation_reviews as review')
            ->join('news', 'news.id', '=', 'review.news_id')
            ->whereColumn('review.source_revision', '=', 'news.revision')
            ->select('review.status', DB::raw('COUNT(*) as total'))
            ->groupBy('review.status')
            ->get();
        foreach ($countRows as $row) {
            if (array_key_exists($row->status, $counts)) $counts[$row->status] = (int) $row->total;
        }
        $reviews = $query->orderByDesc('review.updated_at')->orderByDesc('review.id')->paginate(20)->withQueryString();
        $articles = News::orderByDesc('updated_at')->get(['id', 'title']);
        return response()->view('translations.index', compact('reviews', 'articles', 'status', 'counts'))
            ->header('Cache-Control', 'no-store');
    }

    public function open(Request $request, int $id)
    {
        $data = $request->validate(['language' => ['required', Rule::in(array_diff(Translator::LANGUAGES, ['en']))]]);
        $news = News::findOrFail($id);
        $language = $data['language'];
        $review = DB::table('news_translation_reviews')->where([
            'news_id' => $id, 'source_revision' => $news->revision, 'language_code' => $language,
        ])->first();
        $previous = DB::table('news_translations')->where(['news_id' => $id, 'language_code' => $language])->first();
        return response()->view('translations.edit', [
            'news' => $news, 'language' => $language, 'review' => $review, 'previous' => $previous,
            'original' => ArticleContent::plain($news->content),
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, NewsTranslations $translations, int $id)
    {
        $data = $request->validate([
            'language' => ['required', Rule::in(array_diff(Translator::LANGUAGES, ['en']))],
            'revision' => 'required|integer|min:1',
            'action' => 'required|in:pending,approved,rejected',
            'title' => 'required_unless:action,rejected|nullable|string|max:1000',
            'content' => 'required_unless:action,rejected|nullable|string|max:250000',
        ]);
        DB::transaction(function () use ($id, $data, $translations) {
            $news = News::lockForUpdate()->findOrFail($id);
            abort_unless((int) $news->revision === (int) $data['revision'], 409, 'The original article changed. Reopen the current revision.');
            $key = ['news_id' => $id, 'source_revision' => $news->revision, 'language_code' => $data['language']];
            $review = DB::table('news_translation_reviews')->where($key)->first();
            abort_if($data['action'] === 'rejected' && $review?->status !== 'pending', 422, 'Only a pending review can be rejected.');

            DB::table('news_translation_reviews')->updateOrInsert($key, [
                'title' => $data['action'] === 'rejected' ? $review->title : $data['title'],
                'content' => $data['action'] === 'rejected' ? $review->content : $data['content'],
                'status' => $data['action'], 'updated_at' => now(),
            ]);
            if ($data['action'] === 'approved') {
                $translations->publish($id, $data['language'], (int) $news->revision, $data['title'], $data['content']);
            }
        });
        return redirect()->route('translation.review', ['id' => $id, 'language' => $data['language']]);
    }
}
