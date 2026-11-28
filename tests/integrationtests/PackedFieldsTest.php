<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * The admin form sends the settings of a slide packed in one field (swiper_pack_<id>, JSON) because of PHP's
 * max_input_vars. unpackFields() of InputfieldSwiperSlider turns them back into single fields.
 *
 * tests/fixtures/pack-contract.json is shared with the JavaScript test (tests/jstests/inputfield-pack.test.js): the
 * JavaScript test checks that the form is packed exactly like this, this test that the server reads it.
 */
final class PackedFieldsTest extends TestCase
{
    use SeedsSlider;
    use SubmitsSlideForm;

    private \ProcessWire\Page $page;

    /** @var array */
    private array $contract;

    protected function setUp(): void
    {
        $template = $this->createSliderTemplate();
        $this->page = $this->createSliderPage($template);
        $field = $this->fieldName;
        $this->page->$field->add($this->makeImage(800, 400));
        $this->page->save($field);
        $this->contract = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/pack-contract.json'), true);
    }

    protected function tearDown(): void
    {
        foreach (array_keys($_POST) as $key) {
            if (strpos((string) $key, 'swiper_') === 0) unset($_POST[$key]);
        }
        $this->removeSeeds();
    }

    private function id(): string
    {
        $slide = $this->page->{$this->fieldName}->first();
        return $this->slideId($this->makeInputfield(), $slide);
    }

    /** The packed values of the contract for this slide */
    private function packed(string $id): array
    {
        $out = [];
        foreach ($this->contract['packed'] as $name => $value) $out[str_replace('{id}', $id, $name)] = $value;
        return $out;
    }

    private function unpack($json, string $id): \ProcessWire\WireInputData
    {
        $input = new \ProcessWire\WireInputData();
        $method = new \ReflectionMethod($this->makeInputfield(), 'unpackFields');
        $method->setAccessible(true);
        $method->invoke($this->makeInputfield(), $input, $json, $id);
        return $input;
    }

    public function testSingleFieldsAreSetAsIfTheyHadBeenSent(): void
    {
        $id = $this->id();
        $input = $this->unpack(json_encode($this->packed($id)), $id);
        $this->assertSame('1.5', $input->get("swiper_tl_{$id}_blk1_start"));
        $this->assertSame('center', $input->get("swiper_alignel_{$id}_blk1"));
        $this->assertSame('1', $input->get("swiper_noanim_{$id}_blk1"));
    }

    public function testNestedFieldsBecomeArrays(): void
    {
        $id = $this->id();
        $input = $this->unpack(json_encode($this->packed($id)), $id);
        $expected = [1 => ['label' => 'Go', 'url' => 'https://example.com/?a=1&b=2'], 2 => ['label' => '']];
        // WireInputData does not keep nested arrays; the Inputfield reads them from $_POST (see the fallback in the module)
        $this->assertEquals($expected, $_POST["swiper_btn_$id"], 'nested fields are in $_POST');
        $this->assertEquals([2 => ['name' => 'star']], $_POST["swiper_ico_$id"]);
        $this->assertNull($input->get("swiper_btn_$id") ?: null, 'not as single fields');
    }

    public function testNamesOfOtherSlidesAndOtherFieldsAreIgnored(): void
    {
        $id = $this->id();
        $input = $this->unpack(json_encode([
            "swiper_tl_{$id}_blk1_start" => '2',
            'swiper_tl_other_blk1_start' => '3',   // another slide
            "title_$id" => 'x',                    // not a field of the module
            "swiper_ok_$id" => ['a'],              // not a scalar
        ]), $id);
        $this->assertSame('2', $input->get("swiper_tl_{$id}_blk1_start"));
        $this->assertNull($input->get('swiper_tl_other_blk1_start'));
        $this->assertNull($input->get("title_$id"));
        $this->assertNull($input->get("swiper_ok_$id"));
    }

    public function testBrokenJsonChangesNothing(): void
    {
        $id = $this->id();
        foreach (['', 'not json', '"text"', '12', 'null'] as $json) {
            $input = $this->unpack($json, $id);
            $this->assertSame([], $input->getArray(), "input: $json");
        }
    }

    public function testASlideSavedFromPackedFieldsGetsItsButtonsAndSettings(): void
    {
        $id = $this->id();
        $input = new \ProcessWire\WireInputData();
        $input->set("swiper_present_$id", '1');
        $input->set("swiper_btn_present_$id", '1');
        $input->set("swiper_pack_$id", json_encode([
            "swiper_btn_{$id}[1][label]" => 'Packed button',
            "swiper_btn_{$id}[1][url]" => 'https://example.com/packed',
            "swiper_alignel_{$id}_blk1" => 'center',
        ]));

        $inputfield = $this->makeInputfield();
        $slide = $this->page->{$this->fieldName}->first();
        $process = new \ReflectionMethod($inputfield, '___processInputFile');
        $process->setAccessible(true);
        $process->invoke($inputfield, $input, $slide, 0);
        $this->page->save($this->fieldName);

        $saved = $this->reloadPage($this->page)->{$this->fieldName}->first();
        $buttons = $saved->getButtons();
        $this->assertCount(1, $buttons);
        $this->assertSame('Packed button', $buttons[0]->label);
        $this->assertSame('https://example.com/packed', $buttons[0]->href);
        $this->assertSame('center', $saved->elementAlign('blk1'));
    }

    public function testWithoutAPackedFieldSingleFieldsStillWork(): void
    {
        // older forms and AJAX requests send the single fields
        $slide = $this->submit(['alignel_{id}_blk1' => 'right']);
        $this->assertSame('right', $slide->elementAlign('blk1'));
    }
}
