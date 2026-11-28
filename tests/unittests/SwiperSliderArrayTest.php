<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use ProcessWire\SwiperSlide;
use ProcessWire\SwiperSliderArray;

/**
 * Default options, field settings and the list of slides
 */
final class SwiperSliderArrayTest extends SwiperSlideTestCase
{
    /** A field: settings are read with get() */
    private function field(array $settings): object
    {
        return new class($settings) {
            public function __construct(private array $s) {}
            public function get($key) { return $this->s[$key] ?? null; }
        };
    }

    private function slides(?object $field = null, array $items = []): SwiperSliderArray
    {
        $a = new SwiperSliderArray();
        $a->field = $field;
        $a->items = $items;
        return $a;
    }

    // ------------------------------------------------------------------ default options

    public function testDefaultOptionsHaveTheExpectedTypes(): void
    {
        $o = SwiperSliderArray::defaultOptions();
        $this->assertSame('slide', $o['effect']);
        $this->assertSame(600, $o['speed']);
        $this->assertTrue($o['loop']);
        $this->assertSame(5000, $o['autoplayDelay']);
        $this->assertSame(1.0, $o['slidesPerView']);
        $this->assertSame(0.0, $o['slidesPerViewTablet']);
        $this->assertSame(0.0, $o['slidesPerViewDesktop']);
        $this->assertSame('480,768,1200,1920', $o['imageWidths']);
        $this->assertSame('60', $o['arrowSizeMobile']);
        $this->assertSame(767, $o['mobileBreakpoint']);
        $this->assertSame(1440, $o['previewWidth']);
        $this->assertSame([], $o['fontsEnabled']);
    }

    public function testDefaultsAreInTheLimitsOfTheEditorSettings(): void
    {
        $o = SwiperSliderArray::defaultOptions();
        $this->assertGreaterThanOrEqual(1, $o['maxBlocks']);
        $this->assertLessThanOrEqual(SwiperSlide::MAX_BLOCKS, $o['maxBlocks']);
        $this->assertGreaterThanOrEqual(30, $o['mobileFontScale']);
        $this->assertLessThanOrEqual(100, $o['mobileFontScale']);
        $this->assertContains($o['pagination'], ['bullets', 'fraction', 'progressbar']);
        $this->assertContains($o['arrowSize'], ['s', 'm', 'l']);
        $this->assertContains($o['pagSize'], ['s', 'm', 'l']);
        // the default font sizes are numbers, one per entry, ascending
        $sizes = array_map('intval', explode(',', $o['fontSizes']));
        $sorted = $sizes;
        sort($sorted);
        $this->assertSame($sorted, $sizes);
    }

    public function testDefaultColorPaletteAndFontsAreLinesInTheExpectedFormat(): void
    {
        $o = SwiperSliderArray::defaultOptions();
        foreach (explode("\n", $o['colorPalette']) as $line) $this->assertMatchesRegularExpression('/^[^|]+\|#[0-9a-f]{6}$/i', $line);
        foreach (explode("\n", $o['fontFamilies']) as $line) $this->assertMatchesRegularExpression('/^[^|]+\|.+$/', $line);
    }

    // ------------------------------------------------------------------ stored settings

    public function testStoredValueIsNullWhenNeverSaved(): void
    {
        $this->assertNull(SwiperSliderArray::storedValue($this->field([]), 'speed'));
        $this->assertSame('800', SwiperSliderArray::storedValue($this->field(['sw_speed' => '800']), 'speed'));
    }

    public function testASettingThatMayBeEmptyIsEmptyOnceTheSettingsWereSaved(): void
    {
        // ProcessWire does not store empty values: after saving, "not stored" means "cleared"
        $saved = $this->field(['sw_effect' => 'slide']);
        $this->assertSame('', SwiperSliderArray::storedValue($saved, 'imageRatio'));
        $this->assertSame('', SwiperSliderArray::storedValue($saved, 'mobileRatio'));
        // other settings stay "not stored"
        $this->assertNull(SwiperSliderArray::storedValue($saved, 'speed'));
        // never saved: default stays
        $this->assertNull(SwiperSliderArray::storedValue($this->field([]), 'imageRatio'));
        $this->assertSame('16:9', SwiperSliderArray::storedValue($this->field(['sw_imageRatio' => '16:9']), 'imageRatio'));
    }

