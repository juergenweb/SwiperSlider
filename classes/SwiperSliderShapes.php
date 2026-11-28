<?php namespace ProcessWire;

/**
 * Shapes for text blocks (Styling > Shape): the background of a text block is drawn as a star, heart, speech bubble ...
 *
 * kind css:     drawn with the CSS of the box (border radius, tail of the speech bubble), see slider.css
 * kind fixed:   inline SVG behind the text, the box keeps the proportion of the shape (w : h)
 * kind stretch: inline SVG behind the text, stretched to the box (banner)
 */
class SwiperSliderShapes {

	/** @var array|null */
	protected static $shapes = null;

	/**
	 * All shapes: key => array(kind, w, h, d) (w, h and d only for SVG shapes: view box and path)
	 *
	 * @return array
	 */
	public static function all() {
		if(self::$shapes === null) {
			self::$shapes = array(
				'pill' => array('kind' => 'css'),
				'ellipse' => array('kind' => 'css'),
				'circle' => array('kind' => 'css'),
				'bubble' => array('kind' => 'css'),
				'bubble-r' => array('kind' => 'css'),
		'star5' => array('kind' => 'fixed', 'w' => 95.1, 'h' => 90.5, 'd' => 'M47.6 0.0 L61.1 31.4 L95.1 34.5 L69.4 57.1 L76.9 90.5 L47.6 73.0 L18.2 90.5 L25.7 57.1 L0.0 34.5 L34.0 31.4Z'),
		'star6' => array('kind' => 'fixed', 'w' => 86.6, 'h' => 100.0, 'd' => 'M43.3 0.0 L57.1 26.2 L86.6 25.0 L70.8 50.0 L86.6 75.0 L57.1 73.8 L43.3 100.0 L29.6 73.8 L0.0 75.0 L15.8 50.0 L0.0 25.0 L29.6 26.2Z'),
		'heart' => array('kind' => 'fixed', 'w' => 100, 'h' => 88, 'd' => 'M50 88 C10 56 0 36 0 24 C0 8 12 0 26 0 C37 0 46 6 50 16 C54 6 63 0 74 0 C88 0 100 8 100 24 C100 36 90 56 50 88Z'),
		'diamond' => array('kind' => 'fixed', 'w' => 100, 'h' => 100, 'd' => 'M50.0 0.0 L100.0 50.0 L50.0 100.0 L0.0 50.0Z'),
		'hexagon' => array('kind' => 'fixed', 'w' => 100.0, 'h' => 86.6, 'd' => 'M100.0 43.3 L75.0 86.6 L25.0 86.6 L0.0 43.3 L25.0 0.0 L75.0 0.0Z'),
		'triangle' => array('kind' => 'fixed', 'w' => 100, 'h' => 86.6, 'd' => 'M50.0 0.0 L100.0 86.6 L0.0 86.6Z'),
		'burst' => array('kind' => 'fixed', 'w' => 100.0, 'h' => 100.0, 'd' => 'M50.0 0.0 L58.2 8.8 L69.1 3.8 L73.3 15.1 L85.4 14.6 L84.9 26.7 L96.2 30.9 L91.2 41.8 L100.0 50.0 L91.2 58.2 L96.2 69.1 L84.9 73.3 L85.4 85.4 L73.3 84.9 L69.1 96.2 L58.2 91.2 L50.0 100.0 L41.8 91.2 L30.9 96.2 L26.7 84.9 L14.6 85.4 L15.1 73.3 L3.8 69.1 L8.8 58.2 L0.0 50.0 L8.8 41.8 L3.8 30.9 L15.1 26.7 L14.6 14.6 L26.7 15.1 L30.9 3.8 L41.8 8.8Z'),
		'banner' => array('kind' => 'stretch', 'w' => 100, 'h' => 30, 'd' => 'M0 0 H100 L94 15 L100 30 H0 L6 15 Z'),
			);
		}
		return self::$shapes;
	}

	/**
	 * @param mixed $key
	 * @return bool
	 */
	public static function has($key) {
		return is_string($key) && $key !== '' && isset(self::all()[$key]);
	}

