<?php namespace ProcessWire;

/**
 * Custom fonts: finds font files, generates @font-face CSS and the font lists of the editors.
 *
 * Sources of fonts
 *  - the fonts folder (default /site/assets/SwiperSlider/fonts/), read automatically,
 *    file names like Montserrat-700-italic.woff2 or Montserrat-BoldItalic.woff2
 *  - fonts that the "search site for fonts" button found and the editor ticked in the field settings
 *
 * A font entry is an array with the keys
 *  family  font family name (letters, digits, spaces, underscore, hyphen only)
 *  weight  "400" or a range like "100 900"
 *  style   normal or italic
 *  src     "file" (the module writes @font-face) or "css" (the website's CSS already declares it)
 *  url     root relative URL of the font file, e.g. /site/assets/SwiperSlider/fonts/x.woff2
 */
class SwiperSliderFonts {

	/**
	 * File extensions of fonts, mapped to the format() name in @font-face
	 */
	protected static $formats = array('woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype');

	/**
	 * Weight names found in file names
	 */
	protected static $weights = array(
		'thin' => 100, 'hairline' => 100, 'extralight' => 200, 'ultralight' => 200, 'light' => 300,
		'regular' => 400, 'normal' => 400, 'book' => 400, 'medium' => 500, 'semibold' => 600, 'demibold' => 600,
		'bold' => 700, 'extrabold' => 800, 'ultrabold' => 800, 'heavy' => 800, 'black' => 900,
	);

	/**
	 * Folders that are never searched
	 */
	protected static $skipDirs = array('cache', 'logs', 'sessions', 'backups', 'node_modules', '.git');

	const CACHE_NAME = 'SwiperSliderFontScan';
	const MAX_FILES = 3000;

	/* ------------------------------------------------------------------ fonts folder */

	/**
	 * Absolute path of the fonts folder (always ends with a slash)
	 *
	 * @param string $setting Folder relative to /site/, e.g. assets/SwiperSlider/fonts/
	 * @return string
	 */
	public static function folderPath($setting) {
		$setting = trim(str_replace('\\', '/', (string) $setting), "/ \t\n\r");
		if($setting === '' || strpos($setting, '..') !== false) $setting = 'assets/SwiperSlider/fonts';
		return wire()->config->paths->site . $setting . '/';
	}

	/**
	 * Fonts of the fonts folder (all of them are available without any further step)
	 *
	 * @param string $setting
	 * @return array
	 */
	public static function folderFonts($setting) {
		$dir = self::folderPath($setting);
		$entries = array();
		if(!is_dir($dir)) return $entries;
		foreach(scandir($dir) as $file) {
			$entry = self::entryFromFile($dir . $file, 'file');
			if($entry) $entries[] = $entry;
		}
		return self::sortEntries($entries);
	}

	/* ------------------------------------------------------------------ search the site */

	/**
	 * Search /site/templates and /site/assets for fonts and remember the result
	 *
	 * Font files are collected, CSS files are read for @font-face rules (they give the real
	 * family, weight and style). Files without a rule get their data from the file name.
	 *
	 * @return array The entries that were found
	 */
	public static function scan() {

		$config = wire()->config;
		$roots = array($config->paths->templates, $config->paths->assets);
		$fontFiles = array();
		$cssFiles = array();
		$count = 0;

		foreach($roots as $root) {
			if(!is_dir($root)) continue;
			$it = new \RecursiveIteratorIterator(
				new \RecursiveCallbackFilterIterator(
					new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
					function($current) {
						if($current->isDir()) return !in_array($current->getFilename(), SwiperSliderFonts::skipDirs(), true);
						return true;
					}
				),
				\RecursiveIteratorIterator::LEAVES_ONLY
			);
			foreach($it as $file) {
				if(++$count > self::MAX_FILES * 10) break 2;
				if(!$file->isFile()) continue;
				$ext = strtolower($file->getExtension());
				$path = str_replace('\\', '/', $file->getPathname());
				if(isset(self::$formats[$ext])) $fontFiles[$path] = true;
				else if($ext === 'css' && $file->getSize() <= 1048576) $cssFiles[] = $path;
				if(count($fontFiles) >= self::MAX_FILES) break 2;
			}
		}

		$entries = array();
		$referenced = array();

		// Fonts declared by CSS rules
		foreach($cssFiles as $cssFile) {
			foreach(self::parseCss($cssFile) as $entry) {
				$entries[] = $entry;
				$referenced[$entry['path']] = true;
			}
		}

		// Font files that no CSS rule refers to: guess from the file name
		foreach(array_keys($fontFiles) as $path) {
			if(isset($referenced[$path])) continue;
			$entry = self::entryFromFile($path, 'file');
			if($entry) $entries[] = $entry;
		}

		$entries = self::sortEntries(self::unique($entries));
		wire()->cache->save(self::CACHE_NAME, json_encode($entries), WireCache::expireNever);
		return $entries;
	}

