<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSlider;
use ProcessWire\SwiperSliderArray;

/**
 * The modules in a real ProcessWire: installed, the field table, the settings form of the field and of the module.
 */
final class ModuleSetupTest extends TestCase
{
    use SeedsSlider;

    private ?\ProcessWire\Template $template = null;

    protected function tearDown(): void
    {
        $this->removeSeeds();
    }

    /** Names of all inputfields in a wrapper, nested ones too */
    private function names(\ProcessWire\InputfieldWrapper $wrapper): array
    {
        $names = [];
        foreach ($wrapper->getAll() as $inputfield) {
            $name = (string) $inputfield->attr('name');
            if ($name !== '') $names[] = $name;
        }
        return $names;
    }

    private function inputfield(\ProcessWire\InputfieldWrapper $wrapper, string $name): \ProcessWire\Inputfield
    {
        foreach ($wrapper->getAll() as $inputfield) {
            if ((string) $inputfield->attr('name') === $name) return $inputfield;
        }
        $this->fail('No field "' . $name . '" in the form');
    }

    private function field(): \ProcessWire\Field
    {
        $this->template = $this->createSliderTemplate();
        return $this->api('fields')->get($this->fieldName);
    }

    public function testTheThreeModulesAreInstalled(): void
    {
        $modules = $this->api('modules');
        foreach (['SwiperSlider', 'FieldtypeSwiperSlider', 'InputfieldSwiperSlider'] as $name) {
            $this->assertTrue($modules->isInstalled($name), $name . ' is not installed');
        }
    }

    public function testTheMainModuleIsLoadedAndTheClassesAreFound(): void
    {
        $module = $this->api('modules')->get('SwiperSlider');
        $this->assertInstanceOf(SwiperSlider::class, $module);
        // the class loader of the module finds the helper classes
        $this->assertTrue(class_exists('ProcessWire\\SwiperSliderRenderer'));
        $this->assertTrue(class_exists('ProcessWire\\SwiperSliderChecks'));
        $this->assertTrue(class_exists('ProcessWire\\SwiperSliderIconSet'));
    }

    public function testTheFieldTypeBelongsToTheImageFields(): void
    {
        $type = $this->api('modules')->get('FieldtypeSwiperSlider');
        $this->assertInstanceOf(\ProcessWire\FieldtypeImage::class, $type);
    }

    public function testTheTableOfANewFieldHasTheColumnForTheSlideData(): void
    {
        $field = $this->field();
        $table = $field->getTable();
        $columns = [];
        $result = $this->api('database')->query('SHOW COLUMNS FROM `' . $table . '`');
        foreach ($result->fetchAll(\PDO::FETCH_ASSOC) as $row) $columns[] = $row['Field'];
        foreach (['data', 'description', 'modified', 'created', 'filedata', 'filesize'] as $column) {
            $this->assertContains($column, $columns, $table . ' has no column ' . $column);
        }
    }

    /** Regression: without the flags the slide data would silently not be saved on a brand-new field */
    public function testANewFieldHasTheFileSchemaFlagsForTheSlideData(): void
    {
        $field = $this->field();
        $needed = \ProcessWire\FieldtypeFile::fileSchemaDate | \ProcessWire\FieldtypeFile::fileSchemaFiledata | \ProcessWire\FieldtypeFile::fileSchemaFilesize;
        $this->assertSame($needed, (int) $field->get('fileSchema') & $needed);
    }

    public function testBlankValueIsASliderCollectionBoundToTheFieldAndPage(): void
    {
        $field = $this->field();
        $page = $this->createSliderPage($this->template);
        $name = $this->fieldName;
        $slides = $page->$name;
        $this->assertInstanceOf(SwiperSliderArray::class, $slides);
        $this->assertSame($field->name, $slides->getField()->name);
        $this->assertCount(0, $slides);
    }

    public function testNoPresetsForSingleOrMultipleImages(): void
    {
        $type = $this->api('modules')->get('FieldtypeSwiperSlider');
        $this->assertSame([], $type->getFieldSetups());
    }