	/**
	 * Forms with a rectangular text area keep the alignment of the text (left, center, right);
	 * the other forms always center the text (ragged lines would touch the round or pointed edges)
	 *
	 * @param string $key
	 * @return bool
	 */
	public static function isFree($key) {
		return in_array($key, array('pill', 'bubble', 'bubble-r', 'banner'), true);
	}

	/**
	 * Sanitize a shape key
	 *
	 * @param mixed $key
	 * @return string Empty when unknown
	 */
	public static function clean($key) {
		return self::has($key) ? $key : '';
	}

	/**
	 * CSS classes of a block with a shape (leading space), empty without shape
	 *
	 * @param string $key
	 * @return string
	 */
	public static function classes($key) {
		if(!self::has($key)) return '';
		$kind = self::all()[$key]['kind'];
		return ' swiper-slide__shape swiper-slide__shape--' . $key . ($kind === 'css' ? '' : ' swiper-slide__shape--svg') . (self::isFree($key) ? '' : ' swiper-slide__shape--center');
	}

	/**
	 * Inline SVG behind the text for the SVG shapes (empty for the CSS shapes)
	 *
	 * @param string $key Shape
	 * @param array $p Values: fill (css color), fill2 (css color or ''), angle (deg), stroke (css color or ''), sw (px), dash (dashed|dotted|''), uid (unique id part)
	 * @return string
	 */
	public static function svg($key, array $p) {
		if(!self::has($key)) return '';
		$shape = self::all()[$key];
		if($shape['kind'] === 'css') return '';
		$fill = isset($p['fill']) ? (string) $p['fill'] : 'none';
		$fill2 = isset($p['fill2']) ? (string) $p['fill2'] : '';
		$defs = '';
		if($fill2 !== '') {
			$id = 'swg' . preg_replace('/[^a-z0-9]/i', '', isset($p['uid']) ? (string) $p['uid'] : $key);
			$a = deg2rad(isset($p['angle']) ? (float) $p['angle'] : 0);
			$dx = sin($a) / 2;
			$dy = -cos($a) / 2;
			$defs = sprintf('<defs><linearGradient id="%s" x1="%.3F" y1="%.3F" x2="%.3F" y2="%.3F"><stop offset="0" stop-color="%s"/><stop offset="1" stop-color="%s"/></linearGradient></defs>',
				$id, 0.5 - $dx, 0.5 - $dy, 0.5 + $dx, 0.5 + $dy, htmlspecialchars($fill, ENT_QUOTES), htmlspecialchars($fill2, ENT_QUOTES));
			$fill = 'url(#' . $id . ')';
		}
		$stroke = '';
		$sw = isset($p['sw']) ? (float) $p['sw'] : 0;
		if($sw > 0 && !empty($p['stroke'])) {
			$stroke = ' stroke="' . htmlspecialchars((string) $p['stroke'], ENT_QUOTES) . '" stroke-width="' . rtrim(rtrim(sprintf('%.2F', $sw), '0'), '.') . '" stroke-linejoin="round" vector-effect="non-scaling-stroke"';
			$dash = isset($p['dash']) ? (string) $p['dash'] : '';
			if($dash === 'dashed') $stroke .= ' stroke-dasharray="' . round($sw * 3 + 3) . ' ' . round($sw * 2 + 3) . '"';
			else if($dash === 'dotted') $stroke .= ' stroke-dasharray="0.1 ' . round($sw * 2 + 2) . '" stroke-linecap="round"';
		}
		return '<svg class="swiper-slide__shapesvg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $shape['w'] . ' ' . $shape['h'] . '" preserveAspectRatio="' . ($shape['kind'] === 'fixed' ? 'xMidYMid meet' : 'none') . '" aria-hidden="true" focusable="false">' .
			$defs . '<path d="' . $shape['d'] . '" fill="' . htmlspecialchars($fill, ENT_QUOTES) . '"' . $stroke . '/></svg>';
	}
}
