<?php

namespace App\Support\PrintLayouts;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Sanitiza HTML/CSS de blocos customHtml (whitelist estrita) usando DOMDocument —
 * um parser real evita as armadilhas clássicas de sanitização via regex (markup
 * malformado, comentários quebrando o casamento, variações de encoding).
 */
final class PrintLayoutHtmlSanitizer
{
    private const ALLOWED_TAGS = [
        'div', 'span', 'p', 'strong', 'em', 'b', 'i', 'u', 'br', 'hr',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'img',
    ];

    private const ALLOWED_ATTRS = [
        'class', 'style', 'src', 'alt', 'width', 'height', 'colspan', 'rowspan', 'align',
    ];

    private const ALLOWED_CSS_PROPS = [
        'color', 'background', 'background-color', 'background-image',
        'font-size', 'font-weight', 'font-family', 'font-style', 'text-align',
        'text-decoration', 'line-height', 'margin', 'margin-top', 'margin-right',
        'margin-bottom', 'margin-left', 'padding', 'padding-top', 'padding-right',
        'padding-bottom', 'padding-left', 'border', 'border-top', 'border-right',
        'border-bottom', 'border-left', 'border-radius', 'border-color', 'border-width',
        'border-style', 'width', 'height', 'max-width', 'display', 'flex-direction',
        'gap', 'justify-content', 'align-items', 'box-shadow', 'opacity',
    ];

    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $dom = new DOMDocument;

        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="utf-8"?><div>'.$html.'</div>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementsByTagName('div')->item(0);

        if (! $root instanceof DOMElement) {
            return '';
        }

        self::sanitizeChildren($root);

        $innerHtml = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $innerHtml .= $dom->saveHTML($child);
        }

        return trim($innerHtml);
    }

    private static function sanitizeChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMText) {
                continue;
            }

            if ($node instanceof DOMComment || ! $node instanceof DOMElement) {
                $parent->removeChild($node);

                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, ['script', 'style'], true)) {
                $parent->removeChild($node);

                continue;
            }

            // Sanitiza os filhos antes de decidir o destino deste nó (unwrap preserva texto).
            self::sanitizeChildren($node);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($node->firstChild !== null) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            self::sanitizeAttributes($node);
        }
    }

    private static function sanitizeAttributes(DOMElement $node): void
    {
        $toRemove = [];

        foreach (iterator_to_array($node->attributes) as $attr) {
            $name = strtolower($attr->name);
            $value = $attr->value;

            if (! in_array($name, self::ALLOWED_ATTRS, true)) {
                $toRemove[] = $attr->name;

                continue;
            }

            if ($name === 'style') {
                $node->setAttribute('style', self::sanitizeStyle($value));

                continue;
            }

            if ($name === 'src' && ! preg_match('#^(https?://|data:image/|/|\{\{)#i', $value)) {
                $toRemove[] = $attr->name;

                continue;
            }

            if (preg_match('/javascript\s*:/i', $value)) {
                $toRemove[] = $attr->name;
            }
        }

        foreach ($toRemove as $name) {
            $node->removeAttribute($name);
        }
    }

    public static function sanitizeStyle(string $style): string
    {
        $parts = [];

        foreach (explode(';', $style) as $declaration) {
            $declaration = trim($declaration);

            if ($declaration === '' || ! str_contains($declaration, ':')) {
                continue;
            }

            [$prop, $value] = array_map('trim', explode(':', $declaration, 2));
            $prop = strtolower($prop);

            if (! in_array($prop, self::ALLOWED_CSS_PROPS, true)) {
                continue;
            }

            if (preg_match('/expression|javascript|import|url\s*\(\s*[\'"]?\s*javascript/i', $value)) {
                continue;
            }

            $parts[] = $prop.': '.$value;
        }

        return implode('; ', $parts);
    }
}
