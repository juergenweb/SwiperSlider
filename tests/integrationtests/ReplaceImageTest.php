<?php

declare(strict_types=1);

namespace SwiperSlider\Tests\Integration;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSlide;

/**
 * "Replace image": the new file takes the place of the file of a slide (same name, same settings).
 *
 * The upload itself (PHP's move_uploaded_file) cannot be made on the command line, so the test puts the file into the
 * destination folder, as the upload would, and calls the step after it (replaceSlideFile).
 */
final class ReplaceImageTest extends TestCase
{
    use SeedsSlider;

    private \ProcessWire\Page $page;

    protected function setUp(): void
    {
        $template = $this->createSliderTemplate();
        $this->page = $this->createSliderPage($template);
        $field = $this->fieldName;
        $this->page->$field->add($this->makeImage(800, 400));
        $this->page->save($field);
        $this->page->$field->first()->filedata('blk1', '<p>Stays</p>');
        $this->page->save($field);
        $this->page = $this->reloadPage($this->page);
    }

    protected function tearDown(): void
    {
        $this->removeSeeds();
    }

    private function slide(): SwiperSlide
    {
        $field = $this->fieldName;
        return $this->page->$field->first();
    }

    private function inputfield(SwiperSlide $slide): \ProcessWire\Inputfield
    {
        $field = $this->fieldName;
        $inputfield = $this->api('modules')->get('InputfieldSwiperSlider');
        $inputfield->attr('name', $field);
        $inputfield->set('hasField', $this->api('fields')->get($field));
        $inputfield->set('hasPage', $this->page);
        $inputfield->attr('value', $this->page->$field);
        // the folder the upload goes to (the files folder of the page)
        $inputfield->set('destinationPath', $slide->pagefiles->path);
        return $inputfield;
    }

    /** The step after the upload: returns whether the file was replaced and the Inputfield (for its errors) */
    private function replace(SwiperSlide $slide, string $uploadName, string $content): array
    {
        $inputfield = $this->inputfield($slide);
        $path = $slide->pagefiles->path . $uploadName;
        file_put_contents($path, $content);
        $method = new \ReflectionMethod($inputfield, 'replaceSlideFile');
        $method->setAccessible(true);
        $ok = $method->invoke($inputfield, $slide, '1', $uploadName);
        return [$ok, $inputfield, $path];
    }

    private function pngBytes(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);
        return $bytes;
    }

    private function jpgBytes(int $w, int $h): string
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagejpeg($im);
        $bytes = (string) ob_get_clean();
        imagedestroy($im);
        return $bytes;
    }

    public function testTheNewImageTakesThePlaceOfTheOldOne(): void
    {
        $slide = $this->slide();
        $name = $slide->basename;
        $this->assertSame(800, getimagesize($slide->filename())[0]);

        [$ok, $inputfield, $upload] = $this->replace($slide, 'new-upload.png', $this->pngBytes(400, 200));

        $this->assertTrue($ok);
        $this->assertCount(0, $inputfield->getErrors());
        $this->assertFileDoesNotExist($upload, 'the upload is moved, not copied');
        $this->assertSame([400, 200], array_slice(getimagesize($slide->filename()), 0, 2));

        $page = $this->reloadPage($this->page);
        $field = $this->fieldName;
        $this->assertCount(1, $page->$field->all(), 'no second image');
        $this->assertSame($name, $page->$field->first()->basename, 'the name stays');
        $this->assertSame([1 => '<p>Stays</p>'], $page->$field->first()->getBlocks(), 'the settings stay');
    }

    public function testResizedCopiesOfTheOldImageAreRemoved(): void
    {
        $slide = $this->slide();
        $variation = $slide->width(300);
        $this->assertFileExists($variation->filename());
        $variationFile = $variation->filename();

        [$ok] = $this->replace($slide, 'new-upload.png', $this->pngBytes(400, 200));

        $this->assertTrue($ok);
        $this->assertFileDoesNotExist($variationFile, 'a copy of the old image would show the old picture');
    }

    public function testAnotherFileTypeIsRefusedAndTheOldImageStays(): void
    {
        $slide = $this->slide();
        $before = md5_file($slide->filename());

        [$ok, $inputfield, $upload] = $this->replace($slide, 'new-upload.jpg', $this->jpgBytes(400, 200));

        $this->assertFalse($ok);
        $this->assertGreaterThan(0, count($inputfield->getErrors()));
        $this->assertSame($before, md5_file($slide->filename()));
        $this->assertFileDoesNotExist($upload, 'the refused file is removed');
    }

    public function testAFileThatIsNoImageIsRefused(): void
    {
        $slide = $this->slide();
        $before = md5_file($slide->filename());

        [$ok, $inputfield, $upload] = $this->replace($slide, 'fake.png', 'this is text, not a picture');

        $this->assertFalse($ok);
        $this->assertGreaterThan(0, count($inputfield->getErrors()));
        $this->assertSame($before, md5_file($slide->filename()));
        $this->assertFileDoesNotExist($upload);
    }

    public function testASvgIsNotAcceptedInPlaceOfAPng(): void
    {
        $slide = $this->slide();
        $before = md5_file($slide->filename());

        [$ok] = $this->replace($slide, 'logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');

        $this->assertFalse($ok);
        $this->assertSame($before, md5_file($slide->filename()));
    }

    public function testJpegAndJpgAreTheSameType(): void
    {
        $field = $this->fieldName;
        $jpg = sys_get_temp_dir() . '/swiperslider-test-' . substr(md5(uniqid('', true)), 0, 8) . '.jpg';
        file_put_contents($jpg, $this->jpgBytes(800, 400));
        $this->tempFiles[] = $jpg;
        $this->page->$field->add($jpg);
        $this->page->save($field);
        $this->page = $this->reloadPage($this->page);
        $slide = $this->page->$field->last();
        $this->assertSame('jpg', strtolower((string) $slide->ext()));

        [$ok, $inputfield] = $this->replace($slide, 'new-upload.jpeg', $this->jpgBytes(300, 150));

        $this->assertTrue($ok);
        $this->assertCount(0, $inputfield->getErrors());
        $this->assertSame(300, getimagesize($slide->filename())[0]);
    }
}
