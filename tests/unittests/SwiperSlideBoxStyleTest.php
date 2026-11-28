<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

/**
 * Inline style (CSS custom properties) of an element box
 */
final class SwiperSlideBoxStyleTest extends SwiperSlideTestCase
{
    public function testNoSettingsGiveNoStyle(): void
    {
        $this->assertSame('', $this->makeSlide([])->boxStyle('blk1'));
        $this->assertSame('', $this->makeSlide(['bg' => ['blk2' => ['c' => '#ff0000']]])->boxStyle('blk1'));
    }

    public function testColorBoxUsesDefaultPaddingAndRadius(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['c' => '#ff0000']]]);
        $this->assertSame('--sw-bg:rgba(255,0,0,1);--sw-pad:1em;--sw-rad:8px;', $slide->boxStyle('blk1'));
        $this->assertSame('--sw-bg:rgba(255,0,0,1);--sw-pad:2em;--sw-rad:4px;', $slide->boxStyle('blk1', 32, 4));
    }

    public function testOwnPaddingRadiusAndOpacity(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['c' => '#000000', 'a' => 50, 'p' => 8, 'px' => 24, 'r' => 20]]]);
        $this->assertSame('--sw-bg:rgba(0,0,0,0.5);--sw-pad:0.5em;--sw-padx:1.5em;--sw-rad:20px;', $slide->boxStyle('blk1'));
    }

    public function testGradientHasTheSameOpacity(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['c' => '#000000', 'g' => '#ffffff', 'gd' => 90, 'a' => 80]]]);
        $this->assertStringContainsString('--sw-bg:rgba(0,0,0,0.8);--sw-bg2:rgba(255,255,255,0.8);--sw-bgd:90deg;', $slide->boxStyle('blk1'));
    }

    public function testBorderOnlyBoxHasATransparentBackground(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['bw' => 2, 'bc' => '#00ff00', 'bs' => 'dashed']]]);
        $this->assertSame('--sw-bg:rgba(0,0,0,0);--sw-pad:1em;--sw-rad:8px;--sw-bdw:2px;--sw-bdc:#00ff00;--sw-bds:dashed;', $slide->boxStyle('blk1'));
    }

    public function testShadowOfTheBox(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['sh' => 'hard', 'sa' => 40, 'sx' => 5, 'sy' => 6, 'sb' => 7, 'sc' => '#123456']]]);
        $this->assertStringContainsString('--sw-sh:hard;--sw-sha:40;--sw-shx:5px;--sw-shy:6px;--sw-shb:7px;--sw-shc:#123456;', $slide->boxStyle('blk1'));
    }

    public function testBlockWithOnlyAZoomHasNoBox(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['z' => 150, 'zm' => 80]]]);
        $this->assertSame('--sw-z:1.5;--sw-zm:0.8;', $slide->boxStyle('blk1'));
    }

    public function testRotatedImageHasNoBox(): void
    {
        $slide = $this->makeSlide(['bg' => ['img1' => ['rot' => 15]]]);
        $this->assertSame('--sw-rot:15deg;', $slide->boxStyle('img1'));
    }

    public function testZoomedBlockGetsNoBackground(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['z' => 150]]]);
        $this->assertStringNotContainsString('--sw-bg', $slide->boxStyle('blk1'));
    }
}
