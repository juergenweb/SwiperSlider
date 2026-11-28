<?php namespace ProcessWire;

/**
 * A single slide.
 *
 * Extends Pageimage, so the uploaded file keeps all core image features
 * (->size(), ->url, focus point, variations, ...). Slide specific data lives in the
 * "filedata" JSON column of the field table (see FieldtypeSwiperSlider).
 *
 * Additional properties:
 *
 * @property string[] $blocks Text blocks with content: number (1-8) => safe HTML of the current language (output as-is)
 * @property string $headlineText Plain text of the first text block (escape on output), used as alt text fallback
 * @property SwiperSliderButton[] $buttons Valid buttons only
 * @property bool $published Whether the slide is output on the frontend
 * @property SwiperSlide|null $mobileImage Optional image for small screens
 * @property bool $isMobile True if this file is only the mobile image of another slide
 * @property string $textPosition e.g. "bottom-left"
 * @property string $textAlign "left", "center" or "right"
 * @property int $overlay Dark overlay opacity 0-80 (percent)
 * @property array|null $textBox Position of the single text block in percent (keys x, y, w), null = use textPosition
 * @property array|null $layout Per-element positions (blk1 ... blk8, buttons => x, y, w), null = one text block
 */
class SwiperSlide extends Pageimage {

	const ROLE_SLIDE = 'slide';
	const ROLE_MOBILE = 'mobile';
	const ROLE_BLOCKIMG = 'blockimg';

	/**
	 * Allowed values, shared by admin and frontend
	 */
	public static $textPositions = array(
		'top-left', 'top-center', 'top-right',
		'center-left', 'center-center', 'center-right',
		'bottom-left', 'bottom-center', 'bottom-right',
	);

	public static $textAligns = array('left', 'center', 'right');

	/**
	 * Get a property, adding the slide specific ones
	 *
	 * @param string $key
	 * @return mixed
	 */
	public function get($key) {
		switch($key) {
			case 'blocks':
				return $this->getBlocks();
			case 'headlineText':
				return $this->getHeadlineText();
			case 'buttons':
				return $this->getButtons();
			case 'published':
				return $this->isPublished();
			case 'mobileImage':
				return $this->getMobileImage();
			case 'isMobile':
				return $this->isMobileFile();
			case 'textPosition':
				$v = $this->filedata('textPosition');
				return in_array($v, self::$textPositions, true) ? $v : 'bottom-left';
			case 'textAlign':
				$v = $this->filedata('textAlign');
				return in_array($v, self::$textAligns, true) ? $v : 'left';
			case 'overlay':
				$v = $this->filedata('overlay');
				return $v === null ? 0 : max(0, min(80, (int) $v));
		}
		return parent::get($key);
	}

	/**
	 * All slide data (filedata) as array
	 *
	 * @return array
	 */
	public function slideData() {
		$data = $this->filedata();
		return is_array($data) ? $data : array();
	}

	/**
	 * Is the slide published? Slides are published unless explicitly unpublished.
	 *
	 * @return bool
	 */
	public function isPublished() {
		$v = $this->filedata('published');
		return $v === null ? true : (bool) $v;
	}

	/**
	 * True if this file only serves as mobile image of another slide
	 *
	 * @return bool
	 */
	public function isMobileFile() {
		return $this->filedata('role') === self::ROLE_MOBILE;
	}

	/**
	 * True if this file only serves a slide as helper (mobile image or image of a text block), it is not a slide itself
	 *
	 * @return bool
	 */
	public function isAuxFile() {
		return in_array($this->filedata('role'), array(self::ROLE_MOBILE, self::ROLE_BLOCKIMG), true);
	}

	/**
	 * File of an image element (img1 ... img4) in a language
	 *
	 * @param int $n Image number 1-4
	 * @param int|null $langId Exactly this language (page ID, 0 = site without languages), null = current language with the default language as fallback
	 * @return SwiperSlide|null
	 */
	public function imageFile($n, $langId = null) {
		if($this->isAuxFile() || !$this->pagefiles) return null;
		$map = $this->filedata('blockImg');
		$name = self::imageName($n);
		if(!is_array($map) || empty($map[$name]) || !is_array($map[$name])) return null;
		foreach($this->languageIds($langId) as $id) {
			if(empty($map[$name][$id]) || !is_string($map[$name][$id])) continue;
			$file = $this->pagefiles->getFile($map[$name][$id]);
			if($file instanceof SwiperSlide && $file->filedata('role') === self::ROLE_BLOCKIMG) return $file;
		}
		return null;
	}

	/**
	 * Alt text of an image element (current language, default language as fallback)
	 *
	 * @param int $n Image number
	 * @param int|null $langId Exactly this language
	 * @return string
	 */
	public function imageAlt($n, $langId = null) {
		$map = $this->filedata('blockImgAlt');
		$name = self::imageName($n);
		if(!is_array($map) || empty($map[$name]) || !is_array($map[$name])) return '';
		foreach($this->languageIds($langId) as $id) {
			if(isset($map[$name][$id]) && is_string($map[$name][$id]) && trim($map[$name][$id]) !== '') return trim($map[$name][$id]);
		}
		return '';
	}

	/**
	 * CSS class(es) of a text block (the same in all languages); with classes the look comes from them only
	 *
	 * @param int $n Block number
	 * @return string
	 */
	public function blockClass($n) {
		$map = $this->filedata('blockClass');
		$name = self::blockName($n);
		return is_array($map) && isset($map[$name]) && is_string($map[$name]) ? SwiperSliderButton::cleanClasses($map[$name]) : '';
	}

	/** Is this element name a text block with CSS classes of its own? */
	public function isOwnBlock($name) {
		return preg_match('/^blk(\d+)$/', (string) $name, $m) && $this->blockClass((int) $m[1]) !== '';
	}

	/**
	 * CSS class(es) of an image element (the same in all languages); with classes the look comes from them only
	 *
	 * @param int $n Image number
	 * @return string
	 */
	public function imageClass($n) {
		$map = $this->filedata('blockImgClass');
		$name = self::imageName($n);
		return is_array($map) && isset($map[$name]) && is_string($map[$name]) ? SwiperSliderButton::cleanClasses($map[$name]) : '';
	}

	/**
	 * Language IDs (as array keys) to look at: exactly one, or the current language and then the default language
	 *
	 * @param int|null $langId
	 * @return string[]
	 */
	protected function languageIds($langId = null) {
		if($langId !== null) return array((string) (int) $langId);
		$ids = array();
		$languages = wire()->languages;
		if($languages) {
			$current = wire()->user->language;
			if($current && $current->id) $ids[] = (string) $current->id;
			$default = $languages->getDefault();
			if($default && $default->id && !in_array((string) $default->id, $ids, true)) $ids[] = (string) $default->id;
		} else {
			$ids[] = '0';
		}
		return $ids;
	}

	/**
	 * Markup of an image element: the image with its alt text
	 *
	 * @param int $n Image number 1-4
	 * @return string Empty when the image has no file
	 */
	public function imageHtml($n, $designWidth = 1440, $webp = false) {
		$file = $this->imageFile($n);
		if(!$file) return '';
		$url = $file->url;
		$srcset = '';
		$sizes = '';
		if(!in_array(strtolower($file->ext()), array('svg', 'gif'), true)) {
			try {
				$orig = (int) $file->width();
				$shown = $this->imageDisplayWidth($n, $designWidth);
				if($shown > 0 && $orig > 0) {
					$widths = self::imageSteps($shown, $orig);
					$useWebp = $webp && SwiperSliderRenderer::webpSupported();
					$items = array();
					foreach($widths as $w) {
						$v = $file->width($w);
						$items[$w] = $useWebp ? $v->webp()->url() : $v->url;
					}
					if($items) {
						ksort($items);
						$parts = array();
						foreach($items as $w => $u) $parts[] = htmlspecialchars($u, ENT_QUOTES, 'UTF-8') . ' ' . $w . 'w';
						// With one variant only, the original is the larger candidate (high resolution screens)
						if(count($items) === 1 && $orig <= 1920) $parts[] = htmlspecialchars($file->url, ENT_QUOTES, 'UTF-8') . ' ' . $orig . 'w';
						$url = reset($items);
						if(count($parts) > 1) {
							$srcset = implode(', ', $parts);
							$sizes = $shown . 'px';
							$url = end($items);
						}
					} elseif($orig > 1600) {
						$url = $file->width(1600)->url;
					}
				}
			} catch(\Exception $e) {
				$url = $file->url;
				$srcset = '';
			}
		}
		return '<img class="swiper-slide__bimg' . ($this->imageClass($n) !== '' ? ' ' . htmlspecialchars($this->imageClass($n), ENT_QUOTES, 'UTF-8') : '') . '" src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"' . ($srcset !== '' ? ' srcset="' . $srcset . '" sizes="' . $sizes . '"' : '') . ' alt="' . htmlspecialchars($this->imageAlt($n), ENT_QUOTES, 'UTF-8') . '" loading="lazy" decoding="async">';
	}

