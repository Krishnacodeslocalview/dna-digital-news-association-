@extends('admin.layout')
@section('title', 'News Management')
@section('content')
<div class="dashboard-heading">
    <div><h1>News Management</h1><p>Manage article categories, featured status, and publication schedules.</p></div>
    <div class="admin-actions">
        <a class="btn btn-outline-dark" href="/admin#manage-news">Browse articles</a>
        <a class="btn btn-primary" href="/admin#editor">Create an article</a>
    </div>
</div>
<p id="news-feedback" class="admin-status" role="status" aria-live="polite">Loading news management…</p>
    <div class="admin-grid">
        <section class="admin-card" aria-labelledby="category-settings">
            <h2 id="category-settings">Categories</h2>
            <form id="category-form">
                <label>Category <select id="manage-category"><option value="">New category</option></select></label>
                <label>Name <input name="name" maxlength="100" required></label>
                <div class="admin-actions">
                    <button class="btn btn-primary" type="submit">Save category</button>
                    <button class="btn btn-outline-dark" id="delete-category" type="button" disabled>Delete</button>
                </div>
            </form>
        </section>
        <section class="admin-card" aria-labelledby="article-settings">
            <h2 id="article-settings">Publishing settings</h2>
            <p id="publishing-empty" class="admin-empty-state" hidden>
                <i class="fas fa-newspaper" aria-hidden="true"></i>
                <strong>No articles to configure</strong>
                <span>Create an article before setting its category, featured status, or publication schedule.</span>
                <a class="btn btn-primary" href="/admin#editor">Create an article</a>
            </p>
            <form id="publishing-form">
                <label>Article <select id="manage-article" required disabled><option value="">Choose an article</option></select></label>
                <fieldset id="publishing-fields" disabled>
                    <legend>Article settings</legend>
                    <label>Category <select name="categoryId"><option value="">No category</option></select></label>
                    <label>Featured <input type="checkbox" name="featured"></label>
                    <label>Status <select name="status"><option value="draft">Draft</option><option value="published">Published</option><option value="scheduled">Scheduled</option></select></label>
                    <label id="publish-time" hidden>Publication (India Standard Time) <input type="datetime-local" name="publishAt"></label>
                    <button class="btn btn-primary" type="submit">Save settings</button>
                </fieldset>
            </form>
        </section>
    </div>
@endsection
@section('scripts')
    <script type="module" src="/dna-news-admin.js?v={{ filemtime(public_path('dna-news-admin.js')) }}"></script>
@endsection