@extends('admin.layout')
@section('title', 'Translation Review')
@section('content')
<div class="dashboard-heading">
    <div><h1>Translation Review</h1><p>Review article translations before they are published.</p></div>
    <a class="btn btn-outline-dark" href="{{ route('translation.pages') }}">Review public page translations</a>
</div>
<dl class="admin-metrics">
    <div><i class="fas fa-language" aria-hidden="true"></i><dt>Pending translations</dt><dd id="review-count-pending" data-status-count="{{ $counts['pending'] }}">{{ $counts['pending'] }}</dd></div>
    <div><i class="fas fa-check-circle" aria-hidden="true"></i><dt>Approved translations</dt><dd id="review-count-approved" data-status-count="{{ $counts['approved'] }}">{{ $counts['approved'] }}</dd></div>
    <div><i class="fas fa-times-circle" aria-hidden="true"></i><dt>Rejected translations</dt><dd id="review-count-rejected" data-status-count="{{ $counts['rejected'] }}">{{ $counts['rejected'] }}</dd></div>
</dl>
<p class="muted">Counts include reviews for the current article revision. Older revisions are available in the status filter.</p>
<form method="get" class="news-filters" role="search">
    <label>Search <input type="search" name="q" maxlength="160" value="{{ request('q') }}"></label>
    <label>Language <select name="language">
        <option value="">All languages</option>
        @foreach (config('news.languages') as $code => $name)
            @continue($code === 'en')
            <option value="{{ $code }}" lang="{{ $code }}" @selected(request('language') === $code)>{{ $name }}</option>
        @endforeach
    </select></label>
    <label>Status <select name="status">
        @foreach (['pending' => 'Pending review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'stale' => 'Older revisions', 'all' => 'All statuses'] as $value => $label)
            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
    </select></label>
    <button class="btn btn-primary" type="submit">Filter reviews</button>
</form>
<section aria-labelledby="queue-heading">
    <div class="dashboard-heading"><div><h2 id="queue-heading">Reviews</h2><p>{{ $reviews->total() }} reviews match the selected filters.</p></div></div>
    <div class="dashboard-columns">
        @forelse ($reviews as $review)
            <article class="admin-card">
                <h3>{{ $review->original_title }}</h3>
                <p lang="{{ $review->language_code }}" dir="auto">{{ $review->title }}</p>
                <p>{{ config('news.languages')[$review->language_code] ?? $review->language_code }}
                    · {{ (int) $review->source_revision === (int) $review->current_revision ? ucfirst($review->status) : 'Older revision' }}</p>
                <a class="btn btn-outline-dark" href="{{ route('translation.review', ['id' => $review->news_id, 'language' => $review->language_code]) }}">Review translation</a>
            </article>
        @empty
            @if ($status === 'pending' && $counts['pending'] === 0 && !request()->filled('q') && !request()->filled('language'))
                <div class="admin-empty-state" role="status">
                    <i class="fas fa-language" aria-hidden="true"></i>
                    <h2>No translations awaiting review</h2>
                    <p>Newly submitted translations will appear here when they require approval.</p>
                    <a class="btn btn-outline-dark" href="{{ route('translation.queue') }}"><i class="fas fa-sync-alt" aria-hidden="true"></i> Refresh queue</a>
                </div>
            @else
                <div class="admin-empty-state" role="status">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <h2>No reviews match these filters</h2>
                    <p>Try a different search, language, or status.</p>
                    <a class="btn btn-outline-dark" href="{{ route('translation.queue', ['status' => 'all']) }}">Show all reviews</a>
                </div>
            @endif
        @endforelse
    </div>
    <nav class="pagination" aria-label="Review pages">
        @if ($reviews->previousPageUrl()) <a href="{{ $reviews->previousPageUrl() }}">Previous</a> @endif
        @if ($reviews->hasPages()) <span>Page {{ $reviews->currentPage() }} of {{ $reviews->lastPage() }}</span> @endif
        @if ($reviews->nextPageUrl()) <a href="{{ $reviews->nextPageUrl() }}">Next</a> @endif
    </nav>
</section>
<section aria-labelledby="open-heading">
    <div class="dashboard-heading"><div><h2 id="open-heading">Open an article for translation</h2></div></div>
    @if ($articles->isEmpty())
        <p class="admin-empty-state">Create an article before requesting an article translation. <a class="btn btn-primary" href="/admin#editor">Create an article</a></p>
    @else
    <form action="/admin/translations/open" method="get" class="news-filters">
        <label>Article <select name="article" required><option value="">Choose an article</option>
            @foreach ($articles as $article) <option value="{{ $article->id }}">{{ $article->title }}</option> @endforeach
        </select></label>
        <label>Language <select name="language" required><option value="">Choose a language</option>
            @foreach (config('news.languages') as $code => $name)
                @continue($code === 'en')
                <option value="{{ $code }}" lang="{{ $code }}">{{ $name }}</option>
            @endforeach
        </select></label>
        <button class="btn btn-primary" type="submit">Open translation</button>
    </form>
    @endif
</section>
@endsection
