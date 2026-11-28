<?php namespace ProcessWire;

/**
 * Text effects of the editor's "Effects" dropdown (shadows, outlines, glow)
 *
 * One table is the source of the CSS in the editor and in the admin preview, of the classes the sanitizer allows and of the
 * entries of the dropdown. The same rules are written into assets/frontend/slider.css (keep both in sync).
 * Sizes are in em, so an effect scales with the font size.
 */
class SwiperSliderEffects {

	/**
	 * Added to every effect: text with a shadow or outline is drawn in its own layer, so the browser uses grayscale
	 * anti-aliasing instead of ClearType's colored sub-pixel edges (yellow/blue fringes around the letters on Windows)
	 */
	const SMOOTH = 'opacity:.999';

	/**
	 * Effects: name => array(label, CSS declarations)
	 *
	 * @return array
	 */
	public static function all() {
		// Outline: a ring of 24 shadows with a tiny blur. It has round corners and smooth edges, unlike -webkit-text-stroke,
		// which draws pointed corners and looks jagged on large text
		$ring = function($color) {
			$out = array();
			for($i = 0; $i < 24; $i++) {
				$a = 2 * M_PI * $i / 24;
				$out[] = round(0.05 * cos($a), 4) . 'em ' . round(0.05 * sin($a), 4) . 'em .008em ' . $color;
			}
			return 'text-shadow:' . implode(',', $out);
		};
		$long = array();
		for($i = 1; $i <= 8; $i++) $long[] = (0.018 * $i) . 'em ' . (0.018 * $i) . 'em 0 rgba(0,0,0,.3)';
		return array(
			'soft' => array('Soft shadow', 'text-shadow:0 .03em .1em rgba(0,0,0,.45)'),
			'hard' => array('Hard shadow', 'text-shadow:.05em .05em 0 rgba(0,0,0,.35)'),
			'echo' => array('Echo', 'text-shadow:.06em .06em 0 rgba(0,0,0,.25),.12em .12em 0 rgba(0,0,0,.12)'),
			'outline-dark' => array('Outline dark', $ring('#000')),
			'outline-light' => array('Outline light', $ring('#fff')),
			'glow' => array('Glow', 'text-shadow:0 0 .2em currentColor,0 0 .5em currentColor'),
			'long' => array('Long shadow', 'text-shadow:' . implode(',', $long)),
		);
	}

	/**
	 * Span classes of all effects
	 *
	 * @return string[]
	 */
	public static function classes() {
		return array_map(function($name) { return 'swiper-fx-' . $name; }, array_keys(self::all()));
	}

	/**
	 * CSS rules for all effects (for the editing area and the preview)
	 *
	 * @return string
	 */
	public static function css() {
		$css = '';
		foreach(self::all() as $name => $def) $css .= '.swiper-fx-' . $name . '{' . $def[1] . ';' . self::SMOOTH . '}';
		return $css;
	}
}
