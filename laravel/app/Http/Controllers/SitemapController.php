<?php
namespace App\Http\Controllers;

use App\Models\News;
use Illuminate\Support\Str;

class SitemapController
{
    public function __invoke()
    {
        $base = 'https://digitalnewsassociation.com';
        $pages = ['/', '/news', '/about', '/the-srb', '/why-join-dna', '/members', '/board', '/contact'];
        $urls = array_map(fn (string $path) => [$base.$path, now()->toDateString()], $pages);
        foreach (News::query()->published()->orderBy('id')->get(['id', 'title', 'updated_at']) as $article) {
            $slug = (Str::slug(strip_tags($article->title)) ?: 'article').'-'.$article->id;
            $urls[] = [$base.'/news/'.$slug, ($article->updated_at ?? $article->published_at ?? now())->toDateString()];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as [$url, $modified]) {
            $xml .= '<url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</loc><lastmod>'.$modified.'</lastmod></url>';
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
