<?php namespace ProcessWire;

/**
 * Default slider wrapper markup.
 *
 * To customize, copy this file to /site/templates/SwiperSlider/slider.php.
 *
 * Variables available:
 * @var SwiperSliderRenderer $renderer
 * @var string $sliderId Unique element ID
 * @var string $sliderClass CSS classes for the wrapper
 * @var string $sliderLabel Accessible name of the carousel
 * @var string $slidesHtml Rendered slides (output as-is)
 * @var array $swiperConfig Options passed to Swiper as JSON
 * @var bool $showNavigation
 * @var bool $showPagination
 * @var array $options All effective options
 */

// Text size on small screens (field setting, percent) as a CSS custom property
$mobileScale = rtrim(rtrim(sprintf('%.2F', max(30, min(100, (int) $options['mobileFontScale'])) / 100), '0'), '.');
// Proportional text size on small screens: phone width (390) / design width of the layout, never above 1
$mobileAuto = rtrim(rtrim(sprintf('%.3F', min(1, 390 / max(320, min(3000, (int) ($options['previewWidth'] ?? 0) ?: 1440)))), '0'), '.');
$configJson = $renderer->esc(json_encode($swiperConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
?>
<section id="<?= $renderer->esc($sliderId) ?>" class="<?= $renderer->esc($sliderClass) ?>" data-mobile-bp="<?= max(1, (int) $options['mobileBreakpoint']) ?>" data-design-width="<?= max(320, min(3000, (int) ($options['previewWidth'] ?? 0) ?: 1440)) ?>" style="--swiper-slider-mobile-scale:<?= $mobileScale ?>;--swiper-slider-mobile-auto:<?= $mobileAuto ?>" aria-roledescription="carousel" aria-label="<?= $renderer->esc($sliderLabel) ?>">
	<div class="swiper" data-swiper-config="<?= $configJson ?>">
		<div class="swiper-wrapper">
			<?= $slidesHtml ?>
		</div>
		<?php if($showPagination): ?>
			<div class="swiper-pagination"></div>
		<?php endif; ?>
		<?php if($showNavigation): ?>
			<div class="swiper-button-prev"></div>
			<div class="swiper-button-next"></div>
		<?php endif; ?>
	</div>
</section>
