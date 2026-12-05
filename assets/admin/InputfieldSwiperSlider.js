/**
 * InputfieldSwiperSlider admin behavior (vanilla JS).
 *
 * - language tabs per slide (shows/hides all fields marked with data-lang)
 * - add / remove / reorder buttons
 * - show the next text block ("Add text block") or empty and hide one
 * - show URL or page ID input depending on the link type
 *
 * Uses event delegation on document, so it also works for slides that the core adds
 * to the list after an AJAX upload.
 */
(function() {
	'use strict';

	document.documentElement.classList.add('swiper-admin-js');

	// The only global of this module: everything shared between the files lives in it (no other names on window)
	var NS = window.SwiperSliderModule = window.SwiperSliderModule || {};

	/**
	 * Slider values (the "50%" next to a slider) can be clicked and typed: the number replaces the display,
	 * Enter or leaving the field applies it, Escape cancels. The slider is set and its input event fires,
	 * so everything that listens to the slider (preview, labels) reacts as if it had been dragged.
	 */
	function rangeOfOutput(out) {
		var label = out.closest('label');
		if(label && label.htmlFor) {
			var byId = document.getElementById(label.htmlFor);
			if(byId && byId.type === 'range') return byId;
		}
		return out.parentNode ? out.parentNode.querySelector('input[type="range"]') : null;
	}

	document.addEventListener('click', function(e) {
		var out = e.target.closest ? e.target.closest('output') : null;
		if(!out || out.querySelector('input')) return;
		var range = rangeOfOutput(out);
		if(!range || range.disabled) return;
		e.preventDefault();
		var suffix = out.textContent.replace(/^[\s\-\d.,]+/, '').trim();
		var min = parseFloat(range.min), max = parseFloat(range.max);
		var field = document.createElement('input');
		field.type = 'number';
		field.className = 'SwiperValueEdit';
		field.step = '1';
		if(!isNaN(min)) field.min = min;
		if(!isNaN(max)) field.max = max;
		field.value = range.value;
		field.setAttribute('aria-label', out.textContent);
		var done = false;
		var finish = function(apply) {
			if(done) return;
			done = true;
			out.classList.remove('SwiperValueEditing');
			var v = parseFloat(field.value);
			if(apply && !isNaN(v)) {
				if(!isNaN(min)) v = Math.max(min, v);
				if(!isNaN(max)) v = Math.min(max, v);
				range.value = v;
				out.textContent = Math.round(parseFloat(range.value)) + suffix;
				range.dispatchEvent(new Event('input', { bubbles: true }));
				range.dispatchEvent(new Event('change', { bubbles: true }));
			} else if(field.parentNode === out) {
				out.textContent = Math.round(parseFloat(range.value)) + suffix;
			}
			if(out.querySelector('input')) out.textContent = Math.round(parseFloat(range.value)) + suffix;
		};
		field.addEventListener('keydown', function(ev) {
			if(ev.key === 'Enter') { ev.preventDefault(); finish(true); }
			else if(ev.key === 'Escape') { ev.preventDefault(); finish(false); }
		});
		field.addEventListener('blur', function() { finish(true); });
		// The field lies exactly over the pill (the text stays underneath, so the size does not change)
		out.classList.add('SwiperValueEditing');
		out.appendChild(field);
		field.focus();
		field.select();
	});

	/**
	 * Icons of the buttons (selection of Lucide icons, inline SVG). The list is loaded once when it is needed.
	 * Shared with SwiperPreview.js: SwiperSliderModule.icons.svg(name) returns the markup or an empty string.
	 */
	var SwiperIcons = NS.icons = {
		data: null,
		waiting: [],
		loading: false,
		load: function(cb) {
			if(SwiperIcons.data) { if(cb) cb(SwiperIcons.data); return; }
			if(cb) SwiperIcons.waiting.push(cb);
			if(SwiperIcons.loading) return;
			var cfg = window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider;
			if(!cfg || !cfg.iconsUrl || !window.fetch) return;
			SwiperIcons.loading = true;
			var done = function(data, local) {
				data = data || {};
				SwiperIcons.data = data;
				SwiperIcons.loading = false;
				SwiperIcons.waiting.splice(0).forEach(function(fn) { fn(SwiperIcons.data); });
			};
			var getJson = function(url) { return window.fetch(url, { credentials: 'same-origin' }).then(function(r) { return r.json(); }); };
			// The own icon folder (module setting): entries with a group (g), merged into the list
			var withFont = function(data, local) {
				if(!cfg.iconSetUrl) return done(data, local);
				return getJson(cfg.iconSetUrl).then(function(extra) {
					Object.keys(extra || {}).forEach(function(n) { data[n] = extra[n]; });
					done(data, local);
				}, function() { done(data, local); });
			};
			getJson(cfg.iconsUrl).then(function(data) {
				return withFont(data, null);
			}).catch(function() { SwiperIcons.loading = false; });
		},
		/** Name of an icon in the admin language (or the English name) */
		label: function(name) {
			var icon = SwiperIcons.data && Object.prototype.hasOwnProperty.call(SwiperIcons.data, name) ? SwiperIcons.data[name] : null;
			return icon && icon.l ? icon.l : name;
		},
		svg: function(name, cls, sw) {
			var icon = SwiperIcons.data && Object.prototype.hasOwnProperty.call(SwiperIcons.data, name) ? SwiperIcons.data[name] : null;
			return icon ? SwiperIcons.markup(icon, cls || 'swiper-slide__icon', sw) : '';
		},
		/** Inline SVG of an icon entry (same as the PHP side); sw = line width in the 24 grid, empty = the original */
		markup: function(icon, cls, sw) {
			if(!icon.v) {
				return '<svg class="' + cls + '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
					'stroke-width="' + (sw || 2) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + icon.d + '</svg>';
			}
			var attr = 'fill="currentColor"';
			if(icon.m === 's') {
				var w = icon.w || 2;
				if(sw) w = sw * ((parseFloat(icon.v.split(' ')[2]) || 24) / 24);
				attr = 'fill="none" stroke="currentColor" stroke-width="' + (Math.round(w * 100) / 100) + '" stroke-linecap="round" stroke-linejoin="round"';
			}
			return '<svg class="' + cls + '" xmlns="http://www.w3.org/2000/svg" viewBox="' + icon.v + '" ' + attr + ' aria-hidden="true" focusable="false">' + icon.d + '</svg>';
		}
	};

	/** Set the icon of a button row (empty name = no icon) */
	function setIcon(box, name) {
		var input = box.querySelector('.SwiperIcon__value');
		input.value = name;
		box.querySelector('.SwiperIcon__preview').innerHTML = name ? SwiperIcons.svg(name) : '';
		box.querySelector('.SwiperIcon__label').textContent = name ? SwiperIcons.label(name) : (box.getAttribute('data-empty-label') || 'Icon');
		var clearBtn = (box.closest('.SwiperStyling__group--icon') || box).querySelector('.SwiperIcon__clear');
		if(clearBtn) clearBtn.hidden = !name;
		input.dispatchEvent(new Event('change', { bubbles: true }));
	}

	/** Open or close the icon grid of a button row */
	function toggleIconPicker(box) {
		var row = box.closest('.SwiperButtons__row');
		var panel = box.parentNode.querySelector(':scope > .SwiperIconPicker');
		if(panel) {
			panel.hidden = !panel.hidden;
			if(!panel.hidden) {
				var s = panel.querySelector('.SwiperIconPicker__search');
				if(s) s.focus();
				markSelected(panel, box.querySelector('.SwiperIcon__value').value);
			}
			return;
		}
		SwiperIcons.load(function(data) { buildIconPicker(row, box, data); });
	}

	function markSelected(panel, name) {
		panel.querySelectorAll('.SwiperIconPicker__item').forEach(function(item) {
			item.classList.toggle('is-selected', item.getAttribute('data-name') === name);
		});
	}

	/** The grid with search field; built once per button row */
	function buildIconPicker(row, box, data) {
		if(box.parentNode.querySelector(':scope > .SwiperIconPicker')) return;
		var panel = document.createElement('div');
		panel.className = 'SwiperIconPicker';

		var searchWrap = document.createElement('div');
		searchWrap.className = 'SwiperIconPicker__searchwrap';
		var search = document.createElement('input');
		search.type = 'search';
		search.className = 'SwiperIconPicker__search';
		var texts = (window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider) || {};
		search.placeholder = texts.iconSearch || 'Search icons (e.g. mail, shopping-cart)';
		search.autocomplete = 'off';
		searchWrap.appendChild(search);
		panel.appendChild(searchWrap);

		// With an own icon folder: the standard icons and one tab per group of the folder
		var groups = [];
		Object.keys(data).forEach(function(n) { if(data[n].g && groups.indexOf(data[n].g) === -1) groups.push(data[n].g); });
		groups.sort();
		var sets = null;
		if(groups.length) {
			sets = document.createElement('div');
			sets.className = 'SwiperIconPicker__sets';
			[['std', texts.iconSetStandard || 'Standard icons']].concat(groups.map(function(g) { return [g, g]; })).forEach(function(p) {
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'SwiperIconPicker__set';
				b.setAttribute('data-set', p[0]);
				b.textContent = p[1];
				sets.appendChild(b);
			});
			panel.appendChild(sets);
		}

		var grid = document.createElement('div');
		grid.className = 'SwiperIconPicker__grid';
		var built = {};
		var fillSet = function(setName) {
			if(built[setName]) return;
			built[setName] = true;
			Object.keys(data).sort().forEach(function(name) {
				if((data[name].g || 'std') !== setName) return;
				addItem(name);
			});
		};
		var addItem = function(name) {
			var item = document.createElement('button');
			item.type = 'button';
			item.className = 'SwiperIconPicker__item';
			item.setAttribute('data-name', name);
			item.setAttribute('data-set', data[name].g || 'std');
			item.setAttribute('data-search', (name + ' ' + (data[name].t || '') + ' ' + (data[name].l || '')).toLowerCase());
			var shown = data[name].l || name;
			item.title = shown;
			item.innerHTML = SwiperIcons.svg(name);
			var cap = document.createElement('span');
			cap.textContent = shown;
			item.appendChild(cap);
			grid.appendChild(item);
		};
		panel.appendChild(grid);

		var none = document.createElement('p');
		none.className = 'SwiperIconPicker__none';
		none.textContent = texts.iconNone || 'No icon found';
		none.hidden = true;
		panel.appendChild(none);

		var curSet = 'std';
		var selected = box.querySelector('.SwiperIcon__value') ? box.querySelector('.SwiperIcon__value').value : '';
		if(selected && data[selected] && data[selected].g) curSet = data[selected].g;
		if(sets) sets.addEventListener('click', function(e) {
			var b = e.target.closest('.SwiperIconPicker__set');
			if(!b) return;
			e.preventDefault();
			curSet = b.getAttribute('data-set');
			search.dispatchEvent(new Event('input'));
		});
		search.addEventListener('input', function() {
			var q = search.value.trim().toLowerCase();
			var shown = 0;
			fillSet(sets ? curSet : 'std');
			if(sets) sets.querySelectorAll('.SwiperIconPicker__set').forEach(function(b) { b.classList.toggle('is-active', b.getAttribute('data-set') === curSet); });
			grid.querySelectorAll('.SwiperIconPicker__item').forEach(function(item) {
				var match = (!sets || item.getAttribute('data-set') === curSet) && (q === '' || item.getAttribute('data-search').indexOf(q) !== -1);
				item.hidden = !match;
				if(match) shown++;
			});
			none.hidden = shown > 0;
		});
		search.addEventListener('keydown', function(e) {
			if(e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); if(search.value) { search.value = ''; search.dispatchEvent(new Event('input')); } else panel.hidden = true; }
		});
		grid.addEventListener('click', function(e) {
			var item = e.target.closest('.SwiperIconPicker__item');
			if(!item) return;
			e.preventDefault();
			setIcon(box, item.getAttribute('data-name'));
			panel.hidden = true;
		});

		// Right below the icon button
		box.parentNode.insertBefore(panel, box.nextSibling);
		search.dispatchEvent(new Event('input'));
		markSelected(panel, box.querySelector('.SwiperIcon__value').value);
		search.focus();
	}

	/**
	 * Switch the language tab of one slide
	 */
	function activateLanguage(card, langId) {
		card.querySelectorAll('.SwiperSlideFields__tab').forEach(function(tab) {
			tab.classList.toggle('is-active', tab.getAttribute('data-lang') === langId);
		});
		card.querySelectorAll('.SwiperSlideFields__lang, .SwiperButtons__langline, .SwiperButtons__urlline, .SwiperImage__lang[data-lang]').forEach(function(el) {
			el.hidden = el.getAttribute('data-lang') !== langId;
		});
	}

	/**
	 * Hide the "add" button once the maximum number of buttons is reached
	 */
	function updateAddState(box) {
		var max = parseInt(box.getAttribute('data-max'), 10) || 0;
		var count = box.querySelectorAll('.SwiperButtons__row').length;
		var add = box.querySelector('.SwiperButtons__add');
		var full = max > 0 && count >= max;
		if(add) add.hidden = full;
		// The form has only a few spare rows beyond the saved buttons: more can be added after saving
		var note = box.querySelector('.SwiperAddNote');
		if(note) note.hidden = !(full && (parseInt(box.getAttribute('data-cap'), 10) || 0) > max);
	}

	/**
	 * Hide the "add text block" button when every text block is shown
	 */
	function updateBlockAdd(card) {
		if(!card) return;
		// "Order" (move up / down) only makes sense with more than one text block
		card.querySelectorAll('.SwiperSlideFields__lang').forEach(function(lang) {
			var shown = lang.querySelectorAll('.SwiperBlock:not([hidden])').length;
			lang.querySelectorAll('.SwiperBlock__head .SwiperMove').forEach(function(m) { m.hidden = shown < 2; });
		});
		var add = card.querySelector('.SwiperBlocks__add');
		if(!add) return;
		var first = card.querySelector('.SwiperSlideFields__lang');
		add.parentNode.hidden = !first || !first.querySelector('.SwiperBlock[hidden]');
	}

	/**
	 * Show the next unused text block (in all languages)
	 */
	/** Build the content of a row that waits in a <template> (unused text block / image, see renderLanguageFields, renderImagesEditor) */
	function expandRow(row) {
		var tpl = row && row.querySelector(':scope > template');
		if(!tpl) return false;
		row.appendChild(tpl.content);
		tpl.remove();
		return true;
	}
	NS.expandRow = expandRow;

	function showNextBlock(card) {
		if(!card) return;
		var first = card.querySelector('.SwiperSlideFields__lang');
		var next = first && first.querySelector('.SwiperBlock[hidden]');
		if(!next) return;
		var n = next.getAttribute('data-block');
		var built = null;
		card.querySelectorAll('.SwiperBlock[data-block="' + n + '"]').forEach(function(row) {
			if(expandRow(row) && !built) built = row;
			row.hidden = false;
			// A CKEditor that was created while hidden needs a nudge to lay out
			row.querySelectorAll('textarea').forEach(function(ta) {
				var inst = window.CKEDITOR && ta.id && window.CKEDITOR.instances[ta.id];
				if(inst && inst.status === 'ready') {
					try { inst.resize('100%', 200); } catch(err) {}
				}
			});
		});
		updateBlockAdd(card);
		if(built) document.dispatchEvent(new CustomEvent('swiper:rowadded', {detail: {row: built}}));
	}

	/**
	 * Empty and hide a text block (in all languages); empty blocks are not saved
	 */
	function clearBlock(card, n) {
		if(!card) return;
		card.querySelectorAll('.SwiperBlock[data-block="' + n + '"]').forEach(function(row) {
			row.querySelectorAll('textarea').forEach(function(ta) {
				var inst = window.CKEDITOR && ta.id && window.CKEDITOR.instances[ta.id];
				if(inst && inst.status === 'ready') inst.setData('');
				ta.value = '';
			});
			row.hidden = true;
		});
		updateBlockAdd(card);
	}

	/** Number the button cards in their current order ("Button 1", "Button 2", ...) */
	function numberRows(box) {
		if(!box) return;
		box.querySelectorAll('.SwiperButtons__list > .SwiperButtons__row').forEach(function(row, i) {
			var t = row.querySelector('.SwiperButtons__title');
			if(t) t.textContent = (t.getAttribute('data-fmt') || 'Button %d').replace('%d', String(i + 1));
		});
	}

	/**
	 * Add a button row from the template
	 */
	function addRow(box) {
		var tpl = box.querySelector('.SwiperButtons__template');
		var list = box.querySelector('.SwiperButtons__list');
		if(!tpl || !list) return;

		var max = parseInt(box.getAttribute('data-max'), 10) || 0;
		if(max > 0 && list.querySelectorAll('.SwiperButtons__row').length >= max) return;

		var next = parseInt(box.getAttribute('data-next'), 10) || 0;
		box.setAttribute('data-next', String(next + 1));

		var wrap = document.createElement('div');
		wrap.innerHTML = tpl.innerHTML.replace(/__INDEX__/g, String(next));
		var row = wrap.firstElementChild;
		if(!row) return;
		// A new button starts at the size "Medium": zoom 200 % on the desktop, 125 % on small screens
		[['z', '200'], ['zm', '125']].forEach(function(t) {
			var inp = row.querySelector('.SwiperStyling__val[data-k="' + t[0] + '"]');
			if(!inp || inp.value !== '') return;
			inp.value = t[1];
			if(inp.getAttribute('data-name')) inp.setAttribute('name', inp.getAttribute('data-name'));
		});
		list.appendChild(row);

		// Show only the button texts of the currently active language
		var card = box.closest('.SwiperSlideFields');
		var active = card && card.querySelector('.SwiperSlideFields__tab.is-active');
		if(active) activateLanguage(card, active.getAttribute('data-lang'));

		updateAddState(box);
		numberRows(box);
		document.dispatchEvent(new CustomEvent('swiper:rowadded', {detail: {row: row}}));
	}

	/**
	 * Show the chosen mobile image right away (before saving): a thumbnail in the block and the
	 * image in the live preview (the preview listens for the "swiper:mobileimage" event).
	 */
	function showMobileSelection(wrap, inputName, file) {
		var block = wrap.closest('.SwiperSlideFields__mobile');
		if(!block) return;
		var old = block.querySelector('.SwiperSlideFields__mobilenew');
		if(old) {
			if(old.getAttribute('data-url')) URL.revokeObjectURL(old.getAttribute('data-url'));
			old.remove();
		}
		var id = String(inputName || '').replace(/^swiper_mobile_/, '');
		var url = null;
		if(file && file.type && file.type.indexOf('image/') === 0) {
			url = URL.createObjectURL(file);
			var box = document.createElement('div');
			box.className = 'SwiperSlideFields__mobilenew';
			box.setAttribute('data-url', url);
			var img = document.createElement('img');
			img.className = 'SwiperSlideFields__mobilethumb';
			img.alt = '';
			img.src = url;
			box.appendChild(img);
			// File name, size and dimensions of the chosen file (same markup and format as under the main image)
			var fileBox = document.createElement('div');
			fileBox.className = 'SwiperMobile__file';
			var nm = document.createElement('h2');
			nm.className = 'InputfieldImageEdit__name';
			var dot = file.name.lastIndexOf('.');
			var nmSpan = document.createElement('span');
			nmSpan.textContent = dot > 0 ? file.name.slice(0, dot) : file.name;
			nm.appendChild(nmSpan);
			nm.appendChild(document.createTextNode(dot > 0 ? file.name.slice(dot) : ''));
			var st = document.createElement('span');
			st.className = 'InputfieldImageEdit__info';
			var sz = file.size >= 1048576 ? (Math.round(file.size / 104857.6) / 10) + '\u00a0MB' : (file.size >= 1024 ? Math.round(file.size / 1024) + '\u00a0kB' : file.size + '\u00a0B');
			st.textContent = sz + ', ';
			var probe = new Image();
			probe.onload = function() { st.textContent = sz + ', ' + probe.naturalWidth + '\u00d7' + probe.naturalHeight + ' '; };
			probe.src = url;
			fileBox.appendChild(nm);
			fileBox.appendChild(st);
			box.appendChild(fileBox);
			var cur = block.querySelector('.SwiperMobile__current');
			if(cur) cur.insertBefore(box, cur.firstChild);
			else wrap.parentNode.insertBefore(box, wrap);
		}
		wrap.classList.toggle('has-file', !!file);
		var alt = block.querySelector('.SwiperMobile__alt');
		if(alt) alt.hidden = !(file || block.querySelector('.SwiperMobile__current > div > img.SwiperSlideFields__mobilethumb'));
		document.dispatchEvent(new CustomEvent('swiper:mobileimage', {detail: {id: id, url: url}}));
	}

	/**
	 * Image of a text block: the file input is created on demand (see chooseMobile) and the preview is told about the new file
	 * (name swiper_bimg_<slide>_<block number>_<language ID>)
	 */
	function chooseBlockImage(button) {
		var wrap = button.parentNode;
		var input = wrap.querySelector('input[type=file]');
		if(!input) {
			input = document.createElement('input');
			input.type = 'file';
			input.accept = 'image/png,image/jpeg,image/gif,image/webp,image/svg+xml,.svg';
			input.name = button.getAttribute('data-name');
			input.hidden = true;
			input.addEventListener('change', function() {
				var label = wrap.querySelector('.SwiperBImg__filename');
				var file = input.files && input.files.length ? input.files[0] : null;
				if(label) label.textContent = file ? file.name : '';
				var m = /^swiper_img_(.+)_(\d+)_(\d+)$/.exec(input.name);
				if(!m) return;
				if(wrap.__url) { URL.revokeObjectURL(wrap.__url); wrap.__url = null; }
				if(file) wrap.__url = URL.createObjectURL(file);
				// Thumbnail of the chosen file (before saving), above the button
				var shown = wrap.parentNode.querySelector(':scope > .SwiperBImg__new');
				if(shown) { shown.remove(); shown = null; }
				if(file && wrap.__url && (!file.type || file.type.indexOf('image/') === 0)) {
					shown = document.createElement('div');
					shown.className = 'SwiperBImg__current SwiperBImg__new';
					var th = document.createElement('img');
					th.className = 'SwiperBImg__thumb';
					th.alt = '';
					th.src = wrap.__url;
					shown.appendChild(th);
					wrap.parentNode.insertBefore(shown, wrap);
				}
				// Only the newest image is shown: the saved one (or the one of the default language) is hidden while a new file is chosen
				wrap.parentNode.querySelectorAll(':scope > .SwiperBImg__current:not(.SwiperBImg__new)').forEach(function(old) { old.hidden = !!shown; });
				document.dispatchEvent(new CustomEvent('swiper:blockimage', {detail: {id: m[1], el: 'img' + m[2], lang: m[3], url: wrap.__url}}));
			});
			wrap.appendChild(input);
		}
		input.click();
	}

	/**
	 * "Replace image": the file input is created on demand (see chooseMobile); the thumbnail shows the new image until the page is saved.
	 * The file comes from the button or from a file dropped on the drop area next to the picture.
	 */
	function replaceInput(zone) {
		var button = zone.querySelector('.SwiperReplace__choose');
		var input = zone.querySelector('input[type=file]');
		if(input || !button) return input;
		var pic = zone.closest('.SwiperSlideImage__pic');
		var img = pic ? pic.querySelector('.gridImage__overflow img') : null;
		input = document.createElement('input');
		input.type = 'file';
		input.accept = 'image/*';
		input.name = button.getAttribute('data-name');
		input.hidden = true;
		input.addEventListener('change', function() {
			var label = zone.querySelector('.SwiperReplace__filename');
			var file = input.files && input.files.length ? input.files[0] : null;
			if(label) label.textContent = file ? file.name : '';
			zone.classList.toggle('has-file', !!file);
			var id = String(button.getAttribute('data-name') || '').replace(/^swiper_replace_/, '');
			var url = null;
			if(img) {
				if(!img.hasAttribute('data-orig')) img.setAttribute('data-orig', img.getAttribute('src') || '');
				if(img.getAttribute('data-url')) URL.revokeObjectURL(img.getAttribute('data-url'));
				if(file && file.type && file.type.indexOf('image/') === 0) {
					url = URL.createObjectURL(file);
					img.setAttribute('data-url', url);
					img.src = url;
				} else {
					img.removeAttribute('data-url');
					img.src = img.getAttribute('data-orig');
				}
			}
			// The preview above shows the new image at once
			document.dispatchEvent(new CustomEvent('swiper:mainimage', {detail: {id: id, url: url}}));
		});
		zone.appendChild(input);
		return input;
	}

	function chooseReplace(button) {
		var input = replaceInput(button.closest('.SwiperReplace'));
		if(input) input.click();
	}

	// A file dropped on the drop area is handed to the same file input (the core's own upload must not see it)
	(function() {
		function zoneOf(e) { return e.target instanceof Element ? e.target.closest('.SwiperReplace') : null; }
		function hasFiles(e) {
			var t = e.dataTransfer && e.dataTransfer.types;
			if(!t) return false;
			for(var i = 0; i < t.length; i++) if(t[i] === 'Files') return true;
			return false;
		}
		document.addEventListener('dragover', function(e) {
			var z = zoneOf(e);
			if(!z || !hasFiles(e)) return;
			e.preventDefault();
			e.stopPropagation();
			z.classList.add('is-over');
		}, true);
		document.addEventListener('dragleave', function(e) {
			var z = zoneOf(e);
			if(z && !z.contains(e.relatedTarget)) z.classList.remove('is-over');
		}, true);
		document.addEventListener('drop', function(e) {
			var z = zoneOf(e);
			if(!z || !hasFiles(e)) return;
			e.preventDefault();
			e.stopPropagation();
			z.classList.remove('is-over');
			var field = z.closest('.Inputfield');
			if(field) field.classList.remove('pw-drag-in-file', 'ui-state-hover');
			var mb = z.querySelector('.SwiperMobile__choose');
			var input = mb ? mobileInput(mb) : replaceInput(z);
			var files = e.dataTransfer.files;
			if(!input || !files || !files.length) return;
			try {
				var dt = new DataTransfer();
				dt.items.add(files[0]);
				input.files = dt.files;
			} catch(err) { return; }
			input.dispatchEvent(new Event('change'));
		}, true);
	})();

	/**
	 * Create the mobile image file input on demand and open the file dialog.
	 * (A file input rendered with the slide would be picked up by the core upload script
	 * as the upload input of the whole field.)
	 */
	function mobileInput(button) {
		var wrap = button.parentNode;
		var input = wrap.querySelector('input[type=file]');
		if(!input) {
			input = document.createElement('input');
			input.type = 'file';
			input.accept = 'image/*';
			input.name = button.getAttribute('data-name');
			input.hidden = true;
			input.addEventListener('change', function() {
				var label = wrap.querySelector('.SwiperMobile__filename');
				var file = input.files && input.files.length ? input.files[0] : null;
				if(label) label.textContent = file ? file.name : '';
				showMobileSelection(wrap, button.getAttribute('data-name'), file);
			});
			wrap.appendChild(input);
		}
		return input;
	}

	function chooseMobile(button) {
		mobileInput(button).click();
	}

	/**
	 * Show the typography of the editor buttons (alignment, line height, upper case ...) inside the
	 * editing area of the headline and text editors. The editing area is an iframe that does not
	 * load slider.css, so the few rules are added to it here.
	 */
	var EDITOR_CSS =
		'.swiper-align-left{text-align:left}.swiper-align-center{text-align:center}.swiper-align-right{text-align:right}' +
		'.swiper-align-justify{text-align:justify}' +
		'.swiper-lh-tightest,[data-swiper-lh=tightest]{line-height:.75}.swiper-lh-tighter,[data-swiper-lh=tighter]{line-height:.9}.swiper-lh-tight,[data-swiper-lh=tight]{line-height:1.05}.swiper-lh-normal,[data-swiper-lh=normal]{line-height:1.4}' +
		'.swiper-lh-loose,[data-swiper-lh=loose]{line-height:1.8}' +
		'.swiper-uppercase{text-transform:uppercase}.swiper-smallcaps{font-variant:small-caps}' +
		// Same base as the website: unitless line height and the module's paragraph spacing (see slider.css)
		// (ProcessWire's editor CSS sets .cke_editable { line-height: 1.6em } = a fixed 24px, so the selectors here are more specific)
		'body.cke_editable{line-height:1.3}body.cke_editable p{margin:0 0 .4em;padding:0}body.cke_editable p:last-child{margin-bottom:0}' +
		'.swiper-ls-narrow,.swiper-ls-narrow :where(span,a,em,strong,b,i,u,s,sub,sup){letter-spacing:-.02em}.swiper-ls-wide,.swiper-ls-wide :where(span,a,em,strong,b,i,u,s,sub,sup){letter-spacing:.05em}.swiper-ls-wider,.swiper-ls-wider :where(span,a,em,strong,b,i,u,s,sub,sup){letter-spacing:.12em}span[style*="--sw-ls:"],span[style*="--sw-ls:"] :where(span,a,em,strong,b,i,u,s,sub,sup){letter-spacing:calc(var(--sw-ls)*1em)}' +
		'p[style*="--sw-lh:"],li[style*="--sw-lh:"],div[style*="--sw-lh:"]{line-height:var(--sw-lh)}' +
		// Text shadow of the editor button (same rules as slider.css)
		"span[style*=\"--sw-ts:soft\"] { text-shadow: var(--sw-ts-x, 0px) var(--sw-ts-y, 2px) var(--sw-ts-b, 6px) color-mix(in srgb, var(--sw-ts-c, #000) calc(var(--sw-ts-a, 45) * 1%), transparent); } span[style*=\"--sw-ts:hard\"] { text-shadow: var(--sw-ts-x, 2px) var(--sw-ts-y, 2px) var(--sw-ts-b, 0px) color-mix(in srgb, var(--sw-ts-c, #000) calc(var(--sw-ts-a, 80) * 1%), transparent); } span[style*=\"--sw-ts:glow\"] { text-shadow: var(--sw-ts-x, 0px) var(--sw-ts-y, 0px) var(--sw-ts-b, 12px) color-mix(in srgb, var(--sw-ts-c, #000) calc(var(--sw-ts-a, 80) * 1%), transparent), var(--sw-ts-x, 0px) var(--sw-ts-y, 0px) calc(var(--sw-ts-b, 12px) * 2) color-mix(in srgb, var(--sw-ts-c, #000) calc(var(--sw-ts-a, 80) * 1%), transparent); } span[style*=\"--sw-ts:outline\"] { --sw-tsl: color-mix(in srgb, var(--sw-ts-c, #000) calc(var(--sw-ts-a, 100) * 1%), transparent); --sw-tsw: var(--sw-ts-x, 1px); text-shadow: var(--sw-tsw) 0 var(--sw-ts-b, 0px) var(--sw-tsl), calc(var(--sw-tsw) * -1) 0 var(--sw-ts-b, 0px) var(--sw-tsl), 0 var(--sw-tsw) var(--sw-ts-b, 0px) var(--sw-tsl), 0 calc(var(--sw-tsw) * -1) var(--sw-ts-b, 0px) var(--sw-tsl); } span[style*=\"--sw-ts:lift\"] { text-shadow: var(--sw-ts-x, 0px) var(--sw-ts-y, -1px) var(--sw-ts-b, 0px) color-mix(in srgb, var(--sw-ts-c, #fff) calc(var(--sw-ts-a, 60) * 1%), transparent); }";
	// @font-face rules of the custom fonts (written by the module into the page configuration)
	function customFontCss() {
		var c = window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider;
		return (c && c.fontCss ? c.fontCss : '') + (c && c.fxCss ? c.fxCss : '');
	}
	var ckHooked = false;

	function styleEditor(editor) {
		if(!editor || !editor.name || !/swiper_blk/.test(editor.name)) return;
		var inject = function() {
			if(editor.document && editor.document.appendStyleText) editor.document.appendStyleText(EDITOR_CSS + customFontCss());
		};
		// A new editing document is created each time the editor leaves source mode
		editor.on('contentDom', inject);
		if(editor.status === 'ready') inject();
		// The editor grows with its text (at least the start height, at most about 20 lines); it does not shrink below the start height
		if(editor.__swGrow) return;
		var minH = 0, timer = null;
		var grow = function() {
			timer = null;
			try {
				if(editor.mode !== 'wysiwyg' || !editor.document || !editor.document.getBody()) return;
				var body = editor.document.getBody().$;
				var contents = editor.ui.space('contents');
				if(!contents || !contents.$.offsetHeight || !body.offsetHeight) return; // hidden: nothing to measure
				if(!minH) minH = contents.$.offsetHeight;
				var cs = editor.document.getWindow().$.getComputedStyle(body);
				var h = body.offsetHeight + (parseFloat(cs.marginTop) || 0) + (parseFloat(cs.marginBottom) || 0) + 8;
				h = Math.max(minH, Math.min(480, Math.ceil(h)));
				if(Math.abs(h - contents.$.offsetHeight) > 2) editor.resize('100%', h, true); // true: the height is that of the editing area (without the toolbar)
			} catch(err) {}
		};
		var later = function() { if(!timer) timer = setTimeout(grow, 60); };
		editor.__swGrow = true;
		['change', 'contentDom', 'mode', 'afterCommandExec', 'key', 'focus'].forEach(function(n) { editor.on(n, later); });
		setTimeout(later, 300);
	}

	function hookCkeditor() {
		if(ckHooked || !window.CKEDITOR) return;
		ckHooked = true;
		window.CKEDITOR.on('instanceReady', function(e) { styleEditor(e.editor); });
		Object.keys(window.CKEDITOR.instances).forEach(function(k) {
			var editor = window.CKEDITOR.instances[k];
			if(editor.status === 'ready') styleEditor(editor);
		});
	}
	hookCkeditor();
	window.addEventListener('load', hookCkeditor);

	/**
	 * Mobile image block: while a slide is open in the image edit panel, show the block in the left
	 * column below the image. The core moves the slide fields into the panel when it opens and back
	 * when it closes, so the block is docked and returned by watching those moves.
	 */
	function cardById(id) {
		return document.querySelector('.SwiperSlideFields[data-id="' + id + '"]');
	}

	/**
	 * The left column below the image for an open slide, or null:
	 * list mode ("edit all"): the thumbnail column of the item,
	 * thumbnail mode: the image column of the edit panel.
	 */
	function dockTarget(card) {
		var item = card.closest('.InputfieldImageEditAll .gridImage');
		// List mode: the left column exists while the slide is open (the default image is in the area "Slide image" then)
		if(item) return item.querySelector(':scope > .SwiperLeftCol');
		if(!card.closest('.InputfieldImageEdit__edit')) return null;
		var panel = card.closest('.InputfieldImageEdit');
		return panel ? panel.querySelector('.InputfieldImageEdit__imagewrapper > div') : null;
	}

	function syncMobileBlocks() {
		// Return blocks whose slide is no longer open in the panel
		document.querySelectorAll('.SwiperSlideFields__mobile.is-docked').forEach(function(block) {
			var id = block.getAttribute('data-for');
			var card = cardById(id);
			var home = document.querySelector('.SwiperMobile__home[data-for="' + id + '"]');
			if(card && dockTarget(card) === block.parentNode) return;
			block.classList.remove('is-docked');
			block.removeAttribute('data-for');
			if(home) home.parentNode.replaceChild(block, home);
			else block.remove(); // the slide is gone
		});

		// Same for the docked checklists
		document.querySelectorAll('.SwiperChecklist.is-docked').forEach(function(list) {
			var id = list.getAttribute('data-for');
			var card = cardById(id);
			var home = document.querySelector('.SwiperChecklist__home[data-for="' + id + '"]');
			if(card && dockTarget(card) === list.parentNode) return;
			list.classList.remove('is-docked');
			list.removeAttribute('data-for');
			if(home) home.parentNode.replaceChild(list, home);
			else list.remove();
		});

		// The "Published" switch: first item of the left column of an open slide (back into the card when it closes)
		document.querySelectorAll('.SwiperSlideFields__published[data-for]').forEach(function(box) {
			var id = box.getAttribute('data-for');
			var card = cardById(id);
			var home = document.querySelector('.SwiperPublished__home[data-for="' + id + '"]');
			if(card && dockTarget(card) === box.parentNode) return;
			box.removeAttribute('data-for');
			if(home) home.parentNode.replaceChild(box, home);
			else box.remove();
		});
		document.querySelectorAll('.SwiperSlideFields').forEach(function(card) {
			var box = card.querySelector(':scope > .SwiperSlideFields__published');
			var target = box ? dockTarget(card) : null;
			if(!target) return;
			var id = card.getAttribute('data-id');
			var m3 = document.createElement('span');
			m3.className = 'SwiperPublished__home';
			m3.hidden = true;
			m3.setAttribute('data-for', id);
			box.parentNode.insertBefore(m3, box);
			box.setAttribute('data-for', id);
			target.insertBefore(box, target.firstChild);
		});

		// Remove "Default image" labels whose block is no longer docked
		document.querySelectorAll('.SwiperDefaultLabel[data-for]').forEach(function(lbl) {
			var lid = lbl.getAttribute('data-for');
			if(!document.querySelector('.SwiperSlideFields__mobile.is-docked[data-for="' + lid + '"]')) lbl.remove();
		});

		// The checklist stays in the left column of an open slide (default image and mobile image are in the area "Slide image")
		document.querySelectorAll('.SwiperSlideFields').forEach(function(card) {
			var list = card.querySelector('.SwiperChecklist');
			var target = list ? dockTarget(card) : null;
			if(!target) return;
			var id = card.getAttribute('data-id');
			var m2 = document.createElement('span');
			m2.className = 'SwiperChecklist__home';
			m2.hidden = true;
			m2.setAttribute('data-for', id);
			list.parentNode.insertBefore(m2, list);
			list.setAttribute('data-for', id);
			list.classList.add('is-docked');
			target.appendChild(list);
		});
	}

	function watchMobileBlocks() {
		if(window.MutationObserver) {
			new MutationObserver(function() { syncMobileBlocks(); }).observe(document.documentElement, {childList: true, subtree: true});
		}
		syncMobileBlocks();
	}
	if(document.body) watchMobileBlocks();
	else document.addEventListener('DOMContentLoaded', watchMobileBlocks);

	// Capture phase (third argument true): the core image/file JavaScript registers its own click
	// handlers on the same list and some of them stop the event before it would reach "document".
	// Scroll position at the moment the mouse went down (a click on "Remove icon" must not move the page)
	var lastDownY = null, iconResetBusy = false;
	document.addEventListener('pointerdown', function() { lastDownY = window.pageYOffset; }, true);

	document.addEventListener('click', function(e) {
		var target = e.target;
		if(!(target instanceof Element)) return;

		var tab = target.closest('.SwiperSlideFields__tab');
		if(tab) {
			e.preventDefault();
			activateLanguage(tab.closest('.SwiperSlideFields'), tab.getAttribute('data-lang'));
			return;
		}

		var replaceBtn = target.closest('.SwiperReplace__choose');
		if(replaceBtn) {
			e.preventDefault();
			chooseReplace(replaceBtn);
			return;
		}

		var choose = target.closest('.SwiperMobile__choose');
		if(choose) {
			e.preventDefault();
			chooseMobile(choose);
			return;
		}

		var bimgChoose = target.closest('.SwiperBImg__choose');
		if(bimgChoose) {
			e.preventDefault();
			chooseBlockImage(bimgChoose);
			return;
		}

		var iconChoose = target.closest('.SwiperIcon__choose');
		if(iconChoose) {
			e.preventDefault();
			toggleIconPicker(iconChoose.closest('.SwiperIcon'));
			return;
		}

		var iconClear = target.closest('.SwiperIcon__clear');
		if(iconClear) {
			e.preventDefault();
			var iconBox = (iconClear.closest('.SwiperStyling__group--icon') || iconClear.parentNode).querySelector('.SwiperIcon');
			if(!iconBox.getAttribute('data-empty-label')) iconBox.setAttribute('data-empty-label', 'Icon');
			// The settings below the icon hide themselves and the page may jump: scroll (smoothly) to the icon area of the button settings
			// Removing the icon also resets the icon settings of a button (the same as "Reset" of the area, which removes the icon too)
			var grpBtn = iconClear.closest('.SwiperStyling--buttons .SwiperStyling__group--icon');
			var rstBtn = grpBtn && grpBtn.querySelector('.SwiperStyling__groupreset[data-icon]');
			if(rstBtn && !iconResetBusy) {
				iconResetBusy = true;
				try { rstBtn.click(); } finally { iconResetBusy = false; }
			}
			setIcon(iconBox, '');
			setTimeout(function() {
				var g = iconBox.isConnected ? (iconBox.closest('.SwiperStyling__group--icon') || iconBox) : null;
				if(!g) {
					var all = document.querySelectorAll('.SwiperPreview__panel .SwiperStyling__group--icon');
					for(var n = 0; n < all.length && !g; n++) if(all[n].offsetWidth || all[n].offsetHeight) g = all[n];
				}
				if(!g) return;
				var y = g.getBoundingClientRect().top + window.pageYOffset - 110;
				var smooth = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
				window.scrollTo({ top: Math.max(0, y), left: 0, behavior: smooth ? 'smooth' : 'auto' });
			}, 150);
			return;
		}

		var addImage = target.closest('.SwiperImages__add');
		if(addImage) {
			e.preventDefault();
			var imgBox = addImage.closest('.SwiperImages');
			var nextImg = imgBox ? imgBox.querySelector('.SwiperImage[hidden]') : null;
			if(nextImg) {
				var builtImg = expandRow(nextImg);
				nextImg.hidden = false;
				if(builtImg) document.dispatchEvent(new CustomEvent('swiper:rowadded', {detail: {row: nextImg}}));
				document.dispatchEvent(new CustomEvent('swiper:imagesshown'));
			}
			if(imgBox && !imgBox.querySelector('.SwiperImage[hidden]')) addImage.closest('.SwiperImages__bar').hidden = true;
			return;
		}

		var addBlock = target.closest('.SwiperBlocks__add');
		if(addBlock) {
			e.preventDefault();
			showNextBlock(addBlock.closest('.SwiperSlideFields'));
			return;
		}

		var moveBlock = target.closest('.SwiperBlock__up, .SwiperBlock__down');
		if(moveBlock) {
			e.preventDefault();
			var mRow = moveBlock.closest('.SwiperBlock');
			var mUp = moveBlock.classList.contains('SwiperBlock__up');
			// The neighbour is the next shown text block in that direction (unused blocks are hidden)
			var other = mRow;
			do { other = mUp ? other.previousElementSibling : other.nextElementSibling; } while(other && (!other.classList.contains('SwiperBlock') || other.hidden));
			if(other) {
				document.dispatchEvent(new CustomEvent('swiper:swapblocks', {detail: {
					card: mRow.closest('.SwiperSlideFields'),
					a: 'blk' + mRow.getAttribute('data-block'), b: 'blk' + other.getAttribute('data-block')
				}}));
			}
			return;
		}

		var removeBlock = target.closest('.SwiperBlock__remove');
		if(removeBlock) {
			e.preventDefault();
			var blockRow = removeBlock.closest('.SwiperBlock');
			if(blockRow) clearBlock(blockRow.closest('.SwiperSlideFields'), blockRow.getAttribute('data-block'));
			return;
		}

		var add = target.closest('.SwiperButtons__add');
		if(add) {
			e.preventDefault();
			addRow(add.closest('.SwiperSlideFields__buttons'));
			return;
		}

		var row = target.closest('.SwiperButtons__row');
		if(!row) return;
		var box = row.closest('.SwiperSlideFields__buttons');

		if(target.closest('.SwiperButtons__remove')) {
			e.preventDefault();
			row.remove();
			updateAddState(box);
			numberRows(box);
		} else if(target.closest('.SwiperButtons__up')) {
			e.preventDefault();
			if(row.previousElementSibling) row.parentNode.insertBefore(row, row.previousElementSibling);
			numberRows(box);
		} else if(target.closest('.SwiperButtons__down')) {
			e.preventDefault();
			if(row.nextElementSibling) row.parentNode.insertBefore(row.nextElementSibling, row);
			numberRows(box);
		}
	}, true);

	/* ---------- Icons (elements ico1 ... ico20): add and remove rows ---------- */

	function updateIconAdd(box) {
		if(!box) return;
		var max = parseInt(box.getAttribute('data-max'), 10) || 20;
		var bar = box.querySelector('.SwiperIcons__bar');
		var full = box.querySelectorAll('.SwiperIcons__row').length >= max;
		if(bar) bar.hidden = full;
		var note = box.querySelector('.SwiperAddNote');
		if(note) note.hidden = !(full && (parseInt(box.getAttribute('data-cap'), 10) || 0) > max);
	}

	function addIconRow(box) {
		if(!box) return;
		var tpl = box.querySelector('template.SwiperIcons__template');
		var list = box.querySelector('.SwiperIcons__list');
		if(!tpl || !list) return;
		var max = parseInt(box.getAttribute('data-max'), 10) || 20;
		var used = {};
		list.querySelectorAll('.SwiperIcons__row').forEach(function(r) { used[r.getAttribute('data-n')] = true; });
		var n = 1;
		while(used[String(n)] && n <= max) n++;
		if(n > max) return;
		var holder = document.createElement('div');
		holder.innerHTML = tpl.innerHTML.replace(/__N__/g, String(n));
		var row = holder.firstElementChild;
		if(!row) return;
		var title = row.querySelector('.SwiperIcons__title');
		if(title) title.textContent = (row.getAttribute('data-fmt') || 'Icon %d').replace('%d', n);
		list.appendChild(row);
		updateIconAdd(box);
		var pick = row.querySelector('.SwiperIcon');
		if(pick) toggleIconPicker(pick); // the first thing to do with a new icon: choose it
	}

	document.addEventListener('click', function(e) {
		var t = e.target instanceof Element ? e.target : null;
		if(!t) return;
		var add = t.closest('.SwiperIcons__add');
		if(add) {
			e.preventDefault();
			addIconRow(add.closest('.SwiperSlideFields__icons'));
			return;
		}
		var rm = t.closest('.SwiperIcons__remove');
		if(rm) {
			e.preventDefault();
			var row = rm.closest('.SwiperIcons__row');
			var box = row && row.closest('.SwiperSlideFields__icons');
			if(row) row.remove();
			updateIconAdd(box);
			if(box) box.dispatchEvent(new Event('change', { bubbles: true }));
		}
	}, true);

	document.addEventListener('input', function(e) {
		var t = e.target instanceof Element ? e.target : null;
		if(!t) return;
		if(t.classList.contains('SwiperIcons__sw')) {
			var out = t.parentNode.querySelector('output');
			if(out) out.textContent = String(parseFloat(t.value));
		} else if(t.classList.contains('SwiperIcons__colorinput')) {
			var use = t.closest('.SwiperIcons__row').querySelector('.SwiperIcons__usetext');
			if(use) use.checked = false;
		}
	});

	document.addEventListener('change', function(e) {
		var target = e.target;
		if(target instanceof Element && target.classList.contains('SwiperButtons__linktype')) {
			var row = target.closest('.SwiperButtons__row, .SwiperIcons__row');
			if(row) row.setAttribute('data-link-type', target.value === 'page' ? 'page' : 'url');
		}
	});

	// Prevent Enter in the small inputs from submitting the whole page form
	document.addEventListener('keydown', function(e) {
		var target = e.target;
		if(e.key === 'Enter' && target instanceof Element && (target.closest('.SwiperSlideFields') || target.closest('.SwiperSlideFields__mobile')) && target.tagName === 'INPUT') {
			e.preventDefault();
		}
	});
})();

