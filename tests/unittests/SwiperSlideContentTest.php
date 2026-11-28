<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

/**
 * Icon elements, icons and shapes of text blocks, buttons
 */
final class SwiperSlideContentTest extends SwiperSlideTestCase
{
    public function testIconsAreCleaned(): void
    {
        $slide = $this->makeSlide(['icons' => [
            1 => ['icon' => 'arrow-right', 'color' => '#F00', 'sw' => 9, 'alt' => ' Go ', 'url' => 'https://example.com', 'target' => '_blank'],
            2 => ['icon' => 'nope'],
            25 => ['icon' => 'arrow-right'],
            3 => ['icon' => 'arrow-right', 'class' => 'mine', 'color' => '#f00', 'sw' => 3],
        ]]);
        $icons = $slide->icons();
        $this->assertSame([1, 3], array_keys($icons));
        $this->assertSame('#ff0000', $icons[1]['color']);
        $this->assertEquals(4, $icons[1]['sw']);
        $this->assertSame('Go', $icons[1]['alt']);
        $this->assertSame('https://example.com', $icons[1]['href']);
        $this->assertSame('_blank', $icons[1]['target']);
        // CSS classes of its own: no inline color, default line width
        $this->assertSame('', $icons[3]['color']);
        $this->assertEquals(2, $icons[3]['sw']);
    }

    public function testIconLinkWithTargetAndLabel(): void
    {
        $slide = $this->makeSlide(['icons' => [1 => ['icon' => 'arrow-right', 'alt' => 'Go', 'url' => 'https://example.com', 'target' => '_blank']]]);
        $html = $slide->iconHtml(1);
        $this->assertStringContainsString('<a class="swiper-slide__iconlink" href="https://example.com" target="_blank" rel="noopener" aria-label="Go">', $html);
        $this->assertStringContainsString('<svg class="swiper-slide__iconsvg"', $html);
    }

    public function testIconWithoutLinkIsASpan(): void
    {
        $slide = $this->makeSlide(['icons' => [1 => ['icon' => 'arrow-right', 'color' => '#f00']]]);
        $this->assertStringStartsWith('<span class="swiper-slide__iconbox" style="color:#ff0000;">', $slide->iconHtml(1));
        $this->assertSame('', $slide->iconHtml(2));
    }

    public function testDangerousIconLinkIsDropped(): void
    {
        $slide = $this->makeSlide(['icons' => [1 => ['icon' => 'arrow-right', 'url' => 'javascript:alert(1)']]]);
        $this->assertStringStartsWith('<span', $slide->iconHtml(1));
    }

    public function testBlockIconPositionAndStyle(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['i' => 'arrow-right', 'ip' => 'before', 'isz' => 999, 'ig' => 99, 'iw' => 10, 'ic' => '#abc']]]);
        $icon = $slide->blockIconHtml(1);
        $this->assertTrue($icon['side']);
        $this->assertFalse($icon['after']);
        $this->assertStringContainsString('swiper-slide__bicon--left" style="--sw-bi-sz:4em;--sw-bi-g:40px;--sw-bi-w:1;--sw-bi-c:#aabbcc;"', $icon['html']);
    }

    public function testBlockIconBelowTheText(): void
    {
        $icon = $this->makeSlide(['bg' => ['blk1' => ['i' => 'arrow-right', 'ip' => 'below']]])->blockIconHtml(1);
        $this->assertTrue($icon['after']);
        $this->assertFalse($icon['side']);
        $this->assertStringContainsString('swiper-slide__bicon--below"', $icon['html']);
    }

    public function testNoBlockIcon(): void
    {
        $none = ['html' => '', 'after' => false, 'side' => false];
        $this->assertSame($none, $this->makeSlide([])->blockIconHtml(1));
        $this->assertSame($none, $this->makeSlide(['bg' => ['blk1' => ['i' => 'nope']]])->blockIconHtml(1));
    }

    public function testBlockIconWithOwnClassHasNoInlineStyle(): void
    {
        $slide = $this->makeSlide(['blockClass' => ['blk1' => 'mine'], 'bg' => ['blk1' => ['i' => 'arrow-right', 'isz' => 200]]]);
        $this->assertStringNotContainsString('style=', $slide->blockIconHtml(1)['html']);
    }

    public function testShapeOfATextBox(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['c' => '#ff0000', 'sp' => 'pill'], 'blk2' => ['c' => '#ff0000', 'sp' => 'diamond', 'g' => '#0000ff', 'gd' => 90, 'bw' => 2]]]);
        $this->assertSame(' swiper-slide__shape swiper-slide__shape--pill', $slide->shapeClass('blk1'));
        $this->assertSame('', $slide->shapeSvg('blk1'));
        $svg = $slide->shapeSvg('blk2', 'u-');
        $this->assertStringContainsString('<linearGradient id="swgublk2"', $svg);
        $this->assertStringContainsString('stroke="currentColor" stroke-width="2"', $svg);
    }

    public function testShapeNeedsABackgroundColor(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk1' => ['bw' => 2, 'sp' => 'diamond']]]);
        $this->assertSame('', $slide->shapeClass('blk1'));
    }

    public function testButtonsWithoutLabelOrLinkAreNotValid(): void
    {
        $slide = $this->makeSlide(['buttons' => [
            ['label' => 'A', 'url' => 'https://example.com'],
            ['label' => '', 'url' => 'https://example.com'],
            'not an array',
            ['label' => 'C', 'url' => 'javascript:alert(1)'],
            ['label' => 'D', 'url' => '/d'],
        ]]);
        $this->assertCount(2, $slide->getButtons());
        $this->assertSame(['btn1', 'btn4'], array_keys($slide->buttonElements()));
    }

    public function testNoButtons(): void
    {
        $this->assertSame([], $this->makeSlide([])->getButtons());
        $this->assertSame([], $this->makeSlide([])->buttonElements());
    }
}
