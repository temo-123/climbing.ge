<?php

namespace App\Services\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Allow-list for staff-written HTML (editor texts, pasted map / weather embeds), applied
 * when it is saved: App\Models\Concerns\SanitizesHtml. The site prints these values with
 * v-html, so a script in one of them would run as whoever opens the page.
 *
 * Kept: normal text markup, tables, images, inline styles, embeds from
 * config('html.iframe_hosts'). Dropped: scripts, event handlers, forms, javascript: links.
 *
 * Docs: docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md
 */
class RichTextSanitizer
{
    private static ?HtmlSanitizer $sanitizer = null;

    /** Symfony encodes these everywhere; only the double quote is needed inside attributes. */
    private const READABLE = ['&#039;' => "'", '&#43;' => '+', '&#61;' => '=', '&#64;' => '@', '&#96;' => '`'];

    public static function clean(?string $html): ?string
    {
        // plain text ("M&M", "<10 m") has no markup to clean: don't re-encode it
        if ($html === null || !preg_match('~<[a-z!/?]~i', $html)) return $html;

        self::$sanitizer ??= new HtmlSanitizer(self::config());
        return strtr(self::$sanitizer->sanitize(self::fix_contact_links($html)), self::READABLE);
    }

    /** "tel:(+995) 557 300 700" works in browsers, but a URL with spaces would be dropped as invalid. */
    private static function fix_contact_links(string $html): string
    {
        return preg_replace_callback('~(\bhref\s*=\s*)(["\'])\s*(tel|mailto):(.*?)\2~is', function ($m) {
            $address = strtolower($m[3]) === 'tel'
                ? preg_replace('~\s+~', '', $m[4])
                : str_replace(' ', '%20', preg_replace('~\s+(?=\?|$)|^\s+~', '', $m[4]));
            return $m[1] . $m[2] . $m[3] . ':' . $address . $m[2];
        }, $html) ?? $html;
    }

    private static function config(): HtmlSanitizerConfig
    {
        $config = (new HtmlSanitizerConfig())
            ->allowSafeElements()
            ->allowElement('iframe', ['src', 'width', 'height', 'allow', 'allowfullscreen', 'frameborder', 'scrolling', 'loading', 'referrerpolicy', 'sandbox', 'title', 'allowtransparency'])
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowMediaSchemes(['http', 'https', 'data'])
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->withAttributeSanitizer(new EmbedAttributeSanitizer())
            ->withMaxInputLength(-1);   // the default cuts texts at 20 000 characters

        foreach (['style', 'class', 'id', 'tabindex', 'border', 'cellpadding', 'cellspacing', 'data-oembed-url', 'data-row', 'data-list', 'data-cg-size'] as $attribute) {
            $config = $config->allowAttribute($attribute, '*');
        }
        return $config;
    }
}
