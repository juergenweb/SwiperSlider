<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * What a visitor gets: the rendered slider markup and a whole page with the injected assets,
 * made with a real ProcessWire (see bootstrap.php for the setup).
 */
final class WebsiteOutputTest extends TestCase
{
    use SeedsSlider;

    private \ProcessWire\Template $template;
    private \ProcessWire\Page $page;

    protected function setUp(): void
    {
        $this->template = $this->createSliderTemplate();
        $this->page = $this->createSliderPage($this->template);
    }

    protected function tearDown(): void
    {
        $this->removeSeeds();
    }

    /** Adds slides (each with its own image) and returns the page fresh from the database */
    private function saveSlides(array $slides): \ProcessWire\Page
    {
        $field = $this->fieldName;
        foreach ($slides as $unused) $this->page->$field->add($this->makeImage(1600, 800));
        $this->page->save($field);
        $i = 0;
        foreach ($this->page->$field as $slide) {
            foreach ($slides[$i++] as $key => $value) $slide->filedata($key, $value);
        }
        $this->page->save($field);
        return $this->reloadPage($this->page);
    }

    /** The module remembers per request that assets were already written: start clean */
    private function resetAssetFlags(): \ProcessWire\Module
    {
        $module = $this->api('modules')->get('SwiperSlider');
        $r = new \ReflectionObject($module);
        foreach (['printed' => ['css' => false, 'js' => false], 'requested' => false] as $name => $value) {
            if (!$r->hasProperty($name)) continue;
            $p = $r->getProperty($name);
            $p->setAccessible(true);
            $p->setValue($module, $value);
        }
        return $module;
    }

