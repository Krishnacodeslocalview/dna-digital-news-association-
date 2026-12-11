<?php

namespace App\Http\Controllers;

use App\Services\PageTranslations;
use App\Services\Translator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PageTranslationController
{
    public function index(Request $request, PageTranslations $pages)
    {
        $data = $this->selection($request);
        $page = $data['page'] ?? 'index';
        $language = $data['language'] ?? 'hi';
        $slots = $pages->slots($page, $language);
        $stored = $pages->stored($page, $language);
        $draft = $pages->values($stored?->draft ?? $stored?->approved);
        if ($language === 'kn' && !$stored) {
            $suggestions = trans('page-drafts', [], $language);
            foreach ($slots as $id => $source) {
                if (isset($suggestions[$source])) $draft[$id] = $suggestions[$source];
            }
        }
        $published = array_intersect_key($pages->values($stored?->approved), $slots);

        return response()->view('translations.pages', compact('page', 'language', 'slots', 'draft', 'published', 'stored'))
            ->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, PageTranslations $pages, Translator $translator)
    {
        $data = $this->selection($request, true);
        $page = $data['page'];
        $language = $data['language'];
        $action = $request->validate(['action' => 'required|in:pending,approved,rejected,generate'])['action'];
        $slots = $pages->slots($page, $language);
        $redirect = redirect()->route('translation.pages', compact('page', 'language'));

        if ($action === 'generate') {
            $stored = $pages->stored($page, $language);
            if ($stored?->draft !== null || $stored?->approved !== null) {
                return $redirect->withErrors(['translation' => 'A saved translation already exists. Edit the reviewed text below.']);
            }
            try {
                $entries = array_combine(array_keys($slots), $translator->texts(array_values($slots), $language, 30));
                $pages->saveGeneratedDraft($page, $language, $entries);
            } catch (HttpExceptionInterface $error) {
                return $redirect->withErrors(['translation' => $error->getMessage()]);
            }
            return $redirect->with('translation_saved', true);
        }

        $data = $request->validate(['entries' => 'sometimes|array|max:500', 'entries.*' => 'nullable|string|max:4000']);
        $entries = array_filter(array_intersect_key($data['entries'] ?? [], $slots), fn ($value) => $value !== null && $value !== '');
        $pages->store($page, $language, $action, $entries);

        return $redirect->with('translation_saved', true);
    }

    private function selection(Request $request, bool $required = false): array
    {
        return $request->validate([
            'page' => [$required ? 'required' : 'nullable', Rule::in(array_keys(PageTranslations::PAGES))],
            'language' => [$required ? 'required' : 'nullable', Rule::in(array_diff(Translator::LANGUAGES, ['en']))],
        ]);
    }
}
