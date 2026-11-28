<?php namespace ProcessWire;

/**
 * Own icon collection: a folder of SVG files (any icon set, e.g. Font Awesome "svgs", Lucide, Bootstrap Icons, Heroicons, Tabler).
 *
 * The folder is set in the module configuration (iconFolder, relative to the web root, e.g. site/templates/icons/fontawesome/svgs).
 *  - The file name is the name of the icon (house.svg), a subfolder is its group (solid/house.svg, regular/house.svg, brands/github.svg).
 *  - Every file is read once, cleaned (only a small list of harmless elements and attributes is kept, colors become the text color)
 *    and written to one list (site/assets/SwiperSlider/iconset-*.json) that the admin script and the website use.
 *  - Optional: a folder metadata/icons.json next to the SVGs (Font Awesome) adds names and search words.
 *
 * Icons are named "fi:<group>:<name>" (e.g. fi:solid:house). Entries: d = inner markup, v = viewBox, m = "f" (filled) or "s" (lines),
 * w = line width of the original (lines only), g = group, l = label, t = search words.
 */
class SwiperSliderIconSet {

	const PREFIX = 'fi:';
	const MAX_FILES = 6000;
	const MAX_BYTES = 60000;

	/** @var array|null name => entry (lazy) */
	protected static $list = null;

	/** @var array|null Information about the folder: ok, error, count, groups, file */
	protected static $info = null;

	/**
	 * Folder from the module configuration (empty = no own icons)
	 *
	 * @return string
	 */
	public static function configuredFolder() {
		$cfg = wire()->modules->getConfig('SwiperSlider');
		return is_array($cfg) && isset($cfg['iconFolder']) ? trim((string) $cfg['iconFolder']) : '';
	}

	/**
	 * Check a folder setting
	 *
	 * @param string $folder As typed (relative to the web root)
	 * @return array array('path' => absolute path, 'error' => message) path is empty on error
	 */
	public static function resolveFolder($folder) {
		$folder = trim(str_replace('\\', '/', (string) $folder), " \t\n\r\0\x0B/");
		if($folder === '') return array('path' => '', 'error' => '');
		$config = wire()->config;
		$msg = __('The folder must be inside /site/, e.g. site/templates/icons/fontawesome/svgs');
		if(strpos($folder, '..') !== false || !preg_match('~^site/~', $folder)) return array('path' => '', 'error' => $msg);
		$real = realpath($config->paths->root . $folder);
		$site = realpath($config->paths->site);
		if($real === false || !is_dir($real)) return array('path' => '', 'error' => sprintf(__('Folder not found: %s'), $folder));
		$real = rtrim(str_replace('\\', '/', $real), '/');
		$site = rtrim(str_replace('\\', '/', (string) $site), '/');
		if($site === '' || strpos($real . '/', $site . '/') !== 0) return array('path' => '', 'error' => $msg);
		return array('path' => $real, 'error' => '');
	}

	/**
	 * Name of the list file and its path
	 *
	 * @param string $path Absolute path of the icon folder
	 * @return array array(dir, file)
	 */
	protected static function listFile($path) {
		$dir = wire()->config->paths->assets . 'SwiperSlider/';
		return array($dir, $dir . 'iconset-' . md5($path) . '.json');
	}

	/**
	 * Cheap check whether the folder changed: modification times of the folder and its subfolders
	 *
	 * @param string $path
	 * @return string
	 */
	protected static function fingerprint($path) {
		$parts = array(@filemtime($path));
		foreach((array) glob($path . '/*', GLOB_ONLYDIR) as $sub) {
			$parts[] = basename($sub) . ':' . @filemtime($sub);
			foreach((array) glob($sub . '/*', GLOB_ONLYDIR) as $sub2) $parts[] = basename($sub2) . ':' . @filemtime($sub2);
		}
		$meta = self::metaFile($path);
		if($meta !== '') $parts[] = @filemtime($meta);
		return md5(implode('|', $parts));
	}

	/**
	 * Metadata of Font Awesome (names and search words), next to or above the SVG folder
	 *
	 * @param string $path
	 * @return string Path or empty
	 */
	protected static function metaFile($path) {
		foreach(array($path . '/metadata/icons.json', dirname($path) . '/metadata/icons.json') as $f) if(is_file($f)) return $f;
		return '';
	}

