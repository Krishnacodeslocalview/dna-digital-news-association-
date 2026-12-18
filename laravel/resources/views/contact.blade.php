@extends('news.layout')
@section('title', __('public.contact'))
@section('description', 'Contact the Digital News Association about membership, digital journalism support, self-regulation and general enquiries.')
@section('content')
<h1 data-ui-label>{{ __('public.contact_us') }}</h1>
<p data-ui-label>{{ __('public.contact_intro') }}</p>
@if (session('contact_received'))
    <p class="dna-contact-alert" role="status" data-ui-label>{{ __('public.received') }}</p>
@endif
@if ($errors->any())
    <ul class="dna-contact-alert" role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
<div class="dna-contact-layout"><form method="post" action="/contact" class="dna-contact-form dna-news-filters" novalidate>
    @csrf
    <label><span data-ui-label>{{ __('public.name') }}</span> <input name="name" value="{{ old('name') }}" maxlength="120" autocomplete="name" required></label>
    <label><span data-ui-label>{{ __('public.email') }}</span> <input type="email" name="email" value="{{ old('email') }}" maxlength="254" autocomplete="email" required></label>
    <label><span data-ui-label>{{ __('public.message') }}</span> <textarea name="message" rows="8" maxlength="5000" required>{{ old('message') }}</textarea></label>
    <button type="submit" data-ui-label>{{ __('public.send') }}</button>
</form>
<aside class="dna-contact-details" aria-labelledby="dna-contact-details">
    <h2 id="dna-contact-details">Digital News Association</h2>
    <address>{{ __('public.contact_address') }}</address>
    <ul>
        <li><a href="tel:+919008482471">+91 90084 82471</a></li>
        <li><a href="tel:+919353245103">+91 93532 45103</a></li>
        <li><a href="mailto:contactus@digitalnewsassociation.com">contactus@digitalnewsassociation.com</a></li>
    </ul>
</aside>
</div>
@endsection
