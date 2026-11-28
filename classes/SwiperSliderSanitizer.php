<?php namespace ProcessWire;

/**
 * Sanitizing helpers for slide texts and button links.
 *
 * - cleanHtml(): allowlist based filter for the rich text field (runs on save)
 * - cleanUrl(): scheme allowlist for button URLs
 */
class SwiperSliderSanitizer {

	/**
	 * Tags that are kept. Everything else is unwrapped (children kept) or removed.
	 *
	 * @var string[]
	 */
	protected static $allowedTags = array('p', 'br', 'strong', 'em', 'b', 'i', 'u', 's', 'strike', 'sub', 'sup', 'span', 'ul', 'ol', 'li', 'a');

	/**
	 * Typography classes of the editor's Styles dropdown: <span> classes (inline) and block classes
	 * (on p, div, li). Their CSS is defined in slider.css.
	 */
	public static $typoSpanClasses = array('swiper-uppercase', 'swiper-smallcaps', 'swiper-ls-narrow', 'swiper-ls-wide', 'swiper-ls-wider');
	const BLOCK_CLASS_PATTERN = '/^swiper-(?:align-(?:left|center|right|justify)|lh-(?:tightest|tighter|tight|normal|loose))$/';

	/**
	 * Block level tags that are converted to paragraphs
	 *
	 * @var string[]
	 */
	protected static $blockToParagraph = array('h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'blockquote', 'section', 'article');

	/**
	 * Tags that are removed together with their content
	 *
	 * @var string[]
	 */
	protected static $dropTags = array(
		'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button',
		'textarea', 'select', 'svg', 'math', 'link', 'meta', 'template', 'noscript',
	);

	/**
	 * URL schemes that are allowed in links
	 *
	 * @var string[]
	 */
	protected static $allowedSchemes = array('http', 'https', 'mailto', 'tel');

	/**
	 * Settings of the clean run in progress (see run())
	 */
	protected static $ctxTags = array();
	protected static $ctxClasses = array();
	protected static $ctxBlocks = true;

	/**
	 * Clean a URL
	 *
	 * Relative URLs, anchors and URLs with an allowed scheme are returned. Anything else
	 * (javascript:, data:, vbscript: ...) results in an empty string.
	 *
	 * @param string $url
	 * @return string
	 */
	public static function cleanUrl($url) {

		$url = trim((string) $url);
		if($url === '') return '';

		// Remove whitespace/control chars that browsers ignore inside schemes ("java\nscript:")
		$check = preg_replace('/[\x00-\x20\x7f]+/', '', $url);

		// A scheme that is not on the allowlist is refused. Relative URLs, anchors and
		// protocol-relative URLs have no scheme and pass through.
		if(preg_match('/^([a-z][a-z0-9+.\-]*):/i', $check, $m)) {
			if(!in_array(strtolower($m[1]), self::$allowedSchemes, true)) return '';
		}

		return $url;
	}

	/**
	 * Clean rich text HTML using an allowlist
	 *
	 * @param string $html
	 * @return string Safe HTML (not entity encoded again on output)
	 */
	public static function cleanHtml($html) {

		$html = trim((string) $html);
		if($html === '') return '';
		if(trim(strip_tags($html)) === '') return '';

		return self::run($html, self::$allowedTags, array_merge(self::$typoSpanClasses, SwiperSliderEffects::classes()), true);
	}

	/**
	 * Parse and clean with the given allowlist
	 *
	 * @param string $html
	 * @param string[] $tags Allowed tags
	 * @param string[] $classes Allowed span classes
	 * @param bool $blocks Convert headings/divs to paragraphs
	 * @return string
	 */
	protected static function run($html, array $tags, array $classes, $blocks) {

		self::$ctxTags = $tags;
		self::$ctxClasses = $classes;
		self::$ctxBlocks = $blocks;

		$previous = libxml_use_internal_errors(true);

		$doc = new \DOMDocument('1.0', 'UTF-8');
		// The XML prolog forces UTF-8 parsing; it is removed again below
		$doc->loadHTML(
			'<?xml encoding="utf-8" ?><div id="swiper-root">' . $html . '</div>',
			LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
		);

		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$root = $doc->getElementById('swiper-root');
		if(!$root) return trim(strip_tags($html));

		self::cleanNode($root);

		$out = '';
		foreach($root->childNodes as $child) {
			$out .= $doc->saveHTML($child);
		}

		return trim($out);
	}

	/**
	 * Recursively clean a DOM node (children only)
	 *
	 * @param \DOMNode $node
	 */
	protected static function cleanNode(\DOMNode $node) {

		// Copy to array first, the live node list changes while we modify the tree
		$children = array();
		foreach($node->childNodes as $child) $children[] = $child;

		foreach($children as $child) {

			if($child->nodeType === XML_TEXT_NODE) continue;

			if($child->nodeType !== XML_ELEMENT_NODE) {
				// comments, processing instructions, CDATA ...
				$node->removeChild($child);
				continue;
			}

			/** @var \DOMElement $child */
			$tag = strtolower($child->nodeName);

			if(in_array($tag, self::$dropTags, true)) {
				$node->removeChild($child);
				continue;
			}

			// Clean descendants first
			self::cleanNode($child);

			if(!self::$ctxBlocks && $tag === 'div') {
				if(self::alignClass($child) === '') {
					// A plain div in the headline: unwrap it, the line break it implied stays
					while($child->firstChild) $node->insertBefore($child->firstChild, $child);
					if($child->nextSibling) $node->insertBefore($child->ownerDocument->createElement('br'), $child);
					$node->removeChild($child);
					continue;
				}
				self::cleanAttributes($child, $tag);
				continue;
			}

			if(self::$ctxBlocks && in_array($tag, self::$blockToParagraph, true) && $child->getElementsByTagName('p')->length === 0) {
				// Headings, divs and quotes become paragraphs so text blocks don't run together
				$p = $child->ownerDocument->createElement('p');
				$align = self::alignClass($child);
				if($align !== '') $p->setAttribute('class', $align);
				while($child->firstChild) $p->appendChild($child->firstChild);
				$node->replaceChild($p, $child);
				continue;
			}

			if($tag === 'span' && in_array('span', self::$ctxTags, true) && !self::spanClasses($child) && self::spanStyle($child) === '') {
				// A span without an allowed class or font style has no purpose: unwrap it
				while($child->firstChild) {
					$node->insertBefore($child->firstChild, $child);
				}
				$node->removeChild($child);
				continue;
			}

			if(!in_array($tag, self::$ctxTags, true)) {
				// Unwrap: keep the (already cleaned) children, drop the element
				while($child->firstChild) {
					$node->insertBefore($child->firstChild, $child);
				}
				$node->removeChild($child);
				continue;
			}

			self::cleanAttributes($child, $tag);
		}
	}

	/**
	 * Normalize a color value: #rgb, #rrggbb or rgb(r, g, b) become #rrggbb
	 *
	 * @param string $value
	 * @return string Lowercase #rrggbb or empty string if the value is not a plain color
	 */
	public static function normalizeColor($value) {
		$value = strtolower(trim((string) $value));
		if(preg_match('/^#([0-9a-f]{3})$/', $value, $m)) {
			return '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
		}
		if(preg_match('/^#[0-9a-f]{6}$/', $value)) return $value;
		if(preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/', $value, $m)) {
			if($m[1] > 255 || $m[2] > 255 || $m[3] > 255) return '';
			return sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
		}
		return '';
	}

	/**
	 * The allowed inline style of a span: font-size, font-family, color, background-color and the letter spacing variable, with checked values
	 *
	 * font-size: a number with px, em, rem, pt or % (max 400).
	 * font-family: letters, digits, spaces, commas, hyphens and quotes only (no parentheses, so no url()).
	 *
	 * @param \DOMElement $el
	 * @return string Normalized style attribute value or empty string
	 */
	protected static function spanStyle(\DOMElement $el) {
		$out = array();
		foreach(explode(';', $el->getAttribute('style')) as $declaration) {
			if(strpos($declaration, ':') === false) continue;
			list($prop, $value) = explode(':', $declaration, 2);
			$prop = strtolower(trim($prop));
			$value = trim($value);
			if($prop === 'font-size') {
				if(preg_match('/^(\d{1,3}(?:\.\d{1,2})?)(px|em|rem|pt|%)$/i', $value, $m) && (float) $m[1] > 0 && (float) $m[1] <= 400) {
					$out['font-size'] = $m[1] . strtolower($m[2]);
				}
			} else if($prop === '--sw-ls') {
				// Letter spacing of the editor's slider: a plain number in em (set by the CSS), -1 to 1
				if(preg_match('/^-?\d{1,2}(?:\.\d{1,3})?$/', $value) && abs((float) $value) <= 1) $out['--sw-ls'] = (string) ((float) $value);
			} else if($prop === '--sw-ts') {
				// Text shadow of the editor's button: the preset, the values follow in --sw-ts-x/-y/-b/-a/-c
				if(in_array($value, array('soft', 'hard', 'glow', 'outline', 'lift'), true)) $out['--sw-ts'] = $value;
			} else if($prop === '--sw-ts-x' || $prop === '--sw-ts-y' || $prop === '--sw-ts-b') {
				if(preg_match('/^(-?\d{1,2}(?:\.\d{1,2})?)(?:px)?$/', $value, $m)) {
					$lim = $prop === '--sw-ts-b' ? array(0, 40) : array(-20, 20);
					$out[$prop] = max($lim[0], min($lim[1], (float) $m[1])) . 'px';
				}
			} else if($prop === '--sw-ts-a') {
				if(preg_match('/^\d{1,3}(?:\.\d{1,2})?$/', $value)) $out['--sw-ts-a'] = (string) max(0, min(100, (float) $value));
			} else if($prop === '--sw-ts-c') {
				$hex = self::normalizeColor($value);
				if($hex !== '') $out['--sw-ts-c'] = $hex;
			} else if($prop === 'color') {
				$hex = self::normalizeColor($value);
				if($hex !== '') $out['color'] = $hex;
			} else if($prop === 'background-color') {
				$hex = self::normalizeColor($value);
				if($hex !== '') $out['background-color'] = $hex;
			} else if($prop === 'font-family') {
				$value = str_replace('"', "'", $value);
				if($value !== '' && strlen($value) <= 120 && preg_match("/^[A-Za-z0-9 ,'_\\-]+$/", $value)) {
					$out['font-family'] = preg_replace('/\s*,\s*/', ', ', $value);
				}
			}
		}
		$style = '';
		foreach($out as $prop => $value) $style .= $prop . ':' . $value . ';';
		return $style;
	}

	/**
	 * The allowed CSS classes of a span
	 *
	 * @param \DOMElement $el
	 * @return string[]
	 */
	protected static function spanClasses(\DOMElement $el) {
		$found = array();
		foreach(preg_split('/\s+/', trim($el->getAttribute('class'))) as $class) {
			if($class !== '' && in_array($class, self::$ctxClasses, true)) $found[] = $class;
		}
		return array_values(array_unique($found));
	}

	/**
	 * The block classes of an element (alignment and line height, set by the editor)
	 *
	 * @param \DOMElement $el
	 * @return string Space separated allowed classes (at most one per group) or empty string
	 */
	protected static function alignClass(\DOMElement $el) {
		$align = '';
		$lh = '';
		foreach(preg_split('/\s+/', trim($el->getAttribute('class'))) as $class) {
			if(!preg_match(self::BLOCK_CLASS_PATTERN, $class)) continue;
			if(strpos($class, 'swiper-align-') === 0) $align = $class;
			else $lh = $class;
		}
		// The editor stores the line height as data-swiper-lh="tightest|tighter|tight|normal|loose"
		if(preg_match('/^(tightest|tighter|tight|normal|loose)$/', $el->getAttribute('data-swiper-lh'))) $lh = 'swiper-lh-' . $el->getAttribute('data-swiper-lh');
		return trim($align . ' ' . $lh);
	}

	/**
	 * Remove all attributes except the few allowed on links
	 *
	 * @param \DOMElement $el
	 * @param string $tag
	 */
	protected static function cleanAttributes(\DOMElement $el, $tag) {

		$keep = array();

		if($tag === 'span') {
			$classes = self::spanClasses($el);
			if($classes) $keep['class'] = implode(' ', $classes);
			$style = self::spanStyle($el);
			if($style !== '') $keep['style'] = $style;
		}

		if($tag === 'p' || $tag === 'div' || $tag === 'li') {
			$align = self::alignClass($el);
			if($align !== '') $keep['class'] = $align;
			// Line height of the editor's slider: a plain number (0.5 to 4), set by the CSS as --sw-lh
			if(preg_match('/(?:^|;)\s*--sw-lh\s*:\s*(\d{1,2}(?:\.\d{1,3})?)\s*(?:;|$)/', $el->getAttribute('style'), $m) && (float) $m[1] >= 0.5 && (float) $m[1] <= 4) {
				$keep['style'] = '--sw-lh:' . (float) $m[1] . ';';
			}
		}

		if($tag === 'a') {
			$href = self::cleanUrl($el->getAttribute('href'));
			if($href !== '') $keep['href'] = $href;
			$title = trim($el->getAttribute('title'));
			if($title !== '') $keep['title'] = $title;
			if($el->getAttribute('target') === '_blank') {
				$keep['target'] = '_blank';
				$keep['rel'] = 'noopener noreferrer';
			}
		}

		// Remove everything (also event handlers and style), then re-add the allowed ones
		while($el->attributes->length) {
			$el->removeAttributeNode($el->attributes->item(0));
		}
		foreach($keep as $name => $value) {
			$el->setAttribute($name, $value);
		}
	}
}