	/**
	 * The result of the last search
	 *
	 * @return array
	 */
	public static function lastScan() {
		$json = wire()->cache->get(self::CACHE_NAME);
		$data = is_string($json) ? json_decode($json, true) : null;
		return is_array($data) ? $data : array();
	}

	/**
	 * Folder names the search skips (public for the iterator callback)
	 *
	 * @return string[]
	 */
	public static function skipDirs() {
		return self::$skipDirs;
	}

	/**
	 * Read the @font-face rules of a CSS file
	 *
	 * @param string $cssFile Absolute path
	 * @return array Entries with src "css"
	 */
	protected static function parseCss($cssFile) {
		$entries = array();
		$css = (string) @file_get_contents($cssFile);
		if($css === '' || stripos($css, '@font-face') === false) return $entries;
		$css = preg_replace('~/\*.*?\*/~s', '', $css);
		if(!preg_match_all('~@font-face\s*\{([^}]*)\}~i', $css, $blocks)) return $entries;

		foreach($blocks[1] as $block) {
			if(!preg_match('~font-family\s*:\s*([^;]+)~i', $block, $m)) continue;
			$family = self::cleanFamily(trim($m[1], " \t\n\r'\""));
			if($family === '') continue;

			$weight = '400';
			if(preg_match('~font-weight\s*:\s*([^;]+)~i', $block, $m)) $weight = self::cleanWeight($m[1]);
			$style = preg_match('~font-style\s*:\s*(italic|oblique)~i', $block) ? 'italic' : 'normal';

			if(!preg_match_all('~url\(\s*[\'"]?([^)\'"]+?)[\'"]?\s*\)~i', $block, $urls)) continue;
			$chosen = '';
			foreach($urls[1] as $u) {
				$u = preg_replace('~[?#].*$~', '', trim($u));
				if(preg_match('~^(data:|https?:|//)~i', $u)) continue;
				$ext = strtolower(pathinfo($u, PATHINFO_EXTENSION));
				if(!isset(self::$formats[$ext])) continue;
				if($chosen === '' || $ext === 'woff2') $chosen = $u;
			}
			if($chosen === '') continue;

			// Relative to the CSS file, or root relative (/site/...)
			$path = $chosen[0] === '/'
				? wire()->config->paths->root . ltrim($chosen, '/')
				: dirname($cssFile) . '/' . $chosen;
			$real = realpath($path);
			if($real === false) continue;
			$real = str_replace('\\', '/', $real);
			$entry = self::entry($family, $weight, $style, 'css', $real);
			if($entry) $entries[] = $entry;
		}
		return $entries;
	}

	/* ------------------------------------------------------------------ entries */

