<?php namespace ProcessWire;

/**
 * FieldtypeSwiperSlider
 *
 * Stores any number of slides on a page. Built on top of FieldtypeImage: image upload,
 * file handling, resizing and focus point come from the core. The slide data (texts,
 * buttons, layout, publish state) is stored as JSON in the "filedata" column of the
 * field table.
 *
 * Field settings use the prefix "sw_" (see SwiperSliderArray::defaultOptions()).
 */
class FieldtypeSwiperSlider extends FieldtypeImage {

	/**
	 * @return array
	 */
	public static function getModuleInfo() {
		return array(
			'title' => 'Swiper Slider',
			'version' => 100,
			'summary' => 'Field that stores slides (image, multilingual texts and buttons) for the Swiper based slider.',
			'icon' => 'sliders',
			'installs' => array('InputfieldSwiperSlider'),
		);
	}

	public function __construct() {
		parent::__construct();
		$this->wire()->classLoader->addNamespace('ProcessWire', __DIR__ . '/classes/');
	}

	/**
	 * Get a blank value: a slide collection bound to the page
	 *
	 * @param Page $page
	 * @param Field $field
	 * @return SwiperSliderArray
	 */
	public function getBlankValue(Page $page, Field $field) {
		$this->ensureFileSchema($field);
		/** @var SwiperSliderArray $slides */
		$slides = $this->wire(new SwiperSliderArray($page));
		$slides->setField($field);
		$slides->setTrackChanges(true);
		return $slides;
	}

	/**
	 * Make sure the "filedata" column is used for this field
	 *
	 * FieldtypeFile only writes the columns whose flag is set in the field's "fileSchema"
	 * setting. For a brand new field these flags are still 0 until the field settings are
	 * saved a second time, so everything stored in filedata (headline, text, buttons,
	 * published state, mobile image) would silently not be saved. The table of this field
	 * is always created with these columns, so the flags can safely be set right away.
	 *
	 * The "tags" flag is deliberately left alone: its column only exists when tags are enabled.
	 *
	 * @param Field $field
	 */
	protected function ensureFileSchema(Field $field) {
		$needed = self::fileSchemaDate | self::fileSchemaFiledata | self::fileSchemaFilesize;
		$current = (int) $field->get('fileSchema');
		if(($current & $needed) !== $needed) {
			$field->set('fileSchema', $current | $needed);
		}
	}

	/**
	 * Same as the parent, but with the file schema flags ensured (see ensureFileSchema())
	 *
	 * @param Field $field
	 * @return array
	 */
	public function getDatabaseSchema(Field $field) {
		$this->ensureFileSchema($field);
		return parent::getDatabaseSchema($field);
	}

	/**
	 * Convert the slides to a value for the database
	 *
	 * @param Page $page
	 * @param Field $field
	 * @param Pagefiles|mixed $value
	 * @return array
	 */
	public function ___sleepValue(Page $page, Field $field, $value) {
		$this->ensureFileSchema($field);
		return parent::___sleepValue($page, $field, $value);
	}

	/**
	 * Create the item class for files loaded from the database
	 *
	 * @param Pagefiles $pagefiles
	 * @param string $filename
	 * @return SwiperSlide
	 */
	protected function getBlankPagefile(Pagefiles $pagefiles, $filename) {
		return $this->wire(new SwiperSlide($pagefiles, $filename));
	}

	/**
	 * Default file extensions for new fields
	 *
	 * @return string
	 */
	protected function getDefaultFileExtensions() {
		return 'jpg jpeg gif png webp';
	}

	/**
	 * Field setup options offered when creating a field of this type
	 *
	 * Removes the single/multiple presets of the image field, a slider always holds many slides.
	 *
	 * @return array
	 */
	public function ___getFieldSetups() {
		return array();
	}

