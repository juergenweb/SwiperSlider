<?php namespace ProcessWire;

/**
 * SwiperSliderChecks
 *
 * Looks at a slide and says what an editor should know about it: image, buttons, translations,
 * timelines and hidden elements. Nothing here blocks anything: these are hints.
 *
 * It is used through `SwiperSliderChecks::run($slide, $options)`; the checklist in the page editor shows the result.
 *
 * This file is part of the SwiperSlider module for ProcessWire 3.x
 */
class SwiperSliderChecks extends Wire {

	/**
	 * Get the checks for a slide
	 *
	 * @param SwiperSlide $slide
	 * @param array $options Field settings: autoplay (bool), autoplayDelay (ms), imageWidths (string like "480,768,1200,1920"),
	 *  contrast (bool, default true: false leaves out the check of the text on the image)
	 * @return WireData[] Each with:
	 *  - `name` (string): Identifier of the check, i.e. "alt", "imageSize", "button1", "translations", "timeline", "hidden".
	 *  - `group` (string): "image", "buttons", "translations", "timeline" or "hidden".
	 *  - `status` (string): "ok", "todo" (missing, the editor can add it), "warning" (worth knowing) or "info".
	 *  - `label` (string): What was found, in a few words.
	 *  - `note` (string): What to do about it, blank when there is nothing to do.
	 */
	public function run(SwiperSlide $slide, array $options = array()) {

		$checks = array();
		foreach($this->checkImage($slide, $options) as $c) $checks[] = $c;
		if(!isset($options['contrast']) || $options['contrast']) foreach($this->checkContrast($slide, $options) as $c) $checks[] = $c;
		foreach($this->checkButtons($slide) as $c) $checks[] = $c;
		foreach($this->checkTranslations($slide) as $c) $checks[] = $c;
		foreach($this->checkTimeline($slide, $options) as $c) $checks[] = $c;
		foreach($this->checkHidden($slide) as $c) $checks[] = $c;
		return $checks;
	}

	/**
	 * Count the checks that ask for attention
	 *
	 * @param WireData[] $checks As returned by run()
	 * @return int
	 */
	public function countOpen(array $checks) {
		$n = 0;
		foreach($checks as $check) {
			if($check->status === 'todo' || $check->status === 'warning') $n++;
		}
		return $n;
	}

