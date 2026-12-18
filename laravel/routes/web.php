<?php
use App\Http\Controllers\StaffController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\NewsCategoryController;
use App\Http\Controllers\PageTranslationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TranslationController;
use App\Http\Controllers\TranslationReviewController;
use App\Http\Controllers\WebsiteController;
use App\Http\Middleware\Administrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [WebsiteController::class, 'page']);
Route::get('/about', fn (WebsiteController $website) => $website->publicPage('about'));
Route::get('/the-srb', fn (WebsiteController $website) => $website->publicPage('the-srb'));
Route::get('/srb', fn () => redirect('/the-srb', 301));
Route::get('/why-join-dna', fn (WebsiteController $website) => $website->publicPage('why-join-dna'));
Route::get('/board', fn (WebsiteController $website) => $website->publicPage('board'));
Route::get('/contact', [ContactController::class, 'show']);
Route::post('/contact', [ContactController::class, 'send'])->middleware('throttle:5,1,dna-contact:');
Route::get('/news', [NewsController::class, 'index']);
Route::get('/news.html', fn () => redirect('/news', 301));
Route::get('/sitemap.xml', SitemapController::class);
foreach (['index', 'members', 'members2'] as $page) {
    Route::get('/'.$page, fn (WebsiteController $website) => $website->page($page));
    Route::get('/'.$page.'.html', fn (WebsiteController $website) => $website->page($page));
}
Route::get('/admin/login', [WebsiteController::class, 'account'])->name('login')->block();
Route::get('/admin/login/challenge', fn (Request $request) => response()
    ->json(['question' => \App\Services\LoginAddition::issue($request)])
    ->header('Cache-Control', 'no-store'))->middleware('throttle:30,1,dna-addition:')->block();
Route::middleware(Administrator::class)->group(function () {
    Route::get('/admin', [WebsiteController::class, 'dashboard']);
    Route::get('/admin/users', [StaffController::class,'index']);
    Route::post('/admin/users/{id?}', [StaffController::class,'save'])->whereNumber('id')->middleware('throttle:30,1');
    Route::get('/admin/news', fn () => response()->view(request()->user()->access->owner() ? 'news.admin' : 'news.desk')->header('Cache-Control', 'no-store'));
    Route::get('/admin/profile', fn () => redirect('/admin#admin-profile'));
    Route::get('/admin/translations', [TranslationReviewController::class, 'index'])->name('translation.queue');
    Route::get('/admin/translations/pages', [PageTranslationController::class, 'index'])->name('translation.pages');
    Route::post('/admin/translations/pages', [PageTranslationController::class, 'save'])
        ->middleware('throttle:20,1,dna-page-review:');
    Route::get('/admin/translations/open', function (Request $request) {
        $data = $request->validate(['article' => 'required|integer|min:1', 'language' => 'required|string|size:2']);
        return redirect()->route('translation.review', ['id' => $data['article'], 'language' => $data['language']]);
    });
    Route::get('/admin/translations/{id}', [TranslationReviewController::class, 'open'])->whereNumber('id')->name('translation.review');
    Route::post('/admin/translations/{id}', [TranslationReviewController::class, 'update'])->whereNumber('id');
    Route::post('/admin/translations/{id}/generate', [TranslationController::class, 'enqueue'])->whereNumber('id')
        ->middleware('throttle:15,1,dna-translation-review:');
    Route::get('/admin/contact', [ContactController::class, 'inbox']);
});
Route::get('/news/{id}/{slug}', [NewsController::class, 'article'])->whereNumber('id')->name('news.article');
Route::get('/news/{slug}', [NewsController::class, 'articleBySlug'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('news.clean');
Route::get('/api/news', [NewsController::class, 'listing']);
Route::get('/api/news-catalog', [NewsController::class, 'catalog']);
Route::get('/api/news-categories', [NewsCategoryController::class, 'listing']);
Route::get('/api/news/{id}', [NewsController::class, 'details'])->whereNumber('id');
Route::get('/api/site-translations', [WebsiteController::class, 'publicLabels'])->middleware('throttle:25,1,dna-public-labels:');
Route::post('/api/news/{id}/translate', [TranslationController::class, 'publicArticle'])->whereNumber('id')->middleware('throttle:60,1,dna-public-translation:');
Route::get('/media/{category}/{id}', [MediaController::class, 'show'])->whereNumber('id');
Route::post('/api/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1,dna-login:')->block();
Route::post('/api/auth/logout', [AuthController::class, 'logout']);
Route::middleware(Administrator::class)->prefix('api')->group(function () {
    Route::post('/news', [NewsController::class, 'save']);
    Route::put('/news/{id}', [NewsController::class, 'save'])->whereNumber('id');
    Route::delete('/news/{id}', [NewsController::class, 'delete'])->whereNumber('id');
    Route::get('/admin/news', [NewsController::class, 'adminListing']);
    Route::post('/admin/news-categories', [NewsCategoryController::class, 'save']);
    Route::put('/admin/news-categories/{id}', [NewsCategoryController::class, 'save'])->whereNumber('id');
    Route::delete('/admin/news-categories/{id}', [NewsCategoryController::class, 'delete'])->whereNumber('id');
    Route::get('/admin/site-translations', [WebsiteController::class, 'adminLabels'])->middleware('throttle:25,1,dna-admin-labels:');
    Route::get('/admin/profile', [ProfileController::class, 'read']);
    Route::put('/admin/profile', [ProfileController::class, 'save']);
    Route::put('/admin/password', [AuthController::class, 'password'])->middleware('throttle:10,1,dna-password:');
    Route::get('/admin/users', fn (Request $request) => [
        'currentUserId' => $request->user()->id, 'users' => [$request->user()->only(['id','name','email','role'])]
    ]);
    Route::post('/admin/translation-preview', [TranslationController::class, 'preview'])->middleware('throttle:30,1,dna-admin-preview:');
    Route::post('/admin/news/{id}/translate', [TranslationController::class, 'draftArticle'])->whereNumber('id')->middleware('throttle:30,1,dna-admin-translation:');
    Route::get('/admin/news/{id}/translations', [TranslationController::class, 'listing'])->whereNumber('id');
    Route::put('/admin/news/{id}/translations/{language}', [TranslationController::class, 'save'])->whereNumber('id');
});
Route::get('/demo', fn () => redirect('/demo/index.html'));
Route::get('/{path}', [WebsiteController::class, 'asset'])->where('path', '.+')
    ->withoutMiddleware([
        Illuminate\Session\Middleware\StartSession::class,
        Illuminate\View\Middleware\ShareErrorsFromSession::class,
        Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ]);

