<?php

namespace Tests\Feature;

use App\Models\Guide\General_info;
use App\Models\Guide\Locale_article;
use App\Services\Html\RichTextSanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** docs/FUNCTIONS_DOCS/global/rich_text_sanitizer.md */
class RichTextSanitizerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_scripts_handlers_and_unsafe_links_are_removed(): void
    {
        $clean = RichTextSanitizer::clean('<p onclick="x()">Hi</p><script>alert(1)</script><img src="x" onerror="alert(1)"><svg onload="x()"></svg>'
            . '<a href="javascript:alert(1)">a</a><a href="java&#9;script:alert(1)">b</a><form action="/x"><input name="p"></form><iframe srcdoc="<script>1</script>"></iframe>');

        foreach (['onclick', 'onerror', 'onload', '<script', 'javascript', 'script:', '<form', '<input', 'srcdoc', '<svg'] as $bad) {
            $this->assertStringNotContainsString($bad, $clean);
        }
        $this->assertStringContainsString('<p>Hi</p>', $clean);
    }

    public function test_only_known_embed_hosts_and_no_page_covering_styles(): void
    {
        $frame = fn ($src) => RichTextSanitizer::clean('<iframe src="' . $src . '" width="600"></iframe>');
        foreach (['https://www.google.com/maps/embed?pb=!1m18', 'https://www.youtube.com/embed/abc', '//if-cdn.com/xyz'] as $src) {
            $this->assertStringContainsString('src="' . $src . '"', $frame($src));
        }
        foreach (['https://evil.test/x', 'https://google.com.evil.test/', 'https://evilgoogle.com/', 'data:text/html,x', '/login'] as $src) {
            $this->assertStringNotContainsString('src=', $frame($src), $src);
        }
        $this->assertStringNotContainsString('style', RichTextSanitizer::clean('<div style="position:fixed;top:0">x</div>'));
        $this->assertStringContainsString('style="color: red"', RichTextSanitizer::clean('<span style="color: red">x</span>'));
    }

    public function test_normal_texts_keep_their_content(): void
    {
        foreach (['M&M', '<10 m', '', 'Kazbegi'] as $plain) $this->assertSame($plain, RichTextSanitizer::clean($plain));
        $this->assertNull(RichTextSanitizer::clean(null));

        $html = '<h2 id="a">It\'s 5+5=10 @ crag</h2><ul><li>ერთი</li></ul><table><tbody><tr><td class="ql-tw-50" data-row="1">x</td></tr></tbody></table>';
        $this->assertSame($html, RichTextSanitizer::clean($html));
        $this->assertStringContainsString('href="tel:(+995)557300700"', RichTextSanitizer::clean('<a href="tel:(+995) 557 300 700">call</a>'));

        // longer than the library's default limit: must not be cut
        $long = str_repeat('<p>რთული მარშრუტი</p>', 3000);
        $this->assertSame($long, RichTextSanitizer::clean($long));
    }

    public function test_models_clean_on_save_and_before_raw_inserts(): void
    {
        $bad = '<p>ok</p><script>alert(1)</script>';
        $info = new General_info;
        $info->title = 't';
        $info->text_us = $info->text_ka = $bad;
        $info->is_show = 1;
        $info->save();
        $this->assertSame('<p>ok</p>', $info->fresh()->text_us);

        $this->assertSame('<p>ok</p>', Locale_article::clean_html_fields(['title' => 'x', 'text' => $bad])['text']);
    }
}
