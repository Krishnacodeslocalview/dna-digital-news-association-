<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class PageTranslations
{
    public const PAGES = ['index' => 'Home, About and Board', 'members' => 'Members', 'members2' => 'Members (alternate)'];

    public function source(string $page): string
    {
        abort_unless(isset(self::PAGES[$page]), 404);
        $html = file_get_contents(dirname(base_path()).'/'.$page.'.html');

        return str_replace(['<h5>Contact Us</h5>', '<a href="#contact">Contact</a>', '<a href="index.html#contact">Contact</a>'],
            ['<h5><a href="/contact">Contact Us</a></h5>', '<a href="/contact">Contact</a>', '<a href="/contact">Contact</a>'], $html);
    }

    public function bundled(string $language): array
    {
        $labels = array_combine(array_values(trans('public', [], 'en')), array_values(trans('public', [], $language)));
        return $labels + ['Why Join' => $labels['Why Join DNA'], 'Know the Rules' => $labels['Rules']];
    }

    public function slots(string $page, string $language): array
    {
        $strings = app(PublicLocalization::class)->sources($this->source($page));
        $slots = [];
        $bundled = $this->bundled($language);
        foreach ($strings as $source) {
            if (!array_key_exists($source, $bundled)) $slots[hash('sha256', $source)] = $source;
        }

        return $slots;
    }

    public function published(string $page, string $language): array
    {
        $approved = $this->approvedForPublic($page, $language);
        $result = [];
        foreach ($this->slots($page, $language) as $id => $source) {
            if (isset($approved[$id]) && $approved[$id] !== '') $result[$source] = $approved[$id];
        }

        return $result;
    }

    public function approvedForPublic(string $page, string $language): array
    {
        try {
            return $this->values($this->stored($page, $language)?->approved);
        } catch (QueryException $exception) {
            report($exception);

            return [];
        }
    }


    public function stored(string $page, string $language): ?object
    {
        return DB::table('dna_page_translations')->where(compact('page', 'language'))->first();
    }

    public function values(?string $stored): array
    {
        return $stored === null ? [] : json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
    }

    public function store(string $page, string $language, string $action, array $entries): void
    {
        $key = compact('page', 'language');
        $table = DB::table('dna_page_translations');
        $table->insertOrIgnore($key + ['status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $values = ['status' => $action, 'updated_at' => now()];
        if ($action !== 'rejected') $values['draft'] = json_encode($entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if ($action === 'approved') $values['approved'] = $values['draft'];
        $table->where($key)->update($values);
    }

    public function saveGeneratedDraft(string $page, string $language, array $entries): void
    {
        $key = compact('page', 'language');
        $table = DB::table('dna_page_translations');
        $table->insertOrIgnore($key + ['status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        $table->where($key)->whereNull('draft')->whereNull('approved')->update([
            'draft' => json_encode($entries, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'updated_at' => now(),
        ]);
    }
}