	/**
	 * Image: description for screen readers, size
	 *
	 * @param SwiperSlide $slide
	 * @param array $options
	 * @return WireData[]
	 */
	protected function checkImage(SwiperSlide $slide, array $options) {

		$checks = array();
		$description = trim((string) $slide->description());
		$headline = $slide->getHeadlineText();

		if($description !== '') {
			$checks[] = $this->check('alt', 'image', 'ok', $this->_('Image description is there'));
		} else if($headline !== '') {
			$checks[] = $this->check('alt', 'image', 'info', $this->_('No image description: the first text is used instead'),
				$this->_('Screen readers read the description of the image. Describe what it shows, in the image settings.'));
		} else {
			$checks[] = $this->check('alt', 'image', 'todo', $this->_('Image description missing'),
				$this->_('The slide has no text either, so screen readers have nothing to say about it. Describe what the image shows, in the image settings.'));
		}

		$width = (int) $slide->width();
		$height = (int) $slide->height();
		if($width > 0) {
			// the largest sizes the slider makes: an image narrower than the second largest is shown enlarged on wide screens
			$widths = array_filter(array_map('intval', preg_split('/[\s,]+/', (string) (isset($options['imageWidths']) ? $options['imageWidths'] : ''), -1, PREG_SPLIT_NO_EMPTY)));
			rsort($widths);
			$need = $widths ? (isset($widths[1]) ? $widths[1] : $widths[0]) : 1200;
			if($width < $need) {
				$checks[] = $this->check('imageSize', 'image', 'warning', sprintf($this->_('Image is small: %1$d × %2$d pixels'), $width, $height),
					sprintf($this->_('On wide screens the image is shown enlarged and looks blurred. Use an image that is at least %d pixels wide.'), $need));
			} else {
				$checks[] = $this->check('imageSize', 'image', 'ok', sprintf($this->_('Image size: %1$d × %2$d pixels'), $width, $height));
			}
		}

		// Mobile section of the main image (no own mobile image): the largest frame of the mobile ratio inside the desktop frame
		$minW0 = isset($options['mobileMinWidth']) ? (int) $options['mobileMinWidth'] : 780;
		$dr = $this->ratioOf(isset($options['imageRatio']) ? $options['imageRatio'] : '');
		$mr = $this->ratioOf(isset($options['mobileRatio']) ? $options['mobileRatio'] : '');
		if(!$slide->getMobileImage() && $mr && $width > 0 && $height > 0) {
			$ir = $width / $height;
			$win = function($r) use ($ir) { $vr = $r[0] / $r[1]; return $ir > $vr ? array($vr / $ir, 1) : array(1, $ir / $vr); };
			$rm = $mr[0] / $mr[1];
			if($dr) {
				$dw = $win($dr);
				$my = min($dw[1], $dw[0] * $ir / $rm);
				$secW = $my * $rm / $ir * $width;
			} else {
				$w0 = $win($mr);
				$secW = $w0[0] * $width;
			}
			if($secW > 0 && $secW < $minW0 - 0.5) {
				$needW = (int) ceil($width * $minW0 / $secW);
				$checks[] = $this->check('mobileSection', 'image', 'warning', sprintf($this->_('Mobile section is small: %d pixels wide'), (int) round($secW)),
					sprintf($this->_('Recommended: at least %1$d pixels. Upload a slider image at least %2$d pixels wide or use an own mobile image.'), $minW0, $needW));
			}
		}

		// Own mobile image: at least the minimum width and, for the mobile ratio, the height that belongs to it
		$mobile = $slide->getMobileImage();
		if($mobile) {
			$mw = (int) $mobile->width;
			$mh = (int) $mobile->height;
			$minW = isset($options['mobileMinWidth']) ? (int) $options['mobileMinWidth'] : 780;
			$minH = 0;
			if(isset($options['mobileRatio']) && preg_match('/^\s*(\d+(?:\.\d+)?)\s*[:x\/]\s*(\d+(?:\.\d+)?)\s*$/', (string) $options['mobileRatio'], $m) && (float) $m[1] > 0 && (float) $m[2] > 0) {
				$minH = (int) ceil($minW * (float) $m[2] / (float) $m[1]);
			}
			if($mw > 0 && ($mw < $minW || ($minH > 0 && $mh < $minH))) {
				$checks[] = $this->check('mobileSize', 'image', 'warning', sprintf($this->_('Mobile image is small: %1$d × %2$d pixels'), $mw, $mh),
					$minH > 0
						? sprintf($this->_('Recommended: at least %1$d × %2$d pixels, otherwise the image looks blurred on high-resolution phones.'), $minW, $minH)
						: sprintf($this->_('Recommended: at least %d pixels wide, otherwise the image looks blurred on high-resolution phones.'), $minW));
			} else if($mw > 0) {
				$checks[] = $this->check('mobileSize', 'image', 'ok', sprintf($this->_('Mobile image size: %1$d × %2$d pixels'), $mw, $mh));
			}
		}

		return $checks;
	}

