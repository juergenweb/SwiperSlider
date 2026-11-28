<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderEffects;
use ProcessWire\SwiperSliderSanitizer;

/**
 * Text effects: one table feeds the editor, the preview, the sanitizer and slider.css
 */
final class SwiperSliderEffectsTest extends TestCase
{
    public function testTheEffectsOfTheDropdown(): void
    {
        $this->assertSame(['soft', 'hard', 'echo', 'outline-dark', 'outline-light', 'glow', 'long'], array_keys(SwiperSliderEffects::all()));
        foreach (SwiperSliderEffects::all() as $name => $def) {
            $this->assertCount(2, $def, $name);
            $this->assertNotSame('', $def[0], $name . ' has a label');
            $this->assertStringStartsWith('text-shadow:', $def[1], $name);
        }
    }

    public function testClassesBelongToTheEffects(): void
    {
        $this->assertSame(
            ['swiper-fx-soft', 'swiper-fx-hard', 'swiper-fx-echo', 'swiper-fx-outline-dark', 'swiper-fx-outline-light', 'swiper-fx-glow', 'swiper-fx-long'],
            SwiperSliderEffects::classes()
        );
    }

    public function testCssHasARulePerEffectWithTheSmoothingDeclaration(): void
    {
        $css = SwiperSliderEffects::css();
        foreach (SwiperSliderEffects::all() as $name => $def) {
            $this->assertStringContainsString('.swiper-fx-' . $name . '{' . $def[1] . ';opacity:.999}', $css);
        }
        $this->assertSame(count(SwiperSliderEffects::all()), substr_count($css, '.swiper-fx-'));
    }

    public function testOutlineIsARingOf24ShadowsInTheColor(): void
    {
        $all = SwiperSliderEffects::all();
        $this->assertSame(24, substr_count($all['outline-dark'][1], 'em .008em #000'));
        $this->assertSame(24, substr_count($all['outline-light'][1], 'em .008em #fff'));
        // first point of the ring: straight right, 0.05em away
        $this->assertStringStartsWith('text-shadow:0.05em 0em .008em #000,', $all['outline-dark'][1]);
    }

    public function testLongShadowStepsGrow(): void
    {
        $long = SwiperSliderEffects::all()['long'][1];
        $this->assertSame(8, substr_count($long, 'rgba(0,0,0,.3)'));
        $this->assertStringContainsString('0.018em 0.018em 0', $long);
        $this->assertStringContainsString('0.144em 0.144em 0', $long);
    }

    public function testGlowFollowsTheTextColor(): void
    {
        $this->assertStringContainsString('currentColor', SwiperSliderEffects::all()['glow'][1]);
    }

    public function testSizesAreRelativeToTheFontSize(): void
    {
        foreach (SwiperSliderEffects::all() as $name => $def) {
            $this->assertDoesNotMatchRegularExpression('/\d(px|rem|pt)\b/', $def[1], $name . ' must scale with the text (em only)');
        }
    }

    /** The same rules are written into slider.css by hand: both must say the same */
    public function testSliderCssHasTheSameRules(): void
    {
        $file = dirname(__DIR__, 2) . '/assets/frontend/slider.css';
        $css = (string) file_get_contents($file);
        foreach (SwiperSliderEffects::all() as $name => $def) {
            $this->assertSame(1, preg_match('/^\.swiper-fx-' . preg_quote($name, '/') . ' \{ (.*?) \}$/m', $css, $m), 'slider.css has no rule for ' . $name);
            $this->assertSame($def[1] . '; opacity:.999;', $m[1], 'slider.css differs from SwiperSliderEffects for ' . $name);
        }
    }

    public function testTheSanitizerKeepsTheEffectClasses(): void
    {
        foreach (SwiperSliderEffects::classes() as $class) {
            $this->assertStringContainsString($class, SwiperSliderSanitizer::cleanHtml('<p><span class="' . $class . '">Hi</span></p>'));
        }
        $this->assertStringNotContainsString('swiper-fx-evil', SwiperSliderSanitizer::cleanHtml('<p><span class="swiper-fx-evil">Hi</span></p>'));
    }
}