    // ------------------------------------------------------------------ effective options

    public function testWithoutAFieldTheDefaultsApply(): void
    {
        $this->assertSame(SwiperSliderArray::defaultOptions(), $this->slides()->getOptions());
    }

    public function testFieldSettingsAreConvertedToTheTypeOfTheDefault(): void
    {
        $o = $this->slides($this->field([
            'sw_loop' => '0', 'sw_autoplay' => '1', 'sw_speed' => '800', 'sw_slidesPerView' => '1,5', 'sw_slidesPerViewTablet' => '2.5',
            'sw_effect' => 'fade', 'sw_spaceBetween' => '12px', 'sw_fontsEnabled' => ['a|b'],
        ]))->getOptions();
        $this->assertFalse($o['loop']);
        $this->assertTrue($o['autoplay']);
        $this->assertSame(800, $o['speed']);
        $this->assertSame(1.5, $o['slidesPerView']);
        $this->assertSame(2.5, $o['slidesPerViewTablet']);
        $this->assertSame('fade', $o['effect']);
        $this->assertSame(12, $o['spaceBetween']);
        $this->assertSame(['a|b'], $o['fontsEnabled']);
    }

    public function testASettingThatWasNotSavedKeepsItsDefault(): void
    {
        $o = $this->slides($this->field(['sw_speed' => '900']))->getOptions();
        $this->assertSame(900, $o['speed']);
        $this->assertSame('slide', $o['effect']);
        $this->assertSame(5000, $o['autoplayDelay']);
    }

    public function testClearedRatioStaysEmpty(): void
    {
        $o = $this->slides($this->field(['sw_effect' => 'slide']))->getOptions();
        $this->assertSame('', $o['imageRatio']);
        $this->assertSame('', $o['mobileRatio']);
    }

    public function testNoPaginationAtAll(): void
    {
        $o = $this->slides($this->field(['sw_showPagination' => '0', 'sw_pagination' => 'fraction']))->getOptions();
        $this->assertSame('none', $o['pagination']);
        $this->assertSame('fraction', $this->slides($this->field(['sw_pagination' => 'fraction']))->getOptions()['pagination']);
    }

    public function testTheCallOverridesEverything(): void
    {
        $field = $this->field(['sw_speed' => '900', 'sw_showPagination' => '0']);
        $o = $this->slides($field)->getOptions(['speed' => 100, 'pagination' => 'bullets', 'class' => 'hero']);
        $this->assertSame(100, $o['speed']);
        $this->assertSame('bullets', $o['pagination']);
        $this->assertSame('hero', $o['class']);
    }

    public function testMarkupOptionsAreNotReadFromTheField(): void
    {
        // headingLevel, label, class, id and view are markup arguments; a field setting with such a name changes nothing that matters for the type
        $o = $this->slides($this->field(['sw_headingLevel' => '3']))->getOptions();
        $this->assertSame(3, $o['headingLevel']);
    }

    // ------------------------------------------------------------------ slides

    public function testOnlyPublishedSlidesWithoutHelperFiles(): void
    {
        $a = $this->makeSlide(['name' => 'a']);
        $b = $this->makeSlide(['name' => 'b', 'published' => false]);
        $c = $this->makeSlide(['name' => 'c', 'role' => SwiperSlide::ROLE_MOBILE]);
        $d = $this->makeSlide(['name' => 'd', 'role' => SwiperSlide::ROLE_BLOCKIMG]);
        $e = $this->makeSlide(['name' => 'e', 'published' => true]);
        $array = $this->slides(null, [$a, $b, $c, $d, $e]);

        $this->assertSame([$a, $e], $array->slides());
        $this->assertSame([$a, $e], $array->published());
        $this->assertSame([$a, $b, $e], $array->all());
        $this->assertSame([$a, $b, $e], $array->slides(false));
    }

    public function testSomethingThatIsNoSlideIsSkipped(): void
    {
        $a = $this->makeSlide([]);
        $this->assertSame([$a], $this->slides(null, [new \stdClass(), $a])->slides());
    }

    public function testNoSlides(): void
    {
        $this->assertSame([], $this->slides()->slides());
        $this->assertSame([], $this->slides()->all());
    }
}