	/**
	 * Build an entry for a font file, the data comes from the file name
	 *
	 * Examples: Montserrat-700-italic.woff2, Open_Sans-BoldItalic.woff2, Lora[wght].woff2
	 *
	 * @param string $path Absolute path
	 * @param string $src
	 * @return array|null
	 */
	protected static function entryFromFile($path, $src) {
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		if(!isset(self::$formats[$ext]) || !is_file($path)) return null;
		$name = pathinfo($path, PATHINFO_FILENAME);
		// Google Fonts download names: Montserrat-VariableFont_wght.ttf
		$weight = '400';
		if(preg_match('~[-_]wght~i', $name)) {
			$weight = '100 900';
			$name = preg_replace('~[-_]wght~i', '', $name);
		}
		$name = preg_replace('~[-_]?VariableFont~i', '', $name);
		$style = 'normal';
		if(strpos($name, '[') !== false) {
			// Variable font: Lora[wght].woff2 or Lora-Italic[wght].woff2
			if(stripos($name, 'wght') !== false) $weight = '100 900';
			$name = preg_replace('~\[[^\]]*\]~', '', $name);
		}

		$parts = preg_split('~[-_ ]+~', $name, -1, PREG_SPLIT_NO_EMPTY);
		if(!$parts) return null;
		$family = array_shift($parts);
		// Further words that are not weight or style belong to the family (Open_Sans-Bold)
		// A word can be a weight ("SemiBold", "700"), a style ("Italic", "it") or both ("SemiBoldItalic")
		$found = array();
		foreach($parts as $part) {
			$t = strtolower($part);
			$italic = false;
			if(preg_match('~^(.*?)(italic|oblique)$~', $t, $m)) {
				$italic = true;
				$t = $m[1];
			} else if($t === 'it') {
				$italic = true;
				$t = '';
			}
			$isWeight = preg_match('~^[1-9]00$~', $t) || isset(self::$weights[$t]);
			if($t !== '' && !$isWeight && !in_array($t, array('variable', 'vf'), true)) {
				$family .= ' ' . $part;
				continue;
			}
			$found[] = array($isWeight ? (isset(self::$weights[$t]) ? (string) self::$weights[$t] : $t) : null, $italic);
		}
		foreach($found as $f) {
			if($f[0] !== null) $weight = $f[0];
			if($f[1]) $style = 'italic';
		}

		// CamelCase to words: OpenSans -> Open Sans
		$family = preg_replace('~(?<=[a-z])(?=[A-Z])~', ' ', $family);
		return self::entry(self::cleanFamily($family), $weight, $style, $src, str_replace('\\', '/', $path));
	}

	/**
	 * Build and validate an entry
	 *
	 * @return array|null
	 */
	protected static function entry($family, $weight, $style, $src, $absPath) {
		if($family === '') return null;
		$root = str_replace('\\', '/', wire()->config->paths->root);
		if(strpos($absPath, $root) !== 0) return null;
		$rel = substr($absPath, strlen($root));
		// Only plain URL characters, so the value is safe in CSS and in settings
		if(!preg_match('~^[A-Za-z0-9._/ \[\]-]+$~', $rel)) return null;
		return array(
			'family' => $family,
			'weight' => $weight,
			'style' => $style === 'italic' ? 'italic' : 'normal',
			'src' => $src === 'css' ? 'css' : 'file',
			'url' => wire()->config->urls->root . str_replace(array(' ', '[', ']'), array('%20', '%5B', '%5D'), $rel),
			'path' => $absPath,
		);
	}

	protected static function cleanFamily($family) {
		$family = trim(preg_replace('~[^A-Za-z0-9 _-]~', '', (string) $family));
		return preg_replace('~\s+~', ' ', $family);
	}

	protected static function cleanWeight($weight) {
		$weight = strtolower(trim((string) $weight));
		if($weight === 'normal') return '400';
		if($weight === 'bold') return '700';
		if(preg_match('~^([1-9]00)\s+([1-9]00)$~', $weight, $m)) return $m[1] . ' ' . $m[2];
		if(preg_match('~^[1-9]00~', $weight, $m)) return $m[0];
		return '400';
	}

	protected static function unique(array $entries) {
		$seen = array();
		$out = array();
		foreach($entries as $e) {
			$key = self::signature($e);
			if(isset($seen[$key])) continue;
			$seen[$key] = true;
			$out[] = $e;
		}
		return $out;
	}

	protected static function sortEntries(array $entries) {
		usort($entries, function($a, $b) {
			return strcasecmp($a['family'], $b['family']) ?: strcmp($a['weight'], $b['weight']) ?: strcmp($a['style'], $b['style']);
		});
		return $entries;
	}

	/**
	 * Settings value that identifies an entry: family|weight|style|src|url
	 *
	 * @param array $e
	 * @return string
	 */
	public static function signature(array $e) {
		return $e['family'] . '|' . $e['weight'] . '|' . $e['style'] . '|' . $e['src'] . '|' . $e['url'];
	}

