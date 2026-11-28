<?php namespace ProcessWire;

/**
 * A single slide button (frontend value object).
 *
 * Built from the raw button array stored in the slide's filedata.
 *
 * @property string $label Localized, plain text (escape on output)
 * @property string $labelMobile Own label of the mobile view in the current language, empty = same as label (escape on output)
 * @property string $href Resolved and sanitized URL
 * @property string $target "_self" or "_blank"
 * @property string $class Own CSS classes (space separated, sanitized). A button with classes is styled by them only: no built-in look, no inline style
 * @property bool $own True when the button has own CSS classes
 * @property string $icon Name of the icon (see SwiperSliderIcons), empty = no icon
 * @property string $iconPos "before" or "after" the label
 * @property string $iconSvg Inline SVG of the icon (safe markup, output as-is)
 * @property string $rel Link rel attribute value
 * @property string $styleVars Inline style with the button's own colors, padding and radius (CSS custom properties), may be empty
 */
class SwiperSliderButton extends WireData {

	/** Animations of the icon on hover (the same names as in slider.css and SwiperPreview.js) */
	const ICON_ANIMATIONS = array('rotate', 'spin', 'grow', 'pulse', 'bounce', 'shake', 'wiggle', 'flip', 'glow');

	/**
	 * @param array $data Raw button data as stored in filedata
	 */
	public function __construct(array $data = array()) {
		parent::__construct();

		$linkType = isset($data['linkType']) && $data['linkType'] === 'page' ? 'page' : 'url';
		$href = '';

		if($linkType === 'page') {
			$pageId = isset($data['pageId']) ? (int) $data['pageId'] : 0;
			if($pageId > 0) {
				$linked = $this->wire()->pages->get($pageId);
				// Only link to pages the current user may view
				if($linked && $linked->id && $linked->viewable()) $href = $linked->url;
			}
		} else {
			$href = SwiperSliderSanitizer::cleanUrl(SwiperSliderLang::value($data, 'url'));
		}

		$target = isset($data['target']) && $data['target'] === '_blank' ? '_blank' : '_self';

		$this->set('label', trim(SwiperSliderLang::value($data, 'label')));
		// Mobile label: only of the current language (no fallback to another language), identical to the label = none
		$lang = $this->wire()->languages ? $this->wire()->user->language : null;
		$mk = SwiperSliderLang::key('labelM', $lang);
		$labelM = isset($data[$mk]) && is_string($data[$mk]) ? trim($data[$mk]) : '';
		$this->set('labelMobile', $labelM !== '' && $labelM !== $this->get('label') ? $labelM : '');
		$this->set('href', $href);
		$this->set('target', $target);
		$this->set('class', self::cleanClasses(isset($data['class']) ? $data['class'] : ''));
		$icon = SwiperSliderIcons::clean(isset($data['icon']) ? $data['icon'] : '');
		$this->set('icon', $icon);
		$this->set('iconPos', isset($data['iconPos']) && $data['iconPos'] === 'after' ? 'after' : 'before');
		$this->set('iconSvg', $icon !== '' ? SwiperSliderIcons::svg($icon) : '');
		$this->set('rel', $target === '_blank' ? 'noopener noreferrer' : '');
		// A button with CSS classes of its own is styled by these classes only: the settings of the admin are not applied
		$this->set('own', $this->get('class') !== '');
		$this->set('styleVars', $this->get('own') ? '' : self::styleVars($data));
	}

	/**
	 * Padding value of a button: whole pixels (older data) or em ("0.6em", follows the font size of the button)
	 *
	 * @param mixed $v Raw value
	 * @param int $maxPx Largest value in px
	 * @param float $maxEm Largest value in em
	 * @return string "12" (px), "0.6em" or '' when empty or invalid
	 */
	public static function padding($v, $maxPx, $maxEm) {
		$v = trim((string) $v);
		if($v === '') return '';
		if(is_numeric($v)) return (string) max(0, min($maxPx, (int) $v));
		if(preg_match('/^(\d+(?:\.\d+)?)em$/', $v, $m)) return rtrim(rtrim(sprintf('%.3F', max(0, min($maxEm, (float) $m[1]))), '0'), '.') . 'em';
		return '';
	}

	/**
	 * Shadow variables for the row of buttons
	 *
	 * @param string $styleVars
	 * @return string
	 */
	public static function rowVars($styleVars) {
		// Shadow colour and opacity also on the row of buttons: the drop-shadow of the cut-out forms (chevron, notched) sits on the row
		return preg_match_all('/--sw-b-sh[caxyb]:[^;]+;/', (string) $styleVars, $m) ? implode('', $m[0]) : '';
	}

