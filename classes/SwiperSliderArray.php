<?php namespace ProcessWire;

/**
 * Value of a FieldtypeSwiperSlider field.
 *
 * IMPORTANT: Iterating this object (foreach) returns every file stored in the field,
 * including unpublished slides and the helper files used as mobile images. That is
 * deliberate: the core uses the same iteration to save the field, so filtering it would
 * silently delete data on the next $page->save().
 *
 * For frontend output use:
 *   $page->slider->render()    ready-made markup
 *   $page->slider->slides()    published slides only (array of SwiperSlide)
 *   $page->slider->all()       all slides including unpublished (no mobile helper files)
 */
class SwiperSliderArray extends Pageimages {

	/**
	 * Prefix of the field settings holding the default options (e.g. "sw_effect")
	 */
	const FIELD_PREFIX = 'sw_';

	/**
	 * Default options. Field settings override these, render() arguments override both.
	 *
	 * @return array
	 */
	public static function defaultOptions() {
		return array(
			// Swiper behavior
			'effect' => 'slide',
			'speed' => 600,
			'loop' => true,
			'autoplay' => true,
			'autoplayDelay' => 5000,
			'pauseOnHover' => true,
			'navigation' => true,
			'showPagination' => true, // false = no pagination at all
			'pagination' => 'bullets', // type: bullets, fraction, progressbar ("none" is still understood)
			'arrowStyle' => 'dark', // dark, light, bare-light, bare-dark
			'pagSize' => 'm', // size of the pagination: s, m, l
			'pagStyle' => 'dark', // dark, light, bare-light, bare-dark
			'arrowSize' => 'm', // size of the prev/next arrows: s, m, l
			'arrowSizeMobile' => '60', // size of the arrows below 768px in percent of the normal size: 100, 85, 75, 60, 50
			'hideNavMobile' => false, // no prev/next arrows on small screens
			'hidePagMobile' => false, // no pagination on small screens
			'slidesPerView' => 1.0, // decimals allowed (1.5 = one slide and a half)
			'slidesPerViewTablet' => 0.0, // 0 = same as slidesPerView (breakpoint 768px)
			'slidesPerViewDesktop' => 0.0, // 0 = same as previous (breakpoint 1200px)
			'centeredSlides' => false, // active slide in the middle, neighbours peek in
			'spaceBetween' => 0,
			'keyboard' => true,
			'grabCursor' => true,
			'allowTouchMove' => true, // false = no swiping or dragging, only arrows, bullets, keyboard and autoplay
			// Images
			'imageWidths' => '480,768,1200,1920',
			'imageRatio' => '3:1', // empty = keep original ratio
			'mobileWidths' => '480,768',
			'mobileRatio' => '4:3', // empty = keep original ratio
			'mobileBreakpoint' => 767,
			'webp' => false,
			'sizes' => '100vw',
			// Admin content options
			'maxButtons' => 3, // 0 = unlimited
			'maxBlocks' => 4, // text blocks (rich text editors) per slide, 1-8
			'mobileFontScale' => 70, // percent, text blocks are scaled to this size on small screens (30-100)
			'fontsFolder' => 'assets/SwiperSlider/fonts', // relative to /site/, fonts in it are available without further steps
			'fontsEnabled' => array(), // fonts found by the site search that were ticked (signatures, see SwiperSliderFonts)
			'colorPalette' => "White|#ffffff\nBlack|#000000\nAccent|#e8423a\nLightgreen|#adc743\nDarkgreen|#899c40\nDarkestgreen|#11492c\nDarkgrey|#555353\nBeige|#edf7c7", // Name|#rrggbb, one per line: backgrounds and text colors
			'bgPadding' => 16, // px, default padding of a text background
			'bgRadius' => 8, // px, default corner radius of a text background
			'fontSizes' => '12,14,16,18,20,24,28,32,40,48,56,64,72,96', // editor font size list (px)
			'fontFamilies' => "Arial|Arial, Helvetica, sans-serif\nGeorgia|Georgia, serif\nTimes New Roman|'Times New Roman', Times, serif\nVerdana|Verdana, Geneva, sans-serif\nCourier New|'Courier New', monospace", // Label|CSS font-family, one per line
			'previewWidth' => 1440, // admin preview: design width (px) of the desktop view
			// Markup (not stored in the field)
			'headingLevel' => 2,
			'label' => '',
			'class' => '',
			'id' => '',
			'view' => 'slider',
		);
	}

	/**
	 * Settings that may be left empty on purpose although their default is not empty
	 * (ProcessWire does not store empty values, so "not stored" is read as "empty" once the settings were saved)
	 */
	const EMPTY_ALLOWED = array('imageRatio', 'mobileRatio');

	/**
	 * Stored value of a field setting, or null when the setting was never saved
	 *
	 * @param Field $field
	 * @param string $key Option name without prefix
	 * @return mixed
	 */
	public static function storedValue($field, $key) {
		$value = $field->get(self::FIELD_PREFIX . $key);
		// Cleared on purpose: the other settings of the form are stored (the effect always is), this one is not
		if($value === null && in_array($key, self::EMPTY_ALLOWED, true) && $field->get(self::FIELD_PREFIX . 'effect') !== null) $value = '';
		return $value;
	}

	/**
	 * Per the WireArray interface, return a blank slide
	 *
	 * @return SwiperSlide
	 */
	public function makeBlankItem() {
		return $this->wire(new SwiperSlide($this, ''));
	}

	/**
	 * Add an item. Strings (file names) become SwiperSlide instead of plain Pageimage.
	 *
	 * @param string|Pagefile $item
	 * @return $this
	 */
	public function add($item) {
		if(is_string($item)) $item = $this->wire(new SwiperSlide($this, $item));
		return Pagefiles::add($item);
	}

	/**
	 * Get slides (without the mobile helper files)
	 *
	 * @param bool $publishedOnly Default true
	 * @return SwiperSlide[]
	 */
	public function slides($publishedOnly = true) {
		$slides = array();
		foreach($this as $item) {
			if(!$item instanceof SwiperSlide) continue;
			if($item->isAuxFile()) continue;
			if($publishedOnly && !$item->isPublished()) continue;
			$slides[] = $item;
		}
		return $slides;
	}

	/**
	 * Get all slides including unpublished ones
	 *
	 * @return SwiperSlide[]
	 */
	public function all() {
		return $this->slides(false);
	}

	/**
	 * Get published slides (alias of slides())
	 *
	 * @return SwiperSlide[]
	 */
	public function published() {
		return $this->slides(true);
	}

	/**
	 * Get the effective options: defaults < field settings < $override
	 *
	 * @param array $override
	 * @return array
	 */
	public function getOptions(array $override = array()) {

		$options = self::defaultOptions();
		$field = $this->getField();

		if($field) {
			foreach($options as $key => $default) {
				$value = self::storedValue($field, $key);
				if($value === null) continue;
				if(is_bool($default)) $value = (bool) (int) $value;
				else if(is_int($default)) $value = (int) $value;
				else if(is_float($default)) $value = (float) str_replace(',', '.', (string) $value);
				$options[$key] = $value;
			}
		}

		if(empty($options['showPagination'])) $options['pagination'] = 'none';

		return array_merge($options, $override);
	}

	/**
	 * Render the slider markup
	 *
	 * @param array $options Overrides for this call. See defaultOptions() for the keys.
	 * @return string
	 */
	public function render(array $options = array()) {
		$renderer = $this->wire(new SwiperSliderRenderer($this, $this->getOptions($options)));
		return $renderer->render();
	}
}