/**
 * Timeline of a text element: summary text and bar follow the inputs.
 */
(function() {
	'use strict';

	function val(box, suffix) {
		var input = box.querySelector('input[name$="_' + suffix + '"]');
		var v = input ? parseFloat(input.value) : 0;
		return isNaN(v) || v < 0 ? 0 : v;
	}

	function fmt(n) {
		return (Math.round(n * 10) / 10).toString();
	}

	function input(box, suffix) {
		return box.querySelector('input[name$="_' + suffix + '"]');
	}

	function setVal(box, suffix, n) {
		var el = input(box, suffix);
		if(!el) return;
		var v = fmt(Math.max(0, n));
		if(el.value === v) return;
		el.value = v;
		el.dispatchEvent(new Event('input', { bubbles: true }));
	}

	/** Make sure the bar has its two drag handles */
	function ensureHandles(bar) {
		if(bar.querySelector('.SwiperTl__h')) return;
		['start', 'end'].forEach(function(which) {
			var h = document.createElement('span');
			h.className = 'SwiperTl__h';
			h.setAttribute('data-h', which);
			h.tabIndex = 0;
			h.setAttribute('role', 'slider');
			bar.appendChild(h);
		});
		var ph = document.createElement('span');
		ph.className = 'SwiperTl__ph';
		bar.appendChild(ph);
		bar.removeAttribute('aria-hidden');
	}

	/** Time axis of a single bar: the same scale as the overview (autoplay time, at least 10 s without autoplay) */
	function boxMax(box) {
		var pv = box.closest('.SwiperPreview');
		var s = val(box, 's'), d = val(box, 'd');
		var auto = pv ? autoplaySeconds(pv) : 0;
		var m = auto ? Math.max(2, Math.ceil(auto)) : 10;
		m = Math.max(m, Math.ceil(s + d + (auto ? 0 : 1)));
		var ov = pv && pv.querySelector('.SwiperTlAll');
		if(ov && ov.__max) m = Math.max(m, ov.__max);
		return m;
	}

	/** Seconds scale below the bar */
	function drawRuler(box, bar, max) {
		var ruler = bar.nextElementSibling;
		if(!ruler || !ruler.classList.contains('SwiperTl__ruler')) {
			ruler = document.createElement('div');
			ruler.className = 'SwiperTl__ruler';
			ruler.setAttribute('aria-hidden', 'true');
			bar.parentNode.insertBefore(ruler, bar.nextSibling);
		}
		var pv = box.closest('.SwiperPreview');
		var auto = pv ? autoplaySeconds(pv) : 0;
		var key = max + '|' + auto;
		if(ruler.__key === key) return;
		ruler.__key = key;
		var step = max > 30 ? 10 : (max > 15 ? 5 : (max > 10 ? 2 : 1));
		var html = '';
		for(var k = 0; k <= max; k += step) html += '<em style="left:' + (k / max * 100) + '%">' + k + '</em>';
		ruler.innerHTML = html;
		var old = bar.querySelector('.SwiperTl__auto');
		if(old) old.remove();
		if(auto && auto <= max) {
			var mark = document.createElement('span');
			mark.className = 'SwiperTl__auto';
			mark.style.left = (auto / max * 100) + '%';
			mark.title = tlText(pv, 'auto', 'Autoplay: slide changes') + ' (' + fmt(auto) + ' s)';
			bar.appendChild(mark);
		}
	}

	function update(box) {
		var s = val(box, 's'), d = val(box, 'd');
		var inSel = box.querySelector('select[name$="_in"]'), outSel = box.querySelector('select[name$="_out"]');
		var active = s > 0 || d > 0 || (inSel && inSel.value) || (outSel && outSel.value);
		var sum = box.querySelector('.SwiperTl__sum');
		if(sum) {
			if(!active) sum.textContent = sum.getAttribute('data-always') || '';
			else if(d > 0) sum.textContent = fmt(s) + ' s \u2192 ' + fmt(s + d) + ' s';
			else sum.textContent = '\u2265 ' + fmt(s) + ' s';
		}
		var bar = box.querySelector('.SwiperTl__bar');
		var seg = bar && bar.querySelector('i');
		if(!seg) return;
		ensureHandles(bar);
		var max = box.__max || boxMax(box);
		drawRuler(box, bar, max);
		var end = d > 0 ? s + d : max;
		seg.style.left = (s / max * 100) + '%';
		seg.style.width = (Math.max(end - s, 0) / max * 100) + '%';
		seg.classList.toggle('is-open', d <= 0);
		bar.classList.toggle('is-off', !active);
		var hs = bar.querySelector('[data-h="start"]'), he = bar.querySelector('[data-h="end"]');
		hs.style.left = (s / max * 100) + '%';
		he.style.left = (end / max * 100) + '%';
		hs.setAttribute('data-tip', fmt(s) + ' s');
		he.setAttribute('data-tip', d > 0 ? fmt(s + d) + ' s' : '\u221e');
		hs.setAttribute('aria-valuenow', fmt(s));
		he.setAttribute('aria-valuenow', d > 0 ? fmt(s + d) : '');
		hs.setAttribute('aria-label', 'Start');
		he.setAttribute('aria-label', 'End');
	}

	function refresh(box) {
		update(box);
		refreshOverview(box.closest('.SwiperPreview'));
		update(box); // the overview may have changed the scale
	}

	/** Drag the start / end handle or the whole segment; times snap to 0.1 s */
	function startDrag(e) {
		var target = e.target;
		var bar = target.closest && target.closest('.SwiperTl__bar');
		if(!bar || (e.button !== undefined && e.button !== 0)) return;
		var mode = target.getAttribute && target.getAttribute('data-h');
		if(!mode) {
			if(target.tagName !== 'I') return;
			mode = 'move';
		}
		var box = bar.closest('.SwiperTl');
		var s0 = val(box, 's'), d0 = val(box, 'd');
		var max = boxMax(box);
		box.__max = max;
		bar.classList.add('is-drag');
		var rect = bar.getBoundingClientRect();
		var grab = (e.clientX - rect.left) / rect.width * max - s0; // offset inside the segment (move)
		e.preventDefault();
		try { target.setPointerCapture(e.pointerId); } catch(err) {}

		function snap(n) { return Math.round(n * 10) / 10; }
		function move(ev) {
			var pos = snap(Math.max(0, Math.min(max, (ev.clientX - rect.left) / rect.width * max)));
			var open = d0 <= 0;
			if(mode === 'start') {
				var end = open ? max : s0 + d0;
				var s = Math.min(pos, open ? max - 0.1 : end - 0.1);
				setVal(box, 's', s);
				if(!open) setVal(box, 'd', end - s);
			} else if(mode === 'end') {
				var s1 = val(box, 's');
				if(pos >= max - 0.05) setVal(box, 'd', 0);
				else setVal(box, 'd', Math.max(0.1, pos - s1));
			} else {
				var len = open ? 0 : d0;
				setVal(box, 's', Math.max(0, Math.min(max - len - (open ? 0.1 : 0), snap(pos - grab))));
			}
			update(box);
		}
		function up() {
			target.removeEventListener('pointermove', move);
			target.removeEventListener('pointerup', up);
			target.removeEventListener('pointercancel', up);
			bar.classList.remove('is-drag');
			box.__max = 0;
			update(box);
		}
		target.addEventListener('pointermove', move);
		target.addEventListener('pointerup', up);
		target.addEventListener('pointercancel', up);
	}

	document.addEventListener('pointerdown', startDrag);

	// Keyboard: arrow keys on a handle move it by 0.1 s (Shift: 1 s)
	document.addEventListener('keydown', function(e) {
		var h = e.target.closest && e.target.closest('.SwiperTl__h');
		if(!h || (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight')) return;
		e.preventDefault();
		var box = h.closest('.SwiperTl');
		var step = (e.shiftKey ? 1 : 0.1) * (e.key === 'ArrowRight' ? 1 : -1);
		var s = val(box, 's'), d = val(box, 'd');
		if(h.getAttribute('data-h') === 'start') {
			var ns = Math.max(0, s + step);
			if(d > 0) { ns = Math.min(ns, s + d - 0.1); setVal(box, 'd', s + d - ns); }
			setVal(box, 's', ns);
		} else {
			setVal(box, 'd', d > 0 ? Math.max(0, d + step) : (step > 0 ? 0 : Math.max(0.1, 10 - s + step)));
		}
		update(box);
	});

	/* ---------- Overview of all elements on one axis + play ---------- */

	function readTl(box) {
		var sel = function(sfx) { var e = box.querySelector('select[name$="_' + sfx + '"]'); return e ? e.value : ''; };
		var s = val(box, 's'), d = val(box, 'd'), t = val(box, 't') || 600;
		var inA = sel('in'), outA = sel('out');
		if(!(s > 0 || d > 0 || inA || outA)) return null;
		var name = (input(box, 's').name.match(/_(blk\d+|btn\d+|img\d+|ico\d+)_s$/) || [])[1];
		var row = tlRow(box);
		var label = row && row.getAttribute('data-label'); // "Text 1", "Button 1"
		return {
			name: name, s: s, d: d, t: t, inA: inA, outA: outA,
			label: label || name
		};
	}

	/** The settings row of the element a timeline belongs to (the timelines sit below the preview, not in the row) */
	function tlRow(box) {
		var row = box.closest('.SwiperPreview__bgrow');
		if(row) return row;
		var pv = box.closest('.SwiperPreview');
		var n = box.getAttribute('data-el');
		return pv && n ? pv.querySelector('.SwiperPreview__bgrow[data-el="' + n + '"]') : null;
	}

	function collect(preview) {
		var list = [];
		preview.querySelectorAll('.SwiperTl').forEach(function(box) {
			var row = tlRow(box);
			if(row && (row.hidden || row.style.display === 'none')) return; // text block or button that does not exist
			var tl = readTl(box);
			if(tl) list.push(tl);
		});
		return list;
	}

	function tlText(preview, key, fallback) {
		if(!preview.__tlText) {
			try { preview.__tlText = JSON.parse(preview.getAttribute('data-tl-text') || '{}'); } catch(e) { preview.__tlText = {}; }
		}
		return preview.__tlText[key] || fallback;
	}

	function autoplaySeconds(preview) {
		var a = parseFloat(preview.getAttribute('data-autoplay'));
		return isNaN(a) || a <= 0 ? 0 : a;
	}

	function scaleMax(list, auto) {
		// With autoplay the scale is exactly the time a slide is shown (the autoplay delay of the field); the axis only
		// grows when a timeline reaches past it, so the warnings can show it. Without autoplay: at least 10 seconds.
		var m = auto ? Math.max(2, Math.ceil(auto)) : 10;
		list.forEach(function(t) { m = Math.max(m, Math.ceil(t.s + t.d + (auto ? 0 : 1))); });
		return m;
	}

	function playLength(list) {
		var len = 2;
		list.forEach(function(t) {
			var end = t.d > 0 ? t.s + t.d + (t.outA ? t.t / 1000 : 0) : t.s + t.t / 1000 + 1.5;
			len = Math.max(len, end + 0.3);
		});
		return len;
	}

	function overviewFor(preview) {
		var ov = preview.querySelector('.SwiperTlAll');
		if(ov) return ov;
		var anchor = preview.querySelector('.SwiperPreview__main') || preview.querySelector('.SwiperPreview__frame') || preview.querySelector('.SwiperPreview__panel');
		if(!anchor) return null;
		ov = document.createElement('div');
		ov.className = 'SwiperTlAll';
		ov.innerHTML = '<div class="SwiperTlAll__titlerow"><span class="SwiperTlAll__title"></span></div><div class="SwiperTlAll__head"><button type="button" class="SwiperTlAll__play" aria-pressed="false">' +
			'<span class="SwiperTlAll__icon" aria-hidden="true"></span><span class="SwiperTlAll__playlabel"></span></button>' +
			'<button type="button" class="SwiperTlAll__pause" disabled><span class="SwiperTlAll__pauseicon" aria-hidden="true"></span><span class="SwiperTlAll__pauselabel"></span></button>' +
			'<span class="SwiperTlAll__title"></span><span class="SwiperTlAll__time">0.0 s</span></div>' +
			'<p class="SwiperTlAll__drag"></p>' +
			'<div class="SwiperTlAll__rows"></div>' +
			'<div class="SwiperTlAll__tools"><label class="SwiperTlAll__step"><span></span><input type="number" min="0" max="10" step="0.1" value="0.5"><em>s</em></label>' +
			'<button type="button" class="SwiperTlAll__stagger"></button></div>' +
			'<p class="SwiperTlAll__hint"></p>' +
			'<div class="SwiperTlAll__reset"><button type="button" class="SwiperTlAll__clear"></button></div>' +
			'<p class="SwiperTlAll__warn" hidden></p>';
		// Checkbox "Disable all animations in the mobile view" (rendered by the server, shown in the mobile view only)
		var nomAll = preview.querySelector('.SwiperTlAll__nomAll');
		if(nomAll) {
			ov.insertBefore(nomAll, ov.querySelector('.SwiperTlAll__head'));
			var nomHint = preview.querySelector('.SwiperTlAll__nomAllHint');
			if(nomHint) ov.insertBefore(nomHint, ov.querySelector('.SwiperTlAll__head'));
			var nomIn = nomAll.querySelector('input');
			var syncNom = function() { ov.classList.toggle('is-nomall', !!nomIn.checked); };
			nomIn.addEventListener('change', syncNom);
			syncNom();
		}
		ov.querySelector('.SwiperTlAll__playlabel').textContent = tlText(preview, 'play', 'Play');
		ov.querySelector('.SwiperTlAll__drag').textContent = tlText(preview, 'dragInfo', 'Drag a bar to move it. Drag its start or end to change the start or end time.');
		ov.querySelector('.SwiperTlAll__pauselabel').textContent = tlText(preview, 'pause', 'Pause');
		ov.querySelector('.SwiperTlAll__title').textContent = tlText(preview, 'title', 'Timeline overview');
		ov.querySelector('.SwiperTlAll__step span').textContent = tlText(preview, 'step', 'Step');
		ov.querySelector('.SwiperTlAll__stagger').textContent = tlText(preview, 'stagger', 'Stagger blocks');
		ov.querySelector('.SwiperTlAll__hint').textContent = tlText(preview, 'staggerInfo', 'Stagger blocks: every text and button appears one after another with a fade-in. The step is the pause between two elements.');
		ov.querySelector('.SwiperTlAll__clear').textContent = tlText(preview, 'clear', 'Clear all');
		ov.querySelector('.SwiperTlAll__clear').title = tlText(preview, 'clearInfo', 'Removes the timelines of all elements (all texts and buttons) at once.');
		// directly below the preview, above the settings panel
		var panel = preview.querySelector('.SwiperPreview__panel');
		if(panel && panel.parentNode) panel.parentNode.insertBefore(ov, panel);
		else anchor.parentNode.insertBefore(ov, anchor.nextSibling);
		return ov;
	}

	function refreshOverview(preview) {
		if(!preview) return;
		var ov = overviewFor(preview);
		if(!ov) return;
		var list = collect(preview);
		var auto = autoplaySeconds(preview);
		var rows = ov.querySelector('.SwiperTlAll__rows');
		var play = ov.querySelector('.SwiperTlAll__play');
		var warn = ov.querySelector('.SwiperTlAll__warn');
		play.disabled = list.length === 0;
		var pauseBtn = ov.querySelector('.SwiperTlAll__pause');
		if(pauseBtn) pauseBtn.disabled = ov.__playing !== true;
		ov.classList.toggle('is-empty', list.length === 0);
		if(!list.length) {
			stopPlay(preview);
			rows.innerHTML = '<p class="SwiperTlAll__empty"></p>';
			rows.querySelector('p').textContent = tlText(preview, 'empty', 'No timelines yet.');
			warn.hidden = true;
			preview.querySelectorAll('.SwiperTl__sum').forEach(function(e) { e.classList.remove('is-warn'); });
			return;
		}
		var max = ov.__freezeMax || scaleMax(list, auto); // the scale stays while a bar is dragged
		var step = max > 30 ? 10 : (max > 15 ? 5 : (max > 10 ? 2 : 1));
		var html = '<div class="SwiperTlAll__row SwiperTlAll__ruler"><span></span><span class="SwiperTlAll__track">';
		for(var k = 0; k <= max; k += step) html += '<em style="left:' + (k / max * 100) + '%">' + k + '</em>';
		html += '</span></div>';
		var problems = [];
		list.forEach(function(t) {
			var end = t.d > 0 ? t.s + t.d : max;
			var late = auto && t.d > 0 && t.s + t.d > auto && t.s < auto;
			var never = auto && t.s >= auto;
			if(never) problems.push(t.label + ' ' + tlText(preview, 'never', 'would only appear after the slide has changed'));
			else if(late) problems.push(t.label + ' ' + tlText(preview, 'late', 'is still visible when the slide changes'));
			t.warn = !!(late || never);
			html += '<div class="SwiperTlAll__row' + (t.warn ? ' is-warn' : '') + '" data-name="' + t.name + '"><span class="SwiperTlAll__name"></span><span class="SwiperTlAll__track"><i class="' + (t.d > 0 ? '' : 'is-open') +
				'" style="left:' + (t.s / max * 100) + '%;width:' + (Math.max(end - t.s, 0.2) / max * 100) + '%"><b class="SwiperTlAll__hs"></b><b class="SwiperTlAll__he"></b></i></span></div>';
		});
		if(auto) html += '<span class="SwiperTlAll__auto" style="--a:' + (auto / max) + '" title="' + (tlText(preview, 'auto', 'Autoplay: slide changes') + ' (' + fmt(auto) + ' s)').replace(/"/g, '') + '"></span>';
		html += '<span class="SwiperTlAll__ph"></span>';
		rows.innerHTML = html;
		var names = rows.querySelectorAll('.SwiperTlAll__name');
		list.forEach(function(t, i) { names[i].textContent = t.label; });
		ov.__max = max;
		warn.hidden = problems.length === 0;
		warn.textContent = problems.length ? '\u26A0 ' + problems.join(' \u00B7 ') : '';
		// Mark the summary pill of the affected cards
		var byName = {};
		list.forEach(function(t) { byName[t.name] = t; });
		preview.querySelectorAll('.SwiperTl').forEach(function(box) {
			var sIn = input(box, 's'), m = sIn && sIn.name.match(/_(blk\d+|btn\d+|img\d+|ico\d+)_s$/);
			var sum = box.querySelector('.SwiperTl__sum');
			if(sum) sum.classList.toggle('is-warn', !!(m && byName[m[1]] && byName[m[1]].warn));
		});
	}

	/* Play: run the timelines in the preview iframe (same CSS animations as on the website) */
	function previewDoc(preview) {
		var frame = preview.querySelector('.SwiperPreview__iframe');
		try { return frame && frame.contentDocument; } catch(e) { return null; }
	}

	function resetPlay(doc) {
		if(!doc) return;
		var slide = doc.querySelector('.swiper-slide');
		if(slide) slide.classList.remove('swiper-slide-active');
		doc.querySelectorAll('.swiper-tl').forEach(function(el) {
			el.classList.remove('swiper-tl');
			el.style.removeProperty('animation-play-state');
			['--sw-s', '--sw-e', '--sw-ti', '--sw-to', '--sw-in', '--sw-out', '--sw-tin', '--sw-tid', '--sw-tdl'].forEach(function(v) { el.style.removeProperty(v); });
		});
	}

	function stopPlay(preview) {
		var ov = preview && preview.querySelector('.SwiperTlAll');
		if(!ov || !ov.__playing) return;
		ov.__playing = false;
		cancelAnimationFrame(ov.__raf);
		resetPlay(previewDoc(preview));
		var btn = ov.querySelector('.SwiperTlAll__play');
		btn.setAttribute('aria-pressed', 'false');
		btn.querySelector('.SwiperTlAll__playlabel').textContent = tlText(preview, 'play', 'Play');
		ov.querySelector('.SwiperTlAll__pause').disabled = true;
		ov.style.removeProperty('--p');
		preview.classList.remove('is-playing');
		preview.style.removeProperty('--p');
		ov.querySelector('.SwiperTlAll__ph').style.display = '';
		ov.querySelector('.SwiperTlAll__time').textContent = '0.0 s';
	}

	function startPlay(preview) {
		var ov = overviewFor(preview), doc = previewDoc(preview);
		if(!ov || !doc) return;
		var list = collect(preview);
		if(!list.length) return;
		resetPlay(doc);
		list.forEach(function(t) {
			var el = doc.querySelector('.swiper-slide__block[data-el="' + t.name + '"], .swiper-slide__buttons[data-el="' + t.name + '"]') || doc.querySelector('[data-el="' + t.name + '"]');
			if(!el) return;
			// Mobile view: elements with "Disable animation" just stay visible
			var fields = preview.closest('.SwiperSlideFields');
			var off = preview.querySelector('details.SwiperTl[data-el="' + t.name + '"] .SwiperTl__nom input');
			if(fields && fields.getAttribute('data-sw-view') === 'mobile' && ((off && off.checked) || ov.classList.contains('is-nomall'))) return;
			el.classList.add('swiper-tl');
			var f = function(n) { return (Math.round(n * 10) / 10) + 's'; };
			el.style.setProperty('--sw-s', f(t.s));
			el.style.setProperty('--sw-in', 'sw-in-' + (t.inA || 'none'));
			el.style.setProperty('--sw-ti', t.inA ? t.t + 'ms' : '1ms');
			if(t.d > 0) {
				el.style.setProperty('--sw-out', 'sw-out-' + (t.outA || 'none'));
				el.style.setProperty('--sw-to', t.outA ? t.t + 'ms' : '1ms');
				el.style.setProperty('--sw-e', f(t.s + t.d));
			} else {
				el.style.setProperty('--sw-out', 'sw-keep');
				el.style.setProperty('--sw-to', '1ms');
				el.style.setProperty('--sw-e', '0s');
			}
			// Text effect (Styling > Text effects): the text starts when the box has appeared
			var fxIn = fields && fields.querySelector('input[data-txfx]'), fxAll = {};
			try { fxAll = JSON.parse(fxIn && fxIn.value || '{}') || {}; } catch(err) { fxAll = {}; }
			if(fxAll[t.name] && fxAll[t.name].fx) {
				el.style.setProperty('--sw-tin', 'sw-in-' + fxAll[t.name].fx);
				el.style.setProperty('--sw-tid', (fxAll[t.name].t || 800) + 'ms');
				el.style.setProperty('--sw-tdl', f(t.s + (t.inA ? t.t / 1000 : 0)));
			}
		});
		var slide = doc.querySelector('.swiper-slide');
		if(!slide) return;
		void slide.offsetWidth; // restart the animations
		slide.classList.add('swiper-slide-active');
		// With autoplay the run lasts as long as the slide is shown on the website, otherwise until the last animation is done
		var auto = autoplaySeconds(preview);
		var total = auto ? Math.max(playLength(list), auto) : playLength(list), max = ov.__max || 10, t0 = performance.now();
		ov.__playing = true;
		var btn = ov.querySelector('.SwiperTlAll__play');
		btn.setAttribute('aria-pressed', 'true');
		btn.querySelector('.SwiperTlAll__playlabel').textContent = tlText(preview, 'stop', 'Stop');
		var ph = ov.querySelector('.SwiperTlAll__ph'), time = ov.querySelector('.SwiperTlAll__time');
		ph.style.display = 'block';
		preview.classList.add('is-playing');
		ov.querySelector('.SwiperTlAll__pause').disabled = false;
		// The clock adds up the running time, so a pause keeps the position and "Play" goes on from there
		ov.__base = 0;
		ov.__t0 = t0;
		ov.__tick = function(now) {
			if(ov.__playing !== true) return;
			var sec = ov.__base + (now - ov.__t0) / 1000;
			ov.style.setProperty('--p', Math.min(sec / max, 1));
			preview.style.setProperty('--p', Math.min(sec / max, 1));
			time.textContent = fmt(Math.min(sec, total)) + ' s';
			if(sec >= total) {
				// leave the final state visible for a moment, then reset
				setTimeout(function() { stopPlay(preview); }, 600);
				ov.__playing = 'ending';
				ov.querySelector('.SwiperTlAll__pause').disabled = true;
				return;
			}
			ov.__raf = requestAnimationFrame(ov.__tick);
		};
		ov.__tick(t0);
	}

	/* Pause: freezes the animations and the time where they are */
	function pausePlay(preview) {
		var ov = preview && preview.querySelector('.SwiperTlAll');
		if(!ov || ov.__playing !== true) return;
		ov.__base += (performance.now() - ov.__t0) / 1000;
		cancelAnimationFrame(ov.__raf);
		ov.__playing = 'paused';
		var doc = previewDoc(preview);
		if(doc) doc.querySelectorAll('.swiper-tl').forEach(function(el) { el.style.setProperty('animation-play-state', 'paused'); });
		var btn = ov.querySelector('.SwiperTlAll__play');
		btn.setAttribute('aria-pressed', 'false');
		btn.querySelector('.SwiperTlAll__playlabel').textContent = tlText(preview, 'play', 'Play');
		ov.querySelector('.SwiperTlAll__pause').disabled = true;
	}

	/* "Play" after a pause: goes on from the paused position */
	function resumePlay(preview) {
		var ov = preview && preview.querySelector('.SwiperTlAll');
		if(!ov || ov.__playing !== 'paused') return;
		var doc = previewDoc(preview);
		if(doc) doc.querySelectorAll('.swiper-tl').forEach(function(el) { el.style.removeProperty('animation-play-state'); });
		ov.__playing = true;
		ov.__t0 = performance.now();
		var btn = ov.querySelector('.SwiperTlAll__play');
		btn.setAttribute('aria-pressed', 'true');
		btn.querySelector('.SwiperTlAll__playlabel').textContent = tlText(preview, 'stop', 'Stop');
		ov.querySelector('.SwiperTlAll__pause').disabled = false;
		ov.__tick(ov.__t0);
	}

	document.addEventListener('click', function(e) {
		var btn = e.target.closest && e.target.closest('.SwiperTlAll__play');
		if(!btn) return;
		e.preventDefault();
		var preview = btn.closest('.SwiperPreview'), ov = btn.closest('.SwiperTlAll');
		if(ov.__playing === true) stopPlay(preview);
		else if(ov.__playing === 'paused') resumePlay(preview);
		else if(!ov.__playing) startPlay(preview);
	});

	document.addEventListener('click', function(e) {
		var btn = e.target.closest && e.target.closest('.SwiperTlAll__pause');
		if(!btn) return;
		e.preventDefault();
		pausePlay(btn.closest('.SwiperPreview'));
	});

	/* Drag the bars of the overview: start handle, end handle or the whole bar (like the bar in the card of the element) */
	document.addEventListener('pointerdown', function(e) {
		var target = e.target;
		var seg = target.closest && target.closest('.SwiperTlAll__track > i');
		if(!seg || (e.button !== undefined && e.button !== 0)) return;
		var ov = seg.closest('.SwiperTlAll'), preview = seg.closest('.SwiperPreview');
		if(!ov || !preview || ov.__playing) return;
		var name = seg.closest('.SwiperTlAll__row').getAttribute('data-name');
		var box = null;
		preview.querySelectorAll('.SwiperTl').forEach(function(b) {
			var sIn = input(b, 's');
			if(sIn && sIn.name.match(/_(blk\d+|btn\d+|img\d+|ico\d+)_s$/) && RegExp.$1 === name) box = b;
		});
		if(!box) return;
		var mode = target.classList.contains('SwiperTlAll__hs') ? 'start' : (target.classList.contains('SwiperTlAll__he') ? 'end' : 'move');
		var rect = seg.parentNode.getBoundingClientRect();
		var max = ov.__max || 10;
		var s0 = val(box, 's'), d0 = val(box, 'd');
		var grab = (e.clientX - rect.left) / rect.width * max - s0;
		var holder = ov.querySelector('.SwiperTlAll__rows'); // stays when the rows are redrawn
		ov.__freezeMax = max;
		ov.classList.add('is-drag');
		e.preventDefault();
		try { holder.setPointerCapture(e.pointerId); } catch(err) {}

		function snap(n) { return Math.round(n * 10) / 10; }
		function move(ev) {
			var pos = snap(Math.max(0, Math.min(max, (ev.clientX - rect.left) / rect.width * max)));
			var open = d0 <= 0;
			if(mode === 'start') {
				var end = open ? max : s0 + d0;
				var st = Math.min(pos, end - 0.1);
				setVal(box, 's', st);
				if(!open) setVal(box, 'd', end - st);
			} else if(mode === 'end') {
				var s1 = val(box, 's');
				if(pos >= max - 0.05) setVal(box, 'd', 0);
				else setVal(box, 'd', Math.max(0.1, pos - s1));
			} else {
				var len = open ? 0 : d0;
				setVal(box, 's', Math.max(0, Math.min(max - len - (open ? 0.1 : 0), snap(pos - grab))));
			}
			update(box);
		}
		function up() {
			holder.removeEventListener('pointermove', move);
			holder.removeEventListener('pointerup', up);
			holder.removeEventListener('pointercancel', up);
			delete ov.__freezeMax;
			ov.classList.remove('is-drag');
			update(box);
			refreshOverview(preview);
		}
		holder.addEventListener('pointermove', move);
		holder.addEventListener('pointerup', up);
		holder.addEventListener('pointercancel', up);
	});

	/* Stagger all blocks one after another / clear all timelines */
	function visibleBoxes(preview) {
		var boxes = [];
		preview.querySelectorAll('.SwiperTl').forEach(function(box) {
			var row = tlRow(box);
			if(!row || row.style.display === 'none') return;
			boxes.push(box);
		});
		return boxes;
	}

	function fire(el, type) {
		el.dispatchEvent(new Event(type, { bubbles: true }));
	}

	document.addEventListener('click', function(e) {
		var st = e.target.closest && e.target.closest('.SwiperTlAll__stagger');
		var cl = e.target.closest && e.target.closest('.SwiperTlAll__clear');
		if(!st && !cl) return;
		e.preventDefault();
		var preview = (st || cl).closest('.SwiperPreview');
		stopPlay(preview);
		var step = parseFloat(preview.querySelector('.SwiperTlAll__step input').value);
		if(isNaN(step) || step < 0) step = 0.5;
		visibleBoxes(preview).forEach(function(box, i) {
			var inSel = box.querySelector('select[name$="_in"]'), outSel = box.querySelector('select[name$="_out"]');
			if(st) {
				setVal(box, 's', Math.round(i * step * 10) / 10);
				if(inSel && !inSel.value) { inSel.value = 'fade'; fire(inSel, 'change'); }
				var det = box.closest('details') || box;
				if(det.tagName === 'DETAILS') det.open = true;
			} else {
				setVal(box, 's', 0);
				setVal(box, 'd', 0);
				if(inSel && inSel.value) { inSel.value = ''; fire(inSel, 'change'); }
				if(outSel && outSel.value) { outSel.value = ''; fire(outSel, 'change'); }
			}
			update(box);
		});
		refreshOverview(preview);
	});

	document.addEventListener('click', function(e) {
		var rb = e.target.closest && e.target.closest('.SwiperTl__reset');
		if(!rb) return;
		e.preventDefault();
		var box = rb.closest('.SwiperTl');
		stopPlay(box.closest('.SwiperPreview'));
		['in', 'out'].forEach(function(n) {
			var sel = box.querySelector('select[name$="_' + n + '"]');
			if(sel && sel.value) { sel.value = ''; fire(sel, 'change'); }
		});
		setVal(box, 's', 0);
		setVal(box, 'd', 0);
		var t = input(box, 't');
		if(t && t.value !== '600') { t.value = '600'; fire(t, 'input'); }
		update(box);
		refreshOverview(box.closest('.SwiperPreview'));
	});

	// A file is dragged over the page: the images of the edit panels show a drop frame (see CSS, html.SwiperFileDrag)
	(function() {
		var depth = 0, root = document.documentElement;
		function hasFiles(e) {
			var t = e.dataTransfer && e.dataTransfer.types;
			if(!t) return false;
			for(var i = 0; i < t.length; i++) if(t[i] === 'Files') return true;
			return false;
		}
		function off() { depth = 0; root.classList.remove('SwiperFileDrag'); }
		document.addEventListener('dragenter', function(e) {
			if(!hasFiles(e)) return;
			depth++;
			root.classList.add('SwiperFileDrag');
		});
		document.addEventListener('dragleave', function(e) {
			if(!hasFiles(e)) return;
			depth = Math.max(0, depth - 1);
			if(!depth) off();
		});
		document.addEventListener('drop', off, true);
		document.addEventListener('dragend', off, true);
	})();

	function updateAll() {
		document.querySelectorAll('.SwiperTl').forEach(update);
		document.querySelectorAll('.SwiperPreview').forEach(function(pv) { if(pv.querySelector('.SwiperTl')) refreshOverview(pv); });
	}

	['input', 'change'].forEach(function(type) {
		document.addEventListener(type, function(e) {
			var box = e.target.closest && e.target.closest('.SwiperTl');
			if(box) {
				var pv = box.closest('.SwiperPreview');
				stopPlay(pv);
				refresh(box);
			}
		});
	});

	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', updateAll);
	else updateAll();
	window.addEventListener('load', updateAll);
	// Slides added after an AJAX upload
	// (the script may run in <head>, where there is no body yet: observe the document element)
	if(window.MutationObserver) new MutationObserver(function(list) {
		for(var i = 0; i < list.length; i++) {
			for(var j = 0; j < list[i].addedNodes.length; j++) {
				var n = list[i].addedNodes[j];
				if(n.nodeType === 1 && (n.matches('.SwiperTl') || n.querySelector('.SwiperTl'))) { updateAll(); return; }
			}
		}
	}).observe(document.documentElement, { childList: true, subtree: true });
})();

/**
 * Overlay darkness slider: show the value next to the label.
 */
(function() {
	'use strict';
	document.addEventListener('input', function(e) {
		var range = e.target.closest && e.target.closest('.SwiperOverlay__range');
		if(!range) return;
		var out = range.closest('.SwiperOverlay').querySelector('.SwiperOverlay__value');
		if(out) out.textContent = range.value + '%';
	});
})();

/**
 * Accordion: in the list view ("edit all") every slide is closed until its header is clicked.
 * The header (arrow, title, state) is added in front of the slide's data; a slide that was just
 * uploaded starts open. CSS hides everything else of a closed slide (see "Accordion" in the CSS).
 */
(function() {
	'use strict';
	var NS = window.SwiperSliderModule = window.SwiperSliderModule || {};

	var CHEVRON = '<i class="fa fa-fw fa-angle-down" aria-hidden="true"></i>';
	var GRIP = '<span class="SwiperItem__dots" aria-hidden="true"></span>';
	var CHECK = '<i class="fa fa-fw fa-check" aria-hidden="true"></i>';

	function setOpen(item, open, exclusive) {
		// Opening a slide by hand closes the others of the list; the opened one stays where it is on the screen
		if(open && exclusive) {
			var top = item.getBoundingClientRect().top;
			var list = item.closest('.gridImages') || item.parentNode;
			list.querySelectorAll('.gridImage.SwiperItem--open').forEach(function(other) {
				if(other !== item) setOpen(other, false);
			});
			var shift = item.getBoundingClientRect().top - top;
			if(shift) window.scrollBy(0, shift);
		}
		var head = item.querySelector('.SwiperItem__head');
		item.classList.toggle('SwiperItem--open', open);
		if(head) head.setAttribute('aria-expanded', open ? 'true' : 'false');
		if(NS.picDock) { try { NS.picDock(item, open); } catch(e) { if(window.console) console.error('SwiperSlider pic:', e); } }
		if(!open) { updateTitle(item); syncThumb(item); }
		// Previews and editors measure themselves: tell them that the slide is visible now
		if(open) window.dispatchEvent(new Event('resize'));
	}

	/** The thumbnail of the closed row: the same picture as the core shows, as a rectangle of one size */
	function syncThumb(item) {
		var img = item.querySelector('.gridImage__overflow img');
		var box = item.querySelector('.SwiperItem__thumb');
		if(!img || !box) return;
		var src = img.currentSrc || img.getAttribute('src') || '';
		if(box.getAttribute('data-src') === src) return;
		box.setAttribute('data-src', src);
		box.style.backgroundImage = src ? 'url("' + src.replace(/"/g, '%22') + '")' : '';
	}

	/** Header text: the first text block of the first language while it is typed, else what the server sent */
	function updateTitle(item) {
		var fields = item.querySelector('.SwiperSlideFields');
		var el = item.querySelector('.SwiperItem__head .SwiperItem__title');
		if(!fields || !el) return;
		var text = '';
		var lang = fields.querySelector('.SwiperSlideFields__lang');
		if(lang) {
			lang.querySelectorAll('textarea').forEach(function(ta) {
				if(text) return;
				var html = ta.value;
				if(window.CKEDITOR && CKEDITOR.instances && ta.id && CKEDITOR.instances[ta.id]) {
					try { html = CKEDITOR.instances[ta.id].getData(); } catch(e) {}
				}
				var tmp = document.createElement('div');
				tmp.innerHTML = String(html || '').replace(/<br\s*\/?>|<\/p>/gi, ' ');
				var t = (tmp.textContent || '').replace(/\s+/g, ' ').trim();
				if(t) text = t.length > 90 ? t.slice(0, 90) + '…' : t;
			});
		}
		if(text) el.textContent = text;
	}

	/** A visible label above the alt text field (above the language tabs, which the core builds a bit later) */
	function addAltLabel(data, text) {
		if(!text) return;
		function place() {
			var first = data.querySelector('.InputfieldFileDescription');
			if(!first) return;
			var anchor = first, prev = first.previousElementSibling;
			if(prev && prev.tagName === 'UL') anchor = prev;
			var label = data.querySelector('.SwiperAltLabel');
			if(!label) {
				label = document.createElement('div');
				label.className = 'SwiperAltLabel';
				label.textContent = text;
			}
			if(label.nextElementSibling !== anchor) anchor.parentNode.insertBefore(label, anchor);
		}
		place();
		[300, 1000, 2500].forEach(function(ms) { setTimeout(place, ms); });
	}


	/* Published switch: a draft slide hides all its settings (CSS: .SwiperItem--draft) and shows a badge in the row */
	function syncPublished(fields, headEl) {
		var cb = fields.querySelector('.SwiperSlideFields__published input[type="checkbox"]') || document.querySelector('.SwiperSlideFields__published[data-for="' + fields.getAttribute('data-id') + '"] input[type="checkbox"]');
		if(!cb) return;
		var on = cb.checked;
		fields.setAttribute('data-published', on ? '1' : '0');
		var item = fields.closest('.gridImage') || fields.closest('[data-sw-acc]');
		if(!item) return;
		item.classList.toggle('SwiperItem--draft', !on);
		// Thumbnail view: label "Unpublished" on the (faded) image
		var pic = item.querySelector('.gridImage__overflow');
		var lab = pic && pic.querySelector('.SwiperDraftLabel');
		if(on && lab) lab.parentNode.removeChild(lab);
		if(!on && pic && !lab) {
			lab = document.createElement('span');
			lab.className = 'SwiperDraftLabel';
			lab.textContent = fields.getAttribute('data-unpublished') || 'Unpublished';
			pic.appendChild(lab);
		}
		var head = headEl || item.querySelector('.SwiperItem__head');
		if(!head) return;
		var badge = head.querySelector('.SwiperItem__badge');
		if(on && badge) badge.parentNode.removeChild(badge);
		if(!on && !badge) {
			badge = document.createElement('span');
			badge.className = 'SwiperItem__badge';
			badge.textContent = fields.getAttribute('data-unpublished') || 'Unpublished';
			head.insertBefore(badge, head.querySelector('.SwiperItem__chev'));
		}
	}
	// All slides (also in the thumbnail view, where there is no accordion row): faded image + label when unpublished
	var pubTimer = 0;
	function scanPublished() {
		document.querySelectorAll('.SwiperSlideFields').forEach(function(f) { syncPublished(f); });
	}
	function schedulePublished() {
		clearTimeout(pubTimer);
		pubTimer = setTimeout(scanPublished, 150);
	}
	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedulePublished);
	else schedulePublished();
	if(window.MutationObserver) new MutationObserver(schedulePublished).observe(document.documentElement, {childList: true, subtree: true});
	document.addEventListener('change', function(e) {
		var t = e.target;
		if(!t || !t.closest || !t.closest('.SwiperSlideFields__published')) return;
		var fields = t.closest('.SwiperSlideFields') || document.querySelector('.SwiperSlideFields[data-id="' + t.closest('.SwiperSlideFields__published').getAttribute('data-for') + '"]');
		if(fields) syncPublished(fields);
	});

	function setup(item) {
		if(item.getAttribute('data-sw-acc')) return;
		var fields = item.querySelector('.SwiperSlideFields');
		var data = item.querySelector('.ImageData');
		if(!fields || !data) return;
		item.setAttribute('data-sw-acc', '1');
		addAltLabel(data, fields.getAttribute('data-alt-label'));

		var head = document.createElement('div');
		head.className = 'SwiperItem__head';
		head.setAttribute('role', 'button');
		head.setAttribute('tabindex', '0');
		head.setAttribute('aria-expanded', 'false');
		head.setAttribute('title', fields.getAttribute('data-toggle-label') || '');

		// Row like the video list: grip, checklist state, thumbnail, title, [badges], arrow (the core adds the delete button)
		var grip = document.createElement('span');
		grip.className = 'SwiperItem__grip';
		grip.innerHTML = GRIP;
		head.appendChild(grip);
		var openChecks = parseInt(fields.getAttribute('data-checks'), 10) || 0;
		var state = document.createElement('span');
		state.className = 'SwiperItem__state' + (openChecks ? ' has-open' : '');
		var todoChecks = parseInt(fields.getAttribute('data-checks-todo'), 10) || 0;
		var warnChecks = parseInt(fields.getAttribute('data-checks-warn'), 10) || 0;
		var infoChecks = parseInt(fields.getAttribute('data-checks-info'), 10) || 0;
		if(todoChecks) {
			// Errors win over notes: exclamation mark in a red triangle
			state.className = 'SwiperItem__state is-error';
			state.innerHTML = '<svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path d="M12 2.6 1.6 20.6a1 1 0 0 0 .9 1.5h19a1 1 0 0 0 .9-1.5z" fill="#c62828" stroke="#c62828" stroke-width="1.6" stroke-linejoin="round"/><path d="M12 9v5.2" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/><circle cx="12" cy="17.6" r="1.3" fill="#fff"/></svg>';
			state.title = fields.getAttribute('data-checks-todo-label') || fields.getAttribute('data-checks-label') || '';
		} else if(warnChecks) {
			// Warnings win over notes: exclamation mark in an orange triangle
			state.className = 'SwiperItem__state is-warning';
			state.innerHTML = '<svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path d="M12 2.6 1.6 20.6a1 1 0 0 0 .9 1.5h19a1 1 0 0 0 .9-1.5z" fill="#e08a00" stroke="#e08a00" stroke-width="1.6" stroke-linejoin="round"/><path d="M12 9v5.2" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/><circle cx="12" cy="17.6" r="1.3" fill="#fff"/></svg>';
			state.title = fields.getAttribute('data-checks-warn-label') || fields.getAttribute('data-checks-label') || '';
		} else if(infoChecks) {
			// Only notes: exclamation mark in a blue circle
			state.className = 'SwiperItem__state is-warn';
			state.innerHTML = '<svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><circle cx="12" cy="12" r="10.5" fill="#1d6fd1"/><path d="M12 6.8v6.2" stroke="#fff" stroke-width="2.2" stroke-linecap="round"/><circle cx="12" cy="16.9" r="1.3" fill="#fff"/></svg>';
			state.title = fields.getAttribute('data-checks-info-label') || fields.getAttribute('data-checks-label') || '';
		} else {
			state.innerHTML = CHECK;
			state.title = fields.getAttribute('data-checks-ok') || '';
		}
		state.setAttribute('aria-label', state.title);
		head.appendChild(state);
		var thumb = document.createElement('span');
		thumb.className = 'SwiperItem__thumb';
		head.appendChild(thumb);
		var title = document.createElement('span');
		title.className = 'SwiperItem__title';
		title.textContent = fields.getAttribute('data-title') || '';
		// Two lines like the video list: title, then size and file name in small type
		var text = document.createElement('span');
		text.className = 'SwiperItem__text';
		text.appendChild(title);
		var meta = fields.getAttribute('data-meta') || '';
		if(meta) {
			var metaEl = document.createElement('span');
			metaEl.className = 'SwiperItem__meta';
			metaEl.textContent = meta;
			metaEl.title = meta;
			text.appendChild(metaEl);
		}
		head.appendChild(text);
		var chevPlaceholder = null;
		var chev = document.createElement('span');
		chev.className = 'SwiperItem__chev';
		chev.innerHTML = CHEVRON;
		head.appendChild(chev);
		syncPublished(fields, head);
		// Own delete button in the row (placed next to the arrow like in the video list); it clicks the core's trash
		var coreTrash = item.querySelector('.gridImage__trash');
		var trash = document.createElement('span');
		trash.className = 'SwiperItem__trash';
		trash.setAttribute('role', 'button');
		trash.setAttribute('tabindex', '0');
		trash.title = (coreTrash && (coreTrash.getAttribute('title') || coreTrash.getAttribute('data-title'))) || '';
		if(trash.title) trash.setAttribute('aria-label', trash.title);
		trash.innerHTML = '<i class="fa fa-fw fa-trash" aria-hidden="true"></i>';
		head.appendChild(trash);
		// The row stays on top of the open slide (full width, above the image and the settings)
		var big = item.querySelector('.gridImage__overflow');
		if(big && big.parentNode) big.parentNode.insertBefore(head, big);
		else data.insertBefore(head, data.firstChild);
		syncThumb(item);
		// The same delete icon as in the video list
		item.querySelectorAll('.gridImage__trash .fa-trash-o, .gridImage__btn .fa-trash-o').forEach(function(i) {
			i.classList.remove('fa-trash-o');
			i.classList.add('fa-trash');
		});

		setOpen(item, fields.getAttribute('data-new') === '1');
	}

	function setupAll() {
		document.querySelectorAll('.InputfieldSwiperSlider .gridImage').forEach(function(item) {
			try { setup(item); } catch(err) { if(window.console) console.error('SwiperSlider accordion:', err); }
		});
	}

	function toggle(head) {
		var item = head.closest('.gridImage');
		if(item) { var willOpen = !item.classList.contains('SwiperItem--open'); setOpen(item, willOpen, willOpen); }
	}

	function clickCoreTrash(el) {
		var item = el.closest('.gridImage');
		var core = item && item.querySelector('.gridImage__trash');
		if(core) core.click();
	}

	document.addEventListener('click', function(e) {
		var tr = e.target instanceof Element ? e.target.closest('.SwiperItem__trash') : null;
		if(tr) { e.preventDefault(); e.stopPropagation(); clickCoreTrash(tr); return; }
		var head = e.target instanceof Element ? e.target.closest('.SwiperItem__head') : null;
		if(head) { e.preventDefault(); toggle(head); }
	});
	// A closed slide opens by a click anywhere on its row (also on the thumbnail, where the core would open
	// the image instead). Dragging to sort is not a click, and the delete box, links and inputs keep working.
	// Capture phase: the core and jQuery UI handle the same click otherwise.
	var down = null;
	// An open slide must not be dragged by the mouse (sorting is for closed rows). The core builds its sorting again
	// whenever it likes, so an option would get lost: the sorting is switched off while the mouse goes down inside an
	// open slide, and on again after the click.
	var sortOff = null;
	function sortBack() {
		if(!sortOff) return;
		var $l = sortOff;
		sortOff = null;
		try { if($l.hasClass('ui-sortable')) $l.sortable('enable'); } catch(err) { /* ignore */ }
	}
	function lockOpenSort(e) {
		var $ = window.jQuery, t = e && e.target;
		if(!$ || !(t instanceof Element) || !t.closest('.SwiperItem--open')) return;
		var list = t.closest('.gridImages');
		if(!list) return;
		var $l = $(list);
		try {
			if($l.hasClass('ui-sortable') && !$l.sortable('option', 'disabled')) { $l.sortable('disable'); sortOff = $l; }
		} catch(err) { /* no sortable */ }
	}
	document.addEventListener('mouseup', function() { setTimeout(sortBack, 0); }, true);
	document.addEventListener('dragend', function() { setTimeout(sortBack, 0); }, true);
	document.addEventListener('mousedown', function(e) { down = {x: e.clientX, y: e.clientY}; lockOpenSort(e); }, true);
	document.addEventListener('click', function(e) {
		var t = e.target;
		if(!(t instanceof Element) || e.button) return;
		var item = t.closest('.InputfieldSwiperSlider.InputfieldImageEditAll .gridImage');
		if(!item || item.classList.contains('SwiperItem--open') || item.classList.contains('gridImage--delete')) return;
		if(!item.getAttribute('data-sw-acc')) return;
		if(t.closest('.SwiperItem__head, .gridImage__btn, input, a, button, label, textarea, select')) return;
		if(down && (Math.abs(e.clientX - down.x) > 5 || Math.abs(e.clientY - down.y) > 5)) return;
		e.preventDefault();
		e.stopPropagation();
		setOpen(item, true, true);
	}, true);

	document.addEventListener('keydown', function(e) {
		if(e.key !== 'Enter' && e.key !== ' ') return;
		if(e.target instanceof Element && e.target.classList.contains('SwiperItem__trash')) { e.preventDefault(); clickCoreTrash(e.target); return; }
		var head = e.target instanceof Element && e.target.classList.contains('SwiperItem__head') ? e.target : null;
		if(head) { e.preventDefault(); toggle(head); }
	});

	// A slide that is marked for deletion or added by an upload
	function watch() {
		if(window.MutationObserver) {
			new MutationObserver(function(list) {
				for(var i = 0; i < list.length; i++) {
					for(var j = 0; j < list[i].addedNodes.length; j++) {
						var n = list[i].addedNodes[j];
						if(n.nodeType === 1 && (n.matches('.gridImage, .SwiperSlideFields') || n.querySelector('.gridImage, .SwiperSlideFields'))) { setupAll(); return; }
					}
				}
			}).observe(document.documentElement, {childList: true, subtree: true});
		}
		setupAll();
	}
	if(document.body) watch();
	else document.addEventListener('DOMContentLoaded', watch);
	window.addEventListener('load', setupAll);
})();

/**
 * Crop frames: dashed frames with the desktop / mobile ratio over the whole image. Dragging a frame
 * moves the ProcessWire focus point (hidden input focus_<id>), which decides the section when the
 * image is cropped to the ratio. The original file is not changed.
 */
(function() {
	'use strict';

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if(cls) e.className = cls;
		if(text) e.textContent = text;
		return e;
	}

	function windowSize(info, ratio) {
		var ir = info.w / info.h, vr = ratio[0] / ratio[1];
		return ir > vr ? [vr / ir, 1] : [1, ir / vr];
	}

	function setup(fields) {
		if(fields.getAttribute('data-crop-ready')) return;
		var info;
		try { info = JSON.parse(fields.getAttribute('data-crop') || '{}'); } catch(e) { return; }
		if(!info || !info.img || (!info.d && !info.m)) return;
		var id = fields.getAttribute('data-id');
		var root = fields.closest('.gridImage, .InputfieldImageEdit, li') || fields.parentNode;
		var input = root.querySelector('input[name="focus_' + id + '"]') || document.querySelector('input[name="focus_' + id + '"]');
		if(!input) return;
		fields.setAttribute('data-crop-ready', '1');

		var box = el('div', 'SwiperCrop');
		box.appendChild(el('div', 'SwiperSlideFields__label', info.label));
		var stage = el('div', 'SwiperCrop__stage');
		stage.style.aspectRatio = info.w + ' / ' + info.h;
		var img = el('img');
		img.src = info.img;
		img.alt = '';
		img.draggable = false;
		stage.appendChild(img);

		var frames = [];
		[['d', 'SwiperCrop__frame--desktop'], ['m', 'SwiperCrop__frame--mobile']].forEach(function(def) {
			if(!info[def[0]]) return;
			var r = info[def[0]];
			var f = el('div', 'SwiperCrop__frame ' + def[1]);
			var tag = el('span', 'SwiperCrop__tag');
			tag.appendChild(el('i', 'fa fa-fw ' + (def[0] === 'm' ? 'fa-mobile' : 'fa-desktop')));
			f.tagText = document.createTextNode('');
			f.tagIcon = tag.firstChild;
			f.tagEl = tag;
			f.tagRatio = r[0] + ':' + r[1];
			tag.appendChild(f.tagText);
			f.appendChild(tag);
			f.setAttribute('data-ratio', r.join(':'));
			f.win = windowSize(info, r);
			f.key = def[0];
			stage.appendChild(f);
			frames.push(f);
		});
		var row = el('div', 'SwiperCrop__row');
		row.appendChild(stage);
		// Legend: which ratio belongs to which frame
		var legend = el('div', 'SwiperCrop__legend');
		if(info.pick) legend.appendChild(el('div', 'SwiperSlideFields__label SwiperCrop__pick', info.pick));
		[['desktop', info.d, info.dLabel, 'fa-desktop'], ['mobile', info.m || info.mr, info.mLabel, 'fa-mobile']].forEach(function(def) {
			if(!def[1]) return;
			var item = el('div', 'SwiperCrop__ratio SwiperCrop__ratio--' + def[0]);
			var badge = el('span', 'SwiperCrop__badge');
			badge.appendChild(el('i', 'fa fa-fw ' + def[3]));
			item.appendChild(badge);
			var txt = el('span', 'SwiperCrop__ratiotext');
			txt.appendChild(el('span', 'SwiperCrop__ratiolabel', def[2]));
			txt.appendChild(el('strong', 'SwiperCrop__ratiovalue', def[1][0] + ':' + def[1][1]));
			item.appendChild(txt);
			var shape = el('span', 'SwiperCrop__shape');
			shape.style.aspectRatio = def[1][0] + ' / ' + def[1][1];
			item.appendChild(shape);
			item.setAttribute('data-key', def[0] === 'mobile' ? 'm' : 'd');
			// Own mobile image: the mobile ratio has no frame, the entry is shown faded with a note why
			if(def[0] === 'mobile' && !info.m) {
				item.classList.add('is-disabled');
				item.setAttribute('aria-disabled', 'true');
				// The note lies over the right half of the entry (the symbol and the ratio stay readable on the left)
				if(info.mOff) {
					var off = el('span', 'SwiperCrop__off', info.mOff);
					off.title = info.mOff;
					item.appendChild(off);
				}
			}
			legend.appendChild(item);
		});
		// Clicking a ratio (or a frame) selects the frame: its dashed line starts to move
		var selectedKey = '';
		function selectFrame(key) {
			selectedKey = key;
			frames.forEach(function(f) { f.classList.toggle('is-active', f.key === key); });
			legend.querySelectorAll('.SwiperCrop__ratio').forEach(function(item) {
				var on = item.getAttribute('data-key') === key;
				item.classList.toggle('is-active', on);
				item.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
		}
		legend.querySelectorAll('.SwiperCrop__ratio').forEach(function(item) {
			var key = item.getAttribute('data-key');
			if(!frames.some(function(f) { return f.key === key; })) return; // no frame (separate mobile image)
			item.classList.add('is-clickable');
			item.setAttribute('role', 'button');
			item.setAttribute('tabindex', '0');
			item.setAttribute('aria-pressed', 'false');
			item.addEventListener('click', function() { selectFrame(selectedKey === key ? '' : key); });
			item.addEventListener('keydown', function(e) {
				if(e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selectFrame(selectedKey === key ? '' : key); }
			});
		});
		row.appendChild(legend);
		box.appendChild(row);
		var lowNote = el('small', 'SwiperCrop__warn');
		lowNote.hidden = true;
		box.appendChild(lowNote);
		// Dragging a frame in a direction in which it has no room: the note says why nothing moves
		var lockNote = el('small', 'SwiperCrop__warn');
		lockNote.hidden = true;
		box.appendChild(lockNote);
		var lockTimer = null;
		function lockMsg(text) {
			if(!text) return;
			lockNote.textContent = text;
			lockNote.hidden = false;
			clearTimeout(lockTimer);
			lockTimer = setTimeout(function() { lockNote.hidden = true; }, 3500);
		}
		box.appendChild(el('small', 'SwiperCrop__hint', info.hint));
		if(info.intro) box.appendChild(el('small', 'SwiperCrop__hint SwiperCrop__intro', info.intro));
		// The slide settings panel of the preview hosts it when there is one
		var host = fields.querySelector('.SwiperPreview__sliderow');
		if(host) host.appendChild(box);
		else fields.insertBefore(box, fields.firstChild);

		var mInput = fields.querySelector('input[name="swiper_cropm_' + id + '"]');
		function read() {
			var p = (input.value || '50 50 0').split(/\s+/);
			var v = {top: parseFloat(p[0]), left: parseFloat(p[1]), zoom: p[2] || '0'};
			if(isNaN(v.top)) v.top = 50;
			if(isNaN(v.left)) v.left = 50;
			return v;
		}
		// Focus of a frame: the mobile frame has its own one once it was moved, until then it follows the image focus
		function focusOf(f) {
			var v = read();
			if(f.key === 'm' && mInput && mInput.value) {
				var p = mInput.value.split(/\s+/);
				if(p.length > 1) return {top: parseFloat(p[0]), left: parseFloat(p[1])};
			}
			return v;
		}
		// The mobile frame lies inside the desktop frame: it is the largest frame of the mobile ratio that fits into it
		// (the web site cuts the mobile image the same way), and it can only be moved inside the desktop frame
		function place() {
			var dRect = null;
			frames.forEach(function(f) {
				var v = focusOf(f), w = f.win;
				f.bounds = [0, 0, 1, 1];
				if(f.key === 'm' && dRect) {
					var rm = f.ratioValue, ir = info.w / info.h;
					var my = Math.min(dRect.h, dRect.w * ir / rm);
					w = f.win = [my * rm / ir, my];
					f.bounds = [dRect.x, dRect.y, dRect.x + dRect.w, dRect.y + dRect.h];
				}
				var x = Math.min(Math.max(v.left / 100 - w[0] / 2, f.bounds[0]), f.bounds[2] - w[0]);
				var y = Math.min(Math.max(v.top / 100 - w[1] / 2, f.bounds[1]), f.bounds[3] - w[1]);
				f.cx = x + w[0] / 2;
				f.cy = y + w[1] / 2;
				if(f.key === 'd') dRect = { x: x, y: y, w: w[0], h: w[1] };
				f.style.left = x * 100 + '%';
				f.style.top = y * 100 + '%';
				f.style.width = w[0] * 100 + '%';
				f.style.height = w[1] * 100 + '%';
				f.classList.toggle('is-own', f.key === 'm' && !!(mInput && mInput.value));
				if(f.key === 'm') {
					var secW = w[0] * info.w, mMin = info.mMin || 780;
					var low = secW < mMin - 0.5;
					f.classList.toggle('is-low', low);
					f.tagIcon.className = 'fa fa-fw ' + (low ? 'fa-exclamation-triangle' : 'fa-mobile');
					var msg = low && info.mWarn ? info.mWarn.replace('%1$d', Math.round(secW)).replace('%2$d', mMin).replace('%3$d', Math.ceil(info.w * mMin / secW)) : '';
					f.tagEl.title = msg;
					if(lowNote) { lowNote.textContent = msg; lowNote.hidden = !msg; }
				}
				f.tagText.nodeValue = ' ' + f.tagRatio + ' \u00B7 ' + Math.round(w[0] * info.w) + ' \u00D7 ' + Math.round(w[1] * info.h) + ' px';
			});
		}
		frames.forEach(function(f) { f.ratioValue = f.getAttribute('data-ratio').split(':')[0] / f.getAttribute('data-ratio').split(':')[1]; });
		place();

		function notify() {
			var v = read();
			var m = mInput && mInput.value ? mInput.value.split(/\s+/) : null;
			document.dispatchEvent(new CustomEvent('swiper:focus', {detail: {id: id, x: v.left, y: v.top, mx: m ? parseFloat(m[1]) : null, my: m ? parseFloat(m[0]) : null}}));
		}

		var drag = null;
		stage.addEventListener('pointerdown', function(e) {
			var rect = stage.getBoundingClientRect();
			var f = e.target.closest('.SwiperCrop__frame');
			var inside = !!f;
			if(f) selectFrame(f.key);
			if(!f) f = frames[0];
			drag = {
				f: f, rect: rect, sx: e.clientX, sy: e.clientY,
				dx: inside ? e.clientX - (rect.left + f.cx * rect.width) : 0,
				dy: inside ? e.clientY - (rect.top + f.cy * rect.height) : 0
			};
			try { stage.setPointerCapture(e.pointerId); } catch(err) {}
			e.preventDefault();
			move(e);
		});
		function move(e) {
			if(!drag) return;
			var f = drag.f, w = f.win;
			var v = focusOf(f);
			var left = v.left, top = v.top;
			var b = f.bounds;
			var lockedX = b[2] - b[0] - w[0] <= 0.0001, lockedY = b[3] - b[1] - w[1] <= 0.0001;
			var mx = Math.abs(e.clientX - drag.sx), my = Math.abs(e.clientY - drag.sy);
			if(lockedX && lockedY && (mx > 4 || my > 4)) lockMsg(info.lockXY);
			else if(lockedX && mx > 4 && mx > my) lockMsg(info.lockX);
			else if(lockedY && my > 4 && my > mx) lockMsg(info.lockY);
			if(b[2] - b[0] - w[0] > 0.0001) left = Math.round(Math.min(Math.max((e.clientX - drag.dx - drag.rect.left) / drag.rect.width, b[0] + w[0] / 2), b[2] - w[0] / 2) * 100);
			if(b[3] - b[1] - w[1] > 0.0001) top = Math.round(Math.min(Math.max((e.clientY - drag.dy - drag.rect.top) / drag.rect.height, b[1] + w[1] / 2), b[3] - w[1] / 2) * 100);
			if(f.key === 'm' && mInput) mInput.value = top + ' ' + left;
			else input.value = top + ' ' + left + ' ' + read().zoom;
			place();
			notify();
		}
		stage.addEventListener('pointermove', move);
		function end(e) {
			if(!drag) return;
			var f = drag.f;
			drag = null;
			try { stage.releasePointerCapture(e.pointerId); } catch(err) {}
			(f.key === 'm' && mInput ? mInput : input).dispatchEvent(new Event('change', {bubbles: true}));
		}
		stage.addEventListener('pointerup', end);
		stage.addEventListener('pointercancel', end);
		// Double click on the mobile frame: back to the section of the image focus
		stage.addEventListener('dblclick', function(e) {
			var mf = stage.querySelector('.SwiperCrop__frame--mobile');
			if(!mInput || !mf) return;
			var r = mf.getBoundingClientRect(); // the pointer is captured: e.target is the stage
			if(e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) return;
			mInput.value = '';
			place();
			notify();
		});
	}

	function setupAll() {
		document.querySelectorAll('.SwiperSlideFields[data-crop]').forEach(setup);
	}

	if(window.MutationObserver) {
		new MutationObserver(function(list) {
			for(var i = 0; i < list.length; i++) {
				for(var j = 0; j < list[i].addedNodes.length; j++) {
					var n = list[i].addedNodes[j];
					if(n.nodeType === 1 && (n.matches('.SwiperSlideFields') || n.querySelector('.SwiperSlideFields'))) { setupAll(); return; }
				}
			}
		}).observe(document.documentElement, {childList: true, subtree: true});
	}
	document.addEventListener('DOMContentLoaded', setupAll);
	window.addEventListener('load', setupAll);
})();

/**
 * Text is optional: without a text block and without a button the slide has nothing to time or to
 * make readable, so "Timeline overview" and "Overlay darkness" stay hidden (data-sw-empty, see the CSS).
 */
(function() {
	'use strict';

	function sync(card) {
		var texts = card.querySelectorAll('.SwiperSlideFields__lang .SwiperBlock:not([hidden])').length;
		if(!texts) {
			card.querySelectorAll('input[type=hidden][name^="swiper_blk"]').forEach(function(i) { if(i.value.trim() !== '') texts++; });
		}
		var buttons = card.querySelectorAll('.SwiperButtons__row').length;
		if(texts || buttons) card.removeAttribute('data-sw-empty');
		else card.setAttribute('data-sw-empty', '1');
	}

	function syncAll() {
		document.querySelectorAll('.SwiperSlideFields').forEach(sync);
	}

	// After any click inside a slide (add / remove of a text block or a button)
	document.addEventListener('click', function(e) {
		var card = e.target instanceof Element ? e.target.closest('.SwiperSlideFields') : null;
		if(card) setTimeout(function() { sync(card); }, 0);
	});
	document.addEventListener('DOMContentLoaded', syncAll);
	window.addEventListener('load', syncAll);
})();

/**
 * Page search of the button link: type a title (or an ID) and pick the page from the list.
 * The list comes from the page editor URL itself (?swiper_pagesearch=..., see SwiperSlider::pageSearch()).
 */
(function() {
	'use strict';

	var timer = null, seq = 0;

	function box(el) { return el instanceof Element ? el.closest('.SwiperButtons__pagebox') : null; }
	function list(b) { return b.querySelector('.SwiperButtons__results'); }

	function close(b) {
		var ul = list(b);
		ul.hidden = true;
		ul.innerHTML = '';
	}

	function choose(b, item) {
		var search = b.querySelector('.SwiperButtons__pagesearch');
		var hidden = b.querySelector('.SwiperButtons__page');
		hidden.value = String(item.id);
		search.value = item.title;
		search.setAttribute('data-title', item.title);
		var small = b.querySelector('.SwiperButtons__pagetitle');
		if(small) small.textContent = item.path + ' (ID ' + item.id + ')';
		close(b);
		hidden.dispatchEvent(new Event('change', {bubbles: true}));
	}

	function render(b, items, emptyText) {
		var ul = list(b);
		ul.innerHTML = '';
		if(!items.length) {
			var none = document.createElement('li');
			none.className = 'SwiperButtons__none';
			none.textContent = emptyText;
			ul.appendChild(none);
		}
		items.forEach(function(item) {
			var li = document.createElement('li');
			li.setAttribute('role', 'option');
			var t = document.createElement('span');
			t.textContent = item.title;
			var p = document.createElement('small');
			p.textContent = item.path;
			li.appendChild(t);
			li.appendChild(p);
			li.addEventListener('mousedown', function(e) { e.preventDefault(); choose(b, item); });
			li._item = item;
			ul.appendChild(li);
		});
		ul.hidden = false;
	}

	function search(b) {
		var input = b.querySelector('.SwiperButtons__pagesearch');
		var q = input.value.trim();
		if(q === '') { close(b); return; }
		var url;
		try {
			url = new URL(window.location.href);
			url.searchParams.set('swiper_pagesearch', q);
		} catch(err) { return; }
		var mine = ++seq;
		fetch(url.toString(), {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}})
			.then(function(r) { return r.ok ? r.json() : []; })
			.then(function(items) { if(mine === seq) render(b, items, input.getAttribute('data-empty') || ''); })
			.catch(function() {});
	}

	document.addEventListener('input', function(e) {
		var b = e.target instanceof Element && e.target.classList.contains('SwiperButtons__pagesearch') ? box(e.target) : null;
		if(!b) return;
		if(e.target.value.trim() === '') {
			// An empty field removes the link
			var hidden = b.querySelector('.SwiperButtons__page');
			hidden.value = '';
			b.querySelector('.SwiperButtons__pagesearch').setAttribute('data-title', '');
			var small = b.querySelector('.SwiperButtons__pagetitle');
			if(small) small.textContent = '';
		}
		clearTimeout(timer);
		timer = setTimeout(function() { search(b); }, 200);
	});

	document.addEventListener('keydown', function(e) {
		var b = e.target instanceof Element && e.target.classList.contains('SwiperButtons__pagesearch') ? box(e.target) : null;
		if(!b) return;
		var ul = list(b);
		if(ul.hidden) return;
		var items = Array.prototype.slice.call(ul.querySelectorAll('li[role=option]'));
		var cur = items.findIndex(function(li) { return li.classList.contains('is-active'); });
		if(e.key === 'ArrowDown' || e.key === 'ArrowUp') {
			e.preventDefault();
			if(!items.length) return;
			if(cur > -1) items[cur].classList.remove('is-active');
			cur = e.key === 'ArrowDown' ? (cur + 1) % items.length : (cur <= 0 ? items.length - 1 : cur - 1);
			items[cur].classList.add('is-active');
		} else if(e.key === 'Enter') {
			e.preventDefault(); // never submit the page form from here
			if(cur > -1) choose(b, items[cur]._item);
			else if(items.length === 1) choose(b, items[0]._item);
		} else if(e.key === 'Escape') {
			close(b);
		}
	});

	// Leaving the field restores the chosen page title (typing alone does not change the link)
	document.addEventListener('focusout', function(e) {
		var b = e.target instanceof Element && e.target.classList.contains('SwiperButtons__pagesearch') ? box(e.target) : null;
		if(!b) return;
		setTimeout(function() {
			var input = b.querySelector('.SwiperButtons__pagesearch');
			var hidden = b.querySelector('.SwiperButtons__page');
			input.value = hidden.value ? (input.getAttribute('data-title') || input.value) : '';
			close(b);
		}, 150);
	});
})();

/**
 * Hint at the bottom of every text block and button card: the further settings (styling, position, animation) are made in the preview above.
 */
(function() {
	'use strict';

	var CARDS = '.SwiperBlock, .SwiperButtons__row, .SwiperIcons__row, .SwiperImage';

	function addButtons() {
		document.querySelectorAll(CARDS).forEach(function(card) {
			if(card.hidden || card.querySelector(':scope > .SwiperToPreviewHint')) return;
			var fields = card.closest('.SwiperSlideFields');
			if(!fields) return;
			var hint = document.createElement('small');
			hint.className = 'SwiperToPreviewHint';
			hint.textContent = (fields.getAttribute('data-preview-label') || 'More settings for this element are made in the preview above.') + ' ';
			var link = document.createElement('a');
			link.href = '#';
			link.className = 'SwiperToPreviewHint__link';
			link.textContent = (fields.getAttribute('data-preview-link') || 'Go to the settings of this element') + ' \u2191';
			link.title = fields.getAttribute('data-preview-link-title') || 'Scroll up to the preview and open the settings of this element';
			link.addEventListener('click', function(e) {
				e.preventDefault();
				var name = '';
				if(card.classList.contains('SwiperImage')) {
					name = 'img' + card.getAttribute('data-image');
				} else if(card.classList.contains('SwiperIcons__row')) {
					name = 'ico' + card.getAttribute('data-n');
				} else if(card.classList.contains('SwiperButtons__row')) {
					var rows = Array.prototype.slice.call(card.parentNode.children).filter(function(c) { return c.classList.contains('SwiperButtons__row'); });
					name = 'btn' + (rows.indexOf(card) + 1);
				} else if(card.getAttribute('data-block')) {
					name = 'blk' + card.getAttribute('data-block');
				}
				if(name) document.dispatchEvent(new CustomEvent('swiper:topreview', { detail: { target: card, name: name } }));
			});
			hint.appendChild(link);
			card.appendChild(hint);
		});
	}

	var timer = null;
	function schedule() {
		clearTimeout(timer);
		timer = setTimeout(addButtons, 50);
	}
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, {childList: true, subtree: true});
	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedule);
	else schedule();
	window.addEventListener('load', schedule);
})();