    public function testEverySettingCanBeChangedPerTemplate(): void
    {
        $field = $this->field();
        $type = $this->api('modules')->get('FieldtypeSwiperSlider');
        $allowed = $type->getConfigAllowContext($field);
        foreach (array_keys(SwiperSliderArray::defaultOptions()) as $key) {
            $this->assertContains(SwiperSliderArray::FIELD_PREFIX . $key, $allowed, 'sw_' . $key . ' cannot be changed per template');
        }
    }

    /**
     * Every setting that is meant for the editor has a field in the settings form (so it can be saved).
     * Markup options are only given to render() and have no field
     * (sizes is the sizes attribute of the images, calculated by the slider itself unless render() overrides it).
     */
    public function testEverySettingHasAFormField(): void
    {
        $field = $this->field();
        $type = $this->api('modules')->get('FieldtypeSwiperSlider');
        $names = $this->names($type->getConfigInputfields($field));
        $markupOnly = ['headingLevel', 'label', 'class', 'id', 'view', 'sizes'];
        $missing = [];
        foreach (array_keys(SwiperSliderArray::defaultOptions()) as $key) {
            if (in_array($key, $markupOnly, true)) continue;
            if (!in_array(SwiperSliderArray::FIELD_PREFIX . $key, $names, true)) $missing[] = $key;
        }
        $this->assertSame([], $missing, 'Settings without a field in the form: ' . implode(', ', $missing));
    }

    public function testNoFormFieldWithoutASetting(): void
    {
        $field = $this->field();
        $type = $this->api('modules')->get('FieldtypeSwiperSlider');
        $keys = array_map(fn($k) => SwiperSliderArray::FIELD_PREFIX . $k, array_keys(SwiperSliderArray::defaultOptions()));
        $unknown = [];
        foreach ($this->names($type->getConfigInputfields($field)) as $name) {
            if (strpos($name, SwiperSliderArray::FIELD_PREFIX) === 0 && !in_array($name, $keys, true)) $unknown[] = $name;
        }
        $this->assertSame([], $unknown, 'Form fields that no setting reads: ' . implode(', ', $unknown));
    }

    public function testModuleConfigurationForm(): void
    {
        $names = $this->names(SwiperSlider::getModuleConfigInputfields([]));
        $this->assertSame(['autoAssets', 'baseCss', 'iconFolder'], $names);
    }

    public function testModuleConfigurationShowsTheResultOfAnIconFolder(): void
    {
        $folder = 'site/templates/swiperslider-test-no-such-folder';
        $without = count(SwiperSlider::getModuleConfigInputfields([])->children());
        $form = SwiperSlider::getModuleConfigInputfields(['iconFolder' => $folder]);
        $this->assertSame($without + 1, count($form->children()), 'A result field is added for an icon folder');
        // the text is translated (admin language), so check the marker: red error message with the folder in it
        $html = '';
        foreach ($form->children() as $f) {
            if ($f->attr('name') === 'iconFolder') continue;
            $html .= is_scalar($f->attr('value')) ? (string) $f->attr('value') : '';
        }
        $this->assertStringContainsString('#b3380f', $html);
        $this->assertStringContainsString('swiperslider-test-no-such-folder', $html);
    }

    public function testModuleConfigurationKeepsTheCheckboxesOnByDefault(): void
    {
        $form = SwiperSlider::getModuleConfigInputfields([]);
        foreach (['autoAssets', 'baseCss'] as $name) {
            $this->assertTrue((bool) $this->inputfield($form, $name)->attr('checked'), $name);
        }
        $off = SwiperSlider::getModuleConfigInputfields(['autoAssets' => 0, 'baseCss' => 0]);
        foreach (['autoAssets', 'baseCss'] as $name) {
            $this->assertFalse((bool) $this->inputfield($off, $name)->attr('checked'), $name);
        }
    }
}
