/**
 * SwiperPreview: live preview of a slide in the admin.
 *
 * The preview is an iframe that contains the same markup and the same stylesheets as the
 * frontend (module CSS + the CSS files from the field setting "Preview stylesheets"), so fonts,
 * colors and the text blocks look like on the website. The iframe is rendered at a fixed design
 * width (1440px desktop, 390px mobile) and scaled to fit the form.
 *
 * - headline, text, button labels, alignment and overlay are read from the form fields and
 *   update while typing (CKEditor content is read with getData())
 * - headline, text and buttons can each be dragged and resized on their own. The positions are
 *   stored in percent of the image as JSON in two hidden inputs (desktop and mobile):
 *   {"headline":{"x":5,"y":10,"w":60},"text":{...},"buttons":{...}}
 * - as long as nothing was moved, the three elements stay together in one block (the layout
 *   of the field settings / the slide's old position)
 *
 * Vanilla JS only. Previews added later (AJAX upload) are initialized by a MutationObserver.
 */
(function() {
	'use strict';

	var DESIGN_WIDTH = { desktop: 1440, mobile: 390 };
	var MIN_WIDTH = 10; // minimum width of a block in percent
	var ELEMENTS = ['blk1', 'buttons']; // replaced by the elements of the configuration (text blocks and buttons)
	var previews = [];

	/* ------------------------------------------------------------------ helpers */

	function parseBox(value) {
		if(!value) return null;
		var p = String(value).split('|');
		if(p.length !== 3) return null;
		var box = { x: parseFloat(p[0]), y: parseFloat(p[1]), w: parseFloat(p[2]) };
		if(isNaN(box.x) || isNaN(box.y) || isNaN(box.w)) return null;
		return box;
	}

	/** Is this element name a button (btn1 ...)? */
	function isBtn(name) { return /^btn\d+$/.test(name); }

	/** Is this element name an image (img1 ...)? */
	function isImg(name) { return /^img\d+$/.test(name); }

	/** Is this element name an icon (ico1 ...)? */
	function isIco(name) { return /^ico\d+$/.test(name); }

	/** Steps below the first element a missing element starts at (a button: below the first element in the order of the buttons) */
	function stepOf(name, i) { return isBtn(name) || isImg(name) || isIco(name) ? parseInt(name.slice(3), 10) : i; }

	/**
	 * Default frame of an element that has none yet: a button stands at the bottom right (the next buttons above it),
	 * everything else starts below the first element
	 */
	function defaultBox(name, i, first, mobile) {
		var n = Math.max(1, stepOf(name, i));
		// Button: desktop bottom right, small screens bottom center (the next buttons above it)
		if(isBtn(name)) return mobile ? { x: 20, y: clamp(70 - 12 * (n - 1), 0, 90), w: 60 } : { x: 71, y: clamp(72 - 12 * (n - 1), 0, 90), w: 25 };
		return { x: first.x, y: clamp(first.y + 12 * stepOf(name, i), 0, 90), w: isIco(name) ? 8 : first.w };
	}

	/** Parse the JSON layout of the hidden input: null or { blk1: box, ..., buttons: box } (elements missing in the data get a default) */
	function parseSet(value, mobile, dflt) {
		if(!value) return null;
		var data;
		try { data = JSON.parse(value); } catch(err) { return null; }
		if(!data || typeof data !== 'object') return null;
		var set = {};
		var first = null;
		ELEMENTS.forEach(function(name) {
			var b = data[name];
			if(!b || isNaN(parseFloat(b.x)) || isNaN(parseFloat(b.y)) || isNaN(parseFloat(b.w))) return;
			set[name] = { x: parseFloat(b.x), y: parseFloat(b.y), w: parseFloat(b.w) };
			if(!first) first = set[name];
		});
		if(!first) return null;
		ELEMENTS.forEach(function(name, i) {
			if(!set[name]) {
				set[name] = defaultBox(name, i, first, mobile);
				if(dflt && isBtn(name)) dflt[name] = true;
			}
		});
		return set;
	}

	/** Mobile text size overrides: { blk1: 0.6, ... } (fractions) from the JSON input (percent) */
	function parseScales(value) {
		var scales = {};
		if(!value) return scales;
		var data;
		try { data = JSON.parse(value); } catch(err) { return scales; }
		if(!data || typeof data !== 'object') return scales;
		ELEMENTS.forEach(function(name) {
			var n = parseFloat(data[name]);
			if(!isNaN(n)) scales[name] = clamp(n, 10, 100) / 100;
		});
		return scales;
	}

	function scalesToString(scales) {
		var out = {};
		var any = false;
		ELEMENTS.forEach(function(name) {
			if(scales[name] !== undefined) { out[name] = Math.round(scales[name] * 100); any = true; }
		});
		return any ? JSON.stringify(out) : '';
	}

	function setToString(set) {
		if(!set) return '';
		var out = {};
		ELEMENTS.forEach(function(name) {
			out[name] = { x: round(set[name].x), y: round(set[name].y), w: round(set[name].w) };
		});
		return JSON.stringify(out);
	}

	function copyBox(b) {
		return { x: b.x, y: b.y, w: b.w };
	}

	function round(n) {
		return Math.round(n * 10) / 10;
	}

	/** Padding of a button is stored in px (older data, "12") or in em ("0.6em"): the value in px of an unzoomed button with this font size */
	function padToPx(v, fs) {
		v = String(v === undefined || v === null ? '' : v).trim();
		if(v === '') return 0;
		return /em$/.test(v) ? parseFloat(v) * (fs || 16) : parseFloat(v) || 0;
	}
	/** px of an unzoomed button -> stored value in em ("0.6em") */
	function pxToPad(px, fs) {
		var em = Math.max(0, px) / (fs || 16);
		return (Math.round(em * 1000) / 1000) + 'em';
	}
	/** Icon spacing of a button: stored in em ("0.5em"); older data has px ("8") */
	function igEm(v) {
		v = String(v === undefined || v === null ? '' : v).trim();
		if(v === '') return 0.5;
		return Math.round((/em$/.test(v) ? parseFloat(v) : (parseFloat(v) || 0) / 16) * 100) / 100;
	}
	/** CSS length for the preview from a stored padding value */
	function padCss(v) {
		v = String(v).trim();
		return /em$/.test(v) ? (parseFloat(v) || 0) + 'em' : (parseInt(v, 10) || 0) + 'px';
	}

	function clamp(n, min, max) {
		return Math.max(min, Math.min(max, n));
	}

	/** CSS color (rgb/rgba, comma or space syntax, "transparent") to {r,g,b,a}, or null */
	function parseCssColor(str) {
		str = String(str || '').trim().toLowerCase();
		if(str === 'transparent') return { r: 0, g: 0, b: 0, a: 0 };
		var m = /^rgba?\(([^)]*)\)$/.exec(str);
		if(!m) return null;
		var p = m[1].split(/[ ,\/]+/).filter(function(x) { return x !== ''; });
		if(p.length < 3) return null;
		var n = function(x) { return x.slice(-1) === '%' ? parseFloat(x) * 2.55 : parseFloat(x); };
		var c = { r: n(p[0]), g: n(p[1]), b: n(p[2]), a: 1 };
		if(p.length > 3) c.a = p[3].slice(-1) === '%' ? parseFloat(p[3]) / 100 : parseFloat(p[3]);
		if(isNaN(c.r) || isNaN(c.g) || isNaN(c.b) || isNaN(c.a)) return null;
		return c;
	}

	/** Color `top` (with alpha) painted over the opaque color `bottom` */
	function compositeColor(top, bottom) {
		var a = top.a === undefined ? 1 : top.a;
		return { r: top.r * a + bottom.r * (1 - a), g: top.g * a + bottom.g * (1 - a), b: top.b * a + bottom.b * (1 - a), a: 1 };
	}

	/** Relative luminance (WCAG) of an opaque color */
	function relLuminance(c) {
		var f = function(v) { v = Math.max(0, Math.min(255, v)) / 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
		return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
	}

	/** Contrast ratio (1 ... 21) of two opaque colors */
	function contrastRatio(c1, c2) {
		var a = relLuminance(c1), b = relLuminance(c2);
		return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
	}

	function esc(str) {
		return String(str).replace(/[&<>"']/g, function(c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	/**
	 * Allowlist filter for the HTML shown in the preview (the server filters again on save)
	 */
	function cleanHtml(html, blocks) {
		var allowed = blocks
			? ['P', 'BR', 'STRONG', 'EM', 'B', 'I', 'U', 'S', 'STRIKE', 'UL', 'OL', 'LI', 'A', 'SPAN', 'SUB', 'SUP']
			: ['BR', 'STRONG', 'EM', 'B', 'I', 'U', 'S', 'STRIKE', 'SPAN', 'DIV', 'SUB', 'SUP'];
		var doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');

		(function walk(node) {
			Array.prototype.slice.call(node.childNodes).forEach(function(child) {
				if(child.nodeType === 3) return;
				if(child.nodeType !== 1) { node.removeChild(child); return; }
				if(/^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|FORM|TEMPLATE|NOSCRIPT|SVG|MATH)$/.test(child.nodeName)) {
					node.removeChild(child);
					return;
				}
				walk(child);
				var align = blockClasses(child.getAttribute('class') || '', child.getAttribute('data-swiper-lh') || '');
				if(!blocks && child.nodeName === 'DIV' && !align) {
					// A plain div in the headline: unwrap it, keep the line break it implied
					while(child.firstChild) node.insertBefore(child.firstChild, child);
					if(child.nextSibling) node.insertBefore(doc.createElement('br'), child);
					node.removeChild(child);
					return;
				}
				if(allowed.indexOf(child.nodeName) === -1) {
					while(child.firstChild) node.insertBefore(child.firstChild, child);
					node.removeChild(child);
					return;
				}
				var lhm = /^(P|DIV|LI)$/.test(child.nodeName) ? /(?:^|;)\s*--sw-lh\s*:\s*(\d{1,2}(?:\.\d{1,3})?)\s*(?:;|$)/.exec(child.getAttribute('style') || '') : null;
				var lhStyle = lhm && parseFloat(lhm[1]) >= 0.5 && parseFloat(lhm[1]) <= 4 ? '--sw-lh:' + parseFloat(lhm[1]) + ';' : '';
				var cls = child.nodeName === 'SPAN' ? (child.getAttribute('class') || '') : '';
				var style = child.nodeName === 'SPAN' ? cleanStyle(child.getAttribute('style') || '') : '';
				Array.prototype.slice.call(child.attributes).forEach(function(a) { child.removeAttribute(a.name); });
				if(align && /^(P|DIV|LI)$/.test(child.nodeName)) child.setAttribute('class', align);
				if(lhStyle) child.setAttribute('style', lhStyle);
				if(child.nodeName === 'SPAN') {
					cls = cls.split(/\s+/).filter(function(c) { return TYPO_SPAN.indexOf(c) !== -1 || /^swiper-fx-[a-z-]+$/.test(c); }).join(' ');
					if(cls || style) {
						if(cls) child.setAttribute('class', cls);
						if(style) child.setAttribute('style', style);
					} else {
						while(child.firstChild) node.insertBefore(child.firstChild, child);
						node.removeChild(child);
					}
				}
			});
		})(doc.body);

		return doc.body.innerHTML;
	}

	var TYPO_SPAN = ['swiper-uppercase', 'swiper-smallcaps', 'swiper-ls-narrow', 'swiper-ls-wide', 'swiper-ls-wider'];

	/** Allowed block classes (alignment, line height) of a class attribute, at most one per group */
	function blockClasses(cls, lhAttr) {
		var align = '', lh = /^(tightest|tighter|tight|normal|loose)$/.test(lhAttr || '') ? 'swiper-lh-' + lhAttr : '';
		cls.split(/\s+/).forEach(function(c) {
			if(/^swiper-align-(left|center|right|justify)$/.test(c)) align = c;
			else if(/^swiper-lh-(tightest|tighter|tight|normal|loose)$/.test(c)) lh = c;
		});
		return (align + ' ' + lh).trim();
	}

	/** CSS of the text effects (the same rules as slider.css; the preview also loads slider.css) */
	function fxCss() {
		var c = window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider;
		return c && c.fxCss ? c.fxCss : '';
	}

	/** @font-face rules of the custom fonts, written into the page configuration by the Inputfield */
	function customFontCss() {
		var c = window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider;
		return c && c.fontCss ? c.fontCss : '';
	}

	/** #rgb, #rrggbb or rgb(r,g,b) to #rrggbb, empty string for anything else */
	function normalizeColor(value) {
		value = String(value).trim().toLowerCase();
		var m = /^#([0-9a-f])([0-9a-f])([0-9a-f])$/.exec(value);
		if(m) return '#' + m[1] + m[1] + m[2] + m[2] + m[3] + m[3];
		if(/^#[0-9a-f]{6}$/.test(value)) return value;
		m = /^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/.exec(value);
		if(m && m[1] <= 255 && m[2] <= 255 && m[3] <= 255) {
			return '#' + [m[1], m[2], m[3]].map(function(n) { return ('0' + parseInt(n, 10).toString(16)).slice(-2); }).join('');
		}
		return '';
	}

	/** Text backgrounds: { blk1: {c:'#rrggbb', a:0-100, p:px?, r:px?}, ... } */
	/** A box around a text block exists as soon as it has a background color, a border or a shadow */
	/** Presets of the text shadow and their values (the same defaults as in slider.css) */
	var TEXT_SHADOWS = ['soft', 'hard', 'glow', 'outline', 'lift'];
	var TS_DEFAULTS = { soft: { x: 0, y: 2, b: 6, a: 45 }, hard: { x: 2, y: 2, b: 0, a: 80 }, glow: { x: 0, y: 0, b: 12, a: 80 }, outline: { x: 1, y: 0, b: 0, a: 100 }, lift: { x: 0, y: -1, b: 0, a: 60 } };

	/* Zoom sliders run from -100 to 100 on a logarithmic scale: the middle is 100 % (default), the ends are 1/R and R times (R = 2 for text blocks, 4 for images and icons) */
	// Zoom range of the slider: icons and images 25 % ... 400 %, text blocks 50 % ... 400 % (below the middle 1/2 per half, above it 4 times)
	function zoomDown(name) { return isIco(name) || isImg(name) ? 4 : 2; }
	function zoomUp() { return 4; }
	// Buttons: 50 % ... 100 % (middle) ... 300 %; below the middle the scale is 1/2 per half, above it 3 times per half
	function isBtnZoom(name) { return name === 'btn' || isBtn(name); }
	var BTN_MOBILE_ZOOM = { 125: 100, 160: 112, 200: 125, 250: 156, 300: 187 }; // zoom on small screens for the desktop size of a preset
	var BTN_ZOOM_STEPS = [100, 112, 125, 156, 160, 187, 200, 250]; // sizes of the presets: the slider snaps to them
	function zoomToPos(z, name) {
		if(isBtnZoom(name)) {
			var zz = clamp(z, 50, 300);
			return Math.round(100 * Math.log(zz / 100) / Math.log(zz < 100 ? 2 : 3));
		}
		var zc = Math.max(1, z);
		return Math.round(100 * Math.log(zc / 100) / Math.log(zc < 100 ? zoomDown(name) : zoomUp()));
	}
	function posToZoom(t, name) {
		if(isBtnZoom(name)) {
			var v = Math.round(100 * Math.pow(t < 0 ? 2 : 3, t / 100));
			for(var i = 0; i < BTN_ZOOM_STEPS.length; i++) if(Math.abs(v - BTN_ZOOM_STEPS[i]) <= 1.5) return BTN_ZOOM_STEPS[i];
			return clamp(v, 50, 300);
		}
		return clamp(Math.round(100 * Math.pow(t < 0 ? zoomDown(name) : zoomUp(), t / 100)), Math.round(100 / zoomDown(name)), 100 * zoomUp());
	}

	function hasBox(bg) { return !!bg && (!!bg.c || bg.bw > 0 || !!bg.sh); }

	function parseBgs(value) {
		var out = {};
		if(!value) return out;
		var data;
		try { data = JSON.parse(value); } catch(err) { return out; }
		if(!data || typeof data !== 'object') return out;
		ELEMENTS.forEach(function(name) {
			var d = data[name];
			if(!d || typeof d !== 'object') return;
			var c = normalizeColor(d.c || '');
			var bw = isNaN(parseFloat(d.bw)) ? 0 : clamp(Math.round(parseFloat(d.bw)), 0, 12);
			var sh = d.sh === 'soft' || d.sh === 'hard' ? d.sh : '';
			var ic = typeof d.i === 'string' && /^[a-z0-9-]{1,40}$/.test(d.i) ? d.i : '';
			var ts = TEXT_SHADOWS.indexOf(d.ts) >= 0 ? d.ts : '';
			var im = d.mp !== undefined || d.mw !== undefined || d.mg !== undefined;
			var rot = !(isImg(name) || isIco(name)) || isNaN(parseFloat(d.rot)) ? 0 : clamp(Math.round(parseFloat(d.rot)), -180, 180);
			var zLo = isIco(name) || isImg(name) ? 25 : 50, zHi = 400;
			var z = isNaN(parseFloat(d.z)) ? 0 : clamp(Math.round(parseFloat(d.z)), zLo, zHi);
			if(z === 100) z = 0;
			var zm = isNaN(parseFloat(d.zm)) ? 0 : clamp(Math.round(parseFloat(d.zm)), zLo, zHi); // zoom on small screens (own value, 0 = 100 %)
			if(zm === 100) zm = 0;
			var ics = isIco(name) && ['soft', 'hard', 'glow', 'lift'].indexOf(d.ics) >= 0 ? d.ics : ''; // shadow of the icon of an icon element
			if(!c && !bw && !sh && !ic && !ts && !im && !rot && !z && !zm && !ics) return;
			var bg = { a: isNaN(parseFloat(d.a)) ? 100 : clamp(parseFloat(d.a), 0, 100) };
			if(z && (/^blk\d+$/.test(name) || isIco(name) || isImg(name))) bg.z = z; // zoom of a text block in percent (not stored at 100)
			if(zm && (/^blk\d+$/.test(name) || isIco(name) || isImg(name))) bg.zm = zm;
			if(rot) bg.rot = rot;
			if(isIco(name)) {
				// Background shape of an icon element and the distance of the icon to its edge
				if(['circle', 'round', 'squircle', 'leaf', 'hex', 'burst'].indexOf(d.ish) >= 0) bg.ish = d.ish;
				if(!isNaN(parseFloat(d.pd))) bg.pd = clamp(Math.round(parseFloat(d.pd)), 0, 40);
			}
			if(ics) {
				bg.ics = ics;
				[['icsx', -20, 20], ['icsy', -20, 20], ['icsb', 0, 40], ['icsa', 0, 100]].forEach(function(t) { if(!isNaN(parseFloat(d[t[0]]))) bg[t[0]] = clamp(Math.round(parseFloat(d[t[0]])), t[1], t[2]); });
				var icsc = normalizeColor(d.icsc || '');
				if(icsc) bg.icsc = icsc;
			}
			if(c) bg.c = c;
			if(c && /^blk\d+$/.test(name) && typeof d.sp === 'string' && /^[a-z0-9-]{1,20}$/.test(d.sp)) bg.sp = d.sp;
			if(!isNaN(parseFloat(d.p))) bg.p = clamp(parseFloat(d.p), 0, 64);
			if(!isNaN(parseFloat(d.r))) bg.r = clamp(parseFloat(d.r), 0, 60);
			if(!isNaN(parseFloat(d.px))) bg.px = clamp(parseFloat(d.px), 0, 96);
			if(c) {
				var g = normalizeColor(d.g || '');
				if(g) { bg.g = g; if(!isNaN(parseFloat(d.gd))) bg.gd = clamp(Math.round(parseFloat(d.gd)), 0, 360); }
			}
			if(bw) {
				bg.bw = bw;
				var bc = normalizeColor(d.bc || '');
				if(bc) bg.bc = bc;
				if(d.bs === 'dashed' || d.bs === 'dotted' || d.bs === 'double') bg.bs = d.bs;
			}
			if(sh) {
				bg.sh = sh;
				if(!isNaN(parseFloat(d.sa))) bg.sa = clamp(Math.round(parseFloat(d.sa)), 0, 100);
				[['sx', -30, 30], ['sy', -30, 30], ['sb', 0, 60]].forEach(function(t) { if(!isNaN(parseFloat(d[t[0]]))) bg[t[0]] = clamp(Math.round(parseFloat(d[t[0]])), t[1], t[2]); });
				var sc = normalizeColor(d.sc || '');
				if(sc) bg.sc = sc;
			}
			if(im) {
				if(d.mp === 'below' || d.mp === 'left' || d.mp === 'right') bg.mp = d.mp;
				if(!isNaN(parseFloat(d.mw))) bg.mw = clamp(Math.round(parseFloat(d.mw)), 5, 100);
				if(!isNaN(parseFloat(d.mg))) bg.mg = clamp(Math.round(parseFloat(d.mg)), 0, 60);
			}
			if(ts) {
				bg.ts = ts;
				if(!isNaN(parseFloat(d.tsx))) bg.tsx = clamp(Math.round(parseFloat(d.tsx)), -20, 20);
				if(!isNaN(parseFloat(d.tsy))) bg.tsy = clamp(Math.round(parseFloat(d.tsy)), -20, 20);
				if(!isNaN(parseFloat(d.tsb))) bg.tsb = clamp(Math.round(parseFloat(d.tsb)), 0, 40);
				if(!isNaN(parseFloat(d.tsa))) bg.tsa = clamp(Math.round(parseFloat(d.tsa)), 0, 100);
				var tsc = normalizeColor(d.tsc || '');
				if(tsc) bg.tsc = tsc;
			}
			if(ic) {
				bg.i = ic;
				if(d.ip === 'below' || d.ip === 'left' || d.ip === 'right') bg.ip = d.ip; else if(d.ip === 'before') bg.ip = 'left';
				if(!isNaN(parseFloat(d.isz))) bg.isz = clamp(Math.round(parseFloat(d.isz)), 50, 400);
				if(!isNaN(parseFloat(d.ig))) bg.ig = clamp(Math.round(parseFloat(d.ig)), 0, 40);
				if(!isNaN(parseFloat(d.iw))) bg.iw = clamp(Math.round(parseFloat(d.iw)), 50, 200);
				var icc = normalizeColor(d.ic || '');
				if(icc) bg.ic = icc;
			}
			out[name] = bg;
		});
		return out;
	}

	/** Only boxes that show something are saved (an element with just a padding or radius has no box) */
	function bgsToString(bgs) {
		var keep = {}, any = false;
		ELEMENTS.forEach(function(name) {
			var bg = bgs[name];
			if(!bg || (!hasBox(bg) && !bg.i && !bg.ts && !bg.ics && !bg.rot && !bg.z && !bg.zm && bg.mp === undefined && bg.mw === undefined && bg.mg === undefined)) return;
			var o = { a: bg.a === undefined ? 100 : bg.a };
			['c', 'p', 'px', 'r'].forEach(function(k) { if(bg[k] !== undefined && bg[k] !== '') o[k] = bg[k]; });
			if(bg.rot) o.rot = bg.rot;
			if(bg.ish) o.ish = bg.ish;
			if(bg.pd !== undefined && isIco(name)) o.pd = bg.pd;
			if(bg.ics) { o.ics = bg.ics; ['icsx', 'icsy', 'icsb', 'icsa', 'icsc'].forEach(function(k) { if(bg[k] !== undefined && bg[k] !== '') o[k] = bg[k]; }); }
			if(bg.z) o.z = bg.z;
			if(bg.zm) o.zm = bg.zm;
			if(bg.c && bg.sp) o.sp = bg.sp;
			if(bg.c && bg.g) { o.g = bg.g; if(bg.gd !== undefined) o.gd = bg.gd; }
			if(bg.bw > 0) { o.bw = bg.bw; if(bg.bc) o.bc = bg.bc; if(bg.bs) o.bs = bg.bs; }
			if(bg.sh) { o.sh = bg.sh; if(bg.sa !== undefined) o.sa = bg.sa; if(bg.sx !== undefined) o.sx = bg.sx; if(bg.sy !== undefined) o.sy = bg.sy; if(bg.sb !== undefined) o.sb = bg.sb; if(bg.sc) o.sc = bg.sc; }
			['mp', 'mw', 'mg'].forEach(function(k) { if(bg[k] !== undefined) o[k] = bg[k]; });
			if(bg.ts) {
				o.ts = bg.ts;
				['tsx', 'tsy', 'tsb', 'tsa'].forEach(function(k) { if(bg[k] !== undefined) o[k] = bg[k]; });
				if(bg.tsc) o.tsc = bg.tsc;
			}
			if(bg.i) {
				o.i = bg.i;
				if(bg.ip) o.ip = bg.ip;
				['isz', 'ig', 'iw'].forEach(function(k) { if(bg[k] !== undefined) o[k] = bg[k]; });
				if(bg.ic) o.ic = bg.ic;
			}
			keep[name] = o;
			any = true;
		});
		return any ? JSON.stringify(keep) : '';
	}

	/** Only font-size, font-family and color with checked values (same rules as the PHP sanitizer) */
	function cleanStyle(style) {
		var out = '';
		style.split(';').forEach(function(declaration) {
			var i = declaration.indexOf(':');
			if(i < 0) return;
			var prop = declaration.slice(0, i).trim().toLowerCase();
			var value = declaration.slice(i + 1).trim();
			if(prop === 'font-size') {
				var m = /^(\d{1,3}(?:\.\d{1,2})?)(px|em|rem|pt|%)$/i.exec(value);
				if(m && parseFloat(m[1]) > 0 && parseFloat(m[1]) <= 400) out += 'font-size:' + m[1] + m[2].toLowerCase() + ';';
			} else if(prop === '--sw-ls') {
				if(/^-?\d{1,2}(\.\d{1,3})?$/.test(value) && Math.abs(parseFloat(value)) <= 1) out += '--sw-ls:' + parseFloat(value) + ';';
			} else if(prop === '--sw-ts') {
				if(TEXT_SHADOWS.indexOf(value) >= 0) out += '--sw-ts:' + value + ';';
			} else if(prop === '--sw-ts-x' || prop === '--sw-ts-y' || prop === '--sw-ts-b') {
				var tm = /^(-?\d{1,2}(?:\.\d{1,2})?)(?:px)?$/.exec(value);
				if(tm) out += prop + ':' + Math.max(prop === '--sw-ts-b' ? 0 : -20, Math.min(prop === '--sw-ts-b' ? 40 : 20, parseFloat(tm[1]))) + 'px;';
			} else if(prop === '--sw-ts-a') {
				if(/^\d{1,3}(\.\d{1,2})?$/.test(value)) out += '--sw-ts-a:' + Math.max(0, Math.min(100, parseFloat(value))) + ';';
			} else if(prop === '--sw-ts-c') {
				var tsHex = normalizeColor(value);
				if(tsHex) out += '--sw-ts-c:' + tsHex + ';';
			} else if(prop === 'color') {
				var hex = normalizeColor(value);
				if(hex) out += 'color:' + hex + ';';
			} else if(prop === 'background-color') {
				var bgHex = normalizeColor(value);
				if(bgHex) out += 'background-color:' + bgHex + ';';
			} else if(prop === 'font-family') {
				value = value.replace(/"/g, "'");
				if(value && value.length <= 120 && /^[A-Za-z0-9 ,'_-]+$/.test(value)) out += 'font-family:' + value + ';';
			}
		});
		return out;
	}

	/** Hidden elements: { blk1: {desktop: true, mobile: false}, ... } from the JSON input */
	function parseHide(value) {
		var out = {};
		if(!value) return out;
		var data;
		try { data = JSON.parse(value); } catch(err) { return out; }
		if(!data || typeof data !== 'object') return out;
		ELEMENTS.forEach(function(name) {
			var d = data[name];
			if(!d || typeof d !== 'object') return;
			if(d.desktop || d.mobile) out[name] = { desktop: !!d.desktop, mobile: !!d.mobile };
		});
		return out;
	}

	function hideToString(hide) {
		var any = false;
		ELEMENTS.forEach(function(name) { if(hide[name] && (hide[name].desktop || hide[name].mobile)) any = true; });
		return any ? JSON.stringify(hide) : '';
	}

	function isEmptyHtml(html) {
		return String(html).replace(/<[^>]*>/g, '').replace(/&nbsp;|\s/g, '') === '';
	}

	/**
	 * CSS object-position for the crop ProcessWire makes: the crop window is centered on the focus point
	 * and moved inside the image where it would leave it (not an anchor like CSS percentages)
	 */
	/**
	 * Section of the mobile image when it is cut from the main image: the largest section of the mobile ratio inside the
	 * section of the desktop image (the same geometry as the front end and the crop frames). Fractions of the image.
	 */
	function mobileCrop(desktop, mobile) {
		var size = desktop.size, rd = desktop.ratio, rm = mobile.ratio;
		if(!size || !size[1] || !rd || !rm || !rd[1] || !rm[1]) return null;
		var clampV = function(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); };
		var ir = size[0] / size[1], vd = rd[0] / rd[1], vm = rm[0] / rm[1];
		var wx = ir > vd ? vd / ir : 1, wy = ir > vd ? 1 : ir / vd;
		var fd = desktop.focus || [50, 50], fm = mobile.focus || fd;
		var dx = clampV(fd[0] / 100 - wx / 2, 0, 1 - wx), dy = clampV(fd[1] / 100 - wy / 2, 0, 1 - wy);
		var my = Math.min(wy, wx * ir / vm), mx = my * vm / ir;
		return {
			x: clampV(fm[0] / 100 - mx / 2, dx, dx + wx - mx),
			y: clampV(fm[1] / 100 - my / 2, dy, dy + wy - my),
			w: mx, h: my
		};
	}

	function objectPosition(view) {
		var f = view.focus || [50, 50];
		var size = view.size, r = view.ratio;
		if(!size || !r || !size[1] || !r[1]) return f[0] + '% ' + f[1] + '%';
		var ir = size[0] / size[1], vr = r[0] / r[1];
		var winX = ir > vr ? vr / ir : 1;
		var winY = ir > vr ? 1 : ir / vr;
		var axis = function(point, win) {
			if(win >= 0.9999) return 50;
			var offset = Math.min(Math.max(point / 100 - win / 2, 0), 1 - win);
			return offset / (1 - win) * 100;
		};
		return axis(f[0], winX).toFixed(2) + '% ' + axis(f[1], winY).toFixed(2) + '%';
	}

	/* ------------------------------------------------------------------ one preview */

	function Preview(el) {
		var self = this;
		this.el = el;
		this.cfg = JSON.parse(el.getAttribute('data-config'));
		if(this.cfg.elements && this.cfg.elements.length) ELEMENTS = this.cfg.elements;
		this.card = el.closest('.SwiperSlideFields');
		this.card.__swPreview = this; // the button of the text editor reaches the background settings through it
		this.id = this.card.getAttribute('data-id');
		this.frameBox = el.querySelector('.SwiperPreview__frame');
		this.iframe = el.querySelector('iframe');

		// Hidden inputs: per-element layouts (data-set) and the older single block position (data-view)
		this.setInputs = {
			desktop: el.querySelector('input[data-set="desktop"]'),
			mobile: el.querySelector('input[data-set="mobile"]')
		};
		this.groupInputs = {
			desktop: el.querySelector('input[data-view="desktop"]'),
			mobile: el.querySelector('input[data-view="mobile"]')
		};
		// Buttons that have no frame in the saved layout yet: they stand at their default position (see defaultBox)
		this.dflt = {};
		this.sets = {
			desktop: parseSet(this.setInputs.desktop.value, false, this.dflt),
			mobile: parseSet(this.setInputs.mobile.value, true, this.dflt)
		};
		// A new button starts at the size "Medium" (desktop 200 %, small screens 125 %)
		Object.keys(this.dflt).forEach(function(name) {
			if(!isBtn(name)) return;
			[['z', '200'], ['zm', '125']].forEach(function(t) {
				var inp = self.buttonValInput(name, t[0]);
				if(inp && inp.value === '') {
					inp.value = t[1];
					if(inp.getAttribute('data-name')) inp.setAttribute('name', inp.getAttribute('data-name'));
				}
			});
		});
		var dform = el.closest ? el.closest('form') : null;
		if(dform) dform.addEventListener('submit', function() { self.commitDefaults(); });
		// Widths per language (languages other than the default): { langId: { desktop: { blk1: w }, mobile: {...} } }
		this.langInput = el.querySelector('input[data-langw]');
		this.langW = {};
		try { this.langW = JSON.parse(this.langInput && this.langInput.value ? this.langInput.value : '{}') || {}; } catch(err) { this.langW = {}; }
		this.langNote = el.querySelector('.SwiperPreview__langw');
		var selfNote = this;
		if(this.langNote) this.langNote.querySelector('.SwiperPreview__langwreset').addEventListener('click', function() {
			delete selfNote.langW[String(selfNote.activeLang())];
			selfNote.saveLangWidths();
			selfNote.render(true);
		});
		this.groups = {
			desktop: parseBox(this.groupInputs.desktop.value),
			mobile: parseBox(this.groupInputs.mobile.value)
		};

		this.scaleInput = el.querySelector('input[data-scale]');
		this.scaleBox = el.querySelector('.SwiperPreview__scales');
		this.scales = parseScales(this.scaleInput ? this.scaleInput.value : '');

		this.sizeInput = el.querySelector('input[data-btnsize]');
		this.sizeRanges = el.querySelectorAll('.SwiperPreview__btnrange'); // one in the settings of every button, they all show the same value
		// The button size has its own value for the desktop and for the mobile view (null = mobile like desktop).
		// this.btnSize is the size of the view that is shown: reading and writing it works on that view only.
		this.sizeInputM = el.querySelector('input[data-btnsizem]');
		this.btnSizeD = this.sizeInput && parseFloat(this.sizeInput.value) ? clamp(parseFloat(this.sizeInput.value), 10, 400) : 100;
		this.btnSizeM = this.sizeInputM && parseFloat(this.sizeInputM.value) ? clamp(parseFloat(this.sizeInputM.value), 10, 400) : null;
		Object.defineProperty(this, 'btnSize', {
			configurable: true,
			get: function() { return this.view === 'mobile' && this.btnSizeM !== null ? this.btnSizeM : this.btnSizeD; },
			set: function(n) { if(this.view === 'mobile') this.btnSizeM = n; else this.btnSizeD = n; }
		});
		this.bgInput = el.querySelector('input[data-bg]');
		this.bgBox = el.querySelector('.SwiperPreview__bgs');
		this.bgs = parseBgs(this.bgInput ? this.bgInput.value : '');
		// Images of the text blocks: files chosen in the form (object URLs) and saved images marked for removal, key "blkN:languageId"
		this.bImgNew = {};
		this.bImgDel = {};
		document.addEventListener('swiper:blockimage', function(e) {
			if(!e.detail || e.detail.id !== self.id) return;
			var k = e.detail.el + ':' + e.detail.lang;
			if(e.detail.url) { self.bImgNew[k] = e.detail.url; delete self.bImgDel[k]; } else delete self.bImgNew[k];
			self.render(true);
		});
		this.card.addEventListener('change', function(e) {
			var cb = e.target;
			if(!cb || !cb.classList || !cb.classList.contains('SwiperBImg__remove')) return;
			var m = /^swiper_img_remove_(.+)_(\d+)_(\d+)$/.exec(cb.name || '');
			if(!m) return;
			var k = 'img' + m[2] + ':' + m[3];
			if(cb.checked) self.bImgDel[k] = true; else delete self.bImgDel[k];
			self.render(true);
		});
		// The button colors belong to every button now (hidden inputs in its row), not to the slide
		if(this.bgs.buttons) { delete this.bgs.buttons; if(this.bgInput) this.bgInput.value = bgsToString(this.bgs); }

		this.mtypeInput = el.querySelector('input[data-mtype]');
		this.mtype = {};
		try { this.mtype = JSON.parse(this.mtypeInput && this.mtypeInput.value || '{}') || {}; } catch(err) { this.mtype = {}; }
		// Locked elements (a convenience of the editor, remembered in this browser): not moved by mouse or keyboard
		this.locked = {};
		try { var lk = JSON.parse(window.localStorage.getItem('swiperLocks') || '{}'); (lk[this.id] || []).forEach(function(n) { this.locked[n] = true; }, this); } catch(err) { /* ignore */ }
		this.zInput = el.querySelector('input[data-zorder]');
		this.zorder = [];
		try { this.zorder = JSON.parse(this.zInput && this.zInput.value || '[]') || []; } catch(err) { this.zorder = []; }
		this.presentNames = [];
		this.layerBox = el.querySelector('.SwiperLayers');
		this.hideInput = el.querySelector('input[data-hide]');
		this.hide = parseHide(this.hideInput ? this.hideInput.value : '');
		this.bgCustom = {}; // elements whose "Custom..." entry is selected (UI state only)

		// The settings of the selected element appear in a panel docked below the preview
		this.selected = '';
		this.panel = null;
		if(this.bgBox && this.frameBox) {
			var panel = document.createElement('div');
			panel.className = 'SwiperPreview__panel';
			panel.hidden = true;
			panel.innerHTML = '<div class="SwiperPreview__panelhead"><span class="SwiperPreview__paneltitle"></span>' +
				'<a href="#" class="SwiperPreview__tocontent" hidden></a>' +
				'<button type="button" class="SwiperPreview__panelclose" aria-label="Close">&times;</button></div>';
			var tl = el.querySelector('.SwiperTlAll'); // the timeline overview comes first, the settings panel below it
			var mainBox = this.frameBox.closest('.SwiperPreview__main') || this.frameBox;
			this.sideAnchor = (tl && tl.parentNode === mainBox.parentNode ? tl : mainBox).nextSibling;
			this.sideParent = mainBox.parentNode;
			var acc = document.createElement('div');
			acc.className = 'SwiperAcc';
			acc.appendChild(this.bgBox);
			panel.appendChild(acc);
			this.acc = acc;
			// Link back to the fields of the element (text block, button, image, icon) further down
			var toContent = panel.querySelector('.SwiperPreview__tocontent');
			toContent.textContent = ((this.cfg.labels || {}).toContent || 'Go to the content of this element') + ' \u2193';
			toContent.title = (this.cfg.labels || {}).toContentTitle || 'Scroll down to the fields with the content of this element';
			toContent.addEventListener('click', function(e) {
				e.preventDefault();
				if(self.selected) self.jumpToInput(self.selected);
			});
			panel.querySelector('.SwiperPreview__panelclose').addEventListener('click', function(e) {
				e.preventDefault();
				self.select('', false, '', true);
				self.setTab('layers');
			});
			// The right column: two tabs, "Layers" (list) and "Settings" (accordion of the selected element)
			var LL = this.cfg.labels || {};
			var side = document.createElement('div');
			side.className = 'SwiperSide';
			side.innerHTML = '<div class="SwiperSide__tabs" role="tablist"><button type="button" role="tab" data-tab="layers"></button><button type="button" role="tab" data-tab="settings"></button></div>' +
				'<div class="SwiperSide__pane" data-pane="layers"></div>' +
				'<div class="SwiperSide__pane" data-pane="settings"><div class="SwiperSide__empty"><p class="SwiperSide__emptytext"></p><p class="SwiperSide__emptyslide"></p><button type="button" class="SwiperSide__slidebtn"></button></div></div>';
			// Tab labels with a small icon (layers = stacked sheets, settings = gear)
			var tabIcon = function(tab, paths, text) {
				var btn = side.querySelector('[data-tab="' + tab + '"]');
				btn.innerHTML = '<svg class="SwiperSide__icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg><span></span>';
				btn.querySelector('span').textContent = text;
			};
			tabIcon('layers', '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/><path d="m3 17.5 9 5 9-5" opacity=".5"/>', LL.tabLayers || 'Layers');
			tabIcon('settings', '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>', LL.tabSettings || 'Settings');
			side.querySelector('.SwiperSide__emptytext').textContent = LL.sideEmpty || 'Select an element in the preview or in the list of layers to see its settings.';
			side.querySelector('.SwiperSide__emptyslide').textContent = LL.sideEmptySlide || 'Or edit the settings of the whole slide, such as overlay and image section:';
			var slideBtn = side.querySelector('.SwiperSide__slidebtn');
			slideBtn.textContent = LL.sideSlideBtn || 'Open slide settings';
			slideBtn.addEventListener('click', function(e) { e.preventDefault(); self.select('slide', true); });
			side.querySelector('[data-pane="settings"]').appendChild(panel);
			if(this.layerBox) side.querySelector('[data-pane="layers"]').appendChild(this.layerBox);
			this.sideParent.insertBefore(side, this.sideAnchor);
			this.side = side;
			side.querySelectorAll('[data-tab]').forEach(function(b) {
				b.addEventListener('click', function(e) { e.preventDefault(); self.setTab(b.getAttribute('data-tab')); });
			});
			this.sideTab = 'layers';
			this.setTab('layers');
			if(this.card) this.card.setAttribute('data-sw-open', '1');
			this.panel = panel;
			panel.setAttribute('data-view', 'desktop');
			this.buildPanelRows();
			this.bindIconLook();
			this.bindRotation();
		}
		// "Go to more settings" in a text block / button card: open the settings of that element next to the preview
		el.addEventListener('swiper:openel', function(e) {
			var nm = e.detail && e.detail.name;
			if(!nm || !self.bgBox || !self.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + nm + '"]')) return;
			self.select(nm, true);
		});
		var slideGear = el.querySelector('.SwiperPreview__slidegear');
		if(slideGear) {
			slideGear.addEventListener('click', function(e) {
				e.preventDefault();
				if(self.panel && !self.panel.hidden && self.selected === 'slide') self.select('');
				else {
					self.select('slide', true);
					self.scrollToPanel();
				}
			});
		}

		this.placeSizes();
		this.initTlEdit();
		this.mobileOriginal = JSON.parse(JSON.stringify(this.cfg.mobile));
		this.undoInit();
		this.widthInit();
		this.helpInit();
		this.txfxInit();
		// The crop frames over the thumbnail moved the focus point
		document.addEventListener('swiper:focus', function(e) {
			if(!e.detail || e.detail.id !== self.id) return;
			var d = e.detail;
			var focus = [d.x, d.y];
			var own = d.mx !== null && d.mx !== undefined && !isNaN(d.mx);
			var sameImage = self.cfg.mobile.img === self.cfg.desktop.img || self.mobileOriginal.img === self.cfg.desktop.img;
			self.cfg.desktop.focus = focus;
			if(sameImage) {
				var mf = own ? [d.mx, d.my] : focus;
				self.cfg.mobile.focus = mf;
				self.mobileOriginal.focus = mf;
			}
			self.key = '';
			self.render(true);
		});
		// Section of the separate mobile image (frame in the form of the slide): left, top, width in percent of the image
		document.addEventListener('swiper:mobilecrop', function(e) {
			var d = e.detail;
			if(!d || d.id !== self.id) return;
			if(d.size) self.cfg.mobile.size = d.size;
			if(d.rect) self.cfg.mobile.rect = d.rect; else delete self.cfg.mobile.rect;
			self.key = '';
			self.render(true);
		});
		document.addEventListener('swiper:mobileimage', function(e) {
			if(e.detail && e.detail.id === self.id) self.setMobileImage(e.detail.url);
		});
		document.addEventListener('swiper:mainimage', function(e) {
			if(e.detail && e.detail.id === self.id) self.setMainImage(e.detail.url);
		});
		// Link "Go to the settings of this element" in the card of a text block / button: desktop view, select the element, scroll to its settings
		document.addEventListener('swiper:topreview', function(e) {
			var d = e.detail || {};
			if(!d.target || !d.name || !self.card || !self.card.contains(d.target)) return;
			var desktop = self.el.querySelector('.SwiperPreview__view[data-view="desktop"]');
			if(self.view !== 'desktop' && desktop) desktop.click();
			self.select(d.name, true, self.isOwnElement(d.name) ? 'pos' : 'look');
			self.scrollToPanel();
		});

		this.view = 'desktop';
		if(this.card) this.card.setAttribute('data-sw-view', 'desktop');
		this.key = '';
		this.dragging = false;
		this.doc = null;
		this.parts = null;

		el.querySelectorAll('.SwiperPreview__view').forEach(function(btn) {
			btn.addEventListener('click', function(e) {
				e.preventDefault();
				// The slide settings (overlay, button style, timeline) close when the user goes back to Desktop / Mobile
				if(self.selected === 'slide') self.select('');
				self.setView(btn.getAttribute('data-view'));
			});
		});
		// Button in the title row of the preview: switches to the other view (mobile <-> desktop)
		this.swapBtn = el.querySelector('.SwiperPreview__swap');
		// The button sits in a row at the top right of the card around the preview picture
		if(this.swapBtn && this.frameBox && this.frameBox.parentNode) {
			this.topRow().appendChild(this.swapBtn);
		}
		this.syncSwap();
		if(this.swapBtn) this.swapBtn.addEventListener('click', function(e) {
			e.preventDefault();
			var other = el.querySelector('.SwiperPreview__view[data-view="' + (self.view === 'mobile' ? 'desktop' : 'mobile') + '"]');
			if(other) other.click();
		});
		var reset = el.querySelector('.SwiperPreview__reset');
		if(reset) {
			reset.addEventListener('click', function(e) {
				e.preventDefault();
				self.reset();
			});
		}

		// Mobile text size sliders
		if(this.scaleBox) {
			this.el.querySelectorAll('.SwiperPreview__scalerange').forEach(function(range) {
				range.addEventListener('input', function() {
					self.scales[range.getAttribute('data-el')] = parseInt(range.value, 10) / 100;
					self.scaleInput.value = scalesToString(self.scales);
					self.syncScaleUi();
					self.render(true);
				});
			});
			var scaleReset = this.scaleBox.querySelector('.SwiperPreview__scalereset');
			if(scaleReset) {
				scaleReset.addEventListener('click', function(e) {
					e.preventDefault();
					self.scales = {};
					self.scaleInput.value = '';
					self.syncScaleUi();
					self.render(true);
				});
			}
			this.syncScaleUi();
		}

		// Button size
		if(this.sizeRanges.length) {
			var setSize = function(n) { self.keepAnchors(function() { applySize(n); }); };
			var applySize = function(n) {
				self.btnSize = n;
				self.syncSizeUi();
				self.render(true);
				(self.btnSyncs || []).forEach(function(f) { f(); }); // the padding sliders show the scaled values
			};
			this.setBtnSize = setSize;
			this.syncSizeUi();
			this.sizeRanges.forEach(function(r) {
				r.addEventListener('input', function() { setSize(parseInt(r.value, 10)); });
			});
			el.querySelectorAll('.SwiperPreview__btnreset:not(.SwiperPreview__btninherit)').forEach(function(b) {
				b.addEventListener('click', function(e) { e.preventDefault(); setSize(100); });
			});
			// Mobile view only: no size of its own any more, the desktop size applies again
			el.querySelectorAll('.SwiperPreview__btninherit').forEach(function(b) {
				b.addEventListener('click', function(e) {
					e.preventDefault();
					self.keepAnchors(function() {
						self.btnSizeM = null;
						self.syncSizeUi();
						self.render(true);
						(self.btnSyncs || []).forEach(function(f) { f(); });
					});
				});
			});
		}

		// Button text colors and text backgrounds: bound in bindStyling() (the controls exist once per button row)

		// Hide on desktop / mobile (toggle buttons in the element rows)
		el.querySelectorAll('.SwiperPreview__hide').forEach(function(btn) {
			btn.addEventListener('click', function(e) {
				e.preventDefault();
				var name = btn.closest('.SwiperPreview__vis').getAttribute('data-el');
				var kind = btn.getAttribute('data-hide');
				var h = self.hide[name] || { desktop: false, mobile: false };
				h[kind] = !h[kind];
				if(h.desktop || h.mobile) self.hide[name] = h; else delete self.hide[name];
				if(self.hideInput) self.hideInput.value = hideToString(self.hide);
				self.syncHideUi();
				self.render(true);
			});
		});
		this.syncHideUi();

		// Styling controls (text backgrounds, button colors): one set per text block and per button row
		this.btnSyncs = [];
		this.bindStyling();
		this.bindQuickPos();
		document.addEventListener('swiper:swapblocks', function(e) {
			if(e.detail && e.detail.card === self.card) self.swapElements(e.detail.a, e.detail.b);
		});
		document.addEventListener('swiper:rowadded', function(e) {
			if(e.detail && e.detail.row && self.card && self.card.contains(e.detail.row)) {
				self.bindStyling();
				self.key = '';
				self.render(true);
			}
		});

		// The editors are created after this script runs: apply the box colors when they are ready
		var hookEditors = function() {
			if(!window.CKEDITOR) return;
			window.CKEDITOR.on('instanceReady', function() { self.applyEditorBg(true); });
			self.applyEditorBg(true);
		};
		hookEditors();
		window.addEventListener('load', function() { hookEditors(); });

		// Alignment grid (checkbox + line color from white to black), remembered per browser
		this.gridCheck = el.querySelector('.SwiperPreview__grid');
		this.gridRange = el.querySelector('.SwiperPreview__gridrange');
		this.gridContrast = el.querySelectorAll('.SwiperPreview__gridcontrast'); // line color and mesh size
		this.gridSize = el.querySelector('.SwiperPreview__gridsize');
		if(this.gridCheck && this.gridRange) {
			try {
				var saved = window.localStorage.getItem('SwiperPreviewGrid');
				if(saved !== null) this.gridRange.value = String(clamp(parseInt(saved, 10) || 0, 0, 100));
			} catch(err) {}
			if(this.gridSize) {
				try {
					var savedSize = window.localStorage.getItem('SwiperPreviewGridSize');
					if(savedSize !== null) this.gridSize.value = String(clamp(parseInt(savedSize, 10) || 4, 1, 10));
				} catch(err) {}
				this.gridSize.addEventListener('input', function() {
					try { window.localStorage.setItem('SwiperPreviewGridSize', self.gridSize.value); } catch(err) {}
					self.applyGrid();
				});
			}
			this.gridCheck.addEventListener('change', function() { self.applyGrid(); });
			this.gridRange.addEventListener('input', function() {
				try { window.localStorage.setItem('SwiperPreviewGrid', self.gridRange.value); } catch(err) {}
				self.applyGrid();
			});
		}

		// Outlines around transparent buttons / text blocks (preview only), on by default, remembered per browser
		this.outlCheck = el.querySelector('.SwiperPreview__outl');
		if(this.outlCheck) {
			try { if(window.localStorage.getItem('SwiperPreviewOutlines') === '0') this.outlCheck.checked = false; } catch(err) {}
			this.outlCheck.addEventListener('change', function() {
				try { window.localStorage.setItem('SwiperPreviewOutlines', self.outlCheck.checked ? '1' : '0'); } catch(err) {}
				self.applyOutlines();
			});
		}

		// The info icon in the bar shows or hides the line about the website CSS
		var infoBtn = this.el.querySelector('.SwiperPreview__infobtn');
		var infoLine = this.el.querySelector('.SwiperPreview__siteinfo');
		var topBar = this.el.querySelector('.SwiperPreview__bar');
		// The line appears directly below the bar of the preview
		if(infoLine && topBar && topBar.parentNode) topBar.parentNode.insertBefore(infoLine, topBar.nextSibling);
		if(infoBtn) infoBtn.addEventListener('click', function() {
			var line = self.el.querySelector('.SwiperPreview__siteinfo');
			if(line) { line.hidden = !line.hidden; infoBtn.classList.toggle('is-active', !line.hidden); }
		});

		this.iframe.addEventListener('load', function() { self.onLoad(); });
		// The stylesheets of the real website are read from its front end first, so the preview looks the same
		siteStyles(this.cfg.siteUrl).then(function(site) {
			self.site = site;
			var info = self.el && self.el.querySelector('.SwiperPreview__siteinfo');
			if(info) {
				var LL = self.cfg.labels || {};
				info.textContent = site.links.length || site.styles.length ?
					(LL.siteCss || 'For the preview, %1$s CSS file(s) and %2$s inline style block(s) were loaded from the website (%3$s).').replace('%1$s', site.links.length).replace('%2$s', site.styles.length).replace('%3$s', site.base || '') :
					(LL.siteCssFail || 'For the preview, the CSS of the website could not be loaded (%s).').replace('%s', site.error || LL.siteCssNone || 'no stylesheets found');
				var ib = self.el.querySelector('.SwiperPreview__infobtn');
				if(ib) ib.setAttribute('title', info.textContent);
			}
			self.iframe.srcdoc = self.buildDocument();
		});

		if(window.ResizeObserver) {
			new ResizeObserver(function() { self.fit(); }).observe(this.frameBox);
		}
		window.addEventListener('resize', function() { self.fit(); });
	}

	// Light I-beam mouse pointer (the system pointer is black and disappears on a dark editor background)
	var LIGHT_IBEAM = "url(\"data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='24' viewBox='0 0 16 24'%3E%3Cpath d='M4 2h8M8 2v20M4 22h8' fill='none' stroke='%23000' stroke-width='4' stroke-linecap='round'/%3E%3Cpath d='M4 2h8M8 2v20M4 22h8' fill='none' stroke='%23fff' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E\") 8 12, text";

	/** Give the text block editors the background color of their box, so the text is easier to read */
	Preview.prototype.applyEditorBg = function(force) {
		var self = this;
		if(!window.CKEDITOR || !this.card) return;
		if(!this.swSmallWatch && window.matchMedia) {
			// Switching between a small and a large screen changes the display of the editors
			this.swSmallWatch = window.matchMedia('(max-width: 767px)');
			var onSmall = function() { self.applyEditorBg(true); };
			if(this.swSmallWatch.addEventListener) this.swSmallWatch.addEventListener('change', onSmall);
			else if(this.swSmallWatch.addListener) this.swSmallWatch.addListener(onSmall);
		}
		if(!force) {
			// Cheap check first: is there an editor that has not been styled yet?
			var pending = false;
			this.card.querySelectorAll('textarea[name^="swiper_blk"]').forEach(function(ta) {
				var ed = window.CKEDITOR.instances[ta.id];
				if(ed && ed.status === 'ready' && ed.document && ed.document.getBody && ed.document.getBody() && ed.swBody !== ed.document.getBody()) pending = true;
			});
			if(!pending) return;
		}
		ELEMENTS.filter(function(name) { return !isBtn(name) && !isImg(name) && !isIco(name); }).map(function(name) {
			return [name, 'swiper_' + name.replace('blk', 'blk')];
		}).forEach(function(pair) {
			var bg = self.bgs[pair[0]];
			// The editor stays neutral (dark text on white) unless the box has a background color of its own
			var color = '', text = '', dark = false, gradient = '', alpha = 1;
			if(bg && bg.c) {
				var r = parseInt(bg.c.slice(1, 3), 16), g = parseInt(bg.c.slice(3, 5), 16), b = parseInt(bg.c.slice(5, 7), 16);
				// The editor shows the opacity of the box too: the color lies over a checkerboard where it is transparent
				alpha = bg.a !== undefined ? clamp(bg.a, 0, 100) / 100 : 1;
				color = alpha < 1 ? 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')' : 'rgb(' + r + ',' + g + ',' + b + ')';
				// Dark box: the text cursor and the mouse pointer must stay visible (the text color itself is not changed)
				var lum = 0.299 * (r * alpha + 255 * (1 - alpha)) + 0.587 * (g * alpha + 255 * (1 - alpha)) + 0.114 * (b * alpha + 255 * (1 - alpha));
				// A gradient: the editor shows it as well (same direction as the box), the cursor follows the mean brightness
				if(bg.g && /^#[0-9a-f]{6}$/i.test(bg.g)) {
					var r2 = parseInt(bg.g.slice(1, 3), 16), g2 = parseInt(bg.g.slice(3, 5), 16), b2 = parseInt(bg.g.slice(5, 7), 16);
					gradient = 'linear-gradient(' + (bg.gd !== undefined ? bg.gd : 0) + 'deg,' + color + ',rgba(' + r2 + ',' + g2 + ',' + b2 + ',' + alpha + '))';
					lum = (lum + (0.299 * (r2 * alpha + 255 * (1 - alpha)) + 0.587 * (g2 * alpha + 255 * (1 - alpha)) + 0.114 * (b2 * alpha + 255 * (1 - alpha)))) / 2;
				}
				dark = lum < 140;
			}
			// Text color that applies on the website when nothing else is set (as the preview shows it): light text gets a dark backdrop
			var tc = self.defaultTextColor(pair[0]);
			var backdrop = '';
			if(tc.light && !color) { backdrop = '#4b5563'; dark = true; }
			self.card.querySelectorAll('textarea[name^="' + pair[1] + '"]').forEach(function(ta) {
				var editor = window.CKEDITOR.instances[ta.id];
				if(!editor) return;
				var apply = function() {
					if(!editor.document || !editor.document.getBody()) return;
					var body = editor.document.getBody();
					editor.swBody = body;
					editor.swFilled = !isEmptyHtml(editor.getData());
					var shown = color || backdrop; // the box color of the preview, else the backdrop for light text
					var checker = 'conic-gradient(#d6d6d6 25%,#fff 0 50%,#d6d6d6 0 75%,#fff 0)';
					if(color && alpha < 1) {
						// Transparent box: the color (or gradient) over a checkerboard
						body.removeStyle('background-color');
						body.setStyle('background-image', (gradient || 'linear-gradient(' + color + ',' + color + ')') + ',' + checker);
						body.setStyle('background-size', 'auto,16px 16px');
					} else {
						if(shown) body.setStyle('background-color', shown);
						else body.removeStyle('background-color');
						if(gradient && color) body.setStyle('background-image', gradient);
						else body.removeStyle('background-image');
						body.removeStyle('background-size');
					}
					// Text without a color of its own looks as on the website (the preview)
					if(tc.light) body.setStyle('color', tc.css); else body.removeStyle('color');
					// Small screens (phone): the text is shown smaller in the editor (all sizes in proportion) and long words wrap
					var small = !!(window.matchMedia && window.matchMedia('(max-width: 767px)').matches);
					var sm = editor.document.$.getElementById('swSmall');
					if(small && !sm) {
						sm = editor.document.$.createElement('style');
						sm.id = 'swSmall';
						sm.textContent = 'body { zoom: 0.65; } body, body * { overflow-wrap: anywhere; word-break: break-word; }';
						editor.document.getHead().$.appendChild(sm);
					} else if(!small && sm) sm.parentNode.removeChild(sm);
					// A form with a round or pointed outline centers the text: the editor shows it that way and the alignment buttons are disabled
					var centered = self.shapeCentered(pair[0]);
					var hd = editor.document.getHead(), st = editor.document.$.getElementById('swShapeCenter');
					if(centered && !st) {
						st = editor.document.$.createElement('style');
						st.id = 'swShapeCenter';
						st.textContent = 'body, body * { text-align: center !important; }';
						hd.$.appendChild(st);
					} else if(!centered && st) st.parentNode.removeChild(st);
					if(editor.container && editor.container.$) editor.container.$.classList.toggle('SwiperShapeCentered', centered);
					if(dark && shown) {
						body.setStyle('caret-color', '#ffffff');
						body.setStyle('cursor', LIGHT_IBEAM);
					} else {
						body.removeStyle('caret-color');
						body.removeStyle('cursor');
					}
				};
				if(!editor.swHooked) {
					editor.swHooked = true;
					editor.on('contentDom', function() { self.applyEditorBgNow(); });
					// The dark backdrop for light text appears with the first text and goes away when the editor is emptied
					editor.on('change', function() {
						if(editor.swFilled !== !isEmptyHtml(editor.getData())) self.applyEditorBgNow();
					});
				}
				if(editor.status !== 'ready') return;
				// Editors that were created hidden (a newly added text block) or re-created by the browser lose the styling:
				// the regular check only touches editors whose document has not been styled yet
				if(!force && editor.document && editor.document.getBody && editor.swBody === editor.document.getBody()) return;
				apply();
			});
		});
	};

	/** Text color a text block has on the website without a color of its own (read from the preview), and whether it is light */
	Preview.prototype.defaultTextColor = function(name) {
		var out = { css: '', light: false };
		try {
			var node = this.parts && this.parts.layer ? this.parts.layer.querySelector('[data-el="' + name + '"]') : null;
			var cs = node ? this.doc.defaultView.getComputedStyle(node) : (this.parts && this.parts.slide ? this.doc.defaultView.getComputedStyle(this.parts.slide) : null);
			var m = cs ? /rgba?\((\d+),\s*(\d+),\s*(\d+)/.exec(cs.color) : null;
			if(m) {
				out.css = 'rgb(' + m[1] + ',' + m[2] + ',' + m[3] + ')';
				out.light = (0.299 * m[1] + 0.587 * m[2] + 0.114 * m[3]) > 170;
			}
		} catch(err) {}
		return out;
	};

	/** Padding (top, px) and corner radius (px) a button has without a background setting */
	Preview.prototype.buttonMetrics = function(box) {
		var fallback = { pad: 10, padx: 10, rad: 0, fs: 16, bdw: 0 };
		if(!this.doc || !this.parts || !this.parts.slide) return fallback;
		var wrap = this.doc.createElement('div');
		wrap.className = 'swiper-slide__content swiper-slide__content--free';
		wrap.style.cssText = 'visibility:hidden;pointer-events:none';
		var a = null;
		// The defaults of the real button (its classes, e.g. of the framework): a copy of the button without its own settings
		var real = box ? this.buttonNodeOf(box) : null;
		if(real) {
			a = real.cloneNode(false);
			a.removeAttribute('style');
			a.textContent = 'x';
		} else {
			a = this.doc.createElement('a');
			a.className = 'swiper-slide__button';
			a.textContent = 'x';
		}
		wrap.appendChild(a);
		this.parts.slide.appendChild(wrap);
		var out = fallback;
		try {
			var cs = this.doc.defaultView.getComputedStyle(a);
			out = { pad: Math.round(parseFloat(cs.paddingTop)) || 0, padx: Math.round(parseFloat(cs.paddingLeft)) || 0, bdw: Math.round(parseFloat(cs.borderTopWidth)) || 0, rad: Math.round(parseFloat(cs.borderTopLeftRadius)) || 0, fs: Math.round(parseFloat(cs.fontSize)) || 16, fg: cs.color, bg: cs.backgroundColor };
		} catch(err) {}
		this.parts.slide.removeChild(wrap);
		return out;
	};

	/** The hidden value field (data-k) of the styling of button NAME (btn1 ...); the styling box may be in the settings panel */
	Preview.prototype.buttonValInput = function(name, key) {
		var m = /^btn(\d+)$/.exec(name || '');
		if(!m || !this.card) return null;
		var row = this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row')[parseInt(m[1], 10) - 1];
		if(!row) return null;
		var sel = '.SwiperStyling__val[data-k="' + key + '"]';
		var el = row.querySelector(sel);
		var moved = this.movedStyling || [];
		for(var i = 0; !el && i < moved.length; i++) {
			if(moved[i].box && moved[i].parent && row.contains(moved[i].parent)) el = moved[i].box.querySelector(sel);
		}
		return el;
	};

	/** Show the mobile zoom of the buttons in their sliders */
	Preview.prototype.syncButtonZoom = function() {
		var self = this;
		if(!this.bgBox) return;
		this.bgBox.querySelectorAll('.SwiperMobGroup--zoom .SwiperPreview__bmzoom').forEach(function(range) {
			var g = range.closest('.SwiperMobGroup--zoom');
			var input = self.buttonValInput(g ? g.getAttribute('data-el') : '', 'zm');
			var v = input ? parseInt(input.value, 10) || 100 : 100;
			range.value = String(zoomToPos(v, 'btn'));
			var out = range.parentNode.querySelector('output');
			if(out) out.textContent = v + '%';
		});
	};

	/** The button of the preview that belongs to a styling box of a button row (the box may be in the settings panel) */
	Preview.prototype.buttonNodeOf = function(box) {
		var row = box.closest ? box.closest('.SwiperButtons__row') : null;
		if(!row) {
			var mv = (this.movedStyling || []).filter(function(m) { return m.box === box; })[0];
			row = mv && mv.parent && mv.parent.closest ? mv.parent.closest('.SwiperButtons__row') : null;
		}
		if(!row || !this.card || !this.parts || !this.parts.layer) return null;
		var idx = Array.prototype.indexOf.call(this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row'), row);
		if(idx < 0) return null;
		return this.parts.layer.querySelector('[data-el="btn' + (idx + 1) + '"] .swiper-slide__button');
	};

	/**
	 * Replaces the look of a font select by a button with a list: every name is written in its own font.
	 * The select stays in the page (hidden) and keeps the value; choosing an entry fires its change event.
	 */
	Preview.prototype.fontPicker = function(sel) {
		// The select itself stays visible (so it looks exactly like the other selects, with the font as its label);
		// only its list is replaced by our own, in which every name is written in its own font.
		var btn = sel;
		var list = document.createElement('ul');
		list.className = 'SwiperFontPick__list';
		list.setAttribute('role', 'listbox');
		list.hidden = true;
		var built = -1, active = -1;

		function items() { return list.querySelectorAll('li'); }
		function build() {
			if(built === sel.options.length) return;
			built = sel.options.length;
			list.innerHTML = '';
			Array.prototype.forEach.call(sel.options, function(o) {
				var li = document.createElement('li');
				li.setAttribute('role', 'option');
				li.setAttribute('data-value', o.value);
				li.textContent = o.textContent;
				if(o.value) li.style.setProperty('font-family', o.value, 'important');
				list.appendChild(li);
			});
		}
		function mark() {
			var i = 0;
			items().forEach(function(li, n) {
				var on = li.getAttribute('data-value') === sel.value;
				li.classList.toggle('is-selected', on);
				li.setAttribute('aria-selected', on ? 'true' : 'false');
				if(on) i = n;
			});
			return i;
		}
		function highlight(n, noScroll) {
			var all = items();
			if(!all.length) return;
			active = Math.max(0, Math.min(all.length - 1, n));
			all.forEach(function(li, i) { li.classList.toggle('is-active', i === active); });
			if(!noScroll) all[active].scrollIntoView({ block: 'nearest' });
		}
		// The list is placed relative to the window (position: fixed), so nothing below or beside it can cover it
		function place() {
			var r = btn.getBoundingClientRect();
			var below = window.innerHeight - r.bottom - 12, above = r.top - 12;
			var up = below < 180 && above > below;
			list.style.left = r.left + 'px';
			list.style.width = r.width + 'px';
			list.style.maxHeight = Math.max(120, Math.min(280, up ? above : below)) + 'px';
			if(up) { list.style.top = 'auto'; list.style.bottom = (window.innerHeight - r.top + 4) + 'px'; }
			else { list.style.bottom = 'auto'; list.style.top = (r.bottom + 4) + 'px'; }
		}
		function open() {
			build();
			// The list lives directly in <body>: opacity or stacking of the areas around the select cannot touch it
			if(list.parentNode !== document.body) document.body.appendChild(list);
			list.hidden = false;
			place();
			btn.setAttribute('aria-expanded', 'true');
			highlight(mark());
		}
		function close() {
			list.hidden = true;
			btn.setAttribute('aria-expanded', 'false');
		}
		function choose(value) {
			close();
			if(sel.value !== value) {
				sel.value = value;
				sel.dispatchEvent(new Event('change', { bubbles: true }));
			}
			btn.focus();
		}
		// No native list: mouse and keys open ours
		btn.addEventListener('mousedown', function(e) {
			if(e.button !== 0) return;
			e.preventDefault();
			btn.focus();
			if(list.hidden) open(); else close();
		});
		list.addEventListener('mousedown', function(e) { e.preventDefault(); });
		// The entry under the mouse is the active one (the arrow keys continue from there)
		list.addEventListener('mouseover', function(e) {
			var li = e.target.closest ? e.target.closest('li') : null;
			if(li) highlight(Array.prototype.indexOf.call(items(), li), true);
		});
		list.addEventListener('click', function(e) {
			var li = e.target.closest('li');
			if(li) { e.preventDefault(); e.stopPropagation(); choose(li.getAttribute('data-value')); }
		});
		btn.addEventListener('keydown', function(e) {
			if(e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				if(list.hidden) open(); else highlight(active + (e.key === 'ArrowDown' ? 1 : -1));
			} else if((e.key === 'Enter' || e.key === ' ') && list.hidden) {
				e.preventDefault();
				open();
			} else if(e.key === 'Enter' && !list.hidden) {
				e.preventDefault();
				var all = items();
				if(all[active]) choose(all[active].getAttribute('data-value'));
			} else if(e.key === 'Escape' && !list.hidden) {
				e.preventDefault();
				e.stopPropagation();
				close();
			} else if(e.key === 'Tab' && !list.hidden) {
				close();
			}
		});
		document.addEventListener('click', function(e) { if(!list.hidden && e.target !== btn && !list.contains(e.target)) close(); });
		window.addEventListener('resize', function() { if(!list.hidden) place(); });
		window.addEventListener('scroll', function(e) { if(!list.hidden && !list.contains(e.target)) close(); }, true);

		return {
			sync: function() {
				build();
				mark();
			}
		};
	};

	/**
	 * Weights the font of the preview does not really have: returns {weight: weight it looks like}, e.g. {600: 700}.
	 * Measured with the real font of the preview (a weight that is missing is shown with the nearest one, same text width).
	 */
	Preview.prototype.sameWeights = function(family) {
		var res = {};
		if(!this.doc || !this.parts || !this.parts.slide) return res;
		var wrap = this.doc.createElement('div');
		wrap.className = 'swiper-slide__content swiper-slide__content--free';
		wrap.style.cssText = 'visibility:hidden;pointer-events:none;position:absolute;left:0;top:0';
		var a = this.doc.createElement('a');
		a.className = 'swiper-slide__button';
		a.style.cssText = 'white-space:nowrap;letter-spacing:0;text-transform:none;' + (family && /^[A-Za-z0-9 ,'_\-]+$/.test(family) ? 'font-family:' + family + ';' : '');
		a.textContent = 'Hamburgefonstiv WWW mmm';
		wrap.appendChild(a);
		this.parts.slide.appendChild(wrap);
		try {
			var seen = {}, names = { 400: '', 500: '', 600: '', 700: '', 800: '' };
			[400, 500, 600, 700, 800].forEach(function(w) {
				a.style.fontWeight = String(w);
				var key = Math.round(a.getBoundingClientRect().width * 10);
				if(seen[key]) res[w] = seen[key]; else seen[key] = String(w);
			});
		} catch(err) {}
		this.parts.slide.removeChild(wrap);
		return res;
	};

	/** The text color of an element as the website shows it (from the preview's real CSS), or '' */
	Preview.prototype.frontendColor = function(name) {
		if(!this.doc || !this.parts || !this.parts.slide) return '';
		var el = this.doc.createElement('div');
		el.className = 'swiper-slide__block';
		el.textContent = 'x';
		// Same nesting as on the website (the color usually comes from .swiper-slide__content)
		var wrap = this.doc.createElement('div');
		wrap.className = 'swiper-slide__content swiper-slide__content--free';
		wrap.style.cssText = 'visibility:hidden;pointer-events:none';
		wrap.appendChild(el);
		this.parts.slide.appendChild(wrap);
		var color = '';
		try { color = this.doc.defaultView.getComputedStyle(el).color; } catch(err) { color = ''; }
		this.parts.slide.removeChild(wrap);
		return color;
	};

	Preview.prototype.applyEditorBgNow = function() { this.applyEditorBg(true); };

	/** Eye with a stroke: mark of an element that is hidden in the current view */
	var EYE_OFF = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="sw-eyeoff"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>';

	/** Tooltip text for an element hidden in the current view ('' when it is visible) */
	Preview.prototype.hiddenTip = function(name) {
		var h = this.hide[name], L = this.cfg.labels || {};
		if(!h || !h[this.view]) return '';
		if(h.desktop && h.mobile) return L.hiddenDM || 'Hidden on desktop and on mobile';
		return h.desktop ? (L.hiddenD || 'Hidden on desktop') : (L.hiddenM || 'Hidden on mobile');
	};

	/** Pressed state of the "hide on" toggles */
	Preview.prototype.syncHideUi = function() {
		var self = this;
		this.syncViewHidden();
		if(this.parts && this.parts.layer) this.markSelected();
		if(this.syncLayerGroups) this.syncLayerGroups();
		this.el.querySelectorAll('.SwiperPreview__vis[data-el]').forEach(function(row) {
			var h = self.hide[row.getAttribute('data-el')] || {};
			row.querySelectorAll('.SwiperPreview__hide').forEach(function(btn) {
				btn.setAttribute('aria-pressed', h[btn.getAttribute('data-hide')] ? 'true' : 'false');
			});
		});
	};

	/**
	 * Bind the "Styling" controls that are not yet bound: the background of every text block (one set per language)
	 * and of the buttons, and the button text colors (one set per button row). All sets of a value show the same state.
	 */
	Preview.prototype.bindStyling = function() {
		var self = this;
		if(!this.btnSyncs) this.btnSyncs = [];
		// Buttons: every button row has its own colors, opacity, padding and radius (hidden inputs of the row)
		(this.card || this.el).querySelectorAll('.SwiperStyling--buttons').forEach(function(box) {
			if(box.__bound) return;
			box.__bound = true;
			self.bindButtonStyling(box);
		});

		// Text blocks: background, shape, border and shadow of the box (one set per language, all show the same state)
		this.bgControls().forEach(function(row) {
			if(row.__bound) return;
			row.__bound = true;
			var name = row.getAttribute('data-el');
			var select = row.querySelector('.SwiperPreview__bgcolor:not(.SwiperPreview__bxsel)');
			var custom = row.querySelector('.SwiperPreview__bgcustom:not(.SwiperPreview__bxcustom)');
			if(select && custom) self.buildSwatches(select, custom); // text blocks have no color controls here: the editor button sets the color
			function entry() { return self.bgs[name] || (self.bgs[name] = { a: 100 }); }
			function commit() {
				var b = self.bgs[name];
				if(b && !hasBox(b) && Object.keys(b).every(function(k) { return k === 'a'; })) delete self.bgs[name]; // nothing left but the default opacity
				self.bgInput.value = bgsToString(self.bgs);
				self.syncBgUi();
				self.render(true);
				self.scheduleNormalize();
			}
			if(select && custom) {
				select.addEventListener('change', function() {
					self.bgCustom[name] = select.value === 'custom';
					if(select.value === '') {
						if(self.bgs[name]) { delete self.bgs[name].c; delete self.bgs[name].sp; }
					} else {
						entry().c = select.value === 'custom' ? normalizeColor(custom.value) : select.value;
					}
					commit();
				});
				custom.addEventListener('input', function() {
					entry().c = normalizeColor(custom.value);
					commit();
				});
			}
			[['a', '.SwiperPreview__bga'], ['p', '.SwiperPreview__bgp'], ['px', '.SwiperPreview__bgpx'], ['r', '.SwiperPreview__bgr'], ['sa', '.SwiperPreview__bxsa'], ['sx', '.SwiperPreview__bxshx'], ['sy', '.SwiperPreview__bxshy'], ['sb', '.SwiperPreview__bxshb'], ['gd', '.SwiperPreview__bxgd'], ['rot', '.SwiperPreview__bxrot'], ['z', '.SwiperPreview__bxz']].forEach(function(pair) {
				var range = row.querySelector(pair[1]);
				if(!range) return;
				range.addEventListener('input', function(e) {
					var v = parseInt(e.target.value, 10);
					if(pair[0] === 'p' || pair[0] === 'px') v = Math.round(parseFloat(e.target.value) * 16); // the padding sliders show em, it is stored in px
					if(pair[0] === 'z') v = posToZoom(v, name); // the slider is logarithmic, the middle is 100 %
					if(pair[0] === 'z' && self.view === 'mobile') {
						// Small view: its own zoom (independent of the desktop one); 100 % = no own value
						if(v === 100) delete entry().zm; else entry().zm = v;
					} else if(pair[0] === 'z' && v === 100) {
						delete entry().z; // 100 % = no zoom
					} else entry()[pair[0]] = v;
					commit();
				});
				// Slider let go: fit the frame to the text once more, at once
				range.addEventListener('change', function() {
					if(self.normTimer) { clearTimeout(self.normTimer); self.normTimer = 0; }
					self.normalizeBoxed(self.view);
				});
			});
			// "Reset" of the background area
			row.querySelectorAll('.SwiperStyling__groupreset').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var b = self.bgs[name];
					if(!b) return;
					(btn.getAttribute('data-keys') || '').split(',').forEach(function(k) {
						if(k === 'z' && self.view === 'mobile') delete b.zm; // each view has its own zoom
						else if(k === 'a') b.a = 100; else if(k) delete b[k];
						if(k) self.bgCustom[name + ':' + k] = false;
					});
					if(btn.getAttribute('data-icon')) { delete b.i; delete b.ip; self.bgCustom[name + ':ic'] = false; }
					self.bgCustom[name] = false;
					self.bgCustom[name + ':g'] = false;
					commit();
				});
			});
			// Form of a text block (star, heart, speech bubble ...): needs a background color, white when there is none yet
			row.querySelectorAll('.SwiperShapePick__btn').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var val = btn.getAttribute('data-sp') || '';
					if(val) {
						var e = entry();
						e.sp = val;
						if(!e.c) e.c = '#ffffff';
					} else if(self.bgs[name]) delete self.bgs[name].sp;
					commit();
				});
			});
			var bw = row.querySelector('.SwiperPreview__bxw');
			if(bw) bw.addEventListener('input', function(e) {
				var v = parseInt(e.target.value, 10) || 0;
				if(v > 0) entry().bw = v;
				else if(self.bgs[name]) { delete self.bgs[name].bw; delete self.bgs[name].bc; delete self.bgs[name].bs; }
				commit();
			});
			var bs = row.querySelector('.SwiperPreview__bxbs');
			if(bs) bs.addEventListener('change', function() {
				if(bs.value) entry().bs = bs.value;
				else if(self.bgs[name]) delete self.bgs[name].bs;
				commit();
			});
			var sh = row.querySelector('.SwiperPreview__bxsh');
			if(sh) sh.addEventListener('change', function() {
				if(sh.value) { entry().sh = sh.value; delete entry().sx; delete entry().sy; delete entry().sb; } // the preset brings its own offset and blur
				else if(self.bgs[name]) { delete self.bgs[name].sh; delete self.bgs[name].sa; delete self.bgs[name].sc; delete self.bgs[name].sx; delete self.bgs[name].sy; delete self.bgs[name].sb; }
				commit();
			});
			// Image of the block: position, width and spacing (the file itself is uploaded with the form)
			var mpSel = row.querySelector('.SwiperPreview__bxmp');
			if(mpSel) mpSel.addEventListener('change', function() {
				if(mpSel.value) entry().mp = mpSel.value; else if(self.bgs[name]) delete self.bgs[name].mp;
				commit();
			});
			[['mw', '.SwiperPreview__bxmw'], ['mg', '.SwiperPreview__bxmg']].forEach(function(pair) {
				var range = row.querySelector(pair[1]);
				if(!range) return;
				range.addEventListener('input', function(e) {
					entry()[pair[0]] = parseInt(e.target.value, 10);
					commit();
				});
			});
			// Text shadow: a preset (its own values are dropped) and fine adjustment
			var tsSel = row.querySelector('.SwiperPreview__bxts');
			if(tsSel) tsSel.addEventListener('change', function() {
				if(tsSel.value) {
					var e = entry();
					e.ts = tsSel.value;
					['tsx', 'tsy', 'tsb', 'tsa'].forEach(function(k) { delete e[k]; });
				} else if(self.bgs[name]) ['ts', 'tsx', 'tsy', 'tsb', 'tsa', 'tsc'].forEach(function(k) { delete self.bgs[name][k]; });
				commit();
			});
			[['tsx', '.SwiperPreview__bxtsx'], ['tsy', '.SwiperPreview__bxtsy'], ['tsb', '.SwiperPreview__bxtsb'], ['tsa', '.SwiperPreview__bxtsa']].forEach(function(pair) {
				var range = row.querySelector(pair[1]);
				if(!range) return;
				range.addEventListener('input', function(e) {
					var en = entry();
					if(!en.ts) en.ts = 'soft'; // moving a slider without a preset starts with the soft shadow
					en[pair[0]] = parseInt(e.target.value, 10);
					commit();
				});
			});
			// Icon above / before the text (the chooser itself is in InputfieldSwiperSlider.js and fires "change")
			var iconVal = row.querySelector('.SwiperIcon__value');
			if(iconVal) iconVal.addEventListener('change', function() {
				if(iconVal.value) entry().i = iconVal.value;
				else if(self.bgs[name]) ['i', 'ip', 'isz', 'ig', 'iw', 'ic'].forEach(function(k) { delete self.bgs[name][k]; });
				commit();
			});
			var ipSel = row.querySelector('.SwiperPreview__bxip');
			if(ipSel) ipSel.addEventListener('change', function() {
				if(ipSel.value) entry().ip = ipSel.value; else if(self.bgs[name]) delete self.bgs[name].ip;
				commit();
			});
			[['isz', '.SwiperPreview__bxisz'], ['ig', '.SwiperPreview__bxig'], ['iw', '.SwiperPreview__bxiw']].forEach(function(pair) {
				var range = row.querySelector(pair[1]);
				if(!range) return;
				range.addEventListener('input', function(e) {
					entry()[pair[0]] = parseInt(e.target.value, 10);
					commit();
				});
			});
			// Border color, shadow color and icon color
			row.querySelectorAll('.SwiperPreview__bxrow').forEach(function(box) {
				var key = box.getAttribute('data-key');
				var sel = box.querySelector('select'), cus = box.querySelector('input[type=color]');
				self.buildSwatches(sel, cus);
				sel.addEventListener('change', function() {
					self.bgCustom[name + ':' + key] = sel.value === 'custom';
					if(sel.value === '') { if(self.bgs[name]) delete self.bgs[name][key]; }
					else entry()[key] = sel.value === 'custom' ? normalizeColor(cus.value) : sel.value;
					commit();
				});
				cus.addEventListener('input', function() { entry()[key] = normalizeColor(cus.value); commit(); });
			});
		});
		this.syncBgUi();
	};

	/** Bind the "Styling" section of one button row to its hidden inputs */
	Preview.prototype.bindButtonStyling = function(box) {
		var self = this;
		var vals = {};
		box.querySelectorAll('.SwiperStyling__val').forEach(function(i) { vals[i.getAttribute('data-k')] = i; });
		var get = function(k) { return vals[k] ? vals[k].value : ''; };
		var put = function(k, v) {
			var input = vals[k];
			if(!input) return;
			input.value = v === undefined || v === null ? '' : String(v);
			// Empty values are not submitted (see max_input_vars)
			if(input.value !== '') input.setAttribute('name', input.getAttribute('data-name'));
			else input.removeAttribute('name');
		};
		var changed = function() { self.btnSyncs.forEach(function(f) { f(); }); self.updateSwatches(); self.render(true); };
		// Scale of the button: the size of the slide times the zoom of this button (padding and radius appear scaled by it)
		// Name of the button this styling belongs to (btn1 ...): the position of its row in the list
		var btnName = function() {
			var row = box.closest ? box.closest('.SwiperButtons__row') : null;
			var rows = self.card ? Array.prototype.slice.call(self.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row')) : [];
			var i = row ? rows.indexOf(row) : -1;
			return i < 0 ? '' : 'btn' + (i + 1);
		};
		var btnK = function() { return (self.btnSize || 100) / 100 * ((parseInt(get('z'), 10) || 100) / 100); };

		// Plain color rows (text, text on hover, background on hover)
		box.querySelectorAll('.SwiperPreview__btntext').forEach(function(row) {
			var key = row.getAttribute('data-key');
			var sel = row.querySelector('select'), cus = row.querySelector('input[type=color]');
			if(!vals[key]) return;
			self.buildSwatches(sel, cus);
			// "None" means the CSS decides: its swatch shows that color
			if(key === 'fg') sel.__dflt = function() { return self.buttonMetrics(box).fg; };
			var custom = false;
			var sync = function() {
				var c = normalizeColor(get(key));
				if(!c) { sel.value = ''; cus.hidden = true; return; }
				var inPal = !custom && Array.prototype.some.call(sel.options, function(o) { return o.value === c; });
				sel.value = inPal ? c : 'custom';
				cus.hidden = inPal;
				if(!inPal) { cus.value = c; custom = true; }
			};
			sel.addEventListener('change', function() {
				custom = sel.value === 'custom';
				put(key, sel.value === '' ? '' : (sel.value === 'custom' ? normalizeColor(cus.value) : sel.value));
				changed();
			});
			cus.addEventListener('input', function() { put(key, normalizeColor(cus.value)); changed(); });
			self.btnSyncs.push(sync);
			sync();
		});

		// Font family of the button text
		var ffSel = box.querySelector('.SwiperPreview__ffsel');
		if(ffSel && vals.ff) {
			var syncFf = function() {
				var v = get('ff');
				// A saved family that is no longer in the list stays selectable
				if(v && !Array.prototype.some.call(ffSel.options, function(o) { return o.value === v; })) {
					var o = document.createElement('option');
					o.value = v; o.textContent = v;
					ffSel.appendChild(o);
				}
				ffSel.value = v;
				// Every name in its own font (the admin theme may override the font of the options, so !important)
				Array.prototype.forEach.call(ffSel.options, function(o) { if(o.value) o.style.setProperty('font-family', o.value, 'important'); });
				if(v) ffSel.style.setProperty('font-family', v, 'important'); else ffSel.style.removeProperty('font-family');
				if(pick) pick.sync();
			};
			// The browser's own list ignores the font of its options: a list of our own shows every name in its font
			var pick = self.fontPicker(ffSel);
			ffSel.addEventListener('change', function() { put('ff', ffSel.value); changed(); });
			self.btnSyncs.push(syncFf);
			syncFf();
		}

		// Font size of the button text
		var fsRange = box.querySelector('.SwiperPreview__fsr');
		var fsReset = box.querySelector('.SwiperPreview__fsreset');
		if(fsRange && vals.fs) {
			var syncFs = function() {
				var v = get('fs');
				var n = v === '' ? self.buttonMetrics(box).fs : parseInt(v, 10);
				fsRange.value = n;
				fsRange.parentNode.querySelector('output').textContent = n + 'px' + (v === '' ? '' : '');
				fsRange.parentNode.classList.toggle('is-default', v === '');
				if(fsReset) fsReset.hidden = v === '';
			};
			fsRange.addEventListener('input', function(e) { put('fs', parseInt(e.target.value, 10)); changed(); });
			if(fsReset) fsReset.addEventListener('click', function() { put('fs', ''); changed(); });
			self.btnSyncs.push(syncFs);
			syncFs();
		}

		// "Reset" of an area: clears its values (and the icon in the icon area)
		box.querySelectorAll('.SwiperStyling__groupreset').forEach(function(btn) {
			btn.addEventListener('click', function() {
				(btn.getAttribute('data-keys') || '').split(',').forEach(function(k) { if(k) put(k, ''); });
				if((btn.getAttribute('data-keys') || '').split(',').indexOf('bgP') >= 0) {
					// Shape: the module default padding (0.6em above and below, 1.2em left and right of the text), whatever the framework sets
					var m = self.buttonMetrics(box);
					put('bgP', '0.6em');
					put('bgPX', '1.2em');
				}
				if(btn.getAttribute('data-icon')) {
					var clear = box.querySelector('.SwiperIcon__clear');
					if(clear && !clear.hidden) clear.click();
				}
				changed();
			});
		});

		// Icon spacing in em (the default is the 0.5em of the CSS)
		var igRange = box.querySelector('.SwiperPreview__ig');
		if(igRange && vals.ig) {
			var syncIg = function() {
				var n = igEm(get('ig'));
				igRange.value = n;
				igRange.parentNode.querySelector('output').textContent = n + 'em';
			};
			igRange.addEventListener('input', function() { put('ig', (Math.round(parseFloat(igRange.value) * 100) / 100) + 'em'); changed(); });
			self.btnSyncs.push(syncIg);
			syncIg();
		}

		// Zoom of the whole button (logarithmic slider, the middle is 100 %); the small view has its own value (zm) in the mobile settings
		var btnZ = box.querySelector('.SwiperPreview__btnz');
		var btnZp = box.querySelector('.SwiperPreview__btnzp');
		if(btnZ && vals.z) {
			var syncZ = function() {
				var zv = parseInt(get('z'), 10) || 100;
				btnZ.value = String(zoomToPos(zv, 'btn'));
				var zo = btnZ.parentNode.querySelector('output');
				if(zo) zo.textContent = zv + '%';
				// The preset that matches the zoom is selected, otherwise "Custom"
				if(btnZp) btnZp.value = Array.prototype.some.call(btnZp.options, function(o) { return o.value !== '' && parseInt(o.value, 10) === zv; }) ? String(zv) : '';
			};
			// Preset: sets the zoom; the zoom on small screens follows (about 78 % of it)
			if(btnZp) btnZp.addEventListener('change', function() {
				var zv = parseInt(btnZp.value, 10);
				if(!zv) { syncZ(); return; }
				var zmv = BTN_MOBILE_ZOOM[zv] || zv;
				self.keepEdges(btnName(), function() {
					put('z', zv === 100 ? '' : zv);
					put('zm', zmv === 100 ? '' : zmv);
					self.syncButtonZoom();
					changed();
				});
			});
			btnZ.addEventListener('input', function() {
				var zv = posToZoom(parseInt(btnZ.value, 10) || 0, 'btn');
				self.keepEdges(btnName(), function() {
					put('z', zv === 100 ? '' : zv);
					changed();
				});
			});
			self.btnSyncs.push(syncZ);
			syncZ();
		}

		// Font weight, upper case, letter spacing, border width and shadow
		var fwBtns = box.querySelectorAll('.SwiperPreview__fwbtns button');
		if(fwBtns.length && vals.fw) {
			var syncFw = function() {
				var same = self.sameWeights(get('ff'));
				fwBtns.forEach(function(b) {
					var w = b.getAttribute('data-w');
					var on = w === get('fw');
					b.classList.toggle('is-active', on);
					b.setAttribute('aria-pressed', on ? 'true' : 'false');
					// A weight the font does not have looks like another one: mark it
					var twin = w && same[w] ? same[w] : '';
					b.classList.toggle('is-same', !!twin);
					b.setAttribute('aria-disabled', twin ? 'true' : 'false');
					if(!b.hasAttribute('data-tip0')) b.setAttribute('data-tip0', b.getAttribute('data-tip'));
					b.setAttribute('data-tip', b.getAttribute('data-tip0') + (twin ? ' = ' + twin : ''));
				});
			};
			fwBtns.forEach(function(b) {
				b.addEventListener('click', function() {
					// A weight the font does not have cannot be chosen (the saved one stays until another is clicked)
					if(b.classList.contains('is-same')) return;
					put('fw', b.getAttribute('data-w'));
					changed();
				});
			});
			self.btnSyncs.push(syncFw);
			syncFw();
		}
		var ttChk = box.querySelector('.SwiperPreview__ttchk');
		if(ttChk && vals.tt) {
			ttChk.addEventListener('change', function() { put('tt', ttChk.checked ? 'uppercase' : ''); changed(); });
			self.btnSyncs.push(function() { ttChk.checked = get('tt') === 'uppercase'; });
			ttChk.checked = get('tt') === 'uppercase';
		}
		var bdsSel = box.querySelector('.SwiperPreview__bdssel');
		if(bdsSel && vals.bdS) {
			bdsSel.addEventListener('change', function() { put('bdS', bdsSel.value); changed(); });
			self.btnSyncs.push(function() { bdsSel.value = get('bdS'); });
			bdsSel.value = get('bdS');
		}
		// Icon shadow: preset (drops the own values) and sliders (moving one without a preset starts with the soft shadow)
		var icsSel = box.querySelector('.SwiperPreview__icssel');
		if(icsSel && vals.ics) {
			icsSel.addEventListener('change', function() {
				put('ics', icsSel.value);
				['icsx', 'icsy', 'icsb', 'icsa'].forEach(function(k) { put(k, ''); });
				if(!icsSel.value) put('icsC', '');
				changed();
			});
			self.btnSyncs.push(function() { icsSel.value = get('ics'); });
			icsSel.value = get('ics');
		}
		var icsDef = function(key) { return (TS_DEFAULTS[get('ics')] || TS_DEFAULTS.soft)[key]; };
		[['icsx', '.SwiperPreview__icsx', 'x', 'px'], ['icsy', '.SwiperPreview__icsy', 'y', 'px'], ['icsb', '.SwiperPreview__icsb', 'b', 'px'], ['icsa', '.SwiperPreview__icsa', 'a', '%']].forEach(function(t) {
			var range = box.querySelector(t[1]);
			if(!range || !vals[t[0]]) return;
			var sync = function() {
				var v = get(t[0]);
				var n = v === '' ? icsDef(t[2]) : parseInt(v, 10);
				range.value = n;
				range.parentNode.querySelector('output').textContent = n + t[3];
			};
			range.addEventListener('input', function(e) {
				if(!get('ics')) put('ics', 'soft');
				put(t[0], parseInt(e.target.value, 10));
				changed();
			});
			self.btnSyncs.push(sync);
			sync();
		});
		var iaSel = box.querySelector('.SwiperPreview__iasel');
		if(iaSel && vals.ia) {
			iaSel.addEventListener('change', function() { put('ia', iaSel.value); if(!iaSel.value) put('iaD', ''); changed(); });
			self.btnSyncs.push(function() { iaSel.value = get('ia'); });
			iaSel.value = get('ia');
		}
		var shSel = box.querySelector('.SwiperPreview__shsel');
		if(shSel && vals.sh) {
			shSel.addEventListener('change', function() { put('sh', shSel.value); put('shX', ''); put('shY', ''); put('shB', ''); if(!shSel.value) put('shA', ''); changed(); }); // the preset brings its own offset and blur
			self.btnSyncs.push(function() { shSel.value = get('sh'); });
			shSel.value = get('sh');
		}
		// Text shadow: preset (drops the own values) and sliders (moving one without a preset starts with the soft shadow)
		var tsSelB = box.querySelector('.SwiperPreview__tssel');
		if(tsSelB && vals.ts) {
			tsSelB.addEventListener('change', function() {
				put('ts', tsSelB.value);
				['tsx', 'tsy', 'tsb', 'tsa'].forEach(function(k) { put(k, ''); });
				if(!tsSelB.value) put('tsC', '');
				changed();
			});
			self.btnSyncs.push(function() { tsSelB.value = get('ts'); });
			tsSelB.value = get('ts');
		}
		// Without a text shadow the sliders and the shadow color are hidden
		var tsHide = function() {
			var on = !!get('ts');
			['.SwiperPreview__tsx', '.SwiperPreview__tsy', '.SwiperPreview__tsb', '.SwiperPreview__tsa'].forEach(function(q) {
				var r = box.querySelector(q), l = r && r.closest('label');
				if(l) l.style.display = on ? '' : 'none';
			});
			var cr = box.querySelector('.SwiperPreview__btntext[data-key="tsC"]');
			if(cr) cr.style.display = on ? '' : 'none';
		};
		if(tsSelB && vals.ts) { self.btnSyncs.push(tsHide); tsHide(); }
		var tsDefB = function(key) { return (TS_DEFAULTS[get('ts')] || TS_DEFAULTS.soft)[key]; };
		[['tsx', '.SwiperPreview__tsx', 'x', 'px'], ['tsy', '.SwiperPreview__tsy', 'y', 'px'], ['tsb', '.SwiperPreview__tsb', 'b', 'px'], ['tsa', '.SwiperPreview__tsa', 'a', '%']].forEach(function(t) {
			var range = box.querySelector(t[1]);
			if(!range || !vals[t[0]]) return;
			var sync = function() {
				var v = get(t[0]);
				var n = v === '' ? tsDefB(t[2]) : parseInt(v, 10);
				range.value = n;
				range.parentNode.querySelector('output').textContent = n + t[3];
			};
			range.addEventListener('input', function(e) {
				if(!get('ts')) put('ts', 'soft');
				put(t[0], parseInt(e.target.value, 10));
				changed();
			});
			self.btnSyncs.push(sync);
			sync();
		});
		[['ls', '.SwiperPreview__lsr', function() { return 0; }], ['bdW', '.SwiperPreview__bdw', function() { return self.buttonMetrics(box).bdw; }], ['shA', '.SwiperPreview__sha', function() { return get('sh') === 'hard' ? 85 : 35; }, '%'], ['shX', '.SwiperPreview__shx', function() { return get('sh') === 'hard' ? 4 : 0; }], ['shY', '.SwiperPreview__shy', function() { return 4; }], ['shB', '.SwiperPreview__shb', function() { return get('sh') === 'hard' ? 0 : 14; }], ['isz', '.SwiperPreview__isz', function() { return 100; }, '%'], ['isw', '.SwiperPreview__isw', function() { return 100; }, '%'], ['tr', '.SwiperPreview__tr', function() { return 200; }, 'ms'], ['iaD', '.SwiperPreview__iad', function() { return 600; }, 'ms'], ['bgD', '.SwiperPreview__bgd', function() { return 0; }, '\u00b0']].forEach(function(t) {
			var range = box.querySelector(t[1]);
			if(!range || !vals[t[0]]) return;
			var sync = function() {
				var v = get(t[0]);
				var n = v === '' ? t[2]() : parseInt(v, 10);
				range.value = n;
				range.parentNode.querySelector('output').textContent = n + (t[3] || 'px');
				if(t[0] === 'shA' || t[0] === 'shX' || t[0] === 'shY' || t[0] === 'shB') range.disabled = get('sh') === '';
				if(t[0] === 'iaD') range.disabled = get('ia') === '';
				if(t[0] === 'bgD') range.disabled = !(normalizeColor(get('bg')) && normalizeColor(get('bgG')));
			};
			range.addEventListener('input', function(e) {
				var n = parseInt(e.target.value, 10);
				put(t[0], t[0] === 'ls' && n === 0 ? '' : n);
				var o = range.parentNode.querySelector('output');
				if(o && !o.querySelector('input')) o.textContent = n + (t[3] || 'px');
				changed();
			});
			self.btnSyncs.push(sync);
			sync();
		});

		// Background color with opacity, padding and radius
		var ctrls = box.querySelector('.SwiperStyling__ctrls');
		var select = ctrls && ctrls.querySelector('.SwiperPreview__bgcolor');
		var cust = ctrls && ctrls.querySelector('.SwiperPreview__bgcustom');
		if(select && cust) {
			self.buildSwatches(select, cust);
			select.__dflt = function() { return self.buttonMetrics(box).bg; };
			// Opacity belongs to the background; "Shape" (padding, radius) works with or without a background
			var opts = box.querySelectorAll('.SwiperPreview__bgopts:not(.SwiperPreview__bgshape):not(.SwiperPreview__bdopts):not(.SwiperPreview__always)');
			var shape = box.querySelector('.SwiperPreview__bgshape');
			var bgCustom = false;
			var ranges = [['bgA', '.SwiperPreview__bga', '%'], ['bgP', '.SwiperPreview__bgp', 'em'], ['bgPX', '.SwiperPreview__bgpx', 'em'], ['bgR', '.SwiperPreview__bgr', 'px']];
			var shapeReset = box.querySelector('.SwiperStyling__group--shape .SwiperPreview__shapereset');
			var borderReset = box.querySelector('.SwiperPreview__borderreset');
			// Form picker: corners (rectangle ... pill) or cut out (chevron, notched: no border, no shadow)
			var formBtns = box.querySelectorAll('.SwiperBtnShape__btn');
			var formHint = box.querySelector('.SwiperBtnShape__hint');
			var formRad = { rect: 0, soft: 5, round: 14 };
			var syncForm = function() {
				if(!formBtns.length) return;
				var sp = get('sp'), cut = sp === 'chev' || sp === 'notl' || sp === 'notr';
				var r = get('bgR') === '' ? self.buttonMetrics(box).rad : parseInt(get('bgR'), 10);
				var cur = sp === 'pill' || cut ? sp : (r === 0 ? 'rect' : (r === 5 ? 'soft' : (r === 14 ? 'round' : '')));
				formBtns.forEach(function(b) {
					var on = b.getAttribute('data-bsp') === cur || (cur === 'pill' && b.getAttribute('data-bsp') === 'pill');
					b.classList.toggle('is-active', on);
					b.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
				var radLab = box.querySelector('.SwiperPreview__bgr');
				radLab = radLab ? radLab.closest('label') : null;
				if(radLab) radLab.classList.toggle('sw-cv-off', cut || sp === 'pill');
				if(formHint) formHint.hidden = true;
			};
			formBtns.forEach(function(b) {
				b.addEventListener('click', function() {
					var f = b.getAttribute('data-bsp');
					if(f in formRad) { put('sp', ''); put('bgR', formRad[f]); }
					else { put('sp', f); put('bgR', ''); }
					changed();
				});
			});
			var syncBg = function() {
				var c = normalizeColor(get('bg'));
				if(shape) shape.hidden = false;
				if(shapeReset) shapeReset.hidden = ['bgP', 'bgPX', 'bgR', 'sp'].every(function(k) { return get(k) === ''; });
				syncForm();
				if(borderReset) borderReset.hidden = ['bdW', 'bdS', 'bdC', 'bdH'].every(function(k) { return get(k) === ''; });
				var m = self.buttonMetrics(box);
				// The button size scales the padding (zoom): the sliders show the padding as it appears
				var k = btnK();
				ranges.forEach(function(t) {
					var range = box.querySelector(t[1]);
					var v = get(t[0]);
					if(!range) return;
					if(t[0] === 'bgA') {
						if(!c) return;
						v = v === '' ? 100 : parseInt(v, 10);
					} else if(t[0] === 'bgP' || t[0] === 'bgPX') {
						// Padding is shown in em (as stored): it follows the font size of the button, the zoom scales the whole button
						var emV = v === '' ? (t[0] === 'bgP' ? m.pad : m.padx) / (m.fs || 16) : padToPx(v, m.fs) / (m.fs || 16);
						v = Math.round(emV * 100) / 100;
						range.value = Math.min(parseFloat(range.max), v);
						range.parentNode.querySelector('output').textContent = v + 'em';
						return;
					} else {
						v = v === '' ? m.rad : parseInt(v, 10);
						// Padding and corner radius both scale with the button size; the largest value that can be stored stays the limit
						var cap = t[0] === 'bgP' ? 64 : (t[0] === 'bgPX' ? 96 : 60);
						range.max = Math.max(1, Math.round(cap * k));
						v = Math.min(range.max, Math.round(v * k));
					}
					if(!range) return;
					range.value = v;
					range.parentNode.querySelector('output').textContent = v + t[2];
				});
				if(!c) {
					select.value = '';
					cust.hidden = true;
					opts.forEach(function(o) { o.hidden = true; });
					return;
				}
				var inPal = !bgCustom && Array.prototype.some.call(select.options, function(o) { return o.value === c; });
				select.value = inPal ? c : 'custom';
				cust.hidden = inPal;
				if(!inPal) { cust.value = c; bgCustom = true; }
				opts.forEach(function(o) { o.hidden = false; });
			};
			select.addEventListener('change', function() {
				bgCustom = select.value === 'custom';
				if(select.value === '') { put('bg', ''); put('bgA', ''); }
				else put('bg', select.value === 'custom' ? normalizeColor(cust.value) : select.value);
				changed();
			});
			cust.addEventListener('input', function() { put('bg', normalizeColor(cust.value)); changed(); });
			ranges.forEach(function(t) {
				var range = box.querySelector(t[1]);
				if(!range) return;
				range.addEventListener('input', function(e) {
					var m = self.buttonMetrics(box);
					if(t[0] === 'bgP' || t[0] === 'bgPX') {
						// Padding: the slider value is the stored value in em
						put(t[0], (Math.round(parseFloat(e.target.value) * 100) / 100) + 'em');
						if(t[0] === 'bgP' && get('bgPX') === '') put('bgPX', pxToPad(m.padx, m.fs));
						if(t[0] === 'bgPX' && get('bgP') === '') put('bgP', pxToPad(m.pad, m.fs));
						changed();
						return;
					}
					var shown = parseInt(e.target.value, 10);
					// The slider shows the radius as it appears (with the button size); the stored value is the one before scaling
					var unzoomed = shown / btnK();
					// Padding is stored in em (it follows the font size of the button), radius and opacity in px / percent
					put(t[0], t[0] === 'bgA' ? shown : (t[0] === 'bgR' ? Math.round(unzoomed) : pxToPad(unzoomed, m.fs)));
					// Height and width of the padding are independent: setting one fixes the other at its current value
					if(t[0] === 'bgP' && get('bgPX') === '') put('bgPX', pxToPad(m.padx, m.fs));
					if(t[0] === 'bgPX' && get('bgP') === '') put('bgP', pxToPad(m.pad, m.fs));
					changed();
				});
			});
			// Reset: the module default (0.6em above and below, 1.2em left and right of the text), whatever the framework sets
			if(shapeReset) shapeReset.addEventListener('click', function() {
				var m = self.buttonMetrics(box);
				put('bgP', '0.6em');
				put('bgPX', '1.2em');
				put('bgR', '');
				put('sp', '');
				changed();
			});
			if(borderReset) borderReset.addEventListener('click', function() { ['bdW', 'bdS', 'bdC', 'bdH'].forEach(function(k) { put(k, ''); }); changed(); });
			self.btnSyncs.push(syncBg);
			syncBg();
		}
		self.updateSwatches();
	};

	/**
	 * Color swatches in place of a color select: one square per option (none, the palette colors, custom).
	 * The select stays the single source of truth (hidden); a click sets it and fires its change event.
	 */
	Preview.prototype.buildSwatches = function(select, custom) {
		if(select.__swatches || select.__swatchWait) return;
		// The color buttons (a dozen per control, a thousand per slide) are built when the control is first displayed
		if('IntersectionObserver' in window && !select.__swatchNow) {
			var self0 = this;
			select.__swatchWait = true;
			var io0 = new IntersectionObserver(function(entries) {
				if(!entries.some(function(en) { return en.isIntersecting; })) return;
				io0.disconnect();
				select.__swatchWait = false;
				select.__swatchNow = true;
				self0.buildSwatches(select, custom);
			}, { rootMargin: '200px 0px' });
			io0.observe(select.parentNode || select); // the select itself is never displayed (the swatches replace it)
			return;
		}
		var wrap = document.createElement('div');
		wrap.className = 'SwiperSwatches';
		wrap.setAttribute('role', 'radiogroup');
		Array.prototype.forEach.call(select.options, function(opt) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'SwiperSwatch' + (opt.value === '' ? ' SwiperSwatch--none' : (opt.value === 'custom' ? ' SwiperSwatch--custom' : ''));
			b.setAttribute('role', 'radio');
			b.setAttribute('data-value', opt.value);
			b.title = opt.textContent;
			b.setAttribute('aria-label', opt.textContent);
			if(opt.value !== '' && opt.value !== 'custom') b.style.setProperty('--c', opt.value);
			b.addEventListener('click', function(e) {
				e.preventDefault();
				select.value = opt.value;
				select.dispatchEvent(new Event('change', { bubbles: true }));
				if(opt.value === 'custom' && custom) { try { custom.click(); } catch(err) {} }
			});
			wrap.appendChild(b);
		});
		select.parentNode.insertBefore(wrap, select.nextSibling);
		wrap.__select = select;
		wrap.__custom = custom;
		select.__swatches = wrap;
		this.updateSwatches();
	};

	/** Mark the swatch that matches the value of its select */
	Preview.prototype.updateSwatches = function() {
		var self = this;
		(this.card || this.el).querySelectorAll('.SwiperSwatches').forEach(function(wrap) {
			var select = wrap.__select, value = select.value;
			// The "none" swatch of a color whose default comes from the CSS shows that default (e.g. "Default (white)")
			var dflt = null;
			if(select.__dflt && select.value === '' && self.doc) {
				try {
					var css = select.__dflt() || '', mm = /rgba?\(([^)]*)\)/.exec(css);
					if(mm) {
						var pp = mm[1].split(/[ ,\/]+/), al = pp.length > 3 ? parseFloat(pp[3]) : 1, LL = (self.cfg && self.cfg.labels) || {};
						var nm = al === 0 ? (LL.colTransparent || 'transparent') :
							(+pp[0] === 255 && +pp[1] === 255 && +pp[2] === 255 ? (LL.colWhite || 'white') :
							'#' + [0, 1, 2].map(function(i) { return ('0' + (parseInt(pp[i], 10) || 0).toString(16)).slice(-2); }).join(''));
						dflt = { css: al === 0 ? '' : 'rgb(' + pp[0] + ',' + pp[1] + ',' + pp[2] + ')', label: (LL.dfltColor || 'Default (%s)').replace('%s', nm) };
					}
				} catch(err) { dflt = null; }
			}
			wrap.querySelectorAll('.SwiperSwatch--none').forEach(function(b) {
				if(!b.hasAttribute('data-label0')) b.setAttribute('data-label0', b.title);
				var label = dflt ? dflt.label : b.getAttribute('data-label0');
				b.title = label;
				b.setAttribute('aria-label', label);
				b.classList.toggle('has-dflt', !!(dflt && dflt.css));
				if(dflt && dflt.css) b.style.setProperty('--c', dflt.css); else b.style.removeProperty('--c');
			});
			wrap.querySelectorAll('.SwiperSwatch').forEach(function(b) {
				var on = b.getAttribute('data-value') === value;
				b.setAttribute('aria-checked', on ? 'true' : 'false');
				b.classList.toggle('is-on', on);
				if(b.classList.contains('SwiperSwatch--custom') && wrap.__custom && value === 'custom') b.style.setProperty('--c', wrap.__custom.value);
				else if(b.classList.contains('SwiperSwatch--custom')) b.style.removeProperty('--c');
			});
		});
	};

	/** Elements holding background controls: the buttons row of the panel and the "Styling" section of every text block (one per language) */
	/** Background of a text block for the button of the editor: color, gradient end color and angle ('' = none) */
	Preview.prototype.boxGet = function(name) {
		var b = this.bgs[name] || {};
		return { c: b.c || '', g: b.g || '', gd: b.gd !== undefined ? b.gd : 0, a: b.a !== undefined ? b.a : 100 };
	};

	/** Set parts of the background of a text block (c, g, gd); an empty value removes the part */
	Preview.prototype.boxSet = function(name, patch) {
		var e = this.bgs[name] || (this.bgs[name] = { a: 100 });
		Object.keys(patch).forEach(function(k) {
			var v = patch[k];
			if(k === 'c' || k === 'g') v = v === '' ? '' : normalizeColor(v);
			if(v === '' || v === null || v === undefined) {
				delete e[k];
				if(k === 'c') delete e.sp; // a form needs a color
			} else e[k] = v;
		});
		if(!hasBox(e) && Object.keys(e).every(function(k) { return k === 'a'; })) delete this.bgs[name]; // nothing left but the default opacity
		this.bgInput.value = bgsToString(this.bgs);
		this.syncBgUi();
		this.render(true);
		this.scheduleNormalize();
	};

	Preview.prototype.bgControls = function() {
		var list = [];
		if(this.card) list = Array.prototype.slice.call(this.card.querySelectorAll('.SwiperStyling:not(.SwiperStyling--buttons)'));
		return list;
	};

	/** Show the stored text backgrounds in the controls */
	Preview.prototype.syncBgUi = function() {
		var self = this;
		this.applyEditorBg(true);
		if(!this.bgBox) return;
		this.syncRotation();
		this.bgControls().forEach(function(row) {
			var name = row.getAttribute('data-el');
			var bg = self.bgs[name] || null;
			var select = row.querySelector('.SwiperPreview__bgcolor:not(.SwiperPreview__bxsel)');
			var custom = row.querySelector('.SwiperPreview__bgcustom:not(.SwiperPreview__bxcustom)');
			var c = bg && bg.c ? bg.c : '';
			// Opacity only makes sense with a background color
			row.querySelectorAll('.SwiperPreview__bgopts:not(.SwiperPreview__always)').forEach(function(o) { o.hidden = !c; });
			if(select && custom) {
				if(!c) {
					select.value = '';
					custom.hidden = true;
				} else {
					var inPalette = !self.bgCustom[name] && Array.prototype.some.call(select.options, function(o) { return o.value === c; });
					select.value = inPalette ? c : 'custom';
					custom.hidden = inPalette;
					if(!inPalette) { custom.value = c; self.bgCustom[name] = true; }
				}
			}
			var padV = bg && bg.p !== undefined ? bg.p : (/^(img|ico)\d+$/.test(name) ? 0 : self.cfg.bgPad);
			var vals = { a: bg ? bg.a : 100, p: padV, px: bg && bg.px !== undefined ? bg.px : padV, gd: bg && bg.gd !== undefined ? bg.gd : 0, r: bg && bg.r !== undefined ? bg.r : (/^(img|ico)\d+$/.test(name) ? 0 : self.cfg.bgRad),
				rot: bg && bg.rot ? bg.rot : 0, z: self.view === 'mobile' ? (bg && bg.zm ? bg.zm : 100) : (bg && bg.z ? bg.z : 100), mz: bg && bg.zm ? bg.zm : 100, bxw: bg && bg.bw ? bg.bw : 0, bxsa: bg && bg.sa !== undefined ? bg.sa : (bg && bg.sh === 'hard' ? 85 : 35),
				bxshx: bg && bg.sx !== undefined ? bg.sx : (bg && bg.sh === 'hard' ? 4 : 0), bxshy: bg && bg.sy !== undefined ? bg.sy : 4, bxshb: bg && bg.sb !== undefined ? bg.sb : (bg && bg.sh === 'hard' ? 0 : 14) };
			[['a', '.SwiperPreview__bga', '%'], ['p', '.SwiperPreview__bgp', 'px'], ['px', '.SwiperPreview__bgpx', 'px'], ['gd', '.SwiperPreview__bxgd', '\u00B0'], ['r', '.SwiperPreview__bgr', 'px'], ['mz', '.SwiperPreview__mzoom', '%'], ['bxw', '.SwiperPreview__bxw', 'px'], ['bxsa', '.SwiperPreview__bxsa', '%'], ['bxshx', '.SwiperPreview__bxshx', 'px'], ['bxshy', '.SwiperPreview__bxshy', 'px'], ['bxshb', '.SwiperPreview__bxshb', 'px'], ['rot', '.SwiperPreview__bxrot', '\u00B0'], ['z', '.SwiperPreview__bxz', '%']].forEach(function(t) {
				var range = row.querySelector(t[1]);
				if(!range) return;
				var isPad = t[0] === 'p' || t[0] === 'px';
				range.value = t[0] === 'z' || t[0] === 'mz' ? zoomToPos(vals[t[0]], name) : (isPad ? vals[t[0]] / 16 : vals[t[0]]);
				var out = range.parentNode.querySelector('output');
				if(out) out.textContent = isPad ? (Math.round(vals[t[0]] / 16 * 100) / 100) + 'em' : vals[t[0]] + t[2];
			});
			var sh = row.querySelector('.SwiperPreview__bxsh');
			if(sh) sh.value = bg && bg.sh ? bg.sh : '';
			var spCur = bg && bg.c && bg.sp ? bg.sp : '';
			var spHint = row.querySelector('.SwiperShapePick__hint');
			if(spHint) spHint.hidden = !(spCur && FREE_SHAPES.indexOf(spCur) < 0);
			// Padding and radius only where the form uses them (the other forms have a fixed inner spacing and outline)
			[['.SwiperPreview__bgp', !spCur || ['pill', 'bubble', 'bubble-r', 'banner'].indexOf(spCur) >= 0], ['.SwiperPreview__bgpx', !spCur || ['pill', 'bubble', 'bubble-r', 'banner'].indexOf(spCur) >= 0], ['.SwiperPreview__bgr', !spCur || spCur === 'bubble' || spCur === 'bubble-r']].forEach(function(t) {
				var rg = row.querySelector(t[0]), lb = rg ? rg.closest('label') : null;
				if(lb) lb.hidden = !t[1];
			});
			row.querySelectorAll('.SwiperShapePick__btn').forEach(function(btn) {
				var on = (btn.getAttribute('data-sp') || '') === spCur;
				btn.classList.toggle('is-active', on);
				btn.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
			var gdr = row.querySelector('.SwiperPreview__bxgd');
			if(gdr) gdr.disabled = !(c && bg.g);
			var bsSel = row.querySelector('.SwiperPreview__bxbs');
			if(bsSel) bsSel.value = bg && bg.bs ? bg.bs : '';
			// Image: position and sliders
			var mpSel2 = row.querySelector('.SwiperPreview__bxmp');
			if(mpSel2) mpSel2.value = bg && bg.mp ? bg.mp : '';
			[['.SwiperPreview__bxmw', bg && bg.mw !== undefined ? bg.mw : 50, '%'], ['.SwiperPreview__bxmg', bg && bg.mg !== undefined ? bg.mg : 8, 'px']].forEach(function(t) {
				var rg = row.querySelector(t[0]);
				if(!rg) return;
				rg.value = t[1];
				var o = rg.parentNode.querySelector('output');
				if(o) o.textContent = t[1] + t[2];
			});
			// Text shadow: preset and sliders (without own values the preset's)
			var tsSel2 = row.querySelector('.SwiperPreview__bxts');
			if(tsSel2) {
				var tsName = bg && bg.ts ? bg.ts : '';
				var tsDef = TS_DEFAULTS[tsName] || { x: 0, y: 2, b: 6, a: 45 };
				tsSel2.value = tsName;
				[['.SwiperPreview__bxtsx', bg && bg.tsx !== undefined ? bg.tsx : tsDef.x, 'px'], ['.SwiperPreview__bxtsy', bg && bg.tsy !== undefined ? bg.tsy : tsDef.y, 'px'],
					['.SwiperPreview__bxtsb', bg && bg.tsb !== undefined ? bg.tsb : tsDef.b, 'px'], ['.SwiperPreview__bxtsa', bg && bg.tsa !== undefined ? bg.tsa : tsDef.a, '%']].forEach(function(t) {
					var rg = row.querySelector(t[0]);
					if(!rg) return;
					rg.value = t[1];
					var o = rg.parentNode.querySelector('output');
					if(o) o.textContent = t[1] + t[2];
				});
			}
			// Icon: chooser, position and sliders
			var ibox = row.querySelector('.SwiperIcon');
			if(ibox) {
				var iname = bg && bg.i ? bg.i : '';
				var icons = (window.SwiperSliderModule || {}).icons;
				ibox.querySelector('.SwiperIcon__value').value = iname;
				ibox.querySelector('.SwiperIcon__preview').innerHTML = iname && icons ? icons.svg(iname) : '';
				ibox.querySelector('.SwiperIcon__label').textContent = iname && icons && icons.data ? icons.label(iname) : (iname || ibox.getAttribute('data-empty-label') || 'Icon');
				var iclear = row.querySelector('.SwiperIcon__clear');
				if(iclear) iclear.hidden = !iname;
				var ipos = row.querySelector('.SwiperPreview__bxip');
				if(ipos) ipos.value = bg && bg.ip ? bg.ip : '';
				[['.SwiperPreview__bxisz', bg && bg.isz !== undefined ? bg.isz : 200, '%'], ['.SwiperPreview__bxig', bg && bg.ig !== undefined ? bg.ig : 8, 'px'], ['.SwiperPreview__bxiw', bg && bg.iw !== undefined ? bg.iw : 100, '%']].forEach(function(t) {
					var rg = row.querySelector(t[0]);
					if(!rg) return;
					rg.value = t[1];
					var o = rg.parentNode.querySelector('output');
					if(o) o.textContent = t[1] + t[2];
				});
				if(iname && icons && !icons.data && !self.iconsRequested) { self.iconsRequested = true; icons.load(function() { self.syncBgUi(); self.render(true); }); }
			}
			// Colors of border and shadow; the rows appear only when there is a border / shadow
			row.querySelectorAll('.SwiperPreview__bxrow').forEach(function(box) {
				var key = box.getAttribute('data-key');
				var sel = box.querySelector('select'), cus = box.querySelector('input[type=color]');
				var val = bg && bg[key] ? bg[key] : '';
				var ck = name + ':' + key;
				if(!val) { sel.value = ''; cus.hidden = true; }
				else {
					var pal = !self.bgCustom[ck] && Array.prototype.some.call(sel.options, function(o) { return o.value === val; });
					sel.value = pal ? val : 'custom';
					cus.hidden = pal;
					if(!pal) { cus.value = val; self.bgCustom[ck] = true; }
				}
				box.style.display = '';
			});
		});
		this.updateSwatches();
	};

	/** Show a newly chosen (not yet saved) mobile image in the preview; null goes back to the saved one */
	/** The default image is replaced by a new file (not saved yet): show it in the preview; no url = the saved image again */
	Preview.prototype.setMainImage = function(url) {
		var self = this;
		if(!this.mainOriginal) this.mainOriginal = JSON.parse(JSON.stringify({ desktop: this.cfg.desktop, mobile: this.cfg.mobile }));
		var orig = this.mainOriginal;
		var shared = orig.mobile.img === orig.desktop.img; // the mobile view shows the main image too
		var apply = function(size) {
			var d = JSON.parse(JSON.stringify(orig.desktop));
			var m = JSON.parse(JSON.stringify(orig.mobile));
			if(url) {
				d.img = url;
				if(size) d.size = size;
				if(shared) { m.img = url; if(size) m.size = size; }
			}
			self.cfg.desktop = d;
			self.cfg.mobile = shared || !url ? m : self.cfg.mobile;
			self.key = '';
			self.render(true);
		};
		if(!url) { apply(null); return; }
		var probe = new Image();
		probe.onload = function() { apply([probe.naturalWidth || orig.desktop.size[0], probe.naturalHeight || orig.desktop.size[1]]); };
		probe.onerror = function() { apply(null); };
		probe.src = url;
	};

	Preview.prototype.setMobileImage = function(url) {
		var self = this;
		if(!url) {
			this.cfg.mobile = JSON.parse(JSON.stringify(this.mobileOriginal));
			this.key = '';
			this.render(true);
			return;
		}
		var apply = function(ratio) {
			self.cfg.mobile = { img: url, ratio: ratio, focus: [50, 50] };
			self.key = '';
			self.render(true);
		};
		if(this.cfg.mobileRatioOption) {
			apply(this.cfg.mobileRatioOption);
		} else {
			var probe = new Image();
			probe.onload = function() { apply([probe.naturalWidth || 3, probe.naturalHeight || 4]); };
			probe.onerror = function() { apply(self.cfg.mobile.ratio); };
			probe.src = url;
		}
	};

	/** Show the current mobile text size of each element (override or field default) */
	/** Proportional text size on small screens: phone width / design width of the layout (never above 1) */
	Preview.prototype.mobileAuto = function() {
		var d = Math.max(320, parseFloat(this.cfg.designWidth) || DESIGN_WIDTH.desktop);
		return Math.min(1, DESIGN_WIDTH.mobile / d).toFixed(3);
	};

	/** Text size (fraction) of the mobile view without an own setting */
	Preview.prototype.defaultScale = function() {
		return (parseFloat(this.cfg.mobileScale) || 0.7) / 0.7 * parseFloat(this.mobileAuto());
	};

	Preview.prototype.syncScaleUi = function() {
		var self = this;
		var L = this.cfg.labels || {};
		var scope = this.card || this.el;
		scope.querySelectorAll('.SwiperPreview__scalerange').forEach(function(range) {
			var host = range.closest ? range.closest('.SwiperStyling__mobile') : null;
			var name = host ? self.mobileName(host) : range.getAttribute('data-el');
			var value = name && self.scales[name] !== undefined ? self.scales[name] : self.defaultScale();
			range.value = Math.round(value * 100);
			var out = range.parentNode.querySelector('output');
			if(out) out.textContent = Math.round(value * 100) + '%';
		});
		scope.querySelectorAll('.SwiperPreview__stepper').forEach(function(group) { if(group._sync) group._sync(); });
		this.syncButtonZoom();
	};

	/** Number of grid cells per axis from the mesh size slider (1 = fine ... 10 = coarse) */
	Preview.prototype.gridDivisions = function() {
		var steps = [20, 16, 12, 10, 8, 6, 5, 4, 3, 2];
		var i = this.gridSize ? clamp(parseInt(this.gridSize.value, 10) || 4, 1, 10) : 4;
		return steps[i - 1];
	};

	/** Show or hide the grid and set its line color (0 = white ... 100 = black) */
	Preview.prototype.applyGrid = function() {
		if(!this.gridCheck) return;
		var on = this.gridCheck.checked;
		if(this.gridContrast) this.gridContrast.forEach(function(c) { c.hidden = !on; });
		if(!this.parts || !this.parts.grid) return;
		var gray = Math.round(255 * (1 - clamp(parseInt(this.gridRange.value, 10) || 0, 0, 100) / 100));
		this.parts.grid.style.setProperty('--sw-grid', 'rgba(' + gray + ',' + gray + ',' + gray + ',.8)');
		this.parts.grid.style.setProperty('--sw-grid-n', String(this.gridDivisions()));
		this.parts.grid.style.display = on ? 'block' : 'none';
	};

	/** Switch the outlines of transparent elements on or off (class on the layer) */
	Preview.prototype.applyOutlines = function() {
		if(!this.parts || !this.parts.layer) return;
		this.parts.layer.classList.toggle('sw-outl', !this.outlCheck || this.outlCheck.checked);
	};

	/**
	 * Marks buttons and text blocks without a visible background, gradient, border or shadow (computed style, so the defaults
	 * of the stylesheet count too). Only these get the outline.
	 */
	Preview.prototype.markTransparent = function() {
		if(!this.doc || !this.parts || !this.parts.layer) return;
		var win = this.doc.defaultView;
		var clear = function(c) { var m = /rgba?\(([^)]*)\)/.exec(c || ''); if(!m) return c === 'transparent'; var p = m[1].split(/[ ,\/]+/); return p.length > 3 && parseFloat(p[3]) === 0; };
		var plain = function(n) {
			var cs = win.getComputedStyle(n);
			if(!clear(cs.backgroundColor) || cs.backgroundImage !== 'none') return false;
			if(cs.boxShadow && cs.boxShadow !== 'none') return false;
			if(parseFloat(cs.borderTopWidth) > 0 && cs.borderTopStyle !== 'none' && !clear(cs.borderTopColor)) return false;
			if(parseFloat(cs.borderBottomWidth) > 0 && cs.borderBottomStyle !== 'none' && !clear(cs.borderBottomColor)) return false;
			return true;
		};
		this.parts.layer.querySelectorAll('.swiper-slide__button, [data-el] > .swiper-slide__block').forEach(function(n) {
			n.classList.remove('sw-tr');
			n.classList.toggle('sw-tr', plain(n));
		});
		this.applyOutlines();
	};

	/**
	 * Stylesheets, inline styles and body classes of the website's front end (same origin as the admin).
	 * Cached per URL; an empty result when the page cannot be read.
	 */
	var siteCache = {};
	function siteStyles(url) {
		var empty = { links: [], styles: [], chain: [], bodyId: '', htmlClass: '', bodyClass: '', error: url ? '' : 'no URL' };
		if(!url || !window.fetch || !window.DOMParser) return Promise.resolve(empty);
		if(siteCache[url]) return siteCache[url];
		siteCache[url] = new Promise(function(resolve) {
			var done = false;
			var finish = function(v) { if(!done) { done = true; resolve(v || empty); } };
			setTimeout(function() { empty.error = empty.error || 'timeout'; finish(); }, 6000);
			var base = url;
			fetch(url, { credentials: 'same-origin' }).then(function(r) {
				if(r.url) base = r.url; // after redirects (e.g. / to /de/)
				if(!r.ok) empty.error = 'HTTP ' + r.status + ' for ' + url;
				if(!r.ok && window.console) console.warn('[SwiperSlider] preview: website page ' + url + ' answered HTTP ' + r.status);
				return r.ok ? r.text() : '';
			}).then(function(html) {
				if(!html) return finish();
				var doc = new DOMParser().parseFromString(html, 'text/html');
				var out = { base: base, links: [], styles: [], htmlClass: doc.documentElement.className || '', bodyClass: doc.body ? doc.body.className : '' };
				doc.querySelectorAll('link[rel~="stylesheet"]').forEach(function(l) {
					var href = l.getAttribute('href');
					if(!href) return;
					// The module's own files are added separately
					if(/\/SwiperSlider\/assets\//.test(href)) return;
					try { out.links.push(new URL(href, base).href); } catch(err) {}
				});
				// The elements around the slider on the website: theme CSS often styles text through them (main h2, #content p ...)
				out.chain = [];
				out.bodyId = doc.body ? doc.body.id : '';
				var sl = doc.querySelector('.swiper-slider');
				for(var p = sl ? sl.parentElement : null; p && p !== doc.body && p !== doc.documentElement; p = p.parentElement) {
					var tag = p.tagName.toLowerCase();
					if(/^[a-z][a-z0-9-]*$/.test(tag) && !/^(script|style|link|head|template|iframe|object|embed|svg)$/.test(tag)) {
						out.chain.unshift({ tag: tag, id: p.id || '', cls: p.className && typeof p.className === 'string' ? p.className : '' });
					}
				}
				doc.querySelectorAll('head style').forEach(function(s) {
					if(s.textContent && s.textContent.length < 200000) out.styles.push(s.textContent);
				});
				if(window.console) console.info('[SwiperSlider] preview: website CSS from ' + base, out.links, out.styles.length + ' inline style block(s)');
				finish(out);
			}).catch(function(err) {
				empty.error = String(err);
				if(window.console) console.warn('[SwiperSlider] preview: website CSS could not be read', err);
				finish();
			});
		});
		return siteCache[url];
	}

	Preview.prototype.buildDocument = function(bodyHtml) {
		var site = this.site || { links: [], styles: [], chain: [], bodyId: '', htmlClass: '', bodyClass: '' };
		var chain = site.chain || [];
		// Layout of these wrappers must not change the preview: only their tag, id and classes matter for the CSS selectors
		var reset = 'display:block;position:static;float:none;width:auto;max-width:none;min-width:0;height:auto;margin:0;padding:0;border:0;background:none;box-shadow:none;transform:none;zoom:1;overflow:visible;column-count:auto';
		var wrapOpen = chain.map(function(c) { return '<' + c.tag + (c.id ? ' id="' + esc(c.id) + '"' : '') + (c.cls ? ' class="' + esc(c.cls) + '"' : '') + ' style="' + reset + '">'; }).join('');
		var wrapClose = chain.slice().reverse().map(function(c) { return '</' + c.tag + '>'; }).join('');
		var seen = {};
		// Order as on the website: website CSS first, then the module CSS (slider.css), then the manually entered files
		var urls = (this.cfg.css || []);
		var moduleCss = urls.filter(function(u) { return /\/SwiperSlider\/assets\//.test(u); });
		var manualCss = urls.filter(function(u) { return !/\/SwiperSlider\/assets\//.test(u); });
		var links = site.links.concat(moduleCss, manualCss).filter(function(u) {
			if(seen[u]) return false;
			seen[u] = true;
			return true;
		}).map(function(url) {
			return '<link rel="stylesheet" href="' + esc(url) + '">';
		}).join('') + site.styles.map(function(css) {
			return '<style>' + css.replace(/<\/style/gi, '<\\/style') + '</style>';
		}).join('');

		var outline = 'outline:2px dashed rgba(255,255,255,.85);outline-offset:2px;cursor:move;touch-action:none;';

		return '<!doctype html><html' + (site.htmlClass ? ' class="' + esc(site.htmlClass) + '"' : '') + '><head><meta charset="utf-8">' +
			'<meta name="viewport" content="width=device-width, initial-scale=1">' + links +
			'<style>' + customFontCss() + fxCss() +
			'html,body{margin:0!important;padding:0!important;overflow:hidden;background:#2b2b2b!important}' +
			'.swiper-slide__picture{overflow:hidden}' +
			'.sw-layer{position:absolute;inset:0;pointer-events:none;user-select:none;-webkit-user-select:none}' +
			'.sw-layer *{user-select:none;-webkit-user-select:none}' +
			'.sw-dim{opacity:.25}' +
			'.swiper-button-prev,.swiper-button-next,.swiper-pagination{pointer-events:none!important}' +
			'.sw-layer [data-el]{pointer-events:auto;' + outline + '}' +
			'.sw-layer .swiper-slide__content--free[data-el]{outline-offset:3px}' +
			'.sw-zones{position:absolute;inset:0;pointer-events:none;z-index:2}' +
			'.sw-zone{position:absolute;box-sizing:border-box;background:repeating-linear-gradient(135deg,rgba(0,0,0,.26) 0 3px,rgba(255,255,255,.34) 3px 12px);border:1px dashed rgba(255,255,255,.95);box-shadow:inset 0 0 0 1px rgba(0,0,0,.4)}' +
			'.sw-zone[hidden]{display:none}' +
			'.sw-grid{display:none;position:absolute;inset:0;pointer-events:none;' +
			'background-image:linear-gradient(to right,var(--sw-grid,#fff) 2px,transparent 2px),linear-gradient(to bottom,var(--sw-grid,#fff) 2px,transparent 2px);' +
			'background-size:calc(100% / var(--sw-grid-n,10)) 100%,100% calc(100% / var(--sw-grid-n,10));background-position:0 0}' +
			'.sw-grid::before,.sw-grid::after{content:"";position:absolute;background:var(--sw-grid,#fff)}' +
			'.sw-grid::before{left:50%;top:0;bottom:0;width:4px;margin-left:-2px}' +
			'.sw-grid::after{top:50%;left:0;right:0;height:4px;margin-top:-2px}' +
			'.swiper-slide.sw-slide-sel::after{content:"";position:absolute;inset:0;outline:3px solid #2f8cff;outline-offset:-3px;pointer-events:none;z-index:4}' +
			'.sw-layer [data-el]{position:relative}' +
			'.sw-nonav .swiper-button-prev,.sw-nonav .swiper-button-next{display:none!important}' +
			'.sw-nopag .swiper-pagination{display:none!important}' +
			'.sw-layer .sw-full>.sw-handle{display:none!important}' +
			'.sw-layer .sw-own>.sw-handle{display:none!important}' +
			'.sw-layer .sw-noresize>.sw-handle{display:none!important}' + // icons, images and buttons are enlarged with the Zoom, not with the arrow
			'.sw-layer .swiper-slide__buttons--full-m{display:flex;width:100%}' +
			'.sw-layer .swiper-slide__buttons--full-m .swiper-slide__button{flex:1 1 auto;width:100%;box-sizing:border-box;padding-top:calc(var(--sw-b-pad,.6em)*var(--sw-b-fh,1.5))!important;padding-bottom:calc(var(--sw-b-pad,.6em)*var(--sw-b-fh,1.5))!important}' +
			'.sw-layer .swiper-slide__content[data-el]{position:absolute}' +
			'.sw-layer [data-el].sw-sel{outline:3px solid #2f8cff;outline-style:solid}' +
			'.sw-layer [data-el].sw-sel{z-index:9999!important}' +
			'.sw-layer:not(.sw-outl) [data-el]:not(.sw-sel):not(:hover){outline-color:transparent}' +
			'.sw-layer:not(.sw-outl) .sw-fit:not(.sw-sel):not(:hover)::before{outline-color:transparent}' +
			'.sw-layer.sw-outl .sw-tr{outline:1px dashed rgba(255,255,255,.95)!important;outline-offset:0!important;box-shadow:0 0 0 1px rgba(0,0,0,.45),inset 0 0 0 1px rgba(0,0,0,.45)!important}' +
			'.sw-layer .sw-fit[data-el]{outline:0!important}' +
			'.sw-fit::before{content:"";position:absolute;inset:var(--sw-ft,0px) var(--sw-fr,0px) var(--sw-fb,0px) var(--sw-fl,0px);outline:2px dashed rgba(255,255,255,.85);outline-offset:3px;pointer-events:none}' +
			'.sw-fit.sw-sel::before{outline:3px solid #2f8cff}' +
			'.sw-fit>.sw-handle{top:var(--sw-ft,0px);bottom:var(--sw-fb,0px);height:auto;right:calc(var(--sw-fr,0px) - 11px*var(--sw-ui,1))}' +
			'.sw-fit>.sw-gear{left:calc(var(--sw-fl,0px) - 14px*var(--sw-ui,1))!important;top:calc(var(--sw-ft,0px) - 16px*var(--sw-ui,1))!important}' +
			'.sw-badge{position:absolute;left:var(--sw-fl,0px);top:calc(var(--sw-ft,0px) - 24px*var(--sw-ui,1));z-index:5;max-width:100%;padding:calc(2px*var(--sw-ui,1)) calc(7px*var(--sw-ui,1));' +
			'border-radius:calc(9px*var(--sw-ui,1));background:rgba(20,20,20,.78);color:#fff;font:600 calc(11px*var(--sw-ui,1))/1.4 system-ui,sans-serif;letter-spacing:0;text-transform:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;pointer-events:none}' +
			'.sw-badge.sw-badge-in{top:calc(var(--sw-ft,0px) + 3px*var(--sw-ui,1));left:calc(var(--sw-fl,0px) + 3px*var(--sw-ui,1))}' +
			'.sw-sel>.sw-badge{background:#2f8cff}' +
			'.sw-badge.sw-badge-off{background:rgba(110,110,110,.88);color:#eee}' +
			'.sw-sel>.sw-badge.sw-badge-off{background:#6e7681;box-shadow:0 0 0 calc(2px*var(--sw-ui,1)) #2f8cff}' +
			'.sw-badge .sw-eyeoff{width:1.15em;height:1.15em;vertical-align:-.2em;margin-right:.35em}' +
			'.sw-gear{display:none;position:absolute;left:calc(-14px*var(--sw-ui,1));top:calc(-16px*var(--sw-ui,1));z-index:6;' +
			'width:calc(30px*var(--sw-ui,1));height:calc(30px*var(--sw-ui,1));padding:calc(5px*var(--sw-ui,1));box-sizing:border-box;border:0;border-radius:50%;' +
			'background:#fff;color:#222;box-shadow:0 1px 4px rgba(0,0,0,.5);cursor:pointer;pointer-events:auto;line-height:0}' +
			'.sw-gear svg{width:100%;height:100%;display:block}' +
			'.sw-layer [data-el]:hover>.sw-gear,.sw-layer [data-el].sw-sel>.sw-gear{display:block}' +
			'.sw-handle{position:absolute;top:0;right:calc(-11px*var(--sw-ui,1));width:calc(22px*var(--sw-ui,1));height:100%;cursor:ew-resize;pointer-events:auto;touch-action:none}' +
			'.sw-handle-l{display:none;left:calc(-11px*var(--sw-ui,1));right:auto}' +
			'.sw-fit>.sw-handle-l{left:calc(var(--sw-fl,0px) - 11px*var(--sw-ui,1));right:auto}' +
			'.sw-hl>.sw-handle-r{display:none}' +
			'.sw-hl>.sw-handle-l{display:block}' +
			'.sw-handle::after{content:"";position:absolute;top:50%;left:50%;width:calc(30px*var(--sw-ui,1));height:calc(30px*var(--sw-ui,1));margin:calc(-15px*var(--sw-ui,1)) 0 0 calc(-15px*var(--sw-ui,1));box-sizing:border-box;border-radius:50%;' +
				'background:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%231b1b1b\' stroke-width=\'2.6\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'M8 7l-5 5 5 5M16 7l5 5-5 5M4 12h16\'/%3E%3C/svg%3E") center/calc(18px*var(--sw-ui,1)) no-repeat #fff;' +
				'border:2px solid #1b1b1b;box-shadow:0 0 0 2px #fff,0 2px 8px rgba(0,0,0,.55);transition:background-color .1s,transform .1s}' +
			'.sw-handle:hover::after,.sw-sel>.sw-handle::after{background:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'%23ffffff\' stroke-width=\'2.6\' stroke-linecap=\'round\' stroke-linejoin=\'round\'%3E%3Cpath d=\'M8 7l-5 5 5 5M16 7l5 5-5 5M4 12h16\'/%3E%3C/svg%3E") center/calc(18px*var(--sw-ui,1)) no-repeat #2f8cff;border-color:#0b3d80}' +
			'.sw-handle:hover::after{transform:scale(1.12)}' +
			'</style></head><body' + (site.bodyId ? ' id="' + esc(site.bodyId) + '"' : '') + (site.bodyClass ? ' class="' + esc(site.bodyClass) + '"' : '') +  '>' + wrapOpen +
			(bodyHtml !== undefined ? bodyHtml :
			'<section class="swiper-slider' + (this.cfg.fwWrap ? ' ' + this.cfg.fwWrap : '') + '" style="--swiper-slider-mobile-scale:' + (parseFloat(this.cfg.mobileScale) || 0.7) + ';--swiper-slider-mobile-auto:' + this.mobileAuto() + '"><div class="swiper"><div class="swiper-wrapper">' +
			'<div class="swiper-slide">' +
			'<picture class="swiper-slide__picture"><img class="swiper-slide__image" alt=""></picture>' +
			'<span class="swiper-slide__overlay" aria-hidden="true"></span>' +
			'<div class="sw-grid"></div>' +
			'<div class="sw-zones"><i class="sw-zone sw-zone-l"></i><i class="sw-zone sw-zone-r"></i><i class="sw-zone sw-zone-t"></i><i class="sw-zone sw-zone-b"></i></div>' +
			'<div class="sw-layer"></div>' +
			'</div></div>' + this.navHtml() + '</div></section>') + wrapClose + '</body></html>';
	};

	/** Arrows and pagination as the website shows them (markup made by the server, static) */
	Preview.prototype.navHtml = function() {
		return this.cfg.navHtml || '';
	};

	/** Areas of the arrows and the pagination in percent of the slide (elements must not be moved into them) */
	Preview.prototype.obstacles = function() {
		var p = this.parts, list = [];
		if(!p || !p.slide) return list;
		var s = p.slide.getBoundingClientRect();
		if(!s.width || !s.height) return list;
		var gx = 8 / s.width * 100, gy = 8 / s.height * 100;
		var found = {};
		this.doc.querySelectorAll('.swiper-button-prev, .swiper-button-next, .swiper-pagination').forEach(function(n) {
			var r = n.getBoundingClientRect();
			if(!r.width || !r.height) return;
			var kind = n.classList.contains('swiper-pagination') ? 'pag' : (n.classList.contains('swiper-button-prev') ? 'prev' : 'next');
			var o = {
				kind: kind,
				l: (r.left - s.left) / s.width * 100 - gx, r: (r.right - s.left) / s.width * 100 + gx,
				// The arrows keep their strip free over the whole height of the slide
				t: kind === 'pag' ? (r.top - s.top) / s.height * 100 - gy : -1000, b: kind === 'pag' ? (r.bottom - s.top) / s.height * 100 + gy : 1000
			};
			list.push(o);
			if(kind !== 'pag' || (o.t + o.b) / 2 > 50) found[kind] = o;
		});
		// The zones are always kept free, also when the arrows or the pagination are switched off (they may be switched on later):
		// same values as slider.css (arrow 2.6em = 41.6 px at 16 px font size, 12 px from the edge, pagination about 28 px high at 8 px from the bottom)
		var mobView = this.view === 'mobile';
		var k = s.width / (mobView ? DESIGN_WIDTH.mobile : Math.max(320, parseFloat(this.cfg.designWidth) || 1440));
		var arrowK = /swiper-slider--arrows-s/.test(this.cfg.fwWrap || '') ? 12 / 16 : (/swiper-slider--arrows-l/.test(this.cfg.fwWrap || '') ? 21 / 16 : 1);
		// Small screens: smaller arrows (setting "Arrow size on small screens") and 8 px instead of 10 px from the edge
		var mkm = /swiper-slider--arrows-mk-(\d+)/.exec(this.cfg.fwWrap || '');
		if(mobView && mkm) arrowK *= parseInt(mkm[1], 10) / 100;
		var armW = ((mobView && mkm ? 8 : 12) + 41.6 * arrowK + 8) * k / s.width * 100, pagK = /swiper-slider--pag-size-s/.test(this.cfg.fwWrap || '') ? 0.75 : (/swiper-slider--pag-size-l/.test(this.cfg.fwWrap || '') ? 1.35 : 1),
			pagT = 100 - (8 + 28 * pagK + 8) * k / s.height * 100;
		// The measured arrows already follow the setting "Arrow size"; the fixed strip is the minimum for that size
		if(found.prev) found.prev.r = Math.max(found.prev.r, armW); else list.push({ kind: 'prev', l: -1000, r: armW, t: -1000, b: 1000 });
		if(found.next) found.next.l = Math.min(found.next.l, 100 - armW); else list.push({ kind: 'next', l: 100 - armW, r: 1000, t: -1000, b: 1000 });
		if(found.pag) found.pag.t = Math.min(found.pag.t, pagT); else list.push({ kind: 'pag', l: -1000, r: 1000, t: pagT, b: 1000 });
		// Narrow blocked strip at the top edge (24 px at the design width): the top row of the quick position ends at its lower edge
		list.push({ kind: 'top', l: -1000, r: 1000, t: -1000, b: 24 * k / s.height * 100 });
		return list;
	};

	/** The areas of the arrows and the pagination as translucent white strips over the preview (nothing can be placed there) */
	Preview.prototype.updateZones = function() {
		var z = this.parts && this.parts.zones;
		if(!z) return;
		var prev = null, next = null, pag = null, top = null;
		this.obstacles().forEach(function(o) {
			if(o.kind === 'prev') prev = o; else if(o.kind === 'next') next = o; else if(o.kind === 'top') top = o; else if((o.t + o.b) / 2 > 50) pag = o;
		});
		var put = function(cls, box) {
			var el = z.querySelector('.' + cls);
			if(!el) return;
			el.hidden = !box;
			if(box) { el.style.left = box.x + '%'; el.style.top = box.y + '%'; el.style.width = box.w + '%'; el.style.height = box.h + '%'; }
		};
		put('sw-zone-l', prev ? { x: 0, y: 0, w: clamp(prev.r, 0, 100), h: 100 } : null);
		put('sw-zone-r', next ? { x: clamp(next.l, 0, 100), y: 0, w: 100 - clamp(next.l, 0, 100), h: 100 } : null);
		put('sw-zone-t', top ? { x: 0, y: 0, w: 100, h: clamp(top.b, 0, 100) } : null);
		put('sw-zone-b', pag ? { x: 0, y: clamp(pag.t, 0, 100), w: 100, h: 100 - clamp(pag.t, 0, 100) } : null);
	};

	/** Move a box (x, y, w in percent, height hp) out of the arrows and the pagination; resizing only narrows it */
	Preview.prototype.avoidControls = function(box, hp, resize) {
		var obs = this.obstacles();
		for(var pass = 0; pass < 3; pass++) {
			obs.forEach(function(o) {
				// The strip at the top edge: nothing may stand higher than its lower edge
				if(o.kind === 'top') { if(box.y < o.b) box.y = o.b; return; }
				// The pagination bar is a lower limit for the whole width: nothing may stand lower than its top edge
				if(o.kind === 'pag' && (o.t + o.b) / 2 > 50) { if(box.y + hp > o.t) box.y = Math.max(0, o.t - hp); return; }
				if(box.y >= o.b || box.y + hp <= o.t) return; // not level with it
				if(box.x >= o.r || box.x + box.w <= o.l) return;
				if(o.kind === 'pag') {
					box.y = Math.max(0, o.t - hp);
				} else if(o.kind === 'prev') {
					if(resize) return;
					box.x = Math.min(o.r, 100 - box.w);
				} else if(resize) {
					box.w = Math.max(MIN_WIDTH, o.l - box.x);
				} else {
					box.x = Math.max(0, o.l - box.w);
				}
			});
		}
		return box;
	};

	/**
	 * The largest button size (percent) up to the wanted one at which the button stays inside the slide, left of the next arrow and
	 * above the pagination. The button grows from its left edge, so its width and height grow with the size. A button that is
	 * already beyond a limit is not made smaller by this (only the growth is stopped).
	 */
	Preview.prototype.limitButtonSize = function(node, wanted, size0) {
		var p = this.parts, a = node && node.querySelector('.swiper-slide__button');
		if(!p || !p.slide || !a) return wanted;
		var s = p.slide.getBoundingClientRect();
		if(!s.width || !s.height) return wanted;
		var obs = this.obstacles(), size = wanted;
		for(var i = 0; i < 4; i++) {
			p.slide.style.setProperty('--sw-btn-size', String(size / 100));
			var r = a.getBoundingClientRect();
			var l = (r.left - s.left) / s.width * 100, rt = (r.right - s.left) / s.width * 100;
			var t = (r.top - s.top) / s.height * 100, b = (r.bottom - s.top) / s.height * 100;
			var w = rt - l, h = b - t, maxR = 100, maxB = 100;
			if(w <= 0 || h <= 0) break;
			obs.forEach(function(o) {
				if(o.kind === 'next' && t < o.b && b > o.t && l < o.r) maxR = Math.min(maxR, o.l);
				/* the pagination does not limit the growth: afterwards the element is lifted above it */
			});
			var f = 1;
			if(rt > maxR + 0.01) f = Math.min(f, (maxR - l) / w);
			if(b > maxB + 0.01) f = Math.min(f, (maxB - t) / h);
			if(f >= 0.999) break;
			size = Math.max(10, Math.floor(size * f));
		}
		if(wanted > size0) size = Math.max(size, size0);
		else size = wanted;
		p.slide.style.setProperty('--sw-btn-size', String(size / 100));
		return size;
	};

	Preview.prototype.onLoad = function() {
		var self = this;
		var doc = this.iframe.contentDocument;
		if(!doc || !doc.querySelector('.swiper-slide')) return;
		this.doc = doc;
		this.parts = {
			slide: doc.querySelector('.swiper-slide'),
			img: doc.querySelector('.swiper-slide__image'),
			overlay: doc.querySelector('.swiper-slide__overlay'),
			layer: doc.querySelector('.sw-layer'),
			grid: doc.querySelector('.sw-grid'),
			zones: doc.querySelector('.sw-zones')
		};
		this.applyGrid();
		this.bindDrag();
		doc.addEventListener('keydown', function(e) { activeUndo = self; self.undoKey(e) || self.moveKey(e); });
		doc.addEventListener('pointerdown', function() { activeUndo = self; self.userTouched = true; }, true);
		if(window.ResizeObserver) {
			new ResizeObserver(function() { self.fit(); self.refit(); }).observe(doc.body);
		}
		// Fonts and images arrive after the first render: frames and handles are measured again once everything has its final size
		if(doc.fonts && doc.fonts.ready) doc.fonts.ready.then(function() { self.refit(); });
		[150, 500, 1500].forEach(function(ms) { setTimeout(function() { self.refit(); }, ms); });
		this.render(true);
		this.applyEditorBg(true);
	};

	/** Sliders and hidden fields of the button size: they show the size of the view that is shown */
	Preview.prototype.syncSizeUi = function() {
		var n = this.btnSize, mobile = this.view === 'mobile', L = this.cfg.labels || {};
		this.sizeRanges.forEach(function(r) {
			r.value = n;
			var out = r.parentNode.querySelector('output');
			if(out) out.textContent = n + '%';
			var label = r.closest('.SwiperPreview__btnsize');
			label = label && label.querySelector('.SwiperPreview__sublabel');
			if(label) {
				if(!label.hasAttribute('data-base')) label.setAttribute('data-base', label.textContent);
				label.textContent = mobile ? (L.buttonSizeMobile || label.getAttribute('data-base') + ' (mobile)') : (L.buttonSizeDesktop || label.getAttribute('data-base') + ' (desktop)');
			}
		});
		this.el.querySelectorAll('.SwiperPreview__btninherit').forEach(function(b) { b.hidden = !(mobile && this.btnSizeM !== null); }, this);
		if(this.sizeInput) this.sizeInput.value = this.btnSizeD === 100 ? '' : String(this.btnSizeD);
		if(this.sizeInputM) this.sizeInputM.value = this.btnSizeM === null ? '' : String(this.btnSizeM);
	};

	Preview.prototype.setView = function(view) {
		if(view !== 'desktop' && view !== 'mobile') return;
		this.view = view;
		this.devW = null;
		this.syncWidthMenu();
		this.syncSizeUi();
		if(this.panel) this.panel.setAttribute('data-view', view);
		if(this.card) this.card.setAttribute('data-sw-view', view);
		this.placeVis();
		this.placeStyling();
		this.syncViewHidden();
		this.el.querySelectorAll('.SwiperPreview__view').forEach(function(btn) {
			btn.classList.toggle('is-active', btn.getAttribute('data-view') === view);
		});
		this.syncSwap();
		this.render(true);
		// The padding and radius sliders show the size of this view (after the render: a slider that cannot be updated must not stop the view)
		(this.btnSyncs || []).forEach(function(f) { try { f(); } catch(err) { if(window.console) console.warn('SwiperSlider', err); } });
	};

	/** Label of the swap button in the title row of the preview: it names the view it switches to */
	Preview.prototype.syncSwap = function() {
		var b = this.swapBtn, t = b && b.querySelector('.SwiperPreview__swaptext');
		if(!t) return;
		var txt = b.getAttribute(this.view === 'mobile' ? 'data-to-desktop' : 'data-to-mobile') || '';
		t.textContent = txt;
		b.title = txt;
	};

	/** Back to the default layout: desktop reset clears everything, mobile reset only the mobile layout */
	Preview.prototype.reset = function() {
		var self = this;
		Object.keys(this.langW).forEach(function(lang) {
			if(self.view === 'mobile') delete self.langW[lang].mobile;
			else delete self.langW[lang];
		});
		this.saveLangWidths();
		if(this.view === 'mobile') {
			// The own alignment of the mobile view is cleared as well: the mobile view takes the desktop alignment again
			ELEMENTS.forEach(function(name) {
				var f = self.field('input[type="hidden"][name="swiper_alignm_' + self.id + '_' + name + '"]');
				if(!f || f.value === '') return;
				f.value = '';
				['input', 'change'].forEach(function(t) { f.dispatchEvent(new Event(t, { bubbles: true })); });
			});
			// ... and so is the full width of the buttons
			ELEMENTS.forEach(function(name) {
				var h = isBtn(name) ? self.field('input[name="swiper_btnfullh_' + self.id + '_' + name + '"]') : null;
				if(h && h.value !== '0') { h.value = '0'; ['input', 'change'].forEach(function(t) { h.dispatchEvent(new Event(t, { bubbles: true })); }); }
				var f = self.field('input[type="hidden"][name="swiper_btnfull_' + self.id + '_' + name + '"]');
				if(!f || f.value === '') return;
				f.value = '';
				['input', 'change'].forEach(function(t) { f.dispatchEvent(new Event(t, { bubbles: true })); });
			});
			this.sets.mobile = null;
			this.setInputs.mobile.value = '';
			this.groups.mobile = null;
			this.groupInputs.mobile.value = '';
		} else {
			['desktop', 'mobile'].forEach(function(v) {
				this.sets[v] = null;
				this.setInputs[v].value = '';
				this.groups[v] = null;
				this.groupInputs[v].value = '';
			}, this);
		}
		this.render(true);
	};

	/** The per-element layout that is shown in the current view (null = one block) */
	Preview.prototype.effectiveSet = function() {
		if(this.view === 'mobile') {
			if(this.sets.mobile || !this.sets.desktop || !Object.keys(this.dflt).length) return this.sets.mobile || this.sets.desktop;
			return this.mobileDefaults();
		}
		return this.sets.desktop;
	};

	/** The desktop layout with the buttons that have no frame yet at their default position for small screens (bottom center) */
	Preview.prototype.mobileDefaults = function() {
		var out = {};
		ELEMENTS.forEach(function(name, i) {
			var b = this.sets.desktop[name];
			out[name] = this.dflt[name] ? defaultBox(name, i, b, true) : copyBox(b);
		}, this);
		return out;
	};

	/**
	 * When the page is saved with a layout, the buttons that stood at their default position get that position for good:
	 * the alignment (right on the desktop, center on small screens) is saved with them, and so is the layout for small screens
	 */
	Preview.prototype.commitDefaults = function() {
		var names = Object.keys(this.dflt);
		if(!names.length || !this.setInputs) return;
		var d = this.setInputs.desktop.value, m = this.setInputs.mobile.value;
		if(d === '' && m === '') return;
		names.forEach(function(name) {
			var a = this.field('input[type="hidden"][name="swiper_alignel_' + this.id + '_' + name + '"]');
			var am = this.field('input[type="hidden"][name="swiper_alignm_' + this.id + '_' + name + '"]');
			if(a && a.value === '') a.value = 'right';
			if(am && am.value === '') am.value = 'center';
		}, this);
		if(m === '' && this.sets.desktop) this.setInputs.mobile.value = setToString(this.mobileDefaults());
		this.dflt = {};
	};

	/** Position of the single block when no per-element layout exists */
	Preview.prototype.effectiveGroup = function() {
		if(this.view === 'mobile') return this.groups.mobile || this.groups.desktop || this.cfg.legacy;
		return this.groups.desktop || this.cfg.legacy;
	};

	/** Is a language other than the default one shown? (its boxes can have a width of their own) */
	Preview.prototype.langMode = function() {
		var lang = String(this.activeLang());
		return lang !== '0' && lang !== String(this.cfg.defaultLang);
	};

	/** Width the element has in the shown language and view, or null (= the default width) */
	Preview.prototype.langWidth = function(view, name) {
		if(!this.langMode()) return null;
		var l = this.langW[String(this.activeLang())];
		var w = l && l[view] ? parseFloat(l[view][name]) : NaN;
		return isNaN(w) ? null : w;
	};

	/** The box of an element as the shown language displays it (position of the layout, own width of the language) */
	Preview.prototype.langBox = function(view, name, box) {
		var w = this.langWidth(view, name);
		if(w === null) return box;
		return { x: box.x, y: box.y, w: clamp(w, MIN_WIDTH, Math.max(MIN_WIDTH, 100 - box.x)) };
	};

	Preview.prototype.saveLangWidths = function() {
		var out = {};
		Object.keys(this.langW).forEach(function(lang) {
			['desktop', 'mobile'].forEach(function(view) {
				var els = this.langW[lang][view];
				if(!els) return;
				Object.keys(els).forEach(function(name) {
					if(ELEMENTS.indexOf(name) === -1 || isNaN(parseFloat(els[name]))) return;
					if(!out[lang]) out[lang] = {};
					if(!out[lang][view]) out[lang][view] = {};
					out[lang][view][name] = round(els[name]);
				});
			}, this);
		}, this);
		if(this.langInput) this.langInput.value = Object.keys(out).length ? JSON.stringify(out) : '';
	};

	/** Note under the preview: shown while a language other than the default is open */
	Preview.prototype.syncLangNote = function() {
		if(!this.langNote) return;
		var on = this.langMode() && !!this.effectiveSet();
		this.langNote.hidden = !on;
		if(!on) return;
		var tab = this.card.querySelector('.SwiperSlideFields__tab.is-active');
		var name = tab ? tab.textContent.replace(/\s+/g, ' ').trim() : '';
		this.langNote.querySelector('.SwiperPreview__langwtext').textContent = (this.langNote.getAttribute('data-text') || '%s').replace('%s', name);
		var l = this.langW[String(this.activeLang())];
		this.langNote.querySelector('.SwiperPreview__langwreset').hidden = !(l && ((l.desktop && Object.keys(l.desktop).length) || (l.mobile && Object.keys(l.mobile).length)));
	};

	/* ---- values read from the form ---- */

	Preview.prototype.field = function(sel) {
		return this.card.querySelector(sel);
	};

	Preview.prototype.activeLang = function() {
		var tab = this.card.querySelector('.SwiperSlideFields__tab.is-active');
		if(tab) return tab.getAttribute('data-lang');
		var first = this.card.querySelector('.SwiperSlideFields__lang');
		return first ? first.getAttribute('data-lang') : '0';
	};

	/** Value of a headline/text field of one language (CKEditor aware) */
	Preview.prototype.langValue = function(lang, prefix) {
		var wrap = this.card.querySelector('.SwiperSlideFields__lang[data-lang="' + lang + '"]');
		if(!wrap) return '';
		var ta = wrap.querySelector('textarea[name^="' + prefix + '"]');
		if(ta) {
			var inst = window.CKEDITOR && ta.id && CKEDITOR.instances[ta.id];
			if(inst && inst.status === 'ready') return inst.getData();
			return ta.value;
		}
		var hidden = wrap.querySelector('input[name^="' + prefix + '"]');
		return hidden ? hidden.value : '';
	};

	/** Localized value with the same fallback to the default language as the frontend */
	Preview.prototype.localized = function(prefix) {
		var lang = this.activeLang();
		var value = this.langValue(lang, prefix);
		if(isEmptyHtml(value) && String(lang) !== String(this.cfg.defaultLang)) {
			value = this.langValue(this.cfg.defaultLang, prefix);
		}
		return value;
	};

	/** Values of one button row of the form (label of the active language, else of the default language) */
	Preview.prototype.readButtonRow = function(row) {
		var lang = this.activeLang();
		var defaultLang = this.cfg.defaultLang;
		var label = '';
		[lang, defaultLang].some(function(l) {
			var input = row.querySelector('.SwiperButtons__langline[data-lang="' + l + '"] .SwiperButtons__labelinput');
			label = input ? input.value.trim() : '';
			return label !== '';
		});
		// Own label of the mobile view (this language only; empty = the normal label)
		var mIn = row.querySelector('.SwiperButtons__langline[data-lang="' + lang + '"] .SwiperButtons__labelinputm');
		var labelM = mIn ? mIn.value.trim() : '';
		// The styling area of the selected button is moved into the settings panel: its fields are still part of this row
		var moved = (this.movedStyling || []).filter(function(m) { return m.box && m.parent && row.contains(m.parent) && !row.contains(m.box); }).map(function(m) { return m.box; });
		var find = function(sel) {
			var el = row.querySelector(sel);
			for(var i = 0; !el && i < moved.length; i++) el = moved[i].querySelector(sel);
			return el;
		};
		var cls = find('input[name$="[class]"]');
		var icon = find('.SwiperIcon__value');
		var iconPos = find('select[name$="[iconPos]"]');
		var v = {};
		row.querySelectorAll('.SwiperStyling__val').forEach(function(i) { v[i.getAttribute('data-k')] = i.value; });
		moved.forEach(function(box) { box.querySelectorAll('.SwiperStyling__val').forEach(function(i) { v[i.getAttribute('data-k')] = i.value; }); });
		return { label: label, labelM: labelM, cls: cls ? cls.value : '', icon: icon ? icon.value : '', iconPos: iconPos ? iconPos.value : 'before', v: v };
	};

	Preview.prototype.collect = function() {
		var lang = this.activeLang();
		var defaultLang = this.cfg.defaultLang;
		var id = this.id;
		var buttons = [];

		// The n-th button row is the element btn<n>
		this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row').forEach(function(row, i) {
			var b = this.readButtonRow(row);
			b.name = 'btn' + (i + 1);
			if(b.label !== '') buttons.push(b);
		}, this);

		var overlay = this.field('input[name="swiper_overlay_' + id + '"]');
		var aligns = {}, alignsM = {}, fullM = {};
		ELEMENTS.forEach(function(name) {
			if(isBtn(name) && this.isFull(name)) fullM[name] = true;
			var base = 'input[name="swiper_alignel_' + id + '_' + name + '"]';
			var r = this.field(base + ':checked') || this.field(base + '[type="hidden"]');
			aligns[name] = r && /^(left|center|right)$/.test(r.value) ? r.value : 'left';
			var rm = this.field('input[type="hidden"][name="swiper_alignm_' + id + '_' + name + '"]');
			if(rm && /^(left|center|right)$/.test(rm.value)) alignsM[name] = rm.value;
		}, this);
		var blocks = {};
		ELEMENTS.forEach(function(name) {
			if(!isBtn(name) && !isImg(name) && !isIco(name)) blocks[name] = this.localized('swiper_' + name);
		}, this);
		var icons = {};
		ELEMENTS.forEach(function(name) {
			if(isIco(name)) { var ic = this.readIcon(name); if(ic) icons[name] = ic; }
		}, this);
		return {
			icons: icons,
			blocks: blocks,
			buttons: buttons,
			overlay: overlay ? parseInt(overlay.value, 10) || 0 : 0,
			aligns: aligns,
			alignsM: alignsM,
			fullM: fullM
		};
	};

	/* ---- rendering ---- */

	/** Markup of the three elements (empty string when an element has no content) */
	Preview.prototype.elementHtml = function(v) {
		var out = {};
		var self = this;
		ELEMENTS.forEach(function(name) {
			if(isBtn(name)) return;
			if(isIco(name)) {
				// An icon element: the icon fills the box (size = width of the box)
				var ic = v.icons && v.icons[name];
				var svg = ic ? this.iconElementSvg(ic) : '';
				out[name] = svg ? '<div class="swiper-slide__icon-el swiper-slide__align-' + this.alignOf(v, name) + this.dimClass(name) + '" data-el="' + name + '" style="' + this.blockVars(name) + '"><span class="swiper-slide__iconbox' + (ic.cls ? ' ' + esc(ic.cls) : '') + '"' + (ic.color ? ' style="color:' + ic.color + ';"' : '') + '>' + svg + '</span></div>' : '';
				return;
			}
			if(isImg(name)) {
				// An image element: the picture fills the box (size = width of the box)
				var url = this.blockImageUrl(name);
				out[name] = url ? '<div class="swiper-slide__image swiper-slide__align-' + this.alignOf(v, name) + this.dimClass(name) + '" data-el="' + name + '" style="' + this.blockVars(name) + '"><img class="swiper-slide__bimg' + (this.isOwnImage(name) ? ' ' + esc(this.imageClass(name)) : '') + '" src="' + esc(url) + '" alt=""></div>' : '';
				return;
			}
			var html = cleanHtml(v.blocks[name] || '', true);
			var bi = this.blockIconHtml(name);
			var blank = isEmptyHtml(html) && !bi.html;
			out[name] = blank ? '' :
				'<div class="swiper-slide__block' + (this.isOwnBlock(name) ? ' ' + esc(this.blockClass(name)) : '') + ' swiper-slide__align-' + this.alignOf(v, name) + this.dimClass(name) + this.shapeClass(name) + '" data-el="' + name + '" style="' + this.blockVars(name) + '">' + this.shapeSvg(name) + (bi.side ? bi.html + '<div class="swiper-slide__btext">' + html + '</div>' : (bi.after ? '' : bi.html) + html + (bi.after ? bi.html : '')) + '</div>';
		}, this);
		// Every button is an element of its own
		ELEMENTS.forEach(function(name) {
			if(isBtn(name)) out[name] = '';
		});
		v.buttons.forEach(function(b) {
			if(out[b.name] === undefined) return;
			var own = (b.cls || '').trim() !== ''; // CSS classes of its own: the admin settings do not apply
			var scaled = false; // buttons: the zoom of the small view replaces the mobile text size
			// Shadow colour and opacity also on the row (the drop-shadow of the cut-out forms sits there)
			var rowSh = '';
			if(!own && b.v) {
				if(normalizeColor(b.v.shC)) rowSh += '--sw-b-shc:' + normalizeColor(b.v.shC) + ';';
				if(b.v.shA !== '' && b.v.shA !== undefined) rowSh += '--sw-b-sha:' + parseInt(b.v.shA, 10) + ';';
				[['shX', 'x'], ['shY', 'y'], ['shB', 'b']].forEach(function(t) { if(b.v[t[0]] !== '' && b.v[t[0]] !== undefined) rowSh += '--sw-b-sh' + t[1] + ':' + parseInt(b.v[t[0]], 10) + 'px;'; });
			}
			var fs = rowSh ? ' style="' + rowSh + '"' : '';
			if(self.view === 'mobile' && v.fullM && v.fullM[b.name]) {
				var hf = self.field('input[name="swiper_btnfullh_' + self.id + '_' + b.name + '"]');
				var hv = hf ? parseInt(hf.value, 10) || 0 : 0;
				var fh = (hv < 0 ? 1.5 * (1 + hv / 100) : 1.5 + hv / 100 * 3.5).toFixed(2);
				fs = ' style="' + rowSh + '--sw-b-fh:' + fh + ';"';
			}
			out[b.name] = '<div class="swiper-slide__buttons swiper-slide__align-' + self.alignOf(v, b.name) + (self.view === 'mobile' && v.fullM && v.fullM[b.name] ? ' swiper-slide__buttons--full-m' : '') + (own ? ' sw-own swiper-slide__buttons--own' : '') + self.dimClass(b.name) + '" data-el="' + b.name + '"' + fs + '>' + self.buttonHtml(b) + '</div>';
		});
		return out;
	};

	/** Settings of an icon element from its row in the form: { icon, color, sw } or null when no icon was chosen */
	Preview.prototype.readIcon = function(name) {
		var row = this.card.querySelector('.SwiperIcons__row[data-n="' + name.slice(3) + '"]');
		var val = row && row.querySelector('.SwiperIcon__value');
		if(!val || !val.value) return null;
		var col = row.querySelector('.SwiperIcons__colorinput');
		var sw = row.querySelector('.SwiperIcons__sw');
		var cl = row.querySelector('.SwiperIcons__class');
		var cls = cl ? cl.value.trim() : '';
		// CSS classes of its own: styled by these classes only
		return { icon: val.value, cls: cls, color: cls ? '' : (col ? col.value : ''), sw: cls || !sw ? 2 : (parseFloat(sw.value) || 2) };
	};

	/** Markup of the icon of an icon element (same as the frontend) */
	Preview.prototype.iconElementSvg = function(ic) {
		var icons = (window.SwiperSliderModule || {}).icons;
		var data = icons && icons.data && Object.prototype.hasOwnProperty.call(icons.data, ic.icon) ? icons.data[ic.icon] : null;
		if(!data) {
			if(icons && !icons.data && !this.iconsRequested) {
				this.iconsRequested = true;
				var self = this;
				icons.load(function() { self.render(true); });
			}
			return '';
		}
		return icons.markup(data, 'swiper-slide__iconsvg', ic.sw);
	};

	/** Markup of one button (same classes as the frontend) */
	Preview.prototype.buttonHtml = function(b) {
		var self = this;
		{
			var extra = (b.cls || '').split(/\s+/).filter(function(c) { return /^[-!]?[A-Za-z0-9_][A-Za-z0-9_@:\/.%\[\]()!#=,+*-]{0,79}$/.test(c); }).join(' ');
			var icons = (window.SwiperSliderModule || {}).icons;
			var svg = '';
			if(b.icon && icons) {
				svg = icons.svg(b.icon);
				if(!svg && !icons.data && !self.iconsRequested) {
					// The icon list is loaded on demand; draw again when it is there
					self.iconsRequested = true;
					icons.load(function() { self.render(true); });
				}
			}
			var label = esc(self.view === 'mobile' && b.labelM ? b.labelM : b.label);
			if(svg) label = b.iconPos === 'after' ? label + svg : svg + label;
			var fw = '';
			var own = (b.cls || '').trim() !== ''; // CSS classes of its own: styled by these classes only, no inline style
			var cv = own ? {} : (b.v || {}), vars = '';
			var rgb = function(hex) { return parseInt(hex.slice(1, 3), 16) + ',' + parseInt(hex.slice(3, 5), 16) + ',' + parseInt(hex.slice(5, 7), 16); };
			if(normalizeColor(cv.bg)) vars += '--sw-b-bg:rgba(' + rgb(normalizeColor(cv.bg)) + ',' + ((cv.bgA === '' || cv.bgA === undefined ? 100 : parseInt(cv.bgA, 10)) / 100) + ');';
			if(normalizeColor(cv.bg) && normalizeColor(cv.bgG)) {
				vars += '--sw-b-bg2:rgba(' + rgb(normalizeColor(cv.bgG)) + ',' + ((cv.bgA === '' || cv.bgA === undefined ? 100 : parseInt(cv.bgA, 10)) / 100) + ');';
				vars += '--sw-b-bgd:' + (cv.bgD === '' || cv.bgD === undefined ? 0 : parseInt(cv.bgD, 10)) + 'deg;';
			}
			if(cv.bgP !== '' && cv.bgP !== undefined) vars += '--sw-b-pad:' + padCss(cv.bgP) + ';';
			if(cv.bgPX !== '' && cv.bgPX !== undefined) vars += '--sw-b-padx:' + padCss(cv.bgPX) + ';';
			if(cv.sp === 'pill') vars += '--sw-b-rad:999px;';
			else if(cv.sp === 'chev' || cv.sp === 'notl' || cv.sp === 'notr') vars += '--sw-b-sp:' + cv.sp + ';';
			if(cv.sp !== 'pill' && cv.bgR !== '' && cv.bgR !== undefined) vars += '--sw-b-rad:' + parseInt(cv.bgR, 10) + 'px;';
			if(cv.bdW !== '' && cv.bdW !== undefined) vars += '--sw-b-bdw:' + parseInt(cv.bdW, 10) + 'px;';
			if(cv.bdS === 'dashed' || cv.bdS === 'dotted' || cv.bdS === 'double') vars += '--sw-b-bds:' + cv.bdS + ';';
			if(cv.ls !== '' && cv.ls !== undefined && parseInt(cv.ls, 10)) vars += '--sw-b-ls:' + parseInt(cv.ls, 10) + 'px;';
			if(/^(400|500|600|700|800)$/.test(cv.fw)) vars += '--sw-b-fw:' + cv.fw + ';';
			if(cv.tt === 'uppercase') vars += '--sw-b-tt:uppercase;';
			if(cv.sh === 'soft' || cv.sh === 'hard') vars += '--sw-b-sh:' + cv.sh + ';';
			if(TEXT_SHADOWS.indexOf(cv.ts) >= 0) {
				vars += '--sw-b-ts:' + cv.ts + ';';
				[['tsx', 'x', 'px'], ['tsy', 'y', 'px'], ['tsb', 'b', 'px'], ['tsa', 'a', '']].forEach(function(t) { if(cv[t[0]] !== '' && cv[t[0]] !== undefined) vars += '--sw-b-ts' + t[1] + ':' + parseInt(cv[t[0]], 10) + t[2] + ';'; });
				if(normalizeColor(cv.tsC)) vars += '--sw-b-tsc:' + normalizeColor(cv.tsC) + ';';
			}
			[['z', '--sw-b-z'], ['zm', '--sw-b-zm']].forEach(function(t) {
				var zv = parseInt(cv[t[0]], 10);
				if(zv && zv !== 100) vars += t[1] + ':' + (clamp(zv, 50, 300) / 100) + ';';
			});
			if(cv.shA !== '' && cv.shA !== undefined) vars += '--sw-b-sha:' + parseInt(cv.shA, 10) + ';';
			[['shX', 'x'], ['shY', 'y'], ['shB', 'b']].forEach(function(t) { if(cv[t[0]] !== '' && cv[t[0]] !== undefined) vars += '--sw-b-sh' + t[1] + ':' + parseInt(cv[t[0]], 10) + 'px;'; });
			if(cv.isz !== '' && cv.isz !== undefined) vars += '--sw-b-isz:' + (Math.round(parseInt(cv.isz, 10) * 1.15) / 100) + 'em;'; // 100 % = the default icon size (1.15em)
			if(cv.isw !== '' && cv.isw !== undefined) vars += '--sw-b-isw:' + (parseInt(cv.isw, 10) / 50) + ';';
			if(normalizeColor(cv.icC)) vars += '--sw-b-icc:' + normalizeColor(cv.icC) + ';';
			if(normalizeColor(cv.icH)) vars += '--sw-b-ich:' + normalizeColor(cv.icH) + ';';
			if(/^(soft|hard|glow|lift)$/.test(cv.ics) && svg) {
				vars += '--sw-b-ics:' + cv.ics + ';';
				[['icsx', 'x', 'px'], ['icsy', 'y', 'px'], ['icsb', 'b', 'px'], ['icsa', 'a', '']].forEach(function(t) { if(cv[t[0]] !== '' && cv[t[0]] !== undefined) vars += '--sw-b-ics' + t[1] + ':' + parseInt(cv[t[0]], 10) + t[2] + ';'; });
				if(normalizeColor(cv.icsC)) vars += '--sw-b-icsc:' + normalizeColor(cv.icsC) + ';';
			}
			if(/^(rotate|spin|grow|pulse|bounce|shake|wiggle|flip|glow)$/.test(cv.ia) && svg) {
				vars += '--sw-b-ia:' + cv.ia + ';';
				if(cv.iaD !== '' && cv.iaD !== undefined) vars += '--sw-b-iad:' + parseInt(cv.iaD, 10) + 'ms;';
			}
			if(cv.ig !== '' && cv.ig !== undefined) vars += '--sw-b-ig:' + igEm(cv.ig) + 'em;';
			if(cv.tr !== '' && cv.tr !== undefined) vars += '--sw-b-tr:' + parseInt(cv.tr, 10) + 'ms;';
			if(normalizeColor(cv.shC)) vars += '--sw-b-shc:' + normalizeColor(cv.shC) + ';';
			if(normalizeColor(cv.bdC)) vars += '--sw-b-bdc:' + normalizeColor(cv.bdC) + ';';
			if(normalizeColor(cv.bdH)) vars += '--sw-b-bdh:' + normalizeColor(cv.bdH) + ';';
			if(cv.ff && /^[A-Za-z0-9 ,'_\-]+$/.test(cv.ff)) vars += '--sw-b-ff:' + cv.ff + ';';
			[['fg', '--sw-b-fg'], ['fgH', '--sw-b-fgh'], ['bgH', '--sw-b-bgh']].forEach(function(t) { if(normalizeColor(cv[t[0]])) vars += t[1] + ':' + normalizeColor(cv[t[0]]) + ';'; });
			return '<a class="swiper-slide__button' + (own ? ' swiper-slide__button--own' : '') + (svg ? ' swiper-slide__button--icon' : '') + (fw ? ' ' + fw : '') + (extra ? ' ' + extra : '') + '"' + (vars ? ' style="' + vars + '"' : '') + '>' + label + '</a>';
		}
	};

	/** Alignment (left, center, right) of an element in the collected form values */
	Preview.prototype.alignOf = function(v, name) {
		// The mobile view has its own alignment where one was set
		var m = this.view === 'mobile' && v.alignsM && v.alignsM[name];
		if(m && /^(left|center|right)$/.test(m)) return m;
		var a = v.aligns && v.aligns[name];
		if(/^(left|center|right)$/.test(a)) return a;
		// A button at its default position: right on the desktop, center on small screens
		if(this.dflt && this.dflt[name]) return this.view === 'mobile' ? 'center' : 'right';
		return 'left';
	};

	/** Elements hidden in the current view stay visible (so they can still be moved) but are shown faded */
	Preview.prototype.dimClass = function(name) {
		var h = this.hide[name];
		return h && h[this.view] ? ' sw-dim' : '';
	};

	/** URL of the image of a block for the active language (a file chosen but not yet saved, else the saved one; default language as fallback) */
	Preview.prototype.blockImageUrl = function(name) {
		var lang = String(this.activeLang()), def = String(this.cfg.defaultLang || 0);
		var langs = lang === def ? [lang] : [lang, def];
		for(var i = 0; i < langs.length; i++) {
			var k = name + ':' + langs[i];
			if(this.bImgNew[k]) return this.bImgNew[k];
			if(this.bImgDel[k]) continue;
			var saved = this.cfg.blockImages && this.cfg.blockImages[name] ? this.cfg.blockImages[name][langs[i]] : '';
			if(saved) return saved;
		}
		return '';
	};

	/** Icon above / before the text of a block (same markup as the frontend) */
	Preview.prototype.blockIconHtml = function(name) {
		var bg = this.bgs[name], none = { html: '', after: false, side: false };
		if(!bg || !bg.i) return none;
		var icons = (window.SwiperSliderModule || {}).icons;
		var svg = icons ? icons.svg(bg.i) : '';
		if(!svg) {
			if(icons && !icons.data && !this.iconsRequested) {
				this.iconsRequested = true;
				var self = this;
				icons.load(function() { self.render(true); });
			}
			return none;
		}
		var st = '';
		if(this.isOwnBlock(name)) bg = { ip: bg.ip }; // CSS classes of its own: the icon is styled by them (its position stays)
		if(bg.isz !== undefined) st += '--sw-bi-sz:' + (bg.isz / 100) + 'em;';
		if(bg.ig !== undefined) st += '--sw-bi-g:' + bg.ig + 'px;';
		if(bg.iw !== undefined) st += '--sw-bi-w:' + (bg.iw / 50) + ';';
		if(bg.ic) st += '--sw-bi-c:' + bg.ic + ';';
		var pos = bg.ip === 'below' || bg.ip === 'left' || bg.ip === 'right' ? bg.ip : 'above';
		return { html: '<div class="swiper-slide__bicon swiper-slide__bicon--' + pos + '"' + (st ? ' style="' + st + '"' : '') + '>' + svg + '</div>', after: pos === 'below', side: pos === 'left' || pos === 'right' };
	};

	/** Inline CSS custom properties of a text block: background box and mobile text size (same as the frontend) */
	/** Shape of a text block (same classes and SVG as SwiperSliderShapes in PHP) */
	Preview.prototype.shapeOf = function(name) {
		if(this.isOwnBlock(name)) return null;
		var bg = this.bgs[name], shapes = this.cfg.shapes || {};
		return bg && bg.c && bg.sp && shapes[bg.sp] ? shapes[bg.sp] : null;
	};
	/** Forms with a rectangular text area keep the alignment of the text, the others always center it */
	var FREE_SHAPES = ['pill', 'bubble', 'bubble-r', 'banner'];
	Preview.prototype.shapeCentered = function(name) {
		var bg = this.bgs[name];
		return !!(this.shapeOf(name) && FREE_SHAPES.indexOf(bg.sp) < 0);
	};
	Preview.prototype.shapeClass = function(name) {
		var sh = this.shapeOf(name);
		if(!sh) return '';
		return ' swiper-slide__shape swiper-slide__shape--' + this.bgs[name].sp + (sh.kind === 'css' ? '' : ' swiper-slide__shape--svg') + (this.shapeCentered(name) ? ' swiper-slide__shape--center' : '');
	};
	Preview.prototype.shapeSvg = function(name) {
		var sh = this.shapeOf(name);
		if(!sh || sh.kind === 'css') return '';
		var bg = this.bgs[name];
		function rgba(hex) { return 'rgba(' + parseInt(hex.slice(1, 3), 16) + ',' + parseInt(hex.slice(3, 5), 16) + ',' + parseInt(hex.slice(5, 7), 16) + ',' + (bg.a / 100) + ')'; }
		var fill = rgba(bg.c), defs = '';
		if(bg.g) {
			var id = 'swgp' + name, a = (bg.gd !== undefined ? bg.gd : 0) * Math.PI / 180, dx = Math.sin(a) / 2, dy = -Math.cos(a) / 2;
			defs = '<defs><linearGradient id="' + id + '" x1="' + (0.5 - dx).toFixed(3) + '" y1="' + (0.5 - dy).toFixed(3) + '" x2="' + (0.5 + dx).toFixed(3) + '" y2="' + (0.5 + dy).toFixed(3) + '"><stop offset="0" stop-color="' + fill + '"/><stop offset="1" stop-color="' + rgba(bg.g) + '"/></linearGradient></defs>';
			fill = 'url(#' + id + ')';
		}
		var stroke = '';
		if(bg.bw > 0) {
			stroke = ' stroke="' + (bg.bc || 'currentColor') + '" stroke-width="' + bg.bw + '" stroke-linejoin="round" vector-effect="non-scaling-stroke"';
			if(bg.bs === 'dashed') stroke += ' stroke-dasharray="' + Math.round(bg.bw * 3 + 3) + ' ' + Math.round(bg.bw * 2 + 3) + '"';
			else if(bg.bs === 'dotted') stroke += ' stroke-dasharray="0.1 ' + Math.round(bg.bw * 2 + 2) + '" stroke-linecap="round"';
		}
		return '<svg class="swiper-slide__shapesvg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + sh.w + ' ' + sh.h + '" preserveAspectRatio="' + (sh.kind === 'fixed' ? 'xMidYMid meet' : 'none') + '" aria-hidden="true" focusable="false">' + defs + '<path d="' + sh.d + '" fill="' + fill + '"' + stroke + '/></svg>';
	};

	Preview.prototype.blockVars = function(name) {
		var style = '';
		if((isIco(name) && this.isOwnIcon(name)) || (isImg(name) && this.isOwnImage(name)) || this.isOwnBlock(name)) return style;
		var bg = this.bgs[name];
		if(hasBox(bg)) {
			if(bg.c) {
				var r = parseInt(bg.c.slice(1, 3), 16), g = parseInt(bg.c.slice(3, 5), 16), b = parseInt(bg.c.slice(5, 7), 16);
				style += '--sw-bg:rgba(' + r + ',' + g + ',' + b + ',' + (bg.a / 100) + ');';
				if(bg.g) {
					var g2 = bg.g;
					style += '--sw-bg2:rgba(' + parseInt(g2.slice(1, 3), 16) + ',' + parseInt(g2.slice(3, 5), 16) + ',' + parseInt(g2.slice(5, 7), 16) + ',' + (bg.a / 100) + ');' + (bg.gd !== undefined ? '--sw-bgd:' + bg.gd + 'deg;' : '');
				}
			} else {
				style += '--sw-bg:rgba(0,0,0,0);'; // only a border or a shadow
			}
			// An image has no padding and no rounded corners until they are set
			style += '--sw-pad:' + ((bg.p !== undefined ? bg.p : (isImg(name) || isIco(name) ? 0 : this.cfg.bgPad)) / 16) + 'em;--sw-rad:' + (bg.r !== undefined ? bg.r : (isImg(name) || isIco(name) ? 0 : this.cfg.bgRad)) + 'px;' + (bg.px !== undefined ? '--sw-padx:' + (bg.px / 16) + 'em;' : '');
			if(bg.bw > 0) style += '--sw-bdw:' + bg.bw + 'px;' + (bg.bc ? '--sw-bdc:' + bg.bc + ';' : '') + (bg.bs ? '--sw-bds:' + bg.bs + ';' : '');
			if(bg.sh) style += '--sw-sh:' + bg.sh + ';' + (bg.sa !== undefined ? '--sw-sha:' + bg.sa + ';' : '') + (bg.sx !== undefined ? '--sw-shx:' + bg.sx + 'px;' : '') + (bg.sy !== undefined ? '--sw-shy:' + bg.sy + 'px;' : '') + (bg.sb !== undefined ? '--sw-shb:' + bg.sb + 'px;' : '') + (bg.sc ? '--sw-shc:' + bg.sc + ';' : '');
		}
		// Text shadow of a text block (the whole text)
		if(bg && bg.ts && /^blk\d+$/.test(name)) {
			style += '--sw-ts:' + bg.ts + ';';
			['x', 'y', 'b'].forEach(function(k) { if(bg['ts' + k] !== undefined) style += '--sw-ts-' + k + ':' + bg['ts' + k] + 'px;'; });
			if(bg.tsa !== undefined) style += '--sw-ts-a:' + bg.tsa + ';';
			if(bg.tsc) style += '--sw-ts-c:' + bg.tsc + ';';
		}
		if(bg && bg.rot) style += '--sw-rot:' + bg.rot + 'deg;';
		if(bg && isIco(name)) {
			if(bg.ish) style += '--sw-ish:' + bg.ish + ';';
			if(bg.pd !== undefined) style += '--sw-icp:' + bg.pd + '%;';
		}
		if(bg && bg.ics && isIco(name)) {
			style += '--sw-ics:' + bg.ics + ';';
			['icsx', 'icsy', 'icsb'].forEach(function(k) { if(bg[k] !== undefined) style += '--sw-' + k + ':' + bg[k] + 'px;'; });
			if(bg.icsa !== undefined) style += '--sw-icsa:' + bg.icsa + ';';
			if(bg.icsc) style += '--sw-icsc:' + bg.icsc + ';';
		}
		if(bg && (bg.z || bg.zm)) style += '--sw-z:' + ((bg.z || 100) / 100) + ';' + (bg.zm ? '--sw-zm:' + (bg.zm / 100) + ';' : '');
		if(this.scales[name] !== undefined && !/^blk\d+$/.test(name)) style += '--sw-fs:' + this.scales[name] + ';'; // text blocks use the zoom of the small view instead
		var t = this.mtype[name];
		if(t && t.lh !== undefined) style += '--sw-m-lh:' + t.lh + ';';
		if(t && t.ls !== undefined) style += '--sw-m-ls:' + t.ls + 'em;';
		return style;
	};

	/** Name of the element a mobile text host belongs to (text blocks: data-el; buttons: position of the row) */
	Preview.prototype.mobileName = function(host) {
		var el = host.getAttribute('data-el');
		if(el) return el;
		var row = host.closest('.SwiperButtons__row');
		var list = row && row.parentNode ? Array.prototype.slice.call(row.parentNode.children).filter(function(c) { return c.classList.contains('SwiperButtons__row'); }) : [];
		var i = list.indexOf(row);
		return i < 0 ? '' : 'btn' + (i + 1);
	};

	/**
	 * Line height / letter spacing the text of a block has without any setting of the block (the middle of the slider), measured in the preview
	 */
	Preview.prototype.typeNatural = function(name, key) {
		var layer = this.parts && this.parts.layer;
		var node = layer ? layer.querySelector('[data-el="' + name + '"]') : null;
		if(!node) return this.typeBase(name, key);
		var els = [node], b = node.querySelector('.swiper-slide__block');
		if(b) els.push(b);
		var saved = [];
		els.forEach(function(el) {
			['--sw-m-lh', '--sw-m-ls'].forEach(function(prop) {
				var v = el.style.getPropertyValue(prop);
				if(v) { saved.push([el, prop, v]); el.style.removeProperty(prop); }
			});
		});
		var out;
		try { out = this.typeBase(name, key); }
		finally { saved.forEach(function(x) { x[0].style.setProperty(x[1], x[2]); }); }
		return out;
	};

	/**
	 * Slider for line spacing / letter spacing of a text block, like the other sliders: the middle is the normal value ("Auto"),
	 * to the left it gets smaller, to the right bigger. store() returns the object name => {lh, ls}; save() writes it into the
	 * hidden field and redraws. opts.layout: 'row' (settings panel of the mobile view) or 'label' (styling group).
	 */
	Preview.prototype.typeControl = function(opts) {
		var self = this, L = this.cfg.labels || {};
		var key = opts.key, name = opts.name, digits = key === 'ls' ? 3 : 2;
		var span = key === 'ls' ? 0.2 : 1; // distance of the ends of the slider from the normal value
		var group = document.createElement('div');
		group.className = 'SwiperPreview__stepper SwiperType';
		group.setAttribute('data-key', key);
		var range = document.createElement('input');
		range.type = 'range';
		range.min = String(-span); range.max = String(span); range.step = String(opts.step); range.value = '0';
		var out = document.createElement('output');
		if(opts.layout === 'row') {
			group.classList.add('SwiperPreview__scalerow');
			var cap = document.createElement('span');
			cap.className = 'SwiperPreview__scalelabel';
			cap.textContent = opts.label;
			group.appendChild(cap);
			var lab = document.createElement('label');
			lab.appendChild(range); lab.appendChild(out);
			group.appendChild(lab);
		} else {
			var lab2 = document.createElement('label');
			lab2.appendChild(document.createTextNode(opts.label + ' '));
			lab2.appendChild(range); lab2.appendChild(out);
			group.appendChild(lab2);
		}
		var hint = document.createElement('small');
		hint.className = 'SwiperMobHint';
		hint.textContent = opts.hint || '';
		group.appendChild(hint);
		var base = 0;
		range.addEventListener('input', function() {
			var d = Math.round(parseFloat(range.value) / opts.step) * opts.step;
			var store = opts.store();
			var row = store[name] || (store[name] = {});
			if(Math.abs(d) < opts.step / 2) delete row[key]; // the middle = normal value
			else row[key] = Math.round(clamp(base + d, opts.min, opts.max) * 1000) / 1000;
			opts.save();
		});
		// Double click: back to the middle
		range.addEventListener('dblclick', function() {
			var row = opts.store()[name];
			if(row) delete row[key];
			opts.save();
		});
		group._sync = function() {
			var row = opts.store()[name];
			var has = !!row && row[key] !== undefined;
			base = self.typeNatural(name, key);
			range.value = has ? String(Math.round((row[key] - base) / opts.step) * opts.step) : '0';
			out.textContent = has ? Number(row[key]).toFixed(digits) + (key === 'ls' ? 'em' : '') : (L.auto || 'Auto');
			group.classList.toggle('is-auto', !has);
		};
		group._sync();
		return group;
	};

	/** Fill the empty "mobile text" areas of the Text tabs (also those of text blocks / buttons added later) */
	Preview.prototype.fillMobile = function() {
		var self = this;
		if(!this.card) return;
		var L = this.cfg.labels || {};
		this.card.querySelectorAll('.SwiperStyling__mobile:not([data-filled])').forEach(function(host) {
			host.setAttribute('data-filled', '1');
			if(/^blk\d+$/.test(host.getAttribute('data-el') || '')) {
				// Text blocks: the zoom of the small view replaces the mobile text size
				var zwrap = document.createElement('div');
				zwrap.className = 'SwiperPreview__scalerow';
				var zlabel = document.createElement('label');
				zlabel.appendChild(document.createTextNode((L.mobZoom || 'Zoom') + ' '));
				zlabel.insertAdjacentHTML('beforeend', '<input type="range" class="SwiperPreview__mzoom" min="-100" max="100" step="2"><output></output>');
				zwrap.appendChild(zlabel);
				zlabel.querySelector('input').addEventListener('input', function(e) {
					var name = self.mobileName(host), bg = self.bgs[name] || {};
					var v = posToZoom(parseInt(e.target.value, 10), name);
					self.boxSet(name, { zm: v === 100 ? null : v }); // 100 % = no own value
				});
				zlabel.querySelector('input').addEventListener('change', function() {
					if(self.normTimer) { clearTimeout(self.normTimer); self.normTimer = 0; }
					self.normalizeBoxed('mobile');
				});
				var zh = document.createElement('small');
				zh.className = 'SwiperMobHint';
				zh.textContent = L.hintZoom || 'Size of the whole element on small screens only.';
				zwrap.appendChild(zh);
				host.appendChild(zwrap);
				return;
			}
			if(isBtn(self.mobileName(host))) { host.classList.add('sw-cv-off'); return; } // buttons: the zoom group replaces the text size
			var wrap = document.createElement('div');
			wrap.className = 'SwiperPreview__scalerow';
			var label = document.createElement('label');
			label.appendChild(document.createTextNode((L.mobileSize || 'Mobile text size') + ' '));
			label.insertAdjacentHTML('beforeend', '<input type="range" class="SwiperPreview__scalerange" min="10" max="100" step="5"><output></output>');
			var range = label.querySelector('input');
			wrap.appendChild(label);
			range.addEventListener('input', function() {
				var name = self.mobileName(host);
				if(!name) return;
				self.scales[name] = parseInt(range.value, 10) / 100;
				self.scaleInput.value = scalesToString(self.scales);
				self.syncScaleUi();
				self.render(true);
			});
			var def = document.createElement('button');
			def.type = 'button';
			def.className = 'SwiperPreview__scalereset';
			def.textContent = L.sizeDefault || 'Default';
			def.addEventListener('click', function(e) {
				e.preventDefault();
				delete self.scales[self.mobileName(host)];
				self.scaleInput.value = scalesToString(self.scales);
				self.syncScaleUi();
				self.render(true);
			});
			var hint = function(txt) { var h = document.createElement('small'); h.className = 'SwiperMobHint'; h.textContent = txt; return h; };
			wrap.appendChild(hint(L.hintText || 'Changes the text size on small screens only.'));
			host.appendChild(wrap); // the "Reset" button of the group replaces the "Default" button
			range.setAttribute('data-host', '1');

			// Mobile line spacing and letter spacing of the text blocks (+/- steps from the value the block has now)
			if(!/^blk\d+$/.test(host.getAttribute('data-el') || '')) { self.syncScaleUi(); return; }
			var name = host.getAttribute('data-el');
			var rows = document.createElement('div');
			rows.className = 'SwiperPreview__typerow';
			[['lh', L.mobileLh || 'Mobile line spacing', 0.05, 0.8, 3, L.hintLh || 'Distance between the lines on small screens. Auto keeps the normal value.'], ['ls', L.mobileLs || 'Mobile letter spacing', 0.01, -0.2, 0.5, L.hintLs || 'Distance between the letters on small screens. Auto keeps the normal value.']].forEach(function(def2) {
				rows.appendChild(self.typeControl({
					key: def2[0], label: def2[1], step: def2[2], min: def2[3], max: def2[4], hint: def2[5], name: name, layout: 'label',
					store: function() { return self.mtype; },
					save: function() {
						Object.keys(self.mtype).forEach(function(n) { if(!Object.keys(self.mtype[n]).length) delete self.mtype[n]; });
						if(self.mtypeInput) self.mtypeInput.value = Object.keys(self.mtype).length ? JSON.stringify(self.mtype) : '';
						self.syncScaleUi();
						self.render(true);
					}
				}));
			});
			host.appendChild(rows);
			self.syncScaleUi();
		});
	};

	/** Show the background and text size controls of the text blocks that have content only */
	/** Fill the settings panel: slide settings row, mobile text size and tools (reset, remove) per element */
	/** Row with the "Reset" button of a group of the mobile settings */
	Preview.prototype.mobReset = function(fn) {
		var L = this.cfg.labels || {};
		var tools = document.createElement('div');
		tools.className = 'SwiperMobGroup__tools';
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'SwiperMobGroup__reset';
		b.textContent = L.mobReset || 'Reset';
		b.addEventListener('click', function(e) { e.preventDefault(); fn(); });
		tools.appendChild(b);
		return tools;
	};

	Preview.prototype.buildPanelRows = function() {
		var self = this;
		var L = this.cfg.labels || {};

		// Settings of the whole slide: overlay and image section
		var srow = document.createElement('div');
		srow.className = 'SwiperPreview__sliderow';
		srow.setAttribute('data-el', 'slide');
		srow.setAttribute('data-label', L.slide || 'Slide');
		this.bgBox.appendChild(srow);
		var ov = this.card.querySelector('.SwiperOverlay');
		if(ov) srow.appendChild(ov);
		var crop = this.card.querySelector('.SwiperCrop');
		if(crop) srow.appendChild(crop);

		// Mobile text size (and line / letter spacing of the text blocks): in the card of each element, shown in the mobile view
		if(this.scaleBox) this.scaleBox.hidden = true;
		this.bgBox.querySelectorAll('.SwiperPreview__bgrow').forEach(function(row) {
			var name = row.getAttribute('data-el');
			if(isImg(name) || isIco(name)) return;
			row.classList.add('is-mobsplit'); // small view: "Mobile settings" and "Position" are separate sections
			var host = document.createElement('div');
			host.className = 'SwiperStyling__mobile';
			host.setAttribute('data-el', name);
			row.appendChild(host);
		});
		this.fillMobile();
		// Mobile settings in groups with a colored edge: "Text" (text size, spacing) and, for buttons, "Button" (height)
		this.bgBox.querySelectorAll('.SwiperPreview__bgrow').forEach(function(row) {
			var name = row.getAttribute('data-el');
			var host = row.querySelector(':scope > .SwiperStyling__mobile');
			if(host && !host.hasAttribute('data-grouped')) {
				host.setAttribute('data-grouped', '1');
				host.classList.add('SwiperMobGroup', 'SwiperMobGroup--text');
				var t = document.createElement('div');
				t.className = 'SwiperMobGroup__title';
				t.textContent = /^blk\d+$/.test(name) ? (L.mobZoom || 'Zoom') : (L.mobText || 'Text');
				host.insertBefore(t, host.firstChild);
				host.appendChild(self.mobReset(function() {
					delete self.scales[name];
					self.scaleInput.value = scalesToString(self.scales);
					if(self.bgs[name] && self.bgs[name].zm) { delete self.bgs[name].zm; self.bgInput.value = bgsToString(self.bgs); self.syncBgUi(); self.scheduleNormalize(); }
					if(self.mtype[name]) {
						delete self.mtype[name];
						if(self.mtypeInput) self.mtypeInput.value = Object.keys(self.mtype).length ? JSON.stringify(self.mtype) : '';
					}
					self.syncScaleUi();
					self.render(true);
				}));
			}
			// Buttons: zoom of the small view (own value zm; 100 % = like the button on the desktop with its own zoom of 100 %)
			if(host && isBtn(name) && !row.querySelector(':scope > .SwiperMobGroup--zoom')) {
				var zg = document.createElement('div');
				zg.className = 'SwiperMobGroup SwiperMobGroup--zoom';
				zg.setAttribute('data-el', name);
				var zt = document.createElement('div');
				zt.className = 'SwiperMobGroup__title';
				zt.textContent = L.mobZoom || 'Zoom';
				zg.appendChild(zt);
				var zrow = document.createElement('div');
				zrow.className = 'SwiperPreview__scalerow';
				var zl = document.createElement('label');
				zl.appendChild(document.createTextNode((L.mobZoom || 'Zoom') + ' '));
				zl.insertAdjacentHTML('beforeend', '<input type="range" class="SwiperPreview__bmzoom" min="-100" max="100" step="1"><output></output>');
				zrow.appendChild(zl);
				var zh = document.createElement('small');
				zh.className = 'SwiperMobHint';
				zh.textContent = L.hintZoom || 'Size of the whole element on small screens only.';
				zrow.appendChild(zh);
				zg.appendChild(zrow);
				var setZm = function(v) {
					var input = self.buttonValInput(name, 'zm');
					if(!input) return;
					input.value = v === 100 || !v ? '' : String(v);
					if(input.value !== '') input.setAttribute('name', input.getAttribute('data-name'));
					else input.removeAttribute('name');
					self.syncButtonZoom();
					self.render(true);
				};
				zl.querySelector('input').addEventListener('input', function(e) { setZm(posToZoom(parseInt(e.target.value, 10) || 0, 'btn')); });
				zg.appendChild(self.mobReset(function() { setZm(100); }));
				host.parentNode.insertBefore(zg, host);
			}
			// Group "Width": the switch for the full width (all elements)
			var fw = row.querySelector(':scope > .SwiperFullWidth');
			if(fw && !row.querySelector(':scope > .SwiperMobGroup--full')) {
				var fg = document.createElement('div');
				fg.className = 'SwiperMobGroup SwiperMobGroup--full';
				var ft = document.createElement('div');
				ft.className = 'SwiperMobGroup__title';
				ft.textContent = L.mobWidth || 'Width';
				fg.appendChild(ft);
				fg.appendChild(fw);
				if(host) host.parentNode.insertBefore(fg, host); else row.appendChild(fg);
			}
			var hgt = row.querySelector('.SwiperFullWidth__height');
			if(host && hgt && isBtn(name) && !row.querySelector(':scope > .SwiperMobGroup--btn')) {
				var g = document.createElement('div');
				g.className = 'SwiperMobGroup SwiperMobGroup--btn';
				g.setAttribute('data-el', name);
				var bt = document.createElement('div');
				bt.className = 'SwiperMobGroup__title';
				bt.textContent = L.mobButton || 'Button';
				g.appendChild(bt);
				g.appendChild(hgt);
				g.appendChild(self.mobReset(function() {
					var r = g.querySelector('.SwiperFullWidth__h');
					if(!r) return;
					r.value = '0';
					['input', 'change'].forEach(function(t) { r.dispatchEvent(new Event(t, { bubbles: true })); });
				}));
				host.parentNode.insertBefore(g, host.nextSibling);
			}
		});
		this.syncFullUi();
		this.syncButtonZoom();
		// The styling (colors, fonts, ...) is the same for both views: in the mobile view only a hint is shown
		var hints = function() {
			if(!self.card) return;
			self.card.querySelectorAll('.SwiperStyling:not([data-hint])').forEach(function(box) {
				box.setAttribute('data-hint', '1');
				var h = document.createElement('p');
				h.className = 'SwiperStyling__hint';
				h.textContent = L.stylingBoth || 'These settings apply to desktop and mobile.';
				box.insertBefore(h, box.firstChild);
			});
		};
		hints();
		if(window.MutationObserver && this.card && !this.mobObserver) {
			var mobTimer = null;
			this.mobObserver = new MutationObserver(function() {
				if(mobTimer) return;
				mobTimer = setTimeout(function() { mobTimer = null; hints(); }, 50);
			});
			this.mobObserver.observe(this.card, { childList: true, subtree: true });
		}

		// Reset position of the element
		this.bgBox.querySelectorAll('.SwiperPreview__bgrow').forEach(function(row) {
			var name = row.getAttribute('data-el');
			var tools = document.createElement('div');
			tools.className = 'SwiperPreview__rowtools';
			var reset = document.createElement('button');
			reset.type = 'button';
			reset.className = 'SwiperPreview__rowbtn';
			rowButton(reset, 'position', L.resetEl || 'Reset position');
			reset.title = L.resetElInfo || '';
			reset.addEventListener('click', function(e) { e.preventDefault(); self.resetElement(name); });
			tools.appendChild(reset);
			// Group "Positioning": the quick position grid and, as its last point, the button to reset the position
			var quick = row.querySelector(':scope > .SwiperQuickPos');
			if(quick) {
				var group = document.createElement('div');
				group.className = 'SwiperPosGroup';
				var gt = document.createElement('div');
				gt.className = 'SwiperPosGroup__title';
				gt.textContent = L.positioning || 'Positioning';
				group.appendChild(gt);
				quick.parentNode.insertBefore(group, quick);
				group.appendChild(quick);
				// Order: Positioning, Text (size), Width, Button (height of the full width button); without a text group "Width" follows "Positioning"
				var fullGr = row.querySelector(':scope > .SwiperMobGroup--full');
				var textGr = row.querySelector(':scope > .SwiperMobGroup--text');
				if(fullGr) group.parentNode.insertBefore(fullGr, (textGr || group).nextSibling);
				var btnGr = row.querySelector(':scope > .SwiperMobGroup--btn');
				if(btnGr && fullGr) fullGr.parentNode.insertBefore(btnGr, fullGr.nextSibling);
				tools.className = 'SwiperPreview__rowtools SwiperPosGroup__tools';
				group.appendChild(tools);
			} else {
				row.appendChild(tools);
			}
		});
		this.syncLayerGroups();
		this.syncScaleUi();
	};

	/** Layer order (back to front) of the given elements: the saved order, the others follow in the default order (texts, images, buttons) */
	Preview.prototype.layerList = function(present) {
		var rank = function(n) { return isImg(n) ? 1 : (isIco(n) ? 2 : (isBtn(n) ? 3 : 0)); };
		var num = function(n) { return parseInt(String(n).replace(/\D+/g, ''), 10) || 0; };
		var list = (this.zorder || []).filter(function(n, i, a) { return present.indexOf(n) >= 0 && a.indexOf(n) === i; });
		present.slice().sort(function(a, b) { return rank(a) !== rank(b) ? rank(a) - rank(b) : num(a) - num(b); }).forEach(function(n) {
			if(list.indexOf(n) < 0) list.push(n);
		});
		return list;
	};

	/** Show one of the two tabs of the right column: 'layers' or 'settings' */
	Preview.prototype.setTab = function(tab) {
		this.sideTab = tab;
		if(!this.side) return;
		this.side.querySelectorAll('[data-tab]').forEach(function(b) {
			var on = b.getAttribute('data-tab') === tab;
			b.classList.toggle('is-active', on);
			b.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		this.side.querySelectorAll('[data-pane]').forEach(function(p) { p.hidden = p.getAttribute('data-pane') !== tab; });
	};

	/** The sections (accordion) the settings of an element are divided into */
	Preview.prototype.sectionsFor = function(name) {
		var L = this.cfg.labels || {}, mob = this.view === 'mobile', secs = [];
		var row = this.bgBox && this.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"]');
		var vis = ['vis', L.gearVis || 'Visibility'];
		if(row && row.classList.contains('is-viewhidden')) return [vis];
		if(!mob && !this.isOwnElement(name) && (isBtn(name) || /^blk\d+$/.test(name))) secs.push(['look', L.gearLook || 'Styling']);
		var ownIco = this.isOwnElement(name); // CSS classes of its own: no styling, no rotation
		if((isIco(name) || isImg(name)) && !ownIco) secs.push(['look', mob ? (L.gearMobile || 'Mobile settings') : (L.gearLook || 'Styling')]); // desktop: color, line width and zoom; small screens: the zoom
		if(!mob && (isImg(name) || isIco(name)) && !ownIco) secs.push(['rot', L.gearRot || 'Rotation']);
		// Small view of text blocks and buttons: "Mobile settings" (text zoom, width, button height) and "Position" are two sections
		if(mob && !isImg(name) && !isIco(name)) secs.push(['mob', L.gearMobile || 'Mobile settings']);
		secs.push(['pos', L.gearPos || 'Position']);
		if(!mob || this.hasAnim(name)) secs.push(['anim', L.gearAnim || 'Animation']);
		secs.push(vis);
		return secs;
	};

	/** The row of the icon editor (Icons tab) that belongs to an icon element */
	Preview.prototype.iconRow = function(name) {
		return this.card ? this.card.querySelector('.SwiperIcons__row[data-n="' + String(name).slice(3) + '"]') : null;
	};

	/** Settings of the icon elements (color, line width) in the panel: they read and write the fields of the icon rows */
	Preview.prototype.bindIconLook = function() {
		var self = this;
		if(!this.bgBox) return;
		this.bgBox.querySelectorAll('.SwiperIconLook').forEach(function(g) {
			var name = g.getAttribute('data-el');
			var sel = g.querySelector('.SwiperIconLook__sel'), cus = g.querySelector('.SwiperIconLook__custom');
			var range = g.querySelector('.SwiperIconLook__sw');
			var apply = function() { self.syncIconLook(name); self.updateSwatches(); self.render(true); };
			self.buildSwatches(sel, cus);
			sel.addEventListener('change', function() {
				var row = self.iconRow(name), col = row && row.querySelector('.SwiperIcons__colorinput');
				if(!col) return;
				col.value = sel.value === '' ? '' : (sel.value === 'custom' ? cus.value : sel.value);
				apply();
			});
			cus.addEventListener('input', function() {
				var row = self.iconRow(name), col = row && row.querySelector('.SwiperIcons__colorinput');
				if(col) { col.value = cus.value; apply(); }
			});
			range.addEventListener('input', function() {
				var row = self.iconRow(name), sw = row && row.querySelector('.SwiperIcons__sw');
				if(sw) { sw.value = String(parseInt(range.value, 10) / 50); apply(); }
			});
			// One reset per area: icon (color, line width, icon shadow), background (shape, color, gradient, border, shadow), padding
			var resetKeys = {
				icon: ['ics', 'icsx', 'icsy', 'icsb', 'icsa', 'icsc'],
				bg: ['c', 'a', 'g', 'gd', 'bw', 'bc', 'bs', 'sh', 'sa', 'sx', 'sy', 'sb', 'sc'],
				pad: ['pd'],
				form: ['ish']
			};
			g.querySelectorAll('.SwiperIconLook__reset').forEach(function(btn) {
				btn.addEventListener('click', function(e) {
					e.preventDefault();
					var grp = btn.getAttribute('data-grp');
					var row = self.iconRow(name);
					if(grp === 'icon' && row) {
						row.querySelector('.SwiperIcons__colorinput').value = '';
						row.querySelector('.SwiperIcons__sw').value = '2';
					}
					var b = self.bgs[name];
					if(b) {
						(resetKeys[grp] || []).forEach(function(k) { delete b[k]; });
						if(!hasBox(b) && Object.keys(b).every(function(k) { return k === 'a'; })) delete self.bgs[name];
						self.bgInput.value = bgsToString(self.bgs);
						self.syncBgUi();
					}
					apply();
				});
			});
			// Shadow of the icon: preset (brings its own offset, blur and opacity), own values and color
			var ent = function() { return self.bgs[name] || (self.bgs[name] = { a: 100 }); };
			// Background of the icon (shape, distance, color, gradient, border, box shadow): the values of the box of the element
			g.querySelectorAll('.SwiperIconLook__form [data-ish]').forEach(function(btn) {
				btn.addEventListener('click', function() {
					var f = btn.getAttribute('data-ish'), b = ent();
					if(f === '') { delete b.c; delete b.g; delete b.gd; delete b.ish; }
					else {
						if(!b.c) b.c = '#1e87f0';
						if(f === 'sq') delete b.ish; else b.ish = f;
					}
					save();
				});
			});
			g.querySelectorAll('input[type=range][data-bk]').forEach(function(rg) {
				rg.addEventListener('input', function() {
					var k = rg.getAttribute('data-bk'), v = parseInt(rg.value, 10), b = ent();
					if(k === 'bw' && v === 0) { delete b.bw; delete b.bc; delete b.bs; }
					else b[k] = v;
					save();
				});
			});
			var bsh = g.querySelector('select[data-bksel="sh"]');
			if(bsh) bsh.addEventListener('change', function() {
				var b = ent();
				['sx', 'sy', 'sb', 'sa'].forEach(function(k) { delete b[k]; });
				if(bsh.value) b.sh = bsh.value; else { delete b.sh; delete b.sc; }
				save();
			});
			g.querySelectorAll('.SwiperIconLook__bcol').forEach(function(row) {
				var k = row.getAttribute('data-bk'), sl = row.querySelector('select'), cu = row.querySelector('input[type=color]');
				self.buildSwatches(sl, cu);
				var setC = function(v) {
					var b = ent();
					if(v === '') { delete b[k]; if(k === 'c') { delete b.g; delete b.gd; delete b.ish; } }
					else b[k] = v;
					save();
				};
				sl.addEventListener('change', function() { setC(sl.value === '' ? '' : normalizeColor(sl.value === 'custom' ? cu.value : sl.value)); });
				cu.addEventListener('input', function() { setC(normalizeColor(cu.value)); });
			});
			var save = function() {
				var b = self.bgs[name];
				if(b && !hasBox(b) && Object.keys(b).every(function(k) { return k === 'a'; })) delete self.bgs[name];
				self.bgInput.value = bgsToString(self.bgs);
				apply();
			};
			var icsSel = g.querySelector('.SwiperIconLook__ics');
			var shCol = g.querySelector('.SwiperIconLook__shsel'), shCus = g.querySelector('.SwiperIconLook__shcus');
			if(icsSel && shCol && shCus) {
				self.buildSwatches(shCol, shCus);
				icsSel.addEventListener('change', function() {
					var b = ent();
					['icsx', 'icsy', 'icsb', 'icsa'].forEach(function(k) { delete b[k]; });
					if(icsSel.value) b.ics = icsSel.value;
					else { delete b.ics; delete b.icsc; }
					save();
				});
				['icsx', 'icsy', 'icsb', 'icsa'].forEach(function(k) {
					g.querySelector('.SwiperIconLook__' + k).addEventListener('input', function(e) { ent()[k] = parseInt(e.target.value, 10); save(); });
				});
				shCol.addEventListener('change', function() {
					if(shCol.value === '') delete ent().icsc;
					else ent().icsc = normalizeColor(shCol.value === 'custom' ? shCus.value : shCol.value);
					save();
				});
				shCus.addEventListener('input', function() { ent().icsc = normalizeColor(shCus.value); save(); });
			}
		});
	};

	/** Rotation of images and icons: the angle slider and its reset button sit in the settings row of the element (outside the styling box) */
	Preview.prototype.bindRotation = function() {
		var self = this;
		if(!this.bgBox) return;
		// Zoom of an icon element: the value of the current view (desktop: z, small screens: zm, the same as the desktop = no own value)
		this.bgBox.querySelectorAll('.SwiperIcoZoom').forEach(function(g) {
			if(g.__bound) return;
			g.__bound = true;
			var name = g.getAttribute('data-el');
			var range = g.querySelector('.SwiperPreview__izoom');
			var commit = function() {
				var b = self.bgs[name];
				if(b && !hasBox(b) && Object.keys(b).every(function(k) { return k === 'a'; })) delete self.bgs[name];
				self.bgInput.value = bgsToString(self.bgs);
				self.syncBgUi();
				self.render(true);
			};
			if(range) range.addEventListener('input', function() {
				var b = self.bgs[name] || (self.bgs[name] = { a: 100 });
				var v = posToZoom(parseInt(range.value, 10) || 0, name);
				if(self.view === 'mobile') { if(v === 100) delete b.zm; else b.zm = v; }
				else if(v === 100) delete b.z; else b.z = v;
				commit();
			});
			var rst = g.querySelector('.SwiperIcoZoom__reset');
			if(rst) rst.addEventListener('click', function(e) {
				e.preventDefault();
				if(self.bgs[name]) { if(self.view === 'mobile') delete self.bgs[name].zm; else delete self.bgs[name].z; }
				commit();
			});
		});
		this.bgBox.querySelectorAll('.SwiperRotGroup').forEach(function(g) {
			if(g.__bound) return;
			g.__bound = true;
			var name = g.getAttribute('data-el');
			var range = g.querySelector('.SwiperPreview__bxrot');
			var commit = function() {
				var b = self.bgs[name];
				if(b && !hasBox(b) && Object.keys(b).every(function(k) { return k === 'a'; })) delete self.bgs[name];
				self.bgInput.value = bgsToString(self.bgs);
				self.syncBgUi();
				self.render(true);
			};
			if(range) range.addEventListener('input', function() {
				var b = self.bgs[name] || (self.bgs[name] = { a: 100 });
				b.rot = parseInt(range.value, 10) || 0;
				if(!b.rot) delete b.rot;
				commit();
			});
			var reset = g.querySelector('.SwiperStyling__groupreset');
			if(reset) reset.addEventListener('click', function(e) {
				e.preventDefault();
				if(self.bgs[name]) delete self.bgs[name].rot;
				commit();
			});
		});
	};

	/** Show the angle of the rotation in the sliders */
	Preview.prototype.syncRotation = function() {
		var self = this;
		if(!this.bgBox) return;
		this.bgBox.querySelectorAll('.SwiperIcoZoom').forEach(function(g) {
			var name = g.getAttribute('data-el'), bg = self.bgs[name] || {};
			var range = g.querySelector('.SwiperPreview__izoom');
			if(!range) return;
			var v = self.view === 'mobile' ? (bg.zm || 100) : (bg.z || 100);
			range.value = String(zoomToPos(v, name));
			var out = range.parentNode.querySelector('output');
			if(out) out.textContent = v + '%';
		});
		this.bgBox.querySelectorAll('.SwiperRotGroup').forEach(function(g) {
			var name = g.getAttribute('data-el');
			var range = g.querySelector('.SwiperPreview__bxrot');
			if(!range) return;
			var v = self.bgs[name] && self.bgs[name].rot ? self.bgs[name].rot : 0;
			range.value = String(v);
			var out = range.parentNode.querySelector('output');
			if(out) out.textContent = v + '\u00B0';
		});
	};

	/** Show the color and the line width of an icon element in its settings */
	Preview.prototype.syncIconLook = function(name) {
		if(!this.bgBox || !name || !isIco(name)) return;
		var g = this.bgBox.querySelector('.SwiperIconLook[data-el="' + name + '"]');
		var row = this.iconRow(name);
		if(!g || !row) return;
		var sel = g.querySelector('.SwiperIconLook__sel'), cus = g.querySelector('.SwiperIconLook__custom'), range = g.querySelector('.SwiperIconLook__sw');
		var color = normalizeColor(row.querySelector('.SwiperIcons__colorinput').value || '');
		var inPal = Array.prototype.some.call(sel.options, function(o) { return o.value !== '' && o.value !== 'custom' && o.value === color; });
		if(!color) { sel.value = ''; cus.hidden = true; }
		else if(inPal) { sel.value = color; cus.hidden = true; }
		else { sel.value = 'custom'; cus.value = color; cus.hidden = false; }
		// Shadow of the icon: the values of the preset when there are no own ones; the settings appear with a shadow only
		var icsSel = g.querySelector('.SwiperIconLook__ics');
		if(icsSel) {
			var ibg = this.bgs[name] || {}, ty = ibg.ics || '';
			var def = { soft: [0, 2, 4, 45], hard: [2, 2, 0, 80], glow: [0, 0, 6, 80], lift: [0, -1, 0, 60] }[ty] || [0, 2, 4, 45];
			icsSel.value = ty;
			[['icsx', 0, 'px'], ['icsy', 1, 'px'], ['icsb', 2, 'px'], ['icsa', 3, '%']].forEach(function(t) {
				var rg = g.querySelector('.SwiperIconLook__' + t[0]);
				var v = ibg[t[0]] !== undefined ? ibg[t[0]] : def[t[1]];
				rg.value = String(v);
				var o2 = rg.parentNode.querySelector('output');
				if(o2) o2.textContent = v + t[2];
				rg.parentNode.classList.toggle('sw-cv-off', !ty);
			});
			var shCol2 = g.querySelector('.SwiperIconLook__shsel'), shCus2 = g.querySelector('.SwiperIconLook__shcus');
			var sc = normalizeColor(ibg.icsc || '');
			var scPal = Array.prototype.some.call(shCol2.options, function(o) { return o.value !== '' && o.value !== 'custom' && o.value === sc; });
			if(!sc) { shCol2.value = ''; shCus2.hidden = true; }
			else if(scPal) { shCol2.value = sc; shCus2.hidden = true; }
			else { shCol2.value = 'custom'; shCus2.value = sc; shCus2.hidden = false; }
			g.querySelector('.SwiperIconLook__shcol').classList.toggle('sw-cv-off', !ty);
		}
		// Background of the icon
		var bb = this.bgs[name] || {};
		var shDef = bb.sh === 'hard' ? { sx: 4, sy: 4, sb: 0, sa: 85 } : { sx: 0, sy: 4, sb: 14, sa: 35 };
		var rdef = { pd: 20, a: 100, gd: 0, bw: 0, sx: shDef.sx, sy: shDef.sy, sb: shDef.sb, sa: shDef.sa };
		g.querySelectorAll('input[type=range][data-bk]').forEach(function(rg) {
			var k = rg.getAttribute('data-bk'), v = bb[k] !== undefined ? bb[k] : rdef[k];
			rg.value = String(v);
			var o3 = rg.parentNode.querySelector('output');
			if(o3) o3.textContent = v + (k === 'pd' || k === 'a' || k === 'sa' ? '%' : (k === 'gd' ? '\u00B0' : 'px'));
		});
		var bsh2 = g.querySelector('select[data-bksel="sh"]');
		if(bsh2) bsh2.value = bb.sh || '';
		g.querySelectorAll('.SwiperIconLook__bcol').forEach(function(r2) {
			var k = r2.getAttribute('data-bk'), sl = r2.querySelector('select'), cu = r2.querySelector('input[type=color]');
			var cc = normalizeColor(bb[k] || '');
			var inP = Array.prototype.some.call(sl.options, function(o) { return o.value !== '' && o.value !== 'custom' && o.value === cc; });
			if(!cc) { sl.value = ''; cu.hidden = true; }
			else if(inP) { sl.value = cc; cu.hidden = true; }
			else { sl.value = 'custom'; cu.value = cc; cu.hidden = false; }
		});
		var curF = !bb.c ? '' : (bb.ish || 'sq');
		g.querySelectorAll('.SwiperIconLook__form [data-ish]').forEach(function(btn) {
			var on = btn.getAttribute('data-ish') === curF;
			btn.classList.toggle('is-active', on);
			btn.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		// Settings appear only where they do something
		var hasC = !!bb.c, hasBw = bb.bw > 0, hasSh = !!bb.sh;
		var vis = function(sel, show) { var el = g.querySelector(sel); if(el) el.classList.toggle('sw-cv-off', !show); };
		var lbl = function(k) { var r3 = g.querySelector('[data-bk="' + k + '"]'); return r3 && r3.tagName === 'INPUT' ? r3.closest('label') : r3; };
		var show = function(k, on) { var el = lbl(k); if(el) el.classList.toggle('sw-cv-off', !on); };
		show('pd', hasC || hasBw || hasSh);
		show('a', hasC); show('g', hasC); show('gd', hasC && !!bb.g);
		var clipF = bb.ish === 'hex' || bb.ish === 'burst'; // cut out with clip-path: no border
		show('bw', !clipF); show('bc', hasBw && !clipF);
		['sx', 'sy', 'sb', 'sa', 'sc'].forEach(function(k) { show(k, hasSh); });
		var pct = Math.round((parseFloat(row.querySelector('.SwiperIcons__sw').value) || 2) * 50);
		range.value = String(pct);
		var out = range.parentNode.querySelector('output');
		if(out) out.textContent = pct + '%';
		this.updateSwatches();
	};

	/** Opening "Styling": all areas (Background, Text, ...) are closed, none opens by itself */
	Preview.prototype.firstStylingTab = function() {
		var tab = this.bgBox && this.bgBox.querySelector('.SwiperPreview__bgrow.is-sel .SwiperStyling.is-inpanel .SwiperTabs__tab.is-active');
		if(tab) tab.click(); // a click on the open area closes it
	};

	/** Accordion of the settings panel: one header per section, the settings of the open section sit below its header */
	Preview.prototype.buildAccordion = function(only) {
		if(!this.acc || !this.panel) return;
		var self = this, name = this.selected;
		var secs = name && name !== 'slide' ? this.sectionsFor(name) : [];
		var keys = secs.map(function(s) { return s[0]; });
		// Nothing is open at first; a gear menu entry opens its section; a section stays open while the same element is shown
		if(only === 'closed') only = '';
		else if(only === undefined && name !== this.accName) only = '';
		var cur = only && keys.indexOf(only) >= 0 ? only : (only === '' && name !== this.accName ? '' : (keys.indexOf(this.accSection) >= 0 ? this.accSection : ''));
		if(only === '' && name === this.accName && this.accForce) cur = '';
		this.accName = name;
		var sig = name + '|' + keys.join(',') + '|' + cur + '|' + this.view;
		this.accSection = cur;
		if(sig === this.accSig && (!secs.length || this.acc.querySelector(':scope > .SwiperAcc__item'))) return;
		this.accSig = sig;
		this.acc.appendChild(this.bgBox);
		Array.prototype.slice.call(this.acc.querySelectorAll(':scope > .SwiperAcc__item')).forEach(function(n) { n.parentNode.removeChild(n); });
		this.bgBox.hidden = !!secs.length && !cur;
		if(!secs.length) { this.panel.removeAttribute('data-only'); return; }
		secs.forEach(function(sec) {
			var item = document.createElement('div');
			item.className = 'SwiperAcc__item' + (sec[0] === cur ? ' is-open' : '');
			item.setAttribute('data-sec', sec[0]);
			var head = document.createElement('button');
			head.type = 'button';
			head.className = 'SwiperAcc__head';
			head.setAttribute('aria-expanded', sec[0] === cur ? 'true' : 'false');
			head.innerHTML = '<span class="SwiperAcc__label"></span><span class="SwiperAcc__chev" aria-hidden="true"></span>';
			head.querySelector('.SwiperAcc__label').textContent = sec[1];
			head.addEventListener('click', function(e) {
				e.preventDefault();
				// A click on the open header closes it
				self.accForce = sec[0] === self.accSection;
				self.accSection = self.accForce ? '' : sec[0];
				// The clicked header stays where it is on the screen (the page must not jump)
				var oldTop = head.getBoundingClientRect().top;
				self.buildAccordion(self.accForce ? '' : sec[0]);
				self.accForce = false;
				var nh = self.acc.querySelector('.SwiperAcc__item[data-sec="' + sec[0] + '"] > .SwiperAcc__head');
				if(nh) {
					var delta = nh.getBoundingClientRect().top - oldTop;
					if(Math.abs(delta) > 1) window.scrollBy(0, delta);
				}
				if(sec[0] === 'look' && self.accSection === 'look') self.firstStylingTab();
			});
			item.appendChild(head);
			var body = document.createElement('div');
			body.className = 'SwiperAcc__body';
			item.appendChild(body);
			if(sec[0] === cur) body.appendChild(self.bgBox);
			self.acc.appendChild(item);
		});
		if(cur) this.panel.setAttribute('data-only', cur);
		else this.panel.removeAttribute('data-only');
	};

	Preview.prototype.setLocked = function(name, on) {
		if(on) this.locked[name] = true; else delete this.locked[name];
		try {
			var lk = JSON.parse(window.localStorage.getItem('swiperLocks') || '{}');
			lk[this.id] = Object.keys(this.locked);
			if(!lk[this.id].length) delete lk[this.id];
			window.localStorage.setItem('swiperLocks', JSON.stringify(lk));
		} catch(err) { /* ignore */ }
		this.syncLayerGroups();
	};

	/** Move an element to a new place in the layer order (index in the list back to front) */
	Preview.prototype.setLayerIndex = function(name, index) {
		var list = this.layerList(this.presentNames || []);
		var i = list.indexOf(name);
		if(i < 0) return;
		list.splice(i, 1);
		list.splice(Math.max(0, Math.min(list.length, index)), 0, name);
		this.zorder = list;
		if(this.zInput) this.zInput.value = JSON.stringify(list);
		this.render(true);
	};

	/** The list of layers beside the preview: front at the top, drag and drop (or arrow keys) change the order, a click selects the element */
	Preview.prototype.syncLayerGroups = function() {
		var box = this.layerBox;
		if(!box) return;
		var self = this, L = this.cfg.labels || {};
		var list = this.layerList(this.presentNames || []).reverse(); // top = in front
		var sig = JSON.stringify([list, this.selected, this.view, list.map(function(n) { return self.hiddenTip(n); }), Object.keys(this.locked || {})]);
		if(box._sig === sig) return;
		box._sig = sig;
		var ul = box.querySelector('.SwiperLayers__list');
		ul.innerHTML = '';
		var icon = function(n) {
			var d = isBtn(n) ? '<rect x="3" y="8" width="18" height="8" rx="4"/>' : (isIco(n) ? '<path d="M12 3l2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.4 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/>' : isImg(n) ? '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="M21 16l-5-5-8 8"/>' : '<path d="M5 6h14"/><path d="M12 6v13"/><path d="M9 19h6"/>');
			return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
		};
		list.forEach(function(name) {
			var row = self.bgBox ? self.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"]') : null;
			var li = document.createElement('li');
			var b = document.createElement('button');
			b.type = 'button';
			var offTip = self.hiddenTip(name);
			b.className = 'SwiperLayers__item' + (self.selected === name ? ' is-sel' : '') + (offTip ? ' is-off' : '');
			b.setAttribute('draggable', 'true');
			b.setAttribute('data-el', name);
			if(offTip) b.title = offTip;
			b.innerHTML = '<span class="SwiperLayers__grip" aria-hidden="true">&#8942;&#8942;</span>' + icon(name) + '<span class="SwiperLayers__name"></span>' + (offTip ? EYE_OFF : '');
			b.querySelector('.SwiperLayers__name').textContent = (row && row.getAttribute('data-label')) || name;
			var isLocked = !!self.locked[name];
			var lock = document.createElement('span');
			lock.className = 'SwiperLayers__lock' + (isLocked ? ' is-on' : '');
			lock.setAttribute('role', 'button');
			lock.tabIndex = 0;
			lock.title = isLocked ? (L.lockOff || 'Locked. Click to unlock the element.') : (L.lockOn || 'Lock the element: it can no longer be moved or resized in the preview.');
			lock.setAttribute('aria-pressed', isLocked ? 'true' : 'false');
			lock.innerHTML = isLocked ? LOCK_ON : LOCK_OFF;
			var toggleLock = function(e) { e.preventDefault(); e.stopPropagation(); self.setLocked(name, !self.locked[name]); };
			lock.addEventListener('click', toggleLock);
			lock.addEventListener('keydown', function(e) { if(e.key === 'Enter' || e.key === ' ') toggleLock(e); });
			lock.addEventListener('dblclick', function(e) { e.stopPropagation(); });
			lock.addEventListener('mousedown', function(e) { e.stopPropagation(); });
			b.appendChild(lock);
			if(isLocked) b.classList.add('is-locked');
			b.addEventListener('click', function(e) { e.preventDefault(); self.select(name, true, '', true); });
			b.addEventListener('dblclick', function(e) { e.preventDefault(); self.select(name, true); });
			b.addEventListener('keydown', function(e) {
				if(!e.altKey && !e.shiftKey) return;
				if(e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
				e.preventDefault();
				var asc = self.layerList(self.presentNames || []); // back to front
				self.setLayerIndex(name, asc.indexOf(name) + (e.key === 'ArrowUp' ? 1 : -1));
				var again = box.querySelector('.SwiperLayers__item[data-el="' + name + '"]');
				if(again) again.focus();
			});
			b.addEventListener('dragstart', function(e) {
				self.layerDrag = name;
				b.classList.add('is-drag');
				try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', name); } catch(err) {}
			});
			b.addEventListener('dragend', function() {
				self.layerDrag = '';
				box.querySelectorAll('.is-drag,.is-over-top,.is-over-bottom').forEach(function(n) { n.classList.remove('is-drag', 'is-over-top', 'is-over-bottom'); });
			});
			b.addEventListener('dragover', function(e) {
				if(!self.layerDrag || self.layerDrag === name) return;
				e.preventDefault();
				var r = b.getBoundingClientRect(), top = e.clientY < r.top + r.height / 2;
				b.classList.toggle('is-over-top', top);
				b.classList.toggle('is-over-bottom', !top);
			});
			b.addEventListener('dragleave', function() { b.classList.remove('is-over-top', 'is-over-bottom'); });
			b.addEventListener('drop', function(e) {
				e.preventDefault();
				var drag = self.layerDrag;
				if(!drag || drag === name) return;
				var r = b.getBoundingClientRect(), top = e.clientY < r.top + r.height / 2;
				var asc = self.layerList(self.presentNames || []).filter(function(n) { return n !== drag; });
				var t = asc.indexOf(name);
				self.setLayerIndex(drag, top ? t + 1 : t); // list shows the front at the top
			});
			li.appendChild(b);
			ul.appendChild(li);
		});
		// The slide itself (background, overlay, image section) is the lowest entry of the list: a click opens its settings
		Array.prototype.slice.call(box.querySelectorAll(':scope > .SwiperLayers__slide')).forEach(function(n) { n.parentNode.removeChild(n); });
		var sl = document.createElement('div');
		sl.className = 'SwiperLayers__slide';
		var sb = document.createElement('button');
		sb.type = 'button';
		sb.className = 'SwiperLayers__item' + (self.selected === 'slide' ? ' is-sel' : '');
		sb.setAttribute('data-el', 'slide');
		sb.innerHTML = '<span class="SwiperLayers__grip" aria-hidden="true"></span><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 15l5-5 4 4 3-3 8 7"/></svg><span class="SwiperLayers__name"></span>';
		sb.querySelector('.SwiperLayers__name').textContent = L.layerSlide || 'Slide (background)';
		sb.addEventListener('click', function(e) { e.preventDefault(); self.select('slide', true); });
		sl.appendChild(sb);
		var sh = document.createElement('small');
		sh.className = 'SwiperMobHint SwiperLayers__slidehint';
		sh.textContent = L.layerSlideHint || 'Darken the background image and choose the image sections for desktop and mobile.';
		sl.appendChild(sh);
		box.appendChild(sl); // after the hint text of the list
		box.hidden = false;
	};

	/** Line height (factor) or letter spacing (em) the first text of a block has now, as the start of the +/- steps */
	Preview.prototype.typeBase = function(name, key) {
		var def = key === 'lh' ? 1.4 : 0;
		try {
			var node = this.doc && this.doc.querySelector('.sw-layer [data-el="' + name + '"] p, .sw-layer [data-el="' + name + '"] h1, .sw-layer [data-el="' + name + '"] h2, .sw-layer [data-el="' + name + '"] h3, .sw-layer [data-el="' + name + '"] li, .sw-layer [data-el="' + name + '"] div');
			if(!node) node = this.doc && this.doc.querySelector('.sw-layer [data-el="' + name + '"]'); // text directly in the block
			if(!node) return def;
			var cs = this.doc.defaultView.getComputedStyle(node);
			var fs = parseFloat(cs.fontSize);
			if(!fs) return def;
			if(key === 'lh') {
				var lh = parseFloat(cs.lineHeight);
				return isNaN(lh) ? 1.2 : Math.round(lh / fs / 0.05) * 0.05;
			}
			var ls = parseFloat(cs.letterSpacing);
			return isNaN(ls) ? 0 : Math.round(ls / fs / 0.01) * 0.01;
		} catch(err) {
			return def;
		}
	};

	/** Put one element back to its default position (in the desktop view the stacked default, in the mobile view the desktop position) */
	// Small line icons for the buttons of the element panel
	var ROW_ICONS = {
		position: '<path d="M5 9l-3 3 3 3"/><path d="M9 5l3-3 3 3"/><path d="M15 19l-3 3-3-3"/><path d="M19 9l3 3-3 3"/><path d="M2 12h20"/><path d="M12 2v20"/>',
		trash: '<path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/>'
	};
	function rowButton(btn, icon, text) {
		btn.innerHTML = '<svg class="SwiperPreview__ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ROW_ICONS[icon] + '</svg><span></span>';
		btn.querySelector('span').textContent = text;
	}

	/**
	 * Swap two text blocks: content in all languages and every setting of the element (position, background,
	 * visibility, mobile text size, mobile typography, timeline, alignment). "Text 1" stays the first one in the list.
	 */
	Preview.prototype.swapElements = function(a, b) {
		var self = this;
		var id = this.id;

		// Content of every language
		var n1 = a.replace('blk', ''), n2 = b.replace('blk', '');
		this.card.querySelectorAll('.SwiperSlideFields__lang').forEach(function(lang) {
			var r1 = lang.querySelector('.SwiperBlock[data-block="' + n1 + '"] textarea'), r2 = lang.querySelector('.SwiperBlock[data-block="' + n2 + '"] textarea');
			if(!r1 || !r2) return;
			var get = function(ta) {
				var inst = window.CKEDITOR && ta.id && window.CKEDITOR.instances[ta.id];
				return inst && inst.status === 'ready' ? inst.getData() : ta.value;
			};
			var set = function(ta, value) {
				var inst = window.CKEDITOR && ta.id && window.CKEDITOR.instances[ta.id];
				if(inst && inst.status === 'ready') inst.setData(value);
				ta.value = value;
			};
			var v1 = get(r1), v2 = get(r2);
			set(r1, v2);
			set(r2, v1);
		});

		var swap = function(obj) {
			var t = obj[a];
			if(obj[b] !== undefined) obj[a] = obj[b]; else delete obj[a];
			if(t !== undefined) obj[b] = t; else delete obj[b];
		};

		// Positions (desktop and mobile)
		['desktop', 'mobile'].forEach(function(view) {
			var set = self.sets[view];
			if(!set || !set[a] || !set[b]) return;
			var t = set[a]; set[a] = set[b]; set[b] = t;
			self.setInputs[view].value = setToString(set);
		});
		// Widths per language
		Object.keys(this.langW).forEach(function(lang) {
			['desktop', 'mobile'].forEach(function(view) { if(self.langW[lang][view]) swap(self.langW[lang][view]); });
		});
		this.saveLangWidths();
		// Background, visibility, mobile text size, mobile typography
		swap(this.bgs);
		if(this.bgCustom) swap(this.bgCustom);
		if(this.bgInput) this.bgInput.value = bgsToString(this.bgs);
		swap(this.hide);
		if(this.hideInput) this.hideInput.value = hideToString(this.hide);
		swap(this.scales);
		if(this.scaleInput) this.scaleInput.value = scalesToString(this.scales);
		swap(this.mtype);
		if(this.mtypeInput) this.mtypeInput.value = Object.keys(this.mtype).length ? JSON.stringify(this.mtype) : '';

		// Form fields: timeline and alignment
		var swapInputs = function(selector) {
			var x = self.card.querySelector(selector.replace('%', a)), y = self.card.querySelector(selector.replace('%', b));
			if(!x || !y) return;
			var t = x.value;
			x.value = y.value;
			y.value = t;
			['input', 'change'].forEach(function(type) {
				x.dispatchEvent(new Event(type, { bubbles: true }));
				y.dispatchEvent(new Event(type, { bubbles: true }));
			});
		};
		['s', 'd', 't'].forEach(function(k) { swapInputs('input[name="swiper_tl_' + id + '_%_' + k + '"]'); });
		['in', 'out'].forEach(function(k) { swapInputs('select[name="swiper_tl_' + id + '_%_' + k + '"]'); });
		swapInputs('input[type="hidden"][name="swiper_alignel_' + id + '_%"]');
		swapInputs('input[type="hidden"][name="swiper_alignm_' + id + '_%"]');
		swapInputs('input[type="hidden"][name="swiper_btnfull_' + id + '_%"]');
		swapInputs('input[name="swiper_btnfullh_' + id + '_%"]');

		if(this.selected === a) this.selected = b; else if(this.selected === b) this.selected = a;
		this.syncBgUi();
		this.syncHideUi();
		this.syncScaleUi();
		this.key = '';
		this.render(true);
	};

	Preview.prototype.resetElement = function(name) {
		var view = this.view;
		this.ensureSet(view);
		var set = this.sets[view];
		if(!set || !set[name]) return;
		var box;
		if(view === 'mobile' && this.sets.desktop && this.sets.desktop[name]) {
			box = copyBox(this.sets.desktop[name]);
		} else {
			var i = ELEMENTS.indexOf(name);
			var base = (i > 0 && set[ELEMENTS[0]]) ? set[ELEMENTS[0]] : (this.cfg.legacy || { x: 5, y: 60, w: 60 });
			box = isBtn(name) ? defaultBox(name, i, base) : { x: base.x, y: clamp(base.y + 12 * stepOf(name, i), 0, 90), w: base.w };
		}
		set[name] = box;
		this.setInputs[view].value = setToString(set);
		var self = this;
		Object.keys(this.langW).forEach(function(lang) {
			if(self.langW[lang][view]) delete self.langW[lang][view][name];
		});
		this.saveLangWidths();
		this.render(true);
	};

	/**
	 * Select an element of the preview: it gets a frame and a gear; with openPanel the settings panel
	 * below the preview shows its settings ('' clears the selection and closes the panel)
	 */
	Preview.prototype.select = function(name, openPanel, only, keepTab) {
		this.selected = name || '';
		// Slide settings: the layout changes (settings in full width below the preview, no layers), see the CSS
		if(this.card) { if(name === 'slide') this.card.setAttribute('data-sw-slide', '1'); else this.card.removeAttribute('data-sw-slide'); }
		if(name && !keepTab) this.setTab('settings');
		if(this.panel) {
			var open = !!name;
			var label = '';
			this.bgBox.querySelectorAll('.SwiperPreview__bgrow, .SwiperPreview__sliderow').forEach(function(row) {
				var on = !!name && row.getAttribute('data-el') === name;
				row.classList.toggle('is-sel', on);
				if(on) label = row.getAttribute('data-label') || name;
			});
			this.panel.querySelector('.SwiperPreview__paneltitle').textContent = label;
			this.panel.querySelector('.SwiperPreview__tocontent').hidden = !/^(blk|btn|img|ico)\d+$/.test(name || '');
			this.panel.hidden = !open;
			var emptyNote = this.side && this.side.querySelector('.SwiperSide__empty'); // text and button "slide settings"
			if(emptyNote) emptyNote.hidden = open;
			// only: 'look' | 'pos' | 'anim' | 'vis' | 'rot' = that section of the accordion is open (from the gear menu); else the last one
			this.buildAccordion(only);
			this.syncIconLook(name);
		}
		this.placeVis();
		this.placeStyling();
		if(only === 'look' && this.accSection === 'look') this.firstStylingTab();
		if(this.nav) this.syncNav();
		this.syncTlEdit();
		this.markSelected();
		this.syncLayerGroups();
		// The quick position cell is only checked for the element whose settings are shown
		this.syncQuickPos();
		this.syncAnimGroups();
	};

	/**
	 * Desktop view: the styling of the selected text block or button (colors, shape, border, shadow, text, icon) is shown in the
	 * settings panel next to the preview, as a menu with one entry per area. The area itself stays one set of controls: it is
	 * moved into the panel while its element is selected and back to its card afterwards.
	 */
	/**
	 * A button with CSS classes of its own is styled by these classes only: the styling settings next to the preview, the
	 * button size and the text size are hidden (the choice of the icon and its position stay, they are content)
	 */
	Preview.prototype.isOwnButton = function(name) {
		var m = /^btn(\d+)$/.exec(name);
		if(!m || !this.card) return false;
		var row = this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row')[parseInt(m[1], 10) - 1];
		var inp = row ? row.querySelector('.SwiperButtons__class') : null;
		return !!(inp && inp.value.trim() !== '');
	};

	/** An icon with CSS classes of its own is styled by these classes only: its styling and rotation settings are hidden */
	Preview.prototype.isOwnIcon = function(name) {
		var row = this.iconRow(name);
		var inp = row ? row.querySelector('.SwiperIcons__class') : null;
		return !!(inp && inp.value.trim() !== '');
	};

	/** CSS class(es) of a text block (field of its card; the same in all languages) */
	Preview.prototype.blockClass = function(name) {
		var inp = this.card ? this.card.querySelector('.SwiperBlock[data-block="' + String(name).slice(3) + '"] .SwiperBlock__class') : null;
		return inp ? inp.value.trim() : '';
	};

	Preview.prototype.isOwnBlock = function(name) {
		return /^blk\d+$/.test(name) && this.blockClass(name) !== '';
	};

	/** CSS class(es) of an image element (field of its card) */
	Preview.prototype.imageClass = function(name) {
		var card = this.card ? this.card.querySelector('.SwiperImage[data-image="' + String(name).slice(3) + '"]') : null;
		var inp = card ? card.querySelector('.SwiperImage__class') : null;
		return inp ? inp.value.trim() : '';
	};

	Preview.prototype.isOwnImage = function(name) {
		return this.imageClass(name) !== '';
	};

	/** Icon or image with CSS classes of its own (no styling, no rotation) */
	Preview.prototype.isOwnElement = function(name) {
		return (isIco(name) && this.isOwnIcon(name)) || (isImg(name) && this.isOwnImage(name));
	};

	Preview.prototype.syncOwnButtons = function() {
		var self = this;
		if(!this.card) return;
		// Icons: the sections of the settings panel depend on the CSS class
		var ownIco = Array.prototype.slice.call(this.card.querySelectorAll('.SwiperIcons__row')).map(function(r) {
			var inp = r.querySelector('.SwiperIcons__class');
			return inp && inp.value.trim() !== '' ? r.getAttribute('data-n') : '';
		}).join(',') + '|' + [1, 2, 3, 4].map(function(n) { return self.isOwnImage('img' + n) ? n : ''; }).join(',') + '|' +
			[1, 2, 3, 4, 5, 6, 7, 8].map(function(n) { return self.isOwnBlock('blk' + n) ? n : ''; }).join(',');
		// Text blocks: with CSS classes of their own only the icon choice of the styling stays (CSS: .is-own), also the mobile text settings go
		for(var bn = 1; bn <= 8; bn++) {
			(function(name) {
				var own = self.isOwnBlock(name);
				var boxes = Array.prototype.slice.call(self.card.querySelectorAll('.SwiperStyling[data-el="' + name + '"]'));
				(self.movedStyling || []).forEach(function(m) { if(m.box && m.box.getAttribute('data-el') === name && boxes.indexOf(m.box) < 0) boxes.push(m.box); });
				boxes.forEach(function(box) { box.classList.toggle('is-own', own); });
				var brow = self.bgBox && self.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"]');
				if(brow) brow.classList.toggle('is-ownbtn', own);
			})('blk' + bn);
		}
		if(ownIco !== this.ownIcoKey) {
			this.ownIcoKey = ownIco;
			if(this.selected && (isIco(this.selected) || isImg(this.selected) || /^blk\d+$/.test(this.selected)) && this.acc) this.buildAccordion();
		}
		this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row').forEach(function(row, i) {
			var inp = row.querySelector('.SwiperButtons__class');
			var own = !!(inp && inp.value.trim() !== '');
			var name = 'btn' + (i + 1);
			var setOff = function(el, off) {
				if(el.classList.contains('SwiperStyling__off') === off) return;
				el.classList.toggle('SwiperStyling__off', off);
				el.inert = off;
			};
			var boxes = Array.prototype.slice.call(row.querySelectorAll('.SwiperStyling'));
			(self.movedStyling || []).forEach(function(m) { if(m.box && m.parent && row.contains(m.parent) && boxes.indexOf(m.box) < 0) boxes.push(m.box); });
			// The CSS hides everything but the icon choice in a box with is-own
			boxes.forEach(function(box) { box.classList.toggle('is-own', own); });
			// Mobile text size and button height in the card of the element
			var bgrow = self.bgBox && self.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"]');
			if(bgrow) bgrow.classList.toggle('is-ownbtn', own);
			// Button size of the slide and text size of the element
			var ex = (self.btnExtras && self.btnExtras[name]) || row.querySelector('.SwiperPreview__btnextra');
			var size = ex && ex.querySelector('.SwiperPreview__btnsize');
			if(size) setOff(size, own);
			self.el.querySelectorAll('.SwiperPreview__scalerange[data-el="' + name + '"]').forEach(function(range) {
				var label = range.closest('label');
				if(label) setOff(label, own);
			});
		});
	};

	/**
	 * Settings that depend on another setting are hidden while that one is "off" (read from the controls themselves):
	 * gradient angle (needs a gradient end color), border style / colors (need a border width), shadow opacity / color
	 * (need a shadow), all icon settings (need an icon), icon shadow values (need an icon shadow), icon animation duration
	 * (needs an animation)
	 */
	Preview.prototype.condVis = function() {
		var roots = [this.card, this.el].filter(Boolean);
		var boxes = [];
		roots.forEach(function(r) { r.querySelectorAll('.SwiperStyling').forEach(function(b) { if(boxes.indexOf(b) < 0) boxes.push(b); }); });
		var q = function(box, sel) { return box.querySelector(sel); };
		var off = function(el, hide) { if(el) el.classList.toggle('sw-cv-off', !!hide); };
		var lab = function(box, sel) { var c = q(box, sel); return c ? c.closest('label') : null; };
		var colorRow = function(box, key) { return q(box, '.SwiperPreview__btntext[data-key="' + key + '"]'); };
		var colorOn = function(box, key) { var r = colorRow(box, key), sl = r && r.querySelector('select'); return !!(sl && sl.value !== ''); };
		boxes.forEach(function(box) {
			// Cut-out button forms (chevron, notched): no border, no shadow
			var spI = q(box, '.SwiperStyling__val[data-k="sp"]');
			var cut = !!(spI && /^(chev|notl|notr)$/.test(spI.value));

			// Gradient angle: only with a gradient end color
			var gOn = colorOn(box, 'bgG') || colorOn(box, 'g');
			// Image element: the gradient needs a background color
			var imgBg = q(box, '.SwiperStyling__ctrls .SwiperPreview__bgcolor');
			if(imgBg && colorRow(box, 'g')) {
				var hasBg = imgBg.value !== '';
				off(colorRow(box, 'g'), !hasBg);
				gOn = gOn && hasBg;
			}
			if(colorRow(box, 'bgG') || colorRow(box, 'g')) {
				off(lab(box, '.SwiperPreview__bgd'), !gOn);
				off(lab(box, '.SwiperPreview__bxgd'), !gOn);
			}
			// Border: style and colors only with a width above 0
			var bw = q(box, '.SwiperPreview__bdw') || q(box, '.SwiperPreview__bxw');
			if(bw) {
				var bOn = (parseInt(bw.value, 10) || 0) > 0;
				off(lab(box, '.SwiperPreview__bdssel'), !bOn || cut);
				off(lab(box, '.SwiperPreview__bxbs'), !bOn);
				['bdC', 'bdH', 'bc'].forEach(function(k) { off(colorRow(box, k), !bOn); });
			}
			// Shadow: opacity and color only with a shadow 
			var sh = q(box, '.SwiperPreview__shsel') || q(box, '.SwiperPreview__bxsh');
			if(sh) {
				var sOn = sh.value !== '';
				off(lab(box, '.SwiperPreview__sha'), !sOn);
				off(lab(box, '.SwiperPreview__bxsa'), !sOn);
				['.SwiperPreview__bxshx', '.SwiperPreview__bxshy', '.SwiperPreview__bxshb', '.SwiperPreview__shx', '.SwiperPreview__shy', '.SwiperPreview__shb'].forEach(function(k) { off(lab(box, k), !sOn); });
				['shC', 'sc'].forEach(function(k) { off(colorRow(box, k), !sOn); });
			}
			// Icon of a button: without an icon only the choice stays (the reset of the area belongs to a chosen icon)
			var iv = q(box, '.SwiperIcon__value');
			var grp = iv ? iv.closest('.SwiperStyling__group--icon') : null;
			var iOn = !!(iv && iv.value !== '');
			if(grp) {
				Array.prototype.forEach.call(grp.children, function(c) {
					if(c.classList.contains('SwiperStyling__sub') || c.classList.contains('SwiperIconPicker') || c.contains(iv)) return; // the grid to choose an icon stays
					off(c, !iOn);
				});
				// Icon shadow: values only with a shadow; animation: duration only with an animation
				var is = q(grp, '.SwiperPreview__icssel');
				if(is) {
					['.SwiperPreview__icsx', '.SwiperPreview__icsy', '.SwiperPreview__icsb', '.SwiperPreview__icsa'].forEach(function(k) { off(lab(grp, k), is.value === ''); });
					off(colorRow(grp, 'icsC'), is.value === '');
				}
				var ia = q(grp, '.SwiperPreview__iasel');
				if(ia) off(lab(grp, '.SwiperPreview__iad'), ia.value === '');
			}
		});
	};

	Preview.prototype.placeStyling = function() {
		var self = this;
		if(!this.bgBox || !this.card) return;
		(this.movedStyling || []).forEach(function(m) {
			m.box.classList.remove('is-inpanel');
			if(m.parent && m.parent.isConnected) m.parent.insertBefore(m.box, m.next && m.next.parentNode === m.parent ? m.next : null);
			else if(m.box.parentNode) m.box.parentNode.removeChild(m.box);
		});
		this.movedStyling = [];
		var name = this.selected;
		if((this.view !== 'desktop' && !isImg(name)) || !name || !this.panel || this.panel.hidden) return; // small view: only the image (its zoom is in the Styling card)
		var row = this.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"]');
		if(!row || row.classList.contains('is-viewhidden')) return;
		var box = null;
		if(/^(blk|img)\d+$/.test(name)) {
			var list = Array.prototype.slice.call(this.card.querySelectorAll('.SwiperStyling[data-el="' + name + '"]'));
			box = list.filter(function(b) { return b.offsetParent !== null; })[0] || list[0] || null;
		} else {
			var m = /^btn(\d+)$/.exec(name);
			var br = m ? this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row')[parseInt(m[1], 10) - 1] : null;
			box = br ? br.querySelector('.SwiperStyling') : null;
		}
		if(!box || !box.parentNode) return;
		this.movedStyling.push({ box: box, parent: box.parentNode, next: box.nextSibling });
		var tools = row.querySelector(':scope > .SwiperPreview__rowtools');
		row.insertBefore(box, tools || null);
		box.classList.add('is-inpanel');
		this.syncOwnButtons();
	};

	/** An element that is hidden in the current view has no further settings there: only the "Hide on" toggles stay */
	Preview.prototype.syncViewHidden = function() {
		var self = this;
		if(!this.bgBox) return;
		var L = this.cfg.labels || {};
		var btnRows = this.card ? Array.prototype.slice.call(this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row')) : [];
		this.bgBox.querySelectorAll('.SwiperPreview__bgrow[data-el]').forEach(function(row) {
			var name = row.getAttribute('data-el');
			var h = self.hide[name];
			var off = !!(h && h[self.view]);
			row.classList.toggle('is-viewhidden', off);
			row.setAttribute('data-hidenote', off ? (L.hiddenHere || 'This element is hidden in this view.') : '');
			// Styling of the element in its editor card
			var boxes = [];
			if(/^(blk|img)\d+$/.test(name)) boxes = Array.prototype.slice.call(self.card.querySelectorAll('.SwiperStyling[data-el="' + name + '"]'));
			else {
				var m = /^btn(\d+)$/.exec(name);
				var br = m ? btnRows[parseInt(m[1], 10) - 1] : null;
				if(br) boxes = Array.prototype.slice.call(br.querySelectorAll('.SwiperStyling'));
			}
			boxes.forEach(function(b) { b.classList.toggle('is-viewhidden', off); });
		});
		if(this.selected && this.acc) this.buildAccordion();
	};

	/**
	 * Mobile view: "Hide on desktop / mobile" of the selected element sits below the preview (left column), not in the settings panel
	 * (right column). In every other case the toggles stay in the card of their element.
	 */
	Preview.prototype.placeVis = function() {
		if(!this.bgBox || !this.frameBox) return;
		if(!this.hideBar) {
			var bar = document.createElement('div');
			bar.className = 'SwiperPreview__hidebar';
			var mainBox2 = this.frameBox.closest('.SwiperPreview__main') || this.frameBox;
		mainBox2.parentNode.insertBefore(bar, mainBox2.nextSibling);
			this.hideBar = bar;
		}
		var bar = this.hideBar, self = this;
		// Back to the card
		Array.prototype.slice.call(bar.children).forEach(function(vis) {
			var row = self.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + vis.getAttribute('data-el') + '"]');
			if(row) row.insertBefore(vis, row.children[1] || null);
		});
		// The toggles stay in the card (first entry, left aligned)
		return;
		var name = this.selected;
		if(this.view !== 'mobile' || !name || !this.panel || this.panel.hidden) return;
		var row = this.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"]');
		var v = row && row.querySelector(':scope > .SwiperPreview__vis');
		if(v) bar.appendChild(v);
	};

	/** Jump to the open settings panel with a smooth scroll (a little air above it) */
	Preview.prototype.scrollToPanel = function() {
		var self = this;
		if(!this.panel || this.panel.hidden) return;
		window.requestAnimationFrame(function() {
			var y = self.panel.getBoundingClientRect().top + window.pageYOffset - 70;
			try { window.scrollTo({top: Math.max(0, y), behavior: 'smooth'}); }
			catch(err) { window.scrollTo(0, Math.max(0, y)); }
		});
	};

	/** Frame and gear on the preview elements (the elements are rebuilt on every render) */
	Preview.prototype.markSelected = function() {
		var layer = this.parts && this.parts.layer;
		var gearTip = String((this.cfg.labels || {}).gearTip || 'Settings of this element for the current view (desktop or mobile): click to open the menu.').replace(/"/g, '&quot;');
		if(!layer) return;
		var selected = this.selected;
		if(this.parts.slide) this.parts.slide.classList.toggle('sw-slide-sel', selected === 'slide');
		var gearBtn = this.el.querySelector('.SwiperPreview__slidegear');
		if(gearBtn) {
			gearBtn.classList.toggle('is-active', selected === 'slide');
			gearBtn.setAttribute('aria-pressed', selected === 'slide' ? 'true' : 'false');
		}
		var self = this;
		var sr = this.parts.slide ? this.parts.slide.getBoundingClientRect() : null;
		var ui = 1;
		try { ui = parseFloat(this.doc.documentElement.style.getPropertyValue('--sw-ui')) || 1; } catch(err) { ui = 1; }
		layer.querySelectorAll('[data-el]').forEach(function(node) {
			node.classList.toggle('sw-sel', node.getAttribute('data-el') === selected);
			// Badge with the name of the element (the same name as in the settings)
			var nm = node.getAttribute('data-el');
			var row = self.bgBox ? self.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + nm + '"]') : null;
			var label = (row && row.getAttribute('data-label')) || nm;
			var badge = node.querySelector(':scope > .sw-badge');
			if(!badge) {
				badge = node.ownerDocument.createElement('span');
				badge.className = 'sw-badge';
				node.appendChild(badge);
			}
			var off = !!(self.hide[nm] && self.hide[nm][self.view]);
			var bkey = (off ? '1' : '0') + label;
			if(badge.getAttribute('data-k') !== bkey) {
				badge.setAttribute('data-k', bkey);
				badge.textContent = '';
				if(off) badge.insertAdjacentHTML('beforeend', EYE_OFF);
				badge.appendChild(node.ownerDocument.createTextNode(label));
			}
			badge.classList.toggle('sw-badge-off', off);
			// Too close to the top edge of the slide: the badge sits inside the frame
			var nr = node.getBoundingClientRect();
			badge.classList.toggle('sw-badge-in', !!sr && nr.top - sr.top < 26 * ui);
			if(!node.querySelector(':scope > .sw-gear')) {
				node.insertAdjacentHTML('beforeend', '<button type="button" class="sw-gear" tabindex="-1" aria-label="Settings" title="' + gearTip + '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></button>');
			}
		});
	};

	/* ---- timeline settings below the preview ---- */

	/**
	 * The timeline fields of all elements move into one area below the timeline overview; it shows the fields of the
	 * selected element. (The overview itself is made by InputfieldSwiperSlider.js and sits between the preview and this area.)
	 */
	Preview.prototype.initTlEdit = function() {
		var self = this;
		if(!this.frameBox || !this.bgBox) return;
		var L = this.cfg.labels || {};
		// The animation settings of an element are a group "Animation" in its settings (right column)
		this.bgBox.querySelectorAll('.SwiperPreview__bgrow[data-el]').forEach(function(row) {
			var tl = row.querySelector('details.SwiperTl');
			if(!tl) return;
			var group = document.createElement('div');
			group.className = 'SwiperAnimGroup';
			var gt = document.createElement('div');
			gt.className = 'SwiperAnimGroup__title';
			gt.textContent = L.gearAnim || 'Animation';
			group.appendChild(gt);
			tl.parentNode.insertBefore(group, tl);
			group.appendChild(tl);
			tl.open = true;
		});
		this.tlEdit = null;
		this.bgBox.addEventListener('input', function() { self.syncAnimGroups(); });
		this.bgBox.addEventListener('change', function() { self.syncAnimGroups(); });
		this.syncAnimGroups();
		// A click on a name in the overview selects the element
		this.el.addEventListener('click', function(e) {
			var nm = e.target.closest ? e.target.closest('.SwiperTlAll__name') : null;
			var row = nm && nm.closest('.SwiperTlAll__row');
			if(row && row.getAttribute('data-name')) self.select(row.getAttribute('data-name'), false);
		});
		this.syncTlEdit();
	};

	Preview.prototype.syncTlEdit = function() {
		var box = this.tlEdit;
		if(!box) return;
		var L = this.cfg.labels || {};
		var name = ELEMENTS.indexOf(this.selected) !== -1 ? this.selected : '';
		var label = '';
		if(name && this.bgBox) {
			var row = this.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"]');
			label = row ? (row.getAttribute('data-label') || name) : name;
		}
		box.querySelectorAll('details.SwiperTl').forEach(function(tl) {
			var on = !!name && tl.getAttribute('data-el') === name;
			tl.classList.toggle('is-sel', on);
			if(on) tl.open = true;
		});
		box.classList.toggle('has-sel', !!name);
		box.querySelector('.SwiperTlEdit__title').textContent = name ? (L.tlTitle || 'Timeline of %s').replace('%s', label) : '';
	};

	/* ---- gear menu of an element ---- */

	Preview.prototype.closeGearMenu = function() {
		if(this.gearMenu && this.gearMenu.parentNode) this.gearMenu.parentNode.removeChild(this.gearMenu);
		this.gearMenu = null;
		this.gearFor = '';
	};

	Preview.prototype.toggleGearMenu = function(name, gear) {
		var self = this;
		var L = this.cfg.labels || {};
		if(this.gearMenu && this.gearFor === name) { this.closeGearMenu(); return; }
		this.closeGearMenu();
		var items = [['content', L.gearContent || 'Content', '<path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h10"/>']];
		var ownIco = this.isOwnElement(name);
		if(!ownIco && ((this.view !== 'mobile' && (isBtn(name) || /^blk\d+$/.test(name))) || isIco(name) || isImg(name))) items.push(['look', this.view === 'mobile' ? (L.gearMobile || 'Mobile settings') : (L.gearLook || 'Styling'), '<path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.8-.9 1.8-1.8 0-.5-.2-.9-.5-1.2-.3-.3-.5-.7-.5-1.2 0-1 .8-1.8 1.8-1.8H17a4 4 0 0 0 4-4c0-4.4-4-8-9-8z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10.5" cy="7" r="1"/><circle cx="15" cy="7" r="1"/>']);
		if(this.view !== 'mobile' && !ownIco && (isImg(name) || isIco(name))) items.push(['rot', L.gearRot || 'Rotation', '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 3v6h-6"/>']);
		if(this.view === 'mobile' && !isImg(name) && !isIco(name)) items.push(['mob', L.gearMobile || 'Mobile settings', '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>']);
		items.push(['pos', L.gearPos || 'Position', ROW_ICONS.position]);
		items.push(['anim', L.gearAnim || 'Animation', '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>']);
		items.push(['vis', L.gearVis || 'Visibility', '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/>']);
		// Mobile view: only the mobile settings (they open in the panel next to the preview)
		if(this.view === 'mobile') {
			items = items.filter(function(it) { return it[0] === 'pos' || it[0] === 'mob' || it[0] === 'vis' || (it[0] === 'look' && (isImg(name) || isIco(name))) || (it[0] === 'anim' && self.hasAnim(name)); }); // images and icons: the zoom of the small view sits in their Styling
		}
		var menu = document.createElement('div');
		menu.className = 'SwiperGearMenu';
		menu.setAttribute('role', 'menu');
		menu.innerHTML = items.map(function(it) {
			return '<button type="button" role="menuitem" data-go="' + it[0] + '"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + it[2] + '</svg><span>' + esc(it[1]) + '</span></button>';
		}).join('');
		document.body.appendChild(menu);
		// Next to the gear (the preview is scaled)
		var ir = this.iframe.getBoundingClientRect();
		var k = ir.width / (this.iframe.offsetWidth || ir.width || 1);
		var gr = gear.getBoundingClientRect();
		var x = ir.left + gr.left * k, y = ir.top + gr.bottom * k + 4;
		var mw = menu.offsetWidth, mh = menu.offsetHeight;
		x = Math.max(8, Math.min(x, window.innerWidth - mw - 8));
		if(y + mh > window.innerHeight - 8) y = Math.max(8, ir.top + gr.top * k - mh - 4);
		menu.style.left = Math.round(x) + 'px';
		menu.style.top = Math.round(y) + 'px';
		this.gearMenu = menu;
		this.gearFor = name;
		menu.addEventListener('click', function(e) {
			var b = e.target.closest ? e.target.closest('button[data-go]') : null;
			if(!b) return;
			e.preventDefault();
			var go = b.getAttribute('data-go');
			self.closeGearMenu();
			self.gearGo(name, go);
		});
		if(!this.gearBound) {
			this.gearBound = true;
			document.addEventListener('mousedown', function(e) {
				if(self.gearMenu && !self.gearMenu.contains(e.target)) self.closeGearMenu();
			}, true);
			document.addEventListener('keydown', function(e) { if(e.key === 'Escape') self.closeGearMenu(); });
			window.addEventListener('scroll', function() { self.closeGearMenu(); }, { passive: true });
		}
	};

	/** Go to the settings an entry of the gear menu points to */
	/** Mark the "Animation" groups of elements that have an animation (the mobile view offers only those) */
	Preview.prototype.syncAnimGroups = function() {
		var self = this;
		if(!this.bgBox) return;
		this.bgBox.querySelectorAll('.SwiperAnimGroup').forEach(function(g) {
			var tl = g.querySelector('details.SwiperTl');
			g.classList.toggle('has-anim', !!tl && self.hasAnim(tl.getAttribute('data-el')));
		});
	};

	/** Does the element have an animation (timeline) set? */
	Preview.prototype.hasAnim = function(name) {
		var tl = this.bgBox && this.bgBox.querySelector('details.SwiperTl[data-el="' + name + '"]');
		if(!tl) return false;
		var num = function(suffix) { var i = tl.querySelector('input[name$="_' + suffix + '"]'); return i ? parseFloat(i.value) || 0 : 0; };
		var sel = function(suffix) { var i = tl.querySelector('select[name$="_' + suffix + '"]'); return i ? i.value : ''; };
		return num('s') > 0 || num('d') > 0 || sel('in') !== '' || sel('out') !== '';
	};

	Preview.prototype.gearGo = function(name, go) {
		var self = this;
		if(go === 'content') { this.jumpToInput(name); return; }
		if(go === 'look' && (this.view === 'desktop' || isImg(name) || isIco(name)) && this.panel) {
			// The styling opens in the settings panel next to the preview
			this.select(name, true, 'look');
			this.scrollToPanel();
			return;
		}
		if(go === 'look') {
			var m = /^btn(\d+)$/.exec(name);
			var row = m ? this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row')[parseInt(m[1], 10) - 1] : null;
			var card = row && row.querySelector('.SwiperBCard--look');
			if(!m) {
				// Text block: its styling area (tabs) in the visible language
				var boxes = Array.prototype.slice.call(this.card.querySelectorAll('.SwiperStyling[data-el="' + name + '"]')).filter(function(b) { return b.offsetParent !== null; });
				card = boxes[0] || null;
			}
			if(!card) return;
			var y = card.getBoundingClientRect().top + window.pageYOffset - this.dockClearance();
			try { window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' }); } catch(err) { window.scrollTo(0, Math.max(0, y)); }
			card.classList.remove('is-flash');
			void card.offsetWidth;
			card.classList.add('is-flash');
			setTimeout(function() { card.classList.remove('is-flash'); }, 2200);
			return;
		}
		if(go === 'anim') {
			this.select(name, true, 'anim');
			this.scrollToPanel();
			var grp = this.bgBox && this.bgBox.querySelector('.SwiperPreview__bgrow[data-el="' + name + '"] .SwiperAnimGroup');
			if(grp) {
				grp.classList.remove('is-flash');
				void grp.offsetWidth;
				grp.classList.add('is-flash');
				setTimeout(function() { grp.classList.remove('is-flash'); }, 2200);
			}
			return;
		}
		this.select(name, true, go === 'pos' || go === 'vis' || go === 'rot' || go === 'mob' ? go : '');
		this.scrollToPanel();
	};

	/** Space above the target of a jump (the target must not hide below the admin header) */
	Preview.prototype.dockClearance = function() { return 90; };

	/** The size of the buttons sits in the "Appearance" card of each button, so it can be set next to the other looks */
	Preview.prototype.placeSizes = function() {
		if(!this.card || !this.bgBox) return;
		var self = this;
		if(!this.btnExtras) {
			this.btnExtras = {};
			this.bgBox.querySelectorAll('.SwiperPreview__bgrow[data-el]').forEach(function(row) {
				var n = row.getAttribute('data-el');
				var ex = isBtn(n) ? row.querySelector('.SwiperPreview__btnextra') : null;
				if(ex) self.btnExtras[n] = ex;
			});
		}
		this.card.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row').forEach(function(row, i) {
			var ex = self.btnExtras['btn' + (i + 1)];
			var look = row.querySelector('.SwiperBCard--look');
			var title = look && look.querySelector('.SwiperBCard__title');
			if(!ex || !title || ex.parentNode === look) return;
			look.insertBefore(ex, title.nextSibling);
		});
	};

	/**
	 * Pill click: texts and buttons jump to their input (text editor, button label); the slide opens its settings.
	 * The element is selected in the preview, but the timeline settings are not opened.
	 */
	Preview.prototype.jumpToInput = function(name) {
		var self = this;
		var m = /^(blk|btn|img|ico)(\d+)$/.exec(name);
		if(!m) {
			this.select(name, true);
			this.scrollToPanel();
			return;
		}
		// The fields of the content are edited in the desktop view only (the mobile view hides them): switch first
		if(this.view === 'mobile') this.setView('desktop');
		this.select(name, false);
		var n = parseInt(m[2], 10);
		var cands = m[1] === 'blk'
			? this.card.querySelectorAll('.SwiperBlock[data-block="' + n + '"]')
			: (m[1] === 'img' ? this.card.querySelectorAll('.SwiperImage[data-image="' + n + '"]') : (m[1] === 'ico' ? this.card.querySelectorAll('.SwiperIcons__row[data-n="' + n + '"]') : [this.card.querySelectorAll('.SwiperButtons__row')[n - 1]]));
		var NSM = window.SwiperSliderModule || {};
		if(NSM.revealArea && cands[0]) NSM.revealArea(cands[0]);
		var target = null;
		Array.prototype.forEach.call(cands, function(c) {
			if(c && !target && (c.offsetWidth || c.offsetHeight || c.getClientRects().length)) target = c;
		});
		if(!target) return;
		var y = target.getBoundingClientRect().top + window.pageYOffset - 90;
		try { window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' }); }
		catch(err) { window.scrollTo(0, Math.max(0, y)); }
		target.classList.remove('is-flash');
		void target.offsetWidth;
		target.classList.add('is-flash');
		setTimeout(function() { target.classList.remove('is-flash'); }, 2200);
		// The label of a button gets the cursor; the text editor is left alone (it loads on its own)
		if(m[1] === 'btn') {
			var input = target.querySelector('.SwiperButtons__langline:not([hidden]) .SwiperButtons__labelinput') || target.querySelector('.SwiperButtons__labelinput');
			if(input) setTimeout(function() { try { input.focus({ preventScroll: true }); } catch(err) { input.focus(); } }, 400);
		}
	};

	/** Row of clickable pills below the accordion header: every element of the slide (not the slide itself) */
	Preview.prototype.syncNav = function() {
		var self = this;
		if(!this.bgBox || !this.panel) return;
		var L = this.cfg.labels || {};
		var items = [];
		this.bgBox.querySelectorAll('.SwiperPreview__sliderow, .SwiperPreview__bgrow').forEach(function(row) {
			var name = row.getAttribute('data-el');
			if(!name || name === 'slide' || row.hidden || row.style.display === 'none') return; // the slide has its own entry in the list of layers
			items.push({ name: name, label: row.getAttribute('data-label') || name });
		});
		var sig = JSON.stringify(items);
		if(!this.nav) {
			var nav = document.createElement('div');
			nav.className = 'SwiperElNav';
			nav.setAttribute('role', 'group');
			nav.setAttribute('aria-label', L.elNav || 'Elements');
			nav.addEventListener('click', function(e) {
				var pill = e.target.closest ? e.target.closest('.SwiperElNav__pill') : null;
				if(!pill) return;
				e.preventDefault();
				self.jumpToInput(pill.getAttribute('data-el'));
			});
			this.nav = nav;
			this.navSig = '';
		}
		if(sig !== this.navSig) {
			this.navSig = sig;
			var icon = function(name) { return name === 'slide' ? 'fa-sliders' : (isBtn(name) ? 'fa-mouse-pointer' : (isImg(name) ? 'fa-image' : (isIco(name) ? 'fa-star' : 'fa-font'))); };
			this.nav.innerHTML = '<span class="SwiperElNav__title">' + esc(L.elNav || 'Elements') + '</span>' + items.map(function(it) {
				return '<button type="button" class="SwiperElNav__pill" data-el="' + esc(it.name) + '" title="' + esc(L.elNavTitle || '') + '">' +
					'<i class="fa fa-fw ' + icon(it.name) + '" aria-hidden="true"></i>' + esc(it.label) + '</button>';
			}).join('');
		}
		// Right below the accordion header of the slide (the header is made by InputfieldSwiperSlider.js)
		var item = this.card && this.card.closest('.gridImage');
		var head = item && item.querySelector('.SwiperItem__head');
		if(head) {
			if(head.nextElementSibling !== this.nav) head.parentNode.insertBefore(this.nav, head.nextSibling);
		} else if(this.card && this.nav.parentNode !== this.card) {
			this.card.insertBefore(this.nav, this.card.firstChild);
		}
		this.nav.querySelectorAll('.SwiperElNav__pill').forEach(function(b) {
			b.classList.toggle('is-active', b.getAttribute('data-el') === self.selected && !!self.panel && !self.panel.hidden);
		});
	};

	/* ---- quick position (3 x 3 cells) ---- */

	var QUICK_MARGIN = 4; // distance to the edge of the slide in percent of its width

	/** Click on a cell of the grid in the settings of an element */
	/** Slider-wide switches of the mobile view: the same value on every slide of the field */
	Preview.prototype.syncGeneral = function() {
		var doc = this.doc;
		if(!doc || !doc.documentElement) return;
		var on = function(key) { var f = this.field('input.SwiperGeneral__val[data-gen="' + key + '"]'); return !!f && f.value === '1'; }.bind(this);
		var mob = this.view === 'mobile';
		doc.documentElement.classList.toggle('sw-nonav', mob && on('navm'));
		doc.documentElement.classList.toggle('sw-nopag', mob && on('pagm'));
	};

	Preview.prototype.bindQuickPos = function() {
		var self = this;
		// Dependent settings are shown or hidden after every change of a control (also after the icon was chosen in the dialog)
		var cvTimer = null;
		['input', 'change', 'click'].forEach(function(t) {
			document.addEventListener(t, function() {
				if(cvTimer) return;
				cvTimer = setTimeout(function() { cvTimer = null; try { self.condVis(); } catch(err) { /* cosmetic only */ } }, 40);
			});
		});
		this.el.addEventListener('input', function(e) {
			if(!e.target.closest || !e.target.closest('.SwiperFullWidth__h')) return;
			self.key = '';
			self.render(true);
		});
		this.el.addEventListener('change', function(e) {
			var b = e.target.closest ? e.target.closest('.SwiperFullWidth__cb') : null;
			if(!b) return;
			var box = b.closest('.SwiperFullWidth');
			if(box) self.toggleFull(box.getAttribute('data-el'), b.checked);
		});
		this.el.addEventListener('click', function(e) {
			var deskBtn = e.target.closest ? e.target.closest('.SwiperQuickPos__deskbtn') : null;
			if(deskBtn) {
				var dbox = deskBtn.closest('.SwiperQuickPos');
				e.preventDefault();
				if(dbox) self.mobileFromDesktop(dbox.getAttribute('data-el'));
				return;
			}
			var cell = e.target.closest ? e.target.closest('.SwiperQuickPos__cell') : null;
			if(!cell) return;
			var box = cell.closest('.SwiperQuickPos');
			e.preventDefault();
			if(box) self.quickPlace(box.getAttribute('data-el'), parseInt(cell.getAttribute('data-c'), 10), parseInt(cell.getAttribute('data-r'), 10));
		});
	};

	/**
	 * Put an element into a cell: column left / center / right sets x (and the alignment of its text or buttons),
	 * row top / middle / bottom sets y. The width stays; the arrows and the pagination are kept free.
	 */
	/** The box an element gets in a cell of the quick position grid (no changes are made), or null */
	/** Lower edge of the blocked strip at the top (percent of the slide height): the top row of the quick position */
	Preview.prototype.topEdge = function() {
		var t = 0;
		this.obstacles().forEach(function(o) { if(o.kind === 'top') t = Math.max(t, o.b); });
		return t;
	};

	Preview.prototype.quickBox = function(name, col, row) {
		if(!this.parts || !this.parts.slide || ELEMENTS.indexOf(name) === -1) return null;
		var set = this.sets && this.sets[this.view];
		var node = this.parts.layer && this.parts.layer.querySelector('[data-el="' + name + '"]');
		if(!set || !set[name] || !node) return null;
		var s = this.parts.slide.getBoundingClientRect();
		if(!s.width || !s.height) return null;
		var hp = node.getBoundingClientRect().height / s.height * 100;
		var mx = QUICK_MARGIN, my = QUICK_MARGIN * s.width / s.height;
		var box = copyBox(set[name]);
		// The visible element (a button may be narrower or higher than its frame) is placed, not the frame
		var ex = this.contentExtent(node, s), vw = Math.max(MIN_WIDTH, ex.r - ex.l), vh = ex.b - ex.t;
		// Full width in the mobile view: the box already spans the free area, the column only sets the alignment of the label
		if(!(this.view === 'mobile' && this.isFull(name))) box.x = (col === 0 ? mx : (col === 1 ? (100 - vw) / 2 : 100 - vw - mx)) - ex.l;
		box.y = (row === 0 ? this.topEdge() : (row === 1 ? (100 - vh) / 2 : 100 - vh - my)) - ex.t;
		box.x = clamp(box.x, -ex.l, Math.max(-ex.l, 100 - ex.r));
		box.y = clamp(box.y, -ex.t, Math.max(-ex.t, 100 - ex.b));
		var vb = { x: box.x + ex.l, y: box.y + ex.t, w: vw };
		this.avoidControls(vb, vh, false);
		box.x = vb.x - ex.l; box.y = vb.y - ex.t;
		return box;
	};

	Preview.prototype.quickPlace = function(name, col, row) {
		if(!this.parts || !this.parts.slide || ELEMENTS.indexOf(name) === -1 || this.locked[name]) return;
		var view = this.view;
		this.ensureSet(view);
		var set = this.sets[view];
		var box = this.quickBox(name, col, row);
		if(!box) return;
		set[name] = box;
		this.setInputs[view].value = setToString(set);
		this.quick[view][name] = { c: col, r: row, x: box.x, y: box.y };
		// The column also decides the alignment of the text / buttons inside the box
		// Desktop view: alignment on the desktop; mobile view: the own alignment of the mobile view
		var align = this.field('input[type="hidden"][name="swiper_align' + (view === 'mobile' ? 'm' : 'el') + '_' + this.id + '_' + name + '"]');
		if(align) {
			align.value = ['left', 'center', 'right'][col];
			['input', 'change'].forEach(function(t) { align.dispatchEvent(new Event(t, { bubbles: true })); });
		}
		this.key = '';
		this.render(true);
		this.syncQuickPos();
	};

	/**
	 * Mark the cell whose position the element has (also for a position saved earlier): the coordinates are compared with
	 * the position each cell would give; no match = no cell is marked.
	 */
	/** The cell of the quick position grid whose position an element has now (null = none) */
	Preview.prototype.fullCol = function(name) {
		if(this.view !== 'mobile' || !this.isFull(name)) return -1;
		return 1; // only the middle column
	};

	Preview.prototype.quickCellOf = function(name) {
		var set = this.sets && this.sets[this.view], b = set ? set[name] : null;
		if(!b) return null;
		var fc = this.fullCol(name);
		for(var c = 0; c < 3; c++) {
			if(fc !== -1 && c !== fc) continue;
			for(var r = 0; r < 3; r++) {
				var g = this.quickBox(name, c, r);
				if(g && Math.abs(b.x - g.x) < 1 && Math.abs(b.y - g.y) < 1) return { c: c, r: r };
			}
		}
		return null;
	};

	/**
	 * Runs a change that resizes one button (its zoom) and keeps the edges it was fixed to: a button that stands against the
	 * blocked strip on the right or the pagination area at the bottom (or in the middle) keeps that edge, otherwise the
	 * top left corner stays, so the button is not detached from its place and has to be positioned again.
	 *
	 * @param {string} name btn1 ...
	 * @param {Function} change Does the change and renders the preview
	 */
	Preview.prototype.keepEdges = function(name, change) {
		var self = this;
		var set = this.sets && this.sets[this.view];
		var measure = function() {
			var node = self.parts && self.parts.layer && self.parts.layer.querySelector('[data-el="' + name + '"]');
			var sr = self.parts && self.parts.slide ? self.parts.slide.getBoundingClientRect() : null;
			if(!node || !sr || !sr.width || !sr.height) return null;
			var l = Infinity, t = Infinity, r = -Infinity, b = -Infinity;
			node.querySelectorAll('.swiper-slide__button').forEach(function(a) {
				var q = a.getBoundingClientRect();
				if(!q.width || !q.height) return;
				l = Math.min(l, q.left); t = Math.min(t, q.top); r = Math.max(r, q.right); b = Math.max(b, q.bottom);
			});
			if(l === Infinity) return null;
			return { l: (l - sr.left) / sr.width * 100, t: (t - sr.top) / sr.height * 100, r: (r - sr.left) / sr.width * 100, b: (b - sr.top) / sr.height * 100 };
		};
		var before = set && set[name] && !this.langMode() ? measure() : null;
		if(!before) { change(); return; }
		// The edges the button stands against: the blocked strip right of it / the area of the pagination below it / the slide margin
		var limR = 100 - QUICK_MARGIN, limB = 100 - QUICK_MARGIN;
		this.obstacles().forEach(function(o) {
			if(o.kind === 'next' && before.t < o.b && before.b > o.t) limR = Math.min(limR, o.l);
			if(o.kind === 'pag' && (o.t + o.b) / 2 > 50) limB = Math.min(limB, o.t);
		});
		var ax = 'l', ay = 't';
		if(limR - before.r >= -0.6 && limR - before.r <= 1.5) ax = 'r';
		else if(Math.abs((before.l + before.r) / 2 - 50) <= 1) ax = 'c';
		if(limB - before.b >= -0.6 && limB - before.b <= 1.5) ay = 'b';
		else if(Math.abs((before.t + before.b) / 2 - 50) <= 1) ay = 'c';
		change();
		if(ax === 'l' && ay === 't') return;
		var cur = this.sets && this.sets[this.view] && this.sets[this.view][name];
		var after = measure();
		if(!cur || !after) return;
		var dx = ax === 'r' ? before.r - after.r : (ax === 'c' ? (before.l + before.r) / 2 - (after.l + after.r) / 2 : 0);
		var dy = ay === 'b' ? before.b - after.b : (ay === 'c' ? (before.t + before.b) / 2 - (after.t + after.b) / 2 : 0);
		if(Math.abs(dx) < 0.05 && Math.abs(dy) < 0.05) return;
		this.sets[this.view][name] = { x: round(clamp(cur.x + dx, -100, 100)), y: round(clamp(cur.y + dy, -100, 100)), w: cur.w };
		this.setInputs[this.view].value = setToString(this.sets[this.view]);
		this.key = '';
		this.render(true);
	};

	/**
	 * Runs a change that resizes the buttons (button size) and keeps every button in the cell of the quick position grid it
	 * was in: its frame takes the new size of the button and it is placed in the same cell again.
	 */
	Preview.prototype.keepAnchors = function(change) {
		var self = this, before = {};
		ELEMENTS.forEach(function(n) {
			if(!isBtn(n)) return;
			var cell = self.quickCellOf(n);
			if(cell) before[n] = cell;
		});
		change();
		var set = this.sets && this.sets[this.view];
		Object.keys(before).forEach(function(n) {
			var node = self.parts.layer.querySelector('[data-el="' + n + '"]');
			if(set && set[n] && node && !self.langMode()) {
				var w = self.buttonWidthPct(node);
				if(w) set[n].w = clamp(Math.round(w * 10) / 10, MIN_WIDTH, Math.max(MIN_WIDTH, 100 - set[n].x));
			}
			self.quickPlace(n, before[n].c, before[n].r);
		});
	};

	/** Button on the full width of its frame in the mobile view? */
	Preview.prototype.isFull = function(name) {
		var f = this.field('input[type="hidden"][name="swiper_btnfull_' + this.id + '_' + name + '"]');
		return !!f && f.value === '1';
	};

	/** Shows the state of the "Full width" switches */
	Preview.prototype.syncFullUi = function() {
		var self = this;
		this.el.querySelectorAll('.SwiperFullWidth[data-el]').forEach(function(box) {
			var cb = box.querySelector('.SwiperFullWidth__cb');
			var isF = self.isFull(box.getAttribute('data-el'));
			if(cb) cb.checked = isF;
			box.classList.toggle('is-full', isF);
			// The group "Button" (height) belongs to the full width button: only then it has an effect
			var bg = self.el.querySelector('.SwiperMobGroup--btn[data-el="' + box.getAttribute('data-el') + '"]');
			if(bg) bg.hidden = !isF;
		});
	};

	/**
	 * Switch "Full width" of a button (mobile view): the frame gets the width of the free area between the arrows and the button
	 * fills it. Switched off, the frame shrinks to the button again and keeps the side of its alignment.
	 */
	Preview.prototype.toggleFull = function(name, want) {
		if(ELEMENTS.indexOf(name) === -1 || this.view !== 'mobile' || !this.parts || !this.parts.slide) return;
		var f = this.field('input[type="hidden"][name="swiper_btnfull_' + this.id + '_' + name + '"]');
		if(!f) return;
		var fire = function(el) { ['input', 'change'].forEach(function(t) { el.dispatchEvent(new Event(t, { bubbles: true })); }); };
		var on = want === undefined ? f.value !== '1' : !!want; // the switch says what it should be
		if(on === (f.value === '1')) { this.syncFullUi(); return; }
		this.ensureSet('mobile');
		var set = this.sets.mobile, box = set[name];
		var node = this.parts.layer.querySelector('[data-el="' + name + '"]');
		var s = this.parts.slide.getBoundingClientRect();
		if(!box || !node || !s.width || !s.height) return;
		var hp = node.getBoundingClientRect().height / s.height * 100;
		if(on) {
			if(!this.prevFull) this.prevFull = {};
			this.prevFull[name] = copyBox(box);
			// Free area: between the margin of the slide and the arrows that are level with the button
			var left = QUICK_MARGIN, right = 100 - QUICK_MARGIN;
			this.obstacles().forEach(function(o) {
				if(o.kind === 'pag' || o.kind === 'top' || box.y >= o.b || box.y + hp <= o.t) return;
				if(o.kind === 'prev') left = Math.max(left, o.r);
				else right = Math.min(right, o.l);
			});
			if(right - left < MIN_WIDTH) { left = QUICK_MARGIN; right = 100 - QUICK_MARGIN; }
			set[name] = { x: left, y: box.y, w: right - left };
			f.value = '1';
			// The label is centered; the earlier alignment comes back when the switch is turned off
			var am = this.field('input[type="hidden"][name="swiper_alignm_' + this.id + '_' + name + '"]');
			if(am) {
				if(!this.prevAlignM) this.prevAlignM = {};
				this.prevAlignM[name] = am.value;
				am.value = 'center';
				fire(am);
			}
		} else if(!isBtn(name)) {
			// Text, image, icon: the width from before comes back (without it the frame keeps its width)
			f.value = '';
			var am3 = this.field('input[type="hidden"][name="swiper_alignm_' + this.id + '_' + name + '"]');
			if(am3 && this.prevAlignM && this.prevAlignM[name] !== undefined) { am3.value = this.prevAlignM[name]; fire(am3); }
			var pb = this.prevFull && this.prevFull[name];
			if(pb) set[name] = { x: clamp(pb.x, 0, 100 - pb.w), y: box.y, w: pb.w };
		} else {
			var am2 = this.field('input[type="hidden"][name="swiper_alignm_' + this.id + '_' + name + '"]');
			if(am2 && this.prevAlignM && this.prevAlignM[name] !== undefined) { am2.value = this.prevAlignM[name]; fire(am2); }
			var al = this.alignOf(this.collect(), name);
			f.value = '';
			this.key = '';
			this.render(true);
			var n2 = this.parts.layer.querySelector('[data-el="' + name + '"]');
			var w = n2 ? this.buttonWidthPct(n2) : 0;
			if(w) {
				w = clamp(Math.round(w * 10) / 10, MIN_WIDTH, box.w);
				var x = al === 'center' ? box.x + (box.w - w) / 2 : (al === 'right' ? box.x + box.w - w : box.x);
				set[name] = { x: clamp(x, 0, 100 - w), y: box.y, w: w };
			}
		}
		fire(f);
		this.setInputs.mobile.value = setToString(set);
		this.key = '';
		this.render(true);
		this.syncFullUi();
		this.syncQuickPos();
	};

	Preview.prototype.syncQuickPos = function() {
		var self = this;
		this.syncFullUi();
		var set = this.sets && this.sets[this.view];
		this.el.querySelectorAll('.SwiperQuickPos[data-el]').forEach(function(box) {
			var cells = box.querySelectorAll('.SwiperQuickPos__cell');
			var name = box.getAttribute('data-el');
			var b = set ? set[name] : null;
			var shown = name === self.selected || box.offsetParent !== null;
			var q = self.quick && self.quick[self.view] ? self.quick[self.view][name] : null;
			var on = null, fc = self.fullCol(name);
			if(b && shown) {
				for(var i = 0; i < cells.length && !on; i++) {
					var c = parseInt(cells[i].getAttribute('data-c'), 10), r = parseInt(cells[i].getAttribute('data-r'), 10);
					if(fc !== -1 && c !== fc) continue;
					var g = self.quickBox(name, c, r);
					if(g && Math.abs(b.x - g.x) < 1 && Math.abs(b.y - g.y) < 1) on = { c: c, r: r };
				}
			} else if(b && q && Math.abs(b.x - q.x) < 0.2 && Math.abs(b.y - q.y) < 0.2) on = q;
			var deskBtn = box.querySelector('.SwiperQuickPos__deskbtn');
			if(deskBtn) {
				var dd = self.sets && self.sets.desktop && self.sets.desktop[name], mm = self.sets && self.sets.mobile && self.sets.mobile[name];
				var am = self.field('input[type="hidden"][name="swiper_alignm_' + self.id + '_' + name + '"]');
				deskBtn.disabled = !dd || !mm || (Math.abs(dd.x - mm.x) < 0.05 && Math.abs(dd.y - mm.y) < 0.05 && Math.abs(dd.w - mm.w) < 0.05 && !(am && am.value !== ''));
			}
			cells.forEach(function(cell) {
				var off = fc !== -1 && parseInt(cell.getAttribute('data-c'), 10) !== fc;
				cell.disabled = off;
				cell.classList.toggle('is-disabled', off);
				var hit = !!on && parseInt(cell.getAttribute('data-c'), 10) === on.c && parseInt(cell.getAttribute('data-r'), 10) === on.r;
				cell.classList.toggle('is-active', hit);
				cell.setAttribute('aria-pressed', hit ? 'true' : 'false');
			});
		});
	};

	Preview.prototype.syncRows = function(v) {
		var self = this;
		this.placeSizes();
		var used = function(name) {
			if(isBtn(name)) return v.buttons.some(function(b) { return b.name === name; });
			if(isImg(name)) return !!self.blockImageUrl(name);
			if(isIco(name)) return !!self.readIcon(name);
			return !isEmptyHtml((v.blocks && v.blocks[name]) || '') || !!self.blockIconHtml(name).html;
		};
		this.el.querySelectorAll('.SwiperPreview__bgrow[data-el]').forEach(function(row) {
			var on = used(row.getAttribute('data-el'));
			row.style.display = on ? '' : 'none';
			// The server marks the settings of an element that does not exist yet with the attribute "hidden": an element that was added
			// in the form (and is not saved yet) must show them as well, so the attribute follows the element
			row.hidden = !on;
		});
		this.el.querySelectorAll('.SwiperPreview__scales label').forEach(function(label) {
			var range = label.querySelector('input[data-el]');
			if(range) label.style.display = used(range.getAttribute('data-el')) ? '' : 'none';
		});
		this.syncNav();
		this.syncQuickPos();
	};

	Preview.prototype.render = function(force) {
		var p = this.parts;
		if(!p || this.dragging) return;
		this.syncGeneral();

		var v = this.collect();
		var set = this.effectiveSet();
		var group = set ? null : this.effectiveGroup();
		var key = JSON.stringify([v, set, group, this.view, this.scales, this.bgs, this.btnSize, this.hide, this.mtype, this.activeLang(), this.langW, this.bImgNew, this.bImgDel, this.zorder]);
		if(!force && key === this.key) return;
		this.key = key;

		var mobile = this.view === 'mobile';
		var view = mobile ? this.cfg.mobile : this.cfg.desktop;

		// Image: same crop as the frontend (ratio + focus point)
		if(p.img.getAttribute('src') !== view.img) p.img.setAttribute('src', view.img);
		p.img.style.width = '100%';
		p.img.style.height = 'auto';
		if(view.ratio) p.img.style.aspectRatio = view.ratio[0] + ' / ' + view.ratio[1];
		p.img.style.objectFit = 'cover';
		// Mobile view of the main image: zoomed to the section inside the desktop section (same as the front end)
		var zoom = null, crop = null;
		var ownRect = mobile && this.cfg.mobile.img !== this.cfg.desktop.img && this.cfg.mobile.rect && this.cfg.mobile.size && view.ratio;
		if(mobile && this.cfg.mobile.img === this.cfg.desktop.img) crop = mobileCrop(this.cfg.desktop, this.cfg.mobile);
		else if(ownRect) {
			// Separate mobile image with its own section (frame of the mobile ratio): x, y, w in fractions of the image
			var ms = this.cfg.mobile.size, mw = this.cfg.mobile.rect[2] / 100;
			crop = { x: this.cfg.mobile.rect[0] / 100, y: this.cfg.mobile.rect[1] / 100, w: mw, h: mw * ms[0] / ((view.ratio[0] / view.ratio[1]) * ms[1]) };
		}
		if(crop) {
			var cover = { img: view.img, ratio: view.ratio, size: ownRect ? this.cfg.mobile.size : this.cfg.desktop.size, focus: [(crop.x + crop.w / 2) * 100, (crop.y + crop.h / 2) * 100] };
			p.img.style.objectPosition = objectPosition(cover);
			var irr = cover.size[0] / cover.size[1], vr = view.ratio[0] / view.ratio[1];
			var winX = irr > vr ? vr / irr : 1, winY = irr > vr ? 1 : irr / vr;
			var ox = Math.min(Math.max(cover.focus[0] / 100 - winX / 2, 0), 1 - winX), oy = Math.min(Math.max(cover.focus[1] / 100 - winY / 2, 0), 1 - winY);
			var sc = winX / crop.w;
			if(sc > 1.001) zoom = 'scale(' + sc.toFixed(5) + ') translate(' + (-(crop.x - ox) / winX * 100).toFixed(4) + '%,' + (-(crop.y - oy) / winY * 100).toFixed(4) + '%)';
		} else {
			p.img.style.objectPosition = objectPosition(view);
		}
		p.img.style.transformOrigin = '0 0';
		p.img.style.transform = zoom || '';

		// Mobile text size overrides (the frontend CSS applies them below 767px)
		var scaleStyle = '';
		if(this.btnSize !== 100) scaleStyle += '--sw-btn-size:' + (this.btnSize / 100) + ';';
		if(scaleStyle) p.slide.setAttribute('style', scaleStyle);
		else p.slide.removeAttribute('style');

		// Overlay
		var o = Math.round(clamp(v.overlay, 0, 80) / 10) * 10;
		p.overlay.className = 'swiper-slide__overlay' + (o > 0 ? ' swiper-slide__overlay--' + o : '');
		p.overlay.style.display = o > 0 ? '' : 'none';

		// Text blocks
		var alignClass = 'swiper-slide__content--align-left'; // each element carries its own alignment class
		var this_ = this;
		var alignFor = function(name) { return 'swiper-slide__content--align-' + this_.alignOf(v, name); };
		var html = this.elementHtml(v);
		this.syncRows(v);
		var out = '';
		this.presentNames = ELEMENTS.filter(function(n) { return html[n] !== undefined && html[n] !== ''; });
		var layers = this.zorder.length ? this.layerList(this.presentNames) : null; // own layer order only when it was set

		if(set) {
			// One block per element, each with its own position and a width handle
			ELEMENTS.forEach(function(name) {
				if(html[name] === '') return;
				var inner = html[name].replace(' data-el="' + name + '"', '');
				var htip = /^blk\d+$/.test(name) ? ' title="' + String((this.cfg.labels || {}).handleTip || 'Set text wrap: dragging moves where the text wraps to the next line. The font size stays the same. Line breaks set in the editor always stay.').replace(/"/g, '&quot;') + '"' : '';
				out += '<div class="swiper-slide__content swiper-slide__content--free swiper-slide__content--' + name + ' ' + alignFor(name) +
					(isBtn(name) && this_.isOwnButton(name) ? ' sw-own' : '') + (isIco(name) || isImg(name) || isBtn(name) ? ' sw-noresize' : '') + '" data-el="' + name + '" style="' + this.boxStyle(this.langBox(this.view, name, set[name])) + (layers ? 'z-index:' + (layers.indexOf(name) + 1) + ';' : '') + '">' + inner + '<span class="sw-handle sw-handle-r"' + htip + '></span><span class="sw-handle sw-handle-l"' + htip + '></span></div>';
			}, this);
		} else {
			// One block with all elements; every element can be grabbed
			var inner = ELEMENTS.map(function(name) { return html[name] || ''; }).join('');
			out = inner === '' ? '' :
				'<div class="swiper-slide__content swiper-slide__content--free ' + alignClass + '" style="' + this.boxStyle(group) + '">' + inner + '</div>';
		}
		p.layer.innerHTML = out;
		// Full width in the mobile view: the width is fixed, so the handle goes away
		if(this.view === 'mobile') p.layer.querySelectorAll('[data-el]').forEach(function(nd) { if(this.isFull(nd.getAttribute('data-el'))) nd.classList.add('sw-full'); }, this);
		this.syncLayerGroups();
		this.markSelected();
		this.syncLangNote();

		// The frame of a button follows the button itself (the size setting grows it beyond its box)
		var self2 = this;
		p.layer.querySelectorAll('[data-el]').forEach(function(node) { self2.fitButtonFrame(node); });
		this.updateZones();
		this.updateHandleSides();
		this.markTransparent();
		this.watchButtons();
		this.scheduleContrast();
		this.updateMiniPreviews(v);
		if(!this.metricsSynced && this.doc && this.parts && this.parts.slide) { this.metricsSynced = true; this.btnSyncs.forEach(function(f) { f(); }); }
		this.fit();
		// Once per view (when the fonts are loaded): the frame of a text block with a box is never wider than its text in one line, so
		// the box has no more padding than the settings say (frames from older versions could be wider)
		if(set && this.doc && !this.langMode()) {
			if(!this.normDone) this.normDone = {};
			if(!this.normDone[this.view]) {
				this.normDone[this.view] = true;
				var selfN = this, viewN = this.view;
				var ready = this.doc.fonts && this.doc.fonts.ready ? this.doc.fonts.ready : Promise.resolve();
				ready.then(function() { selfN.normalizeBoxed(viewN); });
			}
		}
		// An element that grew (button size, font size, padding ...) must not reach into the arrows or the pagination: push it out
		if(set && !this.keeping) {
			var moved = false;
			// The mobile view without a layout of its own shows the desktop positions: the blocked strips are wider there (the arrows take
			// more of the narrow slide). Elements that reach into them get a mobile layout of their own, moved out of the strips.
			var fallback = this.view === 'mobile' && !this.sets.mobile && !!this.sets.desktop;
			if(fallback) {
				this.sets.mobile = {};
				Object.keys(set).forEach(function(n) { this.sets.mobile[n] = copyBox(set[n]); }, this);
			}
			this.keeping = true;
			try { moved = this.keepClear(); } catch(err) { moved = false; }
			if(fallback) {
				if(moved) { this.groups.desktop = this.groups.mobile = null; this.groupInputs.desktop.value = this.groupInputs.mobile.value = ''; }
				else this.sets.mobile = null;
			}
			if(moved) { this.key = ''; this.render(true); }
			this.keeping = false;
		}
		try { this.condVis(); } catch(err) { /* cosmetic only */ }
		if(/[?&]swiper-debug=1/.test(location.search)) this.debugInfo();
	};

	/**
	 * The handle sits on the side with more room to the edge of the slide: elements whose center is in the right half get it on the
	 * left. Between 45 % and 55 % the side stays as it is (no flicker).
	 */
	Preview.prototype.updateHandleSides = function() {
		if(!this.parts || !this.parts.layer || !this.parts.slide) return;
		var s = this.parts.slide.getBoundingClientRect();
		if(!s.width) return;
		if(!this.hside) this.hside = { desktop: {}, mobile: {} };
		var side = this.hside[this.view] || (this.hside[this.view] = {});
		this.parts.layer.querySelectorAll('[data-el]').forEach(function(node) {
			var name = node.getAttribute('data-el'), r = node.getBoundingClientRect();
			if(isBtn(name)) {
				var l = Infinity, rr = -Infinity;
				node.querySelectorAll('.swiper-slide__button').forEach(function(a) {
					var q = a.getBoundingClientRect();
					if(q.width) { l = Math.min(l, q.left); rr = Math.max(rr, q.right); }
				});
				if(l !== Infinity) r = { left: l, right: rr, width: rr - l };
			}
			if(!r.width) return;
			var cx = ((r.left + r.right) / 2 - s.left) / s.width * 100;
			if(cx > 55) side[name] = 'left';
			else if(cx < 45) side[name] = 'right';
			node.classList.toggle('sw-hl', side[name] === 'left');
		});
	};

	/** The largest button size at which the button stays inside the slide when it grows to the left (its right edge stays) */
	Preview.prototype.limitButtonSizeLeft = function(node, wanted, size0, rightPct) {
		var p = this.parts, a = node && node.querySelector('.swiper-slide__button');
		if(!p || !p.slide || !a) return wanted;
		var s = p.slide.getBoundingClientRect();
		if(!s.width || !s.height) return wanted;
		var obs = this.obstacles(), size = wanted;
		for(var i = 0; i < 4; i++) {
			p.slide.style.setProperty('--sw-btn-size', String(size / 100));
			var r = a.getBoundingClientRect();
			var w = r.width / s.width * 100, h = r.height / s.height * 100;
			var t = (r.top - s.top) / s.height * 100, b = (r.bottom - s.top) / s.height * 100;
			if(w <= 0 || h <= 0) break;
			var lo = 0, maxB = 100;
			obs.forEach(function(o) {
				if(o.kind === 'prev' && t < o.b && b > o.t && rightPct > o.r) lo = Math.max(lo, o.r);
				/* the pagination does not limit the growth: afterwards the element is lifted above it */
			});
			var f = 1;
			if(rightPct - w < lo - 0.01) f = Math.min(f, (rightPct - lo) / w);
			if(b > maxB + 0.01) f = Math.min(f, (maxB - t) / h);
			if(f >= 0.999) break;
			size = Math.max(10, Math.floor(size * f));
		}
		if(wanted > size0) size = Math.max(size, size0);
		else size = wanted;
		p.slide.style.setProperty('--sw-btn-size', String(size / 100));
		return size;
	};

	/** Measures the frames of the buttons and the side of the handles again (not while something is dragged) */
	Preview.prototype.refit = function() {
		if(this.dragging || !this.parts || !this.parts.layer) return;
		var self = this;
		this.refitFull();
		this.parts.layer.querySelectorAll('[data-el]').forEach(function(node) { self.fitButtonFrame(node); });
		this.updateZones();
		this.updateHandleSides();
	};

	/**
	 * Mobile view: a full width button always fills the free area between the arrows. The frame was calculated when the switch was
	 * turned on; when the preview has another width later (panel opened, window resized) the arrows take another share of it,
	 * so the frame is calculated again.
	 */
	Preview.prototype.refitFull = function() {
		if(this.view !== 'mobile' || this.dragging || !this.sets || !this.sets.mobile || !this.setInputs || !this.setInputs.mobile) return;
		if(!this.parts || !this.parts.slide || !this.parts.layer) return;
		var self = this, set = this.sets.mobile, changed = false;
		var s = this.parts.slide.getBoundingClientRect();
		if(!s.width || !s.height) return;
		var obstacles = this.obstacles();
		ELEMENTS.forEach(function(name) {
			var box = set[name];
			if(!isBtn(name) || !box || !self.isFull(name)) return;
			var node = self.parts.layer.querySelector('[data-el="' + name + '"]');
			if(!node) return;
			var hp = node.getBoundingClientRect().height / s.height * 100;
			var left = QUICK_MARGIN, right = 100 - QUICK_MARGIN;
			obstacles.forEach(function(o) {
				if(o.kind === 'pag' || o.kind === 'top' || box.y >= o.b || box.y + hp <= o.t) return;
				if(o.kind === 'prev') left = Math.max(left, o.r);
				else right = Math.min(right, o.l);
			});
			if(right - left < MIN_WIDTH) { left = QUICK_MARGIN; right = 100 - QUICK_MARGIN; }
			if(Math.abs(box.x - left) > 0.4 || Math.abs(box.w - (right - left)) > 0.4) {
				set[name] = { x: left, y: box.y, w: right - left };
				changed = true;
			}
		});
		if(!changed) return;
		this.setInputs.mobile.value = setToString(set);
		this.key = '';
		this.render(true);
	};

	/** Watches the size of the buttons: when one changes (font loaded, text changed) its frame follows */
	/**
	 * Average color of the slide image (with the overlay) behind a rectangle (viewport coordinates of the preview frame), or null
	 * when it cannot be read (no image, image from another origin, ...). Tests replace this method.
	 */
	Preview.prototype.sampleBackdrop = function(rect) {
		var p = this.parts, img = p && p.img;
		if(!img || !img.naturalWidth || !this.doc) return null;
		var win = this.doc.defaultView, box = img.getBoundingClientRect();
		if(!box.width || !box.height) return null;
		var nw = img.naturalWidth, nh = img.naturalHeight, scale = Math.max(box.width / nw, box.height / nh);
		var pos = (win.getComputedStyle(img).objectPosition || '50% 50%').split(' ');
		var px = parseFloat(pos[0]), py = parseFloat(pos[1] === undefined ? pos[0] : pos[1]);
		if(isNaN(px)) px = 50;
		if(isNaN(py)) py = 50;
		var ox = (box.width - nw * scale) * px / 100, oy = (box.height - nh * scale) * py / 100;
		var x1 = Math.max(0, (rect.left - box.left - ox) / scale), y1 = Math.max(0, (rect.top - box.top - oy) / scale);
		var x2 = Math.min(nw, (rect.right - box.left - ox) / scale), y2 = Math.min(nh, (rect.bottom - box.top - oy) / scale);
		if(x2 - x1 < 1 || y2 - y1 < 1) return null;
		var rgb;
		try {
			var cv = document.createElement('canvas');
			cv.width = 8; cv.height = 8;
			var ctx = cv.getContext('2d');
			ctx.drawImage(img, x1, y1, x2 - x1, y2 - y1, 0, 0, 8, 8);
			var d = ctx.getImageData(0, 0, 8, 8).data, r = 0, g = 0, b = 0, n = 0;
			for(var i = 0; i < d.length; i += 4) { r += d[i]; g += d[i + 1]; b += d[i + 2]; n++; }
			rgb = { r: r / n, g: g / n, b: b / n, a: 1 };
		} catch(err) { return null; }
		var ov = p.overlay ? parseCssColor(win.getComputedStyle(p.overlay).backgroundColor) : null;
		if(ov && ov.a > 0) rgb = compositeColor(ov, rgb);
		return rgb;
	};

	/** Contrast ratio between text and background of a button as shown in the preview, or null when it cannot be told */
	Preview.prototype.buttonContrast = function(btn) {
		var win = this.doc && this.doc.defaultView;
		if(!win) return null;
		var cs = win.getComputedStyle(btn);
		var fg = parseCssColor(cs.color), bg = parseCssColor(cs.backgroundColor);
		if(!fg || !bg) return null;
		// Gradient or image as background: not measurable
		if(cs.backgroundImage && cs.backgroundImage !== 'none') return null;
		var base = bg;
		if(bg.a < 1) {
			var back = this.sampleBackdrop(btn.getBoundingClientRect());
			if(!back) return null;
			base = compositeColor(bg, back);
		}
		return contrastRatio(compositeColor(fg, base), base);
	};

	/** Shows a note under the preview for buttons whose text is hard to read (below 3 : 1) */
	Preview.prototype.checkButtonContrast = function() {
		if(!this.doc || !this.parts || !this.parts.layer) return;
		var L = this.cfg.labels || {}, self = this, bad = [], off = this.cfg.contrast === false;
		this.parts.layer.querySelectorAll('[data-el]').forEach(function(w) {
			var m = /^btn(\d+)$/.exec(w.getAttribute('data-el') || '');
			var btn = m ? w.querySelector('.swiper-slide__button') : null;
			if(!btn || !btn.offsetWidth) return;
			var ratio = off ? null : self.buttonContrast(btn);
			btn.classList.toggle('sw-lowc', ratio !== null && ratio < 3);
			if(ratio !== null && ratio < 3) bad.push((L.btnContrast || 'Button %n: the text is hard to read on its background (about %r : 1, at least 3 : 1 is recommended).').replace('%n', m[1]).replace('%r', (Math.round(ratio * 10) / 10).toFixed(1)));
		});
		if(!this.contrastNote) {
			var host = this.langNote ? this.langNote.parentNode : this.el;
			this.contrastNote = document.createElement('small');
			this.contrastNote.className = 'SwiperPreview__contrast';
			this.contrastNote.setAttribute('role', 'status');
			this.contrastNote.hidden = true;
			host.insertBefore(this.contrastNote, this.langNote ? this.langNote.nextSibling : null);
		}
		this.contrastNote.hidden = !bad.length;
		this.contrastNote.textContent = bad.join(' ');
	};

	/** Measures after the render (and again when the image or fonts are loaded) */
	Preview.prototype.scheduleContrast = function() {
		var self = this, img = this.parts && this.parts.img;
		if(img && !img._swc && img.addEventListener) { img._swc = true; img.addEventListener('load', function() { self.scheduleContrast(); }); }
		clearTimeout(this.contrastTimer);
		this.contrastTimer = setTimeout(function() { self.checkButtonContrast(); }, 150);
	};

	Preview.prototype.watchButtons = function() {
		if(!window.ResizeObserver || !this.parts || !this.parts.layer) return;
		var self = this;
		if(!this.btnObserver) {
			this.btnObserver = new ResizeObserver(function() {
				if(self.refitTimer) return;
				self.refitTimer = setTimeout(function() { self.refitTimer = null; self.refit(); }, 30);
			});
		}
		this.btnObserver.disconnect();
		this.parts.layer.querySelectorAll('.swiper-slide__button, [data-el]').forEach(function(n) { self.btnObserver.observe(n); });
	};

	/**
	 * Extent of an element relative to the top left corner of its frame, in percent of the slide: the frame itself and, for
	 * buttons, the buttons (which may be wider or higher than the frame). Used to keep the visible element inside the slide.
	 */
	Preview.prototype.contentExtent = function(node, sr) {
		var nr = node.getBoundingClientRect();
		var e = { l: 0, t: 0, r: nr.width / sr.width * 100, b: nr.height / sr.height * 100 };
		var elName = node.getAttribute('data-el');
		// Buttons: the visible buttons count (the frame may be wider than they are); a zoomed block, image or icon: the zoomed element itself
		// (with a zoom below 100 % it is smaller than its frame, with a zoom above it is larger)
		var zsel = isBtn(elName) ? '.swiper-slide__button' : (/^blk\d+$/.test(elName) ? '.swiper-slide__block[style*="--sw-z:"]' : (isIco(elName) ? '.swiper-slide__icon-el[style*="--sw-z:"]' : (isImg(elName) ? '.swiper-slide__image[style*="--sw-z:"]' : '')));
		if(zsel) {
			var v = { l: Infinity, t: Infinity, r: -Infinity, b: -Infinity };
			node.querySelectorAll(zsel).forEach(function(a) {
				var q = a.getBoundingClientRect();
				if(!q.width || !q.height) return;
				v.l = Math.min(v.l, (q.left - nr.left) / sr.width * 100);
				v.r = Math.max(v.r, (q.right - nr.left) / sr.width * 100);
				v.t = Math.min(v.t, (q.top - nr.top) / sr.height * 100);
				v.b = Math.max(v.b, (q.bottom - nr.top) / sr.height * 100);
			});
			if(v.l !== Infinity) e = v;
		}
		return e;
	};

	/** The frame (dashed outline, handle) of a button follows the button itself */
	Preview.prototype.fitButtonFrame = function(node) {
		var el = node.getAttribute('data-el');
		// A text block with a zoom is larger or smaller than its frame: the frame follows the block
		var zoomed = /^blk\d+$/.test(el) ? node.querySelectorAll('.swiper-slide__block[style*="--sw-z:"]') : (isIco(el) ? node.querySelectorAll('.swiper-slide__icon-el[style*="--sw-z:"]') : (isImg(el) ? node.querySelectorAll('.swiper-slide__image[style*="--sw-z:"]') : []));
		if(!isBtn(el) && !zoomed.length) {
			if(node.classList.contains('sw-fit')) {
				node.classList.remove('sw-fit');
				['--sw-fl', '--sw-ft', '--sw-fr', '--sw-fb'].forEach(function(k) { node.style.removeProperty(k); });
			}
			return;
		}
		var n = node.getBoundingClientRect(), l = Infinity, t = Infinity, rr = -Infinity, b = -Infinity;
		(zoomed.length ? zoomed : node.querySelectorAll('.swiper-slide__button')).forEach(function(a) {
			var q = a.getBoundingClientRect();
			if(!q.width || !q.height) return;
			l = Math.min(l, q.left); t = Math.min(t, q.top); rr = Math.max(rr, q.right); b = Math.max(b, q.bottom);
		});
		if(l === Infinity) return;
		node.classList.add('sw-fit');
		node.style.setProperty('--sw-fl', Math.round(l - n.left) + 'px');
		node.style.setProperty('--sw-ft', Math.round(t - n.top) + 'px');
		node.style.setProperty('--sw-fr', Math.round(n.right - rr) + 'px');
		node.style.setProperty('--sw-fb', Math.round(n.bottom - b) + 'px');
	};

	/** Width in percent of the slide of the buttons inside a frame node */
	Preview.prototype.buttonWidthPct = function(node) {
		var l = Infinity, rr = -Infinity;
		node.querySelectorAll('.swiper-slide__button').forEach(function(a) {
			var q = a.getBoundingClientRect();
			if(!q.width) return;
			l = Math.min(l, q.left); rr = Math.max(rr, q.right);
		});
		var sr = this.parts.slide.getBoundingClientRect();
		return l === Infinity || !sr.width ? 0 : (rr - l) / sr.width * 100;
	};

	/**
	 * Moves every element whose real content (buttons: the buttons themselves) lies in the area of the arrows or the
	 * pagination out of it, and saves the new position. Returns true if something was moved.
	 */
	Preview.prototype.keepClear = function() {
		var view = this.view;
		var set = this.sets && this.sets[view];
		if(!set || !this.parts || !this.parts.slide || this.dragging) return false;
		var s = this.parts.slide.getBoundingClientRect();
		if(!s.width || !s.height) return false;
		if(!this.wanted) this.wanted = { desktop: {}, mobile: {} };
		var wanted = this.wanted[view];
		var moved = false;
		ELEMENTS.forEach(function(name) {
			var node = this.parts.layer.querySelector('[data-el="' + name + '"]');
			if(!node || !set[name]) return;
			var cur = set[name];
			// The position the user chose is remembered while the element is pushed away; it comes back when the element fits again
			var w = wanted[name];
			if(w && (Math.abs(w.pushed.x - cur.x) > 0.05 || Math.abs(w.pushed.y - cur.y) > 0.05)) { delete wanted[name]; w = null; } // moved or placed by hand since
			var base = w ? w.orig : cur;
			var r = node.getBoundingClientRect();
			if(isBtn(name)) {
				var l = Infinity, t = Infinity, rr = -Infinity, b = -Infinity;
				node.querySelectorAll('.swiper-slide__button').forEach(function(a) {
					var q = a.getBoundingClientRect();
					if(!q.width || !q.height) return;
					l = Math.min(l, q.left); t = Math.min(t, q.top); rr = Math.max(rr, q.right); b = Math.max(b, q.bottom);
				});
				if(l === Infinity) return;
				r = { left: l, top: t, width: rr - l, height: b - t };
			}
			// A zoomed block, image or icon: the visible zoomed element counts, not its (possibly much wider) frame
			var exv = this.contentExtent(node, s);
			if(!isBtn(name) && (exv.l !== 0 || Math.abs(exv.r - r.width / s.width * 100) > 0.05)) {
				r = { left: r.left + exv.l * s.width / 100, top: r.top, width: (exv.r - exv.l) * s.width / 100, height: r.height };
			}
			if(!r.width || !r.height) return;
			// Placed with the quick position: the row depends on the height, so it follows when the element grows or shrinks
			var q0 = this.quick && this.quick[view] ? this.quick[view][name] : null;
			if(q0 && Math.abs(cur.x - q0.x) < 0.2 && Math.abs(cur.y - q0.y) < 0.2) {
				var h0 = r.height / s.height * 100, my0 = QUICK_MARGIN * s.width / s.height;
				base = copyBox(base);
				base.y = clamp(q0.r === 0 ? this.topEdge() : (q0.r === 1 ? (100 - h0) / 2 : 100 - h0 - my0), 0, 96);
			}
			// Where the content would be at the wanted position
			var probe = {
				x: (r.left - s.left) / s.width * 100 + (base.x - cur.x),
				y: (r.top - s.top) / s.height * 100 + (base.y - cur.y),
				w: r.width / s.width * 100
			};
			var hp = r.height / s.height * 100;
			var before = { x: probe.x, y: probe.y };
			this.avoidControls(probe, hp, false);
			// Wider than the space between the arrows: sideways it cannot be solved (it would jump back and forth), so leave x alone
			var lo = 0, hi = 100;
			this.obstacles().forEach(function(o) { if(o.kind === 'prev') lo = Math.max(lo, o.r); else if(o.kind === 'next') hi = Math.min(hi, o.l); });
			if(probe.w > hi - lo) probe.x = before.x;
			probe.x = clamp(probe.x, 0, Math.max(0, 100 - probe.w));
			probe.y = clamp(probe.y, 0, Math.max(0, 100 - hp)); // never below the lower edge of the banner
			var dx = probe.x - before.x, dy = probe.y - before.y;
			var target = copyBox(base);
			if(Math.abs(dx) >= 0.05 || Math.abs(dy) >= 0.05) {
				target.x = clamp(base.x + dx, -exv.l, Math.max(-exv.l, 100 - exv.r));
				target.y = clamp(base.y + dy, 0, 96);
			}
			if(Math.abs(target.x - cur.x) < 0.05 && Math.abs(target.y - cur.y) < 0.05) return;
			// An element placed with the quick position keeps its cell
			var q = this.quick && this.quick[view] ? this.quick[view][name] : null;
			var wasQuick = !!q && Math.abs(cur.x - q.x) < 0.2 && Math.abs(cur.y - q.y) < 0.2;
			var pushed = Math.abs(target.x - base.x) >= 0.05 || Math.abs(target.y - base.y) >= 0.05;
			if(pushed) wanted[name] = { orig: copyBox(base), pushed: { x: target.x, y: target.y } };
			else delete wanted[name];
			set[name] = target;
			if(wasQuick) { q.x = target.x; q.y = target.y; }
			moved = true;
		}, this);
		if(moved) this.setInputs[view].value = setToString(set);
		return moved;
	};

	/** CSS variables of the buttons (size, colors, background) as the slide preview sets them */
	Preview.prototype.buttonVars = function() {
		var css = '';
		if(this.btnSize !== 100) css += '--sw-btn-size:' + (this.btnSize / 100) + ';';
		return css;
	};

	/**
	 * Small live previews inside the cards of the form: one below every button row and every text block.
	 * Each is a separate small document with the website's CSS (like the slide preview), shown on the slide image.
	 */
	Preview.prototype.updateMiniPreviews = function(v) {
		// The small previews under the text blocks and buttons are gone: the preview above shows the result
		return;
		var self = this;
		var vars = this.buttonVars();
		var html = this.elementHtml(v);
		this.card.querySelectorAll('.SwiperButtons__row').forEach(function(row) {
			var b = self.readButtonRow(row);
			var box = self.miniBox(row, 'button', '.SwiperButtons__foot');
			box.__html = b.label === '' ? '' : '<div class="swiper-slide__buttons swiper-slide__align-left">' + self.buttonHtml(b) + '</div>';
			box.__vars = vars;
			box.__width = 900;
			self.paintMini(box);
		});
		this.card.querySelectorAll('.SwiperBlock:not([hidden])').forEach(function(row) {
			var lang = row.closest('.SwiperSlideFields__lang');
			if(lang && lang.hidden) return; // other language tab: made when it is shown
			var name = 'blk' + row.getAttribute('data-block');
			var box = self.miniBox(row, 'block', '.SwiperBlock__foot');
			box.__html = html[name] || '';
			box.__vars = '';
			box.__width = parseInt(self.cfg.designWidth, 10) || DESIGN_WIDTH.desktop;
			self.paintMini(box);
		});
	};

	/** The preview box of a row (made on first use, placed before the footer with the remove button) */
	Preview.prototype.miniBox = function(row, kind, footSel) {
		var self = this;
		var box = row.__mini;
		if(box) return box;
		var wrap = document.createElement('div');
		wrap.className = 'SwiperMini';
		var cap = document.createElement('div');
		cap.className = 'SwiperMini__label';
		var L = this.cfg.labels || {};
		cap.textContent = (kind === 'block' ? L.textPreview : L.buttonPreview) || (kind === 'block' ? 'Text preview' : 'Button preview');
		wrap.appendChild(cap);
		box = document.createElement('div');
		box.className = 'SwiperMini__box';
		var frame = document.createElement('iframe');
		frame.setAttribute('sandbox', 'allow-same-origin');
		frame.setAttribute('title', cap.textContent);
		frame.tabIndex = -1;
		box.appendChild(frame);
		wrap.appendChild(box);
		if(kind === 'button') {
			var note = document.createElement('small');
			note.className = 'SwiperMini__note';
			note.textContent = L.buttonSizeNote || 'The size of the button can be set in the slide preview.';
			wrap.appendChild(note);
		}
		row.insertBefore(wrap, row.querySelector(footSel));
		box.__wrap = wrap;
		box.__frame = frame;
		box.__ready = false;
		row.__mini = box;
		if(window.ResizeObserver) {
			new ResizeObserver(function() {
				if(box.clientWidth && box.clientWidth !== box.__w) self.paintMini(box);
			}).observe(box);
		}
		frame.addEventListener('load', function() {
			box.__ready = true;
			self.paintMini(box);
		});
		var bgImage = this.cfg.desktop && this.cfg.desktop.img ? this.cfg.desktop.img : '';
		frame.srcdoc = this.buildDocument(
			'<section class="swiper-slider' + (this.cfg.fwWrap ? ' ' + this.cfg.fwWrap : '') + '"><div class="swiper"><div class="swiper-wrapper">' +
			'<div class="swiper-slide" id="swbp" style="display:flex;align-items:center;min-height:0;padding:22px 28px;box-sizing:border-box;' +
			(bgImage ? 'background:#2b2b2b url(' + bgImage.replace(/[()'" ]/g, encodeURIComponent) + ') center/cover;' : 'background:#2b2b2b;') + '"></div></div></div></section>');
		return box;
	};

	Preview.prototype.paintMini = function(box) {
		if(!box.__ready) return;
		var frame = box.__frame, doc = frame.contentDocument;
		var slide = doc && doc.getElementById('swbp');
		if(!slide) return;
		box.__wrap.hidden = !box.__html;
		if(!box.__html) return;
		slide.setAttribute('style', slide.getAttribute('style').replace(/--sw-[^;]*;/g, '') + (box.__vars || ''));
		slide.innerHTML = box.__html;
		// Shown at the width the design needs, scaled down when the form is narrower
		var width = box.__width || 900;
		var avail = box.clientWidth || width;
		box.__w = box.clientWidth;
		var scale = Math.min(1, avail / width);
		frame.style.width = width + 'px';
		var height = Math.max(40, slide.offsetHeight);
		frame.style.height = height + 'px';
		frame.style.transform = 'scale(' + scale + ')';
		frame.style.transformOrigin = '0 0';
		box.style.height = Math.ceil(height * scale) + 'px';
	};

	/** Diagnostics (admin URL with &swiper-debug=1): positions and sizes of the elements, same format as the website's ?swiper-debug=1 */
	Preview.prototype.debugInfo = function() {
		var self = this;
		setTimeout(function() {
			if(!self.doc || !self.parts || !self.parts.slide) return;
			var win = self.doc.defaultView;
			var rb = self.parts.slide.getBoundingClientRect();
			var lines = ['preview ' + Math.round(rb.width) + 'x' + Math.round(rb.height) + ' view ' + self.view + ' vars: ' + (self.parts.slide.getAttribute('style') || '-')];
			self.parts.layer.querySelectorAll('.swiper-slide__content--free').forEach(function(w) {
				var items = [['wrapper', w]];
				var blk = w.querySelector('.swiper-slide__block'), btns = w.querySelector('.swiper-slide__buttons'), a = w.querySelector('.swiper-slide__button');
				if(blk) items.push(['block', blk]);
				if(btns) items.push(['buttons', btns]);
				if(a) items.push(['button', a]);
				items.forEach(function(it) {
					var r = it[1].getBoundingClientRect();
					var cs = win.getComputedStyle(it[1]);
					lines.push(it[0] + ' L' + (r.left - rb.left).toFixed(1) + ' R' + (r.right - rb.left).toFixed(1) + ' W' + r.width.toFixed(1) +
						' T' + (r.top - rb.top).toFixed(1) + ' H' + r.height.toFixed(1) +
						' zoom ' + (cs.zoom || '-') + ' ml ' + cs.marginLeft + ' pad ' + cs.paddingLeft + '/' + cs.paddingRight + ' fs ' + cs.fontSize +
						' | ' + it[1].className.replace(/swiper-slide__/g, ''));
				});
			});
			var pre = self.el.querySelector('.SwiperPreview__debug');
			if(!pre) {
				pre = document.createElement('pre');
				pre.className = 'SwiperPreview__debug';
				pre.style.cssText = 'margin:4px 0;padding:6px;background:#111;color:#9f9;font:11px/1.4 monospace;white-space:pre-wrap';
				var info = self.el.querySelector('.SwiperPreview__siteinfo');
				if(info && info.parentNode) info.parentNode.insertBefore(pre, info.nextSibling);
			}
			pre.textContent = lines.join('\n');
		}, 400);
	};

	/** CSS custom properties for a box (both desktop and mobile variables, the preview shows one view at a time) */
	Preview.prototype.boxStyle = function(box) {
		var x = round(box.x) + '%', y = round(box.y) + '%', w = round(box.w) + '%';
		return '--sw-x:' + x + ';--sw-y:' + y + ';--sw-w:' + w + ';--sw-xm:' + x + ';--sw-ym:' + y + ';--sw-wm:' + w + ';';
	};

	/** Scale the iframe (fixed design width) to the width of the form */
	Preview.prototype.fit = function() {
		if(!this.doc) return;
		var design0 = this.view === 'desktop' ? (parseInt(this.cfg.designWidth, 10) || DESIGN_WIDTH.desktop) : DESIGN_WIDTH.mobile;
		var design = this.devW || design0;
		// The width limit of the last fit is lifted first: otherwise a preview that was narrowed (small window) could never grow again
		this.frameBox.style.maxWidth = '';
		var avail = this.frameBox.clientWidth || design;
		var scale = Math.min(1, avail / design);

		// Width first (the content height depends on it), then measure the slider itself:
		// scrollHeight of the document can't shrink below the current iframe height
		this.iframe.style.width = design + 'px';
		var slider = this.doc.querySelector('.swiper-slider');
		var height = Math.max(40, slider ? slider.offsetHeight : this.doc.body.offsetHeight);
		this.iframe.style.height = height + 'px';
		this.doc.documentElement.style.setProperty('--sw-ui', String(Math.min(3, 1 / scale).toFixed(2))); // controls keep their size
		this.iframe.style.transform = 'scale(' + scale + ')';
		this.iframe.style.transformOrigin = '0 0';
		this.frameBox.style.height = Math.ceil(height * scale) + 'px';
		this.frameBox.style.maxWidth = this.view === 'mobile' || this.devW ? Math.ceil(design * scale) + 'px' : '';
		// Another device width: the text scales with the slider width like on the website (slider-init.js is not running here)
		if(slider) {
			if(this.devW && this.view === 'desktop') slider.style.setProperty('--sw-w-scale', Math.min(1, design / design0).toFixed(3));
			else slider.style.removeProperty('--sw-w-scale');
			if(this.devW && this.view === 'mobile') slider.style.setProperty('--sw-m-scale', (design / DESIGN_WIDTH.mobile).toFixed(3));
			else slider.style.removeProperty('--sw-m-scale');
		}
	};

	/* ---- per-element layouts ---- */

	/**
	 * Positions of the rendered elements in percent of the slide.
	 * Elements without content (not rendered) get a default below the others.
	 */
	Preview.prototype.measureSet = function() {
		var slide = this.parts.slide.getBoundingClientRect();
		var set = {};
		var fallback = null;

		ELEMENTS.forEach(function(name) {
			var node = this.parts.layer.querySelector('[data-el="' + name + '"]');
			if(!node || !slide.width || !slide.height) return;
			var r = node.getBoundingClientRect();
			set[name] = {
				x: clamp((r.left - slide.left) / slide.width * 100, -100, 100),
				y: clamp((r.top - slide.top) / slide.height * 100, -100, 100),
				w: clamp(r.width / slide.width * 100, MIN_WIDTH, 100)
			};
			if(!fallback) fallback = set[name];
		}, this);

		var base = fallback || copyBox(this.effectiveGroup());
		ELEMENTS.forEach(function(name, i) {
			if(!set[name]) {
				set[name] = isBtn(name) ? defaultBox(name, i, base) : { x: base.x, y: clamp(base.y + 12 * stepOf(name, i), 0, 90), w: base.w };
			}
		});
		return set;
	};

	/**
	 * Make sure the current view has its own per-element layout. The first time an element is moved
	 * the layout is created from the positions the elements have right now. A mobile layout needs
	 * a desktop layout as well (otherwise moving something on mobile would change the desktop layout).
	 */
	Preview.prototype.ensureSet = function(view) {
		if(this.sets[view]) return;
		if(view === 'mobile' && !this.sets.desktop) this.ensureSet('desktop');
		if(this.sets[view]) return;

		var previous = this.view;
		this.view = view;
		this.render(true);
		this.sets[view] = this.measureSet();
		this.view = previous;

		// The per-element layout replaces the older single block position
		this.groups.desktop = this.groups.mobile = null;
		this.groupInputs.desktop.value = this.groupInputs.mobile.value = '';
		this.setInputs[view].value = setToString(this.sets[view]);
		this.render(true);
	};

	/* ---- drag and resize ---- */

	/**
	 * Width limits (percent of the slide) of a text block when its frame is resized: not narrower than the longest word with its
	 * padding, and, when the block has a visible box (background color or shape), not wider than the text in one line with its
	 * padding (more width would only add empty space). Returns null when the block cannot be measured.
	 */
	Preview.prototype.textLimits = function(node, sr) {
		var block = node && node.querySelector ? node.querySelector('.swiper-slide__block') : null;
		if(!block || !sr || !sr.width) return null;
		// The frame is measured, not the block: the frame is never zoomed, so the result is the width the frame needs, whatever
		// zoom (font size, Zoom setting) the block itself has
		var old = node.style.cssText, oldBlock = block.style.cssText;
		var oldBlock0 = oldBlock;
		var min = 0, max = 0;
		var zoom = parseFloat(block.style.getPropertyValue(this.view === 'mobile' ? '--sw-zm' : '--sw-z')) || 1; // each view has its own zoom // a block with the Zoom setting is z times as wide as its frame
		try {
			var measure = function(value) {
				node.style.setProperty('width', value, 'important');
				node.style.setProperty('max-width', 'none', 'important');
				return node.getBoundingClientRect().width / sr.width * 100 / zoom;
			};
			min = measure('min-content');
			max = measure('max-content');
		} finally {
			node.style.cssText = old;
		}
		// Widths are found by trying (this does not depend on how a browser computes "max-content" with zoom). What counts is the number
		// of lines of the text: the block is made as narrow as possible without getting more lines.
		var setW = function(w) {
			node.style.removeProperty('width');
			node.style.setProperty('--sw-w', w + '%');
			node.style.setProperty('--sw-wm', w + '%');
			return block.getBoundingClientRect().height;
		};
		var lineCount = function() {
			var tops = {}, n = 0;
			var walker = block.ownerDocument.createTreeWalker(block, 4, null); // text nodes
			var rg = block.ownerDocument.createRange();
			while(walker.nextNode()) {
				var t = walker.currentNode;
				if(!/\S/.test(t.nodeValue)) continue;
				rg.selectNodeContents(t);
				var rects = rg.getClientRects();
				for(var k = 0; k < rects.length; k++) {
					if(rects[k].width < 0.5) continue;
					var key = Math.round(rects[k].top / 3);
					if(!tops[key]) { tops[key] = 1; n++; }
				}
			}
			return n;
		};
		// The number of lines at the frame width w (percent of the slide)
		var linesAt = function(w) { setW(w); return lineCount(); };
		var sig = block.textContent;
		// The lower limit is checked by trying as well: the narrowest frame at which the text still fits into the block (the block is not
		// wider than its frame times the zoom, nothing sticks out of it). The measured "min-content" is kept when this does not work out.
		try {
			var leftX = parseFloat(node.style.getPropertyValue('--sw-x')) || 0;
			var topW = Math.max(1, 100 - leftX);
			var overflows = function(w) {
				setW(w);
				var fw = node.getBoundingClientRect().width, bw = block.getBoundingClientRect().width;
				return bw > fw * zoom + 1 || block.scrollWidth > block.clientWidth + 1;
			};
			var hiMin = Math.min(topW, Math.max(min * 3, 30));
			if(!overflows(hiMin)) {
				var loMin = 0.5;
				if(!overflows(loMin)) min = loMin;
				else {
					for(var im = 0; im < 18 && hiMin - loMin > 0.02; im++) {
						var midMin = (loMin + hiMin) / 2;
						if(overflows(midMin)) loMin = midMin; else hiMin = midMin;
					}
					min = Math.max(hiMin, 0.5);
				}
			}
		} finally {
			node.style.cssText = old;
		}
		// Shapes with a fixed proportion (circle, star, ...) change their height with the width: no trying for them
		var cls = block.className;
		var plain = !/swiper-slide__shape\b/.test(cls) || /swiper-slide__shape--(pill|bubble|bubble-r)\b/.test(cls);
		// The narrowest width from "from" to "to" at which the text has no more than "lines" lines (to when it does not get there)
		var narrowest = function(from, to, lines) {
			var lo = Math.min(from, to), hi = to;
			if(linesAt(lo) <= lines) return lo;
			if(linesAt(hi) > lines) return hi;
			for(var it = 0; it < 18 && hi - lo > 0.02; it++) {
				var mid = (lo + hi) / 2;
				if(linesAt(mid) <= lines) hi = mid; else lo = mid;
			}
			return hi;
		};
		var left = parseFloat(node.style.getPropertyValue('--sw-x')) || 0;
		var widest = Math.max(min, 100 - left);
		if(plain) {
			try {
				max = narrowest(min, widest, linesAt(widest)); // all words in one line
			} finally {
				node.style.cssText = old;
			}
		}
		if(!(min > 0) || !(max >= min)) return null;
		var boxed = /--sw-bg:/.test(oldBlock0) || block.classList.contains('swiper-slide__shape');
		// max: the frame width is stored in steps of 0.1 %, so it is rounded up (never below the width the text needs)
		return {
			min: Math.min(100, min + 0.2), max: Math.ceil(max * 10) / 10, boxed: boxed, fixed: !plain, sig: sig,
			// The frame width at which the text keeps "lines" lines (undefined: the lines it has at the width cur now) and the box has
			// no more room than the text needs: the same padding left and right. Returns { w, lines }.
			hug: function(cur, lines) {
				try {
					var c = Math.min(widest, Math.max(min, cur));
					var L = lines === undefined ? linesAt(c) : lines;
					var w = Math.ceil(narrowest(min, widest, L) * 10) / 10;
					return { w: w, lines: linesAt(w) };
				} finally { node.style.cssText = old; }
			}
		};
	};

	/** After a change of the box settings (zoom, padding, ...): cut a frame that has become wider than its text back (debounced) */
	Preview.prototype.scheduleNormalize = function() {
		var self = this;
		if(this.normTimer) clearTimeout(this.normTimer);
		this.normTimer = setTimeout(function() { self.normTimer = 0; self.normalizeBoxed(self.view); }, 80);
	};

	/** Cuts the frames of text blocks with a box back to the limits of the text (longest word ... all words in one line) */
	Preview.prototype.normalizeBoxed = function(view) {
		var set = this.sets && this.sets[view];
		if(!set || this.view !== view || this.dragging || this.langMode() || !this.parts || !this.parts.slide) return;
		var sr = this.parts.slide.getBoundingClientRect(), changed = false;
		ELEMENTS.forEach(function(name) {
			if(!/^blk\d+$/.test(name) || !set[name]) return;
			var node = this.parts.layer.querySelector('[data-el="' + name + '"]');
			var lim = node && this.textLimits(node, sr);
			if(!lim || !lim.boxed || lim.fixed) return;
			// Hug the text: the narrowest frame that keeps the number of lines the text had before (a wider padding makes the frame
			// wider, a smaller one narrower), not wider than all words in one line, not narrower than the longest word
			if(!this.lineRef) this.lineRef = {};
			var rec = this.lineRef[view + name];
			var res = lim.hug(set[name].w, rec && rec.sig === lim.sig ? rec.n : undefined);
			this.lineRef[view + name] = { sig: lim.sig, n: res.lines };
			var w = clamp(res.w, Math.min(lim.min, 100 - set[name].x), Math.max(lim.min, lim.max));
			if(Math.abs(set[name].w - w) > 0.05) { set[name] = { x: set[name].x, y: set[name].y, w: round(w) }; changed = true; }
		}, this);
		if(!changed) return;
		this.setInputs[view].value = setToString(set);
		this.render(true);
		if(!this.normAgain) { this.normAgain = true; try { this.normalizeBoxed(view); } finally { this.normAgain = false; } } // the new width can change the wrapping: check once more
	};

	Preview.prototype.bindDrag = function() {
		var self = this;
		var p = this.parts;
		var drag = null;

		function onDown(e) {
			if(e.button !== undefined && e.button !== 0) return;
			var target = e.target;
			var resize = target.classList && target.classList.contains('sw-handle');
			var leftHandle = resize && target.classList.contains('sw-handle-l');
			var node = target.closest ? target.closest('[data-el]') : null;
			if(!node) return;
			var name = node.getAttribute('data-el');
			if(ELEMENTS.indexOf(name) === -1) return;

			// The gear opens the settings of the element, a click on the element only selects it
			var gear = target.closest ? target.closest('.sw-gear') : null;
			if(gear) {
				// The gear opens a small menu: content, appearance, position, animation
				self.select(name, false);
				self.toggleGearMenu(name, gear);
				e.preventDefault();
				return;
			}
			self.select(name, false);
			if(self.locked && self.locked[name]) { e.preventDefault(); return; } // locked: it is only selected

			var view = self.view;
			self.ensureSet(view); // may rebuild the blocks
			var set = self.sets[view];
			node = p.layer.querySelector('[data-el="' + name + '"]');
			if(!node || !set) return;

			var r = p.slide.getBoundingClientRect();
			drag = {
				mode: resize ? 'resize' : 'move',
				view: view, name: name, node: node,
				px: e.clientX, py: e.clientY,
				box: copyBox(self.langBox(view, name, set[name])),
				base: copyBox(set[name]),
				w: r.width, h: r.height,
				left: leftHandle
			};
			drag.ex = self.contentExtent(node, r);
			if(!resize) guideTargets();
			if(resize && !isBtn(name) && !isImg(name) && !isIco(name)) drag.lim = self.textLimits(node, r);
			if(drag.lim && /swiper-debug=1/.test(window.location.search)) {
				var dbBlock = node.querySelector('.swiper-slide__block'), dbCs = dbBlock ? self.doc.defaultView.getComputedStyle(dbBlock) : null;
				if(window.console) console.log('swiper resize ' + name + ': frame ' + drag.box.w.toFixed(1) + '% min ' + drag.lim.min.toFixed(1) + '% max ' + drag.lim.max.toFixed(1) + '% block ' + (dbBlock ? (dbBlock.getBoundingClientRect().width / r.width * 100).toFixed(1) : '-') + '% zoom ' + (dbCs ? dbCs.zoom : '-') + ' text-wrap ' + (dbCs ? dbCs.textWrap : '-') + ' white-space ' + (dbCs ? dbCs.whiteSpace : '-') + ' ow ' + (dbCs ? dbCs.overflowWrap : '-') + ' style ' + (dbBlock ? dbBlock.getAttribute('style') : '-'));
			}
			if(resize && isBtn(name)) {
				// A button is scaled as a whole (text, icon, padding, border): the right edge changes the button size of the slide
				var bw0 = self.buttonWidthPct(node) * r.width / 100;
				drag.scaleBtn = bw0 > 0;
				drag.btnW0 = bw0;
				var rEd = -Infinity;
				node.querySelectorAll('.swiper-slide__button').forEach(function(a) { var q = a.getBoundingClientRect(); if(q.width) rEd = Math.max(rEd, q.right); });
				drag.rightPct = (rEd - r.left) / r.width * 100;
				drag.size0 = self.btnSize;
				drag.size = self.btnSize;
			}
			self.dragging = true;
			try { node.setPointerCapture(e.pointerId); } catch(err) { /* ignore */ }
			e.preventDefault();
		}

		// Guide lines: centre and edges of the slide and of the other elements (percent of the slide), computed when the drag starts
		function guideTargets() {
			var sr = p.slide.getBoundingClientRect();
			var xs = [0, 50, 100], ys = [0, 50, 100];
			p.layer.querySelectorAll('[data-el]').forEach(function(n) {
				if(n === drag.node || n.getAttribute('data-el') === drag.name) return;
				var q = n.getBoundingClientRect();
				if(!q.width || !q.height || !sr.width || !sr.height) return;
				var l = (q.left - sr.left) / sr.width * 100, rr = (q.right - sr.left) / sr.width * 100;
				var t = (q.top - sr.top) / sr.height * 100, b = (q.bottom - sr.top) / sr.height * 100;
				xs.push(l, (l + rr) / 2, rr);
				ys.push(t, (t + b) / 2, b);
			});
			drag.gx = xs;
			drag.gy = ys;
		}
		function clearGuides() {
			Array.prototype.slice.call(p.slide.querySelectorAll(':scope > .sw-guide')).forEach(function(g) { g.parentNode.removeChild(g); });
		}
		function drawGuides(vx, vy) {
			clearGuides();
			var mk = function(css) {
				var g = self.doc.createElement('div');
				g.className = 'sw-guide';
				g.style.cssText = 'position:absolute;pointer-events:none;z-index:60;background:#ff2d95;' + css;
				p.slide.appendChild(g);
			};
			vx.forEach(function(x) { mk('left:calc(' + x + '% - 0.5px);top:0;bottom:0;width:1px;'); });
			vy.forEach(function(y) { mk('top:calc(' + y + '% - 0.5px);left:0;right:0;height:1px;'); });
		}
		// Edges and centre of the moved element stick to the lines within 6 px; the lines that fit are shown
		function snapToGuides(box, ex, minX, maxX, minY, maxY) {
			var thrX = 6 / drag.w * 100, thrY = 6 / drag.h * 100;
			var offX = [ex.l, (ex.l + ex.r) / 2, ex.r], offY = [ex.t, (ex.t + ex.b) / 2, ex.b];
			var pick = function(offs, pos, lines, thr) {
				var best = null;
				offs.forEach(function(o) {
					lines.forEach(function(line) {
						var d = line - (pos + o);
						if(Math.abs(d) <= thr && (best === null || Math.abs(d) < Math.abs(best))) best = d;
					});
				});
				return best === null ? 0 : best;
			};
			box.x = clamp(box.x + pick(offX, box.x, drag.gx, thrX), minX, maxX);
			box.y = clamp(box.y + pick(offY, box.y, drag.gy, thrY), minY, maxY);
			var vx = [], vy = [];
			drag.gx.forEach(function(line) { if(offX.some(function(o) { return Math.abs(line - (box.x + o)) < 0.15; }) && vx.indexOf(line) === -1) vx.push(line); });
			drag.gy.forEach(function(line) { if(offY.some(function(o) { return Math.abs(line - (box.y + o)) < 0.15; }) && vy.indexOf(line) === -1) vy.push(line); });
			drawGuides(vx, vy);
		}

		function onMove(e) {
			if(!drag) return;
			var dx = (e.clientX - drag.px) / drag.w * 100;
			var dy = (e.clientY - drag.py) / drag.h * 100;
			var box = copyBox(drag.box);

			// With the grid on, edges and center of the element stick to the grid lines (every mesh step, within 8 px)
			var snapOn = self.gridCheck && self.gridCheck.checked;
			var step = 100 / self.gridDivisions();
			var snap = function(offsets, pos, thr) {
				var best = null;
				offsets.forEach(function(o) {
					var v = pos + o, line = Math.round(v / step) * step;
					if(Math.abs(line - v) <= thr && (best === null || Math.abs(line - v) < Math.abs(best))) best = line - v;
				});
				return best === null ? 0 : best;
			};
			if(drag.mode === 'move') {
				// The visible element (not only its frame) stays inside the slide on all four sides
				var ex = drag.ex || { l: 0, t: 0, r: box.w, b: 4 };
				var minX = -ex.l, maxX = Math.max(minX, 100 - ex.r), minY = -ex.t, maxY = Math.max(minY, 100 - ex.b);
				box.x = clamp(drag.box.x + dx, minX, maxX);
				box.y = clamp(drag.box.y + dy, minY, maxY);
				if(snapOn) {
					var hp = drag.node.getBoundingClientRect().height / drag.h * 100;
					box.x = clamp(box.x + snap([0, box.w / 2, box.w], box.x, 8 / drag.w * 100), minX, maxX);
					box.y = clamp(box.y + snap([0, hp / 2, hp], box.y, 8 / drag.h * 100), minY, maxY);
					clearGuides();
				} else if(!e.altKey && drag.gx) {
					snapToGuides(box, ex, minX, maxX, minY, maxY); // Alt held: free movement
				} else {
					clearGuides();
				}
			} else if(drag.scaleBtn) {
				var dpx = (e.clientX - drag.px) * (drag.w / self.parts.slide.getBoundingClientRect().width);
				if(drag.left) dpx = -dpx; // left handle: pulling to the left makes the button bigger
				var wanted = clamp(Math.round(drag.size0 * (drag.btnW0 + dpx) / drag.btnW0), 10, 400);
				// Not over the edge of the slide, not into the next arrow, not over the pagination
				if(drag.left) {
					drag.size = self.limitButtonSizeLeft(drag.node, wanted, drag.size0, drag.rightPct);
					// The right edge of the button stays: the frame moves along
					var cur0 = self.sets[drag.view] && self.sets[drag.view][drag.name], sr0 = self.parts.slide.getBoundingClientRect();
					var btn0 = drag.node.querySelector('.swiper-slide__button');
					if(cur0 && btn0) {
						var rr0 = (btn0.getBoundingClientRect().right - sr0.left) / sr0.width * 100;
						cur0.x = clamp(cur0.x + (drag.rightPct - rr0), 0, 100 - cur0.w);
						(self.boxStyle(cur0).match(/--[a-z-]+:[^;]+/g) || []).forEach(function(d) {
							var i0 = d.indexOf(':');
							drag.node.style.setProperty(d.slice(0, i0), d.slice(i0 + 1));
						});
					}
				} else {
					drag.size = self.limitButtonSize(drag.node, wanted, drag.size0);
				}
				self.fitButtonFrame(drag.node);
				return;
			} else if(drag.left) {
				// Left handle: the right edge stays, the left edge moves (not over the arrow on the left)
				var rEdge = drag.box.x + drag.box.w, lo = 0, hpl = drag.node.getBoundingClientRect().height / drag.h * 100;
				self.obstacles().forEach(function(o) {
					if(o.kind === 'prev' && drag.box.y < o.b && drag.box.y + hpl > o.t && drag.box.x >= o.r - 0.01) lo = Math.max(lo, o.r);
				});
				box.x = clamp(drag.box.x + dx, lo, rEdge - MIN_WIDTH);
				if(snapOn) box.x = clamp(box.x + snap([0], box.x, 8 / drag.w * 100), lo, rEdge - MIN_WIDTH);
				box.w = rEdge - box.x;
			} else {
				box.w = clamp(drag.box.w + dx, MIN_WIDTH, 100 - drag.box.x);
				if(snapOn) box.w = clamp(box.w + snap([0], drag.box.x + box.w, 8 / drag.w * 100), MIN_WIDTH, 100 - drag.box.x);
			}
			// A picture or icon is as high as its width allows: growing must not push it below the slide or over the pagination
			if(drag.mode === 'resize' && (isImg(drag.name) || isIco(drag.name)) && box.w > drag.box.w) {
				var nr = drag.node.getBoundingClientRect(), sr = p.slide.getBoundingClientRect();
				var wNow = nr.width / sr.width * 100, hNow = nr.height / sr.height * 100;
				if(wNow > 0 && hNow > 0) {
					var ratio = hNow / wNow, maxB = 100;
					self.obstacles().forEach(function(o) {
						/* the pagination does not limit the growth: afterwards the element is lifted above it */
					});
					if(box.y + ratio * box.w > maxB) box.w = Math.max(drag.box.w, MIN_WIDTH, (maxB - box.y) / ratio);
				}
			}
			// Text block: not narrower than its longest word and not wider than its text in one line (the drag only changes the line breaks)
			if(drag.mode === 'resize' && drag.lim) box.w = clamp(box.w, Math.min(drag.lim.min, 100 - (drag.left ? 0 : drag.box.x)), Math.max(drag.lim.min, drag.lim.max));
			if(drag.left && drag.mode === 'resize') box.x = drag.box.x + drag.box.w - box.w; // the right edge stays
			// Not into the arrows or the pagination
			var hpx = drag.node.getBoundingClientRect().height / drag.h * 100;
			var xs = box.x, ws = box.w;
			if(drag.mode === 'move' && drag.ex) {
				// Check the visible element (a button may be narrower than its frame) against the arrows and the pagination
				var vb = { x: box.x + drag.ex.l, y: box.y + drag.ex.t, w: Math.max(MIN_WIDTH, drag.ex.r - drag.ex.l) };
				self.avoidControls(vb, drag.ex.b - drag.ex.t, false);
				box.x = vb.x - drag.ex.l; box.y = vb.y - drag.ex.t;
			} else {
				self.avoidControls(box, hpx, drag.mode === 'resize');
			}
			if(drag.left && drag.mode === 'resize') { box.x = xs; box.w = ws; }
			// The visible element (a button may reach above its frame) must not enter the strip at the top either
			if(drag.ex && drag.ex.t < 0) { var te = self.topEdge() - drag.ex.t; if(box.y < te) box.y = te; }
			if(self.langMode()) {
				// Another language: the position is shared, the width belongs to this language
				self.sets[drag.view][drag.name] = { x: box.x, y: box.y, w: drag.base.w };
				if(drag.mode === 'resize') {
					var lid = String(self.activeLang());
					if(!self.langW[lid]) self.langW[lid] = {};
					if(!self.langW[lid][drag.view]) self.langW[lid][drag.view] = {};
					self.langW[lid][drag.view][drag.name] = box.w;
				}
			} else {
				self.sets[drag.view][drag.name] = box;
			}
			// Only the position variables change: the layer order and the frame of a button stay in the style
			(self.boxStyle(box).match(/--[a-z-]+:[^;]+/g) || []).forEach(function(d) {
				var i = d.indexOf(':');
				drag.node.style.setProperty(d.slice(0, i), d.slice(i + 1));
			});
			self.fit();
		}

		function onUp(e) {
			if(!drag) return;
			clearGuides();
			try { drag.node.releasePointerCapture(e.pointerId); } catch(err) { /* ignore */ }
			if(drag.scaleBtn && drag.size !== drag.size0 && self.setBtnSize) {
				// Take the new size over and let the frame follow the button
				// The preview already shows the new size: back to the old one for a moment, so the cell of the quick position grid can be found
				p.slide.style.setProperty('--sw-btn-size', String(drag.size0 / 100));
				self.setBtnSize(drag.size);
				var nd = p.layer.querySelector('[data-el="' + drag.name + '"]');
				var wpct = nd ? self.buttonWidthPct(nd) : 0;
				var cur = self.sets[drag.view] && self.sets[drag.view][drag.name];
				if(wpct && cur && !self.langMode() && !self.quickCellOf(drag.name)) {
					// Not in a cell of the quick position grid: the frame just takes the width of the button
					cur.w = clamp(Math.round(wpct * 10) / 10, MIN_WIDTH, Math.max(MIN_WIDTH, 100 - cur.x));
					self.render(true);
				}
			}
			self.setInputs[drag.view].value = setToString(self.sets[drag.view]);
			self.saveLangWidths();
			self.syncLangNote();
			var resized = drag.mode === 'resize' && /^blk\d+$/.test(drag.name);
			var drag0 = { view: drag.view, name: drag.name };
			drag = null;
			self.dragging = false;
			self.key = '';
			self.updateHandleSides();
			if(resized) { if(self.lineRef) delete self.lineRef[drag0.view + drag0.name]; self.scheduleNormalize(); } // let go of the arrow: the frame is fitted to its text once more
		}

		// A click beside the elements selects the slide
		this.doc.addEventListener('pointerdown', function(e) {
			if(!e.target.closest || e.target.closest('[data-el]')) return;
			// A click on the image selects the slide itself; a second click closes its settings
			if(self.selected === 'slide' && self.panel && !self.panel.hidden) self.select('');
			else self.select('slide', true);
		});

		// The blocks are rebuilt on every render: listen on the layer (events bubble up to it)
		p.layer.addEventListener('pointerdown', onDown);
		p.layer.addEventListener('pointermove', onMove);
		p.layer.addEventListener('pointerup', onUp);
		p.layer.addEventListener('pointercancel', onUp);
	};

	/* ------------------------------------------------------------------ bootstrap */

	// Diagnosis (browser console): SwiperSliderModule.stats() lists the number of form fields and DOM nodes per slide and the start times
	var timings = [];
	var NSP = window.SwiperSliderModule = window.SwiperSliderModule || {};
	NSP.marks = NSP.marks || [];
	if(window.performance && performance.now) window.SwiperSliderModule.marks.push(['SwiperPreview.js runs', performance.now()]);
	// Long tasks of the browser while the page loads (for SwiperSliderModule.stats)
	window.SwiperSliderModule.longTasks = [];
	try {
		if(window.PerformanceObserver) new PerformanceObserver(function(list) { list.getEntries().forEach(function(e) { window.SwiperSliderModule.longTasks.push(e.duration); }); }).observe({ entryTypes: ['longtask'] });
	} catch(err) {}
	NSP.stats = function() {
		var lines = [], form = document.querySelector('#ProcessPageEdit') || document.forms[0];
		var cards = document.querySelectorAll('.SwiperSlideFields');
		lines.push('form elements: ' + (form ? form.elements.length : 0) + ', named: ' + (form ? Array.prototype.filter.call(form.elements, function(i) { return i.name && !i.disabled; }).length : 0));
		lines.push('slides: ' + cards.length + ', DOM nodes of page: ' + document.querySelectorAll('*').length);
		var nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
		if(nav) lines.push('domComplete ms: ' + Math.round(nav.domComplete) + ', start of the previews (ms each): ' + timings.join(','));
		try {
			var nv = performance.getEntriesByType('navigation')[0];
			if(nv) lines.push('server: first byte ' + Math.round(nv.responseStart) + ' ms, HTML received ' + Math.round(nv.responseEnd) + ' ms, DOM ready ' + Math.round(nv.domContentLoadedEventEnd) + ' ms, complete ' + Math.round(nv.domComplete) + ' ms, HTML size ' + Math.round((nv.decodedBodySize || 0) / 1024) + ' KB');
			if(nv) lines.push('parsing: DOM parsed (domInteractive) ' + Math.round(nv.domInteractive) + ' ms, DOMContentLoaded handlers ' + Math.round(nv.domContentLoadedEventStart) + ' -> ' + Math.round(nv.domContentLoadedEventEnd) + ' ms, load event ' + Math.round(nv.loadEventStart) + ' ms');
			var sc = (window.SwiperSliderModule.marks || []).map(function(m) { return m[0] + ' ' + Math.round(m[1]) + ' ms'; });
			if(sc.length) lines.push('script marks: ' + sc.join(', '));
			var ck = window.CKEDITOR ? Object.keys(CKEDITOR.instances).length : -1;
			lines.push('CKEditor instances started: ' + ck + ', waiting late editors: ' + document.querySelectorAll('textarea[data-swiper-late]:not(.InputfieldCKEditorLoaded)').length);
			var res = performance.getEntriesByType('resource').slice().sort(function(a, b) { return b.duration - a.duration; }).slice(0, 8);
			lines.push('--- slowest files (ms, start at) ---');
			res.forEach(function(r) { lines.push(Math.round(r.duration) + ' ms (at ' + Math.round(r.startTime) + ')  ' + r.name.replace(/^https?:\/\/[^/]+/, '').slice(0, 90)); });
			var longs = window.SwiperSliderModule.longTasks || [];
			lines.push('long tasks (>50 ms) in the browser: ' + longs.length + ', total ' + Math.round(longs.reduce(function(a, b) { return a + b; }, 0)) + ' ms, longest ' + Math.round(Math.max.apply(null, longs.concat([0]))) + ' ms');
		} catch(err) {}
		var label = function(ch) { return ch.tagName.toLowerCase() + (typeof ch.className === 'string' && ch.className ? '.' + ch.className.split(' ')[0] : ''); };
		cards.forEach(function(card, idx) {
			lines.push('slide ' + (card.getAttribute('data-id') || idx) + ': nodes ' + card.querySelectorAll('*').length + ', fields ' + card.querySelectorAll('input,select,textarea,button').length + ', named ' + card.querySelectorAll('[name]').length);
		});
		// What the form really submits: fields that the pack (see InputfieldSwiperSlider.js) takes over are not sent one by one
		try {
			var sent = 0, packedN = 0, rest = {};
			cards.forEach(function(card) {
				var pid = card.getAttribute('data-id') || '';
				var pre = ['swiper_tl_' + pid + '_', 'swiper_alignel_' + pid + '_', 'swiper_alignm_' + pid + '_', 'swiper_btnfull_' + pid + '_', 'swiper_btnfullh_' + pid + '_', 'swiper_noanim_' + pid + '_', 'swiper_btn_' + pid + '[', 'swiper_ico_' + pid + '['];
				card.querySelectorAll('[name]').forEach(function(i) {
					if(!i.name || i.disabled || i.type === 'file' || i.closest('template') || i.closest('.SwiperPreview__bgrow[hidden]')) return;
					if((i.type === 'checkbox' || i.type === 'radio') && !i.checked) return;
					if(pre.some(function(p) { return i.name.indexOf(p) === 0; })) { packedN++; return; }
					sent++;
					var k = i.name.replace(pid, '#').replace(/[0-9]+/g, 'N');
					k = k.replace(/^(swiper_[a-z]+)_?.*$/, '$1') + (i.tagName === 'TEXTAREA' ? ' (textarea)' : '');
					rest[k] = (rest[k] || 0) + 1;
				});
			});
			lines.push('submitted per slide on save (simulated): ' + sent + ' in all slides unpacked, ' + packedN + ' taken over by the pack');
			var rl = Object.keys(rest).map(function(k) { return [k, rest[k]]; }).sort(function(a, b) { return b[1] - a[1]; }).slice(0, 14);
			lines.push('--- fields that stay single fields (all slides) ---');
			rl.forEach(function(e) { lines.push(e[1] + '  ' + e[0]); });
			var others = form ? Array.prototype.filter.call(form.elements, function(i) { return i.name && !i.disabled && !i.closest('.SwiperSlideFields'); }).length : 0;
			lines.push('named fields outside of the slides: ' + others);
		} catch(err) {}
		var card0 = cards[0];
		if(card0) {
			var areas = [], walk = function(el, depth, path) {
				Array.prototype.forEach.call(el.children, function(ch) {
					var n = ch.querySelectorAll('*').length + 1;
					if(n < 150) return;
					var p = path + ' > ' + label(ch);
					areas.push({ p: p, n: n, f: ch.querySelectorAll('input,select,textarea,button').length });
					if(depth < 5) walk(ch, depth + 1, p);
				});
			};
			walk(card0, 0, 'card');
			areas.sort(function(a, b) { return b.n - a.n; });
			lines.push('--- biggest areas of slide 1 (nodes / fields) ---');
			areas.slice(0, 25).forEach(function(a) { lines.push(a.n + ' / ' + a.f + '  ' + a.p); });
			var kinds = {};
			card0.querySelectorAll('input,select,textarea,button').forEach(function(i) {
				var k = i.tagName.toLowerCase() + (i.type ? '[' + i.type + ']' : '') + (typeof i.className === 'string' && i.className ? '.' + i.className.split(' ')[0] : '');
				kinds[k] = (kinds[k] || 0) + 1;
			});
			lines.push('--- kinds of fields of slide 1 ---');
			Object.keys(kinds).map(function(k) { return [k, kinds[k]]; }).sort(function(a, b) { return b[1] - a[1]; }).slice(0, 15).forEach(function(e) { lines.push(e[1] + '  ' + e[0]); });
		}
		var text = lines.join('\n');
		if(window.console) console.log(text);
		try { if(navigator.clipboard) navigator.clipboard.writeText(text); } catch(err) {}
		return text;
	};

	/* ---- Undo / redo of the layout: positions, sizes, visibility, layer order, looks, text and button sizes ----
	   The state lives in a few hidden fields; a snapshot of them is taken when the values have been stable for one check
	   (the regular tick), so a drag or a slider movement is one step. Typing in text fields keeps the undo of the browser. */
	var UNDO_NAMES = /^swiper_(layout|layoutm|layoutl|box|boxm|zorder|hide|mtype|bg|fontscale|btnsize|btnsizem|alignm|alignel|btnfull|txfx)_/;
	var UNDO_MAX = 100;
	var activeUndo = null;
	var LOCK_ATTR = 'viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
	var LOCK_ON = '<svg ' + LOCK_ATTR + '><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
	var LOCK_OFF = '<svg ' + LOCK_ATTR + '><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/></svg>';

	Preview.prototype.undoSnap = function() {
		var o = {};
		this.card.querySelectorAll('input[name^="swiper_"]').forEach(function(f) {
			if(UNDO_NAMES.test(f.name)) o[f.name] = f.value;
		});
		return JSON.stringify(o);
	};

	Preview.prototype.undoInit = function() {
		var self = this;
		this.undo = { past: [], future: [], cur: this.undoSnap(), pend: null, busy: false };
		this.undoBase = this.undo.cur; // state as loaded: differs = unsaved layout changes
		var L = this.cfg.labels || {};
		var bar = this.el.querySelector('.SwiperPreview__bar');
		if(bar) {
			var mk = function(cls, label, paths, fn) {
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'SwiperPreview__hist ' + cls;
				b.title = label;
				b.setAttribute('aria-label', label);
				b.innerHTML = '<svg class="SwiperPreview__ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';
				b.addEventListener('click', function(e) { e.preventDefault(); fn(); });
				return b;
			};
			var info = bar.querySelector('.SwiperPreview__infobtn');
			this.undoBtn = mk('SwiperPreview__hist--undo', L.undo || 'Undo (Ctrl+Z)', '<path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-15-6.7L3 13"/>', function() { self.undoStep(-1); });
			this.redoBtn = mk('SwiperPreview__hist--redo', L.redo || 'Redo (Ctrl+Y)', '<path d="M21 7v6h-6"/><path d="M3 17a9 9 0 0 1 15-6.7L21 13"/>', function() { self.undoStep(1); });
			bar.insertBefore(this.redoBtn, info || null);
			bar.insertBefore(this.undoBtn, this.redoBtn);
		}
		this.card.addEventListener('pointerdown', function() { activeUndo = self; self.userTouched = true; }, true);
		this.card.addEventListener('keydown', function() { self.userTouched = true; }, true);
		this.card.addEventListener('focusin', function() { activeUndo = self; });
		this.syncUndoUi();
	};

	Preview.prototype.syncUndoUi = function() {
		var u = this.undo;
		if(!u) return;
		if(this.undoBtn) this.undoBtn.disabled = !u.past.length && !(u.pend && u.pend !== u.cur);
		if(this.redoBtn) this.redoBtn.disabled = !u.future.length;
	};

	Preview.prototype.undoCommit = function() {
		var u = this.undo;
		if(!u || !u.pend || u.pend === u.cur) { if(u) u.pend = null; return; }
		u.past.push(u.cur);
		if(u.past.length > UNDO_MAX) u.past.shift();
		u.cur = u.pend;
		u.pend = null;
		u.future = [];
		this.syncUndoUi();
	};

	/** Called by the regular tick: a changed state that is still the same at the next check becomes an undo step */
	Preview.prototype.undoWatch = function() {
		var u = this.undo;
		if(!u || u.busy || this.dragging) return;
		var now = this.undoSnap();
		// Until the user has done something, automatic corrections of the fields are part of the loaded state
		if(!this.userTouched) { u.cur = this.undoBase = now; u.pend = null; return; }
		if(now === u.cur) { u.pend = null; return; }
		if(u.pend === now) this.undoCommit();
		else { u.pend = now; this.syncUndoUi(); }
	};

	Preview.prototype.undoStep = function(dir) {
		var u = this.undo;
		if(!u) return;
		var now = this.undoSnap();
		if(now !== u.cur) { u.pend = now; this.undoCommit(); } // a change that has not been taken over yet
		var target;
		if(dir < 0) {
			if(!u.past.length) return;
			u.future.push(u.cur);
			target = u.past.pop();
		} else {
			if(!u.future.length) return;
			u.past.push(u.cur);
			target = u.future.pop();
		}
		u.cur = target;
		u.pend = null;
		this.undoApply(target);
		this.syncUndoUi();
	};

	Preview.prototype.undoApply = function(snap) {
		var self = this, u = this.undo, vals = {};
		try { vals = JSON.parse(snap) || {}; } catch(err) { return; }
		u.busy = true;
		var wasDrag = this.dragging;
		this.dragging = false;
		try {
			var core = /^swiper_(layout|layoutm|layoutl|box|boxm|zorder|hide|mtype|bg|fontscale|btnsize|btnsizem)_/;
			Object.keys(vals).forEach(function(name) {
				var f = self.card.querySelector('input[name="' + name + '"]');
				if(!f || f.value === vals[name]) return;
				f.value = vals[name];
				if(!core.test(name)) ['input', 'change'].forEach(function(t) { f.dispatchEvent(new Event(t, { bubbles: true })); });
			});
			// Read the saved state into the working copy of the preview
			Object.keys(this.dflt).forEach(function(k) { delete self.dflt[k]; });
			this.sets = {
				desktop: parseSet(this.setInputs.desktop.value, false, this.dflt),
				mobile: parseSet(this.setInputs.mobile.value, true, this.dflt)
			};
			this.groups = { desktop: parseBox(this.groupInputs.desktop.value), mobile: parseBox(this.groupInputs.mobile.value) };
			this.scales = parseScales(this.scaleInput ? this.scaleInput.value : '');
			this.btnSizeD = this.sizeInput && parseFloat(this.sizeInput.value) ? clamp(parseFloat(this.sizeInput.value), 10, 400) : 100;
			this.btnSizeM = this.sizeInputM && parseFloat(this.sizeInputM.value) ? clamp(parseFloat(this.sizeInputM.value), 10, 400) : null;
			this.bgs = parseBgs(this.bgInput ? this.bgInput.value : '');
			if(this.bgs.buttons) delete this.bgs.buttons;
			try { this.mtype = JSON.parse(this.mtypeInput && this.mtypeInput.value || '{}') || {}; } catch(err) { this.mtype = {}; }
			try { this.zorder = JSON.parse(this.zInput && this.zInput.value || '[]') || []; } catch(err) { this.zorder = []; }
			try { this.langW = JSON.parse(this.langInput && this.langInput.value ? this.langInput.value : '{}') || {}; } catch(err) { this.langW = {}; }
			this.hide = parseHide(this.hideInput ? this.hideInput.value : '');
			if(this.scaleBox) this.syncScaleUi();
			this.syncSizeUi();
			this.syncBgUi();
			this.syncHideUi();
			if(this.txfxSync) this.txfxSync();
			if(this.syncLangNote) this.syncLangNote();
			this.key = '';
			this.render(true);
			if(this.selected && this.panel && !this.panel.hidden) this.select(this.selected, true, undefined, true);
		} finally {
			this.dragging = wasDrag;
			u.cur = this.undoSnap(); // the fields may normalise a value
			u.busy = false;
		}
	};

	/* ---- Preview width: the slide at the width of other devices (the layout of the shown view, scaled like on the website) ---- */
	Preview.prototype.widthPresets = function() {
		var L = this.cfg.labels || {};
		var dw = parseInt(this.cfg.designWidth, 10) || DESIGN_WIDTH.desktop;
		if(this.view === 'mobile') return [
			[DESIGN_WIDTH.mobile, L.wPhone || 'Smartphone'], [430, L.wLargePhone || 'Large smartphone'],
			[360, L.wSmallPhone || 'Small smartphone'], [320, L.wTinyPhone || 'Very small smartphone']
		];
		var list = [[dw, L.tabDesktop || 'Desktop'], [1280, L.wLaptop || 'Laptop'], [1024, L.wSmallLaptop || 'Small laptop'], [820, L.wTablet || 'Tablet'], [768, L.wTabletP || 'Tablet (portrait)']];
		return list.filter(function(p, i) { return i === 0 || p[0] < dw; });
	};

	Preview.prototype.widthInit = function() {
		var self = this;
		var bar = this.el.querySelector('.SwiperPreview__bar');
		if(!bar) return;
		var sel = document.createElement('select');
		sel.className = 'SwiperPreview__width';
		sel.title = (this.cfg.labels || {}).wTitle || 'Preview width';
		sel.setAttribute('aria-label', sel.title);
		sel.addEventListener('change', function() {
			var w = parseInt(sel.value, 10);
			var def = self.widthPresets()[0][0];
			self.devW = w && w !== def ? w : null;
			self.render(true);
			self.fit();
		});
		// The menu sits in the bottom row of the card around the preview picture
		var stage = this.frameBox.parentNode, row = document.createElement('div');
		row.className = 'SwiperPreview__devrow';
		row.appendChild(sel);
		stage.insertBefore(row, this.frameBox.nextSibling);
		this.widthSel = sel;
		this.devW = null;
		this.syncWidthMenu();
		// Switch: the preview follows the scrolling (default) or stays where it is; remembered in this browser
		var L = this.cfg.labels || {};
		var pin = document.createElement('button');
		pin.type = 'button';
		pin.className = 'SwiperPreview__hist SwiperPreview__pin';
		pin.innerHTML = '<svg class="SwiperPreview__ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 17v5"/><path d="M9 3h6l-1 7 3 3v2H7v-2l3-3z"/></svg>';
		var follow = function() { var v = true; try { v = window.localStorage.getItem('swiperPreviewFollow') !== '0'; } catch(err) { /* ignore */ } return v; };
		var apply = function(on) {
			document.querySelectorAll('.SwiperSlideFields').forEach(function(c) { if(on) c.removeAttribute('data-sw-nopin'); else c.setAttribute('data-sw-nopin', '1'); });
			document.querySelectorAll('.SwiperPreview__pin').forEach(function(b) {
				b.classList.toggle('is-active', on);
				b.setAttribute('aria-pressed', on ? 'true' : 'false');
				b.title = on ? (L.pinOn || 'The preview follows the scrolling. Click to keep it in place.') : (L.pinOff || 'The preview stays in place. Click to let it follow the scrolling.');
				b.setAttribute('aria-label', b.title);
			});
			window.dispatchEvent(new Event('resize'));
		};
		pin.addEventListener('click', function(e) {
			e.preventDefault();
			var on = !follow();
			try { window.localStorage.setItem('swiperPreviewFollow', on ? '1' : '0'); } catch(err) { /* ignore */ }
			apply(on);
		});
		// The switch sits at the top left of the card around the preview picture
		this.topRow().insertBefore(pin, null);
		apply(follow());
	};

	/** Row above the preview picture (inside its card): switch "follow the scrolling" on the left, view swap on the right */
	Preview.prototype.topRow = function() {
		var stage = this.frameBox.parentNode, row = stage.querySelector(':scope > .SwiperPreview__toprow');
		if(!row) {
			row = document.createElement('div');
			row.className = 'SwiperPreview__toprow';
			stage.insertBefore(row, this.frameBox);
		}
		return row;
	};

	Preview.prototype.syncWidthMenu = function() {
		var sel = this.widthSel;
		if(!sel) return;
		sel.innerHTML = '';
		this.widthPresets().forEach(function(p) {
			var o = document.createElement('option');
			o.value = String(p[0]);
			o.textContent = p[1] + ' · ' + p[0] + ' px';
			sel.appendChild(o);
		});
		sel.value = String(this.devW || this.widthPresets()[0][0]);
	};

	/**
	 * Styling > Text effects of the text blocks: the effect and its duration are kept in the hidden field swiper_txfx_ (JSON, block => {fx, t}).
	 * "Play effect" runs the effect once on the text of the block in the preview.
	 */
	Preview.prototype.txfxInit = function() {
		var self = this;
		var input = this.card && this.card.querySelector('input[data-txfx]');
		var groups = this.card ? this.card.querySelectorAll('.SwiperStyling__group--textfx') : [];
		if(!input || !groups.length) return;
		var read = function() { var o = {}; try { o = JSON.parse(input.value || '{}') || {}; } catch(err) { o = {}; } return o; };
		var write = function(o) {
			var keep = {}, any = false;
			Object.keys(o).forEach(function(k) { if(o[k] && o[k].fx) { keep[k] = o[k]; any = true; } });
			input.value = any ? JSON.stringify(keep) : '';
		};
		var nameOf = function(g) { var st = g.closest('.SwiperStyling'); return st ? st.getAttribute('data-el') : ''; };
		var sync = function() {
			var o = read();
			groups.forEach(function(g) {
				var d = o[nameOf(g)] || {}, sel = g.querySelector('.SwiperPreview__txfx'), r = g.querySelector('.SwiperPreview__txfxt'), out = r.parentNode.querySelector('output');
				sel.value = d.fx || '';
				r.value = String(d.t || 800);
				r.disabled = !d.fx;
				if(out) out.textContent = r.value + ' ms';
				var play = g.querySelector('.SwiperPreview__txfxplay');
				if(play) play.disabled = !d.fx;
			});
		};
		this.txfxSync = sync;
		var play = function(name, fx, t) {
			if(!self.doc) return;
			var node = self.doc.querySelector('[data-el="' + name + '"]');
			if(!node) return;
			var kids = node.querySelectorAll('.swiper-slide__block > *');
			if(!kids.length) kids = node.children;
			// The text is only visible inside the box while it moves in
			var box = node.classList.contains('swiper-slide__block') ? node : node.querySelector('.swiper-slide__block');
			if(box) { box.style.overflow = 'hidden'; window.setTimeout(function() { box.style.overflow = ''; }, t + 150); }
			Array.prototype.forEach.call(kids, function(k) {
				k.style.animation = 'none';
				void k.offsetWidth;
				k.style.animation = 'sw-in-' + fx + ' ' + t + 'ms ease both';
				window.setTimeout(function() { k.style.animation = ''; }, t + 150);
			});
		};
		groups.forEach(function(g) {
			var name = nameOf(g), sel = g.querySelector('.SwiperPreview__txfx'), r = g.querySelector('.SwiperPreview__txfxt');
			var put = function() {
				var o = read();
				if(sel.value) o[name] = { fx: sel.value, t: parseInt(r.value, 10) || 800 }; else delete o[name];
				write(o);
				sync();
			};
			sel.addEventListener('change', function() { put(); if(sel.value) play(name, sel.value, parseInt(r.value, 10) || 800); });
			r.addEventListener('input', put);
			g.querySelector('.SwiperPreview__txfxplay').addEventListener('click', function(e) { e.preventDefault(); if(sel.value) play(name, sel.value, parseInt(r.value, 10) || 800); });
			g.querySelector('.SwiperPreview__txfxreset').addEventListener('click', function(e) { e.preventDefault(); sel.value = ''; put(); });
		});
		sync();
	};

	/** "?" button in the bar: a small card with the mouse and keyboard operations */
	Preview.prototype.helpInit = function() {
		var self = this, L = this.cfg.labels || {};
		var bar = this.el.querySelector('.SwiperPreview__bar');
		if(!bar || !L.help || !L.help.length) return;
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'SwiperPreview__hist SwiperPreview__helpbtn';
		btn.title = L.helpBtn || 'Help: mouse and keyboard';
		btn.setAttribute('aria-label', btn.title);
		btn.setAttribute('aria-expanded', 'false');
		btn.innerHTML = '<svg class="SwiperPreview__ico" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>';
		var card = document.createElement('div');
		card.className = 'SwiperPreview__help';
		card.hidden = true;
		var html = '<div class="SwiperPreview__helptitle"></div><dl></dl>';
		card.innerHTML = html;
		card.querySelector('.SwiperPreview__helptitle').textContent = btn.title;
		var dl = card.querySelector('dl');
		L.help.forEach(function(r) {
			var dt = document.createElement('dt'), dd = document.createElement('dd');
			dt.textContent = r[0];
			dd.textContent = r[1];
			dl.appendChild(dt);
			dl.appendChild(dd);
		});
		var toggle = function(on) {
			card.hidden = !on;
			btn.classList.toggle('is-active', on);
			btn.setAttribute('aria-expanded', on ? 'true' : 'false');
		};
		btn.addEventListener('click', function(e) { e.preventDefault(); toggle(card.hidden); });
		document.addEventListener('keydown', function(e) { if(e.key === 'Escape' && !card.hidden) toggle(false); });
		var infoB = bar.querySelector('.SwiperPreview__infobtn');
		bar.insertBefore(btn, infoB || null);
		bar.parentNode.insertBefore(card, bar.nextSibling);
	};

	/** Keyboard: arrow keys move the selected element (1 %, Shift 5 %, Alt 0.1 %), Delete hides it in the shown view */
	Preview.prototype.nudge = function(dx, dy) {
		var name = this.selected;
		if(!name || ELEMENTS.indexOf(name) === -1 || !this.parts || !this.parts.layer || this.dragging || this.locked[name]) return false;
		var view = this.view;
		this.ensureSet(view);
		var set = this.sets[view];
		var node = this.parts.layer.querySelector('[data-el="' + name + '"]');
		if(!set || !set[name] || !node) return false;
		var sr = this.parts.slide.getBoundingClientRect();
		if(!sr.width || !sr.height) return false;
		var box = copyBox(set[name]);
		var ex = this.contentExtent(node, sr) || { l: 0, t: 0, r: box.w, b: 4 };
		var minX = -ex.l, maxX = Math.max(minX, 100 - ex.r), minY = -ex.t, maxY = Math.max(minY, 100 - ex.b);
		box.x = clamp(box.x + dx, minX, maxX);
		box.y = clamp(box.y + dy, minY, maxY);
		var vb = { x: box.x + ex.l, y: box.y + ex.t, w: Math.max(MIN_WIDTH, ex.r - ex.l) };
		this.avoidControls(vb, ex.b - ex.t, false);
		box.x = vb.x - ex.l; box.y = vb.y - ex.t;
		if(ex.t < 0) { var te = this.topEdge() - ex.t; if(box.y < te) box.y = te; }
		box.x = round(box.x); box.y = round(box.y);
		set[name] = box;
		this.setInputs[view].value = setToString(set);
		this.key = '';
		this.render(true);
		return true;
	};

	Preview.prototype.moveKey = function(e) {
		if(e.ctrlKey || e.metaKey || e.defaultPrevented) return false;
		var k = e.key;
		var arrows = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
		if(!arrows[k] && k !== 'Delete') return false;
		var name = this.selected;
		if(!name || ELEMENTS.indexOf(name) === -1 || this.locked[name]) return false;
		var t = e.target;
		if(t && t.nodeType === 1) {
			var tag = t.tagName;
			if(t.isContentEditable || tag === 'TEXTAREA' || tag === 'SELECT' || tag === 'INPUT') return false;
			if(t.closest && t.closest('.cke, .cke_editable, .mce-container, .tox')) return false;
		}
		if(k === 'Delete') {
			var h = this.hide[name] || { desktop: false, mobile: false };
			if(h[this.view]) return false;
			h[this.view] = true;
			this.hide[name] = h;
			if(this.hideInput) this.hideInput.value = hideToString(this.hide);
			this.syncHideUi();
			this.render(true);
		} else {
			var step = e.shiftKey ? 5 : (e.altKey ? 0.1 : 1);
			if(!this.nudge(arrows[k][0] * step, arrows[k][1] * step)) return false;
		}
		e.preventDefault();
		return true;
	};

	/** Mobile view: position and width of one element are taken from the desktop view (and its own mobile alignment is cleared) */
	Preview.prototype.mobileFromDesktop = function(name) {
		if(this.view !== 'mobile' || ELEMENTS.indexOf(name) === -1 || this.locked[name]) return;
		this.ensureSet('desktop');
		this.ensureSet('mobile');
		var d = this.sets.desktop, m = this.sets.mobile;
		if(!d || !m || !d[name]) return;
		m[name] = copyBox(d[name]);
		this.setInputs.mobile.value = setToString(m);
		var f = this.field('input[type="hidden"][name="swiper_alignm_' + this.id + '_' + name + '"]');
		if(f && f.value !== '') { f.value = ''; ['input', 'change'].forEach(function(t) { f.dispatchEvent(new Event(t, { bubbles: true })); }); }
		var lid = String(this.activeLang());
		if(this.langW[lid] && this.langW[lid].mobile && this.langW[lid].mobile[name] !== undefined) { delete this.langW[lid].mobile[name]; this.saveLangWidths(); }
		this.key = '';
		this.render(true);
		this.syncQuickPos();
	};

	/** Ctrl+Z / Ctrl+Y (Ctrl+Shift+Z) outside of text fields; works in the page and inside the preview frame */
	Preview.prototype.undoKey = function(e) {
		if(!(e.ctrlKey || e.metaKey) || e.altKey) return false;
		var k = (e.key || '').toLowerCase();
		if(k !== 'z' && k !== 'y') return false;
		var t = e.target;
		if(t && t.nodeType === 1) {
			var tag = t.tagName;
			if(t.isContentEditable || tag === 'TEXTAREA' || tag === 'SELECT') return false;
			if(tag === 'INPUT' && !/^(range|checkbox|radio|button|color)$/.test(t.type)) return false;
			if(t.closest && t.closest('.cke, .cke_editable, .mce-container, .tox')) return false;
		}
		e.preventDefault();
		this.undoStep(k === 'y' || e.shiftKey ? 1 : -1);
		return true;
	};

	/** Leaving the page with layout changes that are not saved: the browser asks first (the text of the question is the browser's own) */
	var leaving = false;
	Preview.prototype.isDirty = function() {
		return !!this.undo && this.undoBase !== undefined && this.userTouched && this.undoSnap() !== this.undoBase;
	};
	document.addEventListener('submit', function() {
		leaving = true;
		setTimeout(function() { leaving = false; }, 3000); // the submit may be stopped by a validation
	}, true);
	window.addEventListener('beforeunload', function(e) {
		if(leaving) return;
		var dirty = previews.some(function(pv) { return document.documentElement.contains(pv.el) && pv.isDirty(); });
		if(!dirty) return;
		e.preventDefault();
		e.returnValue = '';
	});

	document.addEventListener('keydown', function(e) {
		if(activeUndo && document.documentElement.contains(activeUndo.el)) activeUndo.undoKey(e) || activeUndo.moveKey(e);
	});

	function scan() {
		document.querySelectorAll('.SwiperPreview:not([data-sp-init])').forEach(function(el) {
			el.setAttribute('data-sp-init', '1');
			try {
				var t0 = window.performance && performance.now ? performance.now() : 0;
				previews.push(new Preview(el));
				if(t0) { timings.push(Math.round(performance.now() - t0)); if(timings.length === 1) window.SwiperSliderModule.marks.push(['first preview built', performance.now()]); }
			} catch(err) {
				if(window.console) console.error('SwiperPreview', err);
			}
		});
	}

	var scanTimer = null;
	function scheduleScan() {
		if(scanTimer) return;
		scanTimer = setTimeout(function() { scanTimer = null; scan(); }, 150);
	}

	function tick() {
		if(document.hidden) return;
		previews = previews.filter(function(pv) { return document.documentElement.contains(pv.el); });
		previews.forEach(function(pv) { pv.syncOwnButtons(); pv.render(false); pv.applyEditorBg(false); pv.undoWatch(); });
	}

	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan);
	else scan();

	if(window.MutationObserver) {
		new MutationObserver(scheduleScan).observe(document.documentElement, { childList: true, subtree: true });
	}

	// Form fields change in many ways (typing, CKEditor, language tabs, buttons): re-check regularly
	setInterval(tick, 400);
	document.addEventListener('input', tick);
	document.addEventListener('change', tick);
	document.addEventListener('click', function() { setTimeout(tick, 50); });
})();
