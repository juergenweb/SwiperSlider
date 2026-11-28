<?php namespace ProcessWire;

/**
 * Builds the frontend markup and the Swiper configuration.
 *
 * Markup comes from view files. A site can override them by placing files with the
 * same name in /site/templates/SwiperSlider/ (slider.php, slide.php).
 *
 * @method string renderSlide(SwiperSlide $slide, $index, $total)
 * @method array getSwiperConfig(array $config, $count)
 */
class SwiperSliderRenderer extends Wire {

	/**
	 * Can this server make WebP images? (GD or ImageMagick with WebP support)
	 *
	 * @return bool
	 */
	public static function webpSupported() {
		static $result = null;
		if($result !== null) return $result;
		$result = false;
		if(function_exists('imagewebp') && function_exists('gd_info')) {
			$info = gd_info();
			if(!empty($info['WebP Support'])) $result = true;
		}
		if(!$result && class_exists('\\Imagick')) {
			try {
				$formats = \Imagick::queryFormats('WEBP');
				if(is_array($formats) && count($formats)) $result = true;
			} catch(\Throwable $e) {
				// not usable
			}
		}
		return $result;
	}


	/**
	 * Counter used to generate unique element IDs when several sliders are on one page
	 *
	 * @var int
	 */
	protected static $counter = 0;

	/**
	 * @var SwiperSliderArray
	 */
	protected $slider;

	/**
	 * @var array
	 */
	protected $options;

	/**
	 * @param SwiperSliderArray $slider
	 * @param array $options Effective options (see SwiperSliderArray::getOptions())
	 */
	public function __construct(SwiperSliderArray $slider, array $options) {
		parent::__construct();
		$this->slider = $slider;
		$this->options = $options;
	}

	/**
	 * Render the whole slider
	 *
	 * @return string Empty string if there is no published slide
	 */
	public function render() {

		$slides = $this->slider->slides(true);
		$total = count($slides);
		if(!$total) return '';

		$o = $this->options;
		$this->requestAssets();

		$id = $o['id'] ? $this->wire()->sanitizer->pageName($o['id']) : '';
		if($id === '') $id = 'swiper-slider-' . (++self::$counter);

		$items = '';
		foreach($slides as $index => $slide) {
			$items .= $this->renderSlide($slide, $index, $total);
		}

		$config = $this->getSwiperConfig($this->buildConfig($total), $total);

		$label = trim((string) $o['label']);
		if($label === '') {
			$field = $this->slider->getField();
			$label = $field ? (string) $field->getLabel() : '';
		}

		return $this->fontFaceStyle($slides) . $this->renderView((string) $o['view'], array(
			'renderer' => $this,
			'sliderId' => $id,
			'sliderClass' => trim('swiper-slider ' . SwiperSliderLook::wrapperClasses($o) . ' ' . SwiperSliderButton::cleanClasses((string) $o['class']) .
				(!empty($o['hideNavMobile']) ? ' swiper-slider--hide-nav-m' : '') . (!empty($o['hidePagMobile']) ? ' swiper-slider--hide-pag-m' : '')),
			'sliderLabel' => $label,
			'slidesHtml' => $items,
			'swiperConfig' => $config,
			'showNavigation' => !empty($config['navigation']),
			'showPagination' => !empty($config['pagination']),
			'options' => $o,
		));
	}

	/**
	 * Font faces already written on this request (several sliders on one page)
	 *
	 * @var array
	 */
	protected static $fontFacesWritten = array();

	/**
	 * <style> with the @font-face rules of the custom fonts that the slides use
	 *
	 * Fonts that the website's CSS declares are not written again. Only used families are loaded.
	 *
	 * @param SwiperSlide[] $slides
	 * @return string
	 */
	protected function fontFaceStyle(array $slides) {
		$entries = SwiperSliderFonts::available($this->options);
		if(!$entries) return '';
		$html = '';
		foreach($slides as $slide) {
			$html .= ' ' . implode(' ', $slide->getBlocks());
			// Fonts chosen for single buttons
			$buttons = $slide->filedata('buttons');
			if(is_array($buttons)) {
				foreach($buttons as $b) {
					if(is_array($b) && !empty($b['ff']) && is_string($b['ff'])) $html .= ' font-family:' . $b['ff'] . ';';
				}
			}
		}
		$used = SwiperSliderFonts::usedFamilies($html);
		if(!$used) return '';
		$css = '';
		foreach(explode("\n", trim(SwiperSliderFonts::fontFaceCss($entries, false, $used))) as $line) {
			if($line === '' || isset(self::$fontFacesWritten[$line])) continue;
			self::$fontFacesWritten[$line] = true;
			$css .= $line . "\n";
		}
		return $css === '' ? '' : "<style>\n" . $css . "</style>\n";
	}

