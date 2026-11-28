/**
 * SwiperSlider frontend initialization.
 *
 * Finds every .swiper element with a data-swiper-config attribute and starts Swiper on it.
 * Pagination and navigation elements are looked up inside the same slider, so several
 * sliders on one page don't interfere with each other.
 */
(function() {
	'use strict';

	function init(el) {
		if(el.swiper) return; // already initialized

		var config;
		try {
			config = JSON.parse(el.getAttribute('data-swiper-config') || '{}');
		} catch(e) {
			return;
		}

		// Respect the visitor's motion preference
		var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if(reduceMotion) {
			delete config.autoplay;
			config.speed = 0;
		}

		if(config.pagination) {
			var pagination = el.querySelector('.swiper-pagination');
			if(pagination) config.pagination.el = pagination;
			else delete config.pagination;
		}

		if(config.navigation === true) {
			var next = el.querySelector('.swiper-button-next');
			var prev = el.querySelector('.swiper-button-prev');
			if(next && prev) {
				config.navigation = { nextEl: next, prevEl: prev };
			} else {
				delete config.navigation;
			}
		}

		var swiper = new Swiper(el, config);
		// Tooltip (title) for the arrows and the bullets: the same text as the accessible name that Swiper's a11y module sets
		var titles = function() {
			var nodes = [];
			if(swiper.navigation) nodes.push(swiper.navigation.prevEl, swiper.navigation.nextEl);
			if(swiper.pagination && swiper.pagination.bullets) nodes = nodes.concat(Array.prototype.slice.call(swiper.pagination.bullets));
			nodes.forEach(function(n) {
				if(!n || !n.getAttribute) return;
				var label = n.getAttribute('aria-label');
				if(label) n.setAttribute('title', label);
			});
		};
		swiper.on('afterInit', titles);
		swiper.on('paginationRender', titles);
		swiper.on('paginationUpdate', titles);
		swiper.on('slideChange', titles);
		titles();
		fluidText(el);
		avoidControls(el);
	}

	/**
	 * Scale the text with the slider width: --sw-w-scale = width / design width, at most 1.
	 * The design width (field setting) is the slider width at which the text has its full size.
	 */
	function fluidText(el) {
		var root = el.closest('.swiper-slider') || el;
		var design = parseInt(root.getAttribute('data-design-width'), 10) || 0;
		var update = function() {
			var w = root.clientWidth;
			if(!w) return;
			// Small screens: the text scales with the slider width relative to the phone width of the admin preview (390 px),
			// like the boxes do, so a wider "mobile" window (tablet, narrow browser) keeps the proportions of the preview
			root.style.setProperty('--sw-m-scale', (w / 390).toFixed(3));
			if(design < 1) return;
			var scale = Math.min(1, w / design);
			root.style.setProperty('--sw-w-scale', scale >= 0.999 ? '1' : scale.toFixed(3));
		};
		update();
		if(window.ResizeObserver) new ResizeObserver(update).observe(root);
		else window.addEventListener('resize', update);
	}

	/**
	 * Freely placed text blocks must not slide under the pagination or the arrows when the slider gets small:
	 * a block that overlaps one of them is moved out of the way (translate only, the layout is not touched) and,
	 * if it is wider than the space between the arrows, narrowed.
	 */
	function avoidControls(el) {
		var GAP = 8;
		var rect = function(node) {
			if(!node) return null;
			var r = node.getBoundingClientRect();
			return r.width > 0 && r.height > 0 ? r : null;
		};
		var run = function() {
			var box = el.getBoundingClientRect();
			if(!box.width) return;
			var pag = rect(el.querySelector('.swiper-pagination'));
			var prev = rect(el.querySelector('.swiper-button-prev'));
			var next = rect(el.querySelector('.swiper-button-next'));
			if(!pag && !prev && !next) return;
			el.querySelectorAll('.swiper-slide__content--free').forEach(function(block) {
				var prevTranslate = block.style.translate;
				block.style.translate = '';
				block.style.maxWidth = '';
				block.style.left = '';
				block.style.width = '';
				block.classList.remove('sw-wrap');
				var slide = block.closest('.swiper-slide');
				if(!slide) return;
				var s = slide.getBoundingClientRect();
				var b = block.getBoundingClientRect();
				if(!b.height) return;
				var local = function(r) { return {l: r.left - box.left, r: r.right - box.left, t: r.top - box.top, b: r.bottom - box.top}; };
				// A button label does not wrap, so the content can be wider than the box: measure what is really visible
				// (text blocks wrap inside their box; their offsets are in zoomed units and would overestimate the width)
				// Layout position without transforms (offset*): the appear / disappear animation of the timeline scales or shifts
				// the element, a bounding box measured meanwhile would be wrong and the element would jump when the effect ends
				var lay = function(n) {
					var x = 0, y = 0, c = n;
					while(c && c !== slide) { x += c.offsetLeft; y += c.offsetTop; c = c.offsetParent; }
					if(c !== slide) return null;
					return {l: x, t: y, r: x + n.offsetWidth, b: y + n.offsetHeight};
				};
				// Visible position and size (zoom of the buttons included): measured with the bounding boxes, as long as no appear /
				// disappear effect of the timeline is running (its transform would falsify them). The offset* values of a zoomed
				// element are in unzoomed units, so a zoomed button would be taken for bigger or smaller than it is.
				var vis = function(n) {
					for(var c = n; c && c !== slide; c = c.parentElement) {
						var cs = getComputedStyle(c);
						// The end state of an appear effect (translate 0, scale 1, identity matrix) does not move anything
						var idT = cs.transform === 'none' || /^matrix\(1, 0, 0, 1, 0, 0\)$/.test(cs.transform);
						var idS = !cs.scale || cs.scale === 'none' || /^1( 1)?$/.test(cs.scale);
						var idR = !cs.translate || cs.translate === 'none' || /^0(px)?( 0(px)?)?( 0(px)?)?$/.test(cs.translate);
						if(!idT || !idS || !idR) return null;
					}
					var r = n.getBoundingClientRect();
					return {l: r.left - s.left, t: r.top - s.top, r: r.right - s.left, b: r.bottom - s.top};
				};
				// false while the content cannot be measured exactly (a hover or appear effect moves it): the shift measured before stays
				var reliable = true;
				var extent = function() {
					var vb = vis(block);
					reliable = !!vb;
					if(vb) {
						var vr = vb.r, bt = null, bb = null, bl0 = null, br0 = null, items = 0, seen = 0;
						block.querySelectorAll('.swiper-slide__button, .swiper-slide__image, .swiper-slide__icon-el').forEach(function(c) {
							items++;
							var cv = vis(c);
							if(!cv) return;
							seen++;
							if(cv.r <= cv.l) return;
							if(cv.r > vr) vr = cv.r;
							if(bt === null || cv.t < bt) bt = cv.t;
							if(bb === null || cv.b > bb) bb = cv.b;
							if(bl0 === null || cv.l < bl0) bl0 = cv.l;
							if(br0 === null || cv.r > br0) br0 = cv.r;
						});
						// A frame with buttons, an image or an icon only ends at the visible edges of these (the line box of the frame can be
						// higher than the button and would leave a gap to the pagination; the frame itself may be wider than the
						// button or even reach over the edge of the slide, only the visible content counts)
						if(!block.querySelector('.swiper-slide__block')) {
							if(bt === null || seen < items) reliable = false;
							if(bt !== null) return {l: bl0, r: br0, t: Math.min(vb.t, bt), b: bb};
						}
						return {l: vb.l, r: vr, t: vb.t, b: vb.b};
					}
					var own = lay(block);
					// An effect (zoom, slide) is running: the frame of buttons, an image or an icon is not its content. Measure the
					// visible content relative to the frame and take the layout position of the frame (without the effect).
					if(own && !block.querySelector('.swiper-slide__block')) {
						var fr = block.getBoundingClientRect();
						var sx = block.offsetWidth ? fr.width / block.offsetWidth : 1, sy = block.offsetHeight ? fr.height / block.offsetHeight : 1;
						var cl2 = Infinity, ct2 = Infinity, cr2 = -Infinity, cb2 = -Infinity;
						block.querySelectorAll('.swiper-slide__button, .swiper-slide__image, .swiper-slide__icon-el').forEach(function(c) {
							var q = c.getBoundingClientRect();
							if(!q.width || !q.height || !sx || !sy) return;
							cl2 = Math.min(cl2, (q.left - fr.left) / sx); cr2 = Math.max(cr2, (q.right - fr.left) / sx);
							ct2 = Math.min(ct2, (q.top - fr.top) / sy); cb2 = Math.max(cb2, (q.bottom - fr.top) / sy);
						});
						if(cl2 !== Infinity) return {l: own.l + cl2, r: own.l + cr2, t: own.t + ct2, b: own.t + cb2};
					}
					if(!own) {
						var r = block.getBoundingClientRect(), right = r.right;
						block.querySelectorAll('.swiper-slide__button').forEach(function(c) {
							var cr = c.getBoundingClientRect();
							if(cr.width > 0 && cr.right > right) right = cr.right;
						});
						return {l: r.left - s.left, r: right - s.left, t: r.top - s.top, b: r.bottom - s.top};
					}
					// A button label does not wrap, so the content can be wider than the box: measure what is really visible
					var right2 = own.r;
					block.querySelectorAll('.swiper-slide__button').forEach(function(c) {
						var cl = lay(c);
						if(cl && c.offsetWidth > 0 && cl.r > right2) right2 = cl.r;
					});
					return {l: own.l, r: right2, t: own.t, b: own.b};
				};
				// Full width button (small screens): its frame is exactly the free area between the arrows. The saved frame is a
				// percentage of the slide width of the admin preview; the arrows do not scale in the same proportion, so the
				// frame is measured here and the button fills it, like in the preview.
				if(block.querySelector('.swiper-slide__buttons--full-m') && window.matchMedia && window.matchMedia('(max-width: 767px)').matches && (prev || next)) {
					var fl = prev ? local(prev).r + GAP : GAP * 2, fr = next ? local(next).l - GAP : box.width - GAP * 2;
					if(fr - fl > 40) {
						block.style.left = fl + 'px';
						block.style.width = (fr - fl) + 'px';
						b = block.getBoundingClientRect();
					}
				}
				var bl = extent();
				var dx = 0, dy = 0;
				var overlapsY = function(c) { return bl.t < c.b && bl.b > c.t; };
				// Arrows: the block keeps to the space between them
				var zoneL = 0, zoneR = box.width;
				var p = prev && local(prev), n = next && local(next);
				// The strips of the arrows stay free over the whole height of the slide
				if(p) zoneL = p.r + GAP;
				if(n) zoneR = n.l - GAP;
				if(zoneL > 0 || zoneR < box.width) {
					var w = bl.r - bl.l;
					if(w > zoneR - zoneL) {
						block.style.maxWidth = Math.max(40, zoneR - zoneL) + 'px';
						block.classList.add('sw-wrap'); // labels may wrap now
						bl = extent();
						w = Math.min(bl.r - bl.l, Math.max(40, zoneR - zoneL));
					}
					if(bl.l < zoneL) dx = zoneL - bl.l;
					else if(bl.l + w > zoneR) dx = zoneR - w - bl.l;
				}
				// Pagination: the block ends above it. A pagination at the bottom keeps the whole width free (like the hatched
				// area in the editor, and like the strip of the strip designs); a bar at the top only where the block is level with it
				var g = pag && local(pag);
				var gWide = !!g && (g.t + g.b) / 2 > box.height / 2;
				if(g && (gWide || (bl.l + dx < g.r && bl.r + dx > g.l)) && bl.b > g.t - GAP && (gWide || bl.t < g.b)) {
					dy = -(bl.b - (g.t - GAP));
					if(bl.t + dy < 0) dy = -bl.t; // never above the slide
				} else if(gWide && window.matchMedia && window.matchMedia('(max-width: 767px)').matches && bl.t > box.height * 0.4) {
					// Small screens: the editor places an element of the bottom row right on the edge of the blocked pagination area, but
					// the arrows and the pagination do not grow with the slide width like the elements do, so the area is thinner here
					// and a small gap would remain. An element that ends just above the area is moved down onto it.
					var gap = (g.t - GAP) - bl.b;
					if(gap > 0 && gap <= box.height * 0.08) dy = gap;
				}
				// Not measurable right now (hover or appear effect on the content): keep the shift that was measured before
				if(!reliable && prevTranslate) { block.style.translate = prevTranslate; return; }
				// "translate" is a property of its own: the transform of an appear / disappear effect (zoom, slide) does not override it
				if(dx || dy) block.style.translate = Math.round(dx) + 'px ' + Math.round(dy) + 'px';
			});
		};
		var timer = null;
		var schedule = function() {
			if(timer) return;
			timer = setTimeout(function() { timer = null; run(); }, 50);
		};
		if(window.ResizeObserver) {
			var ro = new ResizeObserver(schedule);
			ro.observe(el);
			el.querySelectorAll('.swiper-slide__content--free').forEach(function(b) { ro.observe(b); });
		} else {
			window.addEventListener('resize', schedule);
		}
		window.addEventListener('load', schedule);
		if(document.fonts && document.fonts.ready) document.fonts.ready.then(schedule);
		// The hover effect of an arrow or of the pagination never moves anything: its transitions are ignored
		el.addEventListener('animationend', function(e) {
			if(e.target && e.target.closest && e.target.closest('.swiper-button-prev, .swiper-button-next, .swiper-pagination')) return;
			schedule();
		});
		el.addEventListener('transitionend', function(e) {
			if(e.target && e.target.closest && e.target.closest('.swiper-button-prev, .swiper-button-next, .swiper-pagination')) return;
			schedule();
		});
		schedule();
	}

	/**
	 * Diagnostics: open the page with ?swiper-debug=1 to see the position of every text block and button
	 * (left / right edge in px of the slider) in a small box. Nothing happens without the parameter.
	 */
	function debugOverlay() {
		if(!/[?&]swiper-debug=1/.test(location.search)) return;
		var run = function() {
			var lines = [];
			document.querySelectorAll('.swiper-slider').forEach(function(root) {
				var sb = root.getBoundingClientRect();
				lines.push('slider ' + Math.round(sb.width) + 'x' + Math.round(sb.height) + ' scale ' + (root.style.getPropertyValue('--sw-w-scale') || '1'));
				var n = 0;
				root.querySelectorAll('.swiper-slide:not(.swiper-slide-duplicate)').forEach(function(slide) {
					n++;
					var rb = slide.getBoundingClientRect();
					lines.push('--- slide ' + n + (slide.classList.contains('swiper-slide-active') ? ' (active)' : '') + ' vars: ' + (slide.getAttribute('style') || '-'));
					slide.querySelectorAll('.swiper-slide__content--free').forEach(function(w) {
						var items = [['wrapper', w]];
						var blk = w.querySelector('.swiper-slide__block'), btns = w.querySelector('.swiper-slide__buttons'), a = w.querySelector('.swiper-slide__button');
						if(blk) items.push(['block', blk]);
						if(btns) items.push(['buttons', btns]);
						if(a) items.push(['button', a]);
						lines.push('style: ' + (w.getAttribute('style') || '-'));
						items.forEach(function(it) {
							var r = it[1].getBoundingClientRect();
							var cs = getComputedStyle(it[1]);
							lines.push(it[0] + ' L' + (r.left - rb.left).toFixed(1) + ' R' + (r.right - rb.left).toFixed(1) + ' W' + r.width.toFixed(1) +
								' T' + (r.top - rb.top).toFixed(1) + ' H' + r.height.toFixed(1) + (it[1].style.translate ? ' tr ' + it[1].style.translate : '') +
								' zoom ' + (cs.zoom || '-') + ' ml ' + cs.marginLeft + ' pad ' + cs.paddingLeft + '/' + cs.paddingRight + ' fs ' + cs.fontSize +
								' | ' + it[1].className.replace(/swiper-slide__/g, ''));
						});
					});
				});
			});
			var box = document.getElementById('swiper-debug-box');
			if(!box) {
				box = document.createElement('pre');
				box.id = 'swiper-debug-box';
				box.style.cssText = 'position:fixed;left:8px;top:8px;z-index:99999;margin:0;padding:8px;background:rgba(0,0,0,.85);color:#9f9;font:11px/1.4 monospace;white-space:pre-wrap;max-width:95vw';
				document.body.appendChild(box);
			}
			box.textContent = lines.join('\n');
		};
		window.addEventListener('load', function() { setTimeout(run, 800); setTimeout(run, 2500); });
		window.addEventListener('resize', function() { setTimeout(run, 300); });
		// Live: which elements lie under the mouse (top first), to find what covers a button
		var hit = document.createElement('pre');
		hit.style.cssText = 'position:fixed;right:8px;bottom:8px;z-index:99999;margin:0;padding:8px;background:rgba(0,0,0,.85);color:#ff9;font:11px/1.4 monospace;white-space:pre-wrap;max-width:60vw;pointer-events:none';
		hit.textContent = 'Move the mouse over the button';
		document.addEventListener('DOMContentLoaded', function() { document.body.appendChild(hit); });
		if(document.body) document.body.appendChild(hit);
		document.addEventListener('mousemove', function(e) {
			var out = ['mouse ' + e.clientX + ',' + e.clientY];
			document.elementsFromPoint(e.clientX, e.clientY).slice(0, 6).forEach(function(n) {
				var r = n.getBoundingClientRect(), cs = getComputedStyle(n);
				out.push(n.tagName.toLowerCase() + '.' + String(n.className && n.className.baseVal !== undefined ? n.className.baseVal : n.className).replace(/swiper-slide__/g, '').replace(/\s+/g, '.') +
					' L' + Math.round(r.left) + ' R' + Math.round(r.right) + ' T' + Math.round(r.top) + ' B' + Math.round(r.bottom) + ' cursor:' + cs.cursor + ' pe:' + cs.pointerEvents + (n.matches(':hover') ? ' HOVER' : ''));
			});
			hit.textContent = out.join('\n');
		}, true);
	}
	debugOverlay();

	// Own alt text of a separate mobile image: the <picture> has one alt only, so it is swapped on small screens
	function mobileAlts() {
		if(!window.matchMedia) return;
		document.querySelectorAll('img[data-alt-mobile]').forEach(function(img) {
			if(img.hasAttribute('data-alt-ready')) return;
			img.setAttribute('data-alt-ready', '1');
			var normal = img.getAttribute('alt') || '';
			var mq = window.matchMedia('(max-width: ' + (parseInt(img.getAttribute('data-alt-bp'), 10) || 767) + 'px)');
			var apply = function() { img.setAttribute('alt', mq.matches ? img.getAttribute('data-alt-mobile') : normal); };
			apply();
			if(mq.addEventListener) mq.addEventListener('change', apply);
			else if(mq.addListener) mq.addListener(apply);
		});
	}

	function initAll() {
		mobileAlts();
		if(typeof Swiper === 'undefined') return;
		document.querySelectorAll('.swiper[data-swiper-config]').forEach(init);
	}

	if(document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initAll);
	} else {
		initAll();
	}

	// Allow manual (re)initialization, e.g. after injecting markup via AJAX
	(window.SwiperSliderModule = window.SwiperSliderModule || {}).init = initAll;
})();
