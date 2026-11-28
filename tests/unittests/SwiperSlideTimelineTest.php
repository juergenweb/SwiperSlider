<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use ProcessWire\SwiperSlide;

/**
 * Timeline (start, duration, in/out animations), text effects and layer order
 */
final class SwiperSlideTimelineTest extends SwiperSlideTestCase
{
    public function testElementWithoutTimelineSettingsHasNone(): void
    {
        $this->assertNull(SwiperSlide::cleanTimeline('x'));
        $this->assertNull(SwiperSlide::cleanTimeline([]));
        $this->assertNull(SwiperSlide::cleanTimeline(['s' => 0, 'd' => 0, 'in' => 'evil', 'out' => 'evil']));
    }

    public function testTimelineValuesAreLimitedAndRounded(): void
    {
        $this->assertEquals(['s' => 60, 'd' => 120, 'in' => 'fade', 'out' => 'zoom', 't' => 3000], SwiperSlide::cleanTimeline(['s' => 999, 'd' => 999, 'in' => 'fade', 'out' => 'zoom', 't' => 99999]));
        $this->assertEquals(['s' => 1.3, 'd' => 0, 'in' => '', 'out' => '', 't' => 100], SwiperSlide::cleanTimeline(['s' => 1.26, 't' => 1]));
        $this->assertSame(650, SwiperSlide::cleanTimeline(['s' => 1, 't' => 640])['t']);
    }

    public function testTimelinesAndClass(): void
    {
        $slide = $this->makeSlide(['timeline' => ['blk1' => ['s' => 1], 'blk2' => ['s' => 0], 'btn1' => ['in' => 'up']]]);
        $this->assertSame(['blk1', 'btn1'], array_keys($slide->timelines()));
        $this->assertSame(' swiper-tl', $slide->timelineClass('blk1'));
        $this->assertSame('', $slide->timelineClass('blk2'));
    }

    public function testNoAnimationOnMobile(): void
    {
        $slide = $this->makeSlide(['timeline' => ['blk1' => ['s' => 1], 'blk2' => ['s' => 1]], 'noAnimM' => ['blk2', 'evil']]);
        $this->assertSame(' swiper-tl', $slide->timelineClass('blk1'));
        $this->assertSame(' swiper-tl swiper-tl-nom', $slide->timelineClass('blk2'));
        $this->assertSame(['blk2'], $slide->noAnimMobile());
        $all = $this->makeSlide(['timeline' => ['blk1' => ['s' => 1]], 'noAnimMAll' => 1]);
        $this->assertSame(' swiper-tl swiper-tl-nom', $all->timelineClass('blk1'));
    }

    public function testTimelineStyleWithOutAnimation(): void
    {
        $slide = $this->makeSlide(['timeline' => ['blk1' => ['s' => 1.5, 'd' => 4, 'in' => 'fade', 'out' => 'up', 't' => 500]]]);
        $this->assertSame('--sw-s:1.5s;--sw-in:sw-in-fade;--sw-ti:500ms;--sw-out:sw-out-up;--sw-to:500ms;--sw-e:5.5s;', $slide->timelineStyle('blk1'));
    }

    public function testTimelineStyleWithoutEndStaysVisible(): void
    {
        $slide = $this->makeSlide(['timeline' => ['blk1' => ['s' => 2]]]);
        $this->assertSame('--sw-s:2s;--sw-in:sw-in-none;--sw-ti:1ms;--sw-out:sw-keep;--sw-to:1ms;--sw-e:0s;', $slide->timelineStyle('blk1'));
        $this->assertSame('', $slide->timelineStyle('blk2'));
    }

    public function testTextEffectsOnlyForBlocksWithKnownEffects(): void
    {
        $slide = $this->makeSlide(['txFx' => [
            'blk1' => ['fx' => 'blur', 't' => 5000],
            'blk2' => ['fx' => 'evil'],
            'btn1' => ['fx' => 'blur'],
            'blk3' => ['fx' => 'flash', 't' => 'x'],
        ]]);
        $this->assertSame(['blk1' => ['fx' => 'blur', 't' => 3000], 'blk3' => ['fx' => 'flash', 't' => 800]], $slide->textFx());
    }

    public function testTextEffectStartsWhenTheBlockHasAppeared(): void
    {
        $slide = $this->makeSlide([
            'txFx' => ['blk1' => ['fx' => 'blur', 't' => 700]],
            'timeline' => ['blk1' => ['s' => 2, 'in' => 'fade', 't' => 500]],
        ]);
        $this->assertSame('--sw-tin:sw-in-blur;--sw-tid:700ms;--sw-tdl:2.5s;', $slide->textFxStyle('blk1'));
        $this->assertSame('', $slide->textFxStyle('blk2'));
        $plain = $this->makeSlide(['txFx' => ['blk1' => ['fx' => 'blur']]]);
        $this->assertSame('--sw-tin:sw-in-blur;--sw-tid:800ms;--sw-tdl:0s;', $plain->textFxStyle('blk1'));
    }

    public function testLayerOrderUsesTheSavedOrderFirst(): void
    {
        $slide = $this->makeSlide(['zOrder' => ['btn1', 'blk1', 'evil', 'blk1']]);
        $this->assertSame(['btn1', 'blk1', 'blk2', 'img1'], $slide->layerOrder(['img1', 'blk2', 'btn1', 'blk1']));
    }

    public function testDefaultLayerOrderIsTextImagesIconsButtons(): void
    {
        $slide = $this->makeSlide([]);
        $this->assertSame(['blk1', 'blk2', 'img1', 'ico1', 'btn1', 'btn2'], $slide->layerOrder(['btn2', 'ico1', 'blk2', 'img1', 'btn1', 'blk1']));
    }
}