	/**
	 * Field configuration: core file settings plus the Swiper defaults
	 *
	 * @param Field $field
	 * @return InputfieldWrapper
	 */
	public function ___getConfigInputfields(Field $field) {

		$inputfields = parent::___getConfigInputfields($field);
		$cssFile = __DIR__ . '/assets/admin/FieldSettings.css';
		$this->wire()->config->styles->add($this->wire()->config->urls->get('SwiperSlider') . 'assets/admin/FieldSettings.css?v=' . (is_file($cssFile) ? filemtime($cssFile) : 1));
		$modules = $this->wire()->modules;
		$defaults = SwiperSliderArray::defaultOptions();
		$p = SwiperSliderArray::FIELD_PREFIX;

		/** Read a stored setting, falling back to the default */
		$val = function($key) use ($field, $defaults, $p) {
			$v = SwiperSliderArray::storedValue($field, $key);
			return $v === null ? $defaults[$key] : $v;
		};

		/** Color of a fieldset (class SwiperCfg--NAME, see assets/admin/FieldSettings.css); the settings inside inherit it */
		$color = function(Inputfield $f, $name, $extra = 'top') {
			$classes = 'SwiperCfg SwiperCfg--' . $name . ($extra ? ' SwiperCfg--' . $extra : '');
			$f->set('wrapClass', trim((string) $f->get('wrapClass') . ' ' . $classes));
		};

		/** @var InputfieldFieldset $set */
		$set = $modules->get('InputfieldFieldset');
		$color($set, 'slate');
		$set->label = $this->_('Slider behavior');
		$set->description = $this->_('Defaults for this field. Every value can be overridden when calling render().');
		$set->icon = 'sliders';
		$set->collapsed = Inputfield::collapsedYes;

		/** Small group inside the fieldset: own heading and icon, always open */
		$group = function($label, $icon, $colorName) use ($modules, $set, $color) {
			/** @var InputfieldFieldset $g */
			$g = $modules->get('InputfieldFieldset');
			$color($g, $colorName, 'group');
			$g->label = $label;
			$g->icon = $icon;
			$set->add($g);
			return $g;
		};

		// 1. Transition
		$g1 = $group($this->_('Transition'), 'exchange', 'blue');
		$this->addSelect($g1, $p . 'effect', $this->_('Transition effect'), $val('effect'), array(
			'slide' => $this->_('Slide'),
			'fade' => $this->_('Fade'),
			'cube' => $this->_('Cube'),
			'coverflow' => $this->_('Coverflow'),
			'flip' => $this->_('Flip'),
			'cards' => $this->_('Cards'),
			'creative-zoom' => $this->_('Creative: Zoom'),
			'creative-stack' => $this->_('Creative: Stack'),
			'creative-tilt' => $this->_('Creative: Tilt'),
		), 34);
		$this->addInteger($g1, $p . 'speed', $this->_('Transition speed (ms)'), $val('speed'), 33, 0, 10000);
		$this->addCheckbox($g1, $p . 'loop', $this->_('Loop'), $val('loop'), 33);

		// 2. Automatic change (delay and pause only matter with autoplay)
		$g2 = $group($this->_('Automatic change'), 'play-circle', 'green');
		$this->addCheckbox($g2, $p . 'autoplay', $this->_('Autoplay'), $val('autoplay'), 34);
		$f = $this->addInteger($g2, $p . 'autoplayDelay', $this->_('Autoplay delay (ms)'), $val('autoplayDelay'), 33, 1000, 60000);
		$f->showIf = $p . 'autoplay=1';
		$f = $this->addCheckbox($g2, $p . 'pauseOnHover', $this->_('Pause on hover'), $val('pauseOnHover'), 33);
		$f->showIf = $p . 'autoplay=1';

		// 3. Navigation (arrows)
		$g3a = $group($this->_('Navigation'), 'arrows-h', 'teal');
		$this->addYesNo($g3a, $p . 'navigation', $this->_('Show prev/next arrows'), $val('navigation'), 25);
		$f = $this->addSelect($g3a, $p . 'arrowStyle', $this->_('Arrow design'), $val('arrowStyle'), array(
			'dark' => $this->_('Dark (dark background, white symbol)'),
			'light' => $this->_('Light (light background, dark symbol)'),
			'bare-light' => $this->_('Light symbol only (no background)'),
			'bare-dark' => $this->_('Dark symbol only (no background)'),
			'strip-dark' => $this->_('Light symbol on a dark transparent strip'),
			'strip-light' => $this->_('Dark symbol on a light transparent strip'),
		), 25);
		$f->showIf = $p . 'navigation=1';
		$f->required = true;
		$f = $this->addSelect($g3a, $p . 'arrowSize', $this->_('Arrow size'), $val('arrowSize'), array(
			's' => $this->_('Small'),
			'm' => $this->_('Medium'),
			'l' => $this->_('Large'),
		), 25);
		$f->showIf = $p . 'navigation=1';
		$f->required = true;
		$f = $this->addSelect($g3a, $p . 'arrowSizeMobile', $this->_('Arrow size on small screens'), $val('arrowSizeMobile'), array(
			'100' => $this->_('Same as on large screens (100 %)'),
			'85' => '85 %',
			'75' => '75 %',
			'60' => '60 %',
			'50' => '50 %',
		), 25);
		$f->showIf = $p . 'navigation=1';
		$f->required = true;
		$f = $this->addCheckbox($g3a, $p . 'hideNavMobile', $this->_('Hide prev/next arrows on small screens'), $val('hideNavMobile'), 25);
		$f->showIf = $p . 'navigation=1';

		// 4. Pagination
		$g3b = $group($this->_('Pagination'), 'ellipsis-h', 'pink');
		$this->addYesNo($g3b, $p . 'showPagination', $this->_('Show pagination'), ($val('showPagination') && $val('pagination') !== 'none') ? 1 : 0, 25);
		$f = $this->addSelect($g3b, $p . 'pagination', $this->_('Pagination type'), $val('pagination') === 'none' ? 'bullets' : $val('pagination'), array(
			'bullets' => $this->_('Bullets'),
			'fraction' => $this->_('Fraction (1 / 5)'),
			'progressbar' => $this->_('Progress bar'),
		), 25);
		$f->showIf = $p . 'showPagination=1';
		$f->required = true;
		$f = $this->addSelect($g3b, $p . 'pagSize', $this->_('Pagination size'), $val('pagSize'), array(
			's' => $this->_('Small'),
			'm' => $this->_('Medium'),
			'l' => $this->_('Large'),
		), 25);
		$f->showIf = $p . 'showPagination=1';
		$f->required = true;
		$f = $this->addSelect($g3b, $p . 'pagStyle', $this->_('Pagination design'), $val('pagStyle'), array(
			'dark' => $this->_('Dark (dark background, white symbol)'),
			'light' => $this->_('Light (light background, dark symbol)'),
			'bare-light' => $this->_('Light symbol only (no background)'),
			'bare-dark' => $this->_('Dark symbol only (no background)'),
			'strip-dark' => $this->_('Light symbol on a dark transparent strip'),
			'strip-light' => $this->_('Dark symbol on a light transparent strip'),
		), 25);
		$f->showIf = $p . 'showPagination=1';
		$f->required = true;
		$f = $this->addCheckbox($g3b, $p . 'hidePagMobile', $this->_('Hide pagination on small screens'), $val('hidePagMobile'), 25);
		$f->showIf = $p . 'showPagination=1';

		// 5. Controls
		$g3 = $group($this->_('Controls'), 'hand-pointer-o', 'violet');
		$this->addCheckbox($g3, $p . 'keyboard', $this->_('Keyboard control'), $val('keyboard'), 33);
		$this->addCheckbox($g3, $p . 'allowTouchMove', $this->_('Allow swiping and dragging'), $val('allowTouchMove'), 33);
		$this->addCheckbox($g3, $p . 'grabCursor', $this->_('Grab cursor'), $val('grabCursor'), 34);

		// 6. Visible slides
		$g4 = $group($this->_('Visible slides'), 'columns', 'orange');
		$this->addFloat($g4, $p . 'slidesPerView', $this->_('Slides per view (phones, basic value)'), $val('slidesPerView'), 25, 1, 10);
		$this->addFloat($g4, $p . 'slidesPerViewTablet', $this->_('Slides per view from 768px (tablet, 0 = same)'), $val('slidesPerViewTablet'), 25, 0, 10);
		$this->addFloat($g4, $p . 'slidesPerViewDesktop', $this->_('Slides per view from 1200px (desktop, 0 = same)'), $val('slidesPerViewDesktop'), 25, 0, 10);
		$this->addCheckbox($g4, $p . 'centeredSlides', $this->_('Center the active slide'), $val('centeredSlides'), 25);
		$this->addInteger($g4, $p . 'spaceBetween', $this->_('Space between slides (px)'), $val('spaceBetween'), 25, 0, 200);
		$inputfields->add($set);

		/** @var InputfieldFieldset $set */
		$set = $modules->get('InputfieldFieldset');
		$color($set, 'pink');
		$set->label = $this->_('Frontend images');
		$set->icon = 'picture-o';
		$set->collapsed = Inputfield::collapsedYes;

		$this->addText($set, $p . 'imageWidths', $this->_('Image widths (srcset)'), $val('imageWidths'), 50,
			$this->_('Comma separated pixel widths, e.g. 480,768,1200,1920'));
		$this->addText($set, $p . 'imageRatio', $this->_('Image ratio'), $val('imageRatio'), 50,
			$this->_('e.g. 3:1. Leave empty to keep the original ratio.'));
		$this->addText($set, $p . 'mobileWidths', $this->_('Mobile image widths'), $val('mobileWidths'), 50,
			$this->_('Widths of the image on small screens (separate mobile image or main image).'));
		$this->addText($set, $p . 'mobileRatio', $this->_('Mobile image ratio'), $val('mobileRatio'), 50,
			$this->_('e.g. 4:3. On small screens every slide is cropped to this ratio. Leave empty for no extra crop on small screens.'));
		$this->addInteger($set, $p . 'mobileBreakpoint', $this->_('Mobile breakpoint (max-width, px)'), $val('mobileBreakpoint'), 50, 200, 2000);
		$f = $this->addCheckbox($set, $p . 'webp', $this->_('Use WebP versions'), $val('webp'), 50);
		if(!SwiperSliderRenderer::webpSupported()) {
			$f->attr('checked', false);
			$f->attr('disabled', 'disabled');
			$f->notes = $this->_('Not available on this server: the image library (GD or ImageMagick) cannot create WebP images. Ask your hosting provider to enable WebP support in PHP. Until then the slider uses the normal image files.');
		} else {
			$f->notes = $this->_('WebP is a modern image format that is usually 25–35 % smaller than JPG or PNG at the same visual quality. When this is on, the slider shows the WebP version of every resized slide image (all sizes of the srcset), so the page loads faster, especially on mobile. ProcessWire creates the WebP files the first time they are needed and keeps them next to the other image variations; your original images stay as they are. Needs a server whose image library supports WebP (GD or ImageMagick). All current browsers can show WebP.');
		}
		$inputfields->add($set);

		/** @var InputfieldFieldset $set */
		$set = $modules->get('InputfieldFieldset');
		$color($set, 'indigo');
		$set->label = $this->_('Slide content');
		$set->icon = 'pencil';
		$set->collapsed = Inputfield::collapsedYes;

		$this->addInteger($set, $p . 'maxBlocks', $this->_('Text blocks per slide (1-8)'), $val('maxBlocks') ?: 4, 50, 1, 8);
		$this->addInteger($set, $p . 'maxButtons', $this->_('Maximum buttons per slide (0 = unlimited)'), $val('maxButtons'), 50, 0, 20);

		/** @var InputfieldTextarea $f */
		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', $p . 'colorPalette');
		$f->label = $this->_('Color palette');
		$f->description = $this->_('Colors offered for text backgrounds and in the text color button of the editors. One per line: Name|#rrggbb');
		$f->notes = $this->_('Backgrounds can additionally use any custom color. In the editors only these colors are offered for text.');
		$f->rows = 4;
		$f->attr('value', (string) $val('colorPalette'));
		$set->add($f);

		$this->addInteger($set, $p . 'bgPadding', $this->_('Background padding (px)'), $val('bgPadding'), 50, 0, 64);
		$this->addInteger($set, $p . 'bgRadius', $this->_('Background corner radius (px)'), $val('bgRadius'), 50, 0, 60);

		$f = $this->addInteger($set, $p . 'mobileFontScale', $this->_('Mobile text size (%)'), $val('mobileFontScale'), 100, 30, 100);
		$f->description = $this->_('On small screens (below 767px) text blocks and buttons are scaled to this size. 100 = no change. Each slide can override it per element in the mobile preview.');

		/** @var InputfieldText $f */
		$f = $modules->get('InputfieldText');
		$f->attr('name', $p . 'fontSizes');
		$f->label = $this->_('Font sizes in the editor (px)');
		$f->description = $this->_('Sizes offered by the font size dropdown of the text editors, comma separated.');
		$f->attr('value', (string) $val('fontSizes'));
		$set->add($f);

		/** @var InputfieldTextarea $f */
		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', $p . 'fontFamilies');
		$f->label = $this->_('Font families in the editor');
		$f->description = $this->_('Fonts offered by the font dropdown of the text editors. One per line: Label|CSS font-family');
		$f->notes = $this->_('Example: Poppins|Poppins, sans-serif. A font only shows in the frontend if your website loads it.');
		$f->rows = 6;
		$f->attr('value', (string) $val('fontFamilies'));
		$set->add($f);

		$inputfields->add($set);
		$inputfields->add($this->fontsFieldset($field, $val));

		/** @var InputfieldFieldset $set */
		$set = $modules->get('InputfieldFieldset');
		$color($set, 'cyan');
		$set->label = $this->_('Admin preview');
		$set->icon = 'eye';
		$set->collapsed = Inputfield::collapsedYes;

		$w = $this->addInteger($set, $p . 'previewWidth', $this->_('Desktop design width (px)'), $val('previewWidth') ?: 1440, 100, 320, 3000);
		$w->description = $this->_('The slider width at which the text has its full size. The admin preview is drawn this wide, and on the website the text shrinks proportionally when the slider is narrower (tablets, small windows). Set the width of the slider in your layout (e.g. its content column).');


		$inputfields->add($set);

		$this->addFieldNotes($inputfields);

		return $inputfields;
	}