	/**
	 * Widths of the variants made for an image (shown width and twice that, on fixed steps)
	 *
	 * @param int $shown Shown width in px
	 * @param int $orig Width of the original in px
	 * @return array Widths in px, only those clearly smaller than the original
	 */
	public static function imageSteps($shown, $orig) {
		// Fixed width steps: the shown width and twice that (high resolution screens), rounded up to a step
		$steps = array(160, 240, 320, 480, 640, 800, 960, 1280, 1600, 1920);
		$pick = function($px) use ($steps) {
			foreach($steps as $st) if($st >= $px) return $st;
			return end($steps);
		};
		$out = array();
		foreach(array_unique(array($pick($shown), $pick($shown * 2))) as $w) {
			// A variant must be clearly smaller than the original, otherwise the original is used
			if($w < $orig * 0.85) $out[] = $w;
		}
		return $out;
	}

	/**
	 * Width in px at which an image element is shown on a large screen (frame width x zoom)
	 *
	 * @param int $n Image number 1-4
	 * @param int $designWidth Slider width in px the positions refer to
	 * @return int 0 when unknown
	 */
	public function imageDisplayWidth($n, $designWidth = 1440) {
		$name = self::imageName($n);
		$layout = $this->layout();
		$w = isset($layout[$name]['w']) ? $layout[$name]['w'] : 100;
		$bgs = $this->backgrounds();
		$zoom = isset($bgs[$name]['z']) && $bgs[$name]['z'] > 0 ? max(1, $bgs[$name]['z'] / 100) : 1;
		return (int) ceil(max(160, min(3000, (int) $designWidth)) * $w / 100 * $zoom);
	}

	/**
	 * Does a text block show an icon (then it is shown even without text)?
	 *
	 * @param int $n
	 * @return bool
	 */
	public function blockHasMedia($n) {
		return $this->blockIconHtml($n)['html'] !== '';
	}

	/**
	 * Get the optional mobile image
	 *
	 * @return SwiperSlide|null
	 */
	public function getMobileImage() {
		if($this->isMobileFile()) return null;
		$basename = (string) $this->filedata('mobileImage');
		if($basename === '' || !$this->pagefiles) return null;
		$image = $this->pagefiles->getFile($basename);
		// Only accept files that really are flagged as mobile image of this slide
		if($image instanceof SwiperSlide && $image->isMobileFile()) return $image;
		return null;
	}

	/**
	 * Own focus point of the mobile crop when the main image is used on small screens
	 *
	 * @return array|null array(top, left) in percent or null (the focus point of the image is used)
	 */
	public function cropMobile() {
		$v = $this->filedata('cropMobile');
		if(!is_array($v) || count($v) < 2) return null;
		return array(max(0, min(100, (int) $v[0])), max(0, min(100, (int) $v[1])));
	}

	/**
	 * Own section of the separate mobile image: left, top and width of the frame in percent of the image
	 * (the height follows from the mobile ratio)
	 *
	 * @return array|null array(x, y, width) or null (the section is centered)
	 */
	public function cropMobileRect() {
		$v = $this->filedata('cropMobileRect');
		if(!is_array($v) || count($v) < 3) return null;
		return array(max(0, min(100, (float) $v[0])), max(0, min(100, (float) $v[1])), max(1, min(100, (float) $v[2])));
	}

	/**
	 * Start values of the free text block derived from the 3x3 position
	 *
	 * @param string|null $position e.g. "bottom-left"; null = this slide's textPosition
	 * @return array Keys x, y, w (percent)
	 */
	public function legacyBox($position = null) {
		if($position === null) $position = $this->get('textPosition');
		$x = array('left' => 5, 'center' => 20, 'right' => 35);
		$y = array('top' => 8, 'center' => 38, 'bottom' => 62);
		$parts = explode('-', (string) $position);
		return array(
			'x' => isset($parts[1], $x[$parts[1]]) ? $x[$parts[1]] : 5,
			'y' => isset($y[$parts[0]]) ? $y[$parts[0]] : 62,
			'w' => 60,
		);
	}

	/**
	 * The freely positioned text block (percent of the slide)
	 *
	 * @param bool $mobile Position for small screens
	 * @return array|null Keys x, y, w or null when not set
	 */
	public function textBox($mobile = false) {
		$v = $this->filedata($mobile ? 'textBoxMobile' : 'textBox');
		if(!is_array($v) || !isset($v['x'], $v['y'], $v['w'])) return null;
		if(!is_numeric($v['x']) || !is_numeric($v['y']) || !is_numeric($v['w'])) return null;
		$w = max(5, min(100, (float) $v['w']));
		return array(
			'x' => max(0, min(100 - min($w, 100), (float) $v['x'])),
			'y' => max(0, min(100, (float) $v['y'])),
			'w' => $w,
		);
	}

	/**
	 * Names of the elements that can be positioned separately
	 *
	 * @var string[]
	 */
	/** Animations for appearing / disappearing text elements (timeline) */
	/** Text effects (Styling > Text effects): they move only the text inside the block, after the block has appeared */
	public static $textFxAnims = array('fly-left', 'fly-right', 'fly-up', 'fly-down', 'wipe-right', 'wipe-left', 'wipe-down', 'wipe-up', 'blur', 'spacing', 'flip-top', 'flip-bottom', 'zoom-big', 'zoom-small', 'skew', 'rotate', 'bounce', 'typewriter', 'flash');

	public static $timelineAnims = array('fade', 'up', 'down', 'left', 'right', 'zoom');

	public static $layoutElements = array('blk1', 'blk2', 'blk3', 'blk4', 'blk5', 'blk6', 'blk7', 'blk8',
		'btn1', 'btn2', 'btn3', 'btn4', 'btn5', 'btn6', 'btn7', 'btn8', 'btn9', 'btn10',
		'btn11', 'btn12', 'btn13', 'btn14', 'btn15', 'btn16', 'btn17', 'btn18', 'btn19', 'btn20',
		'img1', 'img2', 'img3', 'img4',
		'ico1', 'ico2', 'ico3', 'ico4', 'ico5', 'ico6', 'ico7', 'ico8', 'ico9', 'ico10',
		'ico11', 'ico12', 'ico13', 'ico14', 'ico15', 'ico16', 'ico17', 'ico18', 'ico19', 'ico20');

	/** Maximum number of icon elements per slide (ico1 ... ico20) */
	const MAX_ICONS = 20;

	/**
	 * Element name of an icon
	 *
	 * @param int $n 1-20
	 * @return string
	 */
	public static function iconName($n) {
		return 'ico' . (int) $n;
	}

	/**
	 * Is this element name an icon?
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function isIconName($name) {
		return (bool) preg_match('/^ico\d+$/', (string) $name);
	}

	/**
	 * The icon elements of the slide
	 *
	 * @return array Number (1-20) => array(icon => name, class, color => '#rrggbb' or '', sw => line width, url, target, alt)
	 */
	public function icons() {
		$v = $this->filedata('icons');
		$out = array();
		if(!is_array($v)) return $out;
		foreach($v as $n => $d) {
			$n = (int) $n;
			if($n < 1 || $n > self::MAX_ICONS || !is_array($d)) continue;
			$icon = SwiperSliderIcons::clean(isset($d['icon']) ? $d['icon'] : '');
			if($icon === '') continue;
			// The link is resolved like the link of a button (URL of the current language or a page)
			$link = new SwiperSliderButton($d);
			$href = $link->href;
			$target = $link->target === '_blank' ? '_blank' : '';
			// CSS classes of its own: styled by these classes only (no inline color, default line width)
			$class = SwiperSliderButton::cleanClasses(isset($d['class']) ? $d['class'] : '');
			$out[$n] = array(
				'icon' => $icon,
				'class' => $class,
				'color' => $class !== '' ? '' : SwiperSliderSanitizer::normalizeColor(isset($d['color']) ? $d['color'] : ''),
				'sw' => $class === '' && isset($d['sw']) && is_numeric($d['sw']) ? max(0.5, min(4, (float) $d['sw'])) : 2.0,
				'href' => $href,
				'target' => $target,
				'alt' => isset($d['alt']) && is_string($d['alt']) ? trim($d['alt']) : '',
			);
		}
		ksort($out);
		return $out;
	}

