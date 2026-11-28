<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSlide;

/**
 * Saving in the admin: the form values of a slide are processed by InputfieldSwiperSlider (the same code that runs
 * when the page is saved in the page editor), saved, and read again from the database.
 *
 * The form is simulated: the names of the input fields are "swiper_<name>_<slide id>", as built by
 * InputfieldSwiperSlider.js. Only the handling of one slide (___processInputFile) is called, the upload handling of
 * the parent class is not part of these tests.
 */
final class AdminSaveTest extends TestCase
{
    use SeedsSlider;
    use SubmitsSlideForm;

    private \ProcessWire\Page $page;

    protected function setUp(): void
    {
        $template = $this->createSliderTemplate();
        $this->page = $this->createSliderPage($template);
        $field = $this->fieldName;
        $this->page->$field->add($this->makeImage(800, 400));
        $this->page->save($field);
    }

    protected function tearDown(): void
    {
        $this->removeSeeds();
    }

    public function testLayoutWithNegativePositionIsSaved(): void
    {
        // Regression: a logo that reached over the edge was moved back after saving
        $slide = $this->submit(['layout' => json_encode(['img1' => ['x' => -20, 'y' => 130, 'w' => 40], 'blk1' => ['x' => 10, 'y' => 20, 'w' => 50]])]);
        $this->assertEquals(['img1' => ['x' => -20, 'y' => 100, 'w' => 40], 'blk1' => ['x' => 10, 'y' => 20, 'w' => 50]], $slide->layout());
    }

    public function testNothingChangesWithoutThePresentMarker(): void
    {
        $this->submit(['layout' => json_encode(['blk1' => ['x' => 1, 'y' => 2, 'w' => 30]])]);
        $slide = $this->submit(['layout' => json_encode(['blk1' => ['x' => 9, 'y' => 9, 'w' => 90]])], false);
        $this->assertEquals(['blk1' => ['x' => 1, 'y' => 2, 'w' => 30]], $slide->layout());
    }

    public function testMobileLayoutNeedsADesktopLayout(): void
    {
        $slide = $this->submit(['layoutm' => json_encode(['blk1' => ['x' => 5, 'y' => 5, 'w' => 90]])]);
        $this->assertNull($slide->layout(true));
        $this->assertNull($slide->layout());
    }

    public function testDesktopAndMobileLayout(): void
    {
        $slide = $this->submit([
            'layout' => json_encode(['blk1' => ['x' => 10, 'y' => 20, 'w' => 50]]),
            'layoutm' => json_encode(['blk1' => ['x' => 5, 'y' => 6, 'w' => 90]]),
        ]);
        $this->assertSame('--sw-x:10%;--sw-y:20%;--sw-w:50%;--sw-xm:5%;--sw-ym:6%;--sw-wm:90%;', $slide->elementStyle('blk1'));
    }

    public function testTextShadowOfATextBlock(): void
    {
        $slide = $this->submit(['bg' => json_encode(['blk1' => ['ts' => 'glow', 'tsx' => 3, 'tsy' => -2, 'tsb' => 9, 'tsa' => 70, 'tsc' => '#112233']])]);
        $this->assertSame('--sw-ts:glow;--sw-ts-x:3px;--sw-ts-y:-2px;--sw-ts-b:9px;--sw-ts-a:70;--sw-ts-c:#112233;', $slide->textShadowStyle('blk1'));
    }

    public function testInvalidShadowAndColorAreNotSaved(): void
    {
        $slide = $this->submit(['bg' => json_encode(['blk1' => ['ts' => 'evil', 'c' => 'url(javascript:x)'], 'blk2' => ['ts' => 'soft', 'tsc' => 'red']])]);
        $this->assertSame('', $slide->textShadowStyle('blk1'));
        $this->assertSame('--sw-ts:soft;', $slide->textShadowStyle('blk2'));
        $this->assertArrayNotHasKey('blk1', $slide->backgrounds());
    }

    public function testBoxZoomAndLimits(): void
    {
        $slide = $this->submit(['bg' => json_encode([
            'blk1' => ['c' => '#ff0000', 'a' => 50, 'z' => 999, 'bw' => 99],
            'img1' => ['z' => 10, 'rot' => 500],
        ])]);
        $bgs = $slide->backgrounds();
        $this->assertSame('#ff0000', $bgs['blk1']['c']);
        $this->assertSame(200, $bgs['blk1']['z']);
        $this->assertSame(12, $bgs['blk1']['bw']);
        $this->assertSame(25, $bgs['img1']['z']);
        $this->assertSame(180, $bgs['img1']['rot']);
    }

    public function testTextBlockIsCleanedOnSave(): void
    {
        $slide = $this->submit(['blk1' => '<p onclick="x()">Hello</p><script>alert(1)</script>']);
        $this->assertSame([1 => '<p>Hello</p>'], $slide->getBlocks());
        $this->assertStringNotContainsString('script', json_encode($slide->slideData()));
    }

    public function testEmptyTextBlockIsRemoved(): void
    {
        $this->submit(['blk1' => '<p>Text</p>']);
        $slide = $this->submit(['blk1' => '']);
        $this->assertSame([], $slide->getBlocks());
        $this->assertArrayNotHasKey('blk1', $slide->slideData());
    }

    public function testPublishedFlag(): void
    {
        $this->assertFalse($this->submit(['pubmark' => '1', 'published' => ''])->isPublished());
        $this->assertTrue($this->submit(['pubmark' => '1', 'published' => '1'])->isPublished());
    }

    public function testTextEffectAndTimeline(): void
    {
        $slide = $this->submit([
            'txfx' => json_encode(['blk1' => ['fx' => 'blur', 't' => 5000], 'blk2' => ['fx' => 'evil']]),
            'tl_{id}_blk1_s' => '1.5', 'tl_{id}_blk1_d' => '0', 'tl_{id}_blk1_in' => 'fade', 'tl_{id}_blk1_out' => '', 'tl_{id}_blk1_t' => '500',
        ]);
        $this->assertSame(['blk1' => ['fx' => 'blur', 't' => 3000]], $slide->textFx());
        $this->assertSame(' swiper-tl', $slide->timelineClass('blk1'));
        $this->assertSame('--sw-s:1.5s;--sw-in:sw-in-fade;--sw-ti:500ms;--sw-out:sw-keep;--sw-to:1ms;--sw-e:0s;', $slide->timelineStyle('blk1'));
    }

    public function testAlignmentAndOverlay(): void
    {
        $slide = $this->submit(['alignel_{id}_blk1' => 'center', 'alignel_{id}_blk2' => 'justify', 'overlay' => '999']);
        $this->assertSame('center', $slide->elementAlign('blk1'));
        $this->assertSame('left', $slide->elementAlign('blk2'));
        $this->assertSame(80, $slide->get('overlay'));
    }

    public function testCssClassesOfABlock(): void
    {
        $slide = $this->submit(['bcls_{id}_1' => 'my-class "bad" <x>']);
        $this->assertSame('my-class', $slide->blockClass(1));
    }

    public function testSettingsSentAsOnePackedField(): void
    {
        $field = $this->fieldName;
        $id = $this->slideId($this->makeInputfield(), $this->page->$field->first());

        $slide = $this->submit(['pack' => json_encode([
            "swiper_layout_$id" => json_encode(['blk1' => ['x' => 12, 'y' => 34, 'w' => 56]]),
            "swiper_alignel_{$id}_blk1" => 'right',
        ])]);
        $this->assertEquals(['blk1' => ['x' => 12, 'y' => 34, 'w' => 56]], $slide->layout());
        $this->assertSame('right', $slide->elementAlign('blk1'));
    }
}