/* Back-to-top button: fixed in the lower right corner, appears after scrolling past one viewport */
(function() {
	var btn = null;
	function build() {
		var src = document.querySelector('.SwiperSlideFields[data-top-label]');
		if(!src) return null;
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'SwiperToTop';
		var label = src.getAttribute('data-top-label') || 'Back to top';
		b.title = label;
		b.setAttribute('aria-label', label);
		b.innerHTML = '<i class="fa fa-angle-up" aria-hidden="true"></i>';
		b.addEventListener('click', function() {
			var smooth = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
			window.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
		});
		document.body.appendChild(b);
		return b;
	}
	// Only when the slider sits in a tab of its own ("Show in its own tab") and that tab is the open one
	function inOwnTab() {
		var fields = document.querySelectorAll('.SwiperSlideFields[data-top-label]');
		for(var i = 0; i < fields.length; i++) {
			var tab = fields[i].closest('.WireTab');
			if(!tab || /^ProcessPageEdit/.test(tab.id || '')) continue;
			if(tab.offsetWidth || tab.offsetHeight || tab.getClientRects().length) return true;
		}
		return false;
	}
	function update() {
		if(!btn) btn = build();
		if(!btn) return;
		btn.classList.toggle('is-visible', inOwnTab() && (window.pageYOffset || document.documentElement.scrollTop) > window.innerHeight);
	}
	// A page tab was clicked: the button follows the open tab
	document.addEventListener('click', function(e) {
		if(e.target.closest && e.target.closest('.WireTabs, .uk-tab, [role="tablist"]')) window.setTimeout(update, 120);
	});
	window.addEventListener('hashchange', function() { window.setTimeout(update, 120); });
	var ticking = false;
	window.addEventListener('scroll', function() {
		if(ticking) return;
		ticking = true;
		window.requestAnimationFrame(function() { ticking = false; update(); });
	}, { passive: true });
	window.addEventListener('resize', update);
	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', update);
	else update();
})();