	/**
	 * Short notice under and icon next to every setting of the field (what exactly is set there); fields that have a notice or an icon of their own keep it
	 *
	 * @param InputfieldWrapper $wrapper
	 */
	protected function addFieldNotes(InputfieldWrapper $wrapper) {
		$p = SwiperSliderArray::FIELD_PREFIX;
		$notes = array(
			'effect' => $this->_('How the slides change. Slide moves sideways, Fade cross-fades, Cube, Flip and Cards are 3D transitions, Coverflow and the Creative effects stack or tilt the slides. Fade, Cube, Flip and Cards are made for one slide per view.'),
			'speed' => $this->_('Duration of the change from one slide to the next, in milliseconds. 600 = 0.6 seconds, 0 = no animation.'),
			'loop' => $this->_('When on, the slider continues from the last slide to the first one and back without a stop. When off, it ends at the first and the last slide.'),
			'autoplay' => $this->_('Changes to the next slide automatically, without a click of the visitor.'),
			'autoplayDelay' => $this->_('How long a slide stays visible before the slider moves on, in milliseconds (5000 = 5 seconds). Only used with Autoplay.'),
			'pauseOnHover' => $this->_('Stops the automatic change while the mouse pointer is over the slider. Only used with Autoplay.'),
			'navigation' => $this->_('Shows the previous and next arrows at the sides of the slider.'),
			'showPagination' => $this->_('Shows an indicator of the current position below the slides.'),
			'pagination' => $this->_('Shows where the visitor is: Bullets = one dot per slide, Fraction = a number like 1 / 5, Progress bar = a bar that fills up.'),
			'arrowStyle' => $this->_('Look of the prev/next arrows. Dark: dark round button with a white arrow (good on bright pictures). Light: light round button with a dark arrow (good on dark pictures). The two symbol-only variants have no button, only the arrow with a soft glow. The two strip variants fill the whole area at the edge that is kept free for it (the hatched area in the editor) with a semi-transparent dark or light strip, so that elements without a background stay readable beside it.'),
			'pagSize' => $this->_('Size of the pagination: small, medium (default) or large. Dots and the number are scaled as a whole, the progress bar gets a thinner or thicker bar.'),
			'pagStyle' => $this->_('Look of the pagination (dots, number or bar), independent of the arrows. Dark: dark background with white symbols. Light: light background with dark symbols. The two symbol-only variants have no background. The two strip variants fill the whole area at the edge that is kept free for it (the hatched area in the editor) with a semi-transparent dark or light strip, so that elements without a background stay readable beside it.'),
			'arrowSize' => $this->_('Size of the prev/next arrows: small, medium (default) or large.'),
			'arrowSizeMobile' => $this->_('Size of the prev/next arrows on small screens (below 768px) in relation to the size above. The arrows also sit closer to the edge there, so they cover less of the picture.'),
			'keyboard' => $this->_('Lets visitors change the slide with the left and right arrow keys of the keyboard.'),
			'slidesPerView' => $this->_('How many slides are visible next to each other. This is the basic value for small screens; 1 = one slide at a time. Decimals are allowed: 1.3 shows one slide and a third of the next one, which tells visitors that there is more to swipe.'),
			'slidesPerViewTablet' => $this->_('Number of visible slides from a screen width of 768px. 0 = same as the value above.'),
			'slidesPerViewDesktop' => $this->_('Number of visible slides from a screen width of 1200px. 0 = same as the value for 768px.'),
			'centeredSlides' => $this->_('The active slide stands in the middle of the slider and a part of its neighbours shows on the left and on the right. Without it the active slide starts at the left edge. Best together with Loop and a decimal number of slides per view (e.g. 1.5 or 2.5); only for the Slide effect. Default: off.'),
			'spaceBetween' => $this->_('Gap between two neighbouring slides in pixels. Only visible when more than one slide is shown at a time.'),
			'allowTouchMove' => $this->_('Lets visitors change the slide by swiping with a finger or dragging with the mouse. When off, the slider only changes with the arrows, the pagination, the keyboard and Autoplay. Turn it off if the slides contain content that should not be dragged by accident. Default: on.'),
			'grabCursor' => $this->_('Shows a hand cursor over the slider, to tell visitors that it can be dragged with the mouse.'),
			'hideNavMobile' => $this->_('Hides the prev/next arrows on small screens (phones), where swiping is enough.'),
			'hidePagMobile' => $this->_('Hides the pagination (dots, number or bar) on small screens (phones).'),
			'imageWidths' => $this->_('The widths in pixels in which every slide image is created. The browser picks the smallest one that is large enough (srcset). More widths fit better but create more files.'),
			'imageRatio' => $this->_('Proportions the slide images are cropped to on larger screens, as width:height (3:1 = very wide, 16:9 = video format). Empty keeps the original ratio.'),
			'mobileWidths' => $this->_('The widths in pixels in which the image for small screens is created (the separate mobile image, or the main image if there is none).'),
			'mobileRatio' => $this->_('Proportions the slides are cropped to on small screens, as width:height (4:3 = almost square). Empty means no extra crop.'),
			'mobileBreakpoint' => $this->_('Screens up to this width in pixels count as small: they get the mobile image, the mobile ratio, the mobile text size and the mobile settings of the elements.'),
			'maxBlocks' => $this->_('How many text blocks every slide offers in the editor, from 1 to 8. Every text block is an element of its own that you place in the preview.'),
			'maxButtons' => $this->_('Limits the number of buttons per slide in the editor (at most 20). 0 means no limit.'),
			'bgPadding' => $this->_('Space between the text and the edge of a text background, in pixels. Used until a text block sets its own value in the preview.'),
			'bgRadius' => $this->_('Rounding of the corners of a text background, in pixels. Used until a text block sets its own value in the preview.'),
			'mobileFontScale' => $this->_('Basic value for the whole slider: 70 shrinks the text to 70 % on small screens, 100 keeps the size. Range 30 to 100.'),
			'fontSizes' => $this->_('Numbers in pixels, separated by commas (e.g. 14,16,24). They only fill the size dropdown of the editors; the text keeps the size you choose.'),
			'previewWidth' => $this->_('Usually the width of the content column your slider has on the website, e.g. 1440 for a full-width slider. Range 320 to 3000.'),
		);
		// Icon next to the label of every setting (FontAwesome name)
		$icons = array(
			'effect' => 'magic',
			'speed' => 'tachometer',
			'loop' => 'repeat',
			'autoplay' => 'play',
			'autoplayDelay' => 'clock-o',
			'pauseOnHover' => 'pause',
			'navigation' => 'arrows-h',
			'showPagination' => 'ellipsis-h',
			'pagination' => 'ellipsis-h',
			'arrowSize' => 'arrows-h',
			'arrowSizeMobile' => 'mobile',
			'arrowStyle' => 'adjust',
			'pagStyle' => 'adjust',
			'pagSize' => 'text-height',
			'keyboard' => 'keyboard-o',
			'allowTouchMove' => 'hand-o-right',
			'grabCursor' => 'hand-rock-o',
			'hideNavMobile' => 'mobile',
			'hidePagMobile' => 'mobile',
			'slidesPerView' => 'columns',
			'slidesPerViewTablet' => 'tablet',
			'slidesPerViewDesktop' => 'desktop',
			'centeredSlides' => 'align-center',
			'spaceBetween' => 'expand',
			'imageWidths' => 'image',
			'imageRatio' => 'crop',
			'mobileWidths' => 'mobile',
			'mobileRatio' => 'mobile',
			'mobileBreakpoint' => 'arrows-h',
			'webp' => 'file-image-o',
			'maxBlocks' => 'align-left',
			'maxButtons' => 'hand-pointer-o',
			'colorPalette' => 'paint-brush',
			'bgPadding' => 'square-o',
			'bgRadius' => 'circle-o',
			'mobileFontScale' => 'text-height',
			'fontSizes' => 'text-height',
			'fontFamilies' => 'font',
			'previewWidth' => 'desktop',
		);
		foreach($wrapper->getAll() as $f) {
			$name = (string) $f->attr('name');
			if($name === '' || strpos($name, $p) !== 0) continue;
			$key = substr($name, strlen($p));
			if(isset($notes[$key]) && !$f->notes) $f->notes = $notes[$key];
			if(isset($icons[$key]) && !$f->icon) $f->icon = $icons[$key];
		}
	}

