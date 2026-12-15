@extends('news.layout')
@section('title'){{ $translation?->translated_title ?? $article['title'] }}@endsection
@php
    $description = $translation ? \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($translation->translated_content), 180) : $article['summary'];
    $headline = $translation?->translated_title ?? $article['title'];
    $canonical = secure_url($article['url']).($translation ? '?language='.$language : '');
    $image = $preview ? secure_url($article['imageUrl']).'?preview='.$preview['version'] : null;
@endphp
@section('description'){{ $description }}@endsection
@section('metadata')
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $headline }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="article:published_time" content="{{ $article['publishedAt'] }}">
    <meta name="twitter:card" content="{{ $image ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $headline }}">
    <meta name="twitter:description" content="{{ $description }}">
    @if ($image)
        <meta property="og:image" content="{{ $image }}">
        <meta property="og:image:secure_url" content="{{ $image }}">
        <meta property="og:image:type" content="{{ $preview['mime'] }}">
        <meta property="og:image:width" content="{{ $preview['width'] }}">
        <meta property="og:image:height" content="{{ $preview['height'] }}">
        <meta property="og:image:alt" content="{{ $headline }}">
        <meta name="twitter:image" content="{{ $image }}">
        <meta name="twitter:image:alt" content="{{ $headline }}">
    @endif
@endsection
@section('content')
<article class="dna-news-reading">
    @if ($article['imageUrl'])
        <img class="dna-news-cover" src="{{ $article['imageUrl'] }}" alt="{{ $headline }}" fetchpriority="high">
    @endif
    <h1 lang="{{ $translation ? $language : 'en' }}" dir="{{ $translation && $language === 'ur' ? 'rtl' : 'auto' }}">{{ $translation?->translated_title ?? $article['title'] }}</h1>
    <p class="dna-news-byline">{{ __('By') }} {{ $article['author'] }} &middot; <time datetime="{{ $article['publishedAt'] }}">{{ \Illuminate\Support\Carbon::parse($article['publishedAt'])->setTimezone('Asia/Kolkata')->locale(app()->getLocale())->translatedFormat('j F Y') }}</time></p>
    @if ($language !== 'en' && !$translation)
        <p role="status" data-ui-label>{{ __('public.article_fallback') }}</p>
    @endif
    <div class="dna-news-content" lang="{{ $translation ? $language : 'en' }}" dir="{{ $translation && $language === 'ur' ? 'rtl' : 'auto' }}">
        @if ($translation)
            <p class="dna-news-plain">{{ $translation->translated_content }}</p>
        @elseif ($article['contentFormat'] === 'markdown')
            {!! \Illuminate\Support\Str::markdown($article['content'], ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]) !!}
        @else
            <p class="dna-news-plain">{{ $article['content'] }}</p>
        @endif
    </div>
    @php($share = rawurlencode($canonical))
    <nav class="dna-news-share" aria-label="{{ __('public.share') }}">
        <a class="dna-news-share-facebook" href="https://www.facebook.com/sharer/sharer.php?u={{ $share }}" target="_blank" rel="noopener noreferrer">
            <i class="fab fa-facebook-f" aria-hidden="true"></i><span>{{ __('public.facebook') }}</span>
        </a>
        <a class="dna-news-share-whatsapp" href="https://wa.me/?text={{ rawurlencode($headline."\nRead the full article: ".$canonical) }}" target="_blank" rel="noopener noreferrer">
            <i class="fab fa-whatsapp" aria-hidden="true"></i><span>{{ __('public.whatsapp') }}</span>
        </a>
        <a class="dna-news-share-email" href="mailto:?subject={{ rawurlencode($headline) }}&amp;body={{ $share }}">
            <i class="fas fa-envelope" aria-hidden="true"></i><span>{{ __('public.share_email') }}</span>
        </a>
    </nav>
</article>
@if (count($related))
    <section class="dna-news-related" aria-labelledby="related-news">
        <h2 id="related-news" data-ui-label>{{ __('public.related') }}</h2>
        <div class="dna-news-grid">@each('news.card', $related, 'entry')</div>
    </section>
@endif
<a class="dna-news-back-link" href="/news" data-ui-label>{{ __('public.back_to_news') }}</a>
@endsection