/* Checks that are not green are also shown next to the field they are about */
(function() {
	var ICONS = { todo: 'fa-exclamation-circle', warning: 'fa-exclamation-triangle', info: 'fa-info-circle' };

	function hint(c, fmt) {
		var d = document.createElement('div');
		d.className = 'SwiperCheckHint SwiperCheckHint--' + (ICONS[c.s] ? c.s : 'info');
		d.setAttribute('data-check', c.n);
		var i = document.createElement('i');
		i.className = 'fa fa-fw ' + (ICONS[c.s] || ICONS.info);
		i.setAttribute('aria-hidden', 'true');
		var t = document.createElement('span');
		var b = document.createElement('strong');
		b.textContent = c.l;
		t.appendChild(b);
		if(c.t) t.appendChild(document.createTextNode(' ' + c.t));
		d.appendChild(i);
		d.appendChild(t);
		// Missing translation: a link per language that switches to it, so the editor can start translating right here
		if(c.g && c.g.length && fmt) {
			var go = document.createElement('span');
			go.className = 'SwiperCheckHint__go';
			c.g.forEach(function(lang) {
				var a = document.createElement('a');
				a.href = '#';
				a.className = 'SwiperCheckHint__lang SwiperCheckHint__lang--' + (lang.ok ? 'done' : 'open');
				a.setAttribute('data-lang', lang.id);
				a.setAttribute('data-check', c.n);
				a.title = fmt.replace('%s', lang.name);
				var ic = document.createElement('i');
				ic.className = 'fa fa-fw ' + (lang.ok ? 'fa-check' : 'fa-exclamation');
				ic.setAttribute('aria-hidden', 'true');
				a.appendChild(ic);
				a.appendChild(document.createTextNode(lang.name));
				go.appendChild(a);
			});
			t.appendChild(go);
		}
		return d;
	}

	function activeLang(item) {
		var tab = item.querySelector('.SwiperSlideFields__tab.is-active');
		return tab ? tab.getAttribute('data-lang') : '';
	}

	/** The pill of the language that is open right now is marked */
	function updateLinks(item) {
		var active = activeLang(item);
		item.querySelectorAll('.SwiperCheckHint__lang').forEach(function(a) {
			var cur = a.getAttribute('data-check') !== 'translationAlt' && a.getAttribute('data-lang') === active;
			a.classList.toggle('is-current', cur);
			if(cur) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
		});
	}

	function has(target, name, after) {
		// All hints that stand right at the target count (an element can have several hints)
		if(after) {
			for(var n = target.nextElementSibling; n && n.classList.contains('SwiperCheckHint'); n = n.nextElementSibling) {
				if(n.getAttribute('data-check') === name) return true;
			}
			return false;
		}
		for(var f = target.firstElementChild; f && f.classList.contains('SwiperCheckHint'); f = f.nextElementSibling) {
			if(f.getAttribute('data-check') === name) return true;
		}
		return false;
	}

	/** Remove copies of a hint that were made while only the first hint of an element was looked at */
	function dedupe(item) {
		var seen = [];
		item.querySelectorAll('.SwiperCheckHint').forEach(function(h) {
			var key = h.getAttribute('data-check');
			var parent = h.parentNode;
			for(var i = 0; i < seen.length; i++) {
				if(seen[i][0] === parent && seen[i][1] === key) { parent.removeChild(h); return; }
			}
			seen.push([parent, key]);
		});
	}

	var switchFmt = '';

	function put(target, c, after) {
		if(!target || has(target, c.n, after)) return;
		if(after) target.parentNode.insertBefore(hint(c, switchFmt), target.nextSibling);
		else target.insertBefore(hint(c, switchFmt), target.firstChild);
	}

	function apply(item) {
		var fields = item.querySelector('.SwiperSlideFields');
		if(!fields) return;
		var list;
		switchFmt = fields.getAttribute('data-switch-fmt') || '';
		try { list = JSON.parse(fields.getAttribute('data-check-items') || '[]'); } catch(e) { return; }
		list.forEach(function(c) {
			var m;
			if(c.n === 'alt' || c.n === 'translationAlt') {
				var d = item.querySelectorAll('.ImageData .InputfieldFileDescription');
				put(d[d.length - 1], c, true);
			} else if(c.n === 'imageSize') {
				put(item.querySelector('.gridImage__overflow'), c, true);
			} else if((m = /^(?:button|translationButton)(\d+)$/.exec(c.n))) {
				put(item.querySelectorAll('.SwiperButtons__row')[parseInt(m[1], 10) - 1], c, false);
			} else if((m = /^translationText(\d+)$/.exec(c.n))) {
				item.querySelectorAll('.SwiperBlock[data-block="' + m[1] + '"]').forEach(function(b) { put(b, c, false); });
			} else if((m = /^translationImage(\d+)$/.exec(c.n))) {
				item.querySelectorAll('.SwiperImage[data-image="' + m[1] + '"]').forEach(function(b) { put(b, c, false); });
			} else if((m = /^(?:timeline|hidden)_(.+)$/.exec(c.n))) {
				item.querySelectorAll('.SwiperPreview__bgrow[data-el="' + m[1] + '"]').forEach(function(b) { put(b, c, false); });
			}
		});
	}

	function run() {
		document.querySelectorAll('.InputfieldSwiperSlider .gridImage').forEach(function(item) { dedupe(item); apply(item); updateLinks(item); });
	}

	// A language tab was clicked: the link to the language that is open now is hidden
	document.addEventListener('click', function(e) {
		var tab = e.target instanceof Element ? e.target.closest('.SwiperSlideFields__tab') : null;
		if(!tab) return;
		var item = tab.closest('.gridImage');
		if(item) setTimeout(function() { updateLinks(item); }, 50);
	});

	/** Switch to the language of a hint link and keep the hint where it was on the screen */
	document.addEventListener('click', function(e) {
		var a = e.target instanceof Element ? e.target.closest('.SwiperCheckHint__lang') : null;
		if(!a) return;
		e.preventDefault();
		var item = a.closest('.gridImage');
		var h = a.closest('.SwiperCheckHint');
		if(!item || !h) return;
		var id = a.getAttribute('data-lang'), name = a.getAttribute('data-check');
		var before = h.getBoundingClientRect().top;
		if(name === 'translationAlt') {
			var core = item.querySelector('.ImageData a[data-lang="' + id + '"]');
			if(core) core.click();
		} else {
			var tab = item.querySelector('.SwiperSlideFields__tab[data-lang="' + id + '"]');
			if(tab && !tab.classList.contains('is-active')) tab.click();
		}
		window.requestAnimationFrame(function() {
			updateLinks(item);
			var now = Array.prototype.filter.call(item.querySelectorAll('.SwiperCheckHint[data-check="' + name + '"]'), function(x) {
				return x.offsetWidth || x.offsetHeight || x.getClientRects().length;
			})[0];
			if(now) window.scrollBy(0, now.getBoundingClientRect().top - before);
		});
	});

	var timer = null;
	function schedule() {
		clearTimeout(timer);
		timer = setTimeout(run, 250);
	}
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedule);
	else schedule();
	window.addEventListener('load', schedule);
})();

