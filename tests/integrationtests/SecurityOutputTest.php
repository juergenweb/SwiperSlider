<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Hostile data in the slide, rendered by the real module.
 *
 * The admin form cleans everything on save. This test skips the form: the data is written through the API (like an import
 * or an older version of the module could have done) and the website output must still be harmless, because the module
 * cleans again when it renders.
 */
final class SecurityOutputTest extends TestCase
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

    /** Slides with the given raw data, rendered as the website shows them */
    private function render(array $slides, array $options = []): string
    {
        $field = $this->fieldName;
        foreach ($slides as $unused) $this->page->$field->add($this->makeImage(1200, 600));
        $this->page->save($field);
        $i = 0;
        foreach ($this->page->$field as $slide) {
            foreach ($slides[$i++] as $key => $value) $slide->filedata($key, $value);
        }
        $this->page->save($field);
        $page = $this->reloadPage($this->page);
        return (string) $page->$field->render($options);
    }

    /** @return string[] problems in the output */
    private function problems(string $html): array
    {
        $found = [];
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($doc->getElementsByTagName('*') as $el) {
            $tag = strtolower($el->nodeName);
            if (in_array($tag, ['script', 'iframe', 'object', 'embed', 'form', 'input', 'meta', 'link', 'base', 'evil'], true)) $found[] = "tag <$tag>";
            // the module writes a <style> itself (image ratio): it may hold nothing but its own rules
            if ($tag === 'style' && !preg_match('/^(\.swiper-ar-\d+ \.swiper-slide__image\{[^<>{}]*\}|@media \(max-width:\d+px\)\{\.swiper-ar-\d+ \.swiper-slide__image\{[^<>{}]*\}\})+$/', trim($el->textContent))) $found[] = 'style: ' . $el->textContent;
            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->nodeName);
                $value = (string) $attr->nodeValue;
                $plain = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $value));
                if (strpos($name, 'on') === 0) $found[] = "$tag attribute $name";
                if ($name === 'injected' || $name === 'data-evil') $found[] = "$tag attribute $name";
                if (in_array($name, ['href', 'src', 'srcset', 'action', 'formaction', 'xlink:href'], true) && preg_match('/(^|,)(javascript|vbscript|data):/', $plain)) $found[] = "$tag $name=$value";
                if ($name === 'style' && preg_match('/expression\(|@import|javascript:|behavior:|<|url\(\s*[\'"]?\s*(javascript|vbscript|data):/i', $value)) $found[] = "$tag style=$value";
                if ($name === 'class' && preg_match('/["\'<>=]/', $value)) $found[] = "$tag class=$value";
                if ($tag === 'a' && $name === 'target' && $value === '_blank' && $el->getAttribute('rel') === '') $found[] = 'link without rel';
            }
        }
        if (stripos($html, '<script') !== false) $found[] = '<script in the output';
        return $found;
    }

    public function testHostileTextBlocks(): void
    {
        $html = $this->render([[
            'blk1' => '<p onclick="alert(1)">One<script>alert(1)</script><img src=x onerror=alert(1)></p>',
            'blk2' => '<a href="javascript:alert(1)" onmouseover="alert(2)" injected="1">link</a><iframe src="//evil.example"></iframe><svg onload=alert(1)>',
        ]]);
        $this->assertStringContainsString('One', $html);
        $this->assertSame([], $this->problems($html), $html);
    }

    public function testHostileButtons(): void
    {
        $html = $this->render([[
            'blk1' => '<p>Text</p>',
            'buttons' => [
                ['label' => '<script>alert(1)</script>Go "><img src=x onerror=alert(1)>', 'url' => 'javascript:alert(1)'],
                ['label' => 'Second', 'url' => "https://example.com/\"onmouseover=\"alert(1)", 'target' => '_blank', 'class' => 'btn" onclick="alert(1)', 'icon' => '"><script>alert(1)</script>'],
                ['label' => 'Third', 'url' => '/ok', 'target' => '" onclick="x', 'ff' => 'x;} body{display:none} a{', 'bg' => 'red;}</style><script>alert(1)</script>'],
                ['label' => 'Fourth', 'url' => " \tjava\nscript:alert(1)"],
            ],
        ]]);
        $this->assertSame([], $this->problems($html), $html);
        $this->assertStringNotContainsString('javascript:', strtolower(preg_replace('/\s+/', '', $html)));
        $this->assertStringContainsString('Second', $html);
        $this->assertStringNotContainsString('>Fourth<', $html, 'a button without a valid link is not shown');
    }

    public function testHostileLayoutAndStyleValues(): void
    {
        $html = $this->render([[
            'blk1' => '<p>Text</p>',
            'layout' => ['blk1' => ['x' => '1;} body{display:none} a{', 'y' => 'url(javascript:alert(1))', 'w' => 'expression(alert(1))']],
            'align' => ['blk1' => '" onclick="alert(1)'],
            'overlay' => '1;} body{display:none}',
            'fontScale' => ['blk1' => 'url(//evil.example)'],
        ]]);
        $this->assertSame([], $this->problems($html), $html);
    }

    public function testHostileOptionsOfTheRenderer(): void
    {
        $html = $this->render([['blk1' => '<p>Text</p>']], [
            'id' => 'x" onclick="alert(1)',
            'class' => 'a" onmouseover="alert(1)',
            'label' => '"><script>alert(1)</script>',
        ]);
        $this->assertSame([], $this->problems($html), $html);
    }
}