	/**
	 * Render a single slide
	 *
	 * @param SwiperSlide $slide
	 * @param int $index Zero based position
	 * @param int $total
	 * @return string
	 */
	public function ___renderSlide(SwiperSlide $slide, $index, $total) {
		return $this->renderView('slide', array(
			'renderer' => $this,
			'slide' => $slide,
			'index' => $index,
			'total' => $total,
			'options' => $this->options,
		));
	}

	/**
	 * Build the Swiper options passed to the browser as JSON
	 *
	 * Hookable so a site can add or change any Swiper option.
	 *
	 * @param array $config
	 * @param int $count Number of slides
	 * @return array
	 */
	public function ___getSwiperConfig(array $config, $count) {
		return $config;
	}

	/**
	 * Escape a plain text value for HTML output
	 *
	 * @param string $str
	 * @return string
	 */
	public function esc($str) {
		return $this->wire()->sanitizer->entities((string) $str);
	}

	/**
	 * Heading tag name, e.g. "h2"
	 *
	 * @return string
	 */
	public function headingTag() {
		$level = (int) $this->options['headingLevel'];
		if($level < 1 || $level > 6) $level = 2;
		return "h$level";
	}

	/**
	 * Render the <picture> element of a slide
	 *
	 * @param SwiperSlide $slide
	 * @param int $index Zero based position, the first image is loaded eagerly
	 * @return string
	 */
	public function picture(SwiperSlide $slide, $index = 0) {

		$o = $this->options;
		$alt = $this->esc($slide->getAlt());
		$main = $this->variations($slide, $o['imageWidths'], $o['imageRatio']);
		if(!$main) return '';

		$sizes = $this->esc($o['sizes']);
		static $pictureNo = 0;
		$pictureNo++;
		$cls = 'swiper-ar-' . $pictureNo;
		$mobileStyle = '';
		$out = '<picture class="swiper-slide__picture ' . $cls . '">';

		// Small screens: the separate mobile image, or the main image cropped to the mobile ratio (when one is set)
		$mobile = $slide->getMobileImage();
		if(!$mobile && $this->ratioParts($o['mobileRatio'])) $mobile = $slide;
		if($mobile) {
			$set = $this->variations($mobile, $o['mobileWidths'], $o['mobileRatio'], $mobile === $slide ? $slide->cropMobile() : null,
				$mobile === $slide ? $this->mobileRect($slide, $o['imageRatio'], $o['mobileRatio'], $slide->cropMobile()) : $this->ownMobileRect($mobile, $o['mobileRatio'], $slide->cropMobileRect()));
			if($set) {
				$bp = max(1, (int) $o['mobileBreakpoint']);
				$out .= '<source media="(max-width: ' . $bp . 'px)" srcset="' . $this->srcset($set['items']) . '" sizes="' . $sizes . '"' .
					// width/height of the source give the image its aspect ratio before it is loaded (the img attributes are the desktop ones)
					' width="' . (int) $set['width'] . '" height="' . (int) $set['height'] . '">';
				// The img attributes are the desktop ones: set the aspect ratio per screen size explicitly
				$mobileStyle = '@media (max-width:' . $bp . 'px){.' . $cls . ' .swiper-slide__image{aspect-ratio:' . (int) $set['width'] . '/' . (int) $set['height'] . '}}';
			}
		}

		$loading = $index === 0 ? 'eager' : 'lazy';
		$priority = $index === 0 ? ' fetchpriority="high"' : '';

		$out .= '<img class="swiper-slide__image" src="' . $this->esc($main['src']) . '"';
		if(count($main['items']) > 1) $out .= ' srcset="' . $this->srcset($main['items']) . '" sizes="' . $sizes . '"';
		$out .= ' width="' . (int) $main['width'] . '" height="' . (int) $main['height'] . '"';
		$out .= ' alt="' . $alt . '"';
		// Own alt text of the separate mobile image: a <picture> has one alt only, so the script swaps it on small screens
		if($mobile && $mobile !== $slide) {
			$mobileAlt = trim((string) $mobile->description());
			if($mobileAlt !== '' && $mobileAlt !== trim((string) $slide->getAlt())) {
				$out .= ' data-alt-mobile="' . $this->esc($mobileAlt) . '" data-alt-bp="' . max(1, (int) $o['mobileBreakpoint']) . '"';
			}
		}
		$out .= ' loading="' . $loading . '"' . $priority . ' decoding="async">';
		$out .= '</picture>';

		if($mobileStyle) {
			$out = '<style>.' . $cls . ' .swiper-slide__image{height:auto;aspect-ratio:' . (int) $main['width'] . '/' . (int) $main['height'] . '}' .
				str_replace('aspect-ratio:', 'height:auto;aspect-ratio:', $mobileStyle) . '</style>' . $out;
		}

		return $out;
	}

