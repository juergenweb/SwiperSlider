<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use ProcessWire\SwiperSlide;

/**
 * Position style of the elements, full width buttons, button settings of the slide and mobile type
 */
final class SwiperSlideElementStyleTest extends SwiperSlideTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['swiper_test_fuel']);
    }

    private function layout(): array
    {
        return ['blk1' => ['x' => 10, 'y' => 20, 'w' => 50]];
    }

    public function testNoLayoutNoStyle(): void
    {
        $this->assertSame('', $this->makeSlide([])->elementStyle('blk1'));
    }

    public function testPositionOfAnElementWithAFrame(): void
    {
        $this->assertSame('--sw-x:10%;--sw-y:20%;--sw-w:50%;', $this->makeSlide(['layout' => $this->layout()])->elementStyle('blk1'));
    }

    public function testElementAddedLaterStartsBelowTheFirstOne(): void
    {
        $slide = $this->makeSlide(['layout' => $this->layout()]);
        $this->assertSame('--sw-x:10%;--sw-y:32%;--sw-w:50%;', $slide->elementStyle('blk2'));
        $this->assertSame('--sw-x:10%;--sw-y:32%;--sw-w:8%;', $slide->elementStyle('ico1'));
    }

    public function testButtonsWithoutAFrameStandBottomRightAboveEachOther(): void
    {
        $slide = $this->makeSlide(['layout' => $this->layout()]);
        $this->assertSame('--sw-x:71%;--sw-y:72%;--sw-w:25%;--sw-xm:20%;--sw-ym:70%;--sw-wm:60%;', $slide->elementStyle('btn1'));
        $this->assertSame('--sw-x:71%;--sw-y:60%;--sw-w:25%;--sw-xm:20%;--sw-ym:58%;--sw-wm:60%;', $slide->elementStyle('btn2'));
    }

    public function testMobilePositionOnlyForElementsThatHaveOne(): void
    {
        $slide = $this->makeSlide([
            'layout' => $this->layout() + ['btn1' => ['x' => 70, 'y' => 80, 'w' => 20]],
            'layoutMobile' => ['btn1' => ['x' => 5, 'y' => 6, 'w' => 90]],
        ]);
        $this->assertSame('--sw-x:70%;--sw-y:80%;--sw-w:20%;--sw-xm:5%;--sw-ym:6%;--sw-wm:90%;', $slide->elementStyle('btn1'));
        $this->assertSame('--sw-x:10%;--sw-y:20%;--sw-w:50%;', $slide->elementStyle('blk1'));
    }

    public function testOwnWidthOfALanguage(): void
    {
        $GLOBALS['swiper_test_fuel'] = [
            'languages' => new \stdClass(),
            'user' => (object) ['language' => new class {
                public $id = 1012;
                public function isDefault() { return false; }
            }],
        ];
        $slide = $this->makeSlide([
            'layout' => ['blk1' => ['x' => 60, 'y' => 20, 'w' => 30]],
            'layoutLang' => ['1012' => ['desktop' => ['blk1' => 80], 'mobile' => ['blk1' => 70]]],
        ]);
        // the box stays inside the slide: 100 - x = 40
        $this->assertSame('--sw-x:60%;--sw-y:20%;--sw-w:40%;--sw-xm:60%;--sw-ym:20%;--sw-wm:40%;', $slide->elementStyle('blk1'));
    }

    public function testLanguageWidthsAreCleaned(): void
    {
        $slide = $this->makeSlide(['layoutLang' => ['1012' => ['desktop' => ['blk1' => 500, 'x' => 3], 'mobile' => ['blk1' => 10]], 'abc' => ['desktop' => ['blk1' => 5]]]]);
        $this->assertEquals(['1012' => ['desktop' => ['blk1' => 100], 'mobile' => ['blk1' => 10]]], $slide->layoutLang());
        $this->assertSame([], $this->makeSlide([])->layoutLang());
    }

    public function testFullWidthButtonOnSmallScreens(): void
    {
        $slide = $this->makeSlide(['btnFullM' => ['btn1' => 1], 'btnFullH' => ['btn1' => -50, 'btn2' => 999]]);
        $this->assertSame(' swiper-slide__buttons--full-m', $slide->fullClass('btn1'));
        $this->assertSame('', $slide->fullClass('btn2'));
        $this->assertSame('', $slide->fullClass('blk1'));
        $this->assertSame('--sw-b-fh:0.75;', $slide->fullHeightStyle('btn1'));
        $this->assertSame('', $slide->fullHeightStyle('btn2'));
        $this->assertSame(100, $this->makeSlide(['btnFullH' => ['btn1' => 999]])->buttonFullHeight('btn1'));
    }

    public function testFullHeightFactor(): void
    {
        $this->assertEquals(0, SwiperSlide::fullHeightFactor(-100));
        $this->assertEquals(1.5, SwiperSlide::fullHeightFactor(0));
        $this->assertEquals(5, SwiperSlide::fullHeightFactor(100));
    }

    public function testContentAlignClass(): void
    {
        $slide = $this->makeSlide(['align' => ['blk1' => 'center'], 'alignM' => ['blk1' => 'left']]);
        $this->assertSame('swiper-slide__content--align-center swiper-slide__content--align-m-left', $slide->contentAlignClass('blk1'));
        $this->assertSame('swiper-slide__content--align-left', $slide->contentAlignClass('blk2'));
    }

    public function testDefaultPlacedButtonsAreZoomed(): void
    {
        $slide = $this->makeSlide(['layout' => $this->layout()]);
        $this->assertSame('--sw-b-z:2;--sw-b-zm:1.25;', $slide->defaultZoomStyle('btn1', ''));
        $this->assertSame('--sw-b-zm:1.25;', $slide->defaultZoomStyle('btn1', '--sw-b-z:1;'));
        $this->assertSame('', $slide->defaultZoomStyle('blk1', ''));
    }

    public function testButtonSize(): void
    {
        $this->assertSame(100, $this->makeSlide([])->buttonSize());
        $this->assertSame(10, $this->makeSlide(['btnSize' => 5])->buttonSize());
        $this->assertSame(400, $this->makeSlide(['btnSizeM' => 999])->buttonSizeMobile());
        $this->assertNull($this->makeSlide([])->buttonSizeMobile());
        $this->assertSame('', $this->makeSlide([])->buttonSizeStyle());
        $this->assertSame('--sw-btn-size:1.5;--sw-btn-size-m:0.8;', $this->makeSlide(['btnSize' => 150, 'btnSizeM' => 80])->buttonSizeStyle());
        $this->assertSame('--sw-btn-size:1.5;', $this->makeSlide(['btnSize' => 150, 'btnSizeM' => 150])->buttonSizeStyle());
    }

    public function testButtonColors(): void
    {
        $slide = $this->makeSlide(['btnText' => '#FFF', 'btnTextHover' => '#000', 'btnBgHover' => 'zzz']);
        $this->assertSame('--sw-fg-buttons:#ffffff;', $slide->buttonTextStyle());
        $this->assertSame('--sw-fg-hover-buttons:#000000;', $slide->buttonHoverStyle());
        $this->assertSame('', $this->makeSlide([])->buttonTextStyle());
        $this->assertSame('', $this->makeSlide([])->buttonHoverStyle());
    }

    public function testMobileTypeIsLimitedAndNotForButtons(): void
    {
        $slide = $this->makeSlide(['mobileType' => ['blk1' => ['lh' => 9, 'ls' => -9], 'btn1' => ['lh' => 1], 'blk2' => ['lh' => 'x']]]);
        $this->assertEquals(['blk1' => ['lh' => 3, 'ls' => -0.2]], $slide->mobileType());
    }

    public function testMobileBlockTypeAppearsInTheBlockStyle(): void
    {
        $slide = $this->makeSlide(['mobileType' => ['blk1' => ['lh' => 1.25, 'ls' => 0.05]]]);
        $this->assertSame('--sw-m-lh:1.25;--sw-m-ls:0.05em;', $slide->blockStyle(1));
        $this->assertSame('', $slide->blockStyle(2));
    }

    public function testFontScales(): void
    {
        $this->assertSame(['blk1' => 10, 'blk3' => 70], $this->makeSlide(['fontScale' => ['blk1' => 5, 'blk2' => 'x', 'blk3' => 70]])->fontScales());
    }
}