/* Checklist entries that are not green jump to their hint next to the field */
(function() {
	var NS = window.SwiperSliderModule = window.SwiperSliderModule || {};
	function visible(el) {
		return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
	}

	/** Translation checks: open the first language in which the entry is missing */
	function openLanguage(item, name, langs) {
		var id = parseInt((langs || '').split(',')[0], 10);
		if(!id) return;
		if(name === 'translationAlt') {
			var a = item.querySelector('.ImageData a[data-lang="' + id + '"]');
			if(a) a.click();
			return;
		}
		var tab = item.querySelector('.SwiperSlideFields__tab[data-lang="' + id + '"]');
		if(tab && !tab.classList.contains('is-active')) tab.click();
	}

	function jump(li) {
		var item = li.closest('.gridImage');
		if(!item) return;
		var name = li.getAttribute('data-check');
		var hints = Array.prototype.slice.call(item.querySelectorAll('.SwiperCheckHint[data-check="' + name + '"]'));
		if(!hints.length) {
			// Checks about the images of the slide: they have no hint of their own. The tab "Slide image" (mobile image,
			// upload of a larger image) is opened and shown
			if(name !== 'mobileSection' && name !== 'mobileSize') return;
			var card = item.querySelector('.SwiperSlideFields');
			var stab = card && card.querySelector('.SwiperAreaTabs__tab[data-area="slide"]');
			if(stab && !stab.hidden && !stab.classList.contains('is-active')) stab.click();
			var sm = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
			window.requestAnimationFrame(function() {
				// "Mobile image is small": straight to the mobile image field; "Mobile section is small": only the tab
				var node = null;
				if(name === 'mobileSize') node = item.querySelector('.SwiperSlideFields__mobile');
				if(!node || !visible(node)) node = (stab && visible(stab)) ? stab : null;
				if(!node) return;
				// The text "Mobile image (optional)" comes to the upper part of the window
				var lbl = name === 'mobileSize' && node !== stab ? node.querySelector(':scope > .SwiperSlideFields__label') : null;
				var to = lbl || node;
				to.style.scrollMarginTop = '8rem';
				to.scrollIntoView({ behavior: sm ? 'smooth' : 'auto', block: lbl ? 'start' : 'center' });
				node.classList.remove('is-flash');
				void node.offsetWidth;
				node.classList.add('is-flash');
				setTimeout(function() { node.classList.remove('is-flash'); }, 2200);
			});
			return;
		}
		openLanguage(item, name, li.getAttribute('data-langs'));
		hints = Array.prototype.slice.call(item.querySelectorAll('.SwiperCheckHint[data-check="' + name + '"]'));
		if(NS.revealArea) NS.revealArea(hints[0]);
		// The field may belong to the other preview view (e.g. a desktop field while the mobile view is open): switch the view
		if(!hints.some(visible)) {
			var other = item.querySelector('.SwiperPreview__view:not(.is-active)');
			if(other) {
				other.click();
				if(NS.revealArea) NS.revealArea(hints[0]);
			}
		}
		var target = hints.filter(visible)[0] || hints[0];
		var smooth = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
		target.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'center' });
		target.classList.remove('is-flash');
		void target.offsetWidth;
		target.classList.add('is-flash');
		setTimeout(function() { target.classList.remove('is-flash'); }, 2200);
	}

	document.addEventListener('click', function(e) {
		var li = e.target instanceof Element ? e.target.closest('.SwiperChecklist__item[data-check]') : null;
		if(li) { e.preventDefault(); jump(li); }
	});
	document.addEventListener('keydown', function(e) {
		if(e.key !== 'Enter' && e.key !== ' ') return;
		var li = e.target instanceof Element && e.target.matches('.SwiperChecklist__item[data-check]') ? e.target : null;
		if(li) { e.preventDefault(); jump(li); }
	});
})();

