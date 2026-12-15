<?php
namespace App\Http\Controllers;

use App\Services\LoginAddition;
use App\Services\PageTranslations;
use App\Services\PublicLocalization;
use App\Services\Translator;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class WebsiteController
{
    private const PUBLIC = ['index', 'members', 'members2', 'news'];
    private const ADMIN = ['account', 'admin'];

    private function root(): string
    {
        return dirname(base_path());
    }

    private function template(string $page): string
    {
        if (in_array($page, self::PUBLIC, true)) return $this->root().'/'.$page.'.html';
        abort_unless(in_array($page, self::ADMIN, true), 404);
        return $this->root().'/backend/'.$page.'.html';
    }

    public function page(string $page = 'index')
    {
        abort_unless(in_array($page, self::PUBLIC, true), 404);
        return $this->html($page);
    }

    public function account(Request $request)
    {
        $addition = config('services.recaptcha.mode') === 'arithmetic' ? LoginAddition::issue($request) : null;
        return $this->html('account', true, $addition);
    }

    public function dashboard()
    {
        if (!request()->user()->access->owner()) return response()->view('news.desk')->header('Cache-Control','no-store');
        return $this->html('admin', true);
    }

    private function html(string $page, bool $private = false, ?string $addition = null)
    {
        $pages = app(PageTranslations::class);
        $legacy = isset(PageTranslations::PAGES[$page]);
        $source = $legacy ? $pages->source($page) : file_get_contents($this->template($page));
        $stylesheet = $legacy ? 'dna-public-theme.css' : 'dna-design.css';
        $version = filemtime(public_path($stylesheet));
        $html = str_replace('</head>', '<meta name="dna-backend" content="laravel"><link rel="stylesheet" href="/'.$stylesheet.'?v='.$version.'"></head>', $source);
        $headers = ['Content-Type' => 'text/html; charset=UTF-8'];
        if ($legacy) {
            $html = str_replace('</head>', '<link rel="stylesheet" href="/dna-locales.css"><script src="/dna-language-transition.js?v='.filemtime(public_path('dna-language-transition.js')).'" defer></script></head>', $html);
            $html = app(PublicLocalization::class)->legacyPage($html, $page, app()->getLocale(), $pages);
        }
        if ($page === 'account') {
            $siteKey = config('services.recaptcha.site_key');
            $captchaConfigured = filled($siteKey) && filled(config('services.recaptcha.secret_key'));
            $html = str_replace('<!-- admin-recaptcha -->', view('auth.recaptcha', compact('siteKey', 'captchaConfigured', 'addition'))->render(), $html);
            if ($addition === null) {
                $html = str_replace('<button class="btn btn-primary">Sign in</button>', '<button type="submit" class="btn btn-primary" disabled>Sign in</button>', $html);
                if (!$captchaConfigured) {
                    $html = str_replace('<p class="admin-status" role="status"></p>', '<p class="admin-status" role="status">reCAPTCHA is unavailable. Contact the site administrator.</p>', $html);
                }
            }
            $scriptVersion = filemtime($this->root().'/backend/admin.js');
            $html = str_replace('src="/admin.js"', 'src="/admin.js?v='.$scriptVersion.'"', $html);
        }
        if ($page === 'admin') {
            $html = str_replace('<a href="#settings" title="Settings">', '<a href="/admin/users"><i class="fas fa-users" aria-hidden="true"></i><span>User Management</span></a><a href="#settings" title="Settings">', $html);
            $html = str_replace('<a href="#editor" title="Add New Article">', '<a href="/admin/news" title="Categories and scheduling"><i class="fas fa-tags" aria-hidden="true"></i><span>Categories and scheduling</span></a><a href="#editor" title="Add New Article">', $html);
            $html = str_replace('<a href="#settings" title="Settings">', '<a href="/admin/contact" title="Contact messages"><i class="fas fa-envelope" aria-hidden="true"></i><span>Contact messages</span></a><a href="#settings" title="Settings">', $html);
            $html = str_replace('<a href="#settings" title="Settings">', '<a href="/admin/translations" title="Translation Review"><i class="fas fa-language" aria-hidden="true"></i><span>Translation Review</span></a><a href="#settings" title="Settings">', $html);
            $html = str_replace('>Save Translation</button>', '>Approve Translation</button>', $html);
        }
        if ($private) $headers['Cache-Control'] = 'no-store';
        return response($html, 200, $headers);
    }

    public function asset(string $path)
    {
        if (in_array($path, ['dna-news.css', 'dna-locales.css', 'dna-news-admin.js', 'dna-public-language.js', 'dna-design.css', 'dna-public-theme.css', 'dna-language-transition.js', 'dna-sign-in.js'], true)) {
            $type = str_ends_with($path, '.css') ? 'text/css' : 'text/javascript';
            return response()->file(public_path($path), ['Content-Type' => $type.'; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
        }
        $fixed = [
            'admin.js' => 'backend/admin.js',
            'admin-layout.js' => 'backend/admin-layout.js',
            'dna-admin.css' => 'backend/admin.css',
            'article-format.mjs' => 'backend/article-format.mjs',
        ];
        abort_unless(isset($fixed[$path]) || preg_match('~^(?:(?:assets|demo)/)?[a-z0-9_./-]+\.(?:css|m?js|png|jpe?g|gif|webp|svg|eot|woff2?|ttf|html|txt|xml)$~i', $path), 404);
        if (!isset($fixed[$path])) {
            abort_if(str_contains($path, '..') || str_starts_with($path, '.') || str_contains($path, '/.'), 404);
            abort_if(str_contains($path, '/') && !preg_match('~^(assets|demo)/~', $path), 404);
            abort_if(str_ends_with($path, '.html') && !str_starts_with($path, 'demo/'), 404);
            abort_if(!str_contains($path, '/') && str_ends_with($path, '.mjs') && !in_array($path, ['languages.mjs','site-language.mjs'], true), 404);
        }
        $file = realpath($this->root().'/'.($fixed[$path] ?? $path));
        abort_unless($file && is_file($file) && str_starts_with(str_replace('\\', '/', $file), str_replace('\\', '/', realpath($this->root())).'/'), 404);
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'js', 'mjs' => 'text/javascript; charset=UTF-8',
            'css' => 'text/css; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'html' => 'text/html; charset=UTF-8',
            default => null,
        };
        $type = $mime ? ['Content-Type' => $mime] : [];
        return response()->file($file, $type + ['X-Content-Type-Options' => 'nosniff']);
    }

    public function publicLabels(Request $request, PageTranslations $pages)
    {
        $data = $request->validate([
            'page' => ['required', Rule::in([...self::PUBLIC, 'public-interface'])],
            'language' => ['required', Rule::in(Translator::LANGUAGES)],
        ]);
        $language = $data['language'];
        if ($language === 'en') return response()->json((object) []);
        $labels = $pages->bundled($language);
        if (isset(PageTranslations::PAGES[$data['page']])) {
            $labels += $pages->published($data['page'], $language);
        }

        return response()->json($labels);
    }

    public function adminLabels(Request $request, Translator $translator)
    {
        return $this->labels($request, $translator, ['admin']);
    }

    private function labels(Request $request, Translator $translator, array $pages)
    {
        $data = $request->validate(['page' => ['required', Rule::in($pages)], 'language' => ['required', Rule::in(Translator::LANGUAGES)]]);
        $source = file_get_contents($this->template($data['page']));
        $language = $data['language'];
        if ($language === 'en') return response()->json((object) []);
        $key = 'website:'.hash('sha256', $source).':'.$language;
        return response()->json(Cache::lock($key.':lock', 180)->block(15, function () use ($key, $source, $language, $translator) {
            return Cache::remember($key, now()->addDays(30), function () use ($source, $language, $translator) {
                $doc = new DOMDocument();
                @$doc->loadHTML('<?xml encoding="UTF-8">'.$source, LIBXML_NONET);
                $query = new DOMXPath($doc);
                $nodes = $query->query('//body//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template or ancestor::textarea)]');
                $strings = [];
                foreach ($nodes as $node) {
                    $content = trim(preg_replace('/\s+/u', ' ', $node->nodeValue));
                    if ($content !== '' && preg_match('/\p{L}/u', $content)) $strings[$content] = $content;
                }
                $strings = array_values($strings);
                return array_combine($strings, $translator->texts($strings, $language, 20));
            });
        }));
    }
}