	/**
	 * Text on the image: is the text color readable against the part of the image behind each text block (desktop)?
	 * An estimate: the image is cut to the slide ratio around its center, the average color behind the frame of the text is taken,
	 * darkened by the overlay and, for a box color, mixed with it. Texts with a contrast below 3:1 are reported.
	 *
	 * @param SwiperSlide $slide
	 * @param array $options
	 * @return WireData[]
	 */
	protected function checkContrast(SwiperSlide $slide, array $options) {

		$checks = array();
		if(!function_exists('imagecreatefromstring')) return $checks;
		$blocks = $slide->getBlocks();
		$layout = $slide->layout(false);
		if(!$blocks || !$layout) return $checks;

		try {
			$small = $slide->width(240);
			$file = $small && is_file($small->filename) ? $small->filename : '';
			$img = $file ? @imagecreatefromstring((string) file_get_contents($file)) : false;
		} catch(\Exception $e) {
			$img = false;
		}
		if(!$img) return $checks;

		$iw = imagesx($img);
		$ih = imagesy($img);
		// The part of the image the slide shows (centered cut to the ratio of the slide)
		$cx = 0; $cy = 0; $cw = $iw; $ch = $ih;
		$dr = $this->ratioOf(isset($options['imageRatio']) ? $options['imageRatio'] : '');
		if($dr && $iw > 0 && $ih > 0) {
			$want = $dr[0] / $dr[1];
			if($iw / $ih > $want) { $cw = (int) round($ih * $want); $cx = (int) floor(($iw - $cw) / 2); }
			else { $ch = (int) round($iw / $want); $cy = (int) floor(($ih - $ch) / 2); }
		}
		$overlay = max(0, min(80, (int) $slide->overlay)) / 100;
		$hidden = $slide->hiddenElements();
		$bgs = $slide->backgrounds();
		$evaluated = 0;

		foreach($blocks as $n => $html) {
			$name = 'blk' . $n;
			if(!isset($layout[$name]) || !empty($hidden[$name]['desktop'])) continue;
			// A text block of just a non-breaking space (what the editor leaves in an empty paragraph) has no text
			$text = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8')));
			if($text === '') continue;

			// Region behind the text (percent of the slide); the height of the text is estimated
			$b = $layout[$name];
			$lines = max(1, min(4, (int) ceil(mb_strlen($text) / max(8, $b['w'] * 0.6))));
			$hPct = min(100 - $b['y'], 6 + 7 * $lines);
			$x0 = $cx + (int) floor($cw * $b['x'] / 100); $x1 = $cx + (int) ceil($cw * min(100, $b['x'] + $b['w']) / 100);
			$y0 = $cy + (int) floor($ch * $b['y'] / 100); $y1 = $cy + (int) ceil($ch * min(100, $b['y'] + $hPct) / 100);
			$x1 = max($x0 + 1, min($iw, $x1)); $y1 = max($y0 + 1, min($ih, $y1));
			$sum = array(0, 0, 0); $count = 0;
			$stepX = max(1, (int) floor(($x1 - $x0) / 24)); $stepY = max(1, (int) floor(($y1 - $y0) / 24));
			for($y = $y0; $y < $y1; $y += $stepY) {
				for($x = $x0; $x < $x1; $x += $stepX) {
					$rgb = imagecolorat($img, $x, $y);
					$sum[0] += ($rgb >> 16) & 255; $sum[1] += ($rgb >> 8) & 255; $sum[2] += $rgb & 255;
					$count++;
				}
			}
			if(!$count) continue;
			$bg = array($sum[0] / $count, $sum[1] / $count, $sum[2] / $count);
			foreach($bg as $i => $v) $bg[$i] = $v * (1 - $overlay); // black overlay
			// Box color behind the text
			if(!empty($bgs[$name]['c']) && ($c = $this->parseColor($bgs[$name]['c']))) {
				$a = (isset($bgs[$name]['a']) ? (int) $bgs[$name]['a'] : 100) / 100;
				foreach($bg as $i => $v) $bg[$i] = $v * (1 - $a) + $c[$i] * $a;
			}
			$lumBg = $this->luminance($bg);

			// Text colors: those set in the text, else the default (white)
			$colors = array();
			if(preg_match_all('/(?<![-\w])color\s*:\s*(#[0-9a-f]{3,6}\b|rgba?\([^)]*\))/i', (string) $html, $mm)) {
				foreach($mm[1] as $col) { if($c = $this->parseColor($col)) $colors[] = $c; }
			}
			if(!$colors) $colors[] = array(255, 255, 255);
			$worst = 21.0;
			foreach($colors as $c) {
				$l = $this->luminance($c);
				$ratio = (max($l, $lumBg) + 0.05) / (min($l, $lumBg) + 0.05);
				if($ratio < $worst) $worst = $ratio;
			}
			$evaluated++;
			if($worst < 3.0) {
				$checks[] = $this->check('contrast' . $n, 'image', 'warning', sprintf($this->_('Text %d may be hard to read on the image'), $n),
					sprintf($this->_('The contrast between the text and the image behind it is low (about %s : 1). Darken the image with the overlay, give the text a background color or change the text color.'), $this->number($worst)));
			}
		}
		if($evaluated && !$checks) $checks[] = $this->check('contrast', 'image', 'ok', $this->_('Texts are readable on the image'));
		return $checks;
	}

	/**
	 * @param string $color #rgb, #rrggbb or rgb()/rgba()
	 * @return array|null red, green, blue
	 */
	protected function parseColor($color) {
		$color = trim((string) $color);
		if(preg_match('/^#([0-9a-f]{3})$/i', $color, $m)) return array(hexdec($m[1][0] . $m[1][0]), hexdec($m[1][1] . $m[1][1]), hexdec($m[1][2] . $m[1][2]));
		if(preg_match('/^#([0-9a-f]{6})$/i', $color, $m)) return array(hexdec(substr($m[1], 0, 2)), hexdec(substr($m[1], 2, 2)), hexdec(substr($m[1], 4, 2)));
		if(preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/i', $color, $m)) return array(min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
		return null;
	}

	/**
	 * Relative luminance (WCAG) of an sRGB color
	 *
	 * @param array $rgb red, green, blue (0-255)
	 * @return float
	 */
	protected function luminance(array $rgb) {
		$l = array();
		foreach($rgb as $v) {
			$v = max(0, min(255, $v)) / 255;
			$l[] = $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4);
		}
		return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
	}