	/**
	 * Settings for custom fonts: fonts folder, site search and the list of found fonts
	 *
	 * @param Field $field
	 * @param callable $val Reads a stored setting
	 * @return InputfieldFieldset
	 */
	protected function fontsFieldset(Field $field, $val) {

		$modules = $this->wire()->modules;
		$input = $this->wire()->input;
		$p = SwiperSliderArray::FIELD_PREFIX;
		$s = $this->wire()->sanitizer;
		$isAdmin = $this->wire()->user->isSuperuser();

		// The button below saves the form and sends sw_scanfonts=1: search the site now
		if($isAdmin && $input->requestMethod('POST') && $input->post('sw_scanfonts') === '1') {
			SwiperSliderFonts::scan();
		}

		$folder = (string) $val('fontsFolder');
		$dir = SwiperSliderFonts::folderPath($folder);
		if($isAdmin && !is_dir($dir)) $this->wire()->files->mkdir($dir, true);
		$folderFonts = SwiperSliderFonts::folderFonts($folder);

		/** @var InputfieldFieldset $set */
		$set = $modules->get('InputfieldFieldset');
		$set->set('wrapClass', trim((string) $set->get('wrapClass') . ' SwiperCfg SwiperCfg--brown SwiperCfg--top'));
		$set->label = $this->_('Custom fonts');
		$set->description = $this->_('Fonts you add are offered in the font dropdown of the editors and are loaded on the website automatically, only when a slide uses them.');
		$set->icon = 'font';
		$set->collapsed = Inputfield::collapsedYes;

		/** @var InputfieldText $f */
		$f = $modules->get('InputfieldText');
		$f->attr('name', $p . 'fontsFolder');
		$f->icon = 'folder-open-o';
		$f->label = $this->_('Fonts folder (relative to /site/)');
		$f->description = $this->_('Put font files (woff2, woff, ttf, otf) in this folder, they are found automatically. Name them like Montserrat-700-italic.woff2 or Montserrat-BoldItalic.woff2.');
		$f->notes = $this->_('Folder: ') . $dir;
		$f->attr('value', $folder);
		$set->add($f);

		/** @var InputfieldMarkup $f */
		$f = $modules->get('InputfieldMarkup');
		$f->icon = 'list';
		$f->label = $this->_('Fonts in the folder');
		$f->notes = $this->_('Read-only list of the font files that were found in the fonts folder above.');
		if($folderFonts) {
			$list = '';
			foreach($folderFonts as $e) $list .= '<li>' . $s->entities(SwiperSliderFonts::describe($e)) . '</li>';
			$f->value = "<ul>$list</ul>";
		} else {
			$f->value = '<p>' . $s->entities($this->_('No fonts in the folder yet.')) . '</p>';
		}
		$set->add($f);

		/** @var InputfieldMarkup $f */
		$f = $modules->get('InputfieldMarkup');
		$f->icon = 'search';
		$f->label = $this->_('Search the site');
		$f->notes = $this->_('Starts the search and saves the form first. Fonts that are found can then be ticked in the list below.');
		$f->description = $this->_('Searches /site/templates and /site/assets for font files and for @font-face rules in CSS files. The form is saved, then the result appears below.');
		$label = $s->entities($this->_('Search site for fonts'));
		$f->value = "<input type='hidden' name='sw_scanfonts' value=''>" .
			"<button type='button' class='ui-button ui-widget ui-corner-all' onclick=\"var f=this.form;f.elements.sw_scanfonts.value='1';" .
			"var b=f.querySelector('[name^=submit_save]');if(b){b.click();}else{f.submit();}\">$label</button>";
		$set->add($f);

		// Fonts found by the search (those in the fonts folder are available anyway)
		$inFolder = array();
		foreach($folderFonts as $e) $inFolder[$e['url']] = true;
		$options = array();
		foreach(SwiperSliderFonts::lastScan() as $e) {
			if(isset($inFolder[$e['url']])) continue;
			$options[SwiperSliderFonts::signature($e)] = SwiperSliderFonts::describe($e);
		}
		$enabled = $val('fontsEnabled');
		if(!is_array($enabled)) $enabled = array();
		foreach($enabled as $sig) {
			if(isset($options[$sig])) continue;
			$e = SwiperSliderFonts::fromSignature($sig);
			if($e) $options[$sig] = SwiperSliderFonts::describe($e);
		}

		/** @var InputfieldCheckboxes $f */
		$f = $modules->get('InputfieldCheckboxes');
		$f->attr('name', $p . 'fontsEnabled');
		$f->icon = 'check-square-o';
		$f->label = $this->_('Fonts found on the site');
		$f->description = $this->_('Tick the fonts that should be available in the editors. Fonts marked (CSS) are already loaded by your website, for the others the module writes the @font-face rules.');
		$f->notes = $this->_('Make sure the license of a font allows its use on a website.');
		foreach($options as $sig => $title) $f->addOption($sig, $title);
		$f->attr('value', array_values(array_intersect($enabled, array_keys($options))));
		if(!$options) $f->description = $this->_('Nothing found yet. Use "Search site for fonts" above.');
		$set->add($f);

		return $set;
	}

