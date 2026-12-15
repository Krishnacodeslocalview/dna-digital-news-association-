<article class="dna-news-card">
    @if ($entry['imageUrl'])
        <img class="dna-news-cover" alt="" loading="lazy" width="480" height="270" src="{{ $entry['imageUrl'] }}">
    @endif
    <div class="dna-news-card-body">
        @if ($entry['category']) <p class="dna-news-category">{{ $entry['category'] }}</p> @endif
        <h3 dir="auto" lang="{{ $entry['language'] ?? 'en' }}"><a href="{{ $entry['url'] }}" data-article-link>{{ $entry['title'] }}</a></h3>
        <p class="dna-news-byline">{{ __('By') }} {{ $entry['author'] }} &middot; <time datetime="{{ $entry['publishedAt'] }}">{{ \Illuminate\Support\Carbon::parse($entry['publishedAt'])->setTimezone('Asia/Kolkata')->locale(app()->isLocale('kn') ? 'kn' : 'en')->translatedFormat('j F Y') }}</time></p>
        <p dir="auto" lang="{{ $entry['language'] ?? 'en' }}">{{ $entry['summary'] }}</p>
        @if (app()->getLocale() !== 'en' && !isset($entry['language']))
            <small>{{ __('public.english_original') }}</small>
        @endif
        <a class="dna-news-read-more" href="{{ $entry['url'] }}" data-article-link>{{ __('public.read_more') }}</a>
    </div>
</article>
