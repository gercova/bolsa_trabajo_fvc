<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * HTML tags permitted from CKEditor rich text output.
     *
     * @var array<int, string>
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'mark', 'sub', 'sup',
        'blockquote', 'code', 'pre',
        'ul', 'ol', 'li',
        'a',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'colgroup', 'col',
        'figure', 'figcaption',
        'span', 'div',
    ];

    /**
     * Tags whose entire subtree (including text content) must be removed.
     *
     * @var array<int, string>
     */
    private const STRIP_WITH_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'applet',
        'form', 'input', 'textarea', 'button', 'select', 'option',
        'meta', 'link', 'base', 'svg', 'math', 'noscript',
    ];

    /**
     * Attributes permitted per element (in addition to global class & sanitized style).
     *
     * @var array<string, array<int, string>>
     */
    private const TAG_ALLOWED_ATTRIBUTES = [
        'a' => ['href', 'target', 'rel', 'title'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan', 'scope'],
        'col' => ['span'],
        'ol' => ['start', 'type', 'reversed'],
    ];

    /**
     * CSS properties permitted inside inline style attributes.
     *
     * @var array<int, string>
     */
    private const ALLOWED_CSS_PROPERTIES = [
        'color',
        'background-color',
        'font-size',
        'font-family',
        'text-align',
        'text-decoration',
        'border',
        'border-color',
        'border-style',
        'border-width',
        'width',
        'height',
        'vertical-align',
        'padding',
        'margin-left',
    ];

    /**
     * Sanitize untrusted HTML string while preserving safe CKEditor formatting.
     */
    public static function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $previousState = libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="__sanitizer_root__">'.$html.'</div></body></html>';
        $encoded = mb_encode_numericentity($wrapped, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');

        $dom->loadHTML($encoded, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        $root = $dom->getElementById('__sanitizer_root__');
        if (! $root instanceof DOMElement) {
            return e(strip_tags($html));
        }

        self::sanitizeChildren($root);

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }

        return trim($result);
    }

    /**
     * Determine whether an HTML fragment has no meaningful visible text.
     */
    public static function isMeaningfullyEmpty(?string $html): bool
    {
        if ($html === null || trim($html) === '') {
            return true;
        }

        $plain = self::toPlainText($html);

        return $plain === '';
    }

    /**
     * Convert HTML content cleanly into readable plain text.
     */
    public static function toPlainText(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $spaced = preg_replace('/<\/(?:p|div|li|h[1-6]|tr|blockquote)>|<br\s*\/?>/i', ' ', $html) ?? $html;
        $decoded = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = preg_replace('/[\s\x{00A0}]+/u', ' ', $decoded) ?? $decoded;

        return trim($normalized);
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);

                continue;
            }

            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (in_array($tag, self::STRIP_WITH_CONTENT_TAGS, true)) {
                    $parent->removeChild($child);

                    continue;
                }

                // Recurse first so nested structures are sanitized
                self::sanitizeChildren($child);

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    // Unwrap disallowed non-dangerous tags, preserving text/safe inner markup
                    while ($child->firstChild) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);

                    continue;
                }

                self::sanitizeAttributes($child, $tag);
            }
        }
    }

    private static function sanitizeAttributes(DOMElement $element, string $tag): void
    {
        $allowedForTag = self::TAG_ALLOWED_ATTRIBUTES[$tag] ?? [];
        $globalAllowed = ['class', 'style'];
        $allowed = array_merge($globalAllowed, $allowedForTag);

        $attributesToRemove = [];
        foreach ($element->attributes as $attr) {
            $attrName = strtolower($attr->nodeName);
            if (str_starts_with($attrName, 'on') || ! in_array($attrName, $allowed, true)) {
                $attributesToRemove[] = $attr->nodeName;
            }
        }

        foreach ($attributesToRemove as $attrName) {
            $element->removeAttribute($attrName);
        }

        if ($element->hasAttribute('style')) {
            $cleanStyle = self::sanitizeInlineStyle($element->getAttribute('style'));
            if ($cleanStyle === '') {
                $element->removeAttribute('style');
            } else {
                $element->setAttribute('style', $cleanStyle);
            }
        }

        if ($element->hasAttribute('class')) {
            $classes = preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];
            $safeClasses = array_filter($classes, fn (string $c): bool => (bool) preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $c));
            if ($safeClasses === []) {
                $element->removeAttribute('class');
            } else {
                $element->setAttribute('class', implode(' ', $safeClasses));
            }
        }

        if ($tag === 'a') {
            $href = trim($element->getAttribute('href'));
            if (! self::isSafeHref($href)) {
                $element->removeAttribute('href');
            }

            if (strtolower($element->getAttribute('target')) === '_blank') {
                $element->setAttribute('rel', 'noopener noreferrer');
            } else {
                $element->removeAttribute('target');
            }
        }
    }

    private static function isSafeHref(string $href): bool
    {
        if ($href === '') {
            return false;
        }

        // Reject control characters / whitespace obfuscation before scheme checks
        $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($href)) ?? '';
        if (str_starts_with($normalized, 'javascript:') || str_starts_with($normalized, 'vbscript:') || str_starts_with($normalized, 'data:')) {
            return false;
        }

        return str_starts_with($href, '#')
            || str_starts_with($href, '/')
            || (bool) preg_match('/^(https?|mailto|tel):/i', $href);
    }

    private static function sanitizeInlineStyle(string $style): string
    {
        $declarations = explode(';', $style);
        $cleanDeclarations = [];

        foreach ($declarations as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $value] = explode(':', $declaration, 2);
            $property = strtolower(trim($property));
            $value = trim($value);

            if (! in_array($property, self::ALLOWED_CSS_PROPERTIES, true) || $value === '') {
                continue;
            }

            // Block unsafe CSS functions or constructs
            if (preg_match('/(url\s*\(|expression\s*\(|@import|javascript:|vbscript:|-moz-binding)/i', $value)) {
                continue;
            }

            $cleanDeclarations[] = $property.': '.$value;
        }

        return implode('; ', $cleanDeclarations);
    }
}