	/**
	 * Build the srcset attribute value
	 *
	 * @param array $items Each: array(url, width)
	 * @return string Already escaped
	 */
	protected function srcset(array $items) {
		$parts = array();
		foreach($items as $item) {
			$parts[] = $this->esc($item['url']) . ' ' . (int) $item['width'] . 'w';
		}
		return implode(', ', $parts);
	}

	/**
	 * Can an image with this many pixels be loaded by GD within the memory limit (4 bytes per pixel, plus the copies GD makes while cropping)?
	 *
	 * @param float $pixels
	 * @return bool
	 */
	protected function fitsMemory($pixels) {
		$limit = trim((string) ini_get('memory_limit'));
		if($limit === '' || $limit === '-1') return true;
		$n = (float) $limit;
		$unit = strtolower(substr($limit, -1));
		if($unit === 'g') $n *= 1073741824; else if($unit === 'm') $n *= 1048576; else if($unit === 'k') $n *= 1024;
		$free = $n - memory_get_usage(true);
		return $pixels * 4 * 3.5 < $free;
	}

	/**
	 * Write a message to the log: Setup > Logs > swiperslider
	 *
	 * @param string $message
	 */
	protected function perfLog($message) {
		$this->wire()->log->save('swiperslider', $message);
	}

	/**
	 * Create resized versions of an image
	 *
	 * @param Pageimage $image
	 * @param string $widths Comma separated list, e.g. "480,768,1200"
	 * @param string $ratio e.g. "16:9", empty keeps the original ratio
	 * @param array|null $focus Own focus point (top, left in percent) of the section
	 * @param array|null $rect Section to cut out of the original before resizing: x, y, width, height in pixels (see mobileRect())
	 * @return array|null Keys: items, src, width, height
	 */
	protected function variations(Pageimage $image, $widths, $ratio, $focus = null, $rect = null) {

		// SVG files can't be resized, use them as they are
		if($image->ext() === 'svg') {
			return array(
				'items' => array(array('url' => $image->url, 'width' => max(1, (int) $image->width))),
				'src' => $image->url,
				'width' => (int) $image->width,
				'height' => (int) $image->height,
			);
		}

		$list = array();
		foreach(explode(',', (string) $widths) as $w) {
			$w = (int) trim($w);
			if($w > 0 && $w <= 4000) $list[] = $w;
		}
		$list = array_values(array_unique($list));
		sort($list);
		if(!$list) $list = array(1200);

		$parts = $this->ratioParts($ratio);
		$sourceWidth = (int) $image->width;

		// A very large section cannot be loaded into memory (ProcessWire would fail on every request and try again, which
		// takes seconds each time): in that case the normal crop around the focus point is used instead
		if($rect && !$this->fitsMemory((float) $rect[2] * (float) $rect[3])) {
			$this->perfLog(sprintf('image "%s": section %dx%d px is too large for the memory limit, using the focus point crop instead. Tip: use a smaller original (about 3000 px wide).', $image->basename, $rect[2], $rect[3]));
			$rect = null;
		}
		$items = array();
		$seen = array();
		$src = null;

		foreach($list as $w) {
			// Never upscale: cap at the original width and skip duplicates
			$w = $sourceWidth > 0 ? min($w, $sourceWidth) : $w;
			if(isset($seen[$w])) continue;
			$seen[$w] = true;

			if($parts) {
				$h = (int) round($w * $parts[1] / $parts[0]);
				// Own focus point (percent): same crop as ProcessWire makes for the image focus
				if($rect) $sized = $image->size($w, $h, array('cropExtra' => $rect, 'suffix' => array('swcx' . $rect[0] . 'y' . $rect[1] . 'w' . $rect[2] . 'h' . $rect[3])));
				else $sized = $focus
					? $image->size($w, $h, array('cropping' => array((int) $focus[1] . '%', (int) $focus[0] . '%')))
					: $image->size($w, $h);
			} else {
				$sized = $image->width($w);
			}
			if(!$sized) continue;

			$url = !empty($this->options['webp']) && self::webpSupported() ? $sized->webp()->url() : $sized->url;
			$items[] = array('url' => $url, 'width' => $w);
			// The src fallback is the largest version up to 1200px
			if($w <= 1200 || $src === null) $src = array('url' => $url, 'image' => $sized);
		}

		if(!$items || !$src) return null;

		return array(
			'items' => $items,
			'src' => $src['url'],
			'width' => (int) $src['image']->width,
			'height' => (int) $src['image']->height,
		);
	}

