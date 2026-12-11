@extends('admin.layout')
@section('title', 'Public Page Translations')
@section('content')
<div class="dashboard-heading"><div><h1>Public Page Translations</h1><p>Review public-page text translations before approval.</p></div><a class="btn btn-outline-dark" href="{{ route('translation.queue') }}">Article translation queue</a></div>
<form method="get" action="{{ route('translation.pages') }}" class="news-filters">
    <label>Page <select name="page">
        @foreach (\App\Services\PageTranslations::PAGES as $key => $name)
            <option value="{{ $key }}" @selected($page === $key)>{{ $name }}</option>
        @endforeach
    </select></label>
    <label>Language <select name="language">
        @foreach (config('news.languages') as $key => $name)
            @continue($key === 'en')
            <option lang="{{ $key }}" value="{{ $key }}" @selected($language === $key)>{{ $name }}</option>
        @endforeach
    </select></label>
    <button class="btn btn-primary" type="submit">Open page</button>
</form>
<p>{{ count($published) }} of {{ count($slots) }} page-specific strings approved. Shared interface labels are bundled with Laravel.</p>
<p>Status: {{ $stored ? ucfirst($stored->status) : 'No draft' }}. Blank translations display the source English.</p>
@if ($language === 'kn' && !$stored && $draft)
    <p>Kannada suggestions are prefilled for editorial review. They are private until explicitly approved.</p>
@endif
@if (session('translation_saved')) <p role="status">Changes saved.</p> @endif
@if ($errors->any()) <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul> @endif
<form method="post" action="{{ route('translation.pages') }}">
    @csrf
    <input type="hidden" name="page" value="{{ $page }}">
    <input type="hidden" name="language" value="{{ $language }}">
    <div class="dna-page-review-actions admin-actions">
        <button class="btn btn-outline-dark" type="submit" name="action" value="pending">Save for review</button>
        <button class="btn btn-primary" type="submit" name="action" value="approved">Approve entered translations</button>
        @if ($stored?->status === 'pending')
            <button class="btn btn-outline-dark" type="submit" name="action" value="rejected">Reject draft</button>
        @endif
        @if (!$stored?->draft && !$stored?->approved)
            <button class="btn btn-outline-dark" type="submit" name="action" value="generate">Generate machine draft</button>
        @endif
    </div>
    <div class="dna-page-review-list">
    @foreach ($slots as $id => $source)
        <label class="admin-card">
            <span lang="en" dir="ltr">{{ $source }}</span>
            <textarea name="entries[{{ $id }}]" lang="{{ $language }}" dir="{{ $language === 'ur' ? 'rtl' : 'auto' }}" maxlength="4000" rows="2">{{ old('entries.'.$id, $draft[$id] ?? '') }}</textarea>
        </label>
    @endforeach
    </div>
</form>
@endsection