/* Checklist: closed by default, the bar with the number of open points opens it */
(function() {
	function closeAll(except) {
		document.querySelectorAll('.SwiperChecklist.is-open').forEach(function(box) {
			if(box === except) return;
			box.classList.remove('is-open');
			var b = box.querySelector('.SwiperChecklist__toggle');
			if(b) b.setAttribute('aria-expanded', 'false');
		});
	}
	document.addEventListener('keydown', function(e) { if(e.key === 'Escape') closeAll(null); });
	document.addEventListener('click', function(e) {
		var t = e.target;
		var inside = t.closest ? t.closest('.SwiperChecklist.is-docked') : null;
		// A click outside closes the open list; a click on a point of the list jumps there and closes it
		if(!inside) closeAll(null);
		else if(t.closest('.SwiperChecklist__item[data-check]')) setTimeout(function() { closeAll(null); }, 0);
		var btn = e.target.closest ? e.target.closest('.SwiperChecklist__toggle') : null;
		if(!btn) return;
		e.preventDefault();
		var box = btn.closest('.SwiperChecklist');
		if(!box) return;
		var open = !box.classList.contains('is-open');
		box.classList.toggle('is-open', open);
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		window.dispatchEvent(new Event('scroll'));
	});
})();

/* Checklist stays in view: it follows the scrolling inside its open slide (works whatever the parents' overflow is) */
(function() {
	var ticking = false;

	function place() {
		ticking = false;
		var offset = (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16) * 4.5;
		document.querySelectorAll('.SwiperChecklist.is-docked').forEach(function(list) {
			var item = list.closest('.gridImage');
			var col = item && item.querySelector('.ImageData');
			// Small screens: the left column stands above the slide (not floated beside it), the checklist does not follow the scrolling
			var stacked = list.parentNode && getComputedStyle(list.parentNode).float === 'none';
			if(!col || stacked || !(list.offsetWidth || list.offsetHeight) || (item.classList.contains('SwiperItem--open') === false && item.hasAttribute('data-sw-acc'))) {
				list.style.transform = '';
				return;
			}
			list.style.transform = 'none';
			var r = list.getBoundingClientRect();
			var c = col.getBoundingClientRect();
			var shift = Math.max(0, offset - r.top);
			shift = Math.min(shift, Math.max(0, c.bottom - r.bottom));
			list.style.transform = shift > 0 ? 'translateY(' + Math.round(shift) + 'px)' : '';
		});
	}

	function schedule() {
		if(ticking) return;
		ticking = true;
		window.requestAnimationFrame(place);
	}

	window.addEventListener('scroll', schedule, { passive: true });
	window.addEventListener('resize', schedule);
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
	schedule();
})();

/* Language tabs stay at the top of the screen while the texts and buttons of their slide are scrolled (same method as the checklist) */
(function() {
	var ticking = false;

	function place() {
		ticking = false;
		var offset = (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16) * 4.5;
		document.querySelectorAll('.SwiperSlideFields__tabs').forEach(function(tabs) {
			var card = tabs.closest('.SwiperSlideFields');
			if(!card || !(tabs.offsetWidth || tabs.offsetHeight)) {
				tabs.style.transform = '';
				tabs.classList.remove('is-stuck');
				return;
			}
			tabs.style.transform = 'none';
			var r = tabs.getBoundingClientRect();
			var c = card.getBoundingClientRect();
			var shift = Math.max(0, offset - r.top);
			shift = Math.min(shift, Math.max(0, c.bottom - r.bottom));
			tabs.style.transform = shift > 0 ? 'translateY(' + Math.round(shift) + 'px)' : '';
			tabs.classList.toggle('is-stuck', shift > 0);
		});
	}

	function schedule() {
		if(ticking) return;
		ticking = true;
		window.requestAnimationFrame(place);
	}

	window.addEventListener('scroll', schedule, { passive: true });
	window.addEventListener('resize', schedule);
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
	schedule();
})();

/* The preview picture stays in view while the settings of the selected element beside it are scrolled (wide screens). It stops at
   the end of the settings. Preferred: native "position: sticky" (the browser moves it, no jitter); parents that clip with
   overflow:hidden are switched to overflow:clip for that. If a parent really scrolls, the picture is moved by script instead
   (same method as the checklist and the language tabs). */
(function() {
	var ticking = false;

	function canStick(stage) {
		var ok = true;
		for(var n = stage.parentNode; n && n.nodeType === 1 && n !== document.documentElement; n = n.parentNode) {
			var cs = getComputedStyle(n);
			var ox = cs.overflowX, oy = cs.overflowY;
			if(n === document.body) continue;
			if(ox === 'auto' || ox === 'scroll' || oy === 'auto' || oy === 'scroll') { ok = false; break; }
			if(ox === 'hidden' || oy === 'hidden') {
				if(!window.CSS || !CSS.supports || !CSS.supports('overflow', 'clip')) { ok = false; break; }
				n.style.overflow = 'clip';
			}
		}
		return ok;
	}

	function release(stage) {
		stage.style.transform = '';
		stage.style.position = '';
		stage.style.top = '';
		stage.style.willChange = '';
		stage._shift = 0;
		stage.classList.remove('is-pinned', 'is-sticky');
	}

	function place() {
		ticking = false;
		var wide = window.matchMedia ? window.matchMedia('(min-width: 1000px)').matches : window.innerWidth >= 1000;
		var base = (parseFloat(getComputedStyle(document.documentElement).fontSize) || 16) * 4.5;
		document.querySelectorAll('.SwiperSlideFields[data-sw-open] .SwiperPreview > .SwiperPreview__main .SwiperPreview__stage').forEach(function(stage) {
			var main = stage.closest('.SwiperPreview__main');
			var grid = main && main.parentNode;
			var card = stage.closest('.SwiperSlideFields');
			var side = grid && grid.querySelector(':scope > .SwiperSide');
			if(!wide || !card || !side || card.hasAttribute('data-sw-nopin') || !(stage.offsetWidth || stage.offsetHeight)) {
				release(stage);
				return;
			}
			var tabs = card.querySelector('.SwiperSlideFields__tabs');
			var top = base;
			if(tabs && (tabs.offsetWidth || tabs.offsetHeight)) top = base + tabs.offsetHeight + 6;
			var h = stage.offsetHeight;
			// Higher than the window: pinning would hide its lower part
			if(h > window.innerHeight - top - 12) {
				release(stage);
				return;
			}
			if(stage._sticky === undefined) stage._sticky = canStick(stage);
			if(stage._sticky) {
				stage.style.transform = '';
				stage.style.position = 'sticky';
				stage.style.top = Math.round(top) + 'px';
				stage.classList.add('is-sticky');
				// only the frame / card look is switched by script
				var pinned = main.getBoundingClientRect().top < top - 1 && side.getBoundingClientRect().bottom > stage.getBoundingClientRect().bottom + 1;
				stage.classList.toggle('is-pinned', pinned);
				return;
			}
			// Fallback: moved by script (the natural position is the measured one minus the shift applied before: no layout is forced)
			var cur = stage._shift || 0;
			var natural = stage.getBoundingClientRect().top - cur;
			var shift = Math.max(0, (tabs && tabs.classList.contains('is-stuck') ? Math.max(base, tabs.getBoundingClientRect().bottom + 6) : base) - natural);
			shift = Math.min(shift, Math.max(0, side.getBoundingClientRect().bottom - (natural + h)));
			shift = Math.round(shift);
			if(shift !== cur) {
				stage._shift = shift;
				stage.style.transform = shift > 0 ? 'translate3d(0,' + shift + 'px,0)' : '';
			}
			stage.style.willChange = shift > 0 ? 'transform' : '';
			stage.classList.toggle('is-pinned', shift > 0);
		});
	}

	function schedule() {
		if(ticking) return;
		ticking = true;
		window.requestAnimationFrame(place);
	}

	window.addEventListener('scroll', schedule, { passive: true });
	window.addEventListener('resize', schedule);
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-sw-open', 'hidden'] });
	schedule();
})();

/* Language badge in the head of every text block and button: shows the language whose texts are being edited */
(function() {
	var queued = false;

	function title(card, lang) {
		var tab = card.querySelector('.SwiperSlideFields__tab[data-lang="' + lang + '"]');
		return tab ? tab.textContent.replace(/\s+/g, ' ').trim() : '';
	}

	function sync() {
		queued = false;
		document.querySelectorAll('.SwiperSlideFields').forEach(function(card) {
			var active = card.querySelector('.SwiperSlideFields__tab.is-active');
			if(!active) return;
			var current = active.getAttribute('data-lang');
			card.querySelectorAll('.SwiperBlock__head, .SwiperButtons__head, .SwiperImage__head').forEach(function(head) {
				var wrap = head.closest('.SwiperSlideFields__lang');
				var text = title(card, wrap ? wrap.getAttribute('data-lang') : current);
				if(!text) return;
				var badge = head.querySelector(':scope > .SwiperLangBadge');
				if(!badge) {
					badge = document.createElement('span');
					badge.className = 'SwiperLangBadge';
					var first = head.firstElementChild;
					if(first && first.nextSibling) head.insertBefore(badge, first.nextSibling);
					else head.appendChild(badge);
				}
				if(badge.textContent !== text) badge.textContent = text;
			});
		});
	}

	function schedule() {
		if(queued) return;
		queued = true;
		window.requestAnimationFrame(sync);
	}

	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
	document.addEventListener('click', function() { window.setTimeout(schedule, 0); });
	schedule();
})();

/*
 * Slides are built when they come near the visible area: the page holds the markup of a slide in a <template> (see
 * renderAdditionalFields). Building all of them at once made the page load slowly (thousands of form fields per slide).
 * The finished slide is inserted in place of the placeholder, exactly like a slide that arrives via AJAX.
 */
(function() {
	'use strict';
	var NS = window.SwiperSliderModule = window.SwiperSliderModule || {};

	var io = null;

	function hydrate(host) {
		if(!host || !host.parentNode) return;
		var tpl = host.querySelector(':scope > template');
		if(!tpl) { host.remove(); return; }
		if(io) io.unobserve(host);
		// Firefox restores form values (checkboxes!) of fields that appear while the page loads and can show a slide as unpublished
		tpl.content.querySelectorAll('input, select, textarea').forEach(function(f) { f.setAttribute('autocomplete', 'off'); });
		host.replaceWith(tpl.content);
	}

	// Public: build the slide with this id now (e.g. before jumping to it)
	NS.hydrate = function(id) {
		document.querySelectorAll('.SwiperLazy' + (id ? '[data-id="' + id + '"]' : '')).forEach(hydrate);
	};

	function watch() {
		document.querySelectorAll('.SwiperLazy:not([data-watch])').forEach(function(host) {
			host.setAttribute('data-watch', '1');
			if(io) io.observe(host);
			else hydrate(host);
		});
	}

	if('IntersectionObserver' in window) {
		io = new IntersectionObserver(function(entries) {
			entries.forEach(function(en) { if(en.isIntersecting) hydrate(en.target); });
		}, { rootMargin: '700px 0px' });
	}
	// A click on a slide builds it at once (the core moves its fields into the edit panel)
	document.addEventListener('click', function(e) {
		var item = e.target instanceof Element ? e.target.closest('.gridImage, .InputfieldImageEdit') : null;
		if(item) item.querySelectorAll('.SwiperLazy').forEach(hydrate);
	}, true);
	if(window.MutationObserver) new MutationObserver(function() { window.setTimeout(watch, 0); }).observe(document.documentElement, { childList: true, subtree: true });
	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch);
	else watch();
})();

/*
 * Rich text editors are started when they come into view (and for markup loaded via AJAX, once inserted): a slide has up to
 * eight text blocks in every language, and starting all of them when the page loads takes seconds. The textarea carries the
 * text meanwhile, so nothing is lost when an editor was never started. The page's own start routine does not know these
 * editors (the module does not register them), see renderBlockEditor().
 */
(function() {
	'use strict';

	var io = null, tries = 0;

	function ready() {
		return typeof window.CKEDITOR !== 'undefined' && typeof window.ckeInitNormal === 'function';
	}

	function startNow(ta) {
		if(!ta || ta.classList.contains('InputfieldCKEditorLoaded') || ta.getAttribute('data-swiper-started') || !document.body.contains(ta)) return;
		if(!ready()) { // the editor script is not there yet: try again shortly
			if(tries++ < 100) window.setTimeout(function() { startNow(ta); }, 100);
			return;
		}
		ta.setAttribute('data-swiper-started', '1');
		try { window.ckeInitNormal(ta.id); } catch(e) { ta.removeAttribute('data-swiper-started'); }
	}

	function watch() {
		document.querySelectorAll('textarea[data-swiper-late]:not(.InputfieldCKEditorLoaded):not([data-swiper-started]):not([data-swiper-watch])').forEach(function(ta) {
			if(!ta.id) return;
			ta.setAttribute('data-swiper-watch', '1');
			if(io) io.observe(ta);
		});
		// Without IntersectionObserver: start the editors that are displayed
		if(!io) document.querySelectorAll('textarea[data-swiper-late]:not(.InputfieldCKEditorLoaded):not([data-swiper-started])').forEach(function(ta) {
			if(ta.offsetParent !== null) startNow(ta);
		});
	}

	if('IntersectionObserver' in window) {
		io = new IntersectionObserver(function(entries) {
			entries.forEach(function(en) {
				if(!en.isIntersecting) return;
				io.unobserve(en.target);
				startNow(en.target);
			});
		}, { rootMargin: '300px 0px' });
	}

	var timer = null;
	function schedule() {
		if(timer) return;
		timer = window.setTimeout(function() { timer = null; watch(); }, 50);
	}
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
	if(!io) window.setInterval(watch, 500);
	watch();
})();

/* Copy the formatting of a text block's paragraphs to the same block in the other languages */
(function() {
	'use strict';

	var INLINE = /^(SPAN|STRONG|EM|B|I|U)$/;

	function trim(s) { return (s || '').replace(/\s+/g, ' ').trim(); }

	function getHtml(ta) {
		var inst = window.CKEDITOR && ta.id && window.CKEDITOR.instances[ta.id];
		return inst && inst.status === 'ready' ? inst.getData() : ta.value;
	}

	function setHtml(ta, html) {
		var inst = window.CKEDITOR && ta.id && window.CKEDITOR.instances[ta.id];
		if(inst && inst.status === 'ready') inst.setData(html);
		else ta.value = html;
	}

	function parse(html) {
		var doc = new DOMParser().parseFromString('<body>' + html + '</body>', 'text/html');
		return doc.body;
	}

	// Top-level paragraphs; loose text counts as one paragraph
	function paragraphs(body) {
		return Array.prototype.filter.call(body.children, function(el) { return el.nodeType === 1; });
	}

	// Nested inline elements that wrap the whole content (outer first)
	function wrapChain(el) {
		var chain = [];
		var cur = el;
		while(cur.childNodes.length === 1 && cur.firstChild.nodeType === 1 && INLINE.test(cur.firstChild.tagName)) {
			cur = cur.firstChild;
			chain.push(cur);
		}
		return { chain: chain, inner: cur };
	}

	function copyAttrs(from, to) {
		Array.prototype.slice.call(to.attributes).forEach(function(a) { to.removeAttribute(a.name); });
		Array.prototype.forEach.call(from.attributes, function(a) { to.setAttribute(a.name, a.value); });
	}

	// Give "to" the formatting of "from" (attributes, whole-paragraph inline wrappers), keep the text of "to"
	function formatLike(from, to, doc) {
		var src = wrapChain(from);
		var dst = wrapChain(to);
		var html = dst.inner.innerHTML;
		var node = to.ownerDocument.createElement(from.tagName);
		copyAttrs(from, node);
		var holder = node;
		src.chain.forEach(function(w) {
			var c = to.ownerDocument.createElement(w.tagName);
			copyAttrs(w, c);
			holder.appendChild(c);
			holder = c;
		});
		holder.innerHTML = html;
		return node;
	}

	function apply(srcBody, dstBody) {
		var a = paragraphs(srcBody);
		var b = paragraphs(dstBody);
		if(!a.length || a.length !== b.length) return false;
		for(var i = 0; i < a.length; i++) {
			var s = a[i], d = b[i];
			var sList = /^(UL|OL)$/.test(s.tagName), dList = /^(UL|OL)$/.test(d.tagName);
			if(sList !== dList) return false;
			var node;
			if(sList) {
				var si = Array.prototype.slice.call(s.children), di = Array.prototype.slice.call(d.children);
				if(si.length !== di.length) return false;
				node = d.ownerDocument.createElement(s.tagName);
				copyAttrs(s, node);
				for(var k = 0; k < si.length; k++) node.appendChild(formatLike(si[k], di[k]));
			} else {
				node = formatLike(s, d);
			}
			dstBody.replaceChild(node, d);
		}
		return true;
	}

	document.addEventListener('click', function(e) {
		var btn = e.target instanceof Element ? e.target.closest('.SwiperBlock__sync') : null;
		if(!btn) return;
		e.preventDefault();
		var row = btn.closest('.SwiperBlock');
		var card = btn.closest('.SwiperSlideFields');
		var msg = btn.parentNode.querySelector('.SwiperBlock__syncmsg');
		if(!row || !card) return;
		var n = row.getAttribute('data-block');
		var srcTa = row.querySelector('textarea');
		if(!srcTa) return;
		var src = parse(getHtml(srcTa));
		var srcLang = row.closest('.SwiperSlideFields__lang');

		function say(text) {
			if(!msg) return;
			msg.textContent = text;
			window.clearTimeout(msg._t);
			msg._t = window.setTimeout(function() { msg.textContent = ''; }, 9000);
		}
		function langName(el) {
			var tab = card.querySelector('.SwiperSlideFields__tab[data-lang="' + el.getAttribute('data-lang') + '"]');
			return tab ? trim(tab.textContent) : el.getAttribute('data-lang');
		}

		if(!paragraphs(src).length) { say(btn.getAttribute('data-none')); return; }

		var done = [], skipped = [];
		card.querySelectorAll('.SwiperSlideFields__lang').forEach(function(lang) {
			if(lang === srcLang) return;
			var blk = lang.querySelector('.SwiperBlock[data-block="' + n + '"]');
			var ta = blk && blk.querySelector('textarea');
			if(!ta) return;
			var dst = parse(getHtml(ta));
			if(apply(src, dst)) { setHtml(ta, dst.innerHTML); done.push(langName(lang)); }
			else skipped.push(langName(lang));
		});

		var text = [];
		if(done.length) text.push(btn.getAttribute('data-done').replace('%s', done.join(', ')));
		if(skipped.length) text.push(btn.getAttribute('data-skip').replace('%s', skipped.join(', ')));
		say(text.join(' · '));
	});
})();

/*
 * Alt text language tabs: show the tab of the language that is really displayed.
 * The core marks the first tab (default language) as active when the admin theme starts its tab
 * component after ProcessWire selected the user's language, although the field of the user's language is shown.
 */