	/**
	 * Markup of an icon element: the icon fills the box (size = width of the box), as a link when it has a URL
	 *
	 * @param int $n 1-20
	 * @param callable|null $esc Escape function for attribute values
	 * @return string Empty when the icon does not exist
	 */
	public function iconHtml($n, $esc = null) {
		$icons = $this->icons();
		if(!isset($icons[$n])) return '';
		$d = $icons[$n];
		if($esc === null) $esc = function($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
		$svg = SwiperSliderIcons::svgElement($d['icon'], $d['sw']);
		if($svg === '') return '';
		$style = $d['color'] !== '' ? ' style="color:' . $d['color'] . ';"' : '';
		$cls = $d['class'] !== '' ? ' ' . $esc($d['class']) : '';
		if($d['href'] !== '') {
			return '<a class="swiper-slide__iconlink' . $cls . '" href="' . $esc($d['href']) . '"' . ($d['target'] === '_blank' ? ' target="_blank" rel="noopener"' : '') .
				($d['alt'] !== '' ? ' aria-label="' . $esc($d['alt']) . '"' : '') . $style . '>' . $svg . '</a>';
		}
		return '<span class="swiper-slide__iconbox' . $cls . '"' . ($d['alt'] !== '' ? ' role="img" aria-label="' . $esc($d['alt']) . '"' : '') . $style . '>' . $svg . '</span>';
	}

	/** Maximum number of buttons per slide (every button is an element of its own: btn1 ... btn20) */
	const MAX_BUTTONS = 20;

	/**
	 * Element name of a button
	 *
	 * @param int $n 1-20
	 * @return string
	 */
	public static function buttonName($n) {
		return 'btn' . (int) $n;
	}

	/**
	 * Is this element name a button?
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function isButtonName($name) {
		return (bool) preg_match('/^btn\d+$/', (string) $name);
	}

	/** Maximum number of images per slide (elements img1 ... img4) */
	const MAX_IMAGES = 4;

	/**
	 * Element name of an image
	 *
	 * @param int $n 1-4
	 * @return string
	 */
	public static function imageName($n) {
		return 'img' . (int) $n;
	}

	/**
	 * Is this element name an image?
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function isImageName($name) {
		return (bool) preg_match('/^img\d+$/', (string) $name);
	}

	/** Maximum number of text blocks per slide */
	const MAX_BLOCKS = 8;

	/**
	 * Element name of a text block
	 *
	 * @param int $n 1-8
	 * @return string
	 */
	public static function blockName($n) {
		return 'blk' . (int) $n;
	}

	/**
	 * Old element name (before the free text blocks) of a new one, empty if there is none
	 *
	 * @param string $name
	 * @return string
	 */
	protected static function legacyElement($name) {
		if($name === 'blk1') return 'headline';
		if($name === 'blk2') return 'text';
		// Before every button was an element of its own, all buttons shared one element
		if(self::isButtonName($name)) return 'buttons';
		return '';
	}

	/**
	 * Value of an element in a per-element array (layout, bg, fontScale), with the old names as fallback
	 *
	 * @param array $v
	 * @param string $name
	 * @return mixed|null
	 */
	protected static function elementValue(array $v, $name) {
		if(isset($v[$name])) return $v[$name];
		$old = self::legacyElement($name);
		return $old !== '' && isset($v[$old]) ? $v[$old] : null;
	}

	/**
	 * Separate positions of headline, text and buttons (percent of the slide)
	 *
	 * @param bool $mobile Layout for small screens
	 * @return array|null Element name => array(x, y, w), or null when the elements are not positioned separately
	 */
	public function layout($mobile = false) {
		$v = $this->filedata($mobile ? 'layoutMobile' : 'layout');
		if(!is_array($v)) return null;
		$layout = array();
		foreach(self::$layoutElements as $name) {
			$b = self::elementValue($v, $name);
			if(!is_array($b) || !isset($b['x'], $b['y'], $b['w'])) continue;
			if(!is_numeric($b['x']) || !is_numeric($b['y']) || !is_numeric($b['w'])) continue;
			$w = max(5, min(100, (float) $b['w']));
			$y = (float) $b['y'];
			// Old slides: the buttons shared one position and stood side by side; now they start below each other
			if(self::isButtonName($name) && !isset($v[$name])) $y += 9 * ((int) substr($name, 3) - 1);
			$layout[$name] = array(
				'x' => max(-100, min(100, (float) $b['x'])),
				'y' => max(-100, min(100, $y)),
				'w' => $w,
			);
		}
		if(!$layout) return null;
		return $layout;
	}

	/**
	 * Widths of the elements per language (percent of the slide), set in the admin preview for languages
	 * whose texts need a wider or narrower box than the default language
	 *
	 * @return array Language ID => array(desktop => array(element => width), mobile => array(element => width))
	 */
	public function layoutLang() {
		$v = $this->filedata('layoutLang');
		if(!is_array($v)) return array();
		$out = array();
		foreach($v as $langId => $views) {
			if(!is_array($views) || !ctype_digit((string) $langId)) continue;
			foreach(array('desktop', 'mobile') as $view) {
				if(empty($views[$view]) || !is_array($views[$view])) continue;
				foreach(self::$layoutElements as $name) {
					if(!isset($views[$view][$name]) || !is_numeric($views[$view][$name])) continue;
					$out[(string) $langId][$view][$name] = max(5, min(100, (float) $views[$view][$name]));
				}
			}
		}
		return $out;
	}

	/**
	 * Width of an element in the current language, when it has one of its own
	 *
	 * @param string $name Element name
	 * @param bool $mobile
	 * @return float|null Percent of the slide
	 */
	protected function languageWidth($name, $mobile = false) {
		$languages = wire()->languages;
		if(!$languages) return null;
		$lang = wire()->user->language;
		if(!$lang || !$lang->id || $lang->isDefault()) return null;
		$all = $this->layoutLang();
		$key = $mobile ? 'mobile' : 'desktop';
		return isset($all[(string) $lang->id][$key][$name]) ? $all[(string) $lang->id][$key][$name] : null;
	}

	/**
	 * Inline style (CSS custom properties) for one separately positioned element
	 *
	 * Small screens use the mobile layout when there is one, otherwise the desktop values.
	 *
	 * @param string $name headline, text or buttons
	 * @return string Empty when the elements are not positioned separately
	 */
	public function elementStyle($name) {
		$layout = $this->layout();
		if(!$layout) return '';
		$fmt = function($n) { return rtrim(rtrim(sprintf('%.1F', $n), '0'), '.'); };
		if(isset($layout[$name])) {
			$b = $layout[$name];
		} else {
			// Element that was added after the layout was saved: a button stands at the bottom right (the next buttons above it),
			// everything else starts below the first one
			$first = reset($layout);
			$i = (self::isButtonName($name) || self::isImageName($name) || self::isIconName($name)) ? (int) substr($name, 3) : array_search($name, self::$layoutElements, true);
			if(self::isButtonName($name)) {
				$step = max(1, (int) $i) - 1;
				$b = array('x' => 71, 'y' => max(0, min(90, 72 - 12 * $step)), 'w' => 25);
				// Small screens: bottom center
				$mobileDefault = '--sw-xm:20%;--sw-ym:' . $fmt(max(0, min(90, 70 - 12 * $step))) . '%;--sw-wm:60%;';
			}
			else $b = array('x' => $first['x'], 'y' => min(90, $first['y'] + 12 * (int) $i), 'w' => self::isIconName($name) ? 8 : $first['w']);
		}
		// Own width of the current language (desktop); the box stays inside the slide
		$lw = $this->languageWidth($name);
		if($lw !== null) $b['w'] = min($lw, 100 - $b['x']);
		if(!empty($mobileDefault)) return '--sw-x:' . $fmt($b['x']) . '%;--sw-y:' . $fmt($b['y']) . '%;--sw-w:' . $fmt($b['w']) . '%;' . $mobileDefault;
		$style = '--sw-x:' . $fmt($b['x']) . '%;--sw-y:' . $fmt($b['y']) . '%;--sw-w:' . $fmt($b['w']) . '%;';
		$mobile = $this->layout(true);
		$lwm = $this->languageWidth($name, true);
		if($mobile && isset($mobile[$name]) && isset($layout[$name])) {
			$m = $mobile[$name];
			if($lwm !== null) $m['w'] = min($lwm, 100 - $m['x']);
			$style .= '--sw-xm:' . $fmt($m['x']) . '%;--sw-ym:' . $fmt($m['y']) . '%;--sw-wm:' . $fmt($m['w']) . '%;';
		} else if($lwm !== null) {
			// No mobile position of its own: the mobile screen keeps the desktop position, only the width differs
			$style .= '--sw-xm:' . $fmt($b['x']) . '%;--sw-ym:' . $fmt($b['y']) . '%;--sw-wm:' . $fmt(min($lwm, 100 - $b['x'])) . '%;';
		}
		return $style;
	}

	/**
	 * Elements hidden on desktop or mobile
	 *
	 * @return array Element name => array(desktop => bool, mobile => bool); only elements hidden somewhere
	 */
	public function hiddenElements() {
		$v = $this->filedata('hide');
		$out = array();
		if(!is_array($v)) return $out;
		foreach(self::$layoutElements as $name) {
			$e = self::elementValue($v, $name);
			if(!is_array($e)) continue;
			$d = !empty($e['desktop']);
			$m = !empty($e['mobile']);
			if($d || $m) $out[$name] = array('desktop' => $d, 'mobile' => $m);
		}
		return $out;
	}

	/**
	 * CSS classes that hide an element on desktop and/or mobile
	 *
	 * @param string $name blk1 ... blk8 or buttons
	 * @return string Empty or a string with a leading space, e.g. " swiper-hide-mobile"
	 */
	public function hideClasses($name) {
		$h = $this->hiddenElements();
		if(!isset($h[$name])) return '';
		return ($h[$name]['desktop'] ? ' swiper-hide-desktop' : '') . ($h[$name]['mobile'] ? ' swiper-hide-mobile' : '');
	}

	/**
	 * Text alignment of one element (text block or buttons): its own setting, else the slide's old general alignment
	 *
	 * @param string $name blk1 ... blk8 or buttons
	 * @return string left, center or right
	 */
	public function elementAlign($name) {
		$v = $this->filedata('align');
		$a = is_array($v) ? self::elementValue($v, $name) : null;
		if($a !== null && in_array($a, self::$textAligns, true)) return $a;
		if($this->defaultPlaced($name)) return 'right';
		return $this->get('textAlign');
	}

	/**
	 * CSS class with the alignment of an element (leading space)
	 *
	 * @param string $name blk1 ... blk8 or buttons
	 * @return string
	 */
	public function alignClass($name) {
		$m = $this->elementAlignMobile($name);
		return ' swiper-slide__align-' . $this->elementAlign($name) . ($m !== null ? ' swiper-slide__align-m-' . $m : '');
	}

	/**
	 * Own alignment of an element on small screens, null = like on the desktop
	 *
	 * @param string $name blk1 ... blk8, btn1 ...
	 * @return string|null left, center or right
	 */
	public function elementAlignMobile($name) {
		$v = $this->filedata('alignM');
		$a = is_array($v) ? self::elementValue($v, $name) : null;
		if($a === null || !in_array($a, self::$textAligns, true)) $a = $this->defaultPlaced($name) ? 'center' : null;
		if($a === null || $a === $this->elementAlign($name)) return null;
		return $a;
	}

	/**
	 * Button that has no frame in the saved layout yet: it stands at its default position (bottom right, on small screens bottom center)
	 *
	 * @param string $name
	 * @return bool
	 */
	protected function defaultPlaced($name) {
		if(!self::isButtonName($name)) return false;
		$layout = $this->layout();
		return !empty($layout) && !isset($layout[$name]);
	}

	/**
	 * Zoom of a new button (size "Medium": desktop 200 %, small screens 125 %) as CSS custom properties; empty for every other button
	 *
	 * @param string $name
	 * @param string $vars Variables of the button that are set already
	 * @return string
	 */
	public function defaultZoomStyle($name, $vars) {
		if(!$this->defaultPlaced($name)) return '';
		$out = '';
		if(strpos($vars, '--sw-b-z:') === false) $out .= '--sw-b-z:2;';
		if(strpos($vars, '--sw-b-zm:') === false) $out .= '--sw-b-zm:1.25;';
		return $out;
	}

	/**
	 * Button that fills the full width of its frame on small screens
	 *
	 * @param string $name btn1 ...
	 * @return bool
	 */
	public function buttonFullMobile($name) {
		$v = $this->filedata('btnFullM');
		return is_array($v) && !empty($v[$name]);
	}

	/**
	 * Manual height setting of a full width button: -100 (flat) ... 100 (very high), 0 = default
	 *
	 * @param string $name btn1 ...
	 * @return int
	 */
	public function buttonFullHeight($name) {
		$v = $this->filedata('btnFullH');
		return is_array($v) && isset($v[$name]) && is_numeric($v[$name]) ? max(-100, min(100, (int) $v[$name])) : 0;
	}

	/**
	 * Padding factor of a full width button for the slider value: 0 at -100, 1.5 in the middle, 5 at 100
	 *
	 * @param int $v -100 ... 100
	 * @return float
	 */
	public static function fullHeightFactor($v) {
		return $v < 0 ? 1.5 * (1 + $v / 100) : 1.5 + $v / 100 * 3.5;
	}

	/**
	 * Padding factor (CSS custom property) of a full width button, empty when the button is not full width
	 *
	 * @param string $name
	 * @return string
	 */
	public function fullHeightStyle($name) {
		if(!self::isButtonName($name) || !$this->buttonFullMobile($name)) return '';
		return '--sw-b-fh:' . rtrim(rtrim(sprintf('%.2F', self::fullHeightFactor($this->buttonFullHeight($name))), '0'), '.') . ';';
	}

	/**
	 * CSS class (leading space) of the buttons wrapper: full width on small screens
	 *
	 * @param string $name btn1 ...
	 * @return string
	 */
	public function fullClass($name) {
		return self::isButtonName($name) && $this->buttonFullMobile($name) ? ' swiper-slide__buttons--full-m' : '';
	}

	/**
	 * CSS class of the frame of an element with its alignment on the desktop and, if it has its own, on small screens
	 *
	 * @param string $name
	 * @return string Class names without a leading space
	 */
	public function contentAlignClass($name) {
		$m = $this->elementAlignMobile($name);
		return 'swiper-slide__content--align-' . $this->elementAlign($name) . ($m !== null ? ' swiper-slide__content--align-m-' . $m : '');
	}

	/**
	 * Validate the timeline of one element
	 *
	 * @param mixed $v array with s (start, seconds), d (visible for, seconds, 0 = until the end), in, out (animation names), t (animation duration, ms)
	 * @return array|null Clean values, null when the element has no timeline (always visible)
	 */
	public static function cleanTimeline($v) {
		if(!is_array($v)) return null;
		$num = function($key, $min, $max, $default) use ($v) {
			if(!isset($v[$key]) || !is_numeric($v[$key])) return $default;
			return max($min, min($max, (float) $v[$key]));
		};
		$s = round($num('s', 0, 60, 0), 1);
		$d = round($num('d', 0, 120, 0), 1);
		$t = (int) (round($num('t', 100, 3000, 600) / 50) * 50);
		$in = isset($v['in']) && in_array($v['in'], self::$timelineAnims, true) ? $v['in'] : '';
		$out = isset($v['out']) && in_array($v['out'], self::$timelineAnims, true) ? $v['out'] : '';
		if($s <= 0 && $d <= 0 && $in === '' && $out === '') return null;
		return array('s' => $s, 'd' => $d, 'in' => $in, 'out' => $out, 't' => $t);
	}

	/**
	 * Timelines of this slide
	 *
	 * @return array Element name => clean timeline; only elements that have one
	 */
	public function timelines() {
		$v = $this->filedata('timeline');
		$out = array();
		if(!is_array($v)) return $out;
		foreach(self::$layoutElements as $name) {
			$e = self::elementValue($v, $name);
			if($e === null) continue;
			$tl = self::cleanTimeline($e);
			if($tl) $out[$name] = $tl;
		}
		return $out;
	}

	/**
	 * CSS class that marks an element with a timeline
	 *
	 * @param string $name blk1 ... blk8 or buttons
	 * @return string Empty or " swiper-tl"
	 */
	public function timelineClass($name) {
		$t = $this->timelines();
		if(!isset($t[$name])) return '';
		return ' swiper-tl' . (in_array($name, $this->noAnimMobile(), true) ? ' swiper-tl-nom' : '');
	}

	/**
	 * Are all animations of this slide switched off on mobile?
	 *
	 * @return bool
	 */
	public function noAnimMobileAll() {
		return (bool) $this->filedata('noAnimMAll');
	}

	/**
	 * Saved layer order of the elements (back to front), set in the admin preview
	 *
	 * @return string[] Element names, empty = default order
	 */
	public function zOrder() {
		$v = $this->filedata('zOrder');
		$out = array();
		if(!is_array($v)) return $out;
		foreach($v as $name) {
			if(is_string($name) && in_array($name, self::$layoutElements, true) && !in_array($name, $out, true)) $out[] = $name;
		}
		return $out;
	}

	/**
	 * Layer order of the elements that are on the slide (back to front): the saved order, elements without a saved
	 * place follow in the default order (text blocks, images, buttons)
	 *
	 * @param string[] $present Names of the elements on the slide
	 * @return string[]
	 */
	public function layerOrder(array $present) {
		$rank = function($n) { return self::isImageName($n) ? 1 : (self::isIconName($n) ? 2 : (self::isButtonName($n) ? 3 : 0)); };
		$num = function($n) { return (int) preg_replace('/\D+/', '', $n); };
		$default = $present;
		usort($default, function($a, $b) use ($rank, $num) {
			return $rank($a) !== $rank($b) ? $rank($a) - $rank($b) : $num($a) - $num($b);
		});
		$list = array();
		foreach($this->zOrder() as $n) if(in_array($n, $present, true)) $list[] = $n;
		foreach($default as $n) if(!in_array($n, $list, true)) $list[] = $n;
		return $list;
	}

	/**
	 * Elements whose animation (timeline) is switched off on mobile
	 *
	 * @return string[] Element names
	 */
	public function noAnimMobile() {
		if($this->noAnimMobileAll()) return self::$layoutElements;
		$v = $this->filedata('noAnimM');
		$out = array();
		if(!is_array($v)) return $out;
		foreach($v as $name) {
			if(is_string($name) && in_array($name, self::$layoutElements, true)) $out[] = $name;
		}
		return $out;
	}

	/**
	 * Text effects of this slide
	 *
	 * @return array Block name => array('fx' => effect, 't' => duration in ms); only blocks with an effect
	 */
	public function textFx() {
		$v = $this->filedata('txFx');
		$out = array();
		if(!is_array($v)) return $out;
		foreach($v as $name => $d) {
			if(!is_string($name) || !preg_match('/^blk\d+$/', $name) || !is_array($d)) continue;
			if(empty($d['fx']) || !in_array($d['fx'], self::$textFxAnims, true)) continue;
			$t = isset($d['t']) && is_numeric($d['t']) ? (int) (round(max(200, min(3000, (float) $d['t'])) / 100) * 100) : 800;
			$out[$name] = array('fx' => $d['fx'], 't' => $t);
		}
		return $out;
	}

	/**
	 * Inline style of the text effect of a text block: the text starts when the block has appeared (timeline start + its appear effect)
	 *
	 * @param string $name blk1 ... blk8
	 * @return string
	 */
	public function textFxStyle($name) {
		$all = $this->textFx();
		if(!isset($all[$name])) return '';
		$delay = 0.0;
		$tls = $this->timelines();
		if(isset($tls[$name])) $delay = $tls[$name]['s'] + ($tls[$name]['in'] !== '' ? $tls[$name]['t'] / 1000 : 0);
		return '--sw-tin:sw-in-' . $all[$name]['fx'] . ';--sw-tid:' . (int) $all[$name]['t'] . 'ms;--sw-tdl:' . rtrim(rtrim(sprintf('%.2F', $delay), '0'), '.') . 's;';
	}

	/**
	 * Inline style (custom properties) of the timeline of an element, empty without a timeline
	 *
	 * @param string $name blk1 ... blk8 or buttons
	 * @return string
	 */
	public function timelineStyle($name) {
		$all = $this->timelines();
		if(!isset($all[$name])) return '';
		$tl = $all[$name];
		$f = function($n) { return rtrim(rtrim(sprintf('%.1F', $n), '0'), '.') ?: '0'; };
		$ms = function($n) { return (int) $n . 'ms'; };
		$style = '--sw-s:' . $f($tl['s']) . 's;';
		$style .= '--sw-in:sw-in-' . ($tl['in'] !== '' ? $tl['in'] : 'none') . ';';
		$style .= '--sw-ti:' . ($tl['in'] !== '' ? $ms($tl['t']) : '1ms') . ';';
		if($tl['d'] > 0) {
			$style .= '--sw-out:sw-out-' . ($tl['out'] !== '' ? $tl['out'] : 'none') . ';';
			$style .= '--sw-to:' . ($tl['out'] !== '' ? $ms($tl['t']) : '1ms') . ';';
			$style .= '--sw-e:' . $f($tl['s'] + $tl['d']) . 's;';
		} else {
			$style .= '--sw-out:sw-keep;--sw-to:1ms;--sw-e:0s;';
		}
		return $style;
	}

	/**
	 * Button size of this slide in percent (50-400, default 100)
	 *
	 * @return int
	 */
	public function buttonSize() {
		$v = $this->filedata('btnSize');
		return is_numeric($v) ? max(10, min(400, (int) $v)) : 100;
	}

	/**
	 * Inline style with the button size (CSS custom property), empty for the default size
	 *
	 * @return string
	 */
	public function buttonSizeStyle() {
		$fmt = function($n) { return rtrim(rtrim(sprintf('%.2F', $n / 100), '0'), '.'); };
		$size = $this->buttonSize();
		$style = $size === 100 ? '' : '--sw-btn-size:' . $fmt($size) . ';';
		$mobile = $this->buttonSizeMobile();
		if($mobile !== null && $mobile !== $size) $style .= '--sw-btn-size-m:' . $fmt($mobile) . ';';
		return $style;
	}

	/**
	 * Button size on small screens in percent (10-400), null = the same as on the desktop
	 *
	 * @return int|null
	 */
	public function buttonSizeMobile() {
		$v = $this->filedata('btnSizeM');
		return is_numeric($v) ? max(10, min(400, (int) $v)) : null;
	}

	/**
	 * Button text color, empty string = None (the CSS file decides)
	 *
	 * @return string '#rrggbb' or ''
	 */
	public function buttonTextColor() {
		return SwiperSliderSanitizer::normalizeColor((string) $this->filedata('btnText'));
	}

	/**
	 * Inline style with the button text color, empty for None
	 *
	 * @return string
	 */
	public function buttonTextStyle() {
		$c = $this->buttonTextColor();
		return $c === '' ? '' : '--sw-fg-buttons:' . $c . ';';
	}

	/**
	 * Inline style with the hover colors of the buttons (text and background), empty when none is set
	 *
	 * @return string
	 */
	public function buttonHoverStyle() {
		$style = '';
		$t = SwiperSliderSanitizer::normalizeColor((string) $this->filedata('btnTextHover'));
		$b = SwiperSliderSanitizer::normalizeColor((string) $this->filedata('btnBgHover'));
		if($t !== '') $style .= '--sw-fg-hover-buttons:' . $t . ';';
		if($b !== '') $style .= '--sw-bg-hover-buttons:' . $b . ';';
		return $style;
	}

	/**
	 * Text backgrounds of this slide (one color for desktop and mobile)
	 *
	 * @return array Element name => array(c => '#rrggbb', a => 0-100, p => px|null, r => px|null)
	 */
	public function backgrounds($withIcons = false) {
		$v = $this->filedata('bg');
		$bgs = array();
		if(!is_array($v)) return $bgs;
		foreach(self::$layoutElements as $name) {
			$d = self::elementValue($v, $name);
			if(!is_array($d)) continue;
			$c = SwiperSliderSanitizer::normalizeColor(isset($d['c']) ? $d['c'] : '');
			$bw = isset($d['bw']) && is_numeric($d['bw']) ? max(0, min(12, (int) $d['bw'])) : 0;
			$sh = isset($d['sh']) && in_array($d['sh'], array('soft', 'hard'), true) ? $d['sh'] : '';
			$icon = $withIcons && !empty($d['i']) ? SwiperSliderIcons::clean($d['i']) : '';
			$tshadow = $withIcons && isset($d['ts']) && in_array($d['ts'], array('soft', 'hard', 'glow', 'outline', 'lift'), true) ? $d['ts'] : '';
			$ics = self::isIconName($name) && isset($d['ics']) && in_array($d['ics'], array('soft', 'hard', 'glow', 'lift'), true) ? $d['ics'] : ''; // shadow of the icon of an icon element
			$imgSet = $withIcons && (isset($d['mw']) || isset($d['mp']) || isset($d['mg']));
			$rot = (self::isImageName($name) || self::isIconName($name)) && isset($d['rot']) && is_numeric($d['rot']) ? max(-180, min(180, (int) round((float) $d['rot']))) : 0;
			// Zoom of a text block (50-200 %) or of an icon element (25-400 %), in percent; zm = zoom on small screens, its own value (0 = 100 %)
			$zLo = self::isIconName($name) || self::isImageName($name) ? 25 : 50; // blocks 50-200 %, icons and images 25-500 %
			$zHi = self::isIconName($name) || self::isImageName($name) ? 400 : 200;
			$zOk = preg_match('/^blk\d+$/', $name) || self::isIconName($name) || self::isImageName($name);
			$z = $zOk && isset($d['z']) && is_numeric($d['z']) ? max($zLo, min($zHi, (int) round((float) $d['z']))) : 100;
			$zm = $zOk && isset($d['zm']) && is_numeric($d['zm']) ? max($zLo, min($zHi, (int) round((float) $d['zm']))) : 0;
			if($zm === 100) $zm = 0;
			if($c === '' && $bw === 0 && $sh === '' && $icon === '' && $tshadow === '' && !$imgSet && $ics === '' && $rot === 0 && $z === 100 && $zm === 0) continue; // no box at all
			$bgs[$name] = array(
				'c' => $c,
				'a' => isset($d['a']) && is_numeric($d['a']) ? max(0, min(100, (int) $d['a'])) : 100,
				'p' => isset($d['p']) && is_numeric($d['p']) ? max(0, min(64, (int) $d['p'])) : null,
				'r' => isset($d['r']) && is_numeric($d['r']) ? max(0, min(60, (int) $d['r'])) : null,
				'px' => isset($d['px']) && is_numeric($d['px']) ? max(0, min(96, (int) $d['px'])) : null,
				'g' => $c !== '' ? SwiperSliderSanitizer::normalizeColor(isset($d['g']) ? $d['g'] : '') : '',
				'gd' => isset($d['gd']) && is_numeric($d['gd']) ? max(0, min(360, (int) $d['gd'])) : null,
				'bw' => $bw,
				'bc' => SwiperSliderSanitizer::normalizeColor(isset($d['bc']) ? $d['bc'] : ''),
				'bs' => isset($d['bs']) && in_array($d['bs'], array('dashed', 'dotted', 'double'), true) ? $d['bs'] : '',
				'sh' => $sh,
				'sa' => isset($d['sa']) && is_numeric($d['sa']) ? max(0, min(100, (int) $d['sa'])) : null,
				'sx' => isset($d['sx']) && is_numeric($d['sx']) ? max(-30, min(30, (int) $d['sx'])) : null,
				'sy' => isset($d['sy']) && is_numeric($d['sy']) ? max(-30, min(30, (int) $d['sy'])) : null,
				'sb' => isset($d['sb']) && is_numeric($d['sb']) ? max(0, min(60, (int) $d['sb'])) : null,
				'sc' => SwiperSliderSanitizer::normalizeColor(isset($d['sc']) ? $d['sc'] : ''),
				'sp' => $c !== '' && preg_match('/^blk\d+$/', $name) && isset($d['sp']) ? SwiperSliderShapes::clean($d['sp']) : '', // shape of the box (text blocks)
			);
			if($rot !== 0) $bgs[$name]['rot'] = $rot;
			if($z !== 100) $bgs[$name]['z'] = $z;
			if($zm !== 0) $bgs[$name]['zm'] = $zm;
			if(self::isIconName($name)) {
				// Background shape of an icon element: circle / rounded square (a square is a background color without a form) and the distance of the icon to its edge
				if(isset($d['ish']) && in_array($d['ish'], array('circle', 'round', 'squircle', 'leaf', 'hex', 'burst'), true)) $bgs[$name]['ish'] = $d['ish'];
				if(isset($d['pd']) && is_numeric($d['pd'])) $bgs[$name]['pd'] = max(0, min(40, (int) $d['pd']));
			}
			if($ics !== '') {
				$bgs[$name]['ics'] = $ics;
				foreach(array('icsx' => array(-20, 20), 'icsy' => array(-20, 20), 'icsb' => array(0, 40), 'icsa' => array(0, 100)) as $k => $r) {
					if(isset($d[$k]) && is_numeric($d[$k])) $bgs[$name][$k] = max($r[0], min($r[1], (int) $d[$k]));
				}
				$icsc = SwiperSliderSanitizer::normalizeColor(isset($d['icsc']) ? $d['icsc'] : '');
				if($icsc !== '') $bgs[$name]['icsc'] = $icsc;
			}
			if($imgSet) {
				foreach(array('mp', 'mw', 'mg') as $k) {
					if(isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null) $bgs[$name][$k] = $d[$k];
				}
			}
			if($tshadow !== '') {
				// Text shadow settings (only for the admin form; the frontend gets them from textShadowStyle())
				foreach(array('ts', 'tsx', 'tsy', 'tsb', 'tsa', 'tsc') as $k) {
					if(isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null) $bgs[$name][$k] = $d[$k];
				}
			}
			if($icon !== '') {
				// Icon settings (only for the admin form; the frontend builds the icon in blockIconHtml())
				$bgs[$name]['i'] = $icon;
				foreach(array('ip', 'isz', 'ig', 'iw', 'ic') as $k) {
					if(isset($d[$k]) && $d[$k] !== '' && $d[$k] !== null) $bgs[$name][$k] = $d[$k];
				}
			}
		}
		return $bgs;
	}

	/**
	 * Custom properties of the text shadow of a block (Styling > Text)
	 *
	 * @param string $name blk1 ... blk8
	 * @return string
	 */
	public function textShadowStyle($name) {
		$v = $this->filedata('bg');
		if(!is_array($v)) return '';
		$d = self::elementValue($v, $name);
		if(!is_array($d) || !isset($d['ts']) || !in_array($d['ts'], array('soft', 'hard', 'glow', 'outline', 'lift'), true)) return '';
		$style = '--sw-ts:' . $d['ts'] . ';';
		if(isset($d['tsx']) && is_numeric($d['tsx'])) $style .= '--sw-ts-x:' . max(-20, min(20, (int) $d['tsx'])) . 'px;';
		if(isset($d['tsy']) && is_numeric($d['tsy'])) $style .= '--sw-ts-y:' . max(-20, min(20, (int) $d['tsy'])) . 'px;';
		if(isset($d['tsb']) && is_numeric($d['tsb'])) $style .= '--sw-ts-b:' . max(0, min(40, (int) $d['tsb'])) . 'px;';
		if(isset($d['tsa']) && is_numeric($d['tsa'])) $style .= '--sw-ts-a:' . max(0, min(100, (int) $d['tsa'])) . ';';
		$c = SwiperSliderSanitizer::normalizeColor(isset($d['tsc']) ? $d['tsc'] : '');
		if($c !== '') $style .= '--sw-ts-c:' . $c . ';';
		return $style;
	}

	/**
	 * Icon of a text block (Styling > Icon): markup and position
	 *
	 * @param int $n Block number 1-8
	 * @return array array('html' => markup or '', 'after' => true when it belongs behind the text, 'side' => true for a column left / right of the text)
	 */
	public function blockIconHtml($n) {
		$none = array('html' => '', 'after' => false, 'side' => false);
		$v = $this->filedata('bg');
		if(!is_array($v)) $v = array();
		$d = self::elementValue($v, self::blockName($n));
		if(!is_array($d)) $d = array();
		if(empty($d['i'])) return $none;
		$svg = SwiperSliderIcons::svg(SwiperSliderIcons::clean($d['i']));
		if($svg === '') return $none;
		$style = '';
		if(isset($d['isz']) && is_numeric($d['isz'])) $style .= '--sw-bi-sz:' . round(max(50, min(400, (int) $d['isz'])) / 100, 2) . 'em;';
		if(isset($d['ig']) && is_numeric($d['ig'])) $style .= '--sw-bi-g:' . max(0, min(40, (int) $d['ig'])) . 'px;';
		if(isset($d['iw']) && is_numeric($d['iw'])) $style .= '--sw-bi-w:' . round(max(50, min(200, (int) $d['iw'])) / 50, 2) . ';';
		$c = SwiperSliderSanitizer::normalizeColor(isset($d['ic']) ? $d['ic'] : '');
		if($c !== '') $style .= '--sw-bi-c:' . $c . ';';
		if($this->blockClass($n) !== '') $style = ''; // CSS classes of its own: the icon is styled by them
		$pos = isset($d['ip']) ? $d['ip'] : 'above';
		if($pos === 'before') $pos = 'left';
		if(!in_array($pos, array('below', 'left', 'right'), true)) $pos = 'above';
		return array(
			'html' => '<div class="swiper-slide__bicon swiper-slide__bicon--' . $pos . '"' . ($style !== '' ? ' style="' . $style . '"' : '') . '>' . $svg . '</div>',
			'after' => $pos === 'below',
			'side' => $pos === 'left' || $pos === 'right',
		);
	}

	/**
	 * Inline style of the box of an element (background, padding, radius, border, shadow); empty without a box
	 *
	 * @param string $name Element name (blk1 ..., img1 ...)
	 * @param int $defaultPadding px, used when the element has no own padding
	 * @param int $defaultRadius px, used when the element has no own radius
	 * @return string
	 */
	public function boxStyle($name, $defaultPadding = 16, $defaultRadius = 8) {
		$style = '';
		$bgs = $this->backgrounds();
		if(isset($bgs[$name])) {
			$bg = $bgs[$name];
			// Shadow of the icon of an icon element (follows the outline of the icon)
			if(self::isIconName($name) && !empty($bg['ics'])) {
				$style .= '--sw-ics:' . $bg['ics'] . ';';
				foreach(array('icsx', 'icsy', 'icsb') as $k) if(isset($bg[$k])) $style .= '--sw-' . $k . ':' . $bg[$k] . 'px;';
				if(isset($bg['icsa'])) $style .= '--sw-icsa:' . $bg['icsa'] . ';';
				if(!empty($bg['icsc'])) $style .= '--sw-icsc:' . $bg['icsc'] . ';';
			}
			if(self::isIconName($name)) {
				if(!empty($bg['ish'])) $style .= '--sw-ish:' . $bg['ish'] . ';';
				if(isset($bg['pd'])) $style .= '--sw-icp:' . $bg['pd'] . '%;';
			}
			// An image that is only rotated has no box (background, border, shadow)
			$boxless = (self::isImageName($name) || self::isIconName($name)) && $bg['c'] === '' && $bg['bw'] === 0 && $bg['sh'] === '';
			// A text block that has only a zoom has no box either
			if((!empty($bg['z']) || !empty($bg['zm'])) && $bg['c'] === '' && $bg['bw'] === 0 && $bg['sh'] === '' && empty($bg['i']) && empty($bg['ts']) && !isset($bg['mp']) && !isset($bg['mw']) && !isset($bg['mg'])) $boxless = true;
			if(!$boxless) {
				if($bg['c'] !== '') {
					$rgb = sscanf($bg['c'], '#%02x%02x%02x');
					$alpha = rtrim(rtrim(sprintf('%.2F', $bg['a'] / 100), '0'), '.');
					if($alpha === '') $alpha = '0';
					$style .= '--sw-bg:rgba(' . implode(',', $rgb) . ',' . $alpha . ');';
					if($bg['g'] !== '') {
						// Gradient: the second color has the same opacity
						$rgb2 = sscanf($bg['g'], '#%02x%02x%02x');
						$style .= '--sw-bg2:rgba(' . implode(',', $rgb2) . ',' . $alpha . ');';
						if($bg['gd'] !== null) $style .= '--sw-bgd:' . $bg['gd'] . 'deg;';
					}
				} else {
					$style .= '--sw-bg:rgba(0,0,0,0);'; // a box with a border / shadow only
				}
				// The stored values are px at a text size of 16 px; the padding is written in em, so it grows with the text size
				$style .= '--sw-pad:' . self::padEm($bg['p'] !== null ? $bg['p'] : (int) $defaultPadding) . ';';
				if($bg['px'] !== null) $style .= '--sw-padx:' . self::padEm($bg['px']) . ';';
				$style .= '--sw-rad:' . ($bg['r'] !== null ? $bg['r'] : (int) $defaultRadius) . 'px;';
				if($bg['bw'] > 0) {
					$style .= '--sw-bdw:' . $bg['bw'] . 'px;';
					if($bg['bc'] !== '') $style .= '--sw-bdc:' . $bg['bc'] . ';';
					if($bg['bs'] !== '') $style .= '--sw-bds:' . $bg['bs'] . ';';
				}
				if($bg['sh'] !== '') {
					$style .= '--sw-sh:' . $bg['sh'] . ';';
					if($bg['sa'] !== null) $style .= '--sw-sha:' . $bg['sa'] . ';';
					if($bg['sx'] !== null) $style .= '--sw-shx:' . $bg['sx'] . 'px;';
					if($bg['sy'] !== null) $style .= '--sw-shy:' . $bg['sy'] . 'px;';
					if($bg['sb'] !== null) $style .= '--sw-shb:' . $bg['sb'] . 'px;';
					if($bg['sc'] !== '') $style .= '--sw-shc:' . $bg['sc'] . ';';
				}
			}
			if(!empty($bg['rot'])) $style .= '--sw-rot:' . (int) $bg['rot'] . 'deg;';
			if(!empty($bg['z']) || !empty($bg['zm'])) {
				$style .= '--sw-z:' . round((!empty($bg['z']) ? $bg['z'] : 100) / 100, 2) . ';';
				if(!empty($bg['zm'])) $style .= '--sw-zm:' . round($bg['zm'] / 100, 2) . ';'; // small screens
			}
		}
		return $style;
	}

	/**
	 * CSS classes of a text block with a shape (leading space), empty without shape
	 *
	 * @param string $name blk1 ...
	 * @return string
	 */
	public function shapeClass($name) {
		if($this->isOwnBlock($name)) return '';
		$bgs = $this->backgrounds();
		return isset($bgs[$name]) && $bgs[$name]['sp'] !== '' ? SwiperSliderShapes::classes($bgs[$name]['sp']) : '';
	}

	/**
	 * Inline SVG of the shape behind the text of a block (empty for no shape and for the shapes drawn with CSS)
	 *
	 * @param string $name blk1 ...
	 * @param string $uid Unique part of the id of a gradient on the page
	 * @return string
	 */
	public function shapeSvg($name, $uid = '') {
		if($this->isOwnBlock($name)) return '';
		$bgs = $this->backgrounds();
		if(!isset($bgs[$name]) || $bgs[$name]['sp'] === '') return '';
		$bg = $bgs[$name];
		$rgba = function($hex) use ($bg) {
			$rgb = sscanf($hex, '#%02x%02x%02x');
			$alpha = rtrim(rtrim(sprintf('%.2F', $bg['a'] / 100), '0'), '.');
			return 'rgba(' . implode(',', $rgb) . ',' . ($alpha === '' ? '0' : $alpha) . ')';
		};
		return SwiperSliderShapes::svg($bg['sp'], array(
			'fill' => $rgba($bg['c']),
			'fill2' => $bg['g'] !== '' ? $rgba($bg['g']) : '',
			'angle' => $bg['gd'] !== null ? $bg['gd'] : 0,
			'stroke' => $bg['bw'] > 0 ? ($bg['bc'] !== '' ? $bg['bc'] : 'currentColor') : '',
			'sw' => $bg['bw'],
			'dash' => $bg['bs'],
			'uid' => $uid . $name,
		));
	}

	/**
	 * Inline style of one image element: its box (background, border, shadow; no padding or rounded corners until set)
	 *
	 * @param int $n Image number 1-4
	 * @return string
	 */
	public function imageStyle($n) {
		if($this->imageClass($n) !== '') return ''; // CSS classes of its own: no box styling, no rotation
		return $this->boxStyle(self::imageName($n), 0, 0);
	}

	/**
	 * Padding of a box in em: the stored px values refer to a text size of 16 px
	 *
	 * @param int|float $px
	 * @return string e.g. "1em"
	 */
	public static function padEm($px) {
		return rtrim(rtrim(sprintf('%.4F', $px / 16), '0'), '.') . 'em';
	}

	/**
	 * Inline style of one text block: background box, padding, radius and mobile text size
	 *
	 * @param int $n Block number 1-8
	 * @param int $defaultPadding px (at 16 px text size), used when the block has no own padding
	 * @param int $defaultRadius px, used when the block has no own radius
	 * @return string Empty when the block has neither a background nor a text size override
	 */
	public function blockStyle($n, $defaultPadding = 16, $defaultRadius = 8) {
		$name = self::blockName($n);
		if($this->blockClass($n) !== '') return ''; // CSS classes of its own: no inline style
		$style = $this->boxStyle($name, $defaultPadding, $defaultRadius);
		$type = $this->mobileType();
		if(isset($type[$name]['lh'])) $style .= '--sw-m-lh:' . rtrim(rtrim(sprintf('%.2F', $type[$name]['lh']), '0'), '.') . ';';
		if(isset($type[$name]['ls'])) $style .= '--sw-m-ls:' . rtrim(rtrim(sprintf('%.3F', $type[$name]['ls']), '0'), '.') . 'em;';
		$scales = array(); // the mobile text size of a block was replaced by the zoom of the small view
		if(isset($scales[$name])) $style .= '--sw-fs:' . rtrim(rtrim(sprintf('%.2F', $scales[$name] / 100), '0'), '.') . ';';
		return $style;
	}

	/**
	 * Mobile line height and letter spacing of the text blocks (absolute values, only blocks with an override)
	 *
	 * @return array Block name => array('lh' => 0.8-3 (line height factor), 'ls' => -0.1-0.5 (letter spacing in em))
	 */
	public function mobileType() {
		return $this->typeData('mobileType');
	}

	/**
	 * @param string $key 'mobileType'
	 * @return array
	 */
	protected function typeData($key) {
		$v = $this->filedata($key);
		$out = array();
		if(!is_array($v)) return $out;
		foreach(self::$layoutElements as $name) {
			if(self::isButtonName($name) || !isset($v[$name]) || !is_array($v[$name])) continue;
			$d = $v[$name];
			$row = array();
			if(isset($d['lh']) && is_numeric($d['lh'])) $row['lh'] = max(0.8, min(3, (float) $d['lh']));
			if(isset($d['ls']) && is_numeric($d['ls'])) $row['ls'] = max(-0.2, min(0.5, (float) $d['ls']));
			if($row) $out[$name] = $row;
		}
		return $out;
	}

	/**
	 * Mobile text size overrides of this slide (percent per element)
	 *
	 * @return array Element name => percent (30-100); only elements with an override
	 */
	public function fontScales() {
		$v = $this->filedata('fontScale');
		$scales = array();
		if(!is_array($v)) return $scales;
		foreach(self::$layoutElements as $name) {
			$d = self::elementValue($v, $name);
			if($d !== null && is_numeric($d)) $scales[$name] = max(10, min(100, (int) $d));
		}
		return $scales;
	}

	/**
	 * Inline style (CSS custom properties) for the freely positioned text block
	 *
	 * @return string Empty when the slide uses the 3x3 position
	 */
	public function textBoxStyle() {
		$box = $this->textBox();
		if(!$box) return '';
		$fmt = function($n) { return rtrim(rtrim(sprintf('%.1F', $n), '0'), '.'); };
		$style = '--sw-x:' . $fmt($box['x']) . '%;--sw-y:' . $fmt($box['y']) . '%;--sw-w:' . $fmt($box['w']) . '%;';
		$mobile = $this->textBox(true);
		if($mobile) {
			$style .= '--sw-xm:' . $fmt($mobile['x']) . '%;--sw-ym:' . $fmt($mobile['y']) . '%;--sw-wm:' . $fmt($mobile['w']) . '%;';
		}
		return $style;
	}

	/**
	 * The stored slide data with the old headline/text values mapped to blocks 1 and 2
	 *
	 * Slides saved before the free text blocks have "headline" and "text" (plus one key per language).
	 * As long as a slide has no block data of its own they are shown as block 1 and 2.
	 *
	 * @return array
	 */
	public function blockData() {
		$data = $this->slideData();
		foreach($data as $key => $value) {
			if(preg_match('/^blk\d/', $key)) return $data;
		}
		foreach($data as $key => $value) {
			if(preg_match('/^(headline|text)(\d*)$/', $key, $m)) {
				$data[($m[1] === 'headline' ? 'blk1' : 'blk2') . $m[2]] = $value;
			}
		}
		return $data;
	}

	/**
	 * Text blocks of the current language that have content
	 *
	 * Filtered again on output (allowed tags, classes and font styles only).
	 *
	 * @return string[] Block number => safe HTML
	 */
	public function getBlocks() {
		$data = $this->blockData();
		$blocks = array();
		for($n = 1; $n <= self::MAX_BLOCKS; $n++) {
			$raw = trim(SwiperSliderLang::value($data, self::blockName($n)));
			$html = $raw === '' ? '' : SwiperSliderSanitizer::cleanHtml($raw);
			// A block with just an image or an icon is shown too
			if($html !== '' || $this->blockHasMedia($n)) $blocks[$n] = $html;
		}
		return $blocks;
	}

	/**
	 * Plain text of the first text block (line breaks become spaces)
	 *
	 * @return string
	 */
	public function getHeadlineText() {
		$blocks = $this->getBlocks();
		if(!$blocks) return '';
		$html = preg_replace('~<br\s*/?>|</p>~i', ' ', reset($blocks));
		$text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
		return trim(preg_replace('/\s+/', ' ', $text));
	}

	/**
	 * Get valid buttons for the current language
	 *
	 * @return SwiperSliderButton[]
	 */
	public function getButtons() {
		$rows = $this->filedata('buttons');
		$buttons = array();
		if(!is_array($rows)) return $buttons;
		foreach($rows as $row) {
			if(!is_array($row)) continue;
			$button = new SwiperSliderButton($row);
			if($button->isValid()) $buttons[] = $button;
		}
		return $buttons;
	}

	/**
	 * Valid buttons by element name: the n-th saved button is the element btn<n> (a button without label or link leaves a gap)
	 *
	 * @return SwiperSliderButton[] btn1 => button, ...
	 */
	public function buttonElements() {
		$rows = $this->filedata('buttons');
		$out = array();
		if(!is_array($rows)) return $out;
		$n = 0;
		foreach($rows as $row) {
			if(!is_array($row)) continue;
			$n++;
			if($n > self::MAX_BUTTONS) break;
			$button = new SwiperSliderButton($row);
			if($button->isValid()) $out[self::buttonName($n)] = $button;
		}
		return $out;
	}

	/**
	 * Alt text: the image description of the current language, falling back to the headline
	 *
	 * @return string
	 */
	public function getAlt() {
		$alt = trim((string) $this->description());
		return $alt !== '' ? $alt : $this->getHeadlineText();
	}
}
