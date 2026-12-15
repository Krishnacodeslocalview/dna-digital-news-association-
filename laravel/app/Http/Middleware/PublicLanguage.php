<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PublicLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is('/', 'index', 'index.html', 'about', 'srb', 'board', 'members', 'members.html', 'members2',
            'members2.html', 'news', 'news.html', 'news/*', 'contact')) {
            return $next($request);
        }

        $languages = config('news.languages');
        $explicit = $request->query('language');
        $selected = is_string($explicit) && isset($languages[$explicit]);
        $stored = $request->cookie('dna_language');
        $preference = is_string($stored) && isset($languages[$stored]) ? $stored : null;
        $newsPage = $request->is('news', 'news/*');
        $language = $selected ? $explicit : $preference;
        if ($language === null) {
            $language = $newsPage ? $request->getPreferredLanguage(array_keys($languages)) : 'en';
        }
        $previous = app()->getLocale();
        app()->setLocale($language);

        try {
            $response = $next($request);
            if (!$request->expectsJson() && in_array($response->getStatusCode(), [404, 419, 429], true)) {
                $response->setContent(view('errors.public')->render());
            }
        } finally {
            app()->setLocale($previous);
        }
        $response->headers->set('Content-Language', $language);
        $response->setVary($newsPage ? 'Cookie, Accept-Language' : 'Cookie', false);
        if ($selected) {
            $response->headers->setCookie(cookie('dna_language', $language, 60 * 24 * 365));
        }

        return $response;
    }
}
