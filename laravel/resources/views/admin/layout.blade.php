<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ur' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') | Digital News Association Admin</title>
    <link rel="icon" href="/favicon.png">
    <link rel="stylesheet" href="/style.css">
    <link rel="stylesheet" href="/assets/css/all.min.css">
    <link rel="stylesheet" href="/dna-admin.css">
    <link rel="stylesheet" href="/dna-design.css?v={{ filemtime(public_path('dna-design.css')) }}">
</head>
<body class="dashboard-body">
<div class="dashboard-shell" id="dashboard">
    <button class="sidebar-scrim" id="sidebar-scrim" aria-label="Close menu" hidden></button>
    <aside class="dashboard-sidebar" id="admin-sidebar">
        <a class="dashboard-brand" href="/" title="Digital News Association">
            <img src="/logo.png.png" alt="">
            <span>Digital News<small>Association</small></span>
        </a>
        <nav class="sidebar-nav" aria-label="Administration">
            @hasSection('deskNavigation')
                @yield('deskNavigation')
            @else
            <a href="/admin"><i class="fas fa-th-large" aria-hidden="true"></i><span>Dashboard</span></a>
            <a href="/admin#manage-news"><i class="fas fa-newspaper" aria-hidden="true"></i><span>Manage News</span></a>
            <a href="/admin/news" @if (request()->is('admin/news')) aria-current="page" @endif><i class="fas fa-tags" aria-hidden="true"></i><span>Categories and scheduling</span></a>
            <a href="/admin#editor"><i class="fas fa-plus-circle" aria-hidden="true"></i><span>Add New Article</span></a>
            <a href="/admin#published"><i class="fas fa-check-circle" aria-hidden="true"></i><span>Published Articles</span></a>
            <a href="/admin#drafts"><i class="fas fa-file-alt" aria-hidden="true"></i><span>Draft Articles</span></a>
            <a href="{{ route('translation.queue') }}" @if (request()->is('admin/translations*')) aria-current="page" @endif><i class="fas fa-language" aria-hidden="true"></i><span>Translation Review</span></a>
            <a href="/admin/contact" @if (request()->is('admin/contact')) aria-current="page" @endif><i class="fas fa-envelope" aria-hidden="true"></i><span>Contact Messages</span></a>
            <a href="/admin/profile"><i class="fas fa-user-circle" aria-hidden="true"></i><span>Admin Profile</span></a>
            <a href="/admin#settings"><i class="fas fa-cog" aria-hidden="true"></i><span>Settings</span></a>
            @endif
        </nav>
        <button id="sign-out" class="sidebar-logout" type="button" title="Logout"><i class="fas fa-sign-out-alt" aria-hidden="true"></i><span>Logout</span></button>
    </aside>
    <div class="dashboard-workspace">
        <header class="workspace-bar">
            <button class="icon-button" id="sidebar-toggle" type="button" aria-controls="admin-sidebar" aria-expanded="true" aria-label="Toggle navigation" title="Toggle navigation"><i class="fas fa-bars" aria-hidden="true"></i></button>
            <div class="admin-actions">
                <span id="admin-layout-status" class="admin-status" role="status" aria-live="polite"></span>
                <a class="btn btn-outline-dark" href="/news">View public News <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
            </div>
        </header>
        <main class="dashboard-main">
            @yield('content')
        </main>
    </div>
</div>
@yield('scripts')
<script src="/admin-layout.js" defer></script>
</body>
</html>
