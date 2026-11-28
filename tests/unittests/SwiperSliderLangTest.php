<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderLang;

/**
 * Values of other languages are stored with the language ID appended to the key
 */
final class SwiperSliderLangTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['swiper_test_fuel']);
    }

    private function language(int $id, bool $default = false): object
    {
        return new class($id, $default) {
            public $id;
            private $default;
            public function __construct($id, $default) { $this->id = $id; $this->default = $default; }
            public function isDefault() { return $this->default; }
        };
    }

    private function setUser(?object $language, bool $multilingual = true): void
    {
        $GLOBALS['swiper_test_fuel'] = [
            'languages' => $multilingual ? new \stdClass() : null,
            'user' => (object) ['language' => $language],
        ];
    }

    public function testKeyOfTheDefaultLanguageIsPlain(): void
    {
        $this->assertSame('label', SwiperSliderLang::key('label'));
        $this->assertSame('label', SwiperSliderLang::key('label', $this->language(1010, true)));
        $this->assertSame('label', SwiperSliderLang::key('label', $this->language(0)));
    }

    public function testKeyOfOtherLanguagesGetsTheId(): void
    {
        $this->assertSame('label1012', SwiperSliderLang::key('label', $this->language(1012)));
    }

    public function testSingleLanguageSiteUsesThePlainValue(): void
    {
        $this->setUser(null, false);
        $this->assertSame('Hello', SwiperSliderLang::value(['label' => 'Hello', 'label1012' => 'Hallo'], 'label'));
    }

    public function testOtherLanguageUsesItsOwnValue(): void
    {
        $this->setUser($this->language(1012));
        $this->assertSame('Hallo', SwiperSliderLang::value(['label' => 'Hello', 'label1012' => 'Hallo'], 'label'));
    }

    public function testEmptyOrMarkupOnlyValueFallsBackToTheDefaultLanguage(): void
    {
        $this->setUser($this->language(1012));
        $this->assertSame('Hello', SwiperSliderLang::value(['label' => 'Hello', 'label1012' => ''], 'label'));
        $this->assertSame('Hello', SwiperSliderLang::value(['label' => 'Hello', 'label1012' => '<p> </p>'], 'label'));
        $this->assertSame('Hello', SwiperSliderLang::value(['label' => 'Hello'], 'label'));
    }

    public function testDefaultLanguageUsesThePlainValue(): void
    {
        $this->setUser($this->language(1010, true));
        $this->assertSame('Hello', SwiperSliderLang::value(['label' => 'Hello', 'label1010' => 'x'], 'label'));
    }

    public function testNonStringValuesAreIgnored(): void
    {
        $this->setUser(null, false);
        $this->assertSame('', SwiperSliderLang::value(['label' => ['x']], 'label'));
    }
}