	/**
	 * Make sure the list of the configured folder is there and current
	 *
	 * @param bool $force Scan again
	 * @return array Information: ok, error, count, groups, file (path of the list), name (file name)
	 */
	public static function info($force = false) {
		if(self::$info !== null && !$force) return self::$info;
		$none = array('ok' => false, 'error' => '', 'count' => 0, 'groups' => array(), 'file' => '', 'name' => '');
		$folder = self::configuredFolder();
		if($folder === '') return self::$info = $none;
		$r = self::resolveFolder($folder);
		if($r['path'] === '') return self::$info = array_merge($none, array('error' => $r['error']));
		list($dir, $file) = self::listFile($r['path']);
		$stateFile = $dir . 'iconset-' . md5($r['path']) . '.state.json';
		$fp = self::fingerprint($r['path']);
		$state = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true) : null;
		if(!$force && is_file($file) && is_array($state) && isset($state['fp']) && $state['fp'] === $fp && !empty($state['v']) && $state['v'] === 1) {
			return self::$info = array('ok' => true, 'error' => '', 'count' => (int) $state['count'], 'groups' => (array) $state['groups'], 'file' => $file, 'name' => basename($file));
		}
		$scan = self::scan($r['path']);
		if(!$scan['ok']) return self::$info = array_merge($none, array('error' => $scan['error']));
		if(!is_dir($dir)) wire()->files->mkdir($dir, true);
		file_put_contents($file, json_encode($scan['icons'], JSON_UNESCAPED_UNICODE));
		file_put_contents($stateFile, json_encode(array('v' => 1, 'fp' => $fp, 'count' => $scan['count'], 'groups' => $scan['groups'])));
		self::$list = $scan['icons'];
		return self::$info = array('ok' => true, 'error' => '', 'count' => $scan['count'], 'groups' => $scan['groups'], 'file' => $file, 'name' => basename($file));
	}

	/**
	 * URL of the icon list for the admin script (empty without own icons)
	 *
	 * @return string
	 */
	public static function listUrl() {
		$i = self::info();
		if(empty($i['ok']) || !is_file($i['file'])) return '';
		return wire()->config->urls->assets . 'SwiperSlider/' . $i['name'] . '?v=' . filemtime($i['file']);
	}

	/**
	 * All icons of the folder
	 *
	 * @return array name => entry
	 */
	protected static function icons() {
		if(self::$list !== null) return self::$list;
		$i = self::info();
		$data = !empty($i['ok']) && is_file($i['file']) ? json_decode((string) file_get_contents($i['file']), true) : null;
		return self::$list = is_array($data) ? $data : array();
	}

	/**
	 * Is this the name of an icon of the folder?
	 *
	 * @param mixed $name
	 * @return bool
	 */
	public static function isSetIcon($name) {
		return is_string($name) && strpos($name, self::PREFIX) === 0;
	}

	/**
	 * Entry of an icon
	 *
	 * @param string $name
	 * @return array|null
	 */
	public static function get($name) {
		if(!self::isSetIcon($name)) return null;
		$list = self::icons();
		return isset($list[$name]) ? $list[$name] : null;
	}

	/**
	 * Inline SVG of an icon
	 *
	 * @param string $name
	 * @param string $class Class of the <svg>
	 * @param float|null $strokeWidth Line width (icons made of lines only), in the 24 x 24 grid; null = the original
	 * @return string Empty when the icon does not exist
	 */
	public static function svg($name, $class = 'swiper-slide__icon', $strokeWidth = null) {
		$e = self::get($name);
		if(!$e) return '';
		$vb = $e['v'];
		if($e['m'] === 's') {
			$w = $strokeWidth !== null ? (float) $strokeWidth : (float) $e['w'];
			$parts = preg_split('~[ ,]+~', $vb);
			$scale = isset($parts[2]) && (float) $parts[2] > 0 ? (float) $parts[2] / 24 : 1;
			$sw = rtrim(rtrim(sprintf('%.2F', $w * ($strokeWidth !== null ? $scale : 1)), '0'), '.');
			$attr = 'fill="none" stroke="currentColor" stroke-width="' . $sw . '" stroke-linecap="round" stroke-linejoin="round"';
		} else {
			$attr = 'fill="currentColor"';
		}
		return '<svg class="' . $class . '" xmlns="http://www.w3.org/2000/svg" viewBox="' . $vb . '" ' . $attr . ' aria-hidden="true" focusable="false">' . $e['d'] . '</svg>';
	}

	/**
	 * Scan the folder
	 *
	 * @param string $dir Absolute path
	 * @return array ok, error, icons, count, groups
	 */
	protected static function scan($dir) {
		$res = array('ok' => false, 'error' => '', 'icons' => array(), 'count' => 0, 'groups' => array());
		if(!class_exists('\DOMDocument')) {
			$res['error'] = __('The PHP extension DOM is needed to read SVG files.');
			return $res;
		}
		$meta = array();
		$metaFile = self::metaFile($dir);
		if($metaFile !== '') {
			$m = json_decode((string) file_get_contents($metaFile), true);
			if(is_array($m)) {
				foreach($m as $name => $item) {
					if(!is_array($item)) continue;
					$words = array();
					if(!empty($item['search']['terms']) && is_array($item['search']['terms'])) $words = array_merge($words, $item['search']['terms']);
					if(!empty($item['aliases']['names']) && is_array($item['aliases']['names'])) $words = array_merge($words, $item['aliases']['names']);
					$meta[strtolower((string) $name)] = array('l' => isset($item['label']) ? (string) $item['label'] : '', 't' => implode(' ', array_map('strval', $words)));
				}
			}
		}

		$icons = array();
		$groups = array();
		$files = 0;
		$it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
		$it->setMaxDepth(2);
		$base = strlen(rtrim(str_replace('\\', '/', $dir), '/')) + 1;
		foreach($it as $file) {
			if(!$file->isFile() || strtolower($file->getExtension()) !== 'svg') continue;
			if(++$files > self::MAX_FILES) break;
			$path = str_replace('\\', '/', $file->getPathname());
			$rel = substr($path, $base);
			$segments = explode('/', $rel);
			array_pop($segments);
			$group = $segments ? strtolower(preg_replace('~[^a-z0-9]+~i', '-', implode('-', $segments))) : 'icons';
			$group = trim($group, '-') ?: 'icons';
			$name = strtolower(pathinfo($path, PATHINFO_FILENAME));
			if(!preg_match('~^[a-z0-9_-]+$~', $name)) continue;
			$parsed = self::parseSvg($path);
			if($parsed === null) continue;
			$words = str_replace(array('-', '_'), ' ', $name);
			$label = $words;
			$terms = $words . ' ' . $group;
			if(isset($meta[$name])) {
				if($meta[$name]['l'] !== '') $label = $meta[$name]['l'];
				$terms .= ' ' . $meta[$name]['t'];
			}
			$icons[self::PREFIX . $group . ':' . $name] = array('d' => $parsed['d'], 'v' => $parsed['v'], 'm' => $parsed['m'], 'w' => $parsed['w'], 'g' => $group, 'l' => $label, 't' => trim($terms));
			$groups[$group] = isset($groups[$group]) ? $groups[$group] + 1 : 1;
		}
		if($files === 0) {
			$res['error'] = __('No SVG files found in the folder.');
			return $res;
		}
		if(!$icons) {
			$res['error'] = __('The SVG files in the folder could not be read.');
			return $res;
		}
		ksort($icons);
		ksort($groups);
		$res['ok'] = true;
		$res['icons'] = $icons;
		$res['count'] = count($icons);
		$res['groups'] = $groups;
		return $res;
	}

	/**
	 * Quick look into a folder for the module configuration (scans again and refreshes the list)
	 *
	 * @param string $path Absolute path
	 * @return array ok, error, count, groups
	 */
	public static function inspect($path) {
		$folder = self::configuredFolder();
		$r = self::resolveFolder($folder);
		// The folder typed in the form may not be saved yet: scan it directly, and refresh the list when it is the saved one
		if($r['path'] === $path) {
			$i = self::info(true);
			return array('ok' => $i['ok'], 'error' => $i['error'], 'count' => $i['count'], 'groups' => $i['groups']);
		}
		$s = self::scan($path);
		return array('ok' => $s['ok'], 'error' => $s['error'], 'count' => $s['count'], 'groups' => $s['groups']);
	}

	/** Elements that are kept, and the attributes each kind may have */
	protected static $shapes = array('path', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'rect', 'g');

	/**
	 * Read and clean one SVG file
	 *
	 * @param string $file
	 * @return array|null array(d => inner markup, v => viewBox, m => 'f'|'s', w => line width)
	 */
	protected static function parseSvg($file) {
		$size = @filesize($file);
		if(!$size || $size > self::MAX_BYTES * 4) return null;
		$xml = (string) file_get_contents($file);
		if($xml === '' || stripos($xml, '<!ENTITY') !== false) return null;
		$prev = libxml_use_internal_errors(true);
		$doc = new \DOMDocument();
		$ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		if(!$ok || !$doc->documentElement || strtolower($doc->documentElement->localName) !== 'svg') return null;
		$root = $doc->documentElement;

		$vb = trim((string) $root->getAttribute('viewBox'));
		if(!preg_match('~^-?[0-9.]+[ ,]+-?[0-9.]+[ ,]+[0-9.]+[ ,]+[0-9.]+$~', $vb)) {
			$w = (float) $root->getAttribute('width');
			$h = (float) $root->getAttribute('height');
			$vb = $w > 0 && $h > 0 ? '0 0 ' . rtrim(rtrim(sprintf('%.3F', $w), '0'), '.') . ' ' . rtrim(rtrim(sprintf('%.3F', $h), '0'), '.') : '0 0 24 24';
		}
		$vb = preg_replace('~[ ,]+~', ' ', $vb);

		// Icons made of lines (Lucide, Feather, Tabler) have stroke="..." on the <svg>, filled ones (Font Awesome, Bootstrap) do not
		$rootStroke = strtolower(trim((string) $root->getAttribute('stroke')));
		$mode = ($rootStroke !== '' && $rootStroke !== 'none') ? 's' : 'f';
		$sw = (float) $root->getAttribute('stroke-width');
		if($sw <= 0) $sw = 2.0;

		$inner = '';
		foreach($root->childNodes as $child) $inner .= self::cleanNode($child);
		$inner = trim($inner);
		if($inner === '' || strlen($inner) > self::MAX_BYTES) return null;
		return array('d' => $inner, 'v' => $vb, 'm' => $mode, 'w' => $sw);
	}

	/**
	 * Markup of an element, reduced to harmless parts
	 *
	 * @param \DOMNode $node
	 * @return string
	 */
	protected static function cleanNode($node) {
		if(!($node instanceof \DOMElement)) return '';
		$tag = strtolower($node->localName);
		if(!in_array($tag, self::$shapes, true)) return '';
		$attrs = '';
		foreach($node->attributes as $a) {
			$n = strtolower($a->localName);
			if($a->prefix !== '' && $a->prefix !== null) continue;
			$v = trim($a->value);
			$ok = false;
			switch($n) {
				case 'd': $ok = (bool) preg_match('~^[MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]*$~', $v); break;
				case 'points': $ok = (bool) preg_match('~^[0-9eE.,\s+-]*$~', $v); break;
				case 'transform': $ok = (bool) preg_match('~^[a-zA-Z0-9\s.,()+-]*$~', $v); break;
				case 'cx': case 'cy': case 'r': case 'rx': case 'ry': case 'x': case 'y': case 'x1': case 'x2': case 'y1': case 'y2': case 'width': case 'height':
				case 'stroke-width': case 'stroke-miterlimit': case 'opacity': case 'fill-opacity': case 'stroke-opacity': case 'stroke-dashoffset':
					$ok = (bool) preg_match('~^-?[0-9.]+(e-?[0-9]+)?%?$~i', $v); break;
				case 'stroke-dasharray': $ok = (bool) preg_match('~^[0-9.,\s]+$~', $v); break;
				case 'fill-rule': case 'clip-rule': $ok = in_array($v, array('nonzero', 'evenodd'), true); break;
				case 'stroke-linecap': $ok = in_array($v, array('butt', 'round', 'square'), true); break;
				case 'stroke-linejoin': $ok = in_array($v, array('miter', 'round', 'bevel', 'miter-clip', 'arcs'), true); break;
				case 'fill': case 'stroke':
					// Colors become the text color; "none" stays
					$v = strtolower($v) === 'none' ? 'none' : 'currentColor';
					$ok = true;
					break;
			}
			if($ok) $attrs .= ' ' . $n . '="' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '"';
		}
		$children = '';
		foreach($node->childNodes as $c) $children .= self::cleanNode($c);
		if($tag === 'g') return $children === '' ? '' : '<g' . $attrs . '>' . $children . '</g>';
		return '<' . $tag . $attrs . '/>';
	}
}
