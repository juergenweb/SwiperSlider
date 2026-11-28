<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

/**
 * Positions of the elements (percent of the slide)
 */
final class SwiperSlideLayoutTest extends SwiperSlideTestCase
{
    public function testNoLayoutMeansNull(): void
    {
        $this->assertNull($this->makeSlide([])->layout());
        $this->assertNull($this->makeSlide(['layout' => 'x'])->layout());
    }

    public function testValuesArePassedThrough(): void
    {
        $slide = $this->makeSlide(['layout' => ['blk1' => ['x' => 10, 'y' => 20.5, 'w' => 40]]]);
        $this->assertSame(['blk1' => ['x' => 10.0, 'y' => 20.5, 'w' => 40.0]], $slide->layout());
    }

    public function testFrameMayReachOverTheSlideEdge(): void
    {
        // Regression: the logo position was reset after saving when x was clamped to 0-100
        $slide = $this->makeSlide(['layout' => ['img1' => ['x' => -30, 'y' => 110, 'w' => 50]]]);
        $this->assertEquals(['img1' => ['x' => -30, 'y' => 100, 'w' => 50]], $slide->layout());
    }

    public function testValuesAreClamped(): void
    {
        $slide = $this->makeSlide(['layout' => ['blk1' => ['x' => -500, 'y' => 500, 'w' => 1000], 'blk2' => ['x' => 0, 'y' => 0, 'w' => 1]]]);
        $layout = $slide->layout();
        $this->assertEquals(['x' => -100, 'y' => 100, 'w' => 100], $layout['blk1']);
        $this->assertEquals(5, $layout['blk2']['w']);
    }

    public function testIncompleteOrNonNumericEntriesAreSkipped(): void
    {
        $slide = $this->makeSlide(['layout' => [
            'blk1' => ['x' => 1, 'y' => 2],
            'blk2' => ['x' => 'a', 'y' => 2, 'w' => 3],
            'blk3' => ['x' => 1, 'y' => 2, 'w' => 30],
        ]]);
        $this->assertSame(['blk3'], array_keys($slide->layout()));
    }

    public function testMobileLayoutIsSeparate(): void
    {
        $slide = $this->makeSlide(['layoutMobile' => ['blk1' => ['x' => 5, 'y' => 6, 'w' => 90]]]);
        $this->assertNull($slide->layout());
        $this->assertEquals(90, $slide->layout(true)['blk1']['w']);
    }

    public function testDisplayWidthOfAnImage(): void
    {
        $slide = $this->makeSlide([
            'layout' => ['img1' => ['x' => 0, 'y' => 0, 'w' => 25]],
            'bg' => ['img1' => ['z' => 200]],
        ]);
        // 1440 px x 25 % x zoom 2
        $this->assertSame(720, $slide->imageDisplayWidth(1, 1440));
        // a zoom below 100 % does not make the image smaller than its frame
        $slide = $this->makeSlide(['layout' => ['img1' => ['x' => 0, 'y' => 0, 'w' => 25]], 'bg' => ['img1' => ['z' => 50]]]);
        $this->assertSame(360, $slide->imageDisplayWidth(1, 1440));
    }
}
