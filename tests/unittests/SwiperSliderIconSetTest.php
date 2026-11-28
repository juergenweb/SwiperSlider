<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSliderIconSet;

/**
 * Own icon collection: SVG files are cleaned (nothing but harmless shapes survives), read into one list and drawn inline
 */
final class SwiperSliderIconSetTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = rtrim(str_replace('\\', '/', (string) realpath(sys_get_temp_dir())), '/') . '/swicons' . uniqid() . '/';
        mkdir($this->root . 'site/templates/icons', 0777, true);
        mkdir($this->root . 'site/assets', 0777, true);
        $this->site([]);
        $this->resetStatics();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['swiper_test_fuel']);
        $this->resetStatics();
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

    /** @param array $moduleConfig Configuration of the module (iconFolder) */
    private function site(array $moduleConfig): void
    {
        $GLOBALS['swiper_test_fuel'] = [
            'config' => (object) [
                'paths' => (object) ['root' => $this->root, 'site' => $this->root . 'site/', 'assets' => $this->root . 'site/assets/'],
                'urls' => (object) ['assets' => '/site/assets/'],
            ],
            'modules' => new class($moduleConfig) {
                public function __construct(private array $cfg) {}
                public function getConfig($name) { return $this->cfg; }
            },
            'files' => new class {
                public function mkdir($dir, $recursive = false) { return mkdir($dir, 0777, $recursive); }
            },
        ];
    }

    private function resetStatics(): void
    {
        foreach (['info', 'list'] as $prop) {
            $p = new \ReflectionProperty(SwiperSliderIconSet::class, $prop);
            $p->setAccessible(true);
            $p->setValue(null, null);
        }
    }

    private function setList(array $list): void
    {
        $p = new \ReflectionProperty(SwiperSliderIconSet::class, 'list');
        $p->setAccessible(true);
        $p->setValue(null, $list);
    }

    private function call(string $method, ...$args)
    {
        $m = new \ReflectionMethod(SwiperSliderIconSet::class, $method);
        $m->setAccessible(true);
        return $m->invoke(null, ...$args);
    }

    private function write(string $rel, string $content): string
    {
        $path = $this->root . $rel;
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
        file_put_contents($path, $content);
        return $path;
    }

    private function parse(string $svg): ?array
    {
        return $this->call('parseSvg', $this->write('site/templates/icons/one.svg', $svg));
    }

    private const HOUSE = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512"><path fill="#123456" d="M0 0L10 10z"/></svg>';

    // ------------------------------------------------------------------ one SVG file

    public function testFilledIconKeepsItsShapesAndTakesTheTextColor(): void
    {
        $r = $this->parse(self::HOUSE);
        $this->assertSame('0 0 576 512', $r['v']);
        $this->assertSame('f', $r['m']);
        $this->assertSame('<path fill="currentColor" d="M0 0L10 10z"/>', $r['d']);
    }

    public function testIconMadeOfLinesIsRecognizedByStrokeOnTheSvg(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="12" r="10"/></svg>');
        $this->assertSame('s', $r['m']);
        $this->assertSame(1.5, $r['w']);
        $this->assertSame('<circle cx="12" cy="12" r="10"/>', $r['d']);
    }

    public function testLineWidthDefaultsToTwo(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke="#000"><path d="M1 1L2 2"/></svg>');
        $this->assertSame(2.0, $r['w']);
        $this->assertSame('s', $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke="red"><path d="M1 1"/></svg>')['m']);
        $this->assertSame('f', $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke="none"><path d="M1 1"/></svg>')['m']);
    }

    public function testViewBoxFromWidthAndHeightOrTheDefault(): void
    {
        $this->assertSame('0 0 32 16', $this->parse('<svg xmlns="http://www.w3.org/2000/svg" width="32" height="16"><path d="M1 1"/></svg>')['v']);
        $this->assertSame('0 0 24 24', $this->parse('<svg xmlns="http://www.w3.org/2000/svg"><path d="M1 1"/></svg>')['v']);
        // commas become spaces; an invalid viewBox is not used
        $this->assertSame('0 0 10 10', $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0,0,10,10"><path d="M1 1"/></svg>')['v']);
        $this->assertSame('0 0 24 24', $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 evil(1) 10"><path d="M1 1"/></svg>')['v']);
    }

    public function testScriptsStylesImagesAndLinksAreRemoved(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 24 24">'
            . '<script>alert(1)</script><style>*{display:none}</style><image href="http://evil/x.png"/><use xlink:href="#a"/><foreignObject><div>x</div></foreignObject>'
            . '<a href="javascript:alert(1)"><path d="M1 1"/></a><path d="M2 2"/></svg>');
        $this->assertSame('<path d="M2 2"/>', $r['d']);
    }

    public function testDangerousAttributesAreRemoved(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 24 24">'
            . '<path d="M1 1" onclick="alert(1)" onload="x()" style="fill:url(//evil)" class="a" id="b" xlink:href="http://evil" fill-rule="evenodd"/></svg>');
        $this->assertSame('<path d="M1 1" fill-rule="evenodd"/>', $r['d']);
    }

    public function testAttributesOfOtherNamespacesAreDropped(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" xmlns:foo="urn:foo" viewBox="0 0 24 24"><path foo:d="M9 9" foo:fill="red" d="M1 1"/></svg>');
        $this->assertSame('<path d="M1 1"/>', $r['d']);
    }

    public function testPathDataWithOtherCharactersIsDropped(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M1 1 javascript:alert(1)"/><path d="M1,2.5e-3 L-3 4z"/></svg>');
        $this->assertSame('<path/><path d="M1,2.5e-3 L-3 4z"/>', $r['d']);
    }

    public function testOnlyCheckedValuesOfNumberAndKeywordAttributesSurvive(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            . '<circle cx="12" cy="1e1" r="url(#x)" stroke-linecap="round" stroke-linejoin="evil" fill-rule="nope" opacity="50%"/></svg>');
        $this->assertSame('<circle cx="12" cy="1e1" stroke-linecap="round" opacity="50%"/>', $r['d']);
    }

    public function testColorsBecomeTheTextColor(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M1 1" fill="#ff0000" stroke="url(#g)"/><path d="M2 2" fill="none" stroke="NONE"/></svg>');
        $this->assertSame('<path d="M1 1" fill="currentColor" stroke="currentColor"/><path d="M2 2" fill="none" stroke="none"/>', $r['d']);
    }

    public function testGroupsKeepTheirContentAndEmptyGroupsGo(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><g transform="translate(1,2)"><rect x="1" y="1" width="2" height="2"/></g><g><script>x</script></g></svg>');
        $this->assertSame('<g transform="translate(1,2)"><rect x="1" y="1" width="2" height="2"/></g>', $r['d']);
    }

    public function testStrangeTransformsAreDropped(): void
    {
        $r = $this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M1 1" transform="url(javascript:1)"/></svg>');
        $this->assertSame('<path d="M1 1"/>', $r['d']);
    }

    #[DataProvider('unusableFiles')]
    public function testFilesThatCannotBeUsedGiveNothing(string $content): void
    {
        $this->assertNull($this->parse($content));
    }

    public static function unusableFiles(): array
    {
        return [
            'empty' => [''],
            'not xml' => ['this is not xml'],
            'broken xml' => ['<svg xmlns="http://www.w3.org/2000/svg"><path d="M1 1"></svg>'],
            'not an svg' => ['<html xmlns="http://www.w3.org/1999/xhtml"><body/></html>'],
            'entities (billion laughs, XXE)' => ['<!DOCTYPE svg [<!ENTITY a SYSTEM "file:///etc/passwd">]><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M1 1"/></svg>'],
            'nothing harmless inside' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><text>Hi</text></svg>'],
        ];
    }

    public function testTooBigFilesAreRefused(): void
    {
        $path = '<path d="' . str_repeat('M1 1 ', 50000) . '"/>';
        $this->assertNull($this->parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">' . $path . '</svg>'));
    }

    // ------------------------------------------------------------------ folder of icons

    private function iconFolder(): string
    {
        $dir = 'site/templates/icons/set';
        $this->write($dir . '/solid/house.svg', self::HOUSE);
        $this->write($dir . '/regular/house.svg', self::HOUSE);
        $this->write($dir . '/brands/git-hub.svg', self::HOUSE);
        $this->write($dir . '/star.svg', self::HOUSE);
        $this->write($dir . '/solid/Bad Name.svg', self::HOUSE);
        $this->write($dir . '/solid/broken.svg', 'nope');
        $this->write($dir . '/solid/readme.txt', 'text');
        return $this->root . $dir;
    }

    public function testScanReadsTheFolderWithGroups(): void
    {
        $r = $this->call('scan', $this->iconFolder());
        $this->assertTrue($r['ok']);
        $this->assertSame(['fi:brands:git-hub', 'fi:icons:star', 'fi:regular:house', 'fi:solid:house'], array_keys($r['icons']));
        $this->assertSame(4, $r['count']);
        $this->assertSame(['brands' => 1, 'icons' => 1, 'regular' => 1, 'solid' => 1], $r['groups']);
        $star = $r['icons']['fi:icons:star'];
        $this->assertSame(['d', 'v', 'm', 'w', 'g', 'l', 't'], array_keys($star));
        $this->assertSame('icons', $star['g']);
        $this->assertSame('git hub', $r['icons']['fi:brands:git-hub']['l']);
        $this->assertSame('git hub brands', $r['icons']['fi:brands:git-hub']['t']);
    }

    public function testScanUsesTheMetadataOfFontAwesome(): void
    {
        $dir = $this->iconFolder();
        $this->write('site/templates/icons/set/metadata/icons.json', json_encode([
            'house' => ['label' => 'Home', 'search' => ['terms' => ['building', 'start']], 'aliases' => ['names' => ['home']]],
            'broken' => 'x',
        ]));
        $r = $this->call('scan', $dir);
        $this->assertSame('Home', $r['icons']['fi:solid:house']['l']);
        $this->assertSame('house solid building start home', $r['icons']['fi:solid:house']['t']);
        $this->assertSame('star', $r['icons']['fi:icons:star']['l']);
    }

    public function testScanOfAnEmptyFolder(): void
    {
        mkdir($this->root . 'site/templates/icons/empty');
        $r = $this->call('scan', $this->root . 'site/templates/icons/empty');
        $this->assertFalse($r['ok']);
        $this->assertSame('No SVG files found in the folder.', $r['error']);
    }

    public function testScanOfAFolderWithUnusableFiles(): void
    {
        $this->write('site/templates/icons/bad/a.svg', 'nope');
        $r = $this->call('scan', $this->root . 'site/templates/icons/bad');
        $this->assertFalse($r['ok']);
        $this->assertSame('The SVG files in the folder could not be read.', $r['error']);
    }

    public function testInspectScansAFolderThatIsNotSavedYet(): void
    {
        $r = SwiperSliderIconSet::inspect($this->iconFolder());
        $this->assertTrue($r['ok']);
        $this->assertSame(4, $r['count']);
    }

    // ------------------------------------------------------------------ the folder setting

    public function testNoFolderMeansNoOwnIcons(): void
    {
        $this->assertSame('', SwiperSliderIconSet::configuredFolder());
        $this->assertSame(['path' => '', 'error' => ''], SwiperSliderIconSet::resolveFolder(' / '));
        $i = SwiperSliderIconSet::info();
        $this->assertFalse($i['ok']);
        $this->assertSame('', SwiperSliderIconSet::listUrl());
    }

    public function testFolderMustBeInsideTheSite(): void
    {
        foreach (['templates/icons', '../site/x', 'site/../etc', '/etc/passwd', 'C:\\Windows'] as $folder) {
            $r = SwiperSliderIconSet::resolveFolder($folder);
            $this->assertSame('', $r['path'], $folder);
            $this->assertStringContainsString('inside /site/', $r['error']);
        }
    }

    public function testFolderThatDoesNotExist(): void
    {
        $r = SwiperSliderIconSet::resolveFolder('site/templates/nothing');
        $this->assertSame('', $r['path']);
        $this->assertSame('Folder not found: site/templates/nothing', $r['error']);
    }

    public function testFolderIsResolvedToAnAbsolutePath(): void
    {
        $this->iconFolder();
        $r = SwiperSliderIconSet::resolveFolder('\\site\\templates\\icons\\set\\');
        $this->assertSame($this->root . 'site/templates/icons/set', $r['path']);
        $this->assertSame('', $r['error']);
    }

    public function testConfiguredFolder(): void
    {
        $this->site(['iconFolder' => '  site/templates/icons/set ']);
        $this->assertSame('site/templates/icons/set', SwiperSliderIconSet::configuredFolder());
    }

    // ------------------------------------------------------------------ the list file

    public function testInfoWritesTheListAndKeepsItWhileTheFolderIsUnchanged(): void
    {
        $this->iconFolder();
        $this->site(['iconFolder' => 'site/templates/icons/set']);
        $i = SwiperSliderIconSet::info();
        $this->assertTrue($i['ok']);
        $this->assertSame(4, $i['count']);
        $this->assertFileExists($i['file']);
        $this->assertStringStartsWith($this->root . 'site/assets/SwiperSlider/iconset-', $i['file']);
        $this->assertSame(['brands' => 1, 'icons' => 1, 'regular' => 1, 'solid' => 1], $i['groups']);
        $this->assertMatchesRegularExpression('~^/site/assets/SwiperSlider/iconset-[0-9a-f]{32}\.json\?v=\d+$~', SwiperSliderIconSet::listUrl());

        // the list is not made again: a change to the list file stays (the folder did not change)
        $list = json_decode((string) file_get_contents($i['file']), true);
        $list['fi:icons:marker'] = $list['fi:icons:star'];
        file_put_contents($i['file'], json_encode($list));
        $this->resetStatics();
        $again = SwiperSliderIconSet::info();
        $this->assertSame(4, $again['count']); // the count comes from the state file
        $this->assertNotNull(SwiperSliderIconSet::get('fi:icons:marker'));

        // forced: scanned again
        $this->resetStatics();
        SwiperSliderIconSet::info(true);
        $this->resetStatics();
        $this->assertNull(SwiperSliderIconSet::get('fi:icons:marker'));
    }

    public function testInfoReportsAnErrorOfTheFolder(): void
    {
        $this->site(['iconFolder' => 'site/templates/nothing']);
        $i = SwiperSliderIconSet::info();
        $this->assertFalse($i['ok']);
        $this->assertSame('Folder not found: site/templates/nothing', $i['error']);
    }

    public function testOnlyNamesWithThePrefixAreIcons(): void
    {
        $this->assertTrue(SwiperSliderIconSet::isSetIcon('fi:solid:house'));
        $this->assertFalse(SwiperSliderIconSet::isSetIcon('arrow-right'));
        $this->assertFalse(SwiperSliderIconSet::isSetIcon(null));
        $this->assertFalse(SwiperSliderIconSet::isSetIcon(5));
        $this->assertNull(SwiperSliderIconSet::get('arrow-right'));
        $this->assertNull(SwiperSliderIconSet::get('fi:nothing:here'));
    }

    // ------------------------------------------------------------------ drawing

    private function sample(): void
    {
        $this->setList([
            'fi:solid:house' => ['d' => '<path d="M1 1"/>', 'v' => '0 0 576 512', 'm' => 'f', 'w' => 2.0, 'g' => 'solid', 'l' => 'house', 't' => 'house'],
            'fi:lines:big' => ['d' => '<circle cx="24" cy="24" r="20"/>', 'v' => '0 0 48 48', 'm' => 's', 'w' => 2.0, 'g' => 'lines', 'l' => 'big', 't' => 'big'],
        ]);
    }

    public function testFilledIconIsDrawnInTheTextColor(): void
    {
        $this->sample();
        $this->assertSame(
            '<svg class="swiper-slide__icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512" fill="currentColor" aria-hidden="true" focusable="false"><path d="M1 1"/></svg>',
            SwiperSliderIconSet::svg('fi:solid:house')
        );
    }

    public function testClassOfTheSvg(): void
    {
        $this->sample();
        $this->assertStringContainsString('<svg class="mine"', SwiperSliderIconSet::svg('fi:solid:house', 'mine'));
    }

    public function testLineIconKeepsItsOwnWidthUnlessOneIsGiven(): void
    {
        $this->sample();
        $own = SwiperSliderIconSet::svg('fi:lines:big');
        $this->assertStringContainsString('fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"', $own);
        // the width is given for the 24 x 24 grid: on a 48 grid it counts double
        $this->assertStringContainsString('stroke-width="3"', SwiperSliderIconSet::svg('fi:lines:big', 'c', 1.5));
        $this->assertStringContainsString('stroke-width="0.5"', SwiperSliderIconSet::svg('fi:lines:big', 'c', 0.25));
    }

    public function testIconThatDoesNotExistGivesNothing(): void
    {
        $this->sample();
        $this->assertSame('', SwiperSliderIconSet::svg('fi:solid:nothing'));
        $this->assertSame('', SwiperSliderIconSet::svg('arrow-right'));
    }
}