	/**
	 * Allow the Swiper settings to be overridden per template (field context)
	 *
	 * @param Field $field
	 * @return array
	 */
	public function ___getConfigAllowContext(Field $field) {
		$a = parent::___getConfigAllowContext($field);
		$p = SwiperSliderArray::FIELD_PREFIX;
		foreach(array_keys(SwiperSliderArray::defaultOptions()) as $key) {
			$a[] = $p . $key;
		}
		return $a;
	}

	/* ---- small helpers to build the config form ---- */

	protected function addSelect(InputfieldWrapper $parent, $name, $label, $value, array $options, $width = 100) {
		/** @var InputfieldSelect $f */
		$f = $this->wire()->modules->get('InputfieldSelect');
		$f->attr('name', $name);
		$f->label = $label;
		$f->columnWidth = $width;
		foreach($options as $key => $title) $f->addOption($key, $title);
		$f->attr('value', $value);
		$parent->add($f);
		return $f;
	}

	protected function addInteger(InputfieldWrapper $parent, $name, $label, $value, $width = 100, $min = 0, $max = 100000) {
		/** @var InputfieldInteger $f */
		$f = $this->wire()->modules->get('InputfieldInteger');
		$f->attr('name', $name);
		$f->label = $label;
		$f->columnWidth = $width;
		$f->attr('value', (int) $value);
		$f->min = $min;
		$f->max = $max;
		$parent->add($f);
		return $f;
	}

