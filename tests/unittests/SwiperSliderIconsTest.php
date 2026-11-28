<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderIcons;

/**
 * Icon names and inline SVG
 */
final class SwiperSliderIconsTest extends TestCase
{
    public function testKnownIcon(): void
    {
        $this->assertTrue(SwiperSliderIcons::has('arrow-right'));
        $this->assertSame('arrow-right', SwiperSliderIcons::clean('  arrow-right '));
    }

    public function testUnknownOrInvalidNamesAreRemoved(): void
    {
        foreach(['', 'nope', '"><script>', null, ['x'], 12] as $name) {
            $this->assertSame('', SwiperSliderIcons::clean($name));
            $this->assertSame('', SwiperSliderIcons::svg($name));
        }
    }

    public function testButtonIconSvg(): void
    {
        $svg = SwiperSliderIcons::svg('arrow-right');
        $this->assertStringContainsString('<svg class="swiper-slide__icon"', $svg);
        $this->assertStringContainsString('aria-hidden="true"', $svg);
    }

    public function testIconElementLineWidthIsLimited(): void
    {
        $this->assertStringContainsString('stroke-width="4"', SwiperSliderIcons::svgElement('arrow-right', 99));
        $this->assertStringContainsString('stroke-width="0.5"', SwiperSliderIcons::svgElement('arrow-right', 0));
        $this->assertStringContainsString('stroke-width="2"', SwiperSliderIcons::svgElement('arrow-right'));
        $this->assertSame('', SwiperSliderIcons::svgElement('nope'));
    }
}
