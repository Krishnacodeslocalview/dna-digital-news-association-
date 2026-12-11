<form action="{{ url()->current() }}" method="get" class="dna-language-picker" translate="no">
    @foreach (['q', 'category', 'page'] as $filter)
        @if (request()->is('news') && is_string(request()->query($filter)))
            <input type="hidden" name="{{ $filter }}" value="{{ request()->query($filter) }}">
        @endif
    @endforeach
    @if ($direct ?? false)
        @foreach (config('news.languages') as $code => $name)
            <button type="submit" name="language" value="{{ $code }}" lang="{{ $code }}" dir="{{ $code === 'ur' ? 'rtl' : 'ltr' }}" @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</button>
        @endforeach
    @else
    <label>
        <span>{{ __('public.language') }}</span>
        <select name="language">
            @foreach (config('news.languages') as $code => $name)
                <option lang="{{ $code }}" dir="{{ $code === 'ur' ? 'rtl' : 'ltr' }}" value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $name }}</option>
            @endforeach
        </select>
    </label>
    <button type="submit">{{ __('public.apply') }}</button>
    @endif
</form>
