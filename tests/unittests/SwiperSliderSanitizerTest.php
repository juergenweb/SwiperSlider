<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderSanitizer;

/**
 * Allowlist based cleaning of texts, URLs and colors (security relevant)
 */
final class SwiperSliderSanitizerTest extends TestCase
{
    public function testCleanUrlKeepsAllowedUrls(): void
    {
        foreach(['https://example.com/a', '/relative/path', '#anchor', 'mailto:a@example.com', 'tel:+4312345'] as $url) {
            $this->assertSame($url, SwiperSliderSanitizer::cleanUrl($url));
        }
    }

    public function testCleanUrlRemovesDangerousSchemes(): void
    {
        foreach(['javascript:alert(1)', ' JaVaScRiPt:alert(1)', 'data:text/html,x', 'vbscript:x'] as $url) {
            $this->assertSame('', SwiperSliderSanitizer::cleanUrl($url), $url);
        }
    }

    public function testCleanHtmlRemovesScriptAndEventAttributes(): void
    {
        $this->assertSame('<p>Hi <b>b</b></p>', SwiperSliderSanitizer::cleanHtml('<p onclick="x()">Hi <script>alert(1)</script><b>b</b></p>'));
    }

    public function testCleanHtmlConvertsHeadingsToParagraphsAndDropsIframes(): void
    {
        $this->assertSame('<p>T</p>', SwiperSliderSanitizer::cleanHtml('<h1>T</h1><iframe src="x"></iframe>'));
    }

    public function testCleanHtmlRemovesJavascriptLinks(): void
    {
        $this->assertSame('<a>l</a>', SwiperSliderSanitizer::cleanHtml('<a href="javascript:x">l</a>'));
    }

    public function testCleanHtmlKeepsOnlyKnownClasses(): void
    {
        $this->assertSame('<p class="swiper-align-center">a</p>', SwiperSliderSanitizer::cleanHtml('<p class="swiper-align-center evil">a</p>'));
    }

    public function testNormalizeColor(): void
    {
        $this->assertSame('#ff0000', SwiperSliderSanitizer::normalizeColor('#ff0000'));
        $this->assertSame('#ffffff', SwiperSliderSanitizer::normalizeColor('#FFF'));
        $this->assertSame('#010203', SwiperSliderSanitizer::normalizeColor('rgb(1,2,3)'));
        foreach(['', 'red', 'javascript:x', '#12345'] as $invalid) {
            $this->assertSame('', SwiperSliderSanitizer::normalizeColor($invalid), $invalid);
        }
    }
}
