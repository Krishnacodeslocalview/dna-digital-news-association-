<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;

class PublicLocalization
{
    public function legacyPage(string $html, string $page, string $locale, PageTranslations $pages): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        $query = new DOMXPath($document);
        foreach ($document->childNodes as $node) {
            if ($node->nodeType === XML_PI_NODE) {
                $document->removeChild($node);
                break;
            }
        }

        $document->documentElement->setAttribute('lang', $locale);
        $document->documentElement->setAttribute('dir', $locale === 'ur' ? 'rtl' : 'ltr');
        foreach ($query->query('//script[contains(@src,"site-language.mjs")]') as $script) {
            $script->parentNode->removeChild($script);
        }

        $loader = $document->getElementById('page-loader');
        if ($loader) {
            $loader->parentNode->removeChild($loader);
        }

        $fallback = false;
        if ($locale !== 'en') {
            $targets = $this->targets($query);
            $sources = array_values(array_unique(array_column($targets, 2)));
            $matches = array_intersect_key($pages->bundled($locale), array_flip($sources));
            $published = $pages->values($pages->stored($page, $locale)?->approved);
            $interface = $locale === 'kn' ? app('translation.loader')->load($locale, '*', '*') : [];
            foreach (array_diff($sources, array_keys($matches)) as $source) {
                $translation = $published[hash('sha256', $source)] ?? null;
                if (is_string($translation) && $translation !== '') $matches[$source] = $translation;
                elseif (isset($interface[$source])) $matches[$source] = $interface[$source];
                else $fallback = true;
            }

            foreach ($targets as [$target, $attribute, $source, $original]) {
                if (!isset($matches[$source])) continue;
                $replacement = preg_replace_callback('/\S(?:[\s\S]*\S)?/u', fn () => $matches[$source], $original, 1);
                if ($attribute === null) $target->data = $replacement;
                else $target->setAttribute($attribute, $replacement);
            }
        }

        if ($locale === 'kn') {
            $status = $document->getElementById('home-news-status');
            if ($status) {
                $status->setAttribute('data-empty-message', __('No news has been published yet.'));
                $status->setAttribute('data-error-message', __('News is temporarily unavailable. Please try again later.'));
            }
            $count = $document->getElementById('members-count');
            if ($count) {
                $count->setAttribute('data-count-template', __('Showing :count members'));
            }
        }

        $selector = view('partials.language')->render();
        $controls = $query->query('//*[contains(concat(" ",normalize-space(@class)," ")," site-language-control ")]');
        foreach ($controls as $control) {
            $control->parentNode->replaceChild($this->fragment($document, $selector), $control);
        }
        foreach ($query->query('//*[@id="mobile-drawer"]') as $drawer) {
            $drawer->insertBefore($this->fragment($document, $selector), $drawer->firstChild);
        }
        $footer = $query->query('//footer//*[contains(concat(" ",normalize-space(@class)," ")," footer-bottom ")]')->item(0);
        if ($footer instanceof DOMElement) {
            $footer->appendChild($this->fragment($document, $selector));
        }
        if ($fallback) {
            $body = $document->getElementsByTagName('body')->item(0);
            $notice = $document->createElement('p');
            $notice->setAttribute('class', 'dna-language-notice');
            $notice->setAttribute('role', 'status');
            $notice->appendChild($document->createTextNode(__('public.page_fallback')));
            $navigation = $query->query('/html/body/nav')->item(0);
            $body->insertBefore($notice, $navigation?->nextSibling ?? $body->firstChild);
        }

        return $document->saveHTML();
    }

    private function targets(DOMXPath $query): array
    {
        $exclude = 'ancestor::script or ancestor::style or ancestor::noscript or ancestor::textarea or ancestor::template'
            .' or ancestor-or-self::*[@translate="no" or contains(concat(" ",normalize-space(@class)," ")," site-language-control ")]'
            .' or ancestor-or-self::*[contains(@class,"member-avatar") or contains(@class,"member-name") or contains(@class,"member-url")'
            .' or contains(@class,"portal-title") or contains(@class,"portal-link") or contains(@class,"president-photo")]'
            .' or ancestor::h3[parent::*[contains(@class,"president-meta")]]'
            .' or ancestor::a[starts-with(@href,"mailto:") or starts-with(@href,"tel:")]'
            .' or ancestor::h6[parent::*[contains(@class,"member-card")]]';
        $targets = [];
        foreach ($query->query('//body//text()[not('.$exclude.')]|//head/title/text()') as $node) {
            $this->record($targets, $node, null, $node->nodeValue);
        }
        foreach ($query->query('//body//*[not('.$exclude.')]') as $element) {
            foreach (['aria-label', 'title', 'placeholder', 'data-label', 'alt'] as $attribute) {
                if ($element->hasAttribute($attribute)) {
                    $this->record($targets, $element, $attribute, $element->getAttribute($attribute));
                }
            }
        }

        return $targets;
    }

    private function record(array &$targets, $node, ?string $attribute, string $text): void
    {
        $source = trim(preg_replace('/\s+/u', ' ', $text));
        if ($source !== 'Digital News Association' && preg_match('/\p{L}/u', $source) && !preg_match('~^(?:https?://|www\.)|^[^ ]+@[^ ]+$~i', $source)) {
            $targets[] = [$node, $attribute, $source, $text];
        }
    }

    public function sources(string $html): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);

        return array_values(array_unique(array_column($this->targets(new DOMXPath($document)), 2)));
    }

    private function fragment(DOMDocument $document, string $html): DOMElement
    {
        $fragment = new DOMDocument('1.0', 'UTF-8');
        @$fragment->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);

        return $document->importNode($fragment->getElementsByTagName('form')->item(0), true);
    }
}
