<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderFonts;

/**
 * Custom fonts: file names to font entries, the search of the site, settings values, @font-face rules.
 * Runs on real (temporary) folders; the site is a folder with /site/templates and /site/assets.
 */
final class SwiperSliderFontsTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = rtrim(str_replace('\\', '/', (string) realpath(sys_get_temp_dir())), '/') . '/swfonts' . uniqid() . '/';
        mkdir($this->root . 'site/templates', 0777, true);
        mkdir($this->root . 'site/assets', 0777, true);
        $this->setSite('/');
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['swiper_test_fuel']);
        $this->removeDir($this->root);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }

    private function setSite(string $urlRoot): void
    {
        $cache = new class {
            public array $data = [];
            public function save($name, $value, $expire = 0) { $this->data[$name] = $value; }
            public function get($name) { return $this->data[$name] ?? null; }
        };
        $GLOBALS['swiper_test_fuel'] = [
            'config' => (object) [
                'paths' => (object) ['root' => $this->root, 'site' => $this->root . 'site/', 'templates' => $this->root . 'site/templates/', 'assets' => $this->root . 'site/assets/'],
                'urls' => (object) ['root' => $urlRoot],
            ],
            'cache' => $cache,
        ];
    }

    private function touch(string $rel, string $content = 'x'): string
    {
        $path = $this->root . $rel;
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
        file_put_contents($path, $content);
        return $path;
    }

    /** Fonts of the fonts folder, as "family|weight|style" by file name */
    private function folder(array $files): array
    {
        foreach ($files as $f) $this->touch('site/assets/SwiperSlider/fonts/' . $f);
        $out = [];
        foreach (SwiperSliderFonts::folderFonts('assets/SwiperSlider/fonts') as $e) $out[] = $e['family'] . '|' . $e['weight'] . '|' . $e['style'];
        return $out;
    }

    // ------------------------------------------------------------------ fonts folder

    public function testFolderPathFallsBackToTheDefault(): void
    {
        $default = $this->root . 'site/assets/SwiperSlider/fonts/';
        $this->assertSame($default, SwiperSliderFonts::folderPath(''));
        $this->assertSame($default, SwiperSliderFonts::folderPath('../../etc'));
        $this->assertSame($default, SwiperSliderFonts::folderPath('assets/../x'));
    }

    public function testFolderPathIsTidied(): void
    {
        $this->assertSame($this->root . 'site/assets/my fonts/', SwiperSliderFonts::folderPath('/assets\\my fonts/'));
    }

    public function testNoFolderNoFonts(): void
    {
        $this->assertSame([], SwiperSliderFonts::folderFonts('assets/nothing'));
    }

    public function testWeightAndStyleFromTheFileName(): void
    {
        $this->assertSame(['Montserrat|700|italic'], $this->folder(['Montserrat-700-italic.woff2']));
    }

    public function testWordsOfTheFamilyAndStyleInCamelCase(): void
    {
        $this->assertSame(['Open Sans|700|italic'], $this->folder(['Open_Sans-BoldItalic.woff2']));
    }

    public function testCamelCaseFamilyBecomesWords(): void
    {
        $this->assertSame(['Open Sans|400|normal'], $this->folder(['OpenSans-Regular.woff']));
    }

    public function testWeightNames(): void
    {
        $got = $this->folder(['Lato-Thin.ttf', 'Lato-Light.otf', 'Lato-Medium.woff', 'Lato-SemiBold.woff2', 'Lato-Heavy.woff2', 'Lato-Black.ttf']);
        $this->assertSame(['Lato|100|normal', 'Lato|300|normal', 'Lato|500|normal', 'Lato|600|normal', 'Lato|800|normal', 'Lato|900|normal'], $got);
    }

    public function testWeightWordsMadeOfTwoWords(): void
    {
        $got = $this->folder(['Poppins-SemiBold.ttf', 'Poppins-ExtraBold.ttf', 'Poppins-ExtraLight.ttf', 'Poppins-UltraLight.ttf', 'Poppins-DemiBold.ttf']);
        $this->assertSame(['Poppins|200|normal', 'Poppins|200|normal', 'Poppins|600|normal', 'Poppins|600|normal', 'Poppins|800|normal'], $got);
    }

    public function testWeightAndItalicInOneWord(): void
    {
        $got = $this->folder(['Poppins-SemiBoldItalic.ttf', 'Poppins-MediumItalic.ttf', 'Poppins-Italic.ttf', 'Poppins-Oblique.ttf', 'Poppins-300-it.ttf']);
        $this->assertSame(['Poppins|300|italic', 'Poppins|400|italic', 'Poppins|400|italic', 'Poppins|500|italic', 'Poppins|600|italic'], $got);
    }

    public function testWordsThatAreNotWeightsStayInTheFamily(): void
    {
        $got = $this->folder(['OpenSans-Condensed-Bold.woff2', 'Roboto-Mono-Regular.ttf']);
        $this->assertSame(['Open Sans Condensed|700|normal', 'Roboto Mono|400|normal'], $got);
    }

    public function testVariableFonts(): void
    {
        $this->assertSame(['Lora|100 900|normal'], $this->folder(['Lora[wght].woff2']));
    }

    public function testGoogleFontsDownloadNames(): void
    {
        $this->assertSame(['Montserrat|100 900|normal'], $this->folder(['Montserrat-VariableFont_wght.ttf']));
    }

    public function testOtherFilesAndStrangeNamesAreIgnored(): void
    {
        $this->assertSame(['Lato|400|normal'], $this->folder(['Lato-Regular.woff2', 'readme.txt', 'style.css', 'Bad&Name.woff2', 'icon.svg']));
    }

    public function testEntriesAreSortedByFamilyThenWeightThenStyle(): void
    {
        $got = $this->folder(['Zed-Regular.woff2', 'Abel-700.woff2', 'Abel-400-italic.woff2', 'Abel-400.woff2']);
        $this->assertSame(['Abel|400|italic', 'Abel|400|normal', 'Abel|700|normal', 'Zed|400|normal'], $got);
    }

    public function testEntryHasUrlPathAndSource(): void
    {
        $this->touch('site/assets/SwiperSlider/fonts/Lato-Bold.woff2');
        $e = SwiperSliderFonts::folderFonts('assets/SwiperSlider/fonts')[0];
        $this->assertSame('/site/assets/SwiperSlider/fonts/Lato-Bold.woff2', $e['url']);
        $this->assertSame('file', $e['src']);
        $this->assertSame($this->root . 'site/assets/SwiperSlider/fonts/Lato-Bold.woff2', $e['path']);
    }

    public function testUrlFollowsTheSubfolderOfTheSite(): void
    {
        $this->setSite('/sub/');
        $this->touch('site/assets/SwiperSlider/fonts/Lato-Bold.woff2');
        $this->assertSame('/sub/site/assets/SwiperSlider/fonts/Lato-Bold.woff2', SwiperSliderFonts::folderFonts('assets/SwiperSlider/fonts')[0]['url']);
    }

    public function testSpacesInFileNamesAreEncodedInTheUrl(): void
    {
        $this->touch('site/assets/SwiperSlider/fonts/Open Sans-Bold.woff2');
        $this->assertSame('/site/assets/SwiperSlider/fonts/Open%20Sans-Bold.woff2', SwiperSliderFonts::folderFonts('assets/SwiperSlider/fonts')[0]['url']);
    }

    // ------------------------------------------------------------------ search of the site

    public function testScanReadsFontFaceRules(): void
    {
        $this->touch('site/templates/fonts/my.woff2');
        $this->touch('site/templates/css/fonts.css', "/* comment */\n@font-face {\n font-family: 'My Font';\n font-weight: bold;\n font-style: italic;\n src: url('../fonts/my.woff?v=3') format('woff'), url('../fonts/my.woff2#x') format('woff2');\n}\n");
        $entries = SwiperSliderFonts::scan();
        $this->assertCount(1, $entries);
        $this->assertSame('My Font', $entries[0]['family']);
        $this->assertSame('700', $entries[0]['weight']);
        $this->assertSame('italic', $entries[0]['style']);
        $this->assertSame('css', $entries[0]['src']);
        $this->assertSame('/site/templates/fonts/my.woff2', $entries[0]['url']); // woff2 is preferred
    }

    public function testScanFindsRootRelativeUrls(): void
    {
        $this->touch('site/templates/fonts/a.woff2');
        $this->touch('site/templates/css/a.css', "@font-face{font-family:Alpha;font-weight:300;src:url(/site/templates/fonts/a.woff2)}");
        $e = SwiperSliderFonts::scan();
        $this->assertSame(['Alpha', '300', 'css'], [$e[0]['family'], $e[0]['weight'], $e[0]['src']]);
    }

    public function testScanSkipsExternalAndMissingFonts(): void
    {
        $this->touch('site/templates/css/x.css',
            "@font-face{font-family:Web;src:url(https://fonts.example.com/a.woff2)}\n" .
            "@font-face{font-family:Data;src:url(data:font/woff2;base64,AAAA)}\n" .
            "@font-face{font-family:Gone;src:url(missing.woff2)}\n" .
            "@font-face{font-family:Img;src:url(a.png)}\n" .
            "/* @font-face{font-family:Ghost;src:url(g.woff2)} */");
        $this->assertSame([], SwiperSliderFonts::scan());
    }

    public function testScanTakesFilesWithoutARuleFromTheirName(): void
    {
        $this->touch('site/assets/vendor/Zed-Bold.woff2');
        $this->touch('site/templates/fonts/a.woff2');
        $this->touch('site/templates/css/a.css', "@font-face{font-family:Alpha;src:url(../fonts/a.woff2)}");
        $got = array_map(fn($e) => $e['family'] . '|' . $e['weight'] . '|' . $e['src'], SwiperSliderFonts::scan());
        // a.woff2 is declared by the rule (not guessed a second time), Zed-Bold.woff2 comes from its name
        $this->assertSame(['Alpha|400|css', 'Zed|700|file'], $got);
    }

    public function testScanSkipsCacheAndSimilarFolders(): void
    {
        foreach (['cache', 'logs', 'sessions', 'backups', 'node_modules', '.git'] as $dir) $this->touch('site/assets/' . $dir . '/Skip-Regular.woff2');
        $this->touch('site/assets/fonts/Keep-Regular.woff2');
        $got = array_map(fn($e) => $e['family'], SwiperSliderFonts::scan());
        $this->assertSame(['Keep'], $got);
    }

    public function testScanRemovesDuplicatesAndRemembersTheResult(): void
    {
        $this->touch('site/assets/fonts/Lato-Bold.woff2');
        $this->touch('site/assets/fonts/Lato-Bold.woff'); // same family and weight, other file: both are kept (other url)
        $entries = SwiperSliderFonts::scan();
        $this->assertCount(2, $entries);
        $this->assertEquals($entries, SwiperSliderFonts::lastScan());
    }

    public function testLastScanWithoutAScanIsEmpty(): void
    {
        $this->assertSame([], SwiperSliderFonts::lastScan());
    }

    // ------------------------------------------------------------------ settings values

    private function entry(array $over = []): array
    {
        return array_merge(['family' => 'Open Sans', 'weight' => '700', 'style' => 'italic', 'src' => 'file', 'url' => '/site/assets/f/Open.woff2'], $over);
    }

    public function testSignatureAndBack(): void
    {
        $sig = SwiperSliderFonts::signature($this->entry());
        $this->assertSame('Open Sans|700|italic|file|/site/assets/f/Open.woff2', $sig);
        $this->assertSame($this->entry() + ['path' => ''], SwiperSliderFonts::fromSignature($sig));
    }

    public function testSignatureOfARangeAndOfACssFont(): void
    {
        $e = SwiperSliderFonts::fromSignature('Lora|100 900|normal|css|/site/templates/Lora.ttf');
        $this->assertSame(['Lora', '100 900', 'normal', 'css'], [$e['family'], $e['weight'], $e['style'], $e['src']]);
    }

    #[DataProvider('badSignatures')]
    public function testBrokenSignaturesAreRefused(string $sig): void
    {
        $this->assertNull(SwiperSliderFonts::fromSignature($sig));
    }

    public static function badSignatures(): array
    {
        return [
            'empty' => [''],
            'too few parts' => ['Lato|400|normal|file'],
            'family with symbols' => ['Lat<o>|400|normal|file|/site/a.woff2'],
            'empty family' => ['|400|normal|file|/site/a.woff2'],
            'weight in words' => ['Lato|bold|normal|file|/site/a.woff2'],
            'odd weight' => ['Lato|450|normal|file|/site/a.woff2'],
            'broken range' => ['Lato|100 90|normal|file|/site/a.woff2'],
            'url up a folder' => ['Lato|400|normal|file|/site/../a.woff2'],
            'url with quote' => ['Lato|400|normal|file|/site/a\'.woff2'],
            'url outside of the site root' => ['Lato|400|normal|file|a.woff2'],
            'not a font file' => ['Lato|400|normal|file|/site/a.exe'],
            'no extension' => ['Lato|400|normal|file|/site/a'],
        ];
    }

    public function testUnknownStyleAndSourceAreMadeSafe(): void
    {
        $e = SwiperSliderFonts::fromSignature('Lato|400|wild|hack|/site/a.woff2');
        $this->assertSame(['normal', 'file'], [$e['style'], $e['src']]);
    }

    public function testSignatureMustStartWithTheUrlOfTheSite(): void
    {
        $this->setSite('/sub/');
        $this->assertNull(SwiperSliderFonts::fromSignature('Lato|400|normal|file|/site/a.woff2'));
        $this->assertNotNull(SwiperSliderFonts::fromSignature('Lato|400|normal|file|/sub/site/a.woff2'));
    }

    public function testDescription(): void
    {
        $this->assertSame('Open Sans 700 italic - /site/assets/f/Open.woff2', SwiperSliderFonts::describe($this->entry()));
        $this->assertSame('Lato 400 - /site/My Fonts/a.woff2 (CSS)', SwiperSliderFonts::describe($this->entry(['family' => 'Lato', 'weight' => '400', 'style' => 'normal', 'src' => 'css', 'url' => '/site/My%20Fonts/a.woff2'])));
    }

    // ------------------------------------------------------------------ for the editors and the output

    public function testAvailableFontsAreTheFolderAndTheTickedOnes(): void
    {
        $this->touch('site/assets/SwiperSlider/fonts/Lato-Bold.woff2');
        $ticked = SwiperSliderFonts::signature($this->entry(['family' => 'Abel', 'weight' => '400', 'style' => 'normal', 'src' => 'css', 'url' => '/site/templates/Abel.woff2']));
        $got = SwiperSliderFonts::available(['fontsFolder' => 'assets/SwiperSlider/fonts', 'fontsEnabled' => [$ticked, 'broken', $ticked]]);
        $this->assertSame(['Abel', 'Lato'], array_map(fn($e) => $e['family'], $got));
    }

    public function testAvailableWithoutSettings(): void
    {
        $this->assertSame([], SwiperSliderFonts::available([]));
    }

    public function testFamiliesAreUniqueInOrder(): void
    {
        $this->assertSame(['B', 'A'], SwiperSliderFonts::families([['family' => 'B'], ['family' => 'A'], ['family' => 'B']]));
    }

    public function testFontFaceRule(): void
    {
        $css = SwiperSliderFonts::fontFaceCss([$this->entry()]);
        $this->assertSame("@font-face{font-family:'Open Sans';src:url('/site/assets/f/Open.woff2') format('woff2');font-weight:700;font-style:italic;font-display:swap}\n", $css);
    }

    public function testFontFaceFormatFollowsTheFileType(): void
    {
        $this->assertStringContainsString("format('truetype')", SwiperSliderFonts::fontFaceCss([$this->entry(['url' => '/site/a.ttf'])]));
        $this->assertStringContainsString("format('opentype')", SwiperSliderFonts::fontFaceCss([$this->entry(['url' => '/site/a.otf'])]));
        $this->assertStringContainsString("format('woff')", SwiperSliderFonts::fontFaceCss([$this->entry(['url' => '/site/a.woff'])]));
    }

    public function testFontsOfTheWebsitesCssGetNoRuleOnTheWebsite(): void
    {
        $entries = [$this->entry(), $this->entry(['family' => 'Own', 'src' => 'css'])];
        $this->assertStringNotContainsString('Own', SwiperSliderFonts::fontFaceCss($entries));
        $this->assertStringContainsString('Own', SwiperSliderFonts::fontFaceCss($entries, true));
    }

    public function testRulesCanBeLimitedToFamilies(): void
    {
        $entries = [$this->entry(), $this->entry(['family' => 'Lato'])];
        $css = SwiperSliderFonts::fontFaceCss($entries, false, ['lato']);
        $this->assertStringContainsString('Lato', $css);
        $this->assertStringNotContainsString('Open Sans', $css);
        $this->assertSame('', SwiperSliderFonts::fontFaceCss($entries, false, []));
    }

    public function testFamiliesUsedInTheText(): void
    {
        $html = '<p style="font-family:\'Open Sans\', Arial, sans-serif;color:#000">A</p><span style="font-family: Lato">B</span><span style="font-family:Lato">C</span>';
        $this->assertSame(['open sans', 'arial', 'sans-serif', 'lato'], SwiperSliderFonts::usedFamilies($html));
        $this->assertSame([], SwiperSliderFonts::usedFamilies('<p>No font</p>'));
        $this->assertSame([], SwiperSliderFonts::usedFamilies(''));
    }
}
