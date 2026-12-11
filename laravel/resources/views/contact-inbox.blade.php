@extends('admin.layout')
@section('title', 'Contact Messages')
@section('content')
<div class="dashboard-heading">
    <div><h1>Contact Messages</h1><p>Review messages submitted through the public contact form.</p></div>
    <a class="btn btn-outline-dark" href="/admin/contact"><i class="fas fa-sync-alt" aria-hidden="true"></i> Refresh</a>
</div>
<dl class="admin-metrics">
    <div><i class="fas fa-inbox" aria-hidden="true"></i><dt>Total messages</dt><dd id="total-contact-messages" data-count="{{ $totalMessages }}">{{ $totalMessages }}</dd></div>
    <div><i class="fas fa-filter" aria-hidden="true"></i><dt>Matching results</dt><dd>{{ $messages->total() }}</dd></div>
</dl>
<section class="admin-card" aria-label="Contact message inbox">
    <form method="get" action="/admin/contact" class="news-filters" role="search">
        <label>Search messages <input type="search" name="q" maxlength="160" value="{{ $search }}" placeholder="Name, email, or message"></label>
        <label>Received
            <select name="period">
                <option value="all" @selected($period === 'all')>Any time</option>
                <option value="7" @selected($period === '7')>Last 7 days</option>
                <option value="30" @selected($period === '30')>Last 30 days</option>
            </select>
        </label>
        <div class="admin-actions">
            <button class="btn btn-primary" type="submit">Apply filters</button>
            @if ($search !== '' || $period !== 'all') <a class="btn btn-outline-dark" href="/admin/contact">Clear filters</a> @endif
        </div>
    </form>
    <p class="admin-status" role="status">
        @if ($messages->total())
            Showing {{ $messages->firstItem() }}–{{ $messages->lastItem() }} of {{ $messages->total() }} matching messages.
        @else
            No matching messages.
        @endif
        {{ $totalMessages }} total in the inbox.
    </p>
    @if ($messages->isEmpty())
        @if ($totalMessages === 0 && $search === '' && $period === 'all')
            <div class="admin-empty-state" role="status">
                <i class="fas fa-envelope-open-text" aria-hidden="true"></i>
                <h2>No contact messages yet</h2>
                <p>Messages submitted through the contact form will appear here.</p>
                <a class="btn btn-outline-dark" href="/contact">Open the contact form</a>
                <a class="btn btn-primary" href="/admin/contact"><i class="fas fa-sync-alt" aria-hidden="true"></i> Refresh inbox</a>
            </div>
        @else
            <div class="admin-empty-state" role="status">
                <i class="fas fa-search" aria-hidden="true"></i>
                <h2>No messages match these filters</h2>
                <p>Try a different search or received date range.</p>
                <a class="btn btn-outline-dark" href="/admin/contact">Clear filters</a>
            </div>
        @endif
    @else
        <div class="news-table-wrap">
            <table class="news-table">
                <caption class="screen-reader">Contact messages</caption>
                <thead><tr><th scope="col">Sender</th><th scope="col">Received</th><th scope="col">Message</th></tr></thead>
                <tbody>
                @foreach ($messages as $message)
                    <tr>
                        <th scope="row">
                            <strong>{{ $message->name }}</strong><br>
                            <a href="mailto:{{ $message->email }}">{{ $message->email }}</a>
                        </th>
                        <td data-label="Received">{{ $message->created_at }}</td>
                        <td data-label="Message">
                            <details>
                                <summary class="table-action">View message</summary>
                                <p class="message-content" dir="auto">{{ $message->message }}</p>
                            </details>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($messages->hasPages())
            <nav class="pagination" aria-label="Message pages">
                <a class="btn btn-outline-dark" href="{{ $messages->previousPageUrl() ?? '#' }}" @if (!$messages->previousPageUrl()) aria-disabled="true" tabindex="-1" @endif>Previous</a>
                <span>Page {{ $messages->currentPage() }} of {{ $messages->lastPage() }}</span>
                <a class="btn btn-outline-dark" href="{{ $messages->nextPageUrl() ?? '#' }}" @if (!$messages->nextPageUrl()) aria-disabled="true" tabindex="-1" @endif>Next</a>
            </nav>
        @endif
    @endif
</section>
@endsection
