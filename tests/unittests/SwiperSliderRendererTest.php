<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderButton;
use ProcessWire\SwiperSliderRenderer;

/**
 * The parts of the renderer that need no ProcessWire: config, ratio, srcset, heading tag
 */
final class SwiperSliderRendererTest extends TestCase
{
    private function makeRenderer(array $options = []): SwiperSliderRenderer
    {
        $renderer = (new \ReflectionClass(SwiperSliderRenderer::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(SwiperSliderRenderer::class, 'options');
        $prop->setAccessible(true);
        $prop->setValue($renderer, array_merge($this->defaults(), $options));
        return $renderer;
    }

    private function defaults(): array
    {
        return [
            'headingLevel' => 2, 'effect' => 'slide', 'speed' => 600, 'loop' => true, 'grabCursor' => true, 'allowTouchMove' => true,
            'keyboard' => true, 'slidesPerView' => 1, 'centeredSlides' => false, 'spaceBetween' => 0,
            'slidesPerViewTablet' => 0, 'slidesPerViewDesktop' => 0, 'autoplay' => false, 'autoplayDelay' => 5000,
            'pauseOnHover' => true, 'pagination' => 'bullets', 'navigation' => true,
        ];
    }

    private function call(SwiperSliderRenderer $renderer, string $method, array $args = [])
    {
        $m = new \ReflectionMethod($renderer, $method);
        $m->setAccessible(true);
        return $m->invokeArgs($renderer, $args);
    }

    public function testHeadingTagFallsBackToH2(): void
    {
        $this->assertSame('h3', $this->makeRenderer(['headingLevel' => 3])->headingTag());
        $this->assertSame('h2', $this->makeRenderer(['headingLevel' => 0])->headingTag());
        $this->assertSame('h2', $this->makeRenderer(['headingLevel' => 7])->headingTag());
    }

    public function testEscape(): void
    {
        $this->assertSame('&lt;b&gt; &quot;x&quot; &amp;', $this->makeRenderer()->esc('<b> "x" &'));
    }

    public function testRatioParts(): void
    {
        $r = $this->makeRenderer();
        $this->assertSame([16.0, 9.0], $this->call($r, 'ratioParts', ['16:9']));
        $this->assertSame([4.0, 3.0], $this->call($r, 'ratioParts', [' 4 x 3 ']));
        $this->assertSame([1.5, 1.0], $this->call($r, 'ratioParts', ['1.5/1']));
        foreach(['', 'abc', '16:0', '0:9', '16'] as $invalid) {
            $this->assertNull($this->call($r, 'ratioParts', [$invalid]), $invalid);
        }
    }

    public function testSrcset(): void
    {
        $items = [['url' => '/a-480.jpg', 'width' => 480], ['url' => '/a-960.jpg?x=1&y=2', 'width' => 960]];
        $this->assertSame('/a-480.jpg 480w, /a-960.jpg?x=1&amp;y=2 960w', $this->call($this->makeRenderer(), 'srcset', [$items]));
    }

    public function testButtonClasses(): void
    {
        $r = $this->makeRenderer();
        $button = (new \ReflectionClass(SwiperSliderButton::class))->newInstanceWithoutConstructor();
        $button->set('iconSvg', '')->set('class', '')->set('own', false);
        $this->assertSame('swiper-slide__button', $r->buttonClasses($button));
        $button->set('iconSvg', '<svg/>')->set('class', 'btn extra');
        $this->assertSame('swiper-slide__button swiper-slide__button--icon btn extra', $r->buttonClasses($button));
        $button->set('own', true);
        $this->assertSame('swiper-slide__button swiper-slide__button--icon swiper-slide__button--own btn extra', $r->buttonClasses($button));
    }

    public function testSimpleConfig(): void
    {
        $config = $this->call($this->makeRenderer(), 'buildConfig', [3]);
        $this->assertSame('slide', $config['effect']);
        $this->assertTrue($config['loop']);
        $this->assertSame(['type' => 'bullets', 'clickable' => true], $config['pagination']);
        $this->assertTrue($config['navigation']);
        $this->assertArrayNotHasKey('autoplay', $config);
        $this->assertArrayNotHasKey('breakpoints', $config);
    }

    public function testSingleSlideHasNoLoopNavigationOrPagination(): void
    {
        $config = $this->call($this->makeRenderer(['autoplay' => true]), 'buildConfig', [1]);
        $this->assertFalse($config['loop']);
        foreach(['pagination', 'navigation', 'autoplay'] as $key) {
            $this->assertArrayNotHasKey($key, $config);
        }
    }

    public function testUnknownEffectFallsBackToSlide(): void
    {
        $this->assertSame('slide', $this->call($this->makeRenderer(['effect' => 'evil']), 'buildConfig', [3])['effect']);
    }

    public function testFadeShowsOneSlideAndHasNoBreakpoints(): void
    {
        $config = $this->call($this->makeRenderer(['effect' => 'fade', 'slidesPerView' => 3, 'slidesPerViewTablet' => 2]), 'buildConfig', [5]);
        $this->assertSame(1, (int) $config['slidesPerView']);
        $this->assertSame(['crossFade' => true], $config['fadeEffect']);
        $this->assertArrayNotHasKey('breakpoints', $config);
    }

    public function testCreativeVariantIsAPresetOfTheCreativeEffect(): void
    {
        $config = $this->call($this->makeRenderer(['effect' => 'creative-tilt']), 'buildConfig', [3]);
        $this->assertSame('creative', $config['effect']);
        $this->assertSame([0, 0, 15], $config['creativeEffect']['next']['rotate']);
    }

    public function testResponsiveSlidesPerView(): void
    {
        $config = $this->call($this->makeRenderer(['slidesPerView' => 1, 'slidesPerViewTablet' => 2, 'slidesPerViewDesktop' => 3.5]), 'buildConfig', [6]);
        $this->assertSame(['768' => ['slidesPerView' => 2.0], '1200' => ['slidesPerView' => 3.5]], $config['breakpoints']);
    }

    public function testAutoplayDelayHasAMinimum(): void
    {
        $config = $this->call($this->makeRenderer(['autoplay' => true, 'autoplayDelay' => 100, 'pauseOnHover' => false]), 'buildConfig', [3]);
        $this->assertSame(['delay' => 1000, 'disableOnInteraction' => false, 'pauseOnMouseEnter' => false], $config['autoplay']);
    }

    public function testGrabCursorNeedsTouchMove(): void
    {
        $this->assertFalse($this->call($this->makeRenderer(['grabCursor' => true, 'allowTouchMove' => false]), 'buildConfig', [3])['grabCursor']);
    }

    public function testFitsMemoryWithoutLimit(): void
    {
        $old = ini_set('memory_limit', '-1');
        try {
            $this->assertTrue($this->call($this->makeRenderer(), 'fitsMemory', [1.0E12]));
        } finally {
            ini_set('memory_limit', (string) $old);
        }
    }
}
