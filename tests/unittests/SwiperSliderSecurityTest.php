<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderButton;
use ProcessWire\SwiperSliderIcons;
use ProcessWire\SwiperSliderSanitizer;

/**
 * Attacks on what editors can type into the slider (rich text, links, classes, colors, fonts): whatever comes in,
 * the cleaned result may only contain what the module itself writes. Based on the well known XSS filter evasion
 * lists (OWASP) and on mutation XSS (HTML that changes meaning when it is parsed again).
 */
final class SwiperSliderSecurityTest extends TestCase
{
    /** Tags the cleaned rich text may contain (the allowlist of the sanitizer) */
    private const TAGS = ['p', 'br', 'strong', 'em', 'b', 'i', 'u', 's', 'strike', 'sub', 'sup', 'span', 'ul', 'ol', 'li', 'a'];

    /**
     * The HTML a browser would build from the cleaned text: checks every element and attribute.
     * @return string[] problems found
     */
    private function problems(string $html): array
    {
        $found = [];
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="utf-8" ?><div id="root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach ($doc->getElementsByTagName('*') as $el) {
            $tag = strtolower($el->nodeName);
            if (in_array($tag, ['html', 'body'], true) || ($tag === 'div' && $el->getAttribute('id') === 'root')) continue; // made by the parser
            if (!in_array($tag, self::TAGS, true)) $found[] = "tag <$tag>";
            foreach ($el->attributes as $attr) {
                $name = strtolower($attr->nodeName);
                $value = (string) $attr->nodeValue;
                $plain = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', $value));
                if (strpos($name, 'on') === 0) $found[] = "attribute $name";
                if (!in_array($name, ['href', 'title', 'target', 'rel', 'class', 'style'], true)) $found[] = "attribute $name";
                if (preg_match('/^(javascript|vbscript|data|file|blob):/', $plain)) $found[] = "$name=$value";
                if ($name === 'style' && preg_match('/url\(|expression|@import|javascript|behavior|binding|[<>{}\\\\]/i', $value)) $found[] = "style=$value";
                if ($name === 'class' && !preg_match('/^[A-Za-z0-9_ -]*$/', $value)) $found[] = "class=$value";
                if ($name === 'target' && $value !== '_blank') $found[] = "target=$value";
            }
            if ($tag === 'a' && $el->getAttribute('target') === '_blank' && $el->getAttribute('rel') !== 'noopener noreferrer') $found[] = 'link without rel';
        }
        // nothing may be left that a second parse would turn into markup: the text must not contain tags either
        if (preg_match('/<\s*(script|img|iframe|svg|style|object|embed|link|meta|form|input|body|math)\b/i', $html)) $found[] = 'tag name in the output';
        return $found;
    }

    public static function htmlAttacks(): array
    {
        $attacks = [
            'script' => '<script>alert(1)</script>',
            'script upper case with source' => '<SCRIPT SRC=//evil.example/a.js></SCRIPT>',
            'script split' => '<<script>script>alert(1)<</script>/script>',
            'script in a paragraph' => '<p>Hi<script>alert(1)</script></p>',
            'img onerror' => '<img src=x onerror=alert(1)>',
            'img onerror quotes' => '<img src="x" onerror="alert(String.fromCharCode(88,83,83))">',
            'img without space' => '<img/src=x/onerror=alert(1)>',
            'svg onload' => '<svg onload=alert(1)>',
            'svg with script' => '<svg><script>alert(1)</script></svg>',
            'svg animate' => '<svg><animate onbegin=alert(1) attributeName=x dur=1s>',
            'body onload' => '<body onload=alert(1)>',
            'iframe javascript' => '<iframe src="javascript:alert(1)"></iframe>',
            'iframe srcdoc' => '<iframe srcdoc="<script>alert(1)</script>"></iframe>',
            'object' => '<object data="javascript:alert(1)"></object>',
            'embed' => '<embed src="javascript:alert(1)">',
            'form action' => '<form action="javascript:alert(1)"><input type=submit></form>',
            'button formaction' => '<form><button formaction="javascript:alert(1)">x</button></form>',
            'input autofocus' => '<input autofocus onfocus=alert(1)>',
            'textarea' => '<textarea autofocus onfocus=alert(1)></textarea>',
            'select' => '<select onfocus=alert(1) autofocus><option>x</option></select>',
            'meta refresh' => '<meta http-equiv="refresh" content="0;url=javascript:alert(1)">',
            'link stylesheet' => '<link rel=stylesheet href="//evil.example/x.css">',
            'style import' => '<style>@import "//evil.example/x.css";</style>',
            'style expression' => '<style>p{background:url(javascript:alert(1))}</style><p>x</p>',
            'base' => '<base href="//evil.example/">',
            'math' => '<math><mi xlink:href="javascript:alert(1)">x</mi></math>',
            'template' => '<template><script>alert(1)</script></template>',
            'noscript breakout' => '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
            'comment breakout' => '<!--<img src="--><img src=x onerror=alert(1)//">',
            'cdata' => '<![CDATA[<script>alert(1)</script>]]>',
            'processing instruction' => '<?php echo 1; ?><?xml-stylesheet href="javascript:alert(1)"?>',
            'null byte tag' => "<scr\0ipt>alert(1)</scr\0ipt>",
            'null byte attribute' => "<p on\0click=alert(1)>x</p>",
            'utf-7' => '+ADw-script+AD4-alert(1)+ADw-/script+AD4-',
            'mutation svg style' => '<svg></p><style><a id="</style><img src=1 onerror=alert(1)>">',
            'mutation math' => '<math><mtext><table><mglyph><style><!--</style><img title="--&gt;&lt;img src=1 onerror=alert(1)&gt;">',
            'mutation form' => '<form><math><mtext></form><form><mglyph><style></math><img src onerror=alert(1)>',
            'mutation listing' => '<listing>&lt;img src=x onerror=alert(1)&gt;</listing>',
            'mutation noembed' => '<noembed><a href="</noembed><img src=x onerror=alert(1)>">',
            'paragraph event' => '<p onclick="alert(1)" onmouseover="alert(2)">Text</p>',
            'span event' => '<span onmouseover=alert(1) class="swiper-uppercase">x</span>',
            'unquoted event' => '<p/onclick=alert(1)>x',
            'li event' => '<ul><li onclick=alert(1)>x</li></ul>',
            'heading event' => '<h1 onclick=alert(1)>x</h1>',
            'div event' => '<div onclick=alert(1)>x</div>',
            'link javascript' => '<a href="javascript:alert(1)">x</a>',
            'link javascript upper case' => '<a href="JaVaScRiPt:alert(1)">x</a>',
            'link javascript tab' => "<a href=\"java\tscript:alert(1)\">x</a>",
            'link javascript newline' => "<a href=\"java\nscript:alert(1)\">x</a>",
            'link javascript entity tab' => '<a href="java&#x09;script:alert(1)">x</a>',
            'link javascript entity letter' => '<a href="&#106;avascript:alert(1)">x</a>',
            'link javascript entity all' => '<a href="&#x6A;&#x61;&#x76;&#x61;&#x73;&#x63;&#x72;&#x69;&#x70;&#x74;&#x3A;alert(1)">x</a>',
            'link javascript entity without semicolon' => '<a href="&#0000106avascript:alert(1)">x</a>',
            'link javascript leading space' => '<a href="   javascript:alert(1)">x</a>',
            'link javascript control char' => "<a href=\"\x01javascript:alert(1)\">x</a>",
            'link vbscript' => '<a href="vbscript:msgbox(1)">x</a>',
            'link data' => '<a href="data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==">x</a>',
            'link data upper case' => '<a href="DATA:text/html,<script>alert(1)</script>">x</a>',
            'link file' => '<a href="file:///etc/passwd">x</a>',
            'link blob' => '<a href="blob:https://example.com/x">x</a>',
            'link ftp' => '<a href="ftp://example.com/x">x</a>',
            'link event' => '<a href="/x" onclick="alert(1)" onmouseover="alert(2)">x</a>',
            'link target top' => '<a href="/x" target="_top">x</a>',
            'link target blank without rel' => '<a href="/x" target="_blank">x</a>',
            'link target blank with opener' => '<a href="/x" target="_blank" rel="opener">x</a>',
            'link title breakout' => '<a href="/x" title="&quot; onmouseover=&quot;alert(1)">x</a>',
            'link ping' => '<a href="/x" ping="//evil.example/track">x</a>',
            'link download' => '<a href="/x" download="x.exe">x</a>',
            'style url' => '<p style="background:url(javascript:alert(1))">x</p>',
            'style expression' => '<span style="width:expression(alert(1))">x</span>',
            'style import' => '<span style="@import \'//evil.example/x.css\'">x</span>',
            'style fixed overlay' => '<div style="position:fixed;top:0;left:0;width:100%;height:100%;z-index:99999">x</div>',
            'style font-size expression' => '<span style="font-size:expression(alert(1))">x</span>',
            'style font-family breakout' => '<span style="font-family:x;} body{display:none} p{">x</span>',
            'style font-family url' => '<span style="font-family:url(//evil.example/f.woff)">x</span>',
            'style color url' => '<span style="color:url(//evil.example/x)">x</span>',
            'style background image' => '<span style="background-image:url(//evil.example/x.png)">x</span>',
            'style variable' => '<span style="--sw-ls:1;--evil:url(//evil.example/x)">x</span>',
            'style line height breakout' => '<p style="--sw-lh:1;} body{display:none}">x</p>',
            'class breakout' => '<span class="swiper-uppercase&quot; onmouseover=&quot;alert(1)">x</span>',
            'class unknown' => '<p class="admin-only hidden evil">x</p>',
            'id and name' => '<p id="swiper-root" name="x" data-evil="1">x</p>',
            'data attribute' => '<p data-swiper-lh="loose&quot; onclick=&quot;alert(1)">x</p>',
            'nested tables' => '<table><tr><td onclick=alert(1)>x</td></tr></table>',
            'unclosed tags' => '<p><b><i><a href="javascript:alert(1)">x',
            'very deep nesting' => str_repeat('<span>', 400) . 'x' . str_repeat('</span>', 400),
            'entity text' => '&lt;script&gt;alert(1)&lt;/script&gt;',
            'double encoded' => '&amp;lt;script&amp;gt;alert(1)&amp;lt;/script&amp;gt;',
            'broken utf-8' => "<p>\xC0\xAF<script>alert(1)</script>\xFF</p>",
            'long attribute' => '<a href="/x" title="' . str_repeat('A', 100000) . '">x</a>',
        ];
        $out = [];
        foreach ($attacks as $name => $html) $out[$name] = [$html];
        return $out;
    }

    #[DataProvider('htmlAttacks')]
    public function testCleanedTextHoldsNothingDangerous(string $html): void
    {
        $clean = SwiperSliderSanitizer::cleanHtml($html);
        $this->assertSame([], $this->problems($clean), "input: $html\noutput: $clean");
        // cleaning again changes nothing (what is stored stays what it is); a result without text is saved as empty anyway
        if (trim(strip_tags($clean)) !== '') $this->assertSame($clean, SwiperSliderSanitizer::cleanHtml($clean), "not stable:\n$clean");
    }

    public function testScriptContentIsRemovedWithTheTag(): void
    {
        $this->assertSame('<p>Hi</p>', SwiperSliderSanitizer::cleanHtml('<p>Hi<script>alert(1)</script></p>'));
        $this->assertStringNotContainsString('alert', SwiperSliderSanitizer::cleanHtml('<style>p{x:alert(1)}</style><p>ok</p>'));
    }

    public function testEscapedMarkupStaysText(): void
    {
        $clean = SwiperSliderSanitizer::cleanHtml('<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>');
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringContainsString('&lt;script&gt;', $clean);
    }

    public function testNormalTextIsKept(): void
    {
        $in = '<p class="swiper-align-center">Hello <strong>world</strong>, <em>this</em> is <a href="https://example.com/a?b=1&amp;c=2" target="_blank">a link</a>.</p>';
        $clean = SwiperSliderSanitizer::cleanHtml($in);
        $this->assertStringContainsString('<strong>world</strong>', $clean);
        $this->assertStringContainsString('href="https://example.com/a?b=1&amp;c=2"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringContainsString('swiper-align-center', $clean);
        $this->assertSame([], $this->problems($clean));
    }

    public function testFontAndColorOfASpanAreChecked(): void
    {
        $clean = SwiperSliderSanitizer::cleanHtml('<span style="font-family:Open Sans, sans-serif;font-size:18px;color:#F00;background-color:rgb(1,2,3)">x</span>');
        $this->assertStringContainsString('font-family:Open Sans, sans-serif', $clean);
        $this->assertStringContainsString('font-size:18px', $clean);
        $this->assertStringContainsString('color:#ff0000', $clean);
        $this->assertStringContainsString('background-color:#010203', $clean);
    }

    public static function dangerousUrls(): array
    {
        $urls = [
            'javascript:alert(1)', 'JAVASCRIPT:alert(1)', ' javascript:alert(1)', "\tjavascript:alert(1)", "java\tscript:alert(1)",
            "java\nscript:alert(1)", "java\rscript:alert(1)", "jav\x00ascript:alert(1)", "\x01\x02javascript:alert(1)", "\x0bjavascript:alert(1)",
            "javascript\x00:alert(1)", 'javascript :alert(1)', 'vbscript:msgbox(1)', 'data:text/html,<script>alert(1)</script>',
            'DATA:text/html;base64,PHNjcmlwdD4=', 'file:///etc/passwd', 'blob:https://example.com/uuid', 'ftp://example.com/x',
            'chrome://settings', 'view-source:https://example.com', 'about:blank', 'intent://x#Intent;scheme=http;end', 'ms-msdt:/id',
            'javascript:', 'x-javascript:alert(1)', "\xEF\xBB\xBFjavascript:alert(1)",
        ];
        $out = [];
        foreach ($urls as $i => $url) $out[$i . ' ' . substr(json_encode($url), 0, 40)] = [$url];
        return $out;
    }

    #[DataProvider('dangerousUrls')]
    public function testDangerousUrlsAreRefused(string $url): void
    {
        $clean = SwiperSliderSanitizer::cleanUrl($url);
        $this->assertIsString($clean);
        // A leading byte order mark or other bytes a browser does not skip make a relative URL: harmless, but never a script
        if ($clean !== '') {
            $this->assertDoesNotMatchRegularExpression('/^[\x00-\x20]*(javascript|vbscript|data|file|blob|view-source|chrome):/i', $clean);
            $this->assertDoesNotMatchRegularExpression('/^[\x00-\x20]*j[\x00-\x20]*a[\x00-\x20]*v[\x00-\x20]*a[\x00-\x20]*s[\x00-\x20]*c[\x00-\x20]*r[\x00-\x20]*i[\x00-\x20]*p[\x00-\x20]*t[\x00-\x20]*:/i', $clean);
        }
    }

    public static function harmlessUrls(): array
    {
        return [
            ['https://example.com/a?b=1&c=2#x'], ['http://example.com'], ['/relative/path'], ['relative/path'], ['../up'], ['?query=1'], ['#anchor'],
            ['//cdn.example.com/x'], ['mailto:a@example.com'], ['tel:+4312345'], ['HTTPS://EXAMPLE.COM'],
            ['/javascript/tutorial.html'], ['javascript-tutorial.html'], ['/data:x'], ['page.html?next=javascript:alert(1)'],
        ];
    }

    #[DataProvider('harmlessUrls')]
    public function testHarmlessUrlsPass(string $url): void
    {
        $this->assertSame($url, SwiperSliderSanitizer::cleanUrl($url));
    }

    /** The URL ends up in href="..." after being escaped: what the browser reads back must be the cleaned URL, nothing more */
    public function testEscapedUrlCannotBecomeAScriptAgain(): void
    {
        foreach (['javascript&colon;alert(1)', 'java&#115;cript:alert(1)', '&#106;avascript:alert(1)', 'jav&Tab;ascript:alert(1)', '/x" onmouseover="alert(1)', "/x'><script>alert(1)</script>"] as $url) {
            $clean = SwiperSliderSanitizer::cleanUrl($url);
            $attribute = htmlspecialchars($clean, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); // like Sanitizer::entities()
            $this->assertStringNotContainsString('"', $attribute, $url);
            $this->assertStringNotContainsString('<', $attribute, $url);
            // what the browser decodes from the attribute
            $this->assertSame($clean, html_entity_decode($attribute, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $url);
            $this->assertDoesNotMatchRegularExpression('/^javascript:/i', preg_replace('/[\x00-\x20]+/', '', $clean), $url);
        }
    }

    public function testButtonWithADangerousLinkHasNoLink(): void
    {
        foreach (['javascript:alert(1)', ' JaVaScRiPt:alert(1)', "java\tscript:alert(1)", 'data:text/html,x', 'vbscript:x'] as $url) {
            $button = new SwiperSliderButton(['label' => 'Go', 'url' => $url]);
            $this->assertSame('', $button->href, $url);
            $this->assertFalse($button->isValid(), 'a button without a link is not shown: ' . $url);
        }
    }

    public function testButtonOpeningANewWindowGetsNoOpener(): void
    {
        $button = new SwiperSliderButton(['label' => 'Go', 'url' => 'https://example.com', 'target' => '_blank']);
        $this->assertSame('_blank', $button->target);
        $this->assertSame('noopener noreferrer', $button->rel);
        foreach (['_top', '_parent', 'evil', '_BLANK', '" onclick="x'] as $target) {
            $b = new SwiperSliderButton(['label' => 'Go', 'url' => 'https://example.com', 'target' => $target]);
            $this->assertSame('_self', $b->target, $target);
        }
    }

    public function testButtonClassesCannotBreakOutOfTheAttribute(): void
    {
        foreach (['btn" onclick="alert(1)', "btn' onmouseover='x", 'btn><script>alert(1)</script>', 'a;b{c:d}', 'url(x)', '<b>'] as $class) {
            $clean = SwiperSliderButton::cleanClasses($class);
            $this->assertDoesNotMatchRegularExpression('/["\'<>=]/', $clean, $class);
        }
    }

    public function testButtonStyleCannotCarryCode(): void
    {
        $button = new SwiperSliderButton([
            'label' => 'Go', 'url' => '/x',
            'bg' => 'red;}</style><script>alert(1)</script>', 'color' => 'url(//evil.example/x)', 'ff' => 'x;} body{display:none} a{',
            'br' => 'expression(alert(1))', 'padX' => '1px;position:fixed', 'sh' => '0 0 0 url(x)',
        ]);
        $style = (string) $button->styleVars;
        $this->assertDoesNotMatchRegularExpression('/<|>|url\(|expression|javascript|@import|[{}]/i', $style, $style);
    }

    public function testIconNamesAreChecked(): void
    {
        foreach (['"><script>alert(1)</script>', '../../etc/passwd', 'a b', "x\0y", 'x" onload="y', '<svg onload=alert(1)>'] as $name) {
            $clean = SwiperSliderIcons::clean($name);
            $this->assertDoesNotMatchRegularExpression('/[^A-Za-z0-9_:-]/', $clean, $name);
        }
        $this->assertSame('', SwiperSliderIcons::svg('../../etc/passwd'));
    }

    public function testColorsCannotCarryCode(): void
    {
        foreach (['red;}</style>', 'url(//evil.example/x)', 'expression(alert(1))', '#fff;background:url(x)', 'rgb(1,2,3);x', 'javascript:x', '#ggg', 'rgb(999,0,0)', 'var(--x)', 'calc(1+1)'] as $value) {
            $this->assertSame('', SwiperSliderSanitizer::normalizeColor($value), $value);
        }
    }
}