	/**
	 * @param string $ratio Like "3:1"
	 * @return array|null width, height
	 */
	protected function ratioOf($ratio) {
		if(!preg_match('/^\s*(\d+(?:\.\d+)?)\s*[:x\/]\s*(\d+(?:\.\d+)?)\s*$/', (string) $ratio, $m)) return null;
		if((float) $m[1] <= 0 || (float) $m[2] <= 0) return null;
		return array((float) $m[1], (float) $m[2]);
	}

	/**
	 * Buttons: label, link, linked page
	 *
	 * @param SwiperSlide $slide
	 * @return WireData[]
	 */
	protected function checkButtons(SwiperSlide $slide) {

		$checks = array();
		$rows = $slide->filedata('buttons');
		if(!is_array($rows) || !count($rows)) return $checks;

		$open = 0;
		$n = 0;
		foreach($rows as $row) {
			if(!is_array($row)) continue;
			$n++;
			$name = sprintf($this->_('Button %d'), $n);

			if(trim((string) (isset($row['label']) ? $row['label'] : '')) === '') {
				$open++;
				$checks[] = $this->check('button' . $n, 'buttons', 'todo', sprintf($this->_('%s: label missing'), $name),
					$this->_('A button without a label is not shown on the website. Write the label in the default language.'));
				continue;
			}

			$linkType = isset($row['linkType']) && $row['linkType'] === 'page' ? 'page' : 'url';

			if($linkType === 'page') {
				$pageId = isset($row['pageId']) ? (int) $row['pageId'] : 0;
				if($pageId < 1) {
					$open++;
					$checks[] = $this->check('button' . $n, 'buttons', 'todo', sprintf($this->_('%s: no page chosen'), $name),
						$this->_('A button without a link is not shown on the website. Search the page the button leads to.'));
					continue;
				}
				$page = $this->wire()->pages->get($pageId);
				if(!$page || !$page->id || $page->isTrash()) {
					$open++;
					$checks[] = $this->check('button' . $n, 'buttons', 'warning', sprintf($this->_('%s: the linked page does not exist any more'), $name),
						$this->_('The button is not shown on the website. Choose another page.'));
					continue;
				}
				if($page->isUnpublished() || !$page->isPublic()) {
					$open++;
					$checks[] = $this->check('button' . $n, 'buttons', 'warning', sprintf($this->_('%1$s: the page “%2$s” is not public'), $name, (string) $page->getUnformatted('title|name')),
						$this->_('Visitors who may not view that page do not see the button. Publish the page, or choose another one.'));
				}
				continue;
			}

			$url = trim((string) (isset($row['url']) ? $row['url'] : ''));
			if($url === '') {
				$open++;
				$checks[] = $this->check('button' . $n, 'buttons', 'todo', sprintf($this->_('%s: link missing'), $name),
					$this->_('A button without a link is not shown on the website. Enter the address the button leads to.'));
			} else if(SwiperSliderSanitizer::cleanUrl($url) === '') {
				$open++;
				$checks[] = $this->check('button' . $n, 'buttons', 'warning', sprintf($this->_('%s: the link is not valid'), $name),
					$this->_('The button is not shown on the website. Use an address of this site (/contact/), a full address (https://…), an email address (mailto:…) or a phone number (tel:…).'));
			}
		}

		if(!$open && $n) {
			$checks[] = $this->check('buttons', 'buttons', 'ok', $n === 1 ? $this->_('1 button, with label and link') : sprintf($this->_('%d buttons, all with label and link'), $n));
		}

		return $checks;
	}

