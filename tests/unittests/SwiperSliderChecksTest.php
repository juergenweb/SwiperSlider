<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSlide;
use ProcessWire\SwiperSliderChecks;

/**
 * A slide for the checks: the parts that normally come from ProcessWire (image size, descriptions, files) are set directly
 */
class CheckSlide extends SwiperSlide
{
    /** @var array{width?:int,height?:int,desc?:array,mobile?:object|null,imageFiles?:array,small?:object|null} */
    public array $fake = [];
    public $overlay = 0;

    public function width($w = null)
    {
        if ($w !== null) return $this->fake['small'] ?? null;
        return $this->fake['width'] ?? 0;
    }

    public function height($h = null)
    {
        return $this->fake['height'] ?? 0;
    }

    /** Image description per language id (0 = default language) */
    public function description($language = null)
    {
        $d = $this->fake['desc'] ?? [];
        if ($language === null) return $d[0] ?? '';
        return $d[(int) $language->id] ?? '';
    }

    public function getMobileImage()
    {
        return $this->fake['mobile'] ?? null;
    }

    public function imageFile($n, $langId = null)
    {
        $files = $this->fake['imageFiles'][$n] ?? [];
        if ($langId === null) return $files ? reset($files) : null;
        return $files[(int) $langId] ?? null;
    }
}

