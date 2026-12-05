<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

/**
 * Box settings of the elements (Styling): values are sanitized and limited
 */
final class SwiperSlideBackgroundsTest extends SwiperSlideTestCase
{
    public function testNoDataGivesNoBoxes(): void
    {
        $this->assertSame([], $this->makeSlide([])->backgrounds());
        $this->assertSame([], $this->makeSlide(['bg' => 'x'])->backgrounds());
    }

    public function testElementWithoutAnySettingIsSkipped(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['c' => 'red', 'bw' => 0, 'sh' => 'evil']]]);
        $this->assertSame([], $slide->backgrounds());
    }

    public function testColorIsNormalizedAndOpacityDefaultsToFull(): void
    {
        $bg = $this->makeSlide(['bg' => ['blk1' => ['c' => '#FFF']]])->backgrounds()['blk1'];
        $this->assertSame('#ffffff', $bg['c']);
        $this->assertSame(100, $bg['a']);
        $this->assertNull($bg['p']);
    }

    public function testNumbersAreLimited(): void
    {
        $bg = $this->makeSlide(['bg' => ['blk1' => ['c' => '#000000', 'a' => 500, 'p' => 999, 'r' => -5, 'px' => 999, 'bw' => 99, 'gd' => 999]]])->backgrounds()['blk1'];
        $this->assertSame(100, $bg['a']);
        $this->assertSame(64, $bg['p']);
        $this->assertSame(0, $bg['r']);
        $this->assertSame(96, $bg['px']);
        $this->assertSame(12, $bg['bw']);
        $this->assertSame(360, $bg['gd']);
    }

    public function testShadowPresetMustBeKnown(): void
    {
        $bg = $this->makeSlide(['bg' => ['blk1' => ['c' => '#000000', 'sh' => 'evil']]])->backgrounds()['blk1'];
        $this->assertSame('', $bg['sh']);
        $bg = $this->makeSlide(['bg' => ['blk1' => ['sh' => 'soft', 'sx' => 99, 'sb' => 99]]])->backgrounds()['blk1'];
        $this->assertSame('soft', $bg['sh']);
        $this->assertSame(30, $bg['sx']);
        $this->assertSame(60, $bg['sb']);
    }

    public function testGradientColorNeedsABackgroundColor(): void
    {
        $this->assertSame('', $this->makeSlide(['bg' => ['blk1' => ['bw' => 2, 'g' => '#ff0000']]])->backgrounds()['blk1']['g']);
        $this->assertSame('#ff0000', $this->makeSlide(['bg' => ['blk1' => ['c' => '#000000', 'g' => '#ff0000']]])->backgrounds()['blk1']['g']);
    }

    public function testZoomRangeDependsOnTheElement(): void
    {
        $slide = $this->makeSlide(['bg' => [
            'blk1' => ['z' => 500, 'zm' => 500],
            'blk2' => ['z' => 10],
            'blk3' => ['z' => 300, 'zm' => 380],
            'img1' => ['z' => 500],
            'img2' => ['z' => 10],
        ]]);
        $bgs = $slide->backgrounds();
        $this->assertSame(400, $bgs['blk1']['z']);
        $this->assertSame(400, $bgs['blk1']['zm'], 'small screens: the same limit');
        $this->assertSame(300, $bgs['blk3']['z'], 'a value above the old limit of 200 stays');
        $this->assertSame(380, $bgs['blk3']['zm']);
        $this->assertSame(50, $bgs['blk2']['z']);
        $this->assertSame(400, $bgs['img1']['z']);
        $this->assertSame(25, $bgs['img2']['z']);
    }

    public function testButtonsHaveNoZoomAndOnlyImagesAndIconsRotate(): void
    {
        $slide = $this->makeSlide(['bg' => ['btn1' => ['z' => 150, 'rot' => 20], 'blk1' => ['c' => '#000000', 'rot' => 20], 'img1' => ['rot' => 500]]]);
        $bgs = $slide->backgrounds();
        $this->assertArrayNotHasKey('btn1', $bgs);
        $this->assertArrayNotHasKey('rot', $bgs['blk1']);
        $this->assertSame(180, $bgs['img1']['rot']);
    }

    public function testSmallScreenZoomOf100PercentMeansNoOwnValue(): void
    {
        $bgs = $this->makeSlide(['bg' => ['blk1' => ['z' => 120, 'zm' => 100], 'blk2' => ['z' => 120, 'zm' => 80]]])->backgrounds();
        $this->assertArrayNotHasKey('zm', $bgs['blk1']);
        $this->assertSame(80, $bgs['blk2']['zm']);
    }

    /**
     * Buttons have no slide-wide box any more: old "buttons" data is handed on to every button (btn1 ...)
     * and never becomes a "buttons" entry of its own.
     */
    public function testOldSlideWideButtonBoxIsHandedOnToEveryButton(): void
    {
        $slide = $this->makeSlide(['bg' => ['buttons' => ['c' => '#ff0000', 'a' => 50, 'p' => 10, 'r' => 5]]]);
        $bgs = $slide->backgrounds();
        $this->assertArrayNotHasKey('buttons', $bgs);
        $this->assertCount(20, $bgs);
        $this->assertSame('#ff0000', $bgs['btn1']['c']);
        $this->assertSame(50, $bgs['btn1']['a']);
        $this->assertFalse(method_exists($slide, 'bgStyle'), 'bgStyle() was dead code and is removed');
    }

    /** Old mobile text sizes of buttons are ignored: buttons follow the zoom of the small view */
    public function testOldButtonTextSizeProducesNoStyle(): void
    {
        $slide = $this->makeSlide(['fontScale' => ['btn1' => 70]]);
        $this->assertFalse(method_exists($slide, 'buttonScaleStyle'), 'buttonScaleStyle() was dead code and is removed');
        $this->assertSame(['btn1' => 70], $slide->fontScales()); // the data itself stays readable
    }
}
