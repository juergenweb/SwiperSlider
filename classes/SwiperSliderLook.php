<?php namespace ProcessWire;

/**
 * Look of the arrows and the pagination: modifier classes for the slider wrapper
 */
class SwiperSliderLook {

	/**
	 * Modifier classes for the slider wrapper (size and look of the arrows and the pagination)
	 *
	 * "dark" and "medium" are the normal look and need no class.
	 *
	 * @param array $options
	 * @return string
	 */
	public static function wrapperClasses(array $options) {
		$out = array();
		$size = isset($options['arrowSize']) ? (string) $options['arrowSize'] : '';
		if($size === 's' || $size === 'l') $out[] = 'swiper-slider--arrows-' . $size;
		$mk = isset($options['arrowSizeMobile']) ? (string) $options['arrowSizeMobile'] : '60';
		if(in_array($mk, array('85', '75', '60', '50'), true)) $out[] = 'swiper-slider--arrows-mk-' . $mk;
		$pagSize = isset($options['pagSize']) ? (string) $options['pagSize'] : '';
		if($pagSize === 's' || $pagSize === 'l') $out[] = 'swiper-slider--pag-size-' . $pagSize;
		foreach(array('arrowStyle' => 'nav', 'pagStyle' => 'pag') as $key => $short) {
			$style = isset($options[$key]) ? (string) $options[$key] : '';
			if(in_array($style, array('light', 'bare-light', 'bare-dark', 'strip-dark', 'strip-light'), true)) $out[] = 'swiper-slider--' . $short . '-' . $style;
		}
		return implode(' ', $out);
	}
}
