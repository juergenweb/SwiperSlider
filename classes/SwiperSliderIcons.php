<?php namespace ProcessWire;

/**
 * Icons for slide buttons: a selection of Lucide icons (ISC license, see assets/icons/LICENSE.txt)
 * stored as inline SVG markup in assets/icons/icons.json. Inline SVG needs no icon font on the website
 * and takes the text color of the button (currentColor).
 */
class SwiperSliderIcons {

	/** @var array|null name => array('d' => svg inner markup, 't' => search tags) */
	protected static $icons = null;

	const POSITIONS = array('before', 'after');

	/**
	 * All icons
	 *
	 * @return array
	 */
	public static function all() {
		if(self::$icons === null) {
			$file = dirname(__DIR__) . '/assets/icons/icons.json';
			$data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
			self::$icons = is_array($data) ? $data : array();
		}
		return self::$icons;
	}

	/**
	 * Is this the name of an available icon?
	 *
	 * @param mixed $name
	 * @return bool
	 */
	public static function has($name) {
		if(!is_string($name) || $name === '') return false;
		if(SwiperSliderIconSet::isSetIcon($name)) return SwiperSliderIconSet::get($name) !== null;
		return isset(self::all()[$name]);
	}

	/**
	 * Sanitize an icon name
	 *
	 * @param mixed $name
	 * @return string The name or an empty string when there is no such icon
	 */
	public static function clean($name) {
		$name = is_string($name) ? trim($name) : '';
		return self::has($name) ? $name : '';
	}

	/**
	 * Inline SVG of an icon element of a slide: fills its box, takes the text color (currentColor) and the given line width
	 *
	 * @param string $name
	 * @param float $strokeWidth Line width in the 24 x 24 grid
	 * @return string Empty when the icon does not exist
	 */
	public static function svgElement($name, $strokeWidth = 2.0) {
		if(!self::has($name)) return '';
		if(SwiperSliderIconSet::isSetIcon($name)) return SwiperSliderIconSet::svg($name, 'swiper-slide__iconsvg', max(0.5, min(4, (float) $strokeWidth)));
		$sw = rtrim(rtrim(sprintf('%.2F', max(0.5, min(4, (float) $strokeWidth))), '0'), '.');
		return '<svg class="swiper-slide__iconsvg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' .
			'stroke-width="' . $sw . '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' .
			self::all()[$name]['d'] . '</svg>';
	}

	/**
	 * Inline SVG of an icon (size follows the font size of the button)
	 *
	 * @param string $name
	 * @return string Empty when the icon does not exist
	 */
	public static function svg($name) {
		if(!self::has($name)) return '';
		if(SwiperSliderIconSet::isSetIcon($name)) return SwiperSliderIconSet::svg($name, 'swiper-slide__icon');
		return '<svg class="swiper-slide__icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' .
			'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' .
			self::all()[$name]['d'] . '</svg>';
	}
}