	protected function addFloat(InputfieldWrapper $parent, $name, $label, $value, $width = 100, $min = 0, $max = 100) {
		/** @var InputfieldFloat $f */
		$f = $this->wire()->modules->get('InputfieldFloat');
		$f->attr('name', $name);
		$f->label = $label;
		$f->columnWidth = $width;
		$f->attr('value', (float) $value);
		$f->precision = 2;
		$f->min = $min;
		$f->max = $max;
		$parent->add($f);
		return $f;
	}

	/** Required yes / no choice (radio buttons side by side); the value is 1 or 0 */
	protected function addYesNo(InputfieldWrapper $parent, $name, $label, $value, $width = 100) {
		/** @var InputfieldRadios $f */
		$f = $this->wire()->modules->get('InputfieldRadios');
		$f->attr('name', $name);
		$f->label = $label;
		$f->columnWidth = $width;
		$f->optionColumns = 0;
		$f->addOption('1', $this->_('Yes'));
		$f->addOption('0', $this->_('No'));
		$f->attr('value', !empty($value) ? '1' : '0');
		$f->required = true;
		$parent->add($f);
		return $f;
	}

	protected function addCheckbox(InputfieldWrapper $parent, $name, $label, $value, $width = 100) {
		/** @var InputfieldCheckbox $f */
		$f = $this->wire()->modules->get('InputfieldCheckbox');
		$f->attr('name', $name);
		$f->label = $label;
		$f->label2 = $label;
		$f->columnWidth = $width;
		$f->attr('checked', !empty($value));
		$f->attr('value', 1);
		$parent->add($f);
		return $f;
	}

	protected function addText(InputfieldWrapper $parent, $name, $label, $value, $width = 100, $description = '') {
		/** @var InputfieldText $f */
		$f = $this->wire()->modules->get('InputfieldText');
		$f->attr('name', $name);
		$f->label = $label;
		$f->columnWidth = $width;
		$f->attr('value', (string) $value);
		if($description) $f->description = $description;
		$parent->add($f);
		return $f;
	}
}
