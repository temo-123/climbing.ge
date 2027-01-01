<?php

namespace App\Services\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/** iframe src: known embed hosts only. style: nothing that covers the page or loads a URL. */
class EmbedAttributeSanitizer implements AttributeSanitizerInterface
{
    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): ?array
    {
        return ['src', 'style'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if ($attribute === 'style') {
            // a backslash or comment can hide the words below from this check
            return preg_match('~\\\\|/\*|url\s*\(|expression\s*\(|@import|position\s*:\s*(fixed|sticky)~i', $value) ? null : $value;
        }
        return $element !== 'iframe' || self::is_allowed_host($value) ? $value : null;
    }

    private static function is_allowed_host(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (config('html.iframe_hosts') as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) return true;
        }
        return false;
    }
}
