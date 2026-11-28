<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSlide;

/**
 * Base class for tests of SwiperSlide: a slide without ProcessWire, its data set directly
 */
abstract class SwiperSlideTestCase extends TestCase
{
    /**
     * @param array $filedata Slide data by key, e.g. array('layout' => array(...), 'bg' => array(...))
     */
    protected function makeSlide(array $filedata): SwiperSlide
    {
        $slide = (new \ReflectionClass(SwiperSlide::class))->newInstanceWithoutConstructor();
        $slide->filedataValues = $filedata;
        return $slide;
    }
}
