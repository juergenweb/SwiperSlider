<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;
use ProcessWire\SwiperSlide;

/**
 * Width steps of the image variants (srcset)
 */
final class SwiperSlideImageStepsTest extends TestCase {

    public function testSmallLogoGetsTwoVariants() {
        $this->assertSame(array(480, 800), SwiperSlide::imageSteps(350, 1600));
    }

    public function testOriginalIsKeptWhenAlreadySmall() {
        $this->assertSame(array(), SwiperSlide::imageSteps(350, 500));
    }

    public function testOnlyVariantsClearlySmallerThanTheOriginal() {
        $this->assertSame(array(480), SwiperSlide::imageSteps(350, 600));
    }

    public function testLargeDisplayWidthIsLimitedToTheLastStep() {
        $this->assertSame(array(1280, 1920), SwiperSlide::imageSteps(1200, 3000));
        $this->assertSame(array(1920), SwiperSlide::imageSteps(5000, 8000));
    }
}
