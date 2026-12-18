<?php
namespace App\Http\Controllers;

use App\Http\Requests\ArticleRequest;
use App\Models\News;
use App\Models\NewsCategory;
use App\Services\ArticleContent;
use App\Services\ImageUpload;
use App\Services\NewsTranslations;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NewsController
{
    private function slug(News $news): string
    {
        return (Str::slug(strip_tags($news->title)) ?: 'article').'-'.$news->id;
    }

    private function records()
    {
        return News::query()->select('news.id', 'news.title', 'news.content', 'news.status', 'news.revision',
            'news.author_id', 'news.published_at', 'news.created_at', 'news.updated_at', 'news.category_id', 'news.is_featured', 'news_categories.name as category_name', 'news_categories.slug as category_slug')
            ->selectRaw('COALESCE(admin_profiles.admin_name, users.name) AS author, news.image IS NOT NULL AS hasImage, admin_profiles.profile_photo IS NOT NULL AS hasAuthorPhoto')
            ->join('users', 'users.id', '=', 'news.author_id')
            ->leftJoin('admin_profiles', 'admin_profiles.user_id', '=', 'users.id')
            ->leftJoin('news_categories', 'news_categories.id', '=', 'news.category_id');
    }

    private function representation(News $news): array
    {
        return [
            'id' => $news->id, 'title' => $news->title, ...ArticleContent::unpack($news->content),
            'summary' => Str::limit(Str::squish(ArticleContent::plain($news->content)), 180),
            'authorId' => $news->author_id, 'author' => $news->author,
            'status' => $news->status === 'published' && $news->published_at?->isFuture() ? 'scheduled' : $news->status,
            'revision' => $news->revision, 'featured' => (bool) $news->is_featured,
            'categoryId' => $news->category_id, 'category' => $news->category_name, 'categorySlug' => $news->category_slug,
            'url' => route('news.clean', ['slug' => $this->slug($news)], false),
            'publishedAt' => $news->published_at?->toISOString(), 'createdAt' => $news->created_at?->toISOString(),
            'updatedAt' => $news->updated_at?->toISOString(),
            'imageUrl' => $news->hasImage ? '/media/news/'.$news->id : null,
            'authorPhotoUrl' => $news->hasAuthorPhoto ? '/media/authors/'.$news->author_id : null,
        ];
    }

    public function listing()
    {
        return $this->records()->published()->orderByDesc('news.published_at')->orderByDesc('news.id')->get()->map($this->representation(...));
    }

    private function viewsKey(int $id): string
    {
        return 'dna:views:'.now('Asia/Kolkata')->toDateString().':'.$id;
    }

    public function catalog(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:160',
            'category' => 'nullable|string|max:120',
            'page' => 'nullable|integer|min:1',
        ]);
        $published = $this->records()->published()->orderByDesc('news.published_at')->orderByDesc('news.id');
        $articles = clone $published;
        if (!empty($filters['category'])) {
            $articles->where('news_categories.slug', $filters['category']);
        }
        if (isset($filters['q']) && trim($filters['q']) !== '') {
            $keyword = '%'.strtr(trim($filters['q']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $language = app()->getLocale();
            $articles->where(function ($query) use ($keyword, $language) {
                $query->whereRaw("news.title LIKE ? ESCAPE '!'", [$keyword])
                    ->orWhereRaw("news.content LIKE ? ESCAPE '!'", [$keyword]);
                if ($language !== 'en') {
                    $query->orWhereExists(fn ($translation) => $translation->selectRaw('1')->from('news_translations')
                        ->whereColumn('news_translations.news_id', 'news.id')
                        ->whereColumn('news_translations.source_revision', 'news.revision')
                        ->where('language_code', $language)->whereNotNull('approved_at')
                        ->where(fn ($text) => $text->whereRaw("translated_title LIKE ? ESCAPE '!'", [$keyword])
                            ->orWhereRaw("translated_content LIKE ? ESCAPE '!'", [$keyword])));
                }
            });
        }

        $page = $articles->paginate(12);
        $counts = Cache::many($page->getCollection()->map(fn($item)=>$this->viewsKey($item->id))->all());
        return [
            'topics' => NewsCategory::whereIn('id', News::published()->select('category_id'))->orderBy('name')->get(['name','slug']),
            'articles' => $page->through(fn($item)=>$this->representation($item) + [
                'readsToday'=>(int)($counts[$this->viewsKey($item->id)] ?? 0),
            ]),
            'featured' => empty($filters['q']) && empty($filters['category']) && (int) ($filters['page'] ?? 1) === 1
                ? $published->where('news.is_featured', true)->limit(3)->get()->map($this->representation(...))
                : [],
        ];
    }

    public function index(Request $request, NewsTranslations $translations)
    {
        $catalog = $this->catalog($request);
        $language = app()->getLocale();
        $catalog['articles']->withQueryString()->setCollection(collect($translations->forCards($catalog['articles']->items(), $language)));
        $catalog['featured'] = $translations->forCards($catalog['featured'], $language);
        $catalog['categories'] = NewsCategory::orderBy('name')->get(['name', 'slug']);

        return view('news.index', $catalog);
    }

    public function article(Request $request, NewsTranslations $translations, int $id, string $slug)
    {
        $news = $this->records()->published()->addSelect('news.image')->where('news.id', $id)->firstOrFail();
        $article = $this->representation($news);
        if ($slug !== (Str::slug($news->title) ?: 'article')) {
            $requested = $request->query('language');
            $query = is_string($requested) && isset(config('news.languages')[$requested]) ? '?'.http_build_query(['language' => $requested]) : '';
            return redirect($article['url'].$query, 301);
        }
        if (!$request->user() && !$request->isMethod('HEAD')) {
            $key = $this->viewsKey($id);
            if (!$request->session()->has($key)) {
                Cache::add($key, 0, now()->addDay());
                Cache::increment($key);
                $request->session()->put($key, true);
            }
        }
        $related = $this->records()->published()->where('news.id', '<>', $id);
        if ($news->category_id !== null) {
            $related->orderByRaw('CASE WHEN news.category_id = ? THEN 0 ELSE 1 END', [$news->category_id]);
        }
        $related = $related->orderByDesc('news.published_at')->orderByDesc('news.id')
            ->limit(3)->get()->map($this->representation(...));

        $language = app()->getLocale();
        $translation = $language === 'en' ? null : $translations->approved($id, $language, $article['revision']);

        $related = $translations->forCards($related, $language);
        $preview = $article['imageUrl']
            ? \App\Services\NewsPreview::metadata($news->image)
            : null;
        return view('news.article', compact('article', 'related', 'language', 'translation', 'preview'));
    }

    public function articleBySlug(Request $request, NewsTranslations $translations, string $slug)
    {
        abort_unless(preg_match('/-(\\d+)$/', $slug, $matches), 404);
        $id = (int) $matches[1];
        $news = $this->records()->published()->where('news.id', $id)->firstOrFail();
        $expected = $this->slug($news);
        abort_unless($slug === $expected, 404);

        return $this->article($request, $translations, $id, Str::slug($news->title) ?: 'article');
    }

    public function details(int $id)
    {
        return $this->representation($this->records()->published()->where('news.id', $id)->firstOrFail());
    }

    public function adminListing()
    {
        return $this->records()->orderByDesc('news.updated_at')->orderByDesc('news.id')->get()->map($this->representation(...));
    }

    public function save(ArticleRequest $request, ImageUpload $images, ?int $id = null)
    {
        $data = $request->validated();
        $access = $request->user()->access;
        abort_unless($access->allows($id ? 'edit' : 'create'), 403);
        if (!$access->owner() && (!$id || array_key_exists('categoryId', $data))) {
            abort_unless(isset($data['categoryId']) && NewsCategory::whereKey($data['categoryId'])->exists(), 403);
        }
        $image = $images->encode($request);
        $remove = $request->boolean('removeImage');
        abort_if($remove && $image !== null, 422, 'Choose replacement or removal.');
        $news = DB::transaction(function () use ($id, $data, $request, $image, $remove) {
            $news = $id ? News::lockForUpdate()->findOrFail($id) : new News(['author_id' => $request->user()->id, 'revision' => 1, 'status' => 'draft']);
            if (!$request->user()->access->allows('publish')) {
                abort_if($news->status === 'published' || ($data['status'] ?? 'draft') !== 'draft'
                    || array_key_exists('featured', $data), 403);
            }
            $oldTitle = $news->title;
            $oldContent = $news->content;
            $oldStatus = $news->status;
            if (isset($data['title'])) $news->title = $data['title'];
            if (isset($data['content'])) $news->content = ArticleContent::pack($data['content'], $data['contentFormat'] ?? 'text');
            if (array_key_exists('categoryId', $data)) $news->category_id = $data['categoryId'];
            if (array_key_exists('featured', $data)) $news->is_featured = $request->boolean('featured');
            $status = $data['status'] ?? null;
            if ($status !== null) $news->status = $status === 'draft' ? 'draft' : 'published';
            if ($image !== null || $remove) $news->image = $image;
            if ($news->status === 'draft') $news->published_at = null;
            elseif ($status === 'scheduled') {
                $publishAt = Carbon::parse($data['publishAt'])->setTimezone(config('app.timezone'));
                if (!$publishAt->isFuture()) {
                    throw ValidationException::withMessages(['publishAt' => 'Choose a future publication time.']);
                }
                $news->published_at = $publishAt;
            } elseif ($status === 'published' && ($oldStatus !== 'published' || !$news->published_at || $news->published_at->isFuture())) {
                $news->published_at = now();
            }
            if ($id && ($oldTitle !== $news->title || $oldContent !== $news->content)) {
                $news->revision++;
            }
            $news->save();
            return $news;
        });
        return response()->json($this->representation($this->records()->where('news.id', $news->id)->firstOrFail()), $id ? 200 : 201);
    }

    public function delete(int $id)
    {
        abort_unless(request()->user()->access->allows('delete'), 403);
        News::findOrFail($id)->delete();
        return response()->noContent();
    }
}

