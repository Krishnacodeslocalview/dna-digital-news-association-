@extends('news.layout')
@section('title'){{ $translation?->translated_title ?? $article['title'] }}@endsection
@php($description = $translation ? \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($translation->translated_content), 180) : $article['summary'])
@section('description'){{ $description }}@endsection
@section('metadata')
    <link rel="canonical" href="{{ url($article['url']) }}">
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $translation?->translated_title ?? $article['title'] }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ url($article['url']) }}">
    @if ($article['imageUrl']) <meta property="og:image" content="{{ url($article['imageUrl']) }}"> @endif
@endsection
@section('content')
<article class="dna-news-reading">
    <a class="dna-news-back-link" href="/news" data-ui-label>{{ __('public.back_to_news') }}</a>
    @if ($article['category']) <p class="dna-news-category">{{ $article['category'] }}</p> @endif
    @if ($language !== 'en' && !$translation)
        <p role="status" data-ui-label>{{ __('public.article_fallback') }}</p>
    @endif
    <h1 lang="{{ $translation ? $language : 'en' }}" dir="{{ $translation && $language === 'ur' ? 'rtl' : 'auto' }}">{{ $translation?->translated_title ?? $article['title'] }}</h1>
    <p class="dna-news-byline"><time datetime="{{ $article['publishedAt'] }}">{{ \Illuminate\Support\Carbon::parse($article['publishedAt'])->setTimezone('Asia/Kolkata')->locale(app()->isLocale('kn') ? 'kn' : 'en')->translatedFormat('j M Y') }}</time> · {{ $article['author'] }}</p>
    @if ($article['imageUrl']) <img class="dna-news-cover" src="{{ $article['imageUrl'] }}" alt=""> @endif
    <div class="dna-news-content" lang="{{ $translation ? $language : 'en' }}" dir="{{ $translation && $language === 'ur' ? 'rtl' : 'auto' }}">
        @if ($translation)
            <p class="dna-news-plain">{{ $translation->translated_content }}</p>
        @elseif ($article['contentFormat'] === 'markdown')
            {!! \Illuminate\Support\Str::markdown($article['content'], ['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]) !!}
        @else
            <p class="dna-news-plain">{{ $article['content'] }}</p>
        @endif
    </div>
    @php($share = rawurlencode(url($article['url']).($translation ? '?language='.$language : '')))
    <nav class="dna-news-share" aria-label="{{ __('public.share') }}">
        <a class="dna-news-share-facebook" href="https://www.facebook.com/sharer/sharer.php?u={{ $share }}" target="_blank" rel="noopener noreferrer">
            <i class="fab fa-facebook-f" aria-hidden="true"></i><span>{{ __('public.facebook') }}</span>
        </a>
        <a class="dna-news-share-whatsapp" href="https://wa.me/?text={{ $share }}" target="_blank" rel="noopener noreferrer">
            <i class="fab fa-whatsapp" aria-hidden="true"></i><span>{{ __('public.whatsapp') }}</span>
        </a>
        <a class="dna-news-share-email" href="mailto:?subject={{ rawurlencode($translation?->translated_title ?? $article['title']) }}&amp;body={{ $share }}">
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
@endsection
