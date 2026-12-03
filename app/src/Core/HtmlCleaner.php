<?php
declare(strict_types=1);

namespace GF\Core;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Sanificazione HTML ad allowlist (contenuti importati o scritti nell'editor).
 * Rimuove script, stili, eventi, attributi non ammessi e URL pericolosi; "srotola" i wrapper (div/span di Elementor).
 */
final class HtmlCleaner
{
    private const KEEP = ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'a', 'strong', 'b', 'em', 'i', 'u', 'img', 'figure', 'figcaption',
        'blockquote', 'code', 'pre', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'br', 'hr', 'sup', 'sub'];
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'select', 'textarea', 'svg', 'noscript', 'template', 'link', 'meta'];
    private const ATTRS = ['a' => ['href', 'title'], 'img' => ['src', 'alt', 'width', 'height'], 'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan']];

    /** @param callable(string):string|null $rewriteUrl */
    public static function clean(string $html, ?callable $rewriteUrl = null): string
    {
        if (trim($html) === '') {
            return '';
        }
        $html = preg_replace('/<!--.*?-->/s', '', $html);
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="gf-root">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        $root = $doc->getElementById('gf-root') ?? $doc->documentElement;
        self::walk($root, $rewriteUrl);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        // h1 nel corpo → h2 (la pagina ha già il suo h1); paragrafi vuoti (anche solo con <br>, usati come spaziatori) rimossi.
        $out = preg_replace(['#<p>(\s|&nbsp;|\xc2\xa0|<br\s*/?>)*</p>#u', '#\n{3,}#'], ['', "\n\n"], $out);
        return trim($out);
    }

    private static function walk(DOMNode $node, ?callable $rewrite): void
    {
        for ($child = $node->firstChild; $child; $child = $next) {
            $next = $child->nextSibling;
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if ($tag === 'h1') {
                    $child = self::rename($child, 'h2');
                    $tag = 'h2';
                } elseif ($tag === 'h5' || $tag === 'h6') {
                    $child = self::rename($child, 'h4');
                    $tag = 'h4';
                }
                if (in_array($tag, self::DROP, true)) {
                    $node->removeChild($child);
                    continue;
                }
                self::walk($child, $rewrite);
                if (!in_array($tag, self::KEEP, true)) {
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }
                self::filterAttributes($child, $tag, $rewrite);
            } elseif ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);
            }
        }
    }

    private static function rename(DOMElement $el, string $tag): DOMElement
    {
        $new = $el->ownerDocument->createElement($tag);
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);
        return $new;
    }

    private static function filterAttributes(DOMElement $el, string $tag, ?callable $rewrite): void
    {
        $allowed = self::ATTRS[$tag] ?? [];
        if ($tag === 'sup' && module('footnotes')) {
            $allowed[] = 'data-note'; // segnaposto nota (modulo footnotes)
        }
        if ($tag === 'figure' && module('embeds')) {
            $allowed[] = 'data-embed'; // video/audio incorporato (modulo embeds)
        }
        foreach (iterator_to_array($el->attributes) as $attr) {
            if (!in_array($attr->name, $allowed, true)) {
                $el->removeAttribute($attr->name);
            }
        }
        foreach (['href', 'src'] as $a) {
            if ($el->hasAttribute($a)) {
                $v = trim($el->getAttribute($a));
                if (!preg_match('#^(https?:|mailto:|tel:|/|\#)#i', $v)) {
                    $el->removeAttribute($a);
                    continue;
                }
                $el->setAttribute($a, $rewrite ? $rewrite($v) : $v);
            }
        }
        if ($tag === 'a' && preg_match('#^https?://#i', $el->getAttribute('href')) && !str_contains($el->getAttribute('href'), SITE['domain'])) {
            $el->setAttribute('rel', 'noopener');
        }
        if ($el->hasAttribute('data-note')) {
            if (!preg_match('/^[A-Za-z0-9-]{1,64}$/', $el->getAttribute('data-note'))) {
                $el->removeAttribute('data-note');
            } else {
                while ($el->firstChild) {
                    $el->removeChild($el->firstChild); // il numero lo genera il render
                }
            }
        }
        if ($el->hasAttribute('data-embed')) {
            $n = \GF\Modules\Embeds::normalize($el->getAttribute('data-embed'));
            if ($n === null) {
                $el->removeAttribute('data-embed');
            } else {
                $el->setAttribute('data-embed', $n);
                while ($el->firstChild) {
                    $el->removeChild($el->firstChild);
                }
            }
        }
        if ($tag === 'img') {
            $el->setAttribute('loading', 'lazy');
            $el->setAttribute('decoding', 'async');
        }
    }
}
