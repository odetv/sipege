<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * Daftar tag HTML yang diizinkan untuk konten surat/notifikasi kaya teks.
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'div', 'span', 'b', 'strong', 'i', 'em', 'u', 's', 'strike',
        'sub', 'sup', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'hr', 'a', 'img',
    ];

    private const DROP_CONTENT_TAGS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'svg', 'math', 'noscript', 'template', 'link', 'meta', 'base',
        'form', 'input', 'button', 'textarea', 'select', 'option',
    ];

    private const ALLOWED_ATTRS = [
        'a' => ['href', 'title', 'target', 'rel', 'class', 'style'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'class', 'style'],
        'td' => ['colspan', 'rowspan', 'align', 'valign', 'width', 'class', 'style'],
        'th' => ['colspan', 'rowspan', 'align', 'valign', 'width', 'class', 'style'],
        'table' => ['border', 'cellpadding', 'cellspacing', 'width', 'align', 'class', 'style'],
        '*' => ['class', 'style', 'align'],
    ];

    private const ALLOWED_STYLE_PROPS = [
        'text-align', 'color', 'background-color', 'font-size', 'font-weight',
        'font-style', 'font-family', 'text-decoration', 'line-height',
        'margin', 'margin-top', 'margin-bottom', 'margin-left', 'margin-right',
        'padding', 'padding-top', 'padding-bottom', 'padding-left', 'padding-right',
        'border', 'border-top', 'border-bottom', 'border-left', 'border-right',
        'border-collapse', 'width', 'height', 'vertical-align', 'white-space',
    ];

    /**
     * Bersihkan markup HTML dengan allowlist tag & atribut ketat (mencegah XSS).
     */
    public static function sanitizeRichHtml(?string $rawHtml): string
    {
        if ($rawHtml === null || trim($rawHtml) === '') {
            return '';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $prevUseErrors = libxml_use_internal_errors(true);
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>' . $rawHtml . '</body></html>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }

        self::sanitizeNodeChildren($body);

        $output = '';
        foreach ($body->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return $output;
    }

    /**
     * Sanitasi rekursif field teks/HTML di dalam struktur array konten_generator.
     */
    public static function sanitizeGeneratorPayload(mixed $payload): mixed
    {
        if (is_string($payload)) {
            return self::sanitizeRichHtml($payload);
        }

        if (!is_array($payload)) {
            return $payload;
        }

        $sanitized = [];
        foreach ($payload as $key => $value) {
            $sanitized[$key] = self::sanitizeGeneratorPayload($value);
        }

        return $sanitized;
    }

    private static function sanitizeNodeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_CONTENT_TAGS, true)) {
                $parent->removeChild($child);
                continue;
            }

            self::sanitizeNodeChildren($child);

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
                continue;
            }

            self::sanitizeAttributes($child, $tag);
        }
    }

    private static function sanitizeAttributes(DOMElement $el, string $tag): void
    {
        $allowedForTag = array_merge(self::ALLOWED_ATTRS['*'], self::ALLOWED_ATTRS[$tag] ?? []);
        $attrsToRemove = [];

        foreach ($el->attributes as $attr) {
            $attrName = strtolower($attr->name);
            if (str_starts_with($attrName, 'on') || !in_array($attrName, $allowedForTag, true)) {
                $attrsToRemove[] = $attr->name;
                continue;
            }

            if ($attrName === 'href' || $attrName === 'src') {
                if (!self::isSafeUrl($attr->value, $attrName === 'src')) {
                    $attrsToRemove[] = $attr->name;
                }
            } elseif ($attrName === 'style') {
                $cleanStyle = self::sanitizeStyle($attr->value);
                if ($cleanStyle === '') {
                    $attrsToRemove[] = $attr->name;
                } else {
                    $el->setAttribute('style', $cleanStyle);
                }
            }
        }

        foreach ($attrsToRemove as $name) {
            $el->removeAttribute($name);
        }

        if ($tag === 'a' && $el->getAttribute('target') === '_blank') {
            $el->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function isSafeUrl(string $url, bool $allowDataImage): bool
    {
        $clean = trim(html_entity_decode($url, ENT_QUOTES, 'UTF-8'));
        $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($clean)) ?? '';

        if ($normalized === '' || str_starts_with($normalized, 'javascript:') || str_starts_with($normalized, 'vbscript:')) {
            return false;
        }

        if (str_starts_with($normalized, '#') || str_starts_with($normalized, '/')) {
            return !str_starts_with($normalized, '//');
        }

        if (str_starts_with($normalized, 'https://') || str_starts_with($normalized, 'http://') || (!$allowDataImage && str_starts_with($normalized, 'mailto:'))) {
            return true;
        }

        if ($allowDataImage && preg_match('#^data:image/(png|jpeg|jpg|webp|gif);base64,[a-z0-9+/=]+$#i', $clean)) {
            return true;
        }

        return false;
    }

    private static function sanitizeStyle(string $style): string
    {
        $lower = strtolower($style);
        if (str_contains($lower, 'url(') || str_contains($lower, 'expression') || str_contains($lower, 'behavior') || str_contains($lower, '@import')) {
            return '';
        }

        $safePairs = [];
        foreach (explode(';', $style) as $decl) {
            $parts = explode(':', $decl, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $prop = strtolower(trim($parts[0]));
            $val = trim($parts[1]);
            if (in_array($prop, self::ALLOWED_STYLE_PROPS, true) && $val !== '' && !preg_match('/[<>"\']/', $val)) {
                $safePairs[] = "{$prop}: {$val}";
            }
        }

        return implode('; ', $safePairs);
    }
}