	/**
	 * Translations: texts, button labels and the image description in every language
	 *
	 * Missing translations are not an error: visitors then see the text of the default language.
	 *
	 * @param SwiperSlide $slide
	 * @return WireData[]
	 */
	protected function checkTranslations(SwiperSlide $slide) {

		$checks = array();
		$languages = $this->wire()->languages;
		if(!$languages || count($languages) < 2) return $checks;

		$default = $languages->getDefault();
		$others = array();
		foreach($languages as $language) {
			if($language->id !== $default->id) $others[] = $language;
		}

		$missing = function($lookup) use ($others) {
			$names = array();
			foreach($others as $language) {
				if(!$lookup($language)) $names[(int) $language->id] = (string) $language->get('title|name');
			}
			return $names;
		};
		$filled = function($value) {
			return trim(strip_tags((string) $value, '<img>')) !== '';
		};

		$data = $slide->blockData();
		$found = 0;
		$open = 0;
		$note = $this->_('Visitors in these languages see the text of the default language.');

		for($b = 1; $b <= SwiperSlide::MAX_BLOCKS; $b++) {
			$key = SwiperSlide::blockName($b);
			if(!$filled(isset($data[$key]) ? $data[$key] : '')) continue;
			$found++;
			$names = $missing(function($language) use ($data, $key, $filled) {
				$k = SwiperSliderLang::key($key, $language);
				return $filled(isset($data[$k]) ? $data[$k] : '');
			});
			if($names) {
				$open++;
				$checks[] = $this->withLangs($this->check('translationText' . $b, 'translations', 'info', sprintf($this->_('%1$s: not translated into %2$s'), sprintf($this->_('Text %d'), $b), implode(', ', $names)), $note), $names, $others);
			}
		}

		$rows = $slide->filedata('buttons');
		$n = 0;
		if(is_array($rows)) {
			foreach($rows as $row) {
				if(!is_array($row)) continue;
				$n++;
				if(trim((string) (isset($row['label']) ? $row['label'] : '')) === '') continue;
				$found++;
				$names = $missing(function($language) use ($row) {
					$k = SwiperSliderLang::key('label', $language);
					return trim((string) (isset($row[$k]) ? $row[$k] : '')) !== '';
				});
				if($names) {
					$open++;
					$checks[] = $this->withLangs($this->check('translationButton' . $n, 'translations', 'info', sprintf($this->_('%1$s: label not translated into %2$s'), sprintf($this->_('Button %d'), $n), implode(', ', $names)), $note), $names, $others);
				}
			}
		}

		// Image elements: an own file per language is optional, without one the image of the default language is used
		for($n = 1; $n <= SwiperSlide::MAX_IMAGES; $n++) {
			if(!$slide->imageFile($n, (int) $default->id)) continue;
			$found++;
			$names = $missing(function($language) use ($slide, $n) {
				return (bool) $slide->imageFile($n, (int) $language->id);
			});
			if($names) {
				$open++;
				$checks[] = $this->withLangs($this->check('translationImage' . $n, 'translations', 'info', sprintf($this->_('%1$s: not translated into %2$s'), sprintf($this->_('Image %d'), $n), implode(', ', $names)),
					$this->_('Visitors in these languages see the image of the default language.')), $names, $others);
			}
		}

		if(trim((string) $slide->description()) !== '') {
			$found++;
			$names = $missing(function($language) use ($slide) {
				return trim((string) $slide->description($language)) !== '';
			});
			if($names) {
				$open++;
				$checks[] = $this->withLangs($this->check('translationAlt', 'translations', 'info', sprintf($this->_('Image description: not translated into %s'), implode(', ', $names)),
					$this->_('Screen readers in these languages read the description of the default language.')), $names, $others);
			}
		}

		if($found && !$open) {
			$checks[] = $this->check('translations', 'translations', 'ok', sprintf($this->_('Translations: complete in all %d languages'), count($languages)));
		}

		return $checks;
	}

	/**
	 * Timelines: elements that never appear or are still visible when the slide changes
	 *
	 * @param SwiperSlide $slide
	 * @param array $options
	 * @return WireData[]
	 */
	protected function checkTimeline(SwiperSlide $slide, array $options) {

		$checks = array();
		$timelines = $slide->timelines();
		if(!$timelines) return $checks;

		$exists = $this->existingElements($slide);
		$auto = !empty($options['autoplay']) ? max(1, (int) (isset($options['autoplayDelay']) ? $options['autoplayDelay'] : 5000)) / 1000 : 0;
		$counted = 0;
		$open = 0;

		foreach($timelines as $name => $tl) {
			if(!isset($exists[$name])) continue;
			$counted++;
			if(!$auto) continue;
			$label = $exists[$name];
			if($tl['s'] >= $auto) {
				$open++;
				$checks[] = $this->check('timeline_' . $name, 'timeline', 'warning', sprintf($this->_('%s would only appear after the slide has changed'), $label),
					sprintf($this->_('The slider moves on after %s seconds, this element starts later. Set an earlier start.'), $this->number($auto)));
			} else if($tl['d'] > 0 && $tl['s'] + $tl['d'] > $auto) {
				$open++;
				$checks[] = $this->check('timeline_' . $name, 'timeline', 'warning', sprintf($this->_('%s is still visible when the slide changes'), $label),
					sprintf($this->_('The slider moves on after %s seconds, this element is meant to stay until later. Shorten the time it is visible.'), $this->number($auto)));
			}
		}

		if($counted && !$open) {
			$checks[] = $this->check('timeline', 'timeline', 'ok', $auto
				? sprintf($this->_('Timelines: all %d elements appear before the slide changes'), $counted)
				: sprintf($this->_('Timelines: %d elements'), $counted));
		}

		return $checks;
	}

