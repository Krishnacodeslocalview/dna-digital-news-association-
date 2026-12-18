@extends('news.layout')
@section('title', __('public.news'))
@section('description', 'Read reporting, announcements and updates from the Digital News Association and its network of digital news publishers.')
@section('content')
@php($emptyNews = $articles->total() === 0 && !request()->filled('q') && !request()->filled('category'))
@php($lead = count($featured) ? $featured[0] : $articles->first())
<div class="dna-news-container dna-listing-content">
@if ($lead)
<aside class="dna-news-breaking-strip" aria-label="{{ __('public.latest') }}">
    <span class="dna-news-breaking-label" data-ui-label>{{ __('public.latest') }}</span>
    <a class="dna-news-breaking-link" href="{{ $lead['url'] }}" data-article-link>
        <span class="dna-news-breaking-title">{{ $lead['title'] }}</span>
        @if ($lead['category'])
            <span class="dna-news-breaking-category">{{ $lead['category'] }}</span>
        @endif
    </a>
</aside>
@endif
<form method="get" action="/news" class="dna-news-filters" role="search">
    <label>
        <span data-ui-label>{{ __('public.search_news') }}</span>
        <span class="dna-news-filter-control">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" name="q" maxlength="160" value="{{ request('q') }}" placeholder="{{ __('public.search_news') }}" aria-label="{{ __('public.search_news') }}">
        </span>
    </label>
    <label>
        <span data-ui-label>{{ __('public.category') }}</span>
        <span class="dna-news-filter-control">
            <i class="fas fa-layer-group" aria-hidden="true"></i>
            <select name="category" aria-label="{{ __('public.category') }}">
                <option value="" data-ui-label>{{ __('public.all_categories') }}</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected(request('category') === $category->slug)>{{ $category->name }}</option>
                @endforeach
            </select>
        </span>
    </label>
    <button type="submit"><i class="fas fa-arrow-right" aria-hidden="true"></i><span data-ui-label>{{ __('public.search') }}</span></button>
</form>
@if ($emptyNews)
    <div class="dna-listing-empty dna-listing-no-news" role="status">
        <i class="fas fa-newspaper" aria-hidden="true"></i>
        <p data-ui-label>{{ in_array(app()->getLocale(), ['en', 'kn'], true) ? __('No news has been published yet.') : __('public.no_results') }}</p>
    </div>
@else
@if (count($featured))
<section class="dna-news-featured-section" aria-labelledby="featured-news">
    <div class="dna-news-section-heading">
        <h2 id="featured-news" data-ui-label>{{ __('public.featured') }}</h2>
    </div>
    <div class="dna-news-grid dna-news-featured-grid">
        @each('news.card', $featured, 'entry')
    </div>
</section>
@endif
<section class="dna-news-latest-section" aria-labelledby="latest-news">
    <div class="dna-news-section-heading">
        <h2 id="latest-news" data-ui-label>{{ request()->filled('q') || request()->filled('category') ? __('public.results') : __('public.latest') }}</h2>
    </div>
    <div class="dna-news-grid">
        @forelse ($articles as $entry)
            @include('news.card')
        @empty
            <div class="dna-listing-empty dna-listing-no-results" role="status">
                <i class="fas fa-newspaper" aria-hidden="true"></i>
                <p data-ui-label>{{ __('public.no_results') }}</p>
            </div>
        @endforelse
    </div>
    @if ($articles->hasPages())
        <nav class="dna-news-pagination" aria-label="{{ __('public.news_pages') }}">
            @if ($articles->previousPageUrl()) <a href="{{ $articles->previousPageUrl() }}" data-ui-label>{{ __('public.previous') }}</a> @endif
            <span>{{ __('public.page', ['page' => $articles->currentPage(), 'total' => $articles->lastPage()]) }}</span>
            @if ($articles->nextPageUrl()) <a href="{{ $articles->nextPageUrl() }}" data-ui-label>{{ __('public.next') }}</a> @endif
        </nav>
    @endif
</section>
@endif
</div>
@endsection
