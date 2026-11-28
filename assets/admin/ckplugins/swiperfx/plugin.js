/**
 * CKEditor 4 plugin "swiperfx": an extra dropdown "Effects" (shadows, outlines, glow).
 *
 * Effects are <span class="swiper-fx-NAME"> elements, independent from the "Styles" dropdown, so they combine with
 * upper case, small caps, letter spacing, font, size and color. Only one effect applies to a text at a time.
 * The entries come from the editor setting config.swiperFx = { label, title, none, items: [ { name, label, css } ] }.
 */
(function() {
	'use strict';

	CKEDITOR.plugins.add('swiperfx', {
		requires: 'richcombo',

		init: function(editor) {
			/*
			 * Enter once = line break (<br>), Enter twice in a row = new paragraph (<p>). Shift+Enter is not touched.
			 * A plain Enter directly after a <br> removes that <br> and runs the normal Enter (new paragraph); otherwise
			 * the Shift+Enter command inserts the <br>.
			 */
			editor.on('key', function(evt) {
				if(evt.data.keyCode !== 13 || editor.config.enterMode !== CKEDITOR.ENTER_P) return; // plain Enter only
				var sel = editor.getSelection(), range = sel && sel.getRanges()[0];
				if(!range || !range.collapsed) return;
				var path = editor.elementPath(), block = path && path.block;
				if(!block || ['p', 'div'].indexOf(block.getName()) === -1) return; // lists, headings, code keep their behaviour
				var c = range.startContainer, off = range.startOffset, prev = null;
				if(c.type === CKEDITOR.NODE_ELEMENT) prev = off > 0 ? c.getChild(off - 1) : null;
				else if(c.type === CKEDITOR.NODE_TEXT && off === 0) prev = c.getPrevious();
				var isBr = function(n) { return n && n.type === CKEDITOR.NODE_ELEMENT && n.getName() === 'br' && !n.hasAttribute('data-cke-bogus'); };
				if(isBr(prev)) {
					editor.fire('saveSnapshot');
					prev.remove();
					if(c.type === CKEDITOR.NODE_ELEMENT && off > 0) range.setStart(c, off - 1);
					range.collapse(true);
					sel.selectRanges([range]);
					return; // the normal Enter follows: new paragraph
				}
				editor.execCommand('shiftEnter');
				evt.cancel();
			}, null, null, 0);

			/*
			 * The editing area grows with the text up to a maximum height (the CKEditor build of ProcessWire has no autogrow plugin).
			 * Settings: config.swiperGrowMin / config.swiperGrowMax (px of the editing area), default 90 / 360.
			 */
			var growMin = parseInt(editor.config.swiperGrowMin, 10) || 90, growMax = parseInt(editor.config.swiperGrowMax, 10) || 360;
			var growLast = 0, growTimer = null;
			var grow = function() {
				if(editor.mode !== 'wysiwyg' || !editor.document || !editor.container || !editor.container.$.offsetParent) return;
				var body = editor.document.getBody() && editor.document.getBody().$;
				if(!body || !body.lastElementChild) return;
				var win = editor.document.getWindow().$, cs = win.getComputedStyle(body);
				var last = body.lastElementChild.getBoundingClientRect();
				// Bottom of the last element plus the bottom spacing of the body (measured independent of the current frame height)
				var h = Math.ceil(last.bottom + (win.pageYOffset || 0) + (parseFloat(cs.paddingBottom) || 0) + (parseFloat(cs.marginBottom) || 0) + (parseFloat(cs.borderBottomWidth) || 0));
				h = Math.max(growMin, Math.min(growMax, h));
				if(Math.abs(h - growLast) < 3) return;
				growLast = h;
				editor.resize(null, h, true);
			};
			var growSoon = function() {
				if(growTimer) window.clearTimeout(growTimer);
				growTimer = window.setTimeout(grow, 40);
			};
			['instanceReady', 'contentDom', 'dataReady', 'change', 'mode', 'key', 'afterCommandExec', 'focus', 'selectionChange'].forEach(function(n) { editor.on(n, growSoon); });
			// Editors that were hidden (closed panel) or whose fonts arrive later: check now and then
			var growIv = window.setInterval(function() {
				if(!editor.container || !editor.container.$ || !document.body.contains(editor.container.$)) { window.clearInterval(growIv); return; }
				grow();
			}, 700);

			/*
			 * Buttons "Letter spacing" and "Line height": a small panel with a slider (middle = normal, left smaller, right bigger).
			 * Letter spacing acts on the selected text: <span style="--sw-ls:0.08"> (em: the CSS multiplies it with the font size of every
			 * nested element, so a larger size inside the span gets the spacing of its own size).
			 * Line height acts on the paragraphs of the selection: <p style="--sw-lh:1.4"> (a number without unit).
			 * The slider acts on the selection at the moment of opening (it is locked while the slider has the focus).
			 */
			var panelsOpen = [];
			/**
			 * Place a floating panel below its button; when it does not fit in the window, above the button or at the edge of the window
			 * (with its own scroll bar when the window is lower than the panel), so that it is never cut off
			 */
			var placePanel = function(panel, btnEl, width) {
				var r = btnEl ? btnEl.getBoundingClientRect() : { left: 20, top: 20, bottom: 60 };
				var vh = window.innerHeight, margin = 8;
				panel.style.maxHeight = (vh - 2 * margin) + 'px';
				panel.style.overflowY = 'auto';
				panel.style.left = Math.max(margin, Math.min(window.innerWidth - width - margin, r.left)) + 'px';
				panel.style.top = (r.bottom + 4) + 'px';
				var h = panel.offsetHeight;
				if(r.bottom + 4 + h > vh - margin) {
					if(r.top - 4 - h >= margin) panel.style.top = (r.top - 4 - h) + 'px'; // above the button
					else panel.style.top = Math.max(margin, vh - h - margin) + 'px'; // at the lower edge of the window
				}
			};
			var closeAllPanels = function(except) { panelsOpen.slice().forEach(function(c) { if(c !== except) c(); }); };

			var iconStyle = document.getElementById('swiper-slider-icons');
			if(!iconStyle) {
				iconStyle = document.createElement('style');
				iconStyle.id = 'swiper-slider-icons';
				document.head.appendChild(iconStyle);
			}
			// Icons of the buttons as style rules (a data URI as "icon" of a button would get the path of the plugin in front of it)
			var addIcon = function(buttonName, svg) {
				var rule = '.cke_button__' + buttonName.toLowerCase() + '_icon{background:url("data:image/svg+xml;utf8,' + encodeURIComponent(svg) + '") center/16px 16px no-repeat !important;}';
				if(iconStyle.textContent.indexOf('cke_button__' + buttonName.toLowerCase() + '_icon') === -1) iconStyle.textContent += rule;
			};
			var SVG_HEAD = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16">';
			var TXT = 'font-family="Arial" font-weight="700" fill="#444"';

			/**
			 * def: { name, command, label, title, cssVar, min, max, step, unit, digits, current(): number|null, setValue(number|null), icon }
			 * current() returns the value at the selection (null = normal), base() the value that "normal" has (center of the slider)
			 */
			var sliderButton = function(def) {
				var panel = null, range = null, out = null, open = false;
				var show = function(v) {
					if(!range) return;
					var base = def.base();
					range.value = v === null ? '0' : String(Math.max(-def.span, Math.min(def.span, v - base)));
					out.textContent = v === null ? (def.normal || 'Auto') : v.toFixed(def.digits) + def.unit;
					out.style.opacity = v === null ? '.6' : '1';
				};
				var apply = function(v, snapshot) {
					if(snapshot) editor.fire('saveSnapshot');
					def.setValue(v);
					show(v);
					if(snapshot) editor.fire('saveSnapshot');
				};
				var onOutside = function(e) {
					if(panel && panel.contains(e.target)) return;
					var btn = editor.ui.get(def.name), btnEl = btn && document.getElementById(btn._.id);
					if(btnEl && btnEl.contains(e.target)) return; // the button toggles
					close();
				};
				var close = function() {
					if(!open) return;
					open = false;
					if(panel) panel.style.display = 'none';
					var sel = editor.getSelection();
					if(sel && sel.isLocked) sel.unlock(true);
					document.removeEventListener('mousedown', onOutside, true);
					panelsOpen.splice(panelsOpen.indexOf(close), 1);
				};
				var build = function() {
					panel = document.createElement('div');
					panel.className = 'SwiperLsPanel';
					panel.style.cssText = 'position:fixed;z-index:100000;box-sizing:border-box;width:230px;padding:10px 12px 12px;background:#fff;color:#222;border:1px solid #c9ced6;border-radius:8px;box-shadow:0 6px 20px rgba(0,0,0,.2);font:600 13px/1.25 system-ui,sans-serif;display:none';
					var head = document.createElement('div');
					head.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px';
					var lab = document.createElement('span');
					lab.textContent = def.label;
					out = document.createElement('output');
					out.style.cssText = 'padding:1px 9px;border-radius:999px;background:rgba(42,110,187,.12);color:#1d5ea8;font-variant-numeric:tabular-nums;white-space:nowrap';
					head.appendChild(lab); head.appendChild(out);
					range = document.createElement('input');
					range.type = 'range';
					range.min = String(-def.span); range.max = String(def.span); range.step = String(def.step); range.value = '0';
					range.style.cssText = 'display:block;width:100%;margin:0;accent-color:#2a6ebb';
					panel.appendChild(head); panel.appendChild(range);
					var first = true;
					range.addEventListener('input', function() {
						var d = Math.round(parseFloat(range.value) / def.step) * def.step;
						var v = Math.abs(d) < def.step / 2 ? null : Math.max(def.min, Math.min(def.max, Math.round((def.base() + d) * 1000) / 1000));
						apply(v, first); // one undo step for a whole drag
						first = false;
					});
					range.addEventListener('change', function() { editor.fire('saveSnapshot'); first = true; });
					range.addEventListener('dblclick', function() { apply(null, true); first = true; });
					panel.addEventListener('keydown', function(e) { if(e.keyCode === 27) { close(); editor.focus(); } });
					document.body.appendChild(panel);
				};
				editor.addCommand(def.command, {
					modes: { wysiwyg: 1 },
					editorFocus: false,
					exec: function() {
						if(open) { close(); return; }
						closeAllPanels(close);
						if(!panel) build();
						var sel = editor.getSelection();
						if(sel && !sel.isLocked) sel.lock();
						var btn = editor.ui.get(def.name), btnEl = btn && document.getElementById(btn._.id);
						var r = btnEl ? btnEl.getBoundingClientRect() : { left: 20, bottom: 60 };
						panel.style.display = 'block';
						placePanel(panel, btnEl, 232);
						show(def.current());
						open = true;
						panelsOpen.push(close);
						document.addEventListener('mousedown', onOutside, true);
					}
				});
				editor.on('mode', close);
				editor.on('destroy', function() { close(); if(panel && panel.parentNode) panel.parentNode.removeChild(panel); });
				addIcon(def.name, def.icon);
				editor.ui.addButton(def.name, { label: def.title, command: def.command, toolbar: def.toolbar });
			};

			var lsCfg = editor.config.swiperLs || {};
			var lhCfg = editor.config.swiperLh || {};
			var varRe = function(name) { return new RegExp('(?:^|;)\\s*' + name + '\\s*:\\s*(-?[0-9.]+)'); };
			var readVar = function(el, re) { var m = re.exec(el.getAttribute('style') || ''); return m ? parseFloat(m[1]) : null; };

			// Letter spacing: the innermost span with --sw-ls at the selection
			var lsRe = varRe('--sw-ls');
			var lsCurrent = function() {
				var sel = editor.getSelection(), el = sel && (sel.getSelectedElement() || sel.getStartElement());
				while(el && el.type === CKEDITOR.NODE_ELEMENT && el.getName() !== 'body') {
					if(el.getName() === 'span' && readVar(el, lsRe) !== null) return { el: el, value: readVar(el, lsRe) };
					el = el.getParent();
				}
				return null;
			};
			var lsStyle = function(v) { return new CKEDITOR.style({ element: 'span', styles: { '--sw-ls': String(v) } }); };
			sliderButton({
				name: 'SwiperLs', command: 'swiperLs', toolbar: 'styles,45',
				label: lsCfg.label || 'Letter spacing', title: lsCfg.title || lsCfg.label || 'Letter spacing', normal: lsCfg.normal,
				min: -0.3, max: 0.3, span: 0.3, step: 0.01, unit: 'em', digits: 2,
				icon: SVG_HEAD + '<text x="1.5" y="9" ' + TXT + ' font-size="9">A</text><text x="8.5" y="9" ' + TXT + ' font-size="9">A</text><path d="M2 12.5h12M2 12.5l2-1.6M2 12.5l2 1.6M14 12.5l-2-1.6M14 12.5l-2 1.6" stroke="#2a6ebb" stroke-width="1.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>',
				base: function() { return 0; },
				current: function() { var c = lsCurrent(); return c ? c.value : null; },
				setValue: function(v) {
					var cur = lsCurrent();
					if(cur) editor.removeStyle(lsStyle(cur.value));
					if(v !== null) editor.applyStyle(lsStyle(v));
				}
			});

			// Line height: the paragraphs of the selection (--sw-lh on p / li / div)
			var lhRe = varRe('--sw-lh');
			var lhBlocks = function() {
				var out = [], sel = editor.getSelection(), ranges = sel ? sel.getRanges() : [];
				ranges.forEach(function(range) {
					var it = range.createIterator(), block;
					it.enforceRealBlocks = true;
					while((block = it.getNextParagraph())) {
						if(block && block.type === CKEDITOR.NODE_ELEMENT && out.indexOf(block) === -1) out.push(block);
					}
				});
				return out;
			};
			var lhNatural = null;
			sliderButton({
				name: 'SwiperLh', command: 'swiperLh', toolbar: 'styles,46',
				label: lhCfg.label || 'Line height', title: lhCfg.title || lhCfg.label || 'Line height', normal: lhCfg.normal,
				min: 0.6, max: 3, span: 0.8, step: 0.05, unit: '', digits: 2,
				icon: SVG_HEAD + '<text x="1" y="7" ' + TXT + ' font-size="8">A</text><text x="1" y="15" ' + TXT + ' font-size="8">A</text><path d="M11 2v12M11 2l-2 2M11 2l2 2M11 14l-2-2M11 14l2-2" stroke="#2a6ebb" stroke-width="1.2" fill="none" stroke-linecap="round" stroke-linejoin="round"/></svg>',
				// "Normal" = the line height the first paragraph has without a value of its own (measured with the value removed for a moment)
				base: function() {
					var blocks = lhBlocks(), el = blocks[0];
					if(!el) return lhNatural === null ? 1.3 : lhNatural;
					var saved = el.getAttribute('style');
					if(saved !== null) el.removeAttribute('style');
					var cs = editor.document.getWindow().$.getComputedStyle(el.$);
					var lh = parseFloat(cs.lineHeight), fs = parseFloat(cs.fontSize);
					if(saved !== null) el.setAttribute('style', saved);
					lhNatural = lh > 0 && fs > 0 ? Math.round(lh / fs * 100) / 100 : (lhNatural === null ? 1.3 : lhNatural);
					return lhNatural;
				},
				current: function() { var b = lhBlocks()[0]; return b ? readVar(b, lhRe) : null; },
				setValue: function(v) {
					lhBlocks().forEach(function(b) {
						if(v === null) b.removeAttribute('style'); else b.setAttribute('style', '--sw-lh:' + v);
					});
					editor.fire('change');
				}
			});

			/*
			 * Button "Text shadow": preset + fine adjustment (offset, blur, opacity, color) for the selected text, written as
			 * custom properties on a span (--sw-ts, --sw-ts-x/-y/-b/-a/-c); slider.css turns them into a text-shadow.
			 */
			var tsCfg = editor.config.swiperTs || {};
			var TS_DEF = { soft: [0, 2, 6, 45], hard: [2, 2, 0, 80], glow: [0, 0, 12, 80], outline: [1, 0, 0, 100], lift: [0, -1, 0, 60] };
			var TS_KEYS = ['--sw-ts', '--sw-ts-x', '--sw-ts-y', '--sw-ts-b', '--sw-ts-a', '--sw-ts-c'];
			var tsReadProps = function(el) {
				var out = {}, st = el.getAttribute('style') || '';
				TS_KEYS.forEach(function(k) {
					var m = new RegExp('(?:^|;)\\s*' + k + '\\s*:\\s*([^;]+)').exec(st);
					if(m) out[k] = m[1].trim();
				});
				return out;
			};
			var tsCurrent = function() {
				var sel = editor.getSelection(), el = sel && (sel.getSelectedElement() || sel.getStartElement());
				while(el && el.type === CKEDITOR.NODE_ELEMENT && el.getName() !== 'body') {
					if(el.getName() === 'span' && /(?:^|;)\s*--sw-ts\s*:/.test(el.getAttribute('style') || '')) return { el: el, props: tsReadProps(el) };
					el = el.getParent();
				}
				return null;
			};
			var tsState = null; // {p, x, y, b, a, c} while the panel is open; null = no shadow
			var tsFromEl = function() {
				var c = tsCurrent();
				if(!c) return null;
				var p = c.props, d = TS_DEF[p['--sw-ts']] || TS_DEF.soft, num = function(k, i) { var v = parseFloat(p[k]); return isNaN(v) ? d[i] : v; };
				return { p: p['--sw-ts'], x: num('--sw-ts-x', 0), y: num('--sw-ts-y', 1), b: num('--sw-ts-b', 2), a: num('--sw-ts-a', 3), c: p['--sw-ts-c'] || '' };
			};
			var tsApply = function(st, snapshot) {
				if(snapshot) editor.fire('saveSnapshot');
				var cur = tsCurrent();
				if(cur) editor.removeStyle(new CKEDITOR.style({ element: 'span', styles: cur.props }));
				if(st) {
					var styles = { '--sw-ts': st.p, '--sw-ts-x': st.x + 'px', '--sw-ts-y': st.y + 'px', '--sw-ts-b': st.b + 'px', '--sw-ts-a': String(st.a) };
					if(st.c) styles['--sw-ts-c'] = st.c;
					editor.applyStyle(new CKEDITOR.style({ element: 'span', styles: styles }));
				}
				if(snapshot) editor.fire('saveSnapshot');
			};
			var tsPanel = null, tsOpen = false, tsUi = null;
			var tsClose = function() {
				if(!tsOpen) return;
				tsOpen = false;
				if(tsPanel) tsPanel.style.display = 'none';
				var sel = editor.getSelection();
				if(sel && sel.isLocked) sel.unlock(true);
				document.removeEventListener('mousedown', tsOutside, true);
				panelsOpen.splice(panelsOpen.indexOf(tsClose), 1);
			};
			var tsOutside = function(e) {
				if(tsPanel && tsPanel.contains(e.target)) return;
				var btn = editor.ui.get('SwiperTs'), btnEl = btn && document.getElementById(btn._.id);
				if(btnEl && btnEl.contains(e.target)) return;
				tsClose();
			};
			var tsSync = function() {
				if(!tsUi) return;
				var st = tsState;
				tsUi.presets.forEach(function(b) { b.style.outline = st && st.p === b.__p ? '2px solid #2a6ebb' : 'none'; });
				tsUi.none.style.outline = st ? 'none' : '2px solid #2a6ebb';
				// Without a shadow there is nothing to adjust: the sliders and the color are hidden
				if(tsUi.colorLabel) tsUi.colorLabel.style.display = st ? '' : 'none';
				if(tsUi.colorBox) tsUi.colorBox.style.display = st ? 'flex' : 'none';
				tsUi.rows.forEach(function(r) {
					r.wrap.style.display = st ? 'block' : 'none';
					r.range.disabled = !st;
					r.wrap.style.opacity = st ? '1' : '.45';
					if(st) { r.range.value = st[r.key]; r.out.textContent = st[r.key] + r.unit; } else r.out.textContent = '';
				});
				tsUi.swatches.forEach(function(sw) { sw.style.boxShadow = st && st.c && sw.__c.toLowerCase() === st.c.toLowerCase() ? '0 0 0 2px #fff,0 0 0 4px #2a6ebb' : 'none'; });
				tsUi.auto.style.boxShadow = st && !st.c ? '0 0 0 2px #fff,0 0 0 4px #2a6ebb' : 'none';
				if(st && st.c && /^#[0-9a-f]{6}$/i.test(st.c)) tsUi.custom.value = st.c;
			};
			var tsFirst = true;
			var tsSet = function(st) { tsState = st; tsApply(st, tsFirst); tsFirst = false; tsSync(); };
			var tsBuild = function() {
				tsPanel = document.createElement('div');
				tsPanel.className = 'SwiperLsPanel';
				tsPanel.style.cssText = 'position:fixed;z-index:100000;box-sizing:border-box;width:250px;padding:12px;background:#fff;color:#222;border:1px solid #c9ced6;border-radius:8px;box-shadow:0 6px 20px rgba(0,0,0,.2);font:600 13px/1.25 system-ui,sans-serif;display:none';
				tsPanel.addEventListener('keydown', function(e) { if(e.keyCode === 27) { tsClose(); editor.focus(); } });
				var mk = function(tag, css, txt) { var e = document.createElement(tag); if(css) e.style.cssText = css; if(txt) e.textContent = txt; return e; };
				var BTN = 'padding:3px 9px;border:1px solid #c9ced6;border-radius:999px;background:#f4f6f9;color:#222;font:600 12px system-ui,sans-serif;cursor:pointer';
				tsUi = { presets: [], rows: [], swatches: [] };
				tsPanel.appendChild(mk('div', 'margin-bottom:8px', tsCfg.title || 'Text shadow'));
				var pr = mk('div', 'display:flex;flex-wrap:wrap;gap:5px;margin-bottom:10px');
				tsUi.none = mk('button', BTN, tsCfg.none || 'None');
				tsUi.none.type = 'button';
				tsUi.none.addEventListener('click', function() { tsSet(null); });
				pr.appendChild(tsUi.none);
				var pn = tsCfg.presets || { soft: 'Soft', hard: 'Hard', glow: 'Glow', outline: 'Outline', lift: 'Light edge' };
				Object.keys(TS_DEF).forEach(function(k) {
					var b = mk('button', BTN, pn[k] || k);
					b.type = 'button'; b.__p = k;
					b.addEventListener('click', function() {
						var d = TS_DEF[k];
						tsSet({ p: k, x: d[0], y: d[1], b: d[2], a: d[3], c: tsState ? tsState.c : '' });
					});
					tsUi.presets.push(b); pr.appendChild(b);
				});
				tsPanel.appendChild(pr);
				[['x', tsCfg.x || 'Horizontal offset', -20, 20, 'px'], ['y', tsCfg.y || 'Vertical offset', -20, 20, 'px'], ['b', tsCfg.blur || 'Blur', 0, 40, 'px'], ['a', tsCfg.opacity || 'Shadow opacity', 0, 100, '%']].forEach(function(r) {
					var wrap = mk('label', 'display:block;margin-bottom:8px');
					var head = mk('div', 'display:flex;justify-content:space-between;gap:8px;font-weight:600');
					var out = mk('output', 'font-variant-numeric:tabular-nums;color:#1d5ea8');
					head.appendChild(mk('span', '', r[1])); head.appendChild(out);
					var range = mk('input', 'display:block;width:100%;margin:2px 0 0;accent-color:#2a6ebb');
					range.type = 'range'; range.min = r[2]; range.max = r[3]; range.step = r[4] === '%' ? 5 : 1;
					range.addEventListener('input', function() {
						if(!tsState) return;
						var n = {}; for(var k in tsState) n[k] = tsState[k];
						n[r[0]] = parseFloat(range.value);
						tsSet(n);
					});
					range.addEventListener('change', function() { editor.fire('saveSnapshot'); tsFirst = true; });
					wrap.appendChild(head); wrap.appendChild(range);
					tsPanel.appendChild(wrap);
					tsUi.rows.push({ key: r[0], unit: r[4], range: range, out: out, wrap: wrap });
				});
				tsUi.colorLabel = mk('div', 'margin:4px 0 6px', tsCfg.color || 'Shadow color');
				tsPanel.appendChild(tsUi.colorLabel);
				var sw = mk('div', 'display:flex;flex-wrap:wrap;gap:6px;align-items:center');
				tsUi.colorBox = sw;
				var setColor = function(hex) {
					if(!tsState) tsState = { p: 'soft', x: 0, y: 2, b: 6, a: 45, c: '' };
					var n = {}; for(var k in tsState) n[k] = tsState[k];
					n.c = hex;
					tsSet(n);
				};
				tsUi.auto = mk('button', 'width:20px;height:20px;border-radius:50%;border:1px solid #c9ced6;padding:0;cursor:pointer;background:linear-gradient(135deg,#000 50%,#fff 50%)');
				tsUi.auto.type = 'button'; tsUi.auto.title = 'Auto';
				tsUi.auto.addEventListener('click', function() { setColor(''); });
				sw.appendChild(tsUi.auto);
				(tsCfg.palette || []).forEach(function(pc) {
					var b = mk('button', 'width:20px;height:20px;border-radius:50%;border:1px solid rgba(0,0,0,.25);padding:0;cursor:pointer;background:' + pc[1]);
					b.type = 'button'; b.title = pc[0]; b.__c = pc[1];
					b.addEventListener('click', function() { setColor(pc[1]); });
					tsUi.swatches.push(b); sw.appendChild(b);
				});
				tsUi.custom = mk('input', 'width:26px;height:22px;padding:0;border:1px solid #c9ced6;border-radius:4px;background:none;cursor:pointer');
				tsUi.custom.type = 'color'; tsUi.custom.title = tsCfg.custom || 'Custom...';
				tsUi.custom.addEventListener('input', function() { setColor(tsUi.custom.value); });
				tsUi.custom.addEventListener('change', function() { editor.fire('saveSnapshot'); tsFirst = true; });
				sw.appendChild(tsUi.custom);
				tsPanel.appendChild(sw);
				document.body.appendChild(tsPanel);
			};
			editor.addCommand('swiperTs', {
				modes: { wysiwyg: 1 },
				editorFocus: false,
				exec: function() {
					if(tsOpen) { tsClose(); return; }
					closeAllPanels(tsClose);
					if(!tsPanel) tsBuild();
					var sel = editor.getSelection();
					if(sel && !sel.isLocked) sel.lock();
					var btn = editor.ui.get('SwiperTs'), btnEl = btn && document.getElementById(btn._.id);
					tsPanel.style.display = 'block';
					placePanel(tsPanel, btnEl, 252);
					tsState = tsFromEl();
					tsFirst = true;
					tsSync();
					tsOpen = true;
					panelsOpen.push(tsClose);
					document.addEventListener('mousedown', tsOutside, true);
				}
			});
			editor.on('mode', tsClose);
			editor.on('destroy', function() { tsClose(); if(tsPanel && tsPanel.parentNode) tsPanel.parentNode.removeChild(tsPanel); });
			addIcon('SwiperTs', SVG_HEAD + '<text x="2.5" y="12" font-family="Arial" font-weight="700" font-size="12" fill="#bcc6d4">A</text><text x="1.5" y="11" font-family="Arial" font-weight="700" font-size="12" fill="#2a6ebb">A</text></svg>');
			editor.ui.addButton('SwiperTs', { label: tsCfg.title || 'Text shadow', command: 'swiperTs', toolbar: 'styles,47' });

			/*
			 * Button "Box background": the background color of the whole text block (the editing window here and the box in the slider).
			 * It uses the controls of the settings of this block (palette, custom color), so the settings and the button always agree.
			 */
			var boxCfg = editor.config.swiperBox || {};
			// The preview object of the slide (SwiperPreview.js) and the name of this block; the background is read/written through it
			var boxTarget = function() {
				var ta = editor.element && editor.element.$, m = ta && /^swiper_(blk\d+)/.exec(ta.name || '');
				var card = ta && ta.closest ? ta.closest('.SwiperSlideFields') : null;
				return m && card && card.__swPreview ? { pv: card.__swPreview, name: m[1] } : null;
			};
			var palette = boxCfg.palette || [];
			var boxPanel = null, boxOpen = false;
			var boxClose = function() {
				if(!boxOpen) return;
				boxOpen = false;
				if(boxPanel) boxPanel.style.display = 'none';
				document.removeEventListener('mousedown', boxOutside, true);
				panelsOpen.splice(panelsOpen.indexOf(boxClose), 1);
			};
			var boxOutside = function(e) {
				if(boxPanel && boxPanel.contains(e.target)) return;
				var btn = editor.ui.get('SwiperBox'), btnEl = btn && document.getElementById(btn._.id);
				if(btnEl && btnEl.contains(e.target)) return;
				boxClose();
			};
			var boxReplace = function() {
				var btn = editor.ui.get('SwiperBox');
				if(boxOpen && boxPanel) placePanel(boxPanel, btn && document.getElementById(btn._.id), 228);
			};
			var boxFill = function() {
				var tg = boxTarget();
				boxPanel.innerHTML = '';
				if(!tg) return;
				var st = tg.pv.boxGet(tg.name);
				var hasColor = st.c !== '';
				// ctl = { get(), set(hex or '') } for the color (key c) or the gradient end color (key g)
				var ctlFor = function(key) {
					return {
						get: function() { return tg.pv.boxGet(tg.name)[key]; },
						set: function(v) { var patch = {}; patch[key] = v; tg.pv.boxSet(tg.name, patch); }
					};
				};
				var main = ctlFor('c'), grad = ctlFor('g');

				var title = function(text) {
					var t = document.createElement('div');
					t.textContent = text;
					t.style.cssText = 'margin:0 0 7px;font-size:12px;opacity:.7';
					return t;
				};
				// One block of color dots + the color picker of the browser; ctl = { select, custom } of the settings
				var section = function(caption, ctl, noneTitle, disabled) {
					var wrap = document.createElement('div');
					if(disabled) wrap.style.cssText = 'opacity:.4;pointer-events:none';
					wrap.appendChild(title(caption));
					var current = (ctl.get() || '').toLowerCase();
					var grid = document.createElement('div');
					grid.style.cssText = 'display:grid;grid-template-columns:repeat(6,26px);gap:6px';
					var swatch = function(value, label, color) {
						var b = document.createElement('button');
						b.type = 'button';
						b.title = label;
						var on = value.toLowerCase() === current;
						b.style.cssText = 'box-sizing:border-box;width:26px;height:26px;padding:0;border-radius:50%;cursor:pointer;border:2px solid ' + (on ? '#2a6ebb' : '#c9ced6') + ';' +
							(on ? 'box-shadow:0 0 0 2px rgba(42,110,187,.3);' : '') +
							(color ? 'background:' + color : 'background:linear-gradient(135deg,#fff 46%,#d33 46%,#d33 54%,#fff 54%)');
						b.addEventListener('click', function(e) {
							e.preventDefault();
							ctl.set(value);
							boxFill(); // the gradient needs a color: update the panel
							boxReplace();
						});
						grid.appendChild(b);
					};
					swatch('', noneTitle, '');
					palette.forEach(function(c) { swatch(c[1], c[0], c[1]); });
					wrap.appendChild(grid);
					var more = document.createElement('label');
					more.style.cssText = 'display:flex;align-items:center;gap:8px;margin-top:9px;cursor:pointer;font-weight:600';
					var pick = document.createElement('input');
					pick.type = 'color';
					pick.value = /^#[0-9a-f]{6}$/i.test(current) ? current : '#ffffff';
					pick.style.cssText = 'width:34px;height:26px;padding:0;border:1px solid #c9ced6;border-radius:4px;background:none;cursor:pointer';
					pick.addEventListener('input', function() {
						ctl.set(pick.value);
					});
					pick.addEventListener('change', function() { boxFill(); boxReplace(); });
					more.appendChild(pick);
					more.appendChild(document.createTextNode(boxCfg.custom || 'Custom...'));
					wrap.appendChild(more);
					return wrap;
				};
				boxPanel.appendChild(section(boxCfg.background || 'Background', main, boxCfg.none || 'None', false));

				// Gradient: the end color and the direction (needs a background color, like in the settings)
				{
					var sep = document.createElement('div');
					sep.style.cssText = 'margin:12px 0;border-top:1px solid #e3e7ec';
					boxPanel.appendChild(sep);
					boxPanel.appendChild(section(boxCfg.gradient || 'Gradient end color', grad, boxCfg.noGradient || 'None (solid color)', !hasColor));
					{
						var hasGrad = grad.get() !== '';
						var arow = document.createElement('label');
						arow.style.cssText = 'display:block;margin-top:10px;font-weight:600;' + (hasColor && hasGrad ? '' : 'opacity:.4;pointer-events:none');
						var head = document.createElement('div');
						head.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px';
						var lab = document.createElement('span');
						lab.textContent = boxCfg.angle || 'Gradient angle';
						var out = document.createElement('output');
						out.style.cssText = 'padding:1px 9px;border-radius:999px;background:rgba(42,110,187,.12);color:#1d5ea8;font-variant-numeric:tabular-nums';
						out.textContent = st.gd + '°';
						head.appendChild(lab); head.appendChild(out);
						var rng = document.createElement('input');
						rng.type = 'range';
						rng.min = 0; rng.max = 360; rng.step = 15; rng.value = st.gd;
						rng.style.cssText = 'display:block;width:100%;margin:0;accent-color:#2a6ebb';
						rng.addEventListener('input', function() {
							out.textContent = rng.value + '°';
							tg.pv.boxSet(tg.name, { gd: parseInt(rng.value, 10) });
						});
						arow.appendChild(head); arow.appendChild(rng);
						boxPanel.appendChild(arow);
					}
				}
			};
			editor.addCommand('swiperBox', {
				modes: { wysiwyg: 1, source: 1 },
				editorFocus: false,
				exec: function() {
					if(boxOpen) { boxClose(); return; }
					closeAllPanels(boxClose);
					if(!boxPanel) {
						boxPanel = document.createElement('div');
						boxPanel.className = 'SwiperLsPanel';
						boxPanel.style.cssText = 'position:fixed;z-index:100000;box-sizing:border-box;width:226px;padding:12px;background:#fff;color:#222;border:1px solid #c9ced6;border-radius:8px;box-shadow:0 6px 20px rgba(0,0,0,.2);font:600 13px/1.25 system-ui,sans-serif;display:none';
						boxPanel.addEventListener('keydown', function(e) { if(e.keyCode === 27) { boxClose(); editor.focus(); } });
						document.body.appendChild(boxPanel);
					}
					boxFill();
					var btn = editor.ui.get('SwiperBox'), btnEl = btn && document.getElementById(btn._.id);
					var r = btnEl ? btnEl.getBoundingClientRect() : { left: 20, bottom: 60 };
					boxPanel.style.display = 'block';
					placePanel(boxPanel, btnEl, 228);
					boxOpen = true;
					panelsOpen.push(boxClose);
					document.addEventListener('mousedown', boxOutside, true);
				}
			});
			editor.on('mode', boxClose);
			editor.on('destroy', function() { boxClose(); if(boxPanel && boxPanel.parentNode) boxPanel.parentNode.removeChild(boxPanel); });
			addIcon('SwiperBox', SVG_HEAD + '<rect x="1.5" y="2.5" width="13" height="11" rx="2.5" fill="#cfe0f5" stroke="#2a6ebb" stroke-width="1.2"/><text x="4.6" y="11" ' + TXT + ' font-size="8.5">A</text></svg>');
			editor.ui.addButton('SwiperBox', { label: boxCfg.title || boxCfg.label || 'Box background color', command: 'swiperBox', toolbar: 'colors,60' });

			// Tooltip of the background color button of the text (it marks the text, not the box): set on the finished button
			editor.on('instanceReady', function() {
				var t = editor.config.swiperBgText, btn = t && editor.ui.get('BGColor'), el = btn && document.getElementById(btn._.id);
				if(!el) return;
				el.setAttribute('title', t);
				el.setAttribute('aria-label', t);
				var label = el.querySelector('.cke_button_label');
				if(label) label.textContent = t;
			});

			var cfg = editor.config.swiperFx;
			if(!cfg || !cfg.items || !cfg.items.length) return;

			var styles = {};
			cfg.items.forEach(function(item) {
				styles[item.name] = new CKEDITOR.style({ element: 'span', attributes: { 'class': 'swiper-fx-' + item.name } });
			});
			var names = Object.keys(styles);

			var activeName = function(path) {
				for(var i = 0; i < names.length; i++) {
					if(styles[names[i]].checkActive(path, editor)) return names[i];
				}
				return '';
			};

			editor.ui.addRichCombo('SwiperFx', {
				label: cfg.label || 'Effects',
				title: cfg.title || cfg.label || 'Effects',
				toolbar: 'styles,40',
				allowedContent: 'span(swiper-fx-*)',
				requiredContent: 'span(swiper-fx-*)',
				panel: {
					css: [CKEDITOR.skin.getPath('editor')].concat(editor.config.contentsCss),
					multiSelect: false,
					attributes: { 'aria-label': cfg.title || cfg.label || 'Effects' }
				},

				init: function() {
					this.add('none', '<span style="color:#666">' + (cfg.none || 'None') + '</span>', cfg.none || 'None');
					cfg.items.forEach(function(item) {
						// The entry shows the effect itself (inline CSS: the dropdown panel does not load the effect classes)
						this.add(item.name, '<span style="font-size:20px;line-height:1.5;font-weight:bold;color:#2a6ebb;' + item.css + '">' + item.label + '</span>', item.label);
					}, this);
				},

				onClick: function(value) {
					editor.focus();
					editor.fire('saveSnapshot');
					// One effect at a time: remove all, then apply the chosen one
					names.forEach(function(name) { editor.removeStyle(styles[name]); });
					if(value !== 'none' && styles[value]) editor.applyStyle(styles[value]);
					editor.fire('saveSnapshot');
				},

				onRender: function() {
					var combo = this;
					editor.on('selectionChange', function(evt) {
						var name = activeName(evt.data.path);
						if(name) {
							var label = '';
							cfg.items.forEach(function(item) { if(item.name === name) label = item.label; });
							combo.setValue(name, label);
						} else {
							combo.setValue('', cfg.label || 'Effects');
						}
					});
				}
			});
		}
	});
})();
