<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

/**
 * Alignment of the elements and hiding on desktop / mobile
 */
final class SwiperSlideAlignHideTest extends SwiperSlideTestCase
{
    public function testHideClasses(): void
    {
        $slide = $this->makeSlide(['hide' => ['blk1' => ['desktop' => 1], 'blk2' => ['mobile' => 1], 'blk3' => ['desktop' => 1, 'mobile' => 1], 'blk4' => []]]);
        $this->assertSame(' swiper-hide-desktop', $slide->hideClasses('blk1'));
        $this->assertSame(' swiper-hide-mobile', $slide->hideClasses('blk2'));
        $this->assertSame(' swiper-hide-desktop swiper-hide-mobile', $slide->hideClasses('blk3'));
        $this->assertSame('', $slide->hideClasses('blk4'));
        $this->assertSame('', $this->makeSlide([])->hideClasses('blk1'));
    }

    public function testOwnAlignmentWinsOverTheSlideAlignment(): void
    {
        $slide = $this->makeSlide(['align' => ['blk1' => 'right'], 'textAlign' => 'left']);
        $this->assertSame('right', $slide->elementAlign('blk1'));
        $this->assertSame('left', $slide->elementAlign('blk2'));
    }

    public function testUnknownAlignmentFallsBack(): void
    {
        $slide = $this->makeSlide(['align' => ['blk1' => 'justify'], 'textAlign' => 'center']);
        $this->assertSame('center', $slide->elementAlign('blk1'));
    }

    public function testAlignClassWithAndWithoutMobileValue(): void
    {
        $slide = $this->makeSlide(['align' => ['blk1' => 'left'], 'alignM' => ['blk1' => 'center', 'blk2' => 'left'], 'textAlign' => 'left']);
        $this->assertSame(' swiper-slide__align-left swiper-slide__align-m-center', $slide->alignClass('blk1'));
        // the mobile value equals the desktop value: no extra class
        $this->assertSame(' swiper-slide__align-left', $slide->alignClass('blk2'));
    }

    public function testButtonWithoutFrameStandsBottomRight(): void
    {
        $slide = $this->makeSlide(['layout' => ['blk1' => ['x' => 0, 'y' => 0, 'w' => 50]], 'textAlign' => 'left']);
        $this->assertSame(' swiper-slide__align-right swiper-slide__align-m-center', $slide->alignClass('btn1'));
        // a text block without frame is not placed by default
        $this->assertSame(' swiper-slide__align-left', $slide->alignClass('blk2'));
    }
}