(function() {
	'use strict';

	var queued = false;

	function sync() {
		queued = false;
		document.querySelectorAll('.SwiperSlideFields').forEach(function(card) {
			var item = card.closest('.gridImage, .InputfieldImageEdit') || card.parentNode;
			if(!item) return;
			item.querySelectorAll('.langTabs').forEach(function(tabs) {
				var cur = tabs.querySelector('.InputfieldFileDescription.LanguageSupportCurrent');
				var ul = tabs.querySelector('ul');
				if(!cur || !cur.id || !ul) return;
				ul.querySelectorAll('li').forEach(function(li) {
					var a = li.querySelector('a');
					var on = !!a && a.getAttribute('href') === '#' + cur.id;
					if(li.classList.contains('uk-active') !== on) li.classList.toggle('uk-active', on);
				});
			});
		});
	}

	function schedule() {
		if(queued) return;
		queued = true;
		window.requestAnimationFrame(sync);
	}

	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
	document.addEventListener('click', function() { window.setTimeout(schedule, 0); });
	window.addEventListener('load', function() { window.setTimeout(schedule, 300); });
	schedule();

	/**
	 * Button settings as tabs: Background, Text, Shape, Border, Shadow, Icon. Only one area is shown at a time;
	 * a dot on a tab shows that something is set there. Without JavaScript all areas stay visible.
	 */
	var TAB_ICONS = {
		bg: "<path d='M19 11l-8-8-8.6 8.6a2 2 0 0 0 0 2.8l5.2 5.2c.8.8 2 .8 2.8 0L19 11z'/><path d='M5 2l5 5'/><path d='M2 13h15'/><path d='M22 20a2 2 0 1 1-4 0c0-1.6 1.7-2.4 2-4 .3 1.6 2 2.4 2 4z'/>",
		text: "<path d='M4 7V4h16v3'/><path d='M9 20h6'/><path d='M12 4v16'/>",
		shape: "<rect x='3' y='3' width='18' height='18' rx='5'/><rect x='8' y='8' width='8' height='8' rx='2'/>",
		zoom: "<circle cx='11' cy='11' r='7'/><path d='M21 21l-4.3-4.3'/><path d='M11 8v6'/><path d='M8 11h6'/>",
		pad: "<rect x='3' y='3' width='18' height='18' rx='2'/><rect x='8' y='8' width='8' height='8' stroke-dasharray='2 2'/>",
		border: "<rect x='3' y='3' width='18' height='18' rx='2' stroke-dasharray='3 3'/><path d='M7 21h14V7'/>",
		shadow: "<rect x='4' y='4' width='13' height='13' rx='3'/><path d='M20 8v10a2 2 0 0 1-2 2H8'/>",
		textsh: "<path d='M4 7V4h12v3'/><path d='M10 4v12'/><path d='M7 16h6'/><path d='M14 11h7v7h-7z' opacity='.45'/>",
		textfx: "<path d='M4 20l6-14 6 14'/><path d='M6.5 15h7'/><path d='M19 3v4'/><path d='M17 5h4'/>",
		image: "<rect x='3' y='4' width='18' height='16' rx='2'/><circle cx='9' cy='10' r='1.8'/><path d='M21 16l-5-5-8 8'/>",
		effects: "<path d='M13 2L3 14h8l-1 8 10-12h-8z'/>",
		icon: "<path d='M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z'/>"
	};
	var TAB_KEYS = {
		bg: ['bg', 'bgA', 'bgH', 'bgG', 'bgD'],
		text: ['fg', 'fgH', 'ff', 'fs', 'fw', 'tt', 'ls'],
		textfx: ['ts', 'tsx', 'tsy', 'tsb', 'tsa', 'tsC'],
		textsh: [],
		image: [],
		shape: ['bgR', 'sp'],
		pad: ['bgP', 'bgPX'],
		zoom: ['z'],
		border: ['bdC', 'bdH', 'bdW', 'bdS'],
		shadow: ['sh', 'shA', 'shC', 'shX', 'shY', 'shB'],
		effects: ['tr'],
		icon: ['isz', 'ig', 'isw', 'icC', 'icH', 'ics', 'icsx', 'icsy', 'icsb', 'icsa', 'icsC', 'ia', 'iaD']
	};

	function tabStore(value) {
		try {
			if(value === undefined) return window.localStorage.getItem('swiperButtonTab') || '';
			window.localStorage.setItem('swiperButtonTab', value);
		} catch(e) { /* storage not available */ }
		return '';
	}

	/** Height of the fixed or sticky header of the admin (plus a little air), so a jump target is not hidden below it */
	function headerClearance() {
		var h = 0;
		document.querySelectorAll('#pw-masthead, #masthead, .pw-masthead, #main-nav, .uk-sticky-fixed, .uk-navbar-container').forEach(function(n) {
			var cs = window.getComputedStyle(n);
			if(cs.position !== 'fixed' && cs.position !== 'sticky') return;
			var r = n.getBoundingClientRect();
			if(r.height > 0 && r.top <= 1) h = Math.max(h, r.bottom);
		});
		return (h || 80) + 12;
	}
	(window.SwiperSliderModule = window.SwiperSliderModule || {}).headerClearance = headerClearance;

	/** Scrolls so that the heading of an opened area sits right below the header (done again after the layout has settled) */
	function alignTab(btn) {
		var go = function() {
			if(!btn.isConnected) return;
			var d = btn.getBoundingClientRect().top - headerClearance();
			if(Math.abs(d) > 1) window.scrollBy(0, d);
		};
		window.requestAnimationFrame(go);
		window.setTimeout(go, 150);
	}

	function initButtonTabs() {
		document.querySelectorAll('.SwiperStyling:not([data-tabs]), .SwiperIconLook:not([data-tabs])').forEach(function(box) {
			var groups = [];
			box.querySelectorAll(':scope > .SwiperStyling__group').forEach(function(g) {
				var m = /SwiperStyling__group--(bg|text|textfx|textsh|shape|zoom|pad|border|shadow|effects|icon|image)\b/.exec(g.className);
				if(m) groups.push({ type: m[1], el: g });
			});
			if(groups.length < 2) return;
			box.setAttribute('data-tabs', '1');
			var tabs = {};
			// Accordion: every area has its own heading, the controls of an opened area follow directly below it
			groups.forEach(function(g) {
				var bar = document.createElement('div');
				bar.className = 'SwiperTabs';
				var sub = g.el.querySelector('.SwiperStyling__sub');
				var label = sub ? sub.textContent.trim() : g.type;
				var b = document.createElement('button');
				b.type = 'button';
				b.className = 'SwiperTabs__tab SwiperTabs__tab--' + g.type;
				b.setAttribute('aria-expanded', 'false');
				b.setAttribute('title', label);
				b.innerHTML = "<svg viewBox='0 0 24 24' width='18' height='18' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>" + TAB_ICONS[g.type] + "</svg><span class='SwiperTabs__txt'></span><i class='SwiperTabs__dot' aria-hidden='true'></i>";
				b.querySelector('.SwiperTabs__txt').textContent = label;
				// Clicking the opened area closes it again
				b.addEventListener('click', function() {
					var open = g.el.classList.contains('is-tabhidden');
					show(open ? g.type : '', true);
					// The area that was open before closes, so the page below it moves up: bring the opened area to the top of the
					// screen, below the fixed header of the admin
					if(open) alignTab(b);
				});
				b.addEventListener('keydown', function(e) {
					var i = groups.map(function(x) { return x.type; }).indexOf(g.type), n = -1;
					if(e.key === 'ArrowDown' || e.key === 'ArrowRight') n = (i + 1) % groups.length;
					else if(e.key === 'ArrowUp' || e.key === 'ArrowLeft') n = (i - 1 + groups.length) % groups.length;
					if(n < 0) return;
					e.preventDefault();
					tabs[groups[n].type].focus();
				});
				bar.appendChild(b);
				tabs[g.type] = b;
				g.el.parentNode.insertBefore(bar, g.el);
			});

			function show(type, remember) {
				groups.forEach(function(g) {
					var on = g.type === type;
					g.el.classList.toggle('is-tabhidden', !on);
					tabs[g.type].classList.toggle('is-active', on);
					tabs[g.type].setAttribute('aria-expanded', on ? 'true' : 'false');
				});
				if(remember) tabStore(type || 'none');
			}

			function dots() {
				groups.forEach(function(g) {
					var set = false;
					if(g.type === 'icon') {
						var iv = g.el.querySelector('.SwiperIcon__value');
						set = !!(iv && iv.value) || TAB_KEYS.icon.some(function(k) {
							var inp = box.querySelector('.SwiperStyling__val[data-k="' + k + '"]');
							return inp && inp.value !== '';
						});
					} else if(g.type === 'textfx' && g.el.querySelector('.SwiperPreview__txfx')) {
						var fxSel = g.el.querySelector('.SwiperPreview__txfx');
						set = !!fxSel.value;
					} else {
						var keys = TAB_KEYS[g.type];
						// Buttons have no separate "Text effects" area: their text shadow belongs to the Text area
						if(g.type === 'text' && !groups.some(function(x) { return x.type === 'textfx'; })) keys = keys.concat(TAB_KEYS.textfx);
						set = keys.some(function(k) {
							var inp = box.querySelector('.SwiperStyling__val[data-k="' + k + '"]');
							return inp && inp.value !== '';
						});
					}
					tabs[g.type].classList.toggle('is-set', set);
				});
			}
			var timer = null;
			var later = function() { if(timer) return; timer = setTimeout(function() { timer = null; dots(); }, 30); };
			['input', 'change', 'click'].forEach(function(t) { box.addEventListener(t, later); });
			// All areas are closed at first (nothing opens by itself)
			show('', false);
			dots();
			setTimeout(dots, 400);
			setTimeout(dots, 1500);
		});
	}

	initButtonTabs();
	if(window.MutationObserver) {
		var tabTimer = null;
		new MutationObserver(function() {
			if(tabTimer) return;
			tabTimer = setTimeout(function() { tabTimer = null; initButtonTabs(); }, 50);
		}).observe(document.documentElement, { childList: true, subtree: true });
	}
	document.addEventListener('DOMContentLoaded', initButtonTabs);

	/**
	 * Slider design: the part of the track up to the thumb is filled. The fill is a CSS variable (--sw-fill, percent)
	 * that follows the value; values set by scripts do not fire events, so the sliders are also checked regularly.
	 */
	function fillRange(r) {
		var min = parseFloat(r.min), max = parseFloat(r.max), v = parseFloat(r.value);
		if(isNaN(min)) min = 0;
		if(isNaN(max)) max = 100;
		if(isNaN(v) || max <= min) return;
		var key = r.value + '|' + r.min + '|' + r.max;
		if(r.__fill === key) return;
		r.__fill = key;
		r.style.setProperty('--sw-fill', ((v - min) / (max - min) * 100).toFixed(1) + '%');
	}
	function fillAll() {
		document.querySelectorAll('input[type="range"]').forEach(fillRange);
	}
	['input', 'change'].forEach(function(t) {
		document.addEventListener(t, function(e) { if(e.target && e.target.type === 'range') fillRange(e.target); }, true);
	});
	fillAll();
	document.addEventListener('DOMContentLoaded', fillAll);
	window.setInterval(function() { if(!document.hidden) fillAll(); }, 400);

	/**
	 * The font names in the font selection of a button are written in their own font: the @font-face rules of the custom
	 * fonts are also added to the admin page (they were only known to the preview before).
	 */
	(function() {
		var c = window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider;
		if(!c || !c.fontCss || document.getElementById('swiper-admin-fonts')) return;
		var st = document.createElement('style');
		st.id = 'swiper-admin-fonts';
		st.textContent = c.fontCss;
		document.head.appendChild(st);
		// Fonts are only fetched when something uses them; the options of a closed select do not, so load them now
		if(document.fonts && document.fonts.load) {
			var seen = {}, re = /font-family:\s*'([^']+)'/g, m;
			while((m = re.exec(c.fontCss))) {
				if(seen[m[1]]) continue;
				seen[m[1]] = true;
				try { document.fonts.load('16px "' + m[1] + '"'); } catch(e) {}
			}
		}
	})();
	/**
	 * The dropdown lists of the editor (font, size ...) are small iframes of their own: the @font-face rules of the custom fonts
	 * are not known there, so the names in the font list were shown in a fallback font. The rules are added to those iframes
	 * whenever a list is opened.
	 */
	(function() {
		var c = window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider;
		if(!c || !c.fontCss) return;
		var fill = function() {
			document.querySelectorAll('iframe.cke_panel_frame').forEach(function(fr) {
				var d;
				try { d = fr.contentDocument; } catch(e) { d = null; }
				if(!d || !d.head || d.getElementById('swiper-panel-fonts')) return;
				var st = d.createElement('style');
				st.id = 'swiper-panel-fonts';
				st.textContent = c.fontCss;
				d.head.appendChild(st);
			});
		};
		var later = function(e) {
			if(e.target && e.target.closest && !e.target.closest('.cke_combo, .cke_panel, .cke_combopanel')) return;
			[0, 60, 250].forEach(function(t) { window.setTimeout(fill, t); });
		};
		document.addEventListener('click', later, true);
		document.addEventListener('keyup', later, true);
	})();
	/**
	 * PHP's max_input_vars (1000 by default) limits the number of submitted fields. Every possible button has a row in the form, so
	 * the fields of the rows of buttons that do not exist (hidden) are left out when the form is submitted (the server keeps the
	 * saved values of elements it gets no fields for). They are enabled again when the page is shown again (back button).
	 */
	(function() {
		var off = [];
		var enable = function() { off.forEach(function(i) { i.disabled = false; }); off = []; };
		document.addEventListener('submit', function(e) {
			var form = e.target;
			if(!form || !form.querySelectorAll) return;
			enable();
			form.querySelectorAll('.SwiperPreview__bgrow[hidden] [name], .SwiperPreview__bgrow[hidden][name]').forEach(function(i) {
				if(!i.disabled) { i.disabled = true; off.push(i); }
			});
			// Settings fields (position of the timeline, alignment) of icons that do not exist are left out as well
			form.querySelectorAll('[name^="swiper_tl_"], [name^="swiper_alignel_"], [name^="swiper_alignm_"], [name^="swiper_btnfull_"], [name^="swiper_btnfullh_"], [name^="swiper_noanim_"]').forEach(function(i) {
				var m = /_ico(\d+)(?:_[a-z]+)?$/.exec(i.name);
				if(!m || i.disabled) return;
				var card = i.closest('.SwiperSlideFields');
				if(!card || card.querySelector('.SwiperIcons__row[data-n="' + m[1] + '"]')) return;
				i.disabled = true;
				off.push(i);
			});
			// Pack the settings of every slide into one hidden field (JSON): name => value. The server unpacks it into the same
			// field names, so the number of submitted fields stays far below max_input_vars whatever the slide contains.
			form.querySelectorAll('.SwiperSlideFields[data-id]').forEach(function(card) {
				var id = card.getAttribute('data-id');
				if(!id) return;
				var prefixes = ['swiper_tl_' + id + '_', 'swiper_alignel_' + id + '_', 'swiper_alignm_' + id + '_', 'swiper_btnfull_' + id + '_', 'swiper_btnfullh_' + id + '_', 'swiper_noanim_' + id + '_', 'swiper_btn_' + id + '[', 'swiper_ico_' + id + '['];
				var data = {}, count = 0, packed = [];
				card.querySelectorAll('[name]').forEach(function(i) {
					var name = i.name;
					if(!name || i.disabled || i.type === 'file' || i.type === 'submit' || i.closest('template')) return;
					var hit = prefixes.some(function(p) { return name.indexOf(p) === 0; });
					if(!hit) return;
					packed.push(i);
					if((i.type === 'checkbox' || i.type === 'radio') && !i.checked) return;
					data[name] = i.value;
					count++;
				});
				if(!packed.length) return;
				var pack = card.querySelector('input[data-swiper-pack]');
				if(!pack) {
					pack = document.createElement('input');
					pack.type = 'hidden';
					pack.setAttribute('data-swiper-pack', '1');
					pack.name = 'swiper_pack_' + id;
					card.appendChild(pack);
				}
				pack.value = JSON.stringify(data);
				packed.forEach(function(i) { i.disabled = true; off.push(i); });
			});
			// More fields than PHP accepts (max_input_vars): PHP would cut the rest off, including the save button and the token, and
			// nothing would be saved. The form is not sent then and the reason is shown.
			var lim = window.ProcessWire && window.ProcessWire.config && window.ProcessWire.config.SwiperSlider;
			if(lim && lim.maxInputVars && window.FormData && form.tagName === 'FORM') {
				var total = 0;
				try { new FormData(form).forEach(function(v) { total++; }); } catch(err) { total = 0; }
				if(total + 2 > lim.maxInputVars) {
					e.preventDefault();
					e.stopImmediatePropagation();
					enable();
					var msg = String(lim.maxInputMsg || '').replace('%1$d', total).replace('%2$d', lim.maxInputVars);
					var box = document.getElementById('SwiperFieldLimit');
					if(!box) {
						box = document.createElement('div');
						box.id = 'SwiperFieldLimit';
						box.className = 'NoticeError uk-alert uk-alert-danger';
						box.setAttribute('role', 'alert');
						box.style.cssText = 'margin:0 0 1em;padding:1em 1.2em;border-left:4px solid #d32f2f;background:#fdecea;color:#7f1d1d;';
						form.insertBefore(box, form.firstChild);
					}
					box.textContent = msg;
					window.scrollTo(0, Math.max(0, box.getBoundingClientRect().top + window.pageYOffset - 80));
					return;
				}
			}
			// if the submit is cancelled by another script, the fields are enabled again
			window.setTimeout(function() { if(e.defaultPrevented) enable(); }, 0);
		}, true);
		window.addEventListener('pageshow', enable);
	})();
})();

/**
 * Areas of a slide as tabs (texts, images, buttons, slide). Only the chosen area is shown; a tab with a red mark had a problem
 * when the slide was saved, the first of them is opened. SwiperSliderModule.revealArea(node) opens the area a node is in (jumps from
 * the preview or from the checklist).
 */
(function() {
	var NS = window.SwiperSliderModule = window.SwiperSliderModule || {};
	function store(key, value) {
		try {
			if(value === undefined) return window.sessionStorage.getItem(key);
			window.sessionStorage.setItem(key, value);
		} catch(e) {}
		return null;
	}

	function show(card, area, remember) {
		var tabs = card.querySelectorAll('.SwiperAreaTabs__tab');
		var hasArea = false;
		tabs.forEach(function(tab) { if(tab.getAttribute('data-area') === area && !tab.hidden) hasArea = true; });
		if(!hasArea) area = 'texts';
		card.querySelectorAll(':scope > .SwiperArea').forEach(function(a) {
			a.classList.toggle('is-areahidden', a.getAttribute('data-area') !== area);
		});
		tabs.forEach(function(tab) {
			var on = tab.getAttribute('data-area') === area;
			tab.classList.toggle('is-active', on);
			tab.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		card.setAttribute('data-area', area);
		if(remember) store('swiperArea', area);
	}

	/** A tab of an area without content (e.g. the slide area when mobile image and checklist are shown in the side column) is not shown */
	function syncEmpty(card) {
		card.querySelectorAll(':scope > .SwiperArea').forEach(function(a) {
			var tab = card.querySelector('.SwiperAreaTabs__tab[data-area="' + a.getAttribute('data-area') + '"]');
			// The markers that stay where mobile image and checklist were taken to the left column are no content
			var real = Array.prototype.filter.call(a.children, function(c) { return !c.hidden && !/SwiperMobile__home|SwiperChecklist__home/.test(c.className); });
			if(tab) tab.hidden = real.length === 0;
			if(tab && tab.hidden && a.getAttribute('data-area') === card.getAttribute('data-area')) show(card, 'texts', false);
		});
	}

	/**
	 * The fields the core shows above the slide settings (file name, size, actions, alt text) go to the area "Slide image",
	 * above the replace / mobile image fields. They stay inside .ImageData, so the core's scripts and styles keep working.
	 */
	function dockCore(card) {
		if(card.getAttribute('data-core-docked')) return;
		var data = card.closest('.ImageData');
		var area = card.querySelector(':scope > .SwiperArea[data-area="slide"]');
		if(!data || !area) return;
		var nodes = [];
		['name', 'info', 'errors', 'buttons', 'core'].forEach(function(n) {
			var el = data.querySelector(':scope > .InputfieldImageEdit__' + n);
			if(el) nodes.push(el);
		});
		if(!nodes.length) return;
		var box = document.createElement('div');
		box.className = 'SwiperSlideImage';
		nodes.forEach(function(el) { box.appendChild(el); });
		area.insertBefore(box, area.firstChild);
		card.setAttribute('data-core-docked', '1');
	}

	/**
	 * The default image (the core's thumbnail column, incl. drop-to-replace) is shown in the area "Slide image" while the slide is open
	 * and goes back to its place in the row when the slide is closed (the closed row shows it as a small thumbnail).
	 */
	NS.picDock = function(item, open) {
		if(!item.hasAttribute('data-sw-acc')) return;
		var card = item.querySelector('.SwiperSlideFields');
		var area = card && card.querySelector(':scope > .SwiperArea[data-area="slide"]');
		if(!area) return;
		var box = area.querySelector(':scope > .SwiperSlideImage__pic');
		var big = item.querySelector(':scope > .gridImage__overflow') || (box && box.querySelector('.gridImage__overflow'));
		if(!big) return;
		if(open) {
			if(box && box.contains(big)) return;
			var id = card.getAttribute('data-id');
			var mobile = area.querySelector(':scope > .SwiperSlideFields__mobile');
			if(!box) {
				box = document.createElement('div');
				box.className = 'SwiperSlideImage__pic';
				var lbl = document.createElement('div');
				lbl.className = 'SwiperSlideFields__label SwiperDefaultLabel';
				lbl.textContent = (mobile && mobile.getAttribute('data-default-label')) || 'Default image';
				box.appendChild(lbl);
			}
			// The default image card is the first thing of the area; the file info of the core (name, size, alt text) belongs to it
			if(area.firstChild !== box) area.insertBefore(box, area.firstChild);
			// An empty left column takes the place of the image: it holds the checklist
			var col = document.createElement('div');
			col.className = 'SwiperLeftCol';
			col.setAttribute('data-for', id);
			big.parentNode.insertBefore(col, big);
			// Preview of the image on the left, drop area with the button on the right
			var row = box.querySelector(':scope > .SwiperPicRow');
			if(!row) {
				row = document.createElement('div');
				row.className = 'SwiperPicRow';
				box.appendChild(row);
			}
			row.insertBefore(big, row.firstChild);
			var rname = mobile && mobile.getAttribute('data-replace-name');
			if(rname && !box.querySelector('.SwiperReplace')) {
				var rep = document.createElement('div');
				rep.className = 'SwiperReplace';
				var rh = document.createElement('p');
				rh.className = 'SwiperReplace__hint';
				rh.textContent = (mobile && mobile.getAttribute('data-drop-label')) || '';
				var rb = document.createElement('button');
				rb.type = 'button';
				rb.className = 'ui-button ui-widget ui-corner-all SwiperReplace__choose';
				rb.setAttribute('data-name', rname);
				rb.title = mobile.getAttribute('data-replace-title') || '';
				var rt = document.createElement('span');
				rt.className = 'ui-button-text';
				rt.textContent = mobile.getAttribute('data-replace-label') || 'Replace image';
				rb.appendChild(rt);
				var rn = document.createElement('span');
				rn.className = 'SwiperReplace__filename';
				rep.appendChild(rh);
				rep.appendChild(rb);
				rep.appendChild(rn);
				row.appendChild(rep);
			}
			var coreInfo = area.querySelector(':scope > .SwiperSlideImage');
			if(coreInfo && coreInfo.parentNode !== box) box.appendChild(coreInfo);
			item.setAttribute('data-sw-pic', '1');
		} else {
			var col2 = item.querySelector(':scope > .SwiperLeftCol');
			// The checklist goes back to its place before the column disappears
			var list = col2 && col2.querySelector('.SwiperChecklist.is-docked');
			if(list) {
				var home = card.querySelector('.SwiperChecklist__home[data-for="' + list.getAttribute('data-for') + '"]');
				list.classList.remove('is-docked');
				list.removeAttribute('data-for');
				if(home) home.parentNode.replaceChild(list, home);
			}
			// Everything else docked in the column (the "Published" switch, the mobile image block) goes back to its place too: the
			// column is removed with its content, and a switch that is gone from the form saves the slide as unpublished
			if(col2) {
				var back = function(sel, homeSel, after) {
					Array.prototype.slice.call(col2.querySelectorAll(sel)).forEach(function(box) {
						var did = box.getAttribute('data-for');
						var h = did ? document.querySelector(homeSel + '[data-for="' + did + '"]') : null;
						if(after) after(box);
						if(h && h.parentNode) h.parentNode.replaceChild(box, h);
					});
				};
				back('.SwiperSlideFields__published[data-for]', '.SwiperPublished__home', function(box) { box.removeAttribute('data-for'); });
				back('.SwiperSlideFields__mobile.is-docked', '.SwiperMobile__home', function(box) { box.classList.remove('is-docked'); box.removeAttribute('data-for'); });
			}
			if(col2) { if(big.parentNode !== item) col2.parentNode.replaceChild(big, col2); else col2.remove(); }
			item.removeAttribute('data-sw-pic');
		}
	};

	/** Small preview pictures in the tabs "Slide image" (the slide's picture) and "Images" (up to three of the images) */
	function setTabThumbs(tab, srcs) {
		if(!tab) return;
		var key = srcs.join('|');
		var box = tab.querySelector('.SwiperAreaTabs__thumbs');
		if(!srcs.length) { if(box) box.remove(); return; }
		if(box && box.getAttribute('data-src') === key) return;
		if(!box) {
			box = document.createElement('span');
			box.className = 'SwiperAreaTabs__thumbs';
			box.setAttribute('aria-hidden', 'true');
			tab.insertBefore(box, tab.firstChild);
		}
		box.setAttribute('data-src', key);
		box.textContent = '';
		srcs.forEach(function(src) {
			var img = document.createElement('img');
			img.className = 'SwiperAreaTabs__thumb';
			img.alt = '';
			img.src = src;
			box.appendChild(img);
		});
	}

	function syncTabThumbs(card) {
		var bar = card.querySelector(':scope > .SwiperAreaTabs');
		if(!bar) return;
		// The slide's picture: the one the core shows (it moves into the area "Slide image" while the slide is open)
		var item = card.closest('.gridImage') || card.closest('[data-sw-acc]') || card.closest('li') || card.parentNode;
		var main = item && item.querySelector('.gridImage__overflow img');
		var src = main ? (main.currentSrc || main.getAttribute('src') || '') : '';
		if(!src) {
			var th = item && item.querySelector('.SwiperItem__thumb');
			var m = th && /url\(["']?([^"')]+)["']?\)/.exec(th.style.backgroundImage || '');
			src = m ? m[1] : '';
		}
		setTabThumbs(bar.querySelector('[data-area="slide"]'), src ? [src] : []);
		// The images: the first picture of every image that exists
		var imgs = [];
		card.querySelectorAll('.SwiperImage:not([hidden])').forEach(function(row) {
			var t = row.querySelector('.SwiperBImg__thumb');
			var s = t ? (t.getAttribute('src') || '') : '';
			if(s && imgs.length < 3) imgs.push(s);
		});
		setTabThumbs(bar.querySelector('[data-area="images"]'), imgs);
	}

	function init() {
		document.querySelectorAll('.SwiperSlideFields:not([data-core-docked])').forEach(function(card) {
			try { dockCore(card); } catch(e) { if(window.console) console.error('SwiperSlider dockCore:', e); }
		});
		document.querySelectorAll('.SwiperSlideFields:not([data-areas])').forEach(function(card) {
			var bar = card.querySelector(':scope > .SwiperAreaTabs');
			if(!bar) return;
			card.setAttribute('data-areas', '1');
			bar.addEventListener('click', function(e) {
				var tab = e.target.closest ? e.target.closest('.SwiperAreaTabs__tab') : null;
				if(!tab) return;
				show(card, tab.getAttribute('data-area'), true);
			});
			syncEmpty(card);
			var issue = bar.querySelector('.SwiperAreaTabs__tab[data-issue]');
			show(card, issue ? issue.getAttribute('data-area') : (store('swiperArea') || 'texts'), false);
			if(issue) setTimeout(function() { try { issue.scrollIntoView({ block: 'center' }); } catch(e) {} }, 300);
		});
		document.querySelectorAll('.SwiperSlideFields[data-areas]').forEach(function(card) {
			syncEmpty(card);
			try { syncTabThumbs(card); } catch(e) { /* the tabs work without the pictures */ }
		});
	}

	NS.revealArea = function(node) {
		var area = node && node.closest ? node.closest('.SwiperArea') : null;
		if(!area || !area.classList.contains('is-areahidden')) return;
		var card = area.closest('.SwiperSlideFields');
		if(card) show(card, area.getAttribute('data-area'), false);
	};

	init();
	document.addEventListener('DOMContentLoaded', init);
	if(window.MutationObserver) {
		var timer = null;
		new MutationObserver(function() {
			if(timer) return;
			timer = setTimeout(function() { timer = null; init(); }, 80);
		}).observe(document.documentElement, { childList: true, subtree: true });
	}
})();

/**
 * The left column of an open slide (default image, mobile image, checklist) can be taller than the card on the right when only a
 * short area (e.g. "Slide") is shown: the card gets at least the height of that column, so the next slide does not lie over it.
 */
(function() {
	function sync() {
		document.querySelectorAll('.SwiperSlideFields').forEach(function(card) {
			var docked = document.querySelector('.SwiperChecklist.is-docked[data-for="' + card.getAttribute('data-id') + '"]');
			if(card.getAttribute('data-published') === '0' || !docked || !docked.parentNode) { if(card.style.minHeight) card.style.minHeight = ''; return; }
			var target = docked.parentNode;
			var last = target.lastElementChild;
			if(!last || !(target.offsetWidth || target.offsetHeight)) return;
			var tr = target.getBoundingClientRect();
			var cr = card.getBoundingClientRect();
			// The checklist moves down with the scrolling (translateY): that shift must not count, otherwise the card grows with every scroll
			var shiftY = 0;
			var sm = /translateY\((-?[\d.]+)px\)/.exec(last.style.transform || '');
			if(sm) shiftY = parseFloat(sm[1]) || 0;
			var h = Math.ceil(last.getBoundingClientRect().bottom - shiftY - Math.max(tr.top, cr.top) + 8);
			var want = h > 0 ? h + 'px' : '';
			if(card.style.minHeight !== want) card.style.minHeight = want;
		});
	}
	var queued = false;
	function schedule() {
		if(queued) return;
		queued = true;
		window.requestAnimationFrame(function() { queued = false; sync(); });
	}
	window.addEventListener('resize', schedule);
	document.addEventListener('click', function() { setTimeout(schedule, 50); }, true);
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'hidden'] });
	window.setInterval(function() { if(!document.hidden) sync(); }, 700);
	schedule();
})();