	/**
	 * Entry from a settings value (checked again: it comes from the database)
	 *
	 * @param string $sig
	 * @return array|null
	 */
	public static function fromSignature($sig) {
		$p = explode('|', (string) $sig, 5);
		if(count($p) !== 5) return null;
		list($family, $weight, $style, $src, $url) = $p;
		$root = wire()->config->urls->root;
		if($family !== self::cleanFamily($family) || $family === '') return null;
		if(!preg_match('~^(?:[1-9]00|[1-9]00 [1-9]00)$~', $weight)) return null;
		if(!preg_match('~^[A-Za-z0-9._/%-]+$~', $url) || strpos($url, '..') !== false || strpos($url, $root) !== 0) return null;
		$ext = strtolower(pathinfo($url, PATHINFO_EXTENSION));
		if(!isset(self::$formats[$ext])) return null;
		return array(
			'family' => $family,
			'weight' => $weight,
			'style' => $style === 'italic' ? 'italic' : 'normal',
			'src' => $src === 'css' ? 'css' : 'file',
			'url' => $url,
			'path' => '',
		);
	}

	/**
	 * Human readable description of an entry, for the settings list
	 *
	 * @param array $e
	 * @return string
	 */
	public static function describe(array $e) {
		$rel = preg_replace('~^' . preg_quote(wire()->config->urls->root, '~') . '~', '/', $e['url']);
		return $e['family'] . ' ' . $e['weight'] . ($e['style'] === 'italic' ? ' italic' : '') .
			' - ' . urldecode($rel) . ($e['src'] === 'css' ? ' (CSS)' : '');
	}

	/* ------------------------------------------------------------------ for the editors and the output */

	/**
	 * All fonts of a field: the fonts folder plus the fonts ticked in the settings
	 *
	 * @param array $options Effective options (fontsFolder, fontsEnabled)
	 * @return array
	 */
	public static function available(array $options) {
		$entries = self::folderFonts(isset($options['fontsFolder']) ? $options['fontsFolder'] : '');
		$enabled = isset($options['fontsEnabled']) && is_array($options['fontsEnabled']) ? $options['fontsEnabled'] : array();
		foreach($enabled as $sig) {
			$e = self::fromSignature($sig);
			if($e) $entries[] = $e;
		}
		return self::sortEntries(self::unique($entries));
	}

	/**
	 * Family names (unique, in order)
	 *
	 * @param array $entries
	 * @return string[]
	 */
	public static function families(array $entries) {
		$families = array();
		foreach($entries as $e) $families[$e['family']] = true;
		return array_keys($families);
	}

	/**
	 * @font-face rules
	 *
	 * @param array $entries
	 * @param bool $includeCss Also write rules for fonts that the website's CSS declares (admin only)
	 * @param string[]|null $onlyFamilies Limit to these families (lowercase names), null = all
	 * @return string
	 */
	public static function fontFaceCss(array $entries, $includeCss = false, $onlyFamilies = null) {
		$css = '';
		foreach($entries as $e) {
			if($e['src'] === 'css' && !$includeCss) continue;
			if($onlyFamilies !== null && !in_array(strtolower($e['family']), $onlyFamilies, true)) continue;
			$ext = strtolower(pathinfo($e['url'], PATHINFO_EXTENSION));
			$format = isset(self::$formats[$ext]) ? self::$formats[$ext] : 'woff2';
			$css .= "@font-face{font-family:'" . $e['family'] . "';src:url('" . $e['url'] . "') format('" . $format . "');" .
				"font-weight:" . $e['weight'] . ";font-style:" . $e['style'] . ";font-display:swap}\n";
		}
		return $css;
	}

	/**
	 * Font families used in an HTML snippet (font-family styles written by the editor)
	 *
	 * @param string $html
	 * @return string[] Lowercase family names
	 */
	public static function usedFamilies($html) {
		$found = array();
		if(preg_match_all('~font-family\s*:\s*([^;"]+)~i', (string) $html, $m)) {
			foreach($m[1] as $list) {
				foreach(explode(',', $list) as $name) {
					$name = strtolower(trim($name, " \t'\""));
					if($name !== '') $found[$name] = true;
				}
			}
		}
		return array_keys($found);
	}
}
