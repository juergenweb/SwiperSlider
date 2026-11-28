<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

/**
 * Creates a throw-away field, template and page for a test and removes them again.
 *
 * Everything is named "swiperslider-test-..." so that left-overs of an interrupted run can be found
 * (Setup > Fields / Templates, and the page tree below the home page).
 */
trait SeedsSlider
{
    /** @var string Name of the test field */
    private string $fieldName = '';

    /** @var int[] ids of created pages */
    private array $createdPageIds = [];

    /** @var string[] paths of created temporary files */
    private array $tempFiles = [];

    private function api(string $name)
    {
        return \SwiperSliderTestWire::api($name);
    }

    /**
     * Field (of the SwiperSlider type), fieldgroup and template
     */
    protected function createSliderTemplate(): \ProcessWire\Template
    {
        $suffix = substr(md5(uniqid('', true)), 0, 8);
        $this->fieldName = 'swiperslider_test_' . $suffix;

        $field = new \ProcessWire\Field();
        $field->type = $this->api('modules')->get('FieldtypeSwiperSlider');
        $field->name = $this->fieldName;
        $field->label = 'swiperslider-test-' . $suffix;
        $field->save();

        $fieldgroup = new \ProcessWire\Fieldgroup();
        $fieldgroup->name = 'swiperslider-test-' . $suffix;
        $fieldgroup->add($this->api('fields')->get('title'));
        $fieldgroup->add($field);
        $fieldgroup->save();

        $template = new \ProcessWire\Template();
        $template->name = 'swiperslider-test-' . $suffix;
        $template->fieldgroup = $fieldgroup;
        $template->save();

        return $template;
    }

    protected function createSliderPage(\ProcessWire\Template $template): \ProcessWire\Page
    {
        $page = new \ProcessWire\Page();
        $page->template = $template;
        $page->parent = $this->api('pages')->get('/');
        $page->title = 'swiperslider-test-' . substr(md5(uniqid('', true)), 0, 8);
        $page->save();
        $this->createdPageIds[] = (int) $page->id;
        return $page;
    }

    /**
     * Writes a PNG file of the given size into the temp folder and returns its path
     */
    protected function makeImage(int $width, int $height): string
    {
        $path = sys_get_temp_dir() . '/swiperslider-test-' . substr(md5(uniqid('', true)), 0, 8) . '.png';
        $im = imagecreatetruecolor($width, $height);
        imagefilledrectangle($im, 0, 0, $width, $height, imagecolorallocate($im, 40, 120, 200));
        imagepng($im, $path);
        imagedestroy($im);
        $this->tempFiles[] = $path;
        return $path;
    }

    /**
     * Page again from the database (nothing from the cache)
     */
    protected function reloadPage(\ProcessWire\Page $page): \ProcessWire\Page
    {
        $this->api('pages')->uncacheAll();
        return $this->api('pages')->getFresh((int) $page->id);
    }

    protected function removeSeeds(): void
    {
        $pages = $this->api('pages');
        foreach($this->createdPageIds as $id) {
            $page = $pages->get($id);
            if($page && $page->id) $page->delete(true);
        }
        $this->createdPageIds = [];

        if($this->fieldName !== '') {
            $suffix = substr($this->fieldName, strlen('swiperslider_test_'));
            $template = $this->api('templates')->get('swiperslider-test-' . $suffix);
            if($template) $this->api('templates')->delete($template);
            $fieldgroup = $this->api('fieldgroups')->get('swiperslider-test-' . $suffix);
            if($fieldgroup) $this->api('fieldgroups')->delete($fieldgroup);
            $field = $this->api('fields')->get($this->fieldName);
            if($field) $this->api('fields')->delete($field);
            $this->fieldName = '';
        }

        foreach($this->tempFiles as $file) {
            if(is_file($file)) @unlink($file);
        }
        $this->tempFiles = [];
    }
}