	/**
	 * The section of the mobile image when it is cut from the main image: the largest section of the mobile ratio
	 * that lies inside the section of the desktop image. (The same geometry as the crop frames in the page editor.)
	 *
	 * @param Pageimage $image
	 * @param string $desktopRatio e.g. "3:1" (empty: the desktop shows the whole image)
	 * @param string $mobileRatio e.g. "4:3"
	 * @param array|null $own Own mobile focus: top, left in percent (null = the focus of the image)
	 * @return array|null x, y, width, height in pixels, null when the old way of cropping (focus point) is enough
	 */
	protected function mobileRect(Pageimage $image, $desktopRatio, $mobileRatio, $own = null) {

		$rd = $this->ratioParts($desktopRatio);
		$rm = $this->ratioParts($mobileRatio);
		$W = (int) $image->width;
		$H = (int) $image->height;
		if(!$rd || !$rm || $W < 1 || $H < 1 || $image->ext() === 'svg') return null;

		$f = array(50, 50); // top, left
		try {
			$focus = $image->focus();
			if(is_array($focus) && isset($focus['top'], $focus['left'])) $f = array((float) $focus['top'], (float) $focus['left']);
		} catch(\Throwable $e) {
			// center
		}
		$m = $own ? array((float) $own[0], (float) $own[1]) : $f;

		$clamp = function($v, $min, $max) { return max($min, min($max, $v)); };
		$ir = $W / $H;
		$vd = $rd[0] / $rd[1];
		$vm = $rm[0] / $rm[1];

		// Desktop section (fractions of the image)
		if($ir > $vd) { $wx = $vd / $ir; $wy = 1.0; } else { $wx = 1.0; $wy = $ir / $vd; }
		$dx = $clamp($f[1] / 100 - $wx / 2, 0, 1 - $wx);
		$dy = $clamp($f[0] / 100 - $wy / 2, 0, 1 - $wy);

		// Mobile section inside it
		$my = min($wy, $wx * $ir / $vm);
		$mx = $my * $vm / $ir;
		$x = $clamp($m[1] / 100 - $mx / 2, $dx, $dx + $wx - $mx);
		$y = $clamp($m[0] / 100 - $my / 2, $dy, $dy + $wy - $my);

		$rect = array(
			(int) round($x * $W),
			(int) round($y * $H),
			max(1, (int) round($mx * $W)),
			max(1, (int) round($my * $H)),
		);
		// stay inside the image (rounding)
		$rect[2] = min($rect[2], $W - $rect[0]);
		$rect[3] = min($rect[3], $H - $rect[1]);
		return $rect[2] > 0 && $rect[3] > 0 ? $rect : null;
	}

