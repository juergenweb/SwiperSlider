<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderButton;

/**
 * Button settings: sanitizing of padding, CSS classes and the inline style
 */
final class SwiperSliderButtonTest extends TestCase
{
    public function testPaddingKeepsPixelsAndEm(): void
    {
        $this->assertSame('12', SwiperSliderButton::padding('12', 64, 6));
        $this->assertSame('0.6em', SwiperSliderButton::padding('0.6em', 64, 6));
        $this->assertSame('', SwiperSliderButton::padding('', 64, 6));
        $this->assertSame('', SwiperSliderButton::padding('abc', 64, 6));
        $this->assertSame('', SwiperSliderButton::padding('1rem', 64, 6));
    }

    public function testPaddingIsLimited(): void
    {
        $this->assertSame('64', SwiperSliderButton::padding('500', 64, 6));
        $this->assertSame('0', SwiperSliderButton::padding('-5', 64, 6));
        $this->assertSame('6em', SwiperSliderButton::padding('9em', 64, 6));
    }

    public function testCleanClassesKeepsFrameworkClassNames(): void
    {
        $this->assertSame('btn uk-width-1-1@m md:flex w-1/2 w-[10px] !mt-2', SwiperSliderButton::cleanClasses('btn uk-width-1-1@m md:flex w-1/2 w-[10px] !mt-2'));
    }

    public function testCleanClassesRemovesDangerousNamesAndDuplicates(): void
    {
        $this->assertSame('a b', SwiperSliderButton::cleanClasses('a "onclick=x" <b> b a'));
        $this->assertSame('', SwiperSliderButton::cleanClasses(['x']));
        $this->assertSame('', SwiperSliderButton::cleanClasses('   '));
    }

    public function testCleanClassesAllowsTenClassesAtMost(): void
    {
        $this->assertSame('c1 c2 c3 c4 c5 c6 c7 c8 c9 c10', SwiperSliderButton::cleanClasses('c1 c2 c3 c4 c5 c6 c7 c8 c9 c10 c11 c12'));
    }

    public function testNoSettingsGiveNoStyle(): void
    {
        $this->assertSame('', SwiperSliderButton::styleVars([]));
    }

    public function testBackgroundColorWithOpacity(): void
    {
        $this->assertSame('--sw-b-bg:rgba(255,0,0,1);', SwiperSliderButton::styleVars(['bg' => '#ff0000']));
        $this->assertSame('--sw-b-bg:rgba(0,0,0,0.6);', SwiperSliderButton::styleVars(['bg' => '#000000', 'bgA' => 60]));
        $this->assertSame('--sw-b-bg:rgba(0,0,0,0);', SwiperSliderButton::styleVars(['bg' => '#000000', 'bgA' => -5]));
    }

    public function testGradient(): void
    {
        $style = SwiperSliderButton::styleVars(['bg' => '#000000', 'bgG' => '#ffffff', 'bgD' => 90, 'bgA' => 50]);
        $this->assertSame('--sw-b-bg:rgba(0,0,0,0.5);--sw-b-bg2:rgba(255,255,255,0.5);--sw-b-bgd:90deg;', $style);
    }

    public function testPaddingRadiusAndPill(): void
    {
        $this->assertSame('--sw-b-pad:10px;--sw-b-padx:1.5em;--sw-b-rad:8px;', SwiperSliderButton::styleVars(['bgP' => 10, 'bgPX' => '1.5em', 'bgR' => 8]));
        $this->assertSame('--sw-b-rad:60px;--sw-b-rad:999px;', SwiperSliderButton::styleVars(['bgR' => 99, 'sp' => 'pill']));
        $this->assertSame('--sw-b-sp:chev;', SwiperSliderButton::styleVars(['sp' => 'chev']));
        $this->assertSame('', SwiperSliderButton::styleVars(['sp' => 'evil']));
    }

    public function testFontFamilyOnlyWithSafeCharacters(): void
    {
        $this->assertSame("--sw-b-ff:Open Sans, 'Fira Sans';", SwiperSliderButton::styleVars(['ff' => "Open Sans, 'Fira Sans'"]));
        $this->assertSame('', SwiperSliderButton::styleVars(['ff' => 'x;background:url(evil)']));
    }

    public function testZoomIsLimitedAndDefaultIsOmitted(): void
    {
        $this->assertSame('', SwiperSliderButton::styleVars(['z' => 100]));
        $this->assertSame('--sw-b-z:1.5;', SwiperSliderButton::styleVars(['z' => 150]));
        $this->assertSame('--sw-b-z:3;--sw-b-zm:0.5;', SwiperSliderButton::styleVars(['z' => 900, 'zm' => 10]));
    }

    public function testShadowValuesAreLimited(): void
    {
        $this->assertSame('--sw-b-sha:100;--sw-b-shx:30px;--sw-b-shy:-30px;--sw-b-shb:60px;', SwiperSliderButton::styleVars(['shA' => 500, 'shX' => 99, 'shY' => -99, 'shB' => 99]));
        $this->assertSame('--sw-b-sh:soft;', SwiperSliderButton::styleVars(['sh' => 'soft']));
        $this->assertSame('', SwiperSliderButton::styleVars(['sh' => 'evil']));
    }

    public function testTextShadowOfTheButton(): void
    {
        $style = SwiperSliderButton::styleVars(['ts' => 'glow', 'tsx' => 99, 'tsa' => 40, 'tsC' => '#123456']);
        $this->assertSame('--sw-b-ts:glow;--sw-b-tsx:20px;--sw-b-tsa:40;--sw-b-tsc:#123456;', $style);
        $this->assertSame('', SwiperSliderButton::styleVars(['ts' => 'evil', 'tsx' => 3]));
    }

    public function testIconAnimationMustBeKnown(): void
    {
        $this->assertSame('--sw-b-ia:spin;--sw-b-iad:200ms;', SwiperSliderButton::styleVars(['ia' => 'spin', 'iaD' => 5]));
        $this->assertSame('', SwiperSliderButton::styleVars(['ia' => 'explode']));
    }

    public function testIconGapInEmOrOlderPixels(): void
    {
        $this->assertSame('--sw-b-ig:1.5em;', SwiperSliderButton::styleVars(['ig' => '1.5em']));
        $this->assertSame('--sw-b-ig:2.5em;', SwiperSliderButton::styleVars(['ig' => '9em']));
        $this->assertSame('--sw-b-ig:40px;', SwiperSliderButton::styleVars(['ig' => '99']));
    }

    public function testTextOptions(): void
    {
        $this->assertSame('--sw-b-ls:12px;--sw-b-fw:700;--sw-b-tt:uppercase;', SwiperSliderButton::styleVars(['ls' => 99, 'fw' => '700', 'tt' => 'uppercase']));
        $this->assertSame('', SwiperSliderButton::styleVars(['ls' => 0, 'fw' => '900', 'tt' => 'lowercase']));
    }

    public function testInvalidColorsAreDropped(): void
    {
        $this->assertSame('--sw-b-fg:#ffffff;', SwiperSliderButton::styleVars(['fg' => '#fff', 'fgH' => 'red', 'bdC' => 'url(x)']));
    }

    public function testRowVarsTakeOnlyTheShadowVariables(): void
    {
        $style = '--sw-b-bg:rgba(0,0,0,1);--sw-b-sha:40;--sw-b-shc:#112233;--sw-b-rad:8px;--sw-b-shx:3px;';
        $this->assertSame('--sw-b-sha:40;--sw-b-shc:#112233;--sw-b-shx:3px;', SwiperSliderButton::rowVars($style));
        $this->assertSame('', SwiperSliderButton::rowVars(''));
    }
}
