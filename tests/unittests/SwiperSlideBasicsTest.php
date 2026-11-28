<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

/**
 * Basic slide properties, free text box, CSS classes of own and the text blocks
 */
final class SwiperSlideBasicsTest extends SwiperSlideTestCase
{
    public function testSlidesArePublishedUnlessSwitchedOff(): void
    {
        $this->assertTrue($this->makeSlide([])->isPublished());
        $this->assertTrue($this->makeSlide(['published' => 1])->isPublished());
        $this->assertFalse($this->makeSlide(['published' => 0])->isPublished());
        $this->assertFalse($this->makeSlide(['published' => 0])->get('published') === true);
    }

    public function testHelperFiles(): void
    {
        $this->assertFalse($this->makeSlide([])->isAuxFile());
        $this->assertTrue($this->makeSlide(['role' => 'mobile'])->isMobileFile());
        $this->assertTrue($this->makeSlide(['role' => 'mobile'])->isAuxFile());
        $this->assertTrue($this->makeSlide(['role' => 'blockimg'])->isAuxFile());
        $this->assertFalse($this->makeSlide(['role' => 'blockimg'])->isMobileFile());
    }

    public function testTextPositionAlignAndOverlayHaveSafeDefaults(): void
    {
        $this->assertSame('bottom-left', $this->makeSlide([])->get('textPosition'));
        $this->assertSame('bottom-left', $this->makeSlide(['textPosition' => 'evil'])->get('textPosition'));
        $this->assertSame('center', $this->makeSlide(['textAlign' => 'center'])->get('textAlign'));
        $this->assertSame('left', $this->makeSlide(['textAlign' => 'justify'])->get('textAlign'));
        $this->assertSame(0, $this->makeSlide([])->get('overlay'));
        $this->assertSame(80, $this->makeSlide(['overlay' => 500])->get('overlay'));
        $this->assertSame(0, $this->makeSlide(['overlay' => -5])->get('overlay'));
    }

    public function testLegacyBoxFromThePosition(): void
    {
        $slide = $this->makeSlide([]);
        $this->assertSame(['x' => 5, 'y' => 62, 'w' => 60], $slide->legacyBox());
        $this->assertSame(['x' => 35, 'y' => 8, 'w' => 60], $slide->legacyBox('top-right'));
        $this->assertSame(['x' => 20, 'y' => 38, 'w' => 60], $slide->legacyBox('center-center'));
        $this->assertSame(['x' => 5, 'y' => 62, 'w' => 60], $slide->legacyBox('nonsense'));
    }

    public function testTextBoxStaysInsideTheSlide(): void
    {
        $slide = $this->makeSlide(['textBox' => ['x' => 90, 'y' => 150, 'w' => 40]]);
        $this->assertEquals(['x' => 60, 'y' => 100, 'w' => 40], $slide->textBox());
        $this->assertNull($this->makeSlide(['textBox' => ['x' => 1, 'y' => 2]])->textBox());
        $this->assertNull($this->makeSlide(['textBox' => ['x' => 'a', 'y' => 2, 'w' => 3]])->textBox());
        $this->assertNull($this->makeSlide([])->textBox());
    }

    public function testTextBoxStyle(): void
    {
        $this->assertSame('', $this->makeSlide([])->textBoxStyle());
        $slide = $this->makeSlide(['textBox' => ['x' => 10, 'y' => 20.55, 'w' => 50], 'textBoxMobile' => ['x' => 5, 'y' => 5, 'w' => 90]]);
        $this->assertSame('--sw-x:10%;--sw-y:20.6%;--sw-w:50%;--sw-xm:5%;--sw-ym:5%;--sw-wm:90%;', $slide->textBoxStyle());
    }

    public function testOwnCssClassesAreCleaned(): void
    {
        $slide = $this->makeSlide([
            'blockClass' => ['blk1' => 'my-class "bad"', 'blk2' => ['x']],
            'blockImgClass' => ['img1' => 'logo <x>'],
        ]);
        $this->assertSame('my-class', $slide->blockClass(1));
        $this->assertSame('', $slide->blockClass(2));
        $this->assertSame('logo', $slide->imageClass(1));
        $this->assertTrue($slide->isOwnBlock('blk1'));
        $this->assertFalse($slide->isOwnBlock('blk2'));
        $this->assertFalse($slide->isOwnBlock('btn1'));
    }

    public function testOwnClassesTakeAwayTheInlineStyle(): void
    {
        $slide = $this->makeSlide(['blockClass' => ['blk1' => 'mine'], 'blockImgClass' => ['img1' => 'mine'], 'bg' => ['blk1' => ['c' => '#ff0000'], 'img1' => ['c' => '#ff0000']]]);
        $this->assertSame('', $slide->blockStyle(1));
        $this->assertSame('', $slide->imageStyle(1));
        $this->assertSame('', $slide->shapeClass('blk1'));
    }

    public function testOldHeadlineAndTextBecomeBlocks(): void
    {
        $slide = $this->makeSlide(['headline' => 'Title', 'text' => '<p>Body</p>', 'headline1012' => 'Titel']);
        $data = $slide->blockData();
        $this->assertSame('Title', $data['blk1']);
        $this->assertSame('<p>Body</p>', $data['blk2']);
        $this->assertSame('Titel', $data['blk11012']);
    }

    public function testBlocksOfTheSlideWinOverOldValues(): void
    {
        $slide = $this->makeSlide(['headline' => 'Old', 'blk1' => '<p>New</p>']);
        $this->assertSame('<p>New</p>', $slide->blockData()['blk1']);
    }

    public function testBlocksAreCleanedAndEmptyOnesSkipped(): void
    {
        $slide = $this->makeSlide(['blk1' => '<p onclick="x()">One<script>x()</script></p>', 'blk2' => '  ', 'blk3' => '<p>Three</p>']);
        $this->assertSame([1 => '<p>One</p>', 3 => '<p>Three</p>'], $slide->getBlocks());
    }

    public function testBlockWithOnlyAnIconIsKept(): void
    {
        $slide = $this->makeSlide(['bg' => ['blk2' => ['i' => 'arrow-right']]]);
        $this->assertSame([2 => ''], $slide->getBlocks());
    }

    public function testHeadlineTextIsPlainText(): void
    {
        $slide = $this->makeSlide(['blk1' => '<p>Hello<br>big &amp; <b>bold</b></p><p>world</p>']);
        $this->assertSame('Hello big & bold world', $slide->getHeadlineText());
        $this->assertSame('', $this->makeSlide([])->getHeadlineText());
    }
}
