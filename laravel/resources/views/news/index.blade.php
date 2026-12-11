@extends('news.layout')
@section('title', __('public.news'))
@section('content')
@php($emptyNews = $articles->total() === 0 && !request()->filled('q') && !request()->filled('category'))
<div class="dna-news-container dna-listing-content">
<form method="get" action="/news" class="dna-news-filters" role="search">
    <label><span data-ui-label>{{ __('public.search_news') }}</span> <input type="search" name="q" maxlength="160" value="{{ request('q') }}"></label>
    <label><span data-ui-label>{{ __('public.category') }}</span>
        <select name="category">
            <option value="" data-ui-label>{{ __('public.all_categories') }}</option>
            @foreach ($categories as $category)
                <option value="{{ $category->slug }}" @selected(request('category') === $category->slug)>{{ $category->name }}</option>
            @endforeach
        </select>
    </label>
    <button type="submit" data-ui-label>{{ __('public.search') }}</button>
</form>
@if ($emptyNews)
    <div class="dna-listing-empty dna-listing-no-news" role="status">
        <i class="fas fa-newspaper" aria-hidden="true"></i>
        <p data-ui-label>{{ in_array(app()->getLocale(), ['en', 'kn'], true) ? __('No news has been published yet.') : __('public.no_results') }}</p>
    </div>
@else
@if (count($featured))
<section aria-labelledby="featured-news">
    <h2 id="featured-news" data-ui-label>{{ __('public.featured') }}</h2>
    <div class="dna-news-grid">
        @each('news.card', $featured, 'entry')
    </div>
</section>
@endif
<section aria-labelledby="latest-news">
    <h2 id="latest-news" data-ui-label>{{ request()->filled('q') || request()->filled('category') ? __('public.results') : __('public.latest') }}</h2>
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
