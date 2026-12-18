<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | Digital News Association</title>
    <meta name="description" content="@yield('description', 'Read the latest from the Digital News Association.')">
    <meta name="robots" content="index,follow">
    @hasSection('metadata')
        @yield('metadata')
    @else
        <link rel="canonical" href="{{ secure_url(request()->getPathInfo()) }}">
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ trim($__env->yieldContent('title')) }} | Digital News Association">
        <meta property="og:description" content="@yield('description', 'Read the latest from the Digital News Association.')">
        <meta property="og:url" content="{{ secure_url(request()->getPathInfo()) }}">
        <meta property="og:image" content="https://digitalnewsassociation.com/dna.png.webp">
    @endif
    <link rel="icon" href="/favicon.png">
    <link rel="stylesheet" href="/style.css">
    <link rel="stylesheet" href="/assets/css/all.min.css">
    <link rel="stylesheet" href="/dna-news.css?v={{ filemtime(public_path('dna-news.css')) }}">
    <link rel="stylesheet" href="/dna-locales.css">
    @php($theme = request()->is('admin/*') ? 'dna-design.css' : 'dna-public-theme.css')
    <link rel="stylesheet" href="/{{ $theme }}?v={{ filemtime(public_path($theme)) }}">
    @unless (request()->is('admin/*'))
        <script src="/dna-language-transition.js?v={{ filemtime(public_path('dna-language-transition.js')) }}" defer></script>
    @endunless
</head>
<body @if (request()->is('admin/*')) class="dna-admin-page" @endif>
<header class="dna-news-header @unless (request()->is('admin/*')) dna-public-masthead @endunless @if (request()->is('news')) dna-listing-header @endif">
    <div class="dna-news-container dna-news-masthead">
        <a class="dna-news-brand" href="/"><img src="/logo.png.png" alt="Digital News Association" width="150"></a>
        @if (request()->is('admin/*'))
        <nav aria-label="Administration">
            <a href="/admin">Dashboard</a><a href="/admin/news" @if (request()->is('admin/news')) aria-current="page" @endif>News management</a>
            <a href="{{ route('translation.queue') }}" @if (request()->is('admin/translations*')) aria-current="page" @endif>Translations</a><a href="/admin/profile">Profile</a><a href="/admin/contact" @if (request()->is('admin/contact')) aria-current="page" @endif>Inbox</a>
        </nav>
        @else
        <nav class="dna-main-nav" aria-label="{{ __('public.navigation') }}">
            <a href="/">{{ __('public.home') }}</a>
            <a href="/about">{{ __('public.about') }}</a>
            <a href="/the-srb">{{ __('public.srb') }}</a>
            <a href="/why-join-dna">{{ __('public.why_join') }}</a>
            <a href="/members">{{ __('public.members') }}</a>
            <a href="/board">{{ __('public.board') }}</a>
            <a href="/news" @if (request()->is('news', 'news/*')) aria-current="page" @endif>{{ __('public.news') }}</a>
            @unless (request()->is('news'))
                <a href="/contact" @if (request()->is('contact')) aria-current="page" @endif>{{ __('public.contact') }}</a>
            @endunless
        </nav>
        @if (request()->is('news'))
            <a class="btn btn-primary dna-listing-join" href="/#apply"><i class="fas fa-user" aria-hidden="true"></i>{{ __('public.join') }}</a>
            <details class="dna-listing-language">
                <summary aria-label="{{ __('public.language') }}">
                    <i class="fas fa-globe" aria-hidden="true"></i>
                    <span>{{ strtoupper(app()->getLocale()) }}</span>
                    <i class="fas fa-chevron-down" aria-hidden="true"></i>
                </summary>
                @include('partials.language', ['direct' => true])
            </details>
        @else
            @include('partials.language')
        @endif
        @endif
    </div>
</header>
<main class="{{ request()->is('news') ? 'dna-listing-main' : 'dna-news-container' }}">
    @yield('content')
</main>
@unless (request()->is('admin/*'))
<footer class="dna-news-footer @if (request()->is('news')) dna-listing-footer @endif">
    @if (request()->is('news'))
        <div class="footer-support-bar">
            <div class="support-item">
                <div class="support-icon"><i class="fas fa-phone-alt" aria-hidden="true"></i></div>
                <div><h6><a href="tel:9008482471">9008482471</a></h6><span lang="{{ app()->isLocale('kn') ? 'kn' : 'en' }}">{{ __('Support Line') }}</span></div>
            </div>
            <div class="support-item">
                <div class="support-icon"><i class="fas fa-headset" aria-hidden="true"></i></div>
                <div><h6 lang="{{ app()->isLocale('kn') ? 'kn' : 'en' }}">{{ __('Support Center') }}</h6><span lang="{{ app()->isLocale('kn') ? 'kn' : 'en' }}">{{ __('365 days full support') }}</span></div>
            </div>
            <div class="support-item">
                <div class="support-icon"><i class="fas fa-comments" aria-hidden="true"></i></div>
                <div><h6 lang="{{ app()->isLocale('kn') ? 'kn' : 'en' }}">{{ __('Live Support') }}</h6><span><a href="/contact">{{ __('public.contact_us') }}</a></span></div>
            </div>
        </div>
    @endif
    <div class="dna-news-container">
        <strong>Digital News Association</strong>
        <div class="dna-news-footer-links">
            <a href="/">{{ __('public.home') }}</a>
            <a href="/news">{{ __('public.news') }}</a>
            <a href="/members">{{ __('public.members') }}</a>
            <a href="/contact">{{ __('public.contact_us') }}</a>
        </div>
        @unless (request()->is('admin/*'))
            @include('partials.language')
        @endunless
    </div>
</footer>
@endunless
@yield('scripts')
</body>
</html>