	/**
	 * Hidden elements: nobody sees an element hidden on desktop and mobile
	 *
	 * @param SwiperSlide $slide
	 * @return WireData[]
	 */
	protected function checkHidden(SwiperSlide $slide) {

		$checks = array();
		$exists = $this->existingElements($slide);
		$found = 0;

		foreach($slide->hiddenElements() as $name => $h) {
			if(!isset($exists[$name])) continue;
			$found++;
			$label = $exists[$name];
			if($h['desktop'] && $h['mobile']) {
				$checks[] = $this->check('hidden_' . $name, 'hidden', 'warning', sprintf($this->_('%s is hidden on desktop and on mobile'), $label),
					$this->_('Nobody sees this element. Switch “Hide on” off in its settings, or remove the element.'));
			} else {
				$where = $h['desktop'] ? $this->_('desktop') : $this->_('mobile');
				$checks[] = $this->check('hidden_' . $name, 'hidden', 'info', sprintf($this->_('%1$s is hidden on %2$s'), $label, $where));
			}
		}

		if(!$found) $checks[] = $this->check('hidden', 'hidden', 'ok', $this->_('No hidden elements'));

		return $checks;
	}

	/**
	 * The elements of a slide that exist: text blocks with content and buttons with a label
	 *
	 * @param SwiperSlide $slide
	 * @return array Element name => label ("Text 1", "Button 1")
	 */
	protected function existingElements(SwiperSlide $slide) {
		$out = array();
		foreach($slide->getBlocks() as $n => $html) {
			$out[SwiperSlide::blockName($n)] = sprintf($this->_('Text %d'), $n);
		}
		$rows = $slide->filedata('buttons');
		$n = 0;
		if(is_array($rows)) {
			foreach($rows as $row) {
				if(!is_array($row)) continue;
				$n++;
				if($n > SwiperSlide::MAX_BUTTONS) break;
				$out[SwiperSlide::buttonName($n)] = sprintf($this->_('Button %d'), $n);
			}
		}
		for($n = 1; $n <= SwiperSlide::MAX_IMAGES; $n++) {
			if($slide->imageFile($n)) $out[SwiperSlide::imageName($n)] = sprintf($this->_('Image %d'), $n);
		}
		foreach($slide->icons() as $n => $unused) $out[SwiperSlide::iconName($n)] = sprintf($this->_('Icon %d'), $n);
		return $out;
	}

	/**
	 * Remember the languages a translation check is about (their ids), so the editor can open the right language
	 *
	 * @param WireData $check
	 * @param array $names Language names indexed by language id (the languages that are missing)
	 * @param Language[] $others All languages except the default one; those not in $names are translated
	 * @return WireData
	 */
	protected function withLangs(WireData $check, array $names, array $others = array()) {
		$check->set('langs', array_keys($names));
		$done = array();
		foreach($others as $language) {
			if(!isset($names[(int) $language->id])) $done[] = (int) $language->id;
		}
		$check->set('langsDone', $done);
		return $check;
	}

	/**
	 * Make one check
	 *
	 * @param string $name
	 * @param string $group
	 * @param string $status
	 * @param string $label
	 * @param string $note
	 * @return WireData
	 */
	protected function check($name, $group, $status, $label, $note = '') {
		/** @var WireData $check */
		$check = $this->wire(new WireData());
		$check->setArray(array(
			'name' => $name,
			'group' => $group,
			'status' => $status,
			'label' => $label,
			'note' => $note,
		));
		return $check;
	}

	/**
	 * Format a number with one decimal at most
	 *
	 * @param float $value
	 * @return string
	 */
	protected function number($value) {
		$value = round((float) $value, 1);
		return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
	}
}
