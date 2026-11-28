<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderShapes;

/**
 * Shapes of the text boxes
 */
final class SwiperSliderShapesTest extends TestCase
{
    public function testKnownAndUnknownShapes(): void
    {
        $this->assertTrue(SwiperSliderShapes::has('heart'));
        $this->assertFalse(SwiperSliderShapes::has('evil'));
        $this->assertFalse(SwiperSliderShapes::has(''));
        $this->assertFalse(SwiperSliderShapes::has(null));
        $this->assertSame('heart', SwiperSliderShapes::clean('heart'));
        $this->assertSame('', SwiperSliderShapes::clean('evil'));
    }

    public function testClassesOfCssAndSvgShapes(): void
    {
        $this->assertSame(' swiper-slide__shape swiper-slide__shape--pill', SwiperSliderShapes::classes('pill'));
        $this->assertSame(' swiper-slide__shape swiper-slide__shape--heart swiper-slide__shape--svg swiper-slide__shape--center', SwiperSliderShapes::classes('heart'));
        $this->assertSame('', SwiperSliderShapes::classes('evil'));
    }

    public function testCssShapesAndUnknownShapesHaveNoSvg(): void
    {
        $this->assertSame('', SwiperSliderShapes::svg('pill', []));
        $this->assertSame('', SwiperSliderShapes::svg('evil', []));
    }

    public function testSvgShapeWithGradientAndDashedBorder(): void
    {
        $svg = SwiperSliderShapes::svg('diamond', ['fill' => '#ff0000', 'fill2' => '#0000ff', 'angle' => 90, 'stroke' => '#000000', 'sw' => 2, 'dash' => 'dashed', 'uid' => 'a-1']);
        $this->assertStringContainsString('<linearGradient id="swga1"', $svg);
        $this->assertStringContainsString('fill="url(#swga1)"', $svg);
        $this->assertStringContainsString('stroke-dasharray=', $svg);
        $this->assertStringContainsString('M50.0 0.0 L100.0 50.0', $svg);
    }

    public function testColorsAreEscaped(): void
    {
        $svg = SwiperSliderShapes::svg('diamond', ['fill' => '#f00" onload="x']);
        $this->assertStringNotContainsString('onload="x', $svg);
    }
}