	/**
	 * Section of a separate mobile image chosen in the admin: a frame of the mobile ratio (left, top, width in percent of the image)
	 * that is never narrower than 780 px (or the whole width of a smaller image)
	 *
	 * @param Pageimage $image The mobile image
	 * @param string $mobileRatio e.g. "4:3"
	 * @param array|null $own x, y, width in percent
	 * @return array|null x, y, width, height in pixels, null when no own section is set
	 */
	protected function ownMobileRect(Pageimage $image, $mobileRatio, $own) {
		$rm = $this->ratioParts($mobileRatio);
		$W = (int) $image->width;
		$H = (int) $image->height;
		if(!$own || !$rm || $W < 1 || $H < 1 || $image->ext() === 'svg') return null;
		$r = $rm[0] / $rm[1];
		$max = min(1.0, $H * $r / $W);
		$min = min($max, 780 / $W);
		$wf = max($min, min($max, $own[2] / 100));
		$hf = $wf * $W / ($r * $H);
		$x = max(0.0, min(1 - $wf, $own[0] / 100));
		$y = max(0.0, min(1 - $hf, $own[1] / 100));
		$w = max(1, (int) round($wf * $W));
		$h = max(1, (int) round($w / $r));
		$px = (int) round($x * $W);
		$py = (int) round($y * $H);
		$w = min($w, $W - $px);
		$h = min($h, $H - $py);
		return $w > 0 && $h > 0 ? array($px, $py, $w, $h) : null;
	}

	/**
	 * Parse a ratio string like "16:9"
	 *
	 * @param string $ratio
	 * @return array|null array(width, height)
	 */
	protected function ratioParts($ratio) {
		$ratio = trim((string) $ratio);
		if($ratio === '') return null;
		if(!preg_match('/^(\d+(?:\.\d+)?)\s*[:x\/]\s*(\d+(?:\.\d+)?)$/', $ratio, $m)) return null;
		if((float) $m[1] <= 0 || (float) $m[2] <= 0) return null;
		return array((float) $m[1], (float) $m[2]);
	}

	/**
	 * CSS classes of a button: the module's own and the button's own classes
	 *
	 * @param SwiperSliderButton $button
	 * @return string
	 */
	public function buttonClasses(SwiperSliderButton $button) {
		$classes = array('swiper-slide__button');
		if($button->iconSvg !== '') $classes[] = 'swiper-slide__button--icon';
		if($button->own) $classes[] = 'swiper-slide__button--own'; // no built-in look, the CSS classes style the button
		if($button->class) $classes[] = $button->class;
		return $this->esc(trim(preg_replace('/\s+/', ' ', implode(' ', $classes))));
	}

