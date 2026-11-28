<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\FieldtypeSwiperSlider;
use ProcessWire\HookEvent;
use ProcessWire\SwiperSlider;

require_once dirname(__DIR__, 2) . '/SwiperSlider.module.php';

/**
 * The main module: the assets (CSS and scripts) of the slider and their insertion into the page,
 * the extra save button, the module information.
 */
final class SwiperSliderModuleTest extends TestCase
{
    private const MODULE_URL = '/site/modules/SwiperSlider/';

    protected function setUp(): void
    {
        $GLOBALS['swiper_test_fuel'] = [
            'config' => (object) ['urls' => new class {
                public function get($name) { return '/site/modules/' . $name . '/'; }
            }],
        ];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['swiper_test_fuel']);
    }

    private function module(array $set = []): SwiperSlider
    {
        $m = new SwiperSlider();
        foreach ($set as $k => $v) $m->set($k, $v);
        return $m;
    }

    private function page(string $template = 'basic-page'): object
    {
        return (object) ['template' => (object) ['name' => $template]];
    }

    private function event(?object $page, $html): HookEvent
    {
        $e = new HookEvent();
        $e->object = $page;
        $e->return = $html;
        return $e;
    }

    private const HTML = "<!doctype html><html><head><title>x</title></head><body><p>Hi</p></body></html>";

    // ------------------------------------------------------------------ module information

    public function testModuleInfo(): void
    {
        $info = SwiperSlider::getModuleInfo();
        $this->assertSame('Swiper Slider', $info['title']);
        $this->assertTrue($info['autoload']);
        $this->assertTrue($info['singular']);
        $this->assertSame(['FieldtypeSwiperSlider'], $info['installs']);
        $this->assertIsInt($info['version']);
    }

    /** All three modules are one package: the version must be the same in all of them */
    public function testAllModulesHaveTheSameVersion(): void
    {
        $versions = [];
        foreach (['SwiperSlider.module.php', 'FieldtypeSwiperSlider.module.php', 'InputfieldSwiperSlider.module.php'] as $file) {
            $this->assertSame(1, preg_match("/'version' => (\d+),/", (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file), $m), $file);
            $versions[$file] = (int) $m[1];
        }
        $this->assertCount(1, array_unique($versions), 'Different versions: ' . json_encode($versions));
    }

    public function testEachModuleInstallsTheNextOne(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        $this->assertStringContainsString("'installs' => array('InputfieldSwiperSlider')", (string) file_get_contents($root . 'FieldtypeSwiperSlider.module.php'));
        $this->assertSame(['FieldtypeSwiperSlider'], SwiperSlider::getModuleInfo()['installs']);
    }

    public function testRequirements(): void
    {
        $this->assertContains('PHP>=8.1.0', SwiperSlider::getModuleInfo()['requires']);
        $this->assertContains('ProcessWire>=3.0.200', SwiperSlider::getModuleInfo()['requires']);
    }

    public function testTheBundledSwiperFilesBelongToTheVersionFile(): void
    {
        $dir = dirname(__DIR__, 2) . '/assets/vendor/swiper/';
        $version = (new SwiperSlider())->swiperVersion();
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $version);
        foreach (['swiper-bundle.min.js', 'swiper-bundle.min.css'] as $file) {
            $this->assertStringContainsString(' * Swiper ' . $version . "\n", (string) file_get_contents($dir . $file), $file . ' is another version than the VERSION file');
        }
    }

    // ------------------------------------------------------------------ settings

    public function testDefaultSettings(): void
    {
        $m = $this->module();
        $this->assertSame(1, $m->autoAssets);
        $this->assertSame(1, $m->baseCss);
    }

    // ------------------------------------------------------------------ asset tags

    public function testAssetsUrl(): void
    {
        $this->assertSame(self::MODULE_URL . 'assets/', $this->module()->assetsUrl());
    }

    public function testAssetVersionIsTheModuleVersionWithTheFileTime(): void
    {
        $v = SwiperSlider::getModuleInfo()['version'];
        $this->assertMatchesRegularExpression('/^' . $v . '\.\d+$/', $this->module()->assetVersion('frontend/slider.css'));
        $this->assertSame((string) $v, $this->module()->assetVersion('frontend/missing.css'));
    }

    public function testStylesAreTheSwiperCssAndTheBaseCss(): void
    {
        $m = $this->module();
        $css = $m->renderStyles();
        $this->assertStringContainsString('<link rel="stylesheet" href="' . self::MODULE_URL . 'assets/vendor/swiper/swiper-bundle.min.css?v=' . $m->swiperVersion() . '">', $css);
        $this->assertMatchesRegularExpression('~<link rel="stylesheet" href="' . preg_quote(self::MODULE_URL, '~') . 'assets/frontend/slider\.css\?v=\d+\.\d+">~', $css);
    }

    public function testBaseCssCanBeTurnedOff(): void
    {
        $css = $this->module(['baseCss' => 0])->renderStyles();
        $this->assertStringContainsString('swiper-bundle.min.css', $css);
        $this->assertStringNotContainsString('slider.css', $css);
    }

    public function testScriptsAreSwiperAndTheInitScript(): void
    {
        $m = $this->module();
        $js = $m->renderScripts();
        $this->assertStringContainsString('<script src="' . self::MODULE_URL . 'assets/vendor/swiper/swiper-bundle.min.js?v=' . $m->swiperVersion() . '"></script>', $js);
        $this->assertMatchesRegularExpression('~<script src="' . preg_quote(self::MODULE_URL, '~') . 'assets/frontend/slider-init\.js\?v=\d+\.\d+"></script>~', $js);
        // Swiper first: the init script needs it
        $this->assertLessThan(strpos($js, 'slider-init.js'), strpos($js, 'swiper-bundle.min.js'));
    }

    public function testEachGroupIsOutputOnlyOnce(): void
    {
        $m = $this->module();
        $this->assertNotSame('', $m->renderStyles());
        $this->assertSame('', $m->renderStyles());
        $this->assertNotSame('', $m->renderScripts());
        $this->assertSame('', $m->renderScripts());
    }

    public function testRenderAssetsIsBoth(): void
    {
        $m = $this->module();
        $all = $m->renderAssets();
        $this->assertStringContainsString('<link', $all);
        $this->assertStringContainsString('<script', $all);
        $this->assertSame('', $m->renderAssets());
    }

    // ------------------------------------------------------------------ insertion into the page

    public function testAssetsGoIntoHeadAndBeforeTheEndOfBody(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $e = $this->event($this->page(), self::HTML);
        $m->hookInjectAssets($e);
        $html = $e->return;
        $this->assertLessThan(strpos($html, '</head>'), strpos($html, 'slider.css'));
        $this->assertGreaterThan(strpos($html, '<title>'), strpos($html, 'slider.css'));
        $this->assertLessThan(strpos($html, '</body>'), strpos($html, 'slider-init.js'));
        $this->assertGreaterThan(strpos($html, '<p>Hi</p>'), strpos($html, 'slider-init.js'));
        $this->assertSame(1, substr_count($html, 'slider-init.js'));
        $this->assertSame(1, substr_count($html, 'swiper-bundle.min.css'));
    }

    public function testNothingHappensWithoutASlider(): void
    {
        $e = $this->event($this->page(), self::HTML);
        $this->module()->hookInjectAssets($e);
        $this->assertSame(self::HTML, $e->return);
    }

    public function testNothingHappensWhenAutomaticAssetsAreOff(): void
    {
        $m = $this->module(['autoAssets' => 0]);
        $m->assetsRequested();
        $e = $this->event($this->page(), self::HTML);
        $m->hookInjectAssets($e);
        $this->assertSame(self::HTML, $e->return);
    }

    public function testTheAdminIsLeftAlone(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $e = $this->event($this->page('admin'), self::HTML);
        $m->hookInjectAssets($e);
        $this->assertSame(self::HTML, $e->return);
    }

    public function testPartialHtmlIsLeftAlone(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $e = $this->event($this->page(), '<div>just a snippet</div>');
        $m->hookInjectAssets($e);
        $this->assertSame('<div>just a snippet</div>', $e->return);
    }

    public function testNonTextResultsAreLeftAlone(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $e = $this->event($this->page(), ['not' => 'html']);
        $m->hookInjectAssets($e);
        $this->assertSame(['not' => 'html'], $e->return);
    }

    public function testDocumentWithOnlyABodyGetsOnlyTheScripts(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $e = $this->event($this->page(), '<html><body>Hi</body></html>');
        $m->hookInjectAssets($e);
        $this->assertStringContainsString('slider-init.js', $e->return);
        $this->assertStringNotContainsString('slider.css', $e->return);
    }

    public function testDocumentWithOnlyAHeadGetsOnlyTheStyles(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $e = $this->event($this->page(), '<html><head></head>Hi</html>');
        $m->hookInjectAssets($e);
        $this->assertStringContainsString('slider.css', $e->return);
        $this->assertStringNotContainsString('slider-init.js', $e->return);
    }

    public function testTagsInCapitalLettersAreFound(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $e = $this->event($this->page(), '<HTML><HEAD></HEAD><BODY>Hi</BODY></HTML>');
        $m->hookInjectAssets($e);
        $this->assertStringContainsString('slider.css', $e->return);
        $this->assertStringContainsString('slider-init.js', $e->return);
    }

    public function testASecondPageOfTheSameRequestGetsNoSecondCopy(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $first = $this->event($this->page(), self::HTML);
        $m->hookInjectAssets($first);
        $second = $this->event($this->page(), self::HTML);
        $m->hookInjectAssets($second);
        $this->assertSame(self::HTML, $second->return);
    }

    public function testTheLastBodyTagCountsWhenTheTextContainsOne(): void
    {
        $m = $this->module();
        $m->assetsRequested();
        $html = '<html><head></head><body><pre>&lt;/body&gt; and </body> in a script</pre></body></html>';
        $e = $this->event($this->page(), $html);
        $m->hookInjectAssets($e);
        $this->assertSame(strlen($e->return) - strlen('</body></html>'), strripos($e->return, '</body>'));
        $this->assertLessThan(strripos($e->return, '</body>'), strpos($e->return, 'slider-init.js'));
        $this->assertGreaterThan(strpos($e->return, 'in a script'), strpos($e->return, 'slider-init.js'));
    }

    // ------------------------------------------------------------------ "Save + keep slider open"

    private function submitEvent(?object $page, $actions): HookEvent
    {
        $editor = new class($page) {
            public function __construct(private ?object $page) {}
            public function getPage() { return $this->page; }
        };
        $e = new HookEvent();
        $e->object = $editor;
        $e->return = $actions;
        return $e;
    }

    private function pageWithFields(array $types, int $id = 1234): object
    {
        $fields = array_map(fn($t) => (object) ['type' => $t], $types);
        return (object) ['id' => $id, 'fieldgroup' => new \ArrayObject($fields)];
    }

    public function testSliderPagesGetTheExtraSaveAction(): void
    {
        $actions = ['save' => ['value' => 'save', 'icon' => 'save', 'label' => 'Save'], 'exit' => ['value' => 'exit', 'icon' => 'x', 'label' => 'Save + Exit']];
        $e = $this->submitEvent($this->pageWithFields([new \stdClass(), new FieldtypeSwiperSlider()]), $actions);
        $this->module()->hookSubmitActions($e);
        $this->assertSame(['save', 'exit', 'swiper_stay'], array_keys($e->return));
        $this->assertSame(['value' => 'swiper_stay', 'icon' => 'sliders', 'label' => 'Save + keep slider open'], $e->return['swiper_stay']);
    }

    public function testActionsInTheSimpleFormatGetATextEntry(): void
    {
        $e = $this->submitEvent($this->pageWithFields([new FieldtypeSwiperSlider()]), ['save' => 'Save']);
        $this->module()->hookSubmitActions($e);
        $this->assertSame('Save + keep slider open', $e->return['swiper_stay']);
    }

    public function testPagesWithoutASliderFieldAreLeftAlone(): void
    {
        $actions = ['save' => ['value' => 'save', 'icon' => 'save', 'label' => 'Save']];
        $e = $this->submitEvent($this->pageWithFields([new \stdClass()]), $actions);
        $this->module()->hookSubmitActions($e);
        $this->assertSame($actions, $e->return);
    }

    public function testNewAndMissingPagesAreLeftAlone(): void
    {
        $actions = ['save' => ['value' => 'save']];
        $new = $this->submitEvent($this->pageWithFields([new FieldtypeSwiperSlider()], 0), $actions);
        $this->module()->hookSubmitActions($new);
        $this->assertSame($actions, $new->return);
        $none = $this->submitEvent(null, $actions);
        $this->module()->hookSubmitActions($none);
        $this->assertSame($actions, $none->return);
    }

    public function testNoActionListNoChange(): void
    {
        $e = $this->submitEvent($this->pageWithFields([new FieldtypeSwiperSlider()]), 'not a list');
        $this->module()->hookSubmitActions($e);
        $this->assertSame('not a list', $e->return);
    }
}
