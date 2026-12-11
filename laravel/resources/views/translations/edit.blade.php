@extends('admin.layout')
@section('title', 'Review Translation')
@section('content')
<a href="{{ route('translation.queue') }}">Translation review queue</a>
<h1>Review Translation</h1>
<p lang="{{ $language }}" dir="auto">{{ config('news.languages')[$language] }}</p>
<p><strong>Status</strong> {{ $review ? ucfirst($review->status) : 'No draft for this revision' }}</p>
@if ($errors->any())
    <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
@if (!$review)
    <form action="{{ url('/admin/translations/'.$news->id.'/generate') }}" method="post" class="news-filters">
        @csrf
        <input type="hidden" name="language" value="{{ $language }}">
        <input type="hidden" name="revision" value="{{ $news->revision }}">
        <button class="btn btn-outline-dark" type="submit">Generate machine draft</button>
    </form>
@endif
<div class="dashboard-columns">
    <section class="admin-card" lang="en">
        <h2>Original English</h2>
        <h3 dir="auto">{{ $news->title }}</h3>
        <p class="dna-news-plain" dir="auto">{{ $original }}</p>
    </section>
    <section class="admin-card">
        <h2>Translation</h2>
        @if ($previous && (int) $previous->source_revision !== (int) $news->revision)
            <p>The previous approved text is included as a starting point. Review it against the current English article.</p>
        @elseif ($previous?->approved_at && $review?->status !== 'approved')
            <p>The previously approved text stays public while you review these changes.</p>
        @endif
        <form action="{{ route('translation.review', ['id' => $news->id]) }}" method="post" class="news-filters">
            @csrf
            <input type="hidden" name="language" value="{{ $language }}">
            <input type="hidden" name="revision" value="{{ $news->revision }}">
            <label>Translated title <input name="title" lang="{{ $language }}" dir="{{ $language === 'ur' ? 'rtl' : 'auto' }}" value="{{ old('title', $review->title ?? $previous->translated_title ?? '') }}" maxlength="1000" required></label>
            <label>Translated content <textarea name="content" lang="{{ $language }}" dir="{{ $language === 'ur' ? 'rtl' : 'auto' }}" rows="12" maxlength="250000" required>{{ old('content', $review->content ?? $previous->translated_content ?? '') }}</textarea></label>
            <button class="btn btn-outline-dark" type="submit" name="action" value="pending">Save for review</button>
            <button class="btn btn-primary" type="submit" name="action" value="approved">Approve translation</button>
            @if ($review?->status === 'pending') <button class="btn btn-outline-dark" type="submit" name="action" value="rejected" formnovalidate>Reject draft</button> @endif
        </form>
    </section>
</div>
@endsection
