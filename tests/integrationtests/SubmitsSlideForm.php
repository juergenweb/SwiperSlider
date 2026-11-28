<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use ProcessWire\SwiperSlide;

/**
 * Simulates saving the form of a slide in the admin (needs SeedsSlider and a $page with one slide)
 */
trait SubmitsSlideForm
{
    private function makeInputfield(): \ProcessWire\Inputfield
    {
        $field = $this->fieldName;
        $inputfield = $this->api('modules')->get('InputfieldSwiperSlider');
        $inputfield->attr('name', $field);
        $inputfield->set('hasField', $this->api('fields')->get($field));
        $inputfield->set('hasPage', $this->page);
        $inputfield->attr('value', $this->page->$field);
        return $inputfield;
    }

    /**
     * The id used in the names of the form fields of a slide (depends on the name of the Inputfield)
     */
    private function slideId(\ProcessWire\Inputfield $inputfield, SwiperSlide $slide): string
    {
        $method = new \ReflectionMethod($inputfield, 'pagefileId');
        $method->setAccessible(true);
        return (string) $method->invoke($inputfield, $slide);
    }

    /**
     * Sends form values for the first slide through the Inputfield, saves the page and returns the slide read again from the database
     *
     * @param array $values Field name => value. "layout" means "swiper_layout_<id>"; a name with {id} is used as it is
     *                      (the id is inserted), e.g. "alignel_{id}_blk1" means "swiper_alignel_<id>_blk1"
     */
    private function submit(array $values, bool $present = true): SwiperSlide
    {
        $field = $this->fieldName;
        $slide = $this->page->$field->first();

        $inputfield = $this->makeInputfield();
        $id = $this->slideId($inputfield, $slide);

        $input = new \ProcessWire\WireInputData();
        if($present) $input->set("swiper_present_$id", '1');
        $postKeys = [];
        foreach($values as $name => $value) {
            $fieldName = strpos($name, '{id}') !== false ? 'swiper_' . str_replace('{id}', $id, $name) : "swiper_{$name}_$id";
            $input->set($fieldName, $value);
            if(is_array($value)) {
                // Nested arrays (buttons, icons) are also read from $_POST by the Inputfield
                $_POST[$fieldName] = $value;
                $postKeys[] = $fieldName;
            }
        }

        $process = new \ReflectionMethod($inputfield, '___processInputFile');
        $process->setAccessible(true);
        try {
            $process->invoke($inputfield, $input, $slide, 0);
        } finally {
            foreach($postKeys as $key) unset($_POST[$key]);
        }

        $this->page->save($field);
        // The next submit starts from what is in the database
        $this->page = $this->reloadPage($this->page);
        return $this->page->$field->first();
    }
}
