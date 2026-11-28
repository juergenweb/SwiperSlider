<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Texts, button labels and URLs, widths and alt texts per language: saved through the admin code and read
 * with the language of the current user. Skipped on a site without the language support.
 */
final class MultilingualSaveTest extends TestCase
{
    use SeedsSlider;
    use SubmitsSlideForm;

    private \ProcessWire\Page $page;
    private $default;
    private $other;
    private $originalLanguage;

    protected function setUp(): void
    {
        $languages = $this->api('languages');
        if(!$languages || count($languages) < 2) $this->markTestSkipped('The site has fewer than two languages.');

        $this->default = $languages->getDefault();
        foreach($languages as $language) {
            if(!$language->isDefault()) {
                $this->other = $language;
                break;
            }
        }
        $this->originalLanguage = $this->api('user')->language;

        $template = $this->createSliderTemplate();
        $this->page = $this->createSliderPage($template);
        $field = $this->fieldName;
        $this->page->$field->add($this->makeImage(800, 400));
        $this->page->save($field);
    }

    protected function tearDown(): void
    {
        if($this->originalLanguage) $this->api('user')->language = $this->originalLanguage;
        $this->removeSeeds();
    }

    private function useLanguage($language): void
    {
        $this->api('user')->language = $language;
    }

    public function testTextPerLanguage(): void
    {
        $slide = $this->submit([
            'blk1' => '<p>Default text</p>',
            'blk1' . $this->other->id => '<p>Other text</p>',
        ]);

        $this->useLanguage($this->default);
        $this->assertSame([1 => '<p>Default text</p>'], $slide->getBlocks());
        $this->useLanguage($this->other);
        $this->assertSame([1 => '<p>Other text</p>'], $slide->getBlocks());
    }

    public function testEmptyTextOfALanguageFallsBackToTheDefaultLanguage(): void
    {
        $slide = $this->submit(['blk1' => '<p>Default text</p>', 'blk1' . $this->other->id => '']);

        $this->useLanguage($this->other);
        $this->assertSame([1 => '<p>Default text</p>'], $slide->getBlocks());
    }

    public function testTextWithOnlyMarkupFallsBackToo(): void
    {
        $slide = $this->submit(['blk1' => '<p>Default text</p>', 'blk1' . $this->other->id => '<p> </p>']);

        $this->useLanguage($this->other);
        $this->assertSame([1 => '<p>Default text</p>'], $slide->getBlocks());
    }

    public function testButtonLabelAndUrlPerLanguage(): void
    {
        $id = (string) $this->other->id;
        $slide = $this->submit([
            'btn_present' => '1',
            'btn' => [[
                'label' => 'Go', 'label' . $id => 'Los',
                'url' => 'https://example.com/en', 'url' . $id => 'https://example.com/other',
            ]],
        ]);

        $this->useLanguage($this->default);
        $button = $slide->getButtons()[0];
        $this->assertSame('Go', $button->label);
        $this->assertSame('https://example.com/en', $button->href);

        $this->useLanguage($this->other);
        $button = $slide->getButtons()[0];
        $this->assertSame('Los', $button->label);
        $this->assertSame('https://example.com/other', $button->href);
    }

    public function testButtonUrlWithoutOwnValueUsesTheDefaultLanguage(): void
    {
        $slide = $this->submit([
            'btn_present' => '1',
            'btn' => [['label' => 'Go', 'url' => 'https://example.com/en']],
        ]);

        $this->useLanguage($this->other);
        $button = $slide->getButtons()[0];
        $this->assertSame('Go', $button->label);
        $this->assertSame('https://example.com/en', $button->href);
    }

    public function testMobileButtonLabelIsOnlyOfTheCurrentLanguage(): void
    {
        $id = (string) $this->other->id;
        $slide = $this->submit([
            'btn_present' => '1',
            'btn' => [['label' => 'Go', 'label' . $id => 'Los', 'labelm' . $id => 'L', 'url' => 'https://example.com']],
        ]);

        $this->useLanguage($this->default);
        $this->assertSame('', $slide->getButtons()[0]->labelMobile);
        $this->useLanguage($this->other);
        $this->assertSame('L', $slide->getButtons()[0]->labelMobile);
    }

    public function testDangerousUrlOfOneLanguageIsRemoved(): void
    {
        $id = (string) $this->other->id;
        $slide = $this->submit([
            'btn_present' => '1',
            'btn' => [['label' => 'Go', 'url' => 'https://example.com/en', 'url' . $id => 'javascript:alert(1)']],
        ]);

        $this->useLanguage($this->other);
        $this->assertSame('https://example.com/en', $slide->getButtons()[0]->href);
    }

    public function testOwnWidthOfALanguage(): void
    {
        $id = (string) $this->other->id;
        $slide = $this->submit([
            'layout' => json_encode(['blk1' => ['x' => 10, 'y' => 20, 'w' => 50]]),
            'layoutl' => json_encode([$id => ['desktop' => ['blk1' => 30], 'mobile' => ['blk1' => 80]]]),
        ]);

        $this->useLanguage($this->default);
        $this->assertSame('--sw-x:10%;--sw-y:20%;--sw-w:50%;', $slide->elementStyle('blk1'));
        $this->useLanguage($this->other);
        $this->assertSame('--sw-x:10%;--sw-y:20%;--sw-w:30%;--sw-xm:10%;--sw-ym:20%;--sw-wm:80%;', $slide->elementStyle('blk1'));
    }

    public function testWidthForTheDefaultLanguageIsNotSaved(): void
    {
        $slide = $this->submit([
            'layout' => json_encode(['blk1' => ['x' => 10, 'y' => 20, 'w' => 50]]),
            'layoutl' => json_encode([(string) $this->default->id => ['desktop' => ['blk1' => 30]], '99999' => ['desktop' => ['blk1' => 30]]]),
        ]);
        $this->assertSame([], $slide->layoutLang());
    }

    public function testAltTextOfAnImagePerLanguage(): void
    {
        $slide = $this->submit([
            'ialt_{id}_1_' . $this->default->id => 'Default alt',
            'ialt_{id}_1_' . $this->other->id => 'Other alt',
        ]);

        $this->assertSame('Default alt', $slide->imageAlt(1, (int) $this->default->id));
        $this->assertSame('Other alt', $slide->imageAlt(1, (int) $this->other->id));
    }
}