final class SwiperSliderChecksTest extends TestCase
{
    /** @var string[] */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        unset($GLOBALS['swiper_test_fuel']);
        foreach ($this->tempFiles as $f) @unlink($f);
        $this->tempFiles = [];
    }

    private function slide(array $filedata = [], array $fake = []): CheckSlide
    {
        $slide = (new \ReflectionClass(CheckSlide::class))->newInstanceWithoutConstructor();
        $slide->filedataValues = $filedata;
        $slide->fake = $fake;
        return $slide;
    }

    /** @return \ProcessWire\WireData[] keyed by check name */
    private function runChecks(CheckSlide $slide, array $options = []): array
    {
        $out = [];
        foreach ((new SwiperSliderChecks())->run($slide, $options) as $check) $out[$check->name] = $check;
        return $out;
    }

    private function language(int $id, bool $default = false, string $title = ''): object
    {
        return new class($id, $default, $title) {
            public function __construct(public int $id, private bool $default, private string $title) {}
            public function isDefault() { return $this->default; }
            public function get($key) { return $this->title; }
        };
    }

    /** Site with the default language (1010) and other languages: [id => title] */
    private function languages(array $others): void
    {
        $default = $this->language(1010, true, 'English');
        $all = [$default];
        foreach ($others as $id => $title) $all[] = $this->language($id, false, $title);
        $GLOBALS['swiper_test_fuel'] = [
            'languages' => new class($all, $default) implements \IteratorAggregate, \Countable {
                public function __construct(private array $all, private object $default) {}
                public function getIterator(): \Iterator { return new \ArrayIterator($this->all); }
                public function count(): int { return count($this->all); }
                public function getDefault() { return $this->default; }
            },
            'user' => (object) ['language' => $default],
        ];
    }

    private function pages(array $byId): void
    {
        $GLOBALS['swiper_test_fuel'] = array_merge($GLOBALS['swiper_test_fuel'] ?? [], [
            'pages' => new class($byId) {
                public function __construct(private array $byId) {}
                public function get($id) { return $this->byId[$id] ?? null; }
            },
        ]);
    }

    private function page(int $id, bool $trash = false, bool $unpublished = false, bool $public = true, string $title = 'About'): object
    {
        return new class($id, $trash, $unpublished, $public, $title) {
            public function __construct(public int $id, private bool $trash, private bool $unpublished, private bool $public, private string $title) {}
            public function isTrash() { return $this->trash; }
            public function isUnpublished() { return $this->unpublished; }
            public function isPublic() { return $this->public; }
            public function getUnformatted($key) { return $this->title; }
        };
    }

    private function image(int $width, int $height): object
    {
        return (object) ['width' => $width, 'height' => $height];
    }

    /** A one-colored PNG as the small variation of the image (for the contrast check) */
    private function smallImage(int $r, int $g, int $b): object
    {
        $im = imagecreatetruecolor(240, 135);
        imagefill($im, 0, 0, imagecolorallocate($im, $r, $g, $b));
        $file = tempnam(sys_get_temp_dir(), 'swchk') . '.png';
        imagepng($im, $file);
        $this->tempFiles[] = $file;
        return (object) ['filename' => $file];
    }

    // ------------------------------------------------------------------ image description

    public function testImageDescriptionIsThere(): void
    {
        $c = $this->runChecks($this->slide([], ['desc' => [0 => 'A mountain']]));
        $this->assertSame('ok', $c['alt']->status);
        $this->assertSame('image', $c['alt']->group);
    }

    public function testWithoutDescriptionTheFirstTextIsUsed(): void
    {
        $c = $this->runChecks($this->slide(['blk1' => '<p>Welcome</p>'], ['desc' => [0 => '  ']]));
        $this->assertSame('info', $c['alt']->status);
        $this->assertNotSame('', $c['alt']->note);
    }

    public function testWithoutDescriptionAndTextItIsATodo(): void
    {
        $c = $this->runChecks($this->slide());
        $this->assertSame('todo', $c['alt']->status);
    }

    // ------------------------------------------------------------------ image size

    public function testNoSizeCheckWithoutImageSize(): void
    {
        $this->assertArrayNotHasKey('imageSize', $this->runChecks($this->slide()));
    }

    public function testImageNarrowerThanTheSecondLargestSizeIsSmall(): void
    {
        $o = ['imageWidths' => '480, 768, 1200, 1920'];
        $c = $this->runChecks($this->slide([], ['width' => 1000, 'height' => 600]), $o);
        $this->assertSame('warning', $c['imageSize']->status);
        $this->assertStringContainsString('1000 × 600', $c['imageSize']->label);
        $this->assertStringContainsString('1200 pixels', $c['imageSize']->note);
    }

    public function testImageAsWideAsTheSecondLargestSizeIsFine(): void
    {
        $o = ['imageWidths' => '480,768,1200,1920'];
        $this->assertSame('ok', $this->runChecks($this->slide([], ['width' => 1200, 'height' => 600]), $o)['imageSize']->status);
        $this->assertSame('ok', $this->runChecks($this->slide([], ['width' => 5000, 'height' => 600]), $o)['imageSize']->status);
    }

    public function testSizesInAnyOrderAndWithSeparators(): void
    {
        $this->assertSame('ok', $this->runChecks($this->slide([], ['width' => 1300, 'height' => 600]), ['imageWidths' => '1920, 1200, 768'])['imageSize']->status);
    }

    public function testWithoutSizeSettingThe1200DefaultCounts(): void
    {
        $this->assertSame('warning', $this->runChecks($this->slide([], ['width' => 1199, 'height' => 600]))['imageSize']->status);
        $this->assertSame('ok', $this->runChecks($this->slide([], ['width' => 1200, 'height' => 600]))['imageSize']->status);
    }

    public function testOneSizeOnlyIsTheNeededWidth(): void
    {
        $o = ['imageWidths' => '800'];
        $this->assertSame('warning', $this->runChecks($this->slide([], ['width' => 700, 'height' => 400]), $o)['imageSize']->status);
        $this->assertSame('ok', $this->runChecks($this->slide([], ['width' => 800, 'height' => 400]), $o)['imageSize']->status);
    }

    // ------------------------------------------------------------------ mobile section of the main image

    public function testNarrowMobileSectionOfAWideImageIsReported(): void
    {
        // 1600 x 900 image, mobile ratio 9:16: the section is 900 * 9/16 = 506 px wide, 780 are recommended
        $c = $this->runChecks($this->slide([], ['width' => 1600, 'height' => 900]), ['mobileRatio' => '9:16']);
        $this->assertSame('warning', $c['mobileSection']->status);
        $this->assertStringContainsString('506 pixels', $c['mobileSection']->label);
        $this->assertStringContainsString('780', $c['mobileSection']->note);
        $this->assertStringContainsString('2466', $c['mobileSection']->note); // width * 780 / 506.25
    }

    public function testBigEnoughMobileSectionIsNotMentioned(): void
    {
        $c = $this->runChecks($this->slide([], ['width' => 4000, 'height' => 2250]), ['mobileRatio' => '9:16']);
        $this->assertArrayNotHasKey('mobileSection', $c);
    }

    public function testMobileSectionFollowsTheMinimumWidthSetting(): void
    {
        $o = ['mobileRatio' => '9:16', 'mobileMinWidth' => 400];
        $this->assertArrayNotHasKey('mobileSection', $this->runChecks($this->slide([], ['width' => 1600, 'height' => 900]), $o));
    }

    public function testMobileSectionOfExactlyTheMinimumWidthIsFine(): void
    {
        // ratio 1:1 of a wide image: the section is as wide as the image is high
        $o = ['mobileRatio' => '1:1'];
        $this->assertArrayNotHasKey('mobileSection', $this->runChecks($this->slide([], ['width' => 1600, 'height' => 780]), $o));
        $this->assertSame('warning', $this->runChecks($this->slide([], ['width' => 1600, 'height' => 779]), $o)['mobileSection']->status);
    }

    public function testNoMobileSectionWithoutARatioOrWithAnOwnMobileImage(): void
    {
        $this->assertArrayNotHasKey('mobileSection', $this->runChecks($this->slide([], ['width' => 1600, 'height' => 900])));
        $own = $this->runChecks($this->slide([], ['width' => 1600, 'height' => 900, 'mobile' => $this->image(1000, 1800)]), ['mobileRatio' => '9:16']);
        $this->assertArrayNotHasKey('mobileSection', $own);
    }

    public function testDesktopRatioCutsTheImageFirst(): void
    {
        // 1400 x 1400 image shown 2:1 -> 1400 x 700; the 1:1 section of that is 700 wide (without the desktop ratio it would be the whole image)
        $o = ['imageRatio' => '2:1', 'mobileRatio' => '1:1'];
        $c = $this->runChecks($this->slide([], ['width' => 1400, 'height' => 1400]), $o);
        $this->assertSame('warning', $c['mobileSection']->status);
        $this->assertStringContainsString('700 pixels', $c['mobileSection']->label);
        $this->assertArrayNotHasKey('mobileSection', $this->runChecks($this->slide([], ['width' => 1400, 'height' => 1400]), ['mobileRatio' => '1:1']));
    }

    // ------------------------------------------------------------------ own mobile image

    public function testOwnMobileImageThatIsTooSmall(): void
    {
        $c = $this->runChecks($this->slide([], ['width' => 2000, 'height' => 1000, 'mobile' => $this->image(600, 1100)]), ['mobileRatio' => '9:16']);
        $this->assertSame('warning', $c['mobileSize']->status);
        $this->assertStringContainsString('600 × 1100', $c['mobileSize']->label);
        $this->assertStringContainsString('780 × 1387', $c['mobileSize']->note); // 780 * 16 / 9 rounded up
    }

    public function testOwnMobileImageThatIsLowEnough(): void
    {
        $o = ['mobileRatio' => '9:16'];
        $this->assertSame('warning', $this->runChecks($this->slide([], ['mobile' => $this->image(800, 1000)]), $o)['mobileSize']->status);
        $this->assertSame('ok', $this->runChecks($this->slide([], ['mobile' => $this->image(800, 1400)]), $o)['mobileSize']->status);
    }

    public function testOwnMobileImageWithoutRatioOnlyCountsTheWidth(): void
    {
        $this->assertSame('ok', $this->runChecks($this->slide([], ['mobile' => $this->image(800, 100)]))['mobileSize']->status);
        $c = $this->runChecks($this->slide([], ['mobile' => $this->image(700, 100)]));
        $this->assertSame('warning', $c['mobileSize']->status);
        $this->assertStringContainsString('780 pixels wide', $c['mobileSize']->note);
    }

    // ------------------------------------------------------------------ contrast

    private function textSlide(array $extra = [], string $html = '<p>Hello world</p>', array $fake = []): CheckSlide
    {
        return $this->slide(array_merge([
            'blk1' => $html,
            'layout' => ['blk1' => ['x' => 10, 'y' => 10, 'w' => 50]],
        ], $extra), $fake);
    }

    public function testWhiteTextOnABrightImageIsHardToRead(): void
    {
        $c = $this->runChecks($this->textSlide([], '<p>Hello world</p>', ['small' => $this->smallImage(255, 255, 255)]));
        $this->assertSame('warning', $c['contrast1']->status);
        $this->assertStringContainsString('1 : 1', $c['contrast1']->note); // white on white
    }

    public function testWhiteTextOnADarkImageIsFine(): void
    {
        $c = $this->runChecks($this->textSlide([], '<p>Hello world</p>', ['small' => $this->smallImage(0, 0, 0)]));
        $this->assertSame('ok', $c['contrast']->status);
        $this->assertArrayNotHasKey('contrast1', $c);
    }

    public function testTheLimitIsAContrastOf3To1(): void
    {
        // white text: on gray 163 the contrast is about 2.5 : 1 (too low), on gray 140 about 3.4 : 1 (enough)
        $low = $this->runChecks($this->textSlide([], '<p>Hello world</p>', ['small' => $this->smallImage(163, 163, 163)]));
        $this->assertSame('warning', $low['contrast1']->status);
        $this->assertStringContainsString('2.5 : 1', $low['contrast1']->note);
        $enough = $this->runChecks($this->textSlide([], '<p>Hello world</p>', ['small' => $this->smallImage(140, 140, 140)]));
        $this->assertArrayNotHasKey('contrast1', $enough);
    }

    public function testTheContrastCheckCanBeSwitchedOff(): void
    {
        $slide = $this->textSlide([], '<p>Hello world</p>', ['small' => $this->smallImage(255, 255, 255)]);
        $off = $this->runChecks($slide, ['contrast' => false]);
        $this->assertArrayNotHasKey('contrast1', $off);
        $this->assertArrayNotHasKey('contrast', $off, 'neither a warning nor the "readable" entry');
        // on by default and when asked for
        $this->assertArrayHasKey('contrast1', $this->runChecks($slide));
        $this->assertArrayHasKey('contrast1', $this->runChecks($slide, ['contrast' => true]));
    }

    public function testDarkTextColorOnABrightImageIsFine(): void
    {
        $c = $this->runChecks($this->textSlide([], '<p><span style="color:#000000">Hello</span></p>', ['small' => $this->smallImage(255, 255, 255)]));
        $this->assertArrayNotHasKey('contrast1', $c);
        $this->assertSame('ok', $c['contrast']->status);
    }

    public function testTheOverlayDarkensTheImage(): void
    {
        $slide = $this->textSlide([], '<p>Hello world</p>', ['small' => $this->smallImage(255, 255, 255)]);
        $slide->overlay = 80;
        $this->assertArrayNotHasKey('contrast1', $this->runChecks($slide));
    }

    public function testABoxColorIsMixedIn(): void
    {
        $c = $this->runChecks($this->textSlide(['bg' => ['blk1' => ['c' => '#000000', 'a' => 100]]], '<p>Hello world</p>', ['small' => $this->smallImage(255, 255, 255)]));
        $this->assertArrayNotHasKey('contrast1', $c);
        $half = $this->runChecks($this->textSlide(['bg' => ['blk1' => ['c' => '#000000', 'a' => 0]]], '<p>Hello world</p>', ['small' => $this->smallImage(255, 255, 255)]));
        $this->assertSame('warning', $half['contrast1']->status); // a box without opacity changes nothing
    }

    public function testHiddenAndEmptyTextsAreSkipped(): void
    {
        $img = $this->smallImage(255, 255, 255);
        $hidden = $this->runChecks($this->textSlide(['hide' => ['blk1' => ['desktop' => true]]], '<p>Hello</p>', ['small' => $img]));
        $this->assertArrayNotHasKey('contrast1', $hidden);
        $this->assertArrayNotHasKey('contrast', $hidden);
        $this->assertArrayNotHasKey('contrast1', $this->runChecks($this->textSlide([], '<p>&nbsp;</p>', ['small' => $img])));
    }

    public function testNoContrastCheckWithoutLayoutOrImage(): void
    {
        $img = $this->smallImage(255, 255, 255);
        $noLayout = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>'], ['small' => $img]));
        $this->assertArrayNotHasKey('contrast1', $noLayout);
        $noImage = $this->runChecks($this->textSlide());
        $this->assertArrayNotHasKey('contrast1', $noImage);
        $this->assertArrayNotHasKey('contrast', $noImage);
    }

    public function testContrastRegionFollowsThePositionOfTheText(): void
    {
        // Image: left half white, right half black. The text stands on the right half: white text is readable.
        $im = imagecreatetruecolor(240, 135);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imagefilledrectangle($im, 120, 0, 239, 134, imagecolorallocate($im, 0, 0, 0));
        $file = tempnam(sys_get_temp_dir(), 'swchk') . '.png';
        imagepng($im, $file);
        $this->tempFiles[] = $file;
        $small = (object) ['filename' => $file];

        $left = $this->runChecks($this->slide(['blk1' => '<p>Hello world</p>', 'layout' => ['blk1' => ['x' => 5, 'y' => 10, 'w' => 30]]], ['small' => $small]));
        $right = $this->runChecks($this->slide(['blk1' => '<p>Hello world</p>', 'layout' => ['blk1' => ['x' => 60, 'y' => 10, 'w' => 30]]], ['small' => $small]));
        $this->assertSame('warning', $left['contrast1']->status);
        $this->assertSame('ok', $right['contrast']->status);
    }

    // ------------------------------------------------------------------ buttons

    private function buttons(array $rows): array
    {
        return $this->runChecks($this->slide(['buttons' => $rows]));
    }

    public function testNoButtonsNoButtonChecks(): void
    {
        $c = $this->runChecks($this->slide());
        $this->assertSame([], array_filter(array_keys($c), fn($k) => str_starts_with($k, 'button')));
    }

    public function testButtonWithoutLabel(): void
    {
        $c = $this->buttons([['label' => ' ', 'url' => '/x/']]);
        $this->assertSame('todo', $c['button1']->status);
        $this->assertSame('buttons', $c['button1']->group);
        $this->assertStringContainsString('Button 1', $c['button1']->label);
        $this->assertArrayNotHasKey('buttons', $c);
    }

    public function testButtonWithoutLink(): void
    {
        $c = $this->buttons([['label' => 'Go', 'url' => '']]);
        $this->assertSame('todo', $c['button1']->status);
    }

    public function testButtonWithAnInvalidLink(): void
    {
        $c = $this->buttons([['label' => 'Go', 'url' => 'javascript:alert(1)']]);
        $this->assertSame('warning', $c['button1']->status);
    }

    public function testValidButtonsAreSummarized(): void
    {
        $one = $this->buttons([['label' => 'Go', 'url' => 'https://example.com']]);
        $this->assertSame('ok', $one['buttons']->status);
        $this->assertSame('1 button, with label and link', $one['buttons']->label);
        $two = $this->buttons([['label' => 'A', 'url' => '/a/'], ['label' => 'B', 'url' => 'mailto:a@example.com']]);
        $this->assertSame('2 buttons, all with label and link', $two['buttons']->label);
    }

    public function testNumberingFollowsTheRowsAndOneBadButtonHidesTheSummary(): void
    {
        $c = $this->buttons([['label' => 'A', 'url' => '/a/'], ['label' => 'B', 'url' => '']]);
        $this->assertArrayNotHasKey('button1', $c);
        $this->assertSame('todo', $c['button2']->status);
        $this->assertArrayNotHasKey('buttons', $c);
    }

    public function testPageButtonWithoutAPage(): void
    {
        $c = $this->buttons([['label' => 'Go', 'linkType' => 'page', 'pageId' => 0]]);
        $this->assertSame('todo', $c['button1']->status);
    }

    public function testPageButtonWithAPageThatIsGone(): void
    {
        $this->pages([]);
        $c = $this->buttons([['label' => 'Go', 'linkType' => 'page', 'pageId' => 1234]]);
        $this->assertSame('warning', $c['button1']->status);
        $this->pages([1234 => $this->page(1234, trash: true)]);
        $this->assertSame('warning', $this->buttons([['label' => 'Go', 'linkType' => 'page', 'pageId' => 1234]])['button1']->status);
    }

    public function testPageButtonWithAPageThatIsNotPublic(): void
    {
        $this->pages([5 => $this->page(5, unpublished: true, title: 'Secret'), 6 => $this->page(6, public: false, title: 'Members')]);
        $a = $this->buttons([['label' => 'Go', 'linkType' => 'page', 'pageId' => 5]]);
        $this->assertSame('warning', $a['button1']->status);
        $this->assertStringContainsString('Secret', $a['button1']->label);
        $b = $this->buttons([['label' => 'Go', 'linkType' => 'page', 'pageId' => 6]]);
        $this->assertSame('warning', $b['button1']->status);
    }

    public function testPageButtonWithAPublicPageIsFine(): void
    {
        $this->pages([7 => $this->page(7)]);
        $c = $this->buttons([['label' => 'Go', 'linkType' => 'page', 'pageId' => 7]]);
        $this->assertSame('ok', $c['buttons']->status);
    }

    // ------------------------------------------------------------------ translations

    public function testNoTranslationChecksOnASingleLanguageSite(): void
    {
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>']));
        $this->assertSame([], array_filter(array_keys($c), fn($k) => str_starts_with($k, 'translation')));
    }

    public function testTextThatIsNotTranslatedLeadsToAnInfoWithTheLanguages(): void
    {
        $this->languages([1012 => 'Deutsch', 1013 => 'Suomi']);
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>', 'blk11012' => '<p>Hallo</p>']));
        $t = $c['translationText1'];
        $this->assertSame('info', $t->status);
        $this->assertSame('translations', $t->group);
        $this->assertStringContainsString('Suomi', $t->label);
        $this->assertStringNotContainsString('Deutsch', $t->label);
        $this->assertSame([1013], $t->langs);
        $this->assertSame([1012], $t->langsDone);
        $this->assertArrayNotHasKey('translations', $c);
    }

    public function testMarkupOnlyTranslationCountsAsMissing(): void
    {
        $this->languages([1012 => 'Deutsch']);
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>', 'blk11012' => '<p> </p>']));
        $this->assertSame([1012], $c['translationText1']->langs);
    }

    public function testCompleteTranslationsAreSummarized(): void
    {
        $this->languages([1012 => 'Deutsch', 1013 => 'Suomi']);
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>', 'blk11012' => '<p>Hallo</p>', 'blk11013' => '<p>Moi</p>']));
        $this->assertSame('ok', $c['translations']->status);
        $this->assertStringContainsString('all 3 languages', $c['translations']->label);
    }

    public function testNothingToTranslateGivesNoSummary(): void
    {
        $this->languages([1012 => 'Deutsch']);
        $c = $this->runChecks($this->slide());
        $this->assertArrayNotHasKey('translations', $c);
    }

    public function testButtonLabelsAreChecked(): void
    {
        $this->languages([1012 => 'Deutsch']);
        $c = $this->runChecks($this->slide(['buttons' => [['label' => 'Go', 'url' => '/x/'], ['label' => 'Stop', 'label1012' => 'Halt', 'url' => '/y/']]]));
        $this->assertSame('info', $c['translationButton1']->status);
        $this->assertSame([1012], $c['translationButton1']->langs);
        $this->assertArrayNotHasKey('translationButton2', $c);
    }

    public function testImageElementsAreChecked(): void
    {
        $this->languages([1012 => 'Deutsch']);
        $file = new \stdClass();
        $c = $this->runChecks($this->slide([], ['imageFiles' => [1 => [1010 => $file]]]));
        $this->assertSame('info', $c['translationImage1']->status);
        $this->assertSame([1012], $c['translationImage1']->langs);
        $done = $this->runChecks($this->slide([], ['imageFiles' => [1 => [1010 => $file, 1012 => $file]]]));
        $this->assertArrayNotHasKey('translationImage1', $done);
    }

    public function testImageDescriptionIsChecked(): void
    {
        $this->languages([1012 => 'Deutsch']);
        $missing = $this->runChecks($this->slide([], ['desc' => [0 => 'A mountain']]));
        $this->assertSame('info', $missing['translationAlt']->status);
        $this->assertSame([1012], $missing['translationAlt']->langs);
        $done = $this->runChecks($this->slide([], ['desc' => [0 => 'A mountain', 1012 => 'Ein Berg']]));
        $this->assertArrayNotHasKey('translationAlt', $done);
        $this->assertSame('ok', $done['translations']->status);
    }

    // ------------------------------------------------------------------ timelines

    private function timelineSlide(array $timeline): CheckSlide
    {
        return $this->slide(['blk1' => '<p>Hello</p>', 'blk2' => '<p>World</p>', 'timeline' => $timeline]);
    }

    public function testNoTimelineNoTimelineChecks(): void
    {
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>']), ['autoplay' => true, 'autoplayDelay' => 5000]);
        $this->assertSame([], array_filter(array_keys($c), fn($k) => str_contains($k, 'timeline')));
    }

    public function testElementThatStartsAfterTheSlideHasChanged(): void
    {
        $c = $this->runChecks($this->timelineSlide(['blk1' => ['s' => 6]]), ['autoplay' => true, 'autoplayDelay' => 5000]);
        $this->assertSame('warning', $c['timeline_blk1']->status);
        $this->assertSame('timeline', $c['timeline_blk1']->group);
        $this->assertStringContainsString('Text 1', $c['timeline_blk1']->label);
        $this->assertStringContainsString('5 seconds', $c['timeline_blk1']->note);
        $this->assertArrayNotHasKey('timeline', $c);
    }

    public function testStartAtExactlyTheSlideTimeAlsoNeverShows(): void
    {
        $c = $this->runChecks($this->timelineSlide(['blk1' => ['s' => 5]]), ['autoplay' => true, 'autoplayDelay' => 5000]);
        $this->assertSame('warning', $c['timeline_blk1']->status);
    }

    public function testElementThatIsStillVisibleWhenTheSlideChanges(): void
    {
        $c = $this->runChecks($this->timelineSlide(['blk1' => ['s' => 2, 'd' => 4]]), ['autoplay' => true, 'autoplayDelay' => 5000]);
        $this->assertSame('warning', $c['timeline_blk1']->status);
        $this->assertStringContainsString('still visible', $c['timeline_blk1']->label);
    }

    public function testElementThatEndsInTimeIsFine(): void
    {
        $c = $this->runChecks($this->timelineSlide(['blk1' => ['s' => 1, 'd' => 3], 'blk2' => ['s' => 2]]), ['autoplay' => true, 'autoplayDelay' => 5000]);
        $this->assertSame('ok', $c['timeline']->status);
        $this->assertSame('Timelines: all 2 elements appear before the slide changes', $c['timeline']->label);
    }

    public function testWithoutAutoplayNothingIsCriticalAndTheElementsAreCounted(): void
    {
        $c = $this->runChecks($this->timelineSlide(['blk1' => ['s' => 99]]));
        $this->assertArrayNotHasKey('timeline_blk1', $c);
        $this->assertSame('Timelines: 1 elements', $c['timeline']->label);
    }

    public function testAutoplayDelayDefaultsTo5Seconds(): void
    {
        $c = $this->runChecks($this->timelineSlide(['blk1' => ['s' => 5]]), ['autoplay' => true]);
        $this->assertSame('warning', $c['timeline_blk1']->status);
    }

    public function testTimelineOfAnElementThatDoesNotExistIsIgnored(): void
    {
        $c = $this->runChecks($this->timelineSlide(['blk5' => ['s' => 30]]), ['autoplay' => true, 'autoplayDelay' => 5000]);
        $this->assertArrayNotHasKey('timeline_blk5', $c);
        $this->assertArrayNotHasKey('timeline', $c);
    }

    public function testButtonsAndIconsHaveTimelinesToo(): void
    {
        $slide = $this->slide(['buttons' => [['label' => 'Go', 'url' => '/x/']], 'icons' => [2 => ['icon' => 'arrow-right']], 'timeline' => ['btn1' => ['s' => 9], 'ico2' => ['s' => 9]]]);
        $c = $this->runChecks($slide, ['autoplay' => true, 'autoplayDelay' => 5000]);
        $this->assertStringContainsString('Button 1', $c['timeline_btn1']->label);
        $this->assertStringContainsString('Icon 2', $c['timeline_ico2']->label);
    }

    // ------------------------------------------------------------------ hidden elements

    public function testNoHiddenElements(): void
    {
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>']));
        $this->assertSame('ok', $c['hidden']->status);
        $this->assertSame('hidden', $c['hidden']->group);
    }

    public function testElementHiddenOnDesktopAndMobileIsAWarning(): void
    {
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>', 'hide' => ['blk1' => ['desktop' => true, 'mobile' => true]]]));
        $this->assertSame('warning', $c['hidden_blk1']->status);
        $this->assertStringContainsString('Text 1 is hidden on desktop and on mobile', $c['hidden_blk1']->label);
        $this->assertArrayNotHasKey('hidden', $c);
    }

    public function testElementHiddenOnOneSideIsJustInformation(): void
    {
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>', 'blk2' => '<p>World</p>', 'hide' => ['blk1' => ['desktop' => true], 'blk2' => ['mobile' => true]]]));
        $this->assertSame('info', $c['hidden_blk1']->status);
        $this->assertSame('Text 1 is hidden on desktop', $c['hidden_blk1']->label);
        $this->assertSame('Text 2 is hidden on mobile', $c['hidden_blk2']->label);
    }

    public function testHiddenElementThatDoesNotExistIsIgnored(): void
    {
        $c = $this->runChecks($this->slide(['blk1' => '<p>Hello</p>', 'hide' => ['blk6' => ['desktop' => true, 'mobile' => true]]]));
        $this->assertArrayNotHasKey('hidden_blk6', $c);
        $this->assertSame('ok', $c['hidden']->status);
    }

    // ------------------------------------------------------------------ counting

    public function testOnlyTodosAndWarningsAreOpenPoints(): void
    {
        $checks = (new SwiperSliderChecks())->run($this->slide(['buttons' => [['label' => '', 'url' => '']]], ['width' => 800, 'height' => 400]));
        // alt: todo, imageSize: warning, button1: todo, hidden: ok
        $statuses = array_map(fn($c) => $c->status, $checks);
        $this->assertContains('todo', $statuses);
        $this->assertContains('warning', $statuses);
        $this->assertContains('ok', $statuses);
        $open = count(array_filter($statuses, fn($s) => $s === 'todo' || $s === 'warning'));
        $this->assertSame($open, (new SwiperSliderChecks())->countOpen($checks));
        $this->assertSame(3, $open);
    }

    public function testInfoAndOkAreNotOpenPoints(): void
    {
        $checks = (new SwiperSliderChecks())->run($this->slide(['blk1' => '<p>Hello</p>'], ['desc' => [0 => 'x']]));
        $this->assertSame(0, (new SwiperSliderChecks())->countOpen($checks));
        $this->assertSame(0, (new SwiperSliderChecks())->countOpen([]));
    }

    public function testEveryCheckHasTheFieldsOfTheDocumentation(): void
    {
        $checks = (new SwiperSliderChecks())->run($this->slide(['buttons' => [['label' => '', 'url' => '']]], ['width' => 800, 'height' => 400]));
        foreach ($checks as $check) {
            $this->assertContains($check->group, ['image', 'buttons', 'translations', 'timeline', 'hidden']);
            $this->assertContains($check->status, ['ok', 'todo', 'warning', 'info']);
            $this->assertNotSame('', $check->name);
            $this->assertNotSame('', $check->label);
        }
    }
}