/* "Save + keep slider open": the page is saved as usual; afterwards the slide that was open is opened again (and the page scrolls back) */
(function() {
	var KEY = 'swiperReopen', ACTION = 'swiper_stay';

	function pageKey() {
		var id = '';
		try { id = new URLSearchParams(location.search).get('id') || ''; } catch(e) { id = ''; }
		return location.pathname + '?id=' + id;
	}

	function items() { return Array.prototype.slice.call(document.querySelectorAll('.InputfieldSwiperSlider .gridImage[data-sw-acc]')); }

	function save() {
		var list = items(), open = null, idx = -1;
		list.forEach(function(item, i) { if(item.classList.contains('SwiperItem--open')) { open = item; idx = i; } });
		var data = { page: pageKey(), y: window.pageYOffset || 0, index: idx, id: '', t: Date.now() };
		if(open) {
			var c = open.querySelector('[data-id]');
			if(c) data.id = c.getAttribute('data-id') || '';
		}
		try { window.sessionStorage.setItem(KEY, JSON.stringify(data)); } catch(e) { /* the slide just stays closed */ }
	}

	document.addEventListener('submit', function(e) {
		var form = e.target;
		if(!(form instanceof Element) || !form.querySelector('.InputfieldSwiperSlider')) return;
		if(form.querySelector('input[type="hidden"][value="' + ACTION + '"]') || (e.submitter && e.submitter.value === ACTION)) save();
	}, true);

	function restore() {
		var data = null;
		try { data = JSON.parse(window.sessionStorage.getItem(KEY) || 'null'); } catch(e) { data = null; }
		if(!data) return;
		if(data.page !== pageKey() || Date.now() - data.t > 120000) { try { window.sessionStorage.removeItem(KEY); } catch(e) {} return; }
		var done = function() {
			try { window.sessionStorage.removeItem(KEY); } catch(e) {}
			setTimeout(function() { window.scrollTo(0, data.y || 0); }, 250);
		};
		if(!data.id && data.index < 0) { done(); return; } // no slide was open
		var tries = 0;
		(function attempt() {
			var list = items(), item = null;
			if(data.id) list.forEach(function(it) { if(it.querySelector('[data-id="' + data.id + '"]')) item = it; });
			if(!item && data.index >= 0 && list[data.index]) item = list[data.index];
			var head = item ? item.querySelector('.SwiperItem__head') : null;
			if(!head && ++tries < 40) { setTimeout(attempt, 150); return; } // the slides are built a moment after the page is loaded
			if(head && !item.classList.contains('SwiperItem--open')) head.click();
			done();
		})();
	}

	if(document.readyState === 'complete') restore();
	else window.addEventListener('load', restore);
})();

/* Images in several languages: only after the default language has an image, the other languages can get their own */
(function() {
	'use strict';

	function sync() {
		document.querySelectorAll('.SwiperImage').forEach(function(card) {
			var def = card.querySelector('.SwiperImage__lang[data-default]');
			if(!def) return;
			var cur = def.querySelector('.SwiperBImg__current:not(.SwiperBImg__inherited):not(.SwiperBImg__new)');
			var rm = def.querySelector('.SwiperBImg__remove');
			var has = !!def.querySelector('.SwiperBImg__new') || (!!cur && !(rm && rm.checked));
			card.querySelectorAll('.SwiperImage__lang:not([data-default])').forEach(function(block) {
				var own = !!block.querySelector('.SwiperBImg__current:not(.SwiperBImg__inherited), .SwiperBImg__new');
				var wait = !has && !own;
				var hint = block.querySelector('.SwiperBImg__needdef');
				var pick = block.querySelector('.SwiperBImg__pick');
				var alt = block.querySelector('.SwiperImage__altlang');
				if(hint) hint.hidden = !wait;
				if(pick) pick.hidden = wait;
				if(alt) alt.hidden = wait;
			});
		});
	}

	var timer = null;
	function schedule() {
		clearTimeout(timer);
		timer = setTimeout(sync, 30);
	}
	document.addEventListener('change', schedule);
	document.addEventListener('swiper:blockimage', schedule);
	document.addEventListener('swiper:rowadded', schedule);
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, {childList: true, subtree: true});
	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', schedule);
	else schedule();
})();

/* Text blocks in several languages: the editors of the other languages appear as soon as the default language has a text
   (a language that has a text of its own keeps its editor) */
(function() {
	'use strict';

	function text(ta) {
		if(!ta) return '';
		var inst = window.CKEDITOR && ta.id && window.CKEDITOR.instances && window.CKEDITOR.instances[ta.id];
		var html = inst && inst.status === 'ready' ? inst.getData() : ta.value;
		return String(html).replace(/<[^>]*>/g, '').replace(/&nbsp;|\s/g, '');
	}

	function sync() {
		var def = document.querySelectorAll('.SwiperSlideFields__lang[data-default]');
		def.forEach(function(defLang) {
			var fields = defLang.closest('.SwiperSlideFields') || defLang.parentNode;
			defLang.querySelectorAll('.SwiperBlock[data-block]').forEach(function(row) {
				var n = row.getAttribute('data-block');
				var has = text(row.querySelector(':scope > .SwiperBlock__editor textarea')) !== '';
				fields.querySelectorAll('.SwiperSlideFields__lang:not([data-default]) > .SwiperBlock[data-block="' + n + '"]').forEach(function(other) {
					var editor = other.querySelector(':scope > .SwiperBlock__editor');
					var hint = other.querySelector(':scope > .SwiperBlock__needdef');
					if(!editor || !hint) return;
					var wait = !has && text(editor.querySelector('textarea')) === '';
					editor.hidden = wait;
					hint.hidden = !wait;
				});
			});
		});
	}

	setInterval(sync, 600);
	document.addEventListener('click', function() { setTimeout(sync, 50); });
	if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sync);
	else sync();
})();

/*
 * Top edges of the two columns of an open slide: the language tabs start on the line of the "Published" card, the card of the
 * preview starts on the line of the checklist card (the left column is a floating column, so only a measurement can tell).
 * Only in the wide layout; on small screens the columns stand one above the other and nothing is moved.
 */
(function() {
	var ticking = false;
	var watched = typeof WeakSet === 'function' ? new WeakSet() : null;
	var ro = window.ResizeObserver ? new ResizeObserver(function() { schedule(); }) : null;

	function top(el) { return el.getBoundingClientRect().top; }

	function align() {
		ticking = false;
		document.querySelectorAll('.SwiperSlideFields').forEach(function(card) {
			var item = card.closest('.gridImage');
			var col = item && item.querySelector(':scope > .SwiperLeftCol');
			var tabs = card.querySelector(':scope > .SwiperSlideFields__tabs');
			var prev = card.querySelector('.SwiperPreview');
			var pub = col && col.querySelector('.SwiperSlideFields__published');
			var chk = col && col.querySelector('.SwiperChecklist');
			if(tabs) tabs.style.marginTop = '';
			if(prev) prev.style.marginTop = '';
			if(!col || getComputedStyle(col).float === 'none' || !(col.offsetWidth || col.offsetHeight)) return;
			[tabs, prev, pub, chk].forEach(function(el) {
				if(el && ro && watched && !watched.has(el)) { watched.add(el); ro.observe(el); }
			});
			// The checklist and the tabs may be shifted by their "stay in view" transform: measure without it
			var moved = [tabs, chk].filter(Boolean).map(function(el) { var t = el.style.transform; el.style.transform = 'none'; return [el, t]; });
			try {
				if(tabs && pub && (tabs.offsetHeight || tabs.offsetWidth)) {
					var dt = top(pub) - top(tabs);
					if(Math.abs(dt) > 0.5) tabs.style.marginTop = dt + 'px';
				}
				if(prev && chk && prev.offsetHeight && chk.offsetHeight) {
					var base = parseFloat(getComputedStyle(prev).marginTop) || 0;
					var dp = top(chk) - top(prev);
					if(Math.abs(dp) > 0.5) prev.style.marginTop = Math.max(0, base + dp) + 'px';
					// a second pass when the first one did not hit exactly (margins that collapse)
					dp = top(chk) - top(prev);
					if(Math.abs(dp) > 0.5) prev.style.marginTop = Math.max(0, (parseFloat(getComputedStyle(prev).marginTop) || 0) + dp) + 'px';
				}
			} finally {
				moved.forEach(function(m) { m[0].style.transform = m[1]; });
			}
		});
	}

	function schedule() {
		if(ticking) return;
		ticking = true;
		window.requestAnimationFrame(align);
	}

	window.addEventListener('resize', schedule);
	window.addEventListener('load', function() { window.setTimeout(schedule, 200); });
	document.addEventListener('click', function() { window.setTimeout(schedule, 60); });
	if(window.MutationObserver) new MutationObserver(schedule).observe(document.documentElement, { childList: true, subtree: true });
	schedule();
})();

/*
 * Image section of the separate mobile image: the whole image with a frame of the mobile ratio that can be moved and made smaller
 * (never narrower than the minimum width in image pixels). The frame is stored as "left top width" in percent of the image
 * (hidden field swiper_cropr_<id>); an empty field means the default section. Works with the chosen file before it is saved.
 */
(function() {
	'use strict';

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if(cls) e.className = cls;
		if(text) e.textContent = text;
		return e;
	}

	function build(block) {
		var ratio = (block.getAttribute('data-mcrop-ratio') || '').split(':');
		var r = parseFloat(ratio[0]) / parseFloat(ratio[1]);
		var field = block.querySelector('.SwiperMobile__crop');
		if(!field || !(r > 0)) return;
		var id = (field.name || '').replace(/^swiper_cropr_/, '');
		var minPx = parseInt(block.getAttribute('data-mcrop-min'), 10) || 780;
		var old = block.querySelector('.SwiperCrop--mobileimg');
		var fresh = block.querySelector('.SwiperSlideFields__mobilenew');
		var url = fresh ? fresh.getAttribute('data-url') : block.getAttribute('data-mcrop-url');
		var rm = block.querySelector('input[name^="swiper_mobile_remove_"]');
		if(!url || (rm && rm.checked && !fresh)) {
			if(old) { if(old.sbReset) old.sbReset(); old.remove(); }
			return;
		}
		if(old && old.getAttribute('data-src') === url) return;
		if(old) { if(old.sbReset) old.sbReset(); old.remove(); }
		if(!field.hasAttribute('data-orig')) field.setAttribute('data-orig', field.value);
		// A new file starts with the default section; without a new file the saved section is back
		field.value = fresh ? '' : field.getAttribute('data-orig');

		var W = 0, H = 0, x = 0, y = 0, w = 1, wMin = 1, wMax = 1, own = false;
		var box = el('div', 'SwiperCrop SwiperCrop--mobileimg');
		box.setAttribute('data-src', url);
		box.appendChild(el('div', 'SwiperSlideFields__label', block.getAttribute('data-mcrop-title') || ''));
		var stage = el('div', 'SwiperCrop__stage');
		var img = el('img');
		img.alt = '';
		img.draggable = false;
		stage.appendChild(img);
		var frame = el('div', 'SwiperCrop__frame SwiperCrop__frame--mobile is-active is-own');
		var handle = el('span', 'SwiperCrop__handle');
		frame.appendChild(handle);
		var tag = el('span', 'SwiperCrop__tag');
		tag.appendChild(el('i', 'fa fa-fw fa-mobile'));
		var tagText = document.createTextNode('');
		tag.appendChild(tagText);
		frame.appendChild(tag);
		stage.appendChild(frame);
		box.appendChild(stage);
		// The small picture of the mobile image (next to the file name) shows the chosen section
		var thumb = fresh ? fresh.querySelector('img') : block.querySelector('.SwiperMobile__current .SwiperSlideFields__mobilethumb');
		var thumbBox = thumb ? thumb.parentNode : null;
		box.sbReset = function() {
			if(!thumb || !thumbBox) return;
			thumbBox.style.cssText = '';
			thumb.style.cssText = '';
		};
		function showInThumb() {
			if(!thumb || !thumbBox || !W) return;
			var hh = hf(w);
			thumbBox.style.position = 'relative';
			thumbBox.style.overflow = 'hidden';
			thumbBox.style.aspectRatio = String(r);
			thumbBox.style.margin = '0.4em 0';
			thumb.style.position = 'absolute';
			thumb.style.maxWidth = 'none';
			thumb.style.margin = '0';
			thumb.style.height = 'auto';
			thumb.style.width = (100 / w) + '%';
			thumb.style.left = (-x / w * 100) + '%';
			thumb.style.top = (-y / hh * 100) + '%';
		}
		var info = el('small', 'SwiperCrop__sizeinfo');
		box.appendChild(info);
		var warn = el('small', 'SwiperCrop__warn');
		warn.hidden = true;
		box.appendChild(warn);
		box.appendChild(el('small', 'SwiperCrop__hint', block.getAttribute('data-mcrop-hint') || ''));
		var row = block.querySelector(':scope > .SwiperPicRow');
		if(row && row.parentNode) row.parentNode.insertBefore(box, row.nextSibling);
		else block.appendChild(box);

		function hf(v) { return v * W / (r * H); }
		function clampAll() {
			w = Math.max(wMin, Math.min(wMax, w));
			x = Math.max(0, Math.min(1 - w, x));
			y = Math.max(0, Math.min(1 - hf(w), y));
		}
		function draw() {
			frame.style.left = x * 100 + '%';
			frame.style.top = y * 100 + '%';
			frame.style.width = w * 100 + '%';
			frame.style.height = hf(w) * 100 + '%';
			showInThumb();
			// The frame cannot be made smaller (minimum width) / cannot be moved: grey handle, red frame, tooltip with the reason
			var eps = 0.0005, canGrow = wMax - w > eps, atMin = w - wMin <= eps, full = (1 - w) <= eps && (1 - hf(w)) <= eps;
			handle.classList.toggle('is-min', atMin);
			frame.classList.toggle('is-locked', full);
			var tm = (block.getAttribute('data-mcrop-tmin') || '').replace('%d', minPx), tf = (block.getAttribute('data-mcrop-tfix') || '').replace('%d', minPx);
			handle.title = atMin ? (canGrow ? tm : tf) : '';
			frame.title = full ? (block.getAttribute('data-mcrop-tlock') || '') : '';
			tagText.nodeValue = ' ' + ratio.join(':') + ' \u00B7 ' + Math.round(w * W) + ' \u00D7 ' + Math.round(hf(w) * H) + ' px';
			var fmt = block.getAttribute('data-mcrop-size') || 'Section width: %1$d px (minimum %2$d px)';
			info.textContent = fmt.replace('%1$d', Math.round(w * W)).replace('%2$d', minPx);
		}
		function tell(user) {
			document.dispatchEvent(new CustomEvent('swiper:mobilecrop', { detail: { id: id, size: [W, H], rect: own ? [x * 100, y * 100, w * 100] : null, user: !!user } }));
		}
		function save(change) {
			field.value = own ? (x * 100).toFixed(2) + ' ' + (y * 100).toFixed(2) + ' ' + (w * 100).toFixed(2) : '';
			tell(true);
			if(change) field.dispatchEvent(new Event('change', { bubbles: true }));
		}
		function defaults() {
			w = wMax;
			x = (1 - w) / 2;
			y = (1 - hf(w)) / 2;
			clampAll();
		}

		img.onload = function() {
			W = img.naturalWidth;
			H = img.naturalHeight;
			// A saved image is shown as a small preview version: the pixel sizes are those of the original file
			var ow = parseInt(block.getAttribute('data-mcrop-w'), 10), oh = parseInt(block.getAttribute('data-mcrop-h'), 10);
			if(!fresh && ow > 0 && oh > 0) { W = ow; H = oh; }
			if(!W || !H) return;
			// Too small for the mobile format: note below the frame (the checklist shows it after saving)
			var minH = Math.ceil(minPx / r);
			var wfmt = block.getAttribute('data-mcrop-warn') || '';
			if(wfmt && (W < minPx || H < minH)) {
				warn.textContent = wfmt.replace('%1$d', W).replace('%2$d', H).replace('%3$d', minPx).replace('%4$d', minH);
				warn.hidden = false;
			} else {
				warn.hidden = true;
			}
			stage.style.aspectRatio = W + ' / ' + H;
			wMax = Math.min(1, H * r / W);
			wMin = Math.min(wMax, minPx / W);
			var p = (field.value || '').trim().split(/\s+/).map(parseFloat);
			if(p.length === 3 && p.every(function(n) { return !isNaN(n); })) {
				own = true;
				x = p[0] / 100; y = p[1] / 100; w = p[2] / 100;
				clampAll();
			} else {
				own = false;
				defaults();
			}
			draw();
			tell();
		};
		img.src = url;

		var drag = null;
		stage.addEventListener('pointerdown', function(e) {
			if(!W) return;
			var rect = stage.getBoundingClientRect();
			var px = (e.clientX - rect.left) / rect.width, py = (e.clientY - rect.top) / rect.height;
			if(e.target === handle) drag = { mode: 'size', rect: rect };
			else if(e.target === frame) drag = { mode: 'move', rect: rect, dx: px - x, dy: py - y };
			else {
				// A click outside the frame places its center there
				drag = { mode: 'move', rect: rect, dx: w / 2, dy: hf(w) / 2 };
			}
			try { stage.setPointerCapture(e.pointerId); } catch(err) {}
			e.preventDefault();
			move(e);
		});
		function move(e) {
			if(!drag) return;
			var px = (e.clientX - drag.rect.left) / drag.rect.width, py = (e.clientY - drag.rect.top) / drag.rect.height;
			if(drag.mode === 'size') {
				w = px - x;
				w = Math.min(w, (1 - y) * r * H / W);
			} else {
				x = px - drag.dx;
				y = py - drag.dy;
			}
			clampAll();
			own = true;
			draw();
			save(false);
		}
		stage.addEventListener('pointermove', move);
		function end(e) {
			if(!drag) return;
			drag = null;
			try { stage.releasePointerCapture(e.pointerId); } catch(err) {}
			field.dispatchEvent(new Event('change', { bubbles: true }));
		}
		stage.addEventListener('pointerup', end);
		stage.addEventListener('pointercancel', end);
		stage.addEventListener('dblclick', function(e) {
			var q = frame.getBoundingClientRect();
			if(e.clientX < q.left || e.clientX > q.right || e.clientY < q.top || e.clientY > q.bottom) return;
			own = false;
			defaults();
			draw();
			save(true);
		});
	}

	function setupAll() {
		document.querySelectorAll('.SwiperSlideFields__mobile[data-mcrop-ratio]').forEach(build);
	}

	// A chosen (not yet saved) file, a removed file: the frame follows
	document.addEventListener('swiper:mobileimage', function() { window.setTimeout(setupAll, 0); });
	document.addEventListener('change', function(e) {
		if(e.target && e.target.name && /^swiper_mobile_remove_/.test(e.target.name)) setupAll();
	});
	if(window.MutationObserver) {
		var timer = null;
		new MutationObserver(function() {
			if(timer) return;
			timer = setTimeout(function() { timer = null; setupAll(); }, 100);
		}).observe(document.documentElement, { childList: true, subtree: true });
	}
	document.addEventListener('DOMContentLoaded', setupAll);
	window.addEventListener('load', setupAll);
	setupAll();
})();
