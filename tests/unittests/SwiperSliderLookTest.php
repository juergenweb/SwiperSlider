<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderLook;

/**
 * Classes of the slider wrapper for the look of the arrows and the pagination
 */
final class SwiperSliderLookTest extends TestCase
{
    public function testTheNormalLookNeedsOnlyTheSmallScreenArrowClass(): void
    {
        $this->assertSame('swiper-slider--arrows-mk-60', SwiperSliderLook::wrapperClasses([]));
        $this->assertSame('swiper-slider--arrows-mk-60', SwiperSliderLook::wrapperClasses(['arrowSize' => 'm', 'pagSize' => 'm', 'arrowStyle' => 'dark', 'pagStyle' => 'dark']));
    }

    public function testArrowAndPaginationSizes(): void
    {
        $this->assertStringContainsString('swiper-slider--arrows-s', SwiperSliderLook::wrapperClasses(['arrowSize' => 's']));
        $this->assertStringContainsString('swiper-slider--arrows-l', SwiperSliderLook::wrapperClasses(['arrowSize' => 'l']));
        $this->assertStringContainsString('swiper-slider--pag-size-s', SwiperSliderLook::wrapperClasses(['pagSize' => 's']));
        $this->assertStringContainsString('swiper-slider--pag-size-l', SwiperSliderLook::wrapperClasses(['pagSize' => 'l']));
    }

    public function testUnknownSizesAreIgnored(): void
    {
        $classes = SwiperSliderLook::wrapperClasses(['arrowSize' => 'xl', 'pagSize' => '<script>', 'arrowStyle' => 'neon', 'pagStyle' => 'x" onclick="y']);
        $this->assertSame('swiper-slider--arrows-mk-60', $classes);
    }

    public function testArrowSizeOnSmallScreens(): void
    {
        foreach (['85', '75', '60', '50'] as $mk) {
            $this->assertSame('swiper-slider--arrows-mk-' . $mk, SwiperSliderLook::wrapperClasses(['arrowSizeMobile' => $mk]));
        }
        // 100 % is the normal size and needs no class; unknown values give none either
        $this->assertSame('', SwiperSliderLook::wrapperClasses(['arrowSizeMobile' => '100']));
        $this->assertSame('', SwiperSliderLook::wrapperClasses(['arrowSizeMobile' => '40']));
        // numbers from the settings may be integers
        $this->assertSame('swiper-slider--arrows-mk-75', SwiperSliderLook::wrapperClasses(['arrowSizeMobile' => 75]));
    }

    public function testStyles(): void
    {
        foreach (['light', 'bare-light', 'bare-dark', 'strip-dark', 'strip-light'] as $style) {
            $this->assertStringContainsString('swiper-slider--nav-' . $style, SwiperSliderLook::wrapperClasses(['arrowStyle' => $style]));
            $this->assertStringContainsString('swiper-slider--pag-' . $style, SwiperSliderLook::wrapperClasses(['pagStyle' => $style]));
        }
    }

    public function testEverythingTogetherInAFixedOrder(): void
    {
        $classes = SwiperSliderLook::wrapperClasses([
            'arrowSize' => 'l', 'arrowSizeMobile' => '85', 'pagSize' => 's', 'arrowStyle' => 'light', 'pagStyle' => 'bare-dark',
        ]);
        $this->assertSame('swiper-slider--arrows-l swiper-slider--arrows-mk-85 swiper-slider--pag-size-s swiper-slider--nav-light swiper-slider--pag-bare-dark', $classes);
    }

    /** Every class the PHP can write has a rule in slider.css */
    public function testSliderCssKnowsAllClasses(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/assets/frontend/slider.css');
        $classes = ['arrows-s', 'arrows-l', 'arrows-mk-85', 'arrows-mk-75', 'arrows-mk-60', 'arrows-mk-50', 'pag-size-s', 'pag-size-l'];
        foreach (['light', 'bare-light', 'bare-dark', 'strip-dark', 'strip-light'] as $style) {
            $classes[] = 'nav-' . $style;
            $classes[] = 'pag-' . $style;
        }
        foreach ($classes as $class) {
            $this->assertStringContainsString('swiper-slider--' . $class, $css, 'slider.css has no rule for swiper-slider--' . $class);
        }
    }
}
