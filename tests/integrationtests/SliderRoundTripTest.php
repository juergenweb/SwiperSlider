<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSlide;

/**
 * Saving and loading of a slider with a real ProcessWire (see bootstrap.php for the setup):
 * the slide data (filedata) must survive save + reload, and the rendered slider must contain it.
 */
final class SliderRoundTripTest extends TestCase
{
    use SeedsSlider;

    private \ProcessWire\Page $page;

    protected function setUp(): void
    {
        $template = $this->createSliderTemplate();
        $this->page = $this->createSliderPage($template);
    }

    protected function tearDown(): void
    {
        $this->removeSeeds();
    }

    /**
     * Adds a slide with a generated image and the given slide data, saves the page and returns it fresh from the database
     */
    private function saveSlide(array $filedata, int $width = 800, int $height = 400): \ProcessWire\Page
    {
        $field = $this->fieldName;
        $this->page->$field->add($this->makeImage($width, $height));
        $this->page->save($field);
        $slide = $this->page->$field->first();
        foreach($filedata as $key => $value) $slide->filedata($key, $value);
        $this->page->save($field);
        return $this->reloadPage($this->page);
    }

    public function testSlideDataSurvivesSaveAndReload(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlide([
            'blk1' => '<p>Hello integration</p>',
            'layout' => ['blk1' => ['x' => -20, 'y' => 30, 'w' => 60]],
            'bg' => ['blk1' => ['ts' => 'glow', 'tsx' => 2, 'tsc' => '#112233']],
            'buttons' => [['label' => 'Go', 'url' => 'https://example.com']],
        ]);

        $slide = $page->$field->first();
        $this->assertInstanceOf(SwiperSlide::class, $slide);
        // x below 0 must not be reset (regression: the position of a logo)
        $this->assertEquals(['blk1' => ['x' => -20, 'y' => 30, 'w' => 60]], $slide->layout());
        $this->assertSame('--sw-ts:glow;--sw-ts-x:2px;--sw-ts-c:#112233;', $slide->textShadowStyle('blk1'));
        $this->assertCount(1, $slide->getButtons());
        $this->assertSame([1 => '<p>Hello integration</p>'], $slide->getBlocks());
    }

    public function testRenderedSliderContainsTheSlide(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlide([
            'blk1' => '<p>Rendered text</p>',
            'layout' => ['blk1' => ['x' => 10, 'y' => 20, 'w' => 50]],
            'bg' => ['blk1' => ['ts' => 'hard']],
            'buttons' => [['label' => 'Click me', 'url' => 'https://example.com']],
        ]);

        $html = $page->$field->render();
        $this->assertStringContainsString('swiper', $html);
        $this->assertStringContainsString('Rendered text', $html);
        $this->assertStringContainsString('Click me', $html);
        $this->assertStringContainsString('--sw-x:10%;--sw-y:20%;--sw-w:50%;', $html);
        $this->assertStringContainsString('--sw-ts:hard;', $html);
    }

    public function testUnpublishedSlideIsNotRendered(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlide(['blk1' => '<p>Secret text</p>', 'published' => 0]);

        $this->assertSame('', trim($page->$field->render()));
        $this->assertCount(0, $page->$field->slides());
        $this->assertCount(1, $page->$field->all());
    }

    public function testScriptInATextBlockIsRemovedWhenRendering(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlide(['blk1' => '<p onclick="x()">Safe</p><script>alert(1)</script>']);

        $html = $page->$field->render();
        $this->assertStringContainsString('Safe', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('onclick', $html);
    }

    public function testImageElementIsDeliveredInSeveralSizes(): void
    {
        $field = $this->fieldName;
        $this->page->$field->add($this->makeImage(800, 400));
        $this->page->$field->add($this->makeImage(1600, 400)); // the "logo"
        $this->page->save($field);

        $slide = $this->page->$field->first();
        $logo = $this->page->$field->last();
        $logo->filedata('role', SwiperSlide::ROLE_BLOCKIMG);

        $ids = ['0'];
        $languages = $this->api('languages');
        if($languages) {
            $ids = [(string) $languages->getDefault()->id];
            $current = $this->api('user')->language;
            if($current && $current->id) $ids[] = (string) $current->id;
        }
        $map = [];
        foreach($ids as $id) $map[$id] = $logo->basename;
        $slide->filedata('blockImg', ['img1' => $map]);
        $slide->filedata('layout', ['img1' => ['x' => 5, 'y' => 5, 'w' => 25]]);
        $this->page->save($field);

        $html = $this->reloadPage($this->page)->$field->render();
        // 25 % of the design width 1440 = 360 px shown: variants of 480 and 800 px instead of the 1600 px original
        $this->assertStringContainsString('class="swiper-slide__bimg', $html);
        $this->assertStringContainsString('srcset="', $html);
        $this->assertStringContainsString('sizes="360px"', $html);
        $this->assertMatchesRegularExpression('/ 480w, .* 800w"/', $html);
    }
}
