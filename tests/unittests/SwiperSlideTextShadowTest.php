<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

/**
 * Text shadow of a text block (CSS custom properties)
 */
final class SwiperSlideTextShadowTest extends SwiperSlideTestCase
{
    public function testNoShadowGivesNoStyle(): void
    {
        $this->assertSame('', $this->makeSlide([])->textShadowStyle('blk1'));
        $this->assertSame('', $this->makeSlide(['bg' => ['blk1' => ['c' => '#ff0000']]])->textShadowStyle('blk1'));
    }

    public function testUnknownPresetIsIgnored(): void
    {
        $this->assertSame('', $this->makeSlide(['bg' => ['blk1' => ['ts' => 'evil']]])->textShadowStyle('blk1'));
    }

    public function testPresetOnly(): void
    {
        $this->assertSame('--sw-ts:glow;', $this->makeSlide(['bg' => ['blk1' => ['ts' => 'glow']]])->textShadowStyle('blk1'));
    }

    public function testAllValues(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk2' => ['ts' => 'soft', 'tsx' => 3, 'tsy' => -4, 'tsb' => 8, 'tsa' => 60, 'tsc' => '#112233']]]);
        $this->assertSame('--sw-ts:soft;--sw-ts-x:3px;--sw-ts-y:-4px;--sw-ts-b:8px;--sw-ts-a:60;--sw-ts-c:#112233;', $slide->textShadowStyle('blk2'));
    }

    public function testValuesAreClamped(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['ts' => 'hard', 'tsx' => 99, 'tsy' => -99, 'tsb' => 99, 'tsa' => 500]]]);
        $this->assertSame('--sw-ts:hard;--sw-ts-x:20px;--sw-ts-y:-20px;--sw-ts-b:40px;--sw-ts-a:100;', $slide->textShadowStyle('blk1'));
    }

    public function testInvalidColorIsDropped(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['ts' => 'soft', 'tsc' => 'url(javascript:x)']]]);
        $this->assertStringNotContainsString('--sw-ts-c', $slide->textShadowStyle('blk1'));
    }
}
