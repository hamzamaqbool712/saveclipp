<?php

namespace App\Services;

use DOMDocument;

class EmailTemplateSanitizer
{
    public function sanitize(string $html): string
    {
        $html = preg_replace('/<\?(?:php|=).*?\?>/is', '', $html) ?? '';
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (iterator_to_array($document->getElementsByTagName('*')) as $element) {
            if (in_array(strtolower($element->nodeName), ['script', 'iframe', 'object', 'embed', 'form', 'link', 'meta'], true)) {
                $element->parentNode?->removeChild($element);

                continue;
            }

            foreach (iterator_to_array($element->attributes ?? []) as $attribute) {
                $name = strtolower($attribute->name);
                $value = trim($attribute->value);
                if (str_starts_with($name, 'on') || in_array($name, ['srcdoc', 'action'], true) || preg_match('/^javascript:/i', $value)) {
                    $element->removeAttribute($attribute->name);
                }
            }
        }

        $output = $document->saveHTML() ?: '';

        return $output;
    }
}