	/**
	 * Individual colors, padding and corner radius of a button as inline CSS custom properties
	 *
	 * Keys of the raw data: bg (#rrggbb), bgA (opacity 0-100), bgP (padding height, px or em), bgPX (padding width, px or em), bgR (radius px),
	 * fg (text color), fgH (text color on hover), bgH (background on hover). Empty = the CSS decides.
	 *
	 * @param array $d Raw button data
	 * @return string e.g. "--sw-b-bg:rgba(0,0,0,.6);--sw-b-rad:8px;"
	 */
	/**
	 * Inline style (CSS custom properties) of a button's settings
	 *
	 * @param array $d
	 * @return string
	 */
	public static function styleVars(array $d) {
		$style = '';
		$bg = SwiperSliderSanitizer::normalizeColor(isset($d['bg']) ? (string) $d['bg'] : '');
		if($bg !== '') {
			$rgb = sscanf($bg, '#%02x%02x%02x');
			$a = isset($d['bgA']) && is_numeric($d['bgA']) ? max(0, min(100, (int) $d['bgA'])) : 100;
			$alpha = rtrim(rtrim(sprintf('%.2F', $a / 100), '0'), '.');
			if($alpha === '') $alpha = '0';
			$style .= '--sw-b-bg:rgba(' . implode(',', $rgb) . ',' . $alpha . ');';
			// Gradient: second color (same opacity) and angle
			$bg2 = SwiperSliderSanitizer::normalizeColor(isset($d['bgG']) ? (string) $d['bgG'] : '');
			if($bg2 !== '') {
				$rgb2 = sscanf($bg2, '#%02x%02x%02x');
				$style .= '--sw-b-bg2:rgba(' . implode(',', $rgb2) . ',' . $alpha . ');';
				$deg = isset($d['bgD']) && is_numeric($d['bgD']) ? max(0, min(360, (int) $d['bgD'])) : 0;
				$style .= '--sw-b-bgd:' . $deg . 'deg;';
			}
		}
		foreach(array('bgP' => array('--sw-b-pad', 64, 6), 'bgPX' => array('--sw-b-padx', 96, 10)) as $key => $def) {
			if(!isset($d[$key])) continue;
			$pad = self::padding($d[$key], $def[1], $def[2]);
			if($pad !== '') $style .= $def[0] . ':' . $pad . (substr($pad, -2) === 'em' ? '' : 'px') . ';';
		}
		if(isset($d['bgR']) && is_numeric($d['bgR'])) $style .= '--sw-b-rad:' . max(0, min(60, (int) $d['bgR'])) . 'px;';
		// Form: pill = full radius; chevron / notched are cut out with CSS (no border, no shadow, see slider.css)
		if(isset($d['sp']) && $d['sp'] === 'pill') $style .= '--sw-b-rad:999px;';
		else if(isset($d['sp']) && in_array($d['sp'], array('chev', 'notl', 'notr'), true)) $style .= '--sw-b-sp:' . $d['sp'] . ';';
		if(isset($d['ff']) && is_string($d['ff']) && strlen($d['ff']) <= 120 && preg_match("/^[A-Za-z0-9 ,'_\\-]+$/", $d['ff'])) $style .= '--sw-b-ff:' . $d['ff'] . ';';
		if(isset($d['bdW']) && is_numeric($d['bdW'])) $style .= '--sw-b-bdw:' . max(0, min(12, (int) $d['bdW'])) . 'px;';
		if(isset($d['bdS']) && in_array($d['bdS'], array('dashed', 'dotted', 'double'), true)) $style .= '--sw-b-bds:' . $d['bdS'] . ';';
		if(isset($d['shA']) && is_numeric($d['shA'])) $style .= '--sw-b-sha:' . max(0, min(100, (int) $d['shA'])) . ';';
		foreach(array('shX' => array('--sw-b-shx', -30, 30), 'shY' => array('--sw-b-shy', -30, 30), 'shB' => array('--sw-b-shb', 0, 60)) as $k => $sv) {
			if(isset($d[$k]) && is_numeric($d[$k])) $style .= $sv[0] . ':' . max($sv[1], min($sv[2], (int) $d[$k])) . 'px;';
		}
		// Zoom of the whole button: desktop (z) and small screens (zm), 100 % = no value
		foreach(array('z' => '--sw-b-z', 'zm' => '--sw-b-zm') as $zk => $zv) {
			if(isset($d[$zk]) && is_numeric($d[$zk]) && (int) $d[$zk] !== 100) $style .= $zv . ':' . round(max(50, min(300, (int) $d[$zk])) / 100, 3) . ';';
		}
		if(isset($d['isz']) && is_numeric($d['isz'])) $style .= '--sw-b-isz:' . round(max(50, min(300, (int) $d['isz'])) * 1.15 / 100, 3) . 'em;'; // 100 % = the default icon size (1.15em)
		if(isset($d['isw']) && is_numeric($d['isw'])) $style .= '--sw-b-isw:' . round(max(50, min(200, (int) $d['isw'])) / 50, 2) . ';';
		if(isset($d['ia']) && in_array($d['ia'], self::ICON_ANIMATIONS, true)) {
			$style .= '--sw-b-ia:' . $d['ia'] . ';';
			if(isset($d['iaD']) && is_numeric($d['iaD'])) $style .= '--sw-b-iad:' . max(200, min(2000, (int) $d['iaD'])) . 'ms;';
		}
		// Shadow of the icon (drop-shadow, follows the shape of the icon)
		if(isset($d['ics']) && in_array($d['ics'], array('soft', 'hard', 'glow', 'lift'), true)) {
			$style .= '--sw-b-ics:' . $d['ics'] . ';';
			foreach(array('icsx' => array('x', -20, 20, 'px'), 'icsy' => array('y', -20, 20, 'px'), 'icsb' => array('b', 0, 40, 'px'), 'icsa' => array('a', 0, 100, '')) as $k => $def) {
				if(isset($d[$k]) && is_numeric($d[$k])) $style .= '--sw-b-ics' . $def[0] . ':' . max($def[1], min($def[2], (int) $d[$k])) . $def[3] . ';';
			}
			$ic = SwiperSliderSanitizer::normalizeColor(isset($d['icsC']) ? (string) $d['icsC'] : '');
			if($ic !== '') $style .= '--sw-b-icsc:' . $ic . ';';
		}
		if(isset($d['ig'])) {
			$ig = trim((string) $d['ig']);
			if(preg_match('/^\d+(\.\d+)?em$/', $ig)) $style .= '--sw-b-ig:' . round(max(0, min(2.5, (float) $ig)), 2) . 'em;';
			else if(is_numeric($ig)) $style .= '--sw-b-ig:' . max(0, min(40, (int) $ig)) . 'px;'; // older data in px
		}
		if(isset($d['tr']) && is_numeric($d['tr'])) $style .= '--sw-b-tr:' . max(0, min(1000, (int) $d['tr'])) . 'ms;';
		if(isset($d['ls']) && is_numeric($d['ls']) && (int) $d['ls'] !== 0) $style .= '--sw-b-ls:' . max(-12, min(12, (int) $d['ls'])) . 'px;';
		if(isset($d['fw']) && in_array((string) $d['fw'], array('400', '500', '600', '700', '800'), true)) $style .= '--sw-b-fw:' . $d['fw'] . ';';
		if(isset($d['tt']) && $d['tt'] === 'uppercase') $style .= '--sw-b-tt:uppercase;';
		if(isset($d['sh']) && in_array($d['sh'], array('soft', 'hard'), true)) $style .= '--sw-b-sh:' . $d['sh'] . ';';
		if(isset($d['ts']) && in_array($d['ts'], array('soft', 'hard', 'glow', 'outline', 'lift'), true)) {
			$style .= '--sw-b-ts:' . $d['ts'] . ';';
			foreach(array('tsx' => array('x', -20, 20, 'px'), 'tsy' => array('y', -20, 20, 'px'), 'tsb' => array('b', 0, 40, 'px'), 'tsa' => array('a', 0, 100, '')) as $k => $def) {
				if(isset($d[$k]) && is_numeric($d[$k])) $style .= '--sw-b-ts' . $def[0] . ':' . max($def[1], min($def[2], (int) $d[$k])) . $def[3] . ';';
			}
			$tc = SwiperSliderSanitizer::normalizeColor(isset($d['tsC']) ? (string) $d['tsC'] : '');
			if($tc !== '') $style .= '--sw-b-tsc:' . $tc . ';';
		}
		foreach(array('fg' => '--sw-b-fg', 'fgH' => '--sw-b-fgh', 'bgH' => '--sw-b-bgh', 'bdC' => '--sw-b-bdc', 'bdH' => '--sw-b-bdh', 'shC' => '--sw-b-shc', 'icC' => '--sw-b-icc', 'icH' => '--sw-b-ich') as $key => $var) {
			$c = SwiperSliderSanitizer::normalizeColor(isset($d[$key]) ? (string) $d[$key] : '');
			if($c !== '') $style .= $var . ':' . $c . ';';
		}
		return $style;
	}

	/**
	 * Sanitize a space separated list of CSS classes
	 *
	 * Besides letters, digits, "_" and "-" the characters of the common frameworks are allowed, so that UIkit
	 * (uk-width-1-1@m), Tailwind (md:flex, w-1/2, w-[10px], !mt-2) and similar class names stay as they are.
	 * Quotes, "<", ">", "&", backslash and white space are never allowed.
	 *
	 * @param mixed $value
	 * @return string Valid class names separated by single spaces (max 10)
	 */
	public static function cleanClasses($value) {
		if(!is_string($value)) return '';
		$out = array();
		foreach(preg_split('/\s+/', trim($value)) as $c) {
			if($c !== '' && preg_match('/^[-!]?[A-Za-z0-9_][A-Za-z0-9_@:\/.%\[\]()!#=,+*-]{0,79}$/', $c) && !in_array($c, $out, true)) $out[] = $c;
			if(count($out) >= 10) break;
		}
		return implode(' ', $out);
	}

	/**
	 * A button without label or link is not rendered
	 *
	 * @return bool
	 */
	public function isValid() {
		return $this->get('label') !== '' && $this->get('href') !== '';
	}
}