    public function testEverySlideIsInTheMarkupAndTheConfigIsValidJson(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlides([['blk1' => '<p>First slide</p>'], ['blk1' => '<p>Second slide</p>']]);

        $html = $page->$field->render();
        $this->assertSame(2, preg_match_all('/<div class="swiper-slide"/', $html));
        $this->assertStringContainsString('First slide', $html);
        $this->assertStringContainsString('Second slide', $html);
        $this->assertLessThan(strpos($html, 'Second slide'), strpos($html, 'First slide'), 'slides keep their order');
        $this->assertStringContainsString('aria-roledescription="carousel"', $html);

        $this->assertSame(1, preg_match('/data-swiper-config="([^"]*)"/', $html, $m));
        $config = json_decode(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), true);
        $this->assertIsArray($config, 'data-swiper-config is JSON');
        // with two slides the navigation can be used
        $this->assertStringContainsString('swiper-button-next', $html);
    }

    public function testASingleSlideHasNoNavigation(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlides([['blk1' => '<p>Only one</p>']]);

        $html = $page->$field->render();
        $this->assertStringContainsString('Only one', $html);
        $this->assertStringNotContainsString('swiper-button-next', $html);
        $this->assertStringNotContainsString('swiper-pagination', $html);
    }

    public function testSeveralSlidersOnOnePageGetDifferentIds(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlides([['blk1' => '<p>A</p>']]);

        $ids = [];
        foreach ([1, 2] as $unused) {
            $this->assertSame(1, preg_match('/<section id="([^"]+)"/', $page->$field->render(), $m));
            $ids[] = $m[1];
        }
        $this->assertNotSame($ids[0], $ids[1]);

        $this->assertStringContainsString('<section id="my-slider"', $page->$field->render(['id' => 'my-slider']));
    }

    public function testTheBackgroundImageIsDeliveredInSeveralSizes(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlides([['blk1' => '<p>x</p>']]);

        $html = $page->$field->render();
        $this->assertStringContainsString('<picture class="swiper-slide__picture', $html);
        $this->assertMatchesRegularExpression('/srcset="[^"]* \d+w, [^"]* \d+w/', $html, 'several widths');
        // the original of 1600 px is not the only file
        $this->assertGreaterThan(1, preg_match_all('/\d+w/', $html));
    }

    public function testTheLayerOrderSetInTheAdminDecidesTheZIndex(): void
    {
        $field = $this->fieldName;
        $layout = ['blk1' => ['x' => 5, 'y' => 5, 'w' => 40], 'blk2' => ['x' => 5, 'y' => 40, 'w' => 40]];
        $page = $this->saveSlides([[
            'blk1' => '<p>Back text</p>',
            'blk2' => '<p>Front text</p>',
            'layout' => $layout,
            'zOrder' => ['blk2', 'blk1'], // blk2 is at the back
        ]]);

        $html = $page->$field->render();
        $this->assertSame(1, preg_match('/swiper-slide__content--blk1[^"]*" style="[^"]*z-index:(\d+)/', $html, $a));
        $this->assertSame(1, preg_match('/swiper-slide__content--blk2[^"]*" style="[^"]*z-index:(\d+)/', $html, $b));
        $this->assertLessThan((int) $a[1], (int) $b[1], 'blk2 lies below blk1');
    }

    public function testWithoutASavedLayerOrderThereIsNoZIndex(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlides([[
            'blk1' => '<p>One</p>',
            'layout' => ['blk1' => ['x' => 5, 'y' => 5, 'w' => 40]],
        ]]);
        $this->assertStringNotContainsString('z-index:', $page->$field->render());
    }

    /**
     * Renders a page without the prepend/append files of the site (_init.php, _main.php ...): they belong to the website, may declare
     * functions and break when they are loaded a second time in the same process.
     */
    private function renderPage($page): string
    {
        $config = $this->api('config');
        $prepend = $config->prependTemplateFile;
        $append = $config->appendTemplateFile;
        $config->prependTemplateFile = '';
        $config->appendTemplateFile = '';
        try {
            return (string) $page->render();
        } finally {
            $config->prependTemplateFile = $prepend;
            $config->appendTemplateFile = $append;
        }
    }

    public function testAWholePageGetsTheStylesInTheHeadAndTheScriptsBeforeTheEnd(): void
    {
        $field = $this->fieldName;
        $page = $this->saveSlides([['blk1' => '<p>Whole page</p>']]);

        // a template file that only prints the slider
        $file = $this->api('config')->paths->templates . $this->template->name . '.php';
        file_put_contents($file, '<!doctype html><html><head><title>t</title></head><body><?= $page->' . $field . '->render() ?></body></html>');
        $this->tempFiles[] = $file;

        $module = $this->resetAssetFlags();
        $out = $this->renderPage($page);

        $this->assertStringContainsString('Whole page', $out);
        $head = strpos($out, '</head>');
        $body = strripos($out, '</body>');
        $css = strpos($out, 'swiper-bundle.min.css');
        $js = strpos($out, 'swiper-bundle.min.js');
        $init = strpos($out, 'slider-init.js');
        $this->assertNotFalse($css);
        $this->assertLessThan($head, $css, 'styles in the head');
        $this->assertNotFalse($js);
        $this->assertGreaterThan(strpos($out, 'Whole page'), $js, 'scripts after the slider');
        $this->assertLessThan($body, $js);
        $this->assertLessThan($init, $js, 'Swiper before the init script');
        $this->assertSame(1, substr_count($out, 'slider-init.js'), 'written once');
        unset($module);
    }

    public function testAPageWithoutASliderStaysUntouched(): void
    {
        $this->resetAssetFlags();
        $file = $this->api('config')->paths->templates . $this->template->name . '.php';
        file_put_contents($file, '<!doctype html><html><head></head><body>No slider here</body></html>');
        $this->tempFiles[] = $file;

        $out = $this->renderPage($this->page);
        $this->assertStringContainsString('No slider here', $out);
        $this->assertStringNotContainsString('swiper-bundle', $out);
        $this->assertStringNotContainsString('slider-init.js', $out);
    }
}
