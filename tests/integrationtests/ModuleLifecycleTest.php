<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Installing and uninstalling the three modules.
 *
 * The modules have no install or uninstall code of their own: what happens is decided by "installs" and "requires"
 * in their module info and by ProcessWire. The first tests check that chain and that ProcessWire protects the
 * slider fields (the Fieldtype cannot be removed while a field uses it). They change nothing.
 * (The main module can be uninstalled while fields exist: Fieldtype and Inputfield register their own class folder,
 * only the automatic loading of CSS and JS is gone.)
 *
 * The last test really uninstalls and installs the modules again. That removes the module settings and fails
 * on a site with slider fields, so it only runs when PW_LIFECYCLE=1 is set AND the site has no slider field at all
 * (use an empty development installation for it).
 */
final class ModuleLifecycleTest extends TestCase
{
    use SeedsSlider;

    private const MODULES = ['SwiperSlider', 'FieldtypeSwiperSlider', 'InputfieldSwiperSlider'];

    protected function tearDown(): void
    {
        $this->removeSeeds();
        // whatever a test did: the three modules are installed again afterwards
        $modules = $this->api('modules');
        if (!$modules->isInstalled('SwiperSlider')) {
            $modules->refresh();
            $modules->install('SwiperSlider');
        }
    }

    /** @return string[] names of the fields of the SwiperSlider type */
    private function sliderFields(): array
    {
        $names = [];
        foreach ($this->api('fields') as $field) {
            if ($field->type instanceof \ProcessWire\FieldtypeSwiperSlider) $names[] = $field->name;
        }
        return $names;
    }

    public function testTheModulesInstallEachOtherInTheRightOrder(): void
    {
        $modules = $this->api('modules');
        $main = $modules->getModuleInfo('SwiperSlider');
        $fieldtype = $modules->getModuleInfo('FieldtypeSwiperSlider');
        $inputfield = $modules->getModuleInfo('InputfieldSwiperSlider');

        $this->assertSame(['FieldtypeSwiperSlider'], array_values($main['installs']), 'the main module installs the Fieldtype');
        $this->assertSame(['InputfieldSwiperSlider'], array_values($fieldtype['installs']), 'the Fieldtype installs the Inputfield');
        // (ProcessWire stores "requires" as names with an optional version, so look for the name)
        $this->assertStringContainsString('FieldtypeSwiperSlider', (string) json_encode($inputfield['requires']), 'the Inputfield needs the Fieldtype');
        // the Inputfield is not installed by hand: nothing else may install it
        $this->assertSame([], array_values($inputfield['installs'] ?? []));
    }

    public function testTheFieldtypeCannotBeUninstalledWhileAFieldUsesIt(): void
    {
        $modules = $this->api('modules');
        $this->createSliderTemplate();
        $this->assertContains($this->fieldName, $this->sliderFields());

        $this->assertFalse($modules->isUninstallable('FieldtypeSwiperSlider'), 'the Fieldtype is in use');
        $reason = $modules->isUninstallable('FieldtypeSwiperSlider', true);
        $this->assertIsString($reason);
        $this->assertNotSame('', trim($reason), 'ProcessWire says why');
        // and nothing was uninstalled by asking
        foreach (self::MODULES as $name) $this->assertTrue($modules->isInstalled($name), $name);
    }

    public function testUninstallAndInstallAgain(): void
    {
        if (getenv('PW_LIFECYCLE') !== '1') {
            $this->markTestSkipped('Uninstalls the modules for real: set PW_LIFECYCLE=1 and use a site without slider fields.');
        }
        $fields = $this->sliderFields();
        if ($fields) {
            $this->markTestSkipped('The site has slider fields (' . implode(', ', $fields) . '): the modules cannot be uninstalled here.');
        }

        $modules = $this->api('modules');
        $database = $this->api('database');
        $count = function () use ($database): int {
            $statement = $database->prepare("SELECT COUNT(*) FROM modules WHERE class IN ('SwiperSlider','FieldtypeSwiperSlider','InputfieldSwiperSlider')");
            $statement->execute();
            return (int) $statement->fetchColumn();
        };
        $this->assertSame(3, $count(), 'the three modules are installed before the test');

        // uninstall: the dependent module first
        $modules->uninstall('SwiperSlider');
        foreach (['InputfieldSwiperSlider', 'FieldtypeSwiperSlider', 'SwiperSlider'] as $name) {
            if ($modules->isInstalled($name)) $modules->uninstall($name);
        }
        foreach (self::MODULES as $name) $this->assertFalse($modules->isInstalled($name), $name . ' is still installed');
        $this->assertSame(0, $count(), 'no row of the modules is left in the database');

        // install again: one call installs all three
        $modules->refresh();
        $modules->install('SwiperSlider');
        foreach (self::MODULES as $name) $this->assertTrue($modules->isInstalled($name), $name . ' was not installed');
        $this->assertSame(3, $count());

        // and a field of the type works again
        $template = $this->createSliderTemplate();
        $page = $this->createSliderPage($template);
        $name = $this->fieldName;
        $this->assertInstanceOf(\ProcessWire\SwiperSliderArray::class, $page->$name);
    }
}