	/**
	 * Translate options to Swiper parameters
	 *
	 * Selectors for pagination/navigation are added by the frontend script
	 * (scoped to each slider instance), so they are not part of this array.
	 *
	 * @param int $count Number of slides
	 * @return array
	 */
	protected function buildConfig($count) {

		$o = $this->options;
		$multi = $count > 1;

		$effects = array('slide', 'fade', 'cube', 'coverflow', 'flip', 'cards', 'creative-zoom', 'creative-stack', 'creative-tilt');
		$effectName = in_array($o['effect'], $effects, true) ? $o['effect'] : 'slide';
		// The creative variants are presets of Swiper's "creative" effect
		$effect = strpos($effectName, 'creative-') === 0 ? 'creative' : $effectName;

		$perView = max(1, (float) $o['slidesPerView']);
		// These effects only work with one visible slide
		if(in_array($effect, array('fade', 'cube', 'flip', 'cards', 'creative'), true)) $perView = 1;

		$config = array(
			'effect' => $effect,
			'speed' => max(0, (int) $o['speed']),
			'loop' => $multi && !empty($o['loop']),
			'grabCursor' => !empty($o['grabCursor']) && !empty($o['allowTouchMove']),
			'allowTouchMove' => !empty($o['allowTouchMove']),
			'keyboard' => array('enabled' => !empty($o['keyboard'])),
			'slidesPerView' => $perView,
			'centeredSlides' => $effect === 'slide' && !empty($o['centeredSlides']),
			'spaceBetween' => max(0, (int) $o['spaceBetween']),
			'watchOverflow' => true,
			'a11y' => array(
				'enabled' => true,
				'prevSlideMessage' => __('Previous slide'),
				'nextSlideMessage' => __('Next slide'),
				'firstSlideMessage' => __('This is the first slide'),
				'lastSlideMessage' => __('This is the last slide'),
				'paginationBulletMessage' => __('Go to slide {{index}}'),
				'containerMessage' => __('Image slider'),
				'containerRoleDescriptionMessage' => __('Slider'),
				'slideRole' => 'group',
				'slideLabelMessage' => __('Slide {{index}} of {{slidesLength}}'),
			),
		);

		if($effect === 'fade') $config['fadeEffect'] = array('crossFade' => true);

		if($effect === 'creative') {
			$presets = array(
				'creative-zoom' => array(
					'prev' => array('opacity' => 0, 'scale' => 1.15, 'translate' => array(0, 0, -200)),
					'next' => array('opacity' => 0, 'scale' => 0.85, 'translate' => array(0, 0, -200)),
				),
				'creative-stack' => array(
					'prev' => array('shadow' => true, 'translate' => array('-20%', 0, -1)),
					'next' => array('translate' => array('100%', 0, 0)),
				),
				'creative-tilt' => array(
					'prev' => array('shadow' => true, 'translate' => array('-120%', 0, -500), 'rotate' => array(0, 0, -15)),
					'next' => array('shadow' => true, 'translate' => array('120%', 0, -500), 'rotate' => array(0, 0, 15)),
				),
			);
			$config['creativeEffect'] = $presets[$effectName];
		}

		// Responsive slides-per-view only makes sense for the plain slide effect
		if($effect === 'slide') {
			$breakpoints = array();
			if((float) $o['slidesPerViewTablet'] > 0) {
				$breakpoints['768'] = array('slidesPerView' => (float) $o['slidesPerViewTablet']);
			}
			if((float) $o['slidesPerViewDesktop'] > 0) {
				$breakpoints['1200'] = array('slidesPerView' => (float) $o['slidesPerViewDesktop']);
			}
			if($breakpoints) $config['breakpoints'] = $breakpoints;
		}

		if($multi && !empty($o['autoplay'])) {
			$config['autoplay'] = array(
				'delay' => max(1000, (int) $o['autoplayDelay']),
				'disableOnInteraction' => false,
				'pauseOnMouseEnter' => !empty($o['pauseOnHover']),
			);
		}

		$pagination = (string) $o['pagination'];
		if($multi && in_array($pagination, array('bullets', 'fraction', 'progressbar'), true)) {
			$config['pagination'] = array(
				'type' => $pagination,
				'clickable' => $pagination === 'bullets',
			);
		}

		if($multi && !empty($o['navigation'])) $config['navigation'] = true;

		return $config;
	}

	/**
	 * Tell the main module that assets are needed on this request
	 */
	protected function requestAssets() {
		$module = $this->wire()->modules->get('SwiperSlider');
		if($module) $module->assetsRequested();
	}

	/**
	 * Locate a view file. Site overrides win.
	 *
	 * @param string $name e.g. "slider"
	 * @return string
	 */
	protected function viewFile($name) {
		$name = preg_replace('/[^a-z0-9_\-]/i', '', $name);
		if($name === '') $name = 'slider';
		$custom = $this->wire()->config->paths->templates . 'SwiperSlider/' . $name . '.php';
		if(is_file($custom)) return $custom;
		return dirname(__DIR__) . '/views/' . $name . '.php';
	}

	/**
	 * Render a view file with the given variables
	 *
	 * @param string $name
	 * @param array $vars
	 * @return string
	 */
	protected function renderView($name, array $vars) {
		$file = $this->viewFile($name);
		if(!is_file($file)) return '';
		$template = $this->wire(new TemplateFile($file));
		foreach($vars as $key => $value) $template->set($key, $value);
		return $template->render();
	}
}
