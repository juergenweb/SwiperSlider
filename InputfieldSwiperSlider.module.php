<?php namespace ProcessWire;

/**
 * InputfieldSwiperSlider
 *
 * Admin input for FieldtypeSwiperSlider. Extends InputfieldImage, so uploading, sorting,
 * deleting, renaming and the focus point editor are handled by the core. This class adds,
 * per slide:
 *
 *  - published toggle
 *  - language tabs with several free text blocks (rich text, CKEditor)
 *  - any number of buttons (multilingual label, page or URL link, target, style)
 *  - layout options (text position, alignment, overlay)
 *  - an optional second image for small screens ("mobile image")
 *
 * The mobile image is stored as an additional file in the same field. It is flagged with
 * role "mobile" in its filedata, hidden from the slide list and linked from its slide.
 */
class InputfieldSwiperSlider extends InputfieldImage {

	/**
	 * Settings rows of buttons and icons that are not saved yet: only this many are built beyond the saved ones (the form would
	 * carry a row, with thousands of controls, for every possible element). More can be added after saving the page.
	 */
	const SPARE_ROWS = 3;

	/** Text blocks whose styling was written already (slide id _ block number), see renderLanguageFields() */
	protected $styled = array();

	/** Recommended minimum width (px) of a mobile image */
	const MOBILE_MIN_WIDTH = 780;

	/**
	 * @return array
	 */
	public static function getModuleInfo() {
		return array(
			'title' => 'Swiper Slider',
			'version' => 101,
			'summary' => 'Admin input for slides with image, multilingual texts and buttons.',
			'icon' => 'sliders',
			'requires' => array('FieldtypeSwiperSlider'),
		);
	}

	public function __construct() {
		parent::__construct();
		$this->wire()->classLoader->addNamespace('ProcessWire', __DIR__ . '/classes/');
		// Show the slider in its own tab of the page editor (the core's "Presentation: Tab", offered as a simple switch)
		$this->set('ownTab', 0);
	}

	/**
	 * With "Show in its own tab" every open or closed presentation becomes the core's tab presentation,
	 * whatever order the field settings are applied in. Hidden, locked and other variants are kept.
	 *
	 * @param string $key
	 * @param mixed $value
	 * @return $this
	 */
	public function set($key, $value) {
		$variants = array(Inputfield::collapsedNo, Inputfield::collapsedYes, Inputfield::collapsedBlank, Inputfield::collapsedPopulated);
		if($key === 'collapsed' && $this->get('ownTab') && is_numeric($value) && in_array((int) $value, $variants, true)) {
			$value = Inputfield::collapsedTab;
		}
		parent::set($key, $value);
		if($key === 'ownTab' && $value && in_array((int) $this->get('collapsed'), $variants, true)) {
			parent::set('collapsed', Inputfield::collapsedTab);
		}
		return $this;
	}

	/**
	 * Setting "Warn about low contrast" of the main module (on unless it was turned off)
	 *
	 * @return bool
	 */
	protected function contrastWarnings() {
		$m = $this->wire()->modules->get('SwiperSlider');
		return !$m || $m->get('contrastWarnings') === null || (bool) $m->get('contrastWarnings');
	}

	/**
	 * Input settings of the field: the core's plus "Show in its own tab"
	 *
	 * @return InputfieldWrapper
	 */
	public function ___getConfigInputfields() {
		$inputfields = parent::___getConfigInputfields();

		/** @var InputfieldCheckbox $f */
		$f = $this->wire()->modules->get('InputfieldCheckbox');
		$f->attr('name', 'ownTab');
		$f->label = $this->_('Show in its own tab');
		$f->label2 = $this->_('Show this slider in its own tab next to the content instead of between the other fields');
		$f->icon = 'columns';
		$f->attr('value', 1);
		$f->attr('checked', $this->get('ownTab') ? 'checked' : '');
		$f->notes = $this->_('Same as "Presentation: Tab" of the field, in one step.');
		$inputfields->add($f);

		/** @var InputfieldText $f */
		$f = $this->wire()->modules->get('InputfieldText');
		$f->attr('name', 'tabLabel');
		$f->label = $this->_('Tab label');
		$f->description = $this->_('Name of the tab. Empty = label of the field.');
		$f->attr('value', (string) $this->get('tabLabel'));
		$f->showIf = 'ownTab=1';
		$inputfields->add($f);

		return $inputfields;
	}

	/**
	 * Add admin assets
	 *
	 * @param Inputfield|null $parent
	 * @param bool $renderValueMode
	 * @return bool
	 */
	public function renderReady(?Inputfield $parent = null, $renderValueMode = false) {

		// The extra fields are shown inline per slide, which needs the list layout
		$this->set('gridMode', 'list');

		// The core JavaScript and CSS find their inputs by the wrapper classes
		// ".InputfieldImage" and ".InputfieldFile", which a subclass does not get automatically.
		// Without them uploads (choose file / drag & drop), sorting and the image editor do nothing.
		$this->addClass('InputfieldImage', 'wrapClass');
		$this->addClass('InputfieldFile', 'wrapClass');

		// The core only loads InputfieldImage.js/css when that exact module is rendered
		$this->wire()->modules->loadModuleFileAssets('InputfieldImage');

		$config = $this->wire()->config;
		$url = $config->urls->get('SwiperSlider') . 'assets/admin/';
		$v = self::getModuleInfo()['version'];
		$config->styles->add($url . "InputfieldSwiperSlider.css?v=" . $this->assetVersion('admin/InputfieldSwiperSlider.css'));
		$config->scripts->add($url . "InputfieldSwiperSlider.js?v=" . $this->assetVersion('admin/InputfieldSwiperSlider.js'));
		$config->scripts->add($url . "SwiperPreview.js?v=" . $this->assetVersion('admin/SwiperPreview.js'));

		// @font-face rules of the custom fonts for the preview and the editing areas (the admin script reads them)
		$fontCss = SwiperSliderFonts::fontFaceCss($this->availableFonts(), true);
		$cfg = array('iconsUrl' => $config->urls->get('SwiperSlider') . 'assets/icons/icons.json?v=' . $v);
		// Own icon folder (module setting): list of its icons for the script
		$iconSetUrl = SwiperSliderIconSet::listUrl();
		if($iconSetUrl !== '') {
			$cfg['iconSetUrl'] = $iconSetUrl;
			$cfg['iconSetStandard'] = $this->_('Standard icons');
		}
		$cfg['iconSearch'] = $this->_('Search icons (e.g. mail, shopping-cart)');
		$cfg['iconNone'] = $this->_('No icon found');
		// Number of form fields PHP accepts: the form is not sent when it has more (see InputfieldSwiperSlider.js)
		$maxVars = (int) ini_get('max_input_vars');
		if($maxVars > 0) {
			$cfg['maxInputVars'] = $maxVars;
			$cfg['maxInputMsg'] = $this->_('The page was not saved: this form has %1$d fields, but PHP accepts only %2$d (max_input_vars). Fields beyond the limit would be lost. Please increase max_input_vars in php.ini (e.g. to 5000) and restart the web server, or remove slides or elements.');
		}
		if($fontCss !== '') $cfg['fontCss'] = $fontCss;
		$cfg['fxCss'] = SwiperSliderEffects::css();
		$config->js('SwiperSlider', $cfg);

		// Load the rich text editor's script on every page, so that text blocks added to a freshly uploaded slide (AJAX) can start it
		if(!$config->ajax) $this->createEditor('swiper_editor_assets', '');

		return parent::renderReady($parent, $renderValueMode);
	}

	/* ------------------------------------------------------------------
	 * Rendering
	 * ---------------------------------------------------------------- */

	/**
	 * Render the slide list without the mobile helper files
	 *
	 * @param Pagefiles|null $value
	 * @return string
	 */
	protected function ___renderList($value) {

		if($value instanceof Pagefiles) {
			// Do the core's temp file cleanup on the full list first
			$this->renderListReady($value);

			$visible = new WireArray();
			foreach($value as $item) {
				if($item instanceof SwiperSlide && $item->isAuxFile()) continue;
				$visible->add($item);
			}
			$value = $visible;
		}

		return parent::___renderList($value);
	}

	/**
	 * Render the extra fields of one slide (called by InputfieldImage for each item)
	 *
	 * @param Pageimage|Pagefile $pagefile
	 * @param string $id Unique ID of this item in the form
	 * @param int $n
	 * @return string
	 */
	protected function ___renderAdditionalFields($pagefile, $id, $n) {

		if(!$pagefile instanceof SwiperSlide) return '';

		$data = $pagefile->blockData(); // old headline/text values appear as blocks 1 and 2
		$langs = $this->languageList();
		$multi = count($langs) > 1;
		$s = $this->wire()->sanitizer;

		// Text blocks shown: those with content in any language
		$blockCount = $this->blockCount();
		$activeBlocks = array(); // text is optional: the first block appears with "Add text block"
		for($b = 1; $b <= $blockCount; $b++) {
			foreach($langs as $lang) {
				$k = SwiperSliderLang::key(SwiperSlide::blockName($b), $lang);
				if(isset($data[$k]) && is_string($data[$k]) && trim(strip_tags($data[$k], '<img>')) !== '') $activeBlocks[$b] = true;
			}
		}


		// Header of the slide when it is closed (see the accordion in InputfieldSwiperSlider.js): the first text of the
		// first language, else the file name. A slide that was just uploaded is open.
		$title = '';
		if($langs) {
			$first = reset($langs);
			for($b = 1; $b <= $blockCount && $title === ''; $b++) {
				$k = SwiperSliderLang::key(SwiperSlide::blockName($b), $first);
				if(!isset($data[$k]) || !is_string($data[$k])) continue;
				$text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(array('<br>', '<br/>', '<br />', '</p>'), ' ', $data[$k])), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
				if($text !== '') $title = mb_strlen($text) > 90 ? mb_substr($text, 0, 90) . '…' : $text;
			}
		}
		if($title === '') $title = $pagefile->basename();
		$checks = $this->wire(new SwiperSliderChecks())->run($pagefile, array('autoplay' => (bool) $this->option('autoplay'), 'autoplayDelay' => (int) $this->option('autoplayDelay'), 'imageWidths' => (string) $this->option('imageWidths'), 'mobileRatio' => (string) $this->option('mobileRatio'), 'imageRatio' => (string) $this->option('imageRatio'), 'mobileMinWidth' => self::MOBILE_MIN_WIDTH, 'contrast' => $this->contrastWarnings()));
		$openChecks = $this->wire(new SwiperSliderChecks())->countOpen($checks);
		$todoChecks = 0; // errors (to do) and notes (warnings, hints) are shown differently in the header of the slide
		$warnChecks = 0; // warnings: a warning triangle (wins over notes)
		$infoChecks = 0; // notes: blue info mark
		foreach($checks as $check) {
			if($check->status === 'todo') $todoChecks++;
			elseif($check->status === 'warning') $warnChecks++;
			elseif($check->status !== 'ok') $infoChecks++;
		}
		$out = "<div class='SwiperSlideFields' data-id='" . $s->entities($id) . "'" .
			" data-title='" . $s->entities($title) . "'" .
			" data-published='" . ($pagefile->isPublished() ? '1' : '0') . "'" .
			($pagefile->isTemp() ? " data-new='1'" : '') .
			(!$activeBlocks && !count($pagefile->getButtons()) ? " data-sw-empty='1'" : '') .
			" data-crop='" . $s->entities(json_encode($this->cropInfo($pagefile), JSON_UNESCAPED_SLASHES)) . "'" .
			($openChecks ? " data-checks='$openChecks' data-checks-label='" . $s->entities(sprintf($this->_('%d open points in the checklist'), $openChecks)) . "'" : '') .
			($todoChecks ? " data-checks-todo='$todoChecks' data-checks-todo-label='" . $s->entities(sprintf($this->_('%d open points in the checklist'), $todoChecks)) . "'" : '') .
			($warnChecks ? " data-checks-warn='$warnChecks' data-checks-warn-label='" . $s->entities(sprintf($this->_('%d warnings in the checklist'), $warnChecks)) . "'" : '') .
			($infoChecks ? " data-checks-info='$infoChecks' data-checks-info-label='" . $s->entities(sprintf($this->_('%d notes in the checklist'), $infoChecks)) . "'" : '') .
			" data-check-items='" . $s->entities(json_encode($this->checkItems($checks), JSON_UNESCAPED_UNICODE)) . "'" .
			" data-unpublished='" . $s->entities($this->_('Unpublished')) . "'" .
			" data-meta='" . $s->entities(implode(' · ', array_filter(array(
				method_exists($pagefile, 'filesizeStr') ? $pagefile->filesizeStr() : '',
				((int) $pagefile->width && (int) $pagefile->height) ? ((int) $pagefile->width . '×' . (int) $pagefile->height) : '',
				$pagefile->basename
			)))) . "'" .
			" data-checks-ok='" . $s->entities($this->_('Checklist: nothing open')) . "'" .
			" data-preview-label='" . $s->entities($this->_('More settings for this element, such as styling, position and animation, are made in the preview above: click the element there to see its settings.')) . "'" .
			" data-preview-link='" . $s->entities($this->_('Go to the settings of this element')) . "'" .
			" data-preview-link-title='" . $s->entities($this->_('Scroll up to the preview and open the settings of this element')) . "'" .
			" data-alt-label='" . $s->entities($this->_('Alt text (image description)')) . "'" .
			" data-switch-fmt='" . $s->entities($this->_('Switch to %s')) . "'" .
			" data-top-label='" . $s->entities($this->_('Back to top')) . "'" .
			" data-toggle-label='" . $s->entities($this->_('Show or hide the slide settings')) . "'>";
		$out .= "<input type='hidden' name='swiper_present_$id' value='1'>";

		// Published toggle
		$checked = $pagefile->isPublished() ? " checked='checked'" : '';
		// The hidden marker travels with the switch: without it (the switch is not in the form) the saved state stays as it is
		$out .= "<div class='SwiperSlideFields__published'><input type='hidden' name='swiper_pubmark_$id' value='1'><label class='SwiperSwitch'>" .
			"<input type='checkbox' name='swiper_published_$id' value='1' autocomplete='off'$checked>" .
			"<span class='SwiperSwitch__track' aria-hidden='true'></span>" .
			"<span class='SwiperSwitch__text'>" .
			"<strong class='SwiperSwitch__on'>" . $s->entities($this->_('Published')) . "</strong>" .
			"<strong class='SwiperSwitch__off'>" . $s->entities($this->_('Draft')) . "</strong>" .
			"<small class='SwiperSwitch__off'>" . $s->entities($this->_('Not shown on the website. The settings stay hidden until you publish the slide.')) . "</small>" .
			"</span></label></div>";

		// Language tabs (above the preview: the language decides what the preview, the texts, the buttons and the images show)
		if($multi) {
			$out .= "<div class='SwiperSlideFields__tabs' role='tablist'>";
			foreach($langs as $i => $lang) {
				$active = $i === 0 ? ' is-active' : '';
				$title = $s->entities($lang->get('title|name'));
				$out .= "<button type='button' class='SwiperSlideFields__tab$active' data-lang='$lang->id'>$title</button>";
			}
			$out .= "</div>";
		}

		// Live preview with drag & drop text position
		$out .= $this->renderPreview($pagefile, $id);

		// Areas of the slide as tabs: texts, images, buttons, slide (a red mark shows an area with a problem from the last save)
		$issues = $this->takeAreaIssues($id);
		$areas = array(
			'slide' => $this->_('Slide image'),
			'texts' => $this->_('Texts'),
			'images' => $this->_('Images'),
			'icons' => $this->_('Icons'),
			'buttons' => $this->_('Buttons'),
		);
		// Open points of the checklist (to do / worth knowing / note) per area: orange warning; problems of the last save: red error (wins)
		$warn = array();
		foreach($checks as $check) {
			if(!in_array($check->status, array('todo', 'warning', 'info'), true)) continue;
			$cname = (string) $check->name;
			$area = '';
			if($check->group === 'buttons') $area = 'buttons';
			else if($check->group === 'image') $area = 'slide';
			else if(preg_match('/^translation(Text|Button|Alt|Image)/', $cname, $m)) $area = $m[1] === 'Text' ? 'texts' : ($m[1] === 'Button' ? 'buttons' : ($m[1] === 'Image' ? 'images' : 'slide'));
			else if(preg_match('/^(?:hidden|timeline)_(blk|btn|img|ico)\d+$/', $cname, $m)) $area = $m[1] === 'blk' ? 'texts' : ($m[1] === 'btn' ? 'buttons' : ($m[1] === 'ico' ? 'icons' : 'images'));
			if($area !== '') $warn[$area] = 1;
		}
		$iconErr = "<svg class='SwiperAreaTabs__mark SwiperAreaTabs__mark--error' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><circle cx='12' cy='12' r='10'/><path d='M12 7v6'/><path d='M12 17h.01'/></svg>";
		$iconWarn = "<svg class='SwiperAreaTabs__mark SwiperAreaTabs__mark--warn' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z'/><path d='M12 9v4'/><path d='M12 17h.01'/></svg>";
		$out .= "<div class='SwiperAreaTabs' role='tablist' data-id='" . $s->entities($id) . "'>";
		foreach($areas as $key => $label) {
			$isErr = isset($issues[$key]);
			$isWarn = !$isErr && isset($warn[$key]);
			$out .= "<button type='button' class='SwiperAreaTabs__tab" . ($isErr ? ' has-issue' : ($isWarn ? ' has-warning' : '')) . "' role='tab' data-area='$key'" . ($isErr ? " data-issue='1'" : '') . ">" .
				"<span>" . $s->entities($label) . "</span>" . ($isErr ? $iconErr : ($isWarn ? $iconWarn : '')) . "</button>";
		}
		$out .= "</div>";

		// Text blocks per language
		$out .= "<div class='SwiperArea' data-area='texts'>";
		$this->styled = array(); // the styling of the text blocks is written once per slide
		foreach($langs as $i => $lang) {
			$out .= $this->renderLanguageFields($pagefile, $id, $data, $lang, $i === 0, $multi, $activeBlocks);
		}
		if($blockCount > 0) {
			$full = count($activeBlocks) >= $blockCount ? ' hidden' : '';
			$out .= "<p class='SwiperBlocks__bar'$full><button type='button' class='ui-button ui-widget ui-corner-all SwiperBlocks__add' data-count='$blockCount'>" .
				"<span class='ui-button-text'>" . $s->entities($this->_('Add text block')) . "</span></button></p>";
		}

		$out .= "</div>";

		// Images (own elements, like the text blocks)
		$out .= "<div class='SwiperArea' data-area='images'>" . $this->renderImagesEditor($pagefile, $id, $langs, $multi) . "</div>";

		// Icons (own elements, like the images)
		$out .= "<div class='SwiperArea' data-area='icons'>" . $this->renderIconsEditor($pagefile, $id, $langs, $multi) . "</div>";

		// Buttons
		$out .= "<div class='SwiperArea' data-area='buttons'>" . $this->renderButtonsEditor($id, $data, $langs, $multi, $pagefile) . "</div>";

		// Slide: layout, mobile image, checklist
		$out .= "<div class='SwiperArea' data-area='slide'>";
		$out .= $this->renderLayoutFields($pagefile, $id);
		$out .= $this->renderMobileField($pagefile, $id);
		$out .= "</div>";
		// The checklist is not part of an area: it stays visible whichever tab is open
		$out .= $this->renderChecklist($checks, $id);

		$out .= "</div>";

		// On a normal page load the slide is built when it comes near the visible area (InputfieldSwiperSlider.js): until then the page
		// holds the markup only in a <template> (inert, no form fields, no scripts). A slide whose fields were never part of the form
		// is skipped when saving (see processInputFile), so it keeps its settings.
		if(!($this->wire()->config->ajax || $this->isAjax)) {
			$out = "<div class='SwiperLazy' data-id='" . $s->entities($id) . "'><p class='SwiperLazy__note'>" . $s->entities($this->_('Loading slide…')) . "</p><template>" . $out . "</template></div>";
		}
		return $out;
	}

	/**
	 * All languages for the pills of a translation check, in the order of the languages: id, name and whether the entry is there (ok). The default language always has it, a check only exists when the default language is filled.
	 *
	 * @param WireData $check
	 * @return array
	 */
	protected function checkLanguages(WireData $check) {
		$out = array();
		$languages = $this->wire()->languages;
		if(!$languages) return $out;
		$missing = array_map('intval', (array) $check->get('langs'));
		if(!$missing) return $out;
		foreach($languages as $language) {
			$id = (int) $language->id;
			$out[] = array('id' => $id, 'name' => (string) $language->get('title|name'), 'ok' => in_array($id, $missing, true) ? 0 : 1);
		}
		return $out;
	}

	/**
	 * Open checks as plain data: the editor shows each of them next to the field it is about
	 *
	 * @param WireData[] $checks
	 * @return array
	 */
	protected function checkItems(array $checks) {
		$items = array();
		foreach($checks as $check) {
			if($check->status === 'ok') continue;
			$items[] = array('n' => (string) $check->name, 's' => (string) $check->status, 'l' => (string) $check->label, 't' => (string) $check->note, 'g' => $this->checkLanguages($check));
		}
		return $items;
	}

	/**
	 * Checklist of a slide: image, buttons, translations, timelines and hidden elements
	 *
	 * @param WireData[] $checks See SwiperSliderChecks::run()
	 * @param string $id Slide id
	 * @return string
	 */
	protected function renderChecklist(array $checks, $id) {

		if(!count($checks)) return '';
		$s = $this->wire()->sanitizer;
		$icons = array('ok' => 'fa-check-circle', 'todo' => 'fa-exclamation-circle', 'warning' => 'fa-exclamation-triangle', 'info' => 'fa-info-circle');
		$words = array(
			'ok' => $this->_('Fine:'),
			'todo' => $this->_('To do:'),
			'warning' => $this->_('Worth knowing:'),
			'info' => $this->_('Note:'),
		);
		$titles = array(
			'image' => $this->_('Image'),
			'buttons' => $this->_('Buttons'),
			'translations' => $this->_('Translations'),
			'timeline' => $this->_('Timeline'),
			'hidden' => $this->_('Hidden elements'),
		);

		$groups = array();
		foreach($checks as $check) $groups[$check->group][] = $check;
		// Within a chapter: to do first, then warnings, then notes, the ticks last (the order of the checks stays as it was inside each kind)
		$rank = array('todo' => 0, 'warning' => 1, 'info' => 2, 'ok' => 3);
		foreach($groups as $g => $list) {
			$keyed = array();
			foreach($list as $i => $check) $keyed[] = array(isset($rank[$check->status]) ? $rank[$check->status] : 2, $i, $check);
			usort($keyed, function($a, $b) { return $a[0] === $b[0] ? $a[1] - $b[1] : $a[0] - $b[0]; });
			$groups[$g] = array_map(function($k) { return $k[2]; }, $keyed);
		}

		// Closed by default: a bar with the number of open points per kind, a click opens the list
		$counts = array('todo' => 0, 'warning' => 0, 'info' => 0);
		foreach($checks as $check) {
			if(isset($counts[$check->status])) $counts[$check->status]++;
		}
		$words2 = array(
			'todo' => array($this->_('Task'), $this->_('Tasks')),
			'warning' => array($this->_('Warning'), $this->_('Warnings')),
			'info' => array($this->_('Hint'), $this->_('Hints')),
		);
		$pills = '';
		foreach($counts as $kind => $n) {
			if(!$n) continue;
			$pills .= "<span class='SwiperChecklist__pill SwiperChecklist__pill--$kind'><span class='SwiperChecklist__num'>$n</span>" .
				"<span class='SwiperChecklist__txt'>" . $s->entities($words2[$kind][$n === 1 ? 0 : 1]) . "</span></span>";
		}
		if($pills === '') $pills = "<span class='SwiperChecklist__pill SwiperChecklist__pill--ok'><span class='SwiperChecklist__num'>✓</span>" .
			"<span class='SwiperChecklist__txt'>" . $s->entities($this->_('All fine')) . "</span></span>";
		$out = "<div class='SwiperChecklist' role='group' aria-labelledby='swiper_checks_$id'>";
		$out .= "<button type='button' class='SwiperChecklist__toggle' aria-expanded='false' title='" . $s->entities($this->_('Show or hide the checklist')) . "'>" .
			"<span class='SwiperSlideFields__label SwiperChecklist__heading' id='swiper_checks_$id'>" . $s->entities($this->_('Checklist')) . "</span>" .
			"<span class='SwiperChecklist__pills'>$pills</span>" .
			"<svg class='SwiperChecklist__chev' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M6 9l6 6 6-6'/></svg></button>";
		$out .= "<div class='SwiperChecklist__body'>";
		foreach($titles as $group => $title) {
			if(empty($groups[$group])) continue;
			$out .= "<div class='SwiperChecklist__group'><div class='SwiperChecklist__title'>" . $s->entities($title) . "</div><ul class='SwiperChecklist__list'>";
			foreach($groups[$group] as $check) {
				$status = isset($icons[$check->status]) ? $check->status : 'info';
				$note = strlen((string) $check->note) ? "<span class='SwiperChecklist__note'>" . $s->entities($check->note) . "</span>" : '';
				$jump = $status !== 'ok' ? " data-check='" . $s->entities($check->name) . "'" . (count((array) $check->get('langs')) ? " data-langs='" . implode(',', array_map('intval', (array) $check->get('langs'))) . "'" : '') . " role='link' tabindex='0' title='" . $s->entities($this->_('Jump to the field')) . "'" : '';
				$out .= "<li class='SwiperChecklist__item SwiperChecklist__item--$status'$jump>" .
					"<i class='fa fa-fw {$icons[$status]}' aria-hidden='true'></i>" .
					"<span class='SwiperChecklist__text'><span class='SwiperChecklist__sr'>" . $s->entities($words[$status]) . " </span>" .
					"<span class='SwiperChecklist__label'>" . $s->entities($check->label) . "</span>$note</span></li>";
			}
			$out .= "</ul></div>";
		}
		$out .= "<small class='SwiperChecklist__hint'>" . $s->entities($this->_('The checklist shows the state of the last save.')) . "</small>";
		$out .= "</div></div>";
		return $out;
	}

	/**
	 * Text blocks of one language (all blocks are rendered, unused ones are hidden until "Add text block")
	 *
	 * @param SwiperSlide $slide
	 * @param string $id
	 * @param array $data Slide data including the blocks
	 * @param Language|null $lang
	 * @param bool $first Is this the visible tab?
	 * @param bool $multi
	 * @param array $active Block number => true for the blocks that are shown
	 * @return string
	 */
	protected function renderLanguageFields(SwiperSlide $slide, $id, array $data, $lang, $first, $multi, array $active) {

		$s = $this->wire()->sanitizer;
		$langId = $lang ? (int) $lang->id : 0;
		$editable = $this->isEditableLanguage($lang);
		$suffix = $this->langSuffix($lang);

		$hidden = $multi && !$first ? ' hidden' : '';
		$out = "<div class='SwiperSlideFields__lang' data-lang='$langId'" . ($multi && $lang && $lang->isDefault() ? " data-default='1'" : '') . "$hidden>";

		for($n = 1; $n <= $this->blockCount(); $n++) {
			$key = SwiperSliderLang::key(SwiperSlide::blockName($n), $lang);
			$value = isset($data[$key]) && is_string($data[$key]) ? $data[$key] : '';
			$name = "swiper_blk{$n}{$suffix}_$id";

			if(!$editable) {
				// Keep the values of languages the user may not edit
				$out .= "<input type='hidden' name='$name' value='" . $s->entities($value) . "'>";
				continue;
			}

			// A text block nobody uses yet is empty: its content (editor, buttons, styling) waits in a <template> and is built when the
			// block is added ("Add text block", see showNextBlock in InputfieldSwiperSlider.js). The form stays small.
			$unused = !isset($active[$n]);
			$off = $unused ? ' hidden' : '';
			$out .= "<div class='SwiperSlideFields__row SwiperBlock' data-block='$n'$off>";
			if($unused) $out .= "<template>";
			$sync = '';
			if($multi) {
				$sync = "<span class='SwiperBlock__syncwrap'><button type='button' class='SwiperBlock__sync' title='" . $s->entities($this->_('Copies the formatting of the paragraphs (style, alignment, font, size, effects, lists) to this text block in the other languages. The texts stay unchanged. Formatting of single words is not copied.')) . "' " .
					"data-done='" . $s->entities($this->_('Formatting copied to: %s')) . "' data-skip='" . $s->entities($this->_('Not changed (different number of paragraphs or empty): %s')) . "' data-none='" . $s->entities($this->_('Nothing to copy: the text is empty.')) . "'>" .
					"<svg viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><rect x='9' y='9' width='13' height='13' rx='2'/><path d='M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1'/></svg>" .
					"<span>" . $s->entities($this->_('Copy formatting to other languages')) . "</span></button><span class='SwiperBlock__syncmsg' role='status'></span></span>";
			}
			$removeBtn = "<button type='button' class='SwiperBlock__remove' title='" . $s->entities($this->_('Remove this text block')) . "'>" .
					"<svg viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M3 6h18'/><path d='M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/><path d='M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6'/><path d='M10 11v6'/><path d='M14 11v6'/></svg>" .
					"<span>" . $s->entities($this->_('Remove text block')) . "</span></button>";
			$out .= "<div class='SwiperBlock__head'><label>" . $s->entities(sprintf($this->_('Text %d'), $n)) . "</label>" . $sync .
				"<span class='SwiperMove'" . (count($active) < 2 ? ' hidden' : '') . "><span class='SwiperMove__label' tabindex='0' title='" . $s->entities($this->_('The order decides which element is read first by screen readers and the Tab key, which one lies on top when elements overlap, and in which sequence "Stagger blocks" sets the start times. It does not change the position on the image. Texts always come before buttons.')) . "'>" . $s->entities($this->_('Order')) . " <span class='SwiperMove__info' aria-hidden='true'>i</span></span><span class='SwiperMove__btns SwiperBlock__move'>" .
				"<button type='button' class='SwiperBlock__up' title='" . $s->entities($this->_('Move up one position')) . "' aria-label='" . $s->entities($this->_('Move up one position')) . "'><svg viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='m18 15-6-6-6 6'/></svg></button>" .
				"<button type='button' class='SwiperBlock__down' title='" . $s->entities($this->_('Move down one position')) . "' aria-label='" . $s->entities($this->_('Move down one position')) . "'><svg viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='m6 9 6 6 6-6'/></svg></button></span></span>" . $removeBtn . "</div>";
			// Other languages get their editor after the default language has a text (shown / hidden by InputfieldSwiperSlider.js)
			if($multi && $lang && !$lang->isDefault()) {
				$out .= "<small class='SwiperBlock__needdef' hidden>" . $s->entities($this->_('Write the text in the default language first. Then you can translate it for the other languages.')) . "</small>";
			}
			$out .= "<div class='SwiperBlock__editor'>" . $this->renderBlockEditor($name, $value) . "</div>";
			// The styling is the same for every language (background, border, shadow, effects): it exists once per text block, in the row
			// of the first language that can be edited (a copy per language would triple the form)
			$styledKey = $id . '_' . $n;
			if(empty($this->styled[$styledKey])) {
				$this->styled[$styledKey] = true;
				// CSS class(es) of the text block: the same in all languages
				$out .= "<label class='SwiperBtnField SwiperBlock__classfield'><span class='SwiperBtnField__label'>" . $s->entities($this->_('CSS class')) . "</span>" .
					"<input type='text' maxlength='100' class='SwiperBlock__class uk-input' placeholder='" . $s->entities($this->_('CSS class')) . "' title='" .
					$s->entities($this->_('Additional CSS class(es) for this text block, separated by spaces')) . "' name='swiper_bcls_{$id}_{$n}' value='" . $s->entities($slide->blockClass($n)) . "'>" .
					"<small class='SwiperBlock__classhint'>" . $s->entities($this->_('With a CSS class the look of the text block comes from this class only: background, form, border, shadow and text effects next to the preview are hidden.')) . "</small></label>";
				$out .= $this->renderStyling($n, $slide, $id, $lang);
			}
			if($unused) $out .= "</template>";
			$out .= "</div>";
		}

		$out .= "</div>";
		return $out;
	}

	/**
	 * Number of text blocks per slide (field setting)
	 *
	 * @return int 1-8
	 */
	protected function blockCount() {
		$n = (int) $this->option('maxBlocks');
		return max(1, min(SwiperSlide::MAX_BLOCKS, $n ?: 4));
	}

	/**
	 * URLs of the saved images of the text blocks for the preview
	 *
	 * @param SwiperSlide $slide
	 * @return array Block name => (language ID => URL)
	 */
	protected function imageUrls(SwiperSlide $slide) {
		$out = array();
		for($n = 1; $n <= SwiperSlide::MAX_IMAGES; $n++) {
			foreach($this->languageList() as $lang) {
				$lid = $lang ? (int) $lang->id : 0;
				$file = $slide->imageFile($n, $lid);
				if(!$file) continue;
				$url = $this->versionedUrl($file);
				if(!in_array(strtolower($file->ext()), array('svg', 'gif'), true)) {
					try { $url = $this->versionedUrl($file->width(800)); } catch(\Exception $e) { $url = $this->versionedUrl($file); }
				}
				$out[SwiperSlide::imageName($n)][$lid] = $url;
			}
		}
		return $out;
	}

	/**
	 * Images of a slide: up to four elements (img1 ... img4), each with a file and an alt text per language.
	 * The files are uploaded when the page is saved (the file inputs are created by JavaScript).
	 *
	 * @param SwiperSlide $slide
	 * @param string $id
	 * @param array $langs Language|null
	 * @param bool $multi
	 * @return string
	 */
	protected function renderImagesEditor(SwiperSlide $slide, $id, array $langs, $multi) {
		$s = $this->wire()->sanitizer;
		$max = SwiperSlide::MAX_IMAGES;
		$rows = '';
		$shown = 0;
		for($n = 1; $n <= $max; $n++) {
			$has = false;
			$langHtml = '';
			$defLid = $langs && reset($langs) ? (int) reset($langs)->id : 0;
			// CSS class(es) of the image: the same in all languages, shown in the tab of the default language only
			$classHtml = "<label class='SwiperImage__alt'><span>" . $s->entities($this->_('CSS class')) . "</span> <input type='text' maxlength='100' class='SwiperImage__class' placeholder='" . $s->entities($this->_('CSS class')) . "' title='" .
				$s->entities($this->_('Additional CSS class(es) for this image, separated by spaces')) . "' name='swiper_icls_{$id}_{$n}' value='" . $s->entities($slide->imageClass($n)) . "'>" .
				"<small class='SwiperImage__classhint'>" . $s->entities($this->_('With a CSS class the look of the image comes from this class only: styling and rotation next to the preview are hidden.')) . "</small></label>";

			$defFile = $multi ? $slide->imageFile($n, $defLid) : null;
			foreach($langs as $li => $lang) {
				$lid = $lang ? (int) $lang->id : 0;
				$file = $slide->imageFile($n, $lid);
				if($file) $has = true;
				$inherits = $multi && !$file && $lid !== $defLid && $defFile;
				// One language at a time: the language tab above decides which block is shown (activateLanguage)
				$langHtml .= "<div class='SwiperImage__lang'" . ($multi ? " data-lang='$lid'" . ($lid === $defLid ? " data-default='1'" : '') . ($li > 0 ? ' hidden' : '') : '') . ">";
				if($multi && $lang) $langHtml .= "<span class='SwiperImage__langname'>" . $s->entities($lang->get('title|name')) . "</span>";
				if($inherits) {
					$dthumb = $defFile->url;
					if(!in_array(strtolower($defFile->ext()), array('svg', 'gif'), true)) {
						try { $dthumb = $defFile->width(400)->url; } catch(\Exception $e) { $dthumb = $defFile->url; }
					}
					$langHtml .= "<div class='SwiperBImg__current SwiperBImg__inherited'><img src='" . $s->entities($dthumb) . "' alt='' class='SwiperBImg__thumb'>" .
						"<span>" . $s->entities($this->_('Uses the image of the default language.')) . "</span></div>";
				}
				if($file) {
					$thumb = $file->url;
					if(!in_array(strtolower($file->ext()), array('svg', 'gif'), true)) {
						try { $thumb = $file->width(400)->url; } catch(\Exception $e) { $thumb = $file->url; }
					}
					$langHtml .= "<div class='SwiperBImg__current'><img src='" . $s->entities($thumb) . "' alt='' class='SwiperBImg__thumb'>" .
						"<label><input type='checkbox' class='SwiperBImg__remove' name='swiper_img_remove_{$id}_{$n}_{$lid}' value='1'> " . $s->entities($this->_('Remove image')) . "</label>" . $this->imageSizeHint($slide, $n, $file) . "</div>";
				}
				// Other languages can only get an own image after the default language has one (shown / hidden by InputfieldSwiperSlider.js)
				if($multi && $lid !== $defLid) $langHtml .= "<small class='SwiperBImg__needdef' hidden>" . $s->entities($this->_('Upload an image in the default language first. Only then can images for the other languages be added.')) . "</small>";
				$langHtml .= "<div class='SwiperBImg__pick'><button type='button' class='ui-button ui-widget ui-corner-all SwiperBImg__choose' data-name='swiper_img_{$id}_{$n}_{$lid}'><span class='ui-button-text'>" .
					$s->entities($inherits ? $this->_('Choose own image for this language') : $this->_('Choose image')) . "</span></button> <span class='SwiperBImg__filename'></span></div>";
				if($multi) $langHtml .= "<small class='SwiperBImg__hint'>" . $s->entities($this->_('Position and size cannot be changed for a single language: they are the same in all languages. Images of other languages should have the same proportions.')) . "</small>";
				$langHtml .= "<label class='SwiperImage__alt SwiperImage__altlang'><span>" . $s->entities($this->_('Alt text (describes the image, also for screen readers)')) .
					"</span> <input type='text' maxlength='300' name='swiper_ialt_{$id}_{$n}_{$lid}' value='" . $s->entities($slide->imageAlt($n, $lid)) . "'></label>";
				if(!$multi || $lid === $defLid) $langHtml .= $classHtml;
				$langHtml .= "</div>";
			}
			if($has) $shown++;
			$inner = "<div class='SwiperImage__head'>" . $s->entities(sprintf($this->_('Image %d'), $n)) . "</div>" . $langHtml . $this->renderStyling($n, $slide, $id, null, 'img');
			// An image that does not exist yet waits in a <template>: it is built by "Add image" (InputfieldSwiperSlider.js)
			$rows .= "<div class='SwiperImage' data-image='$n'" . ($has ? '>' . $inner : ' hidden><template>' . $inner . '</template>') . "</div>";
		}
		$out = "<div class='SwiperImages' data-max='$max'>";
		$out .= "<div class='SwiperSlideFields__label'>" . $s->entities($this->_('Images')) . "</div>";
		$out .= "<small>" . $s->entities($this->_('Your own images (e.g. logos). Each image is an element of its own: move it in the preview, drag its edge to change the size. Every language can have its own file; without one the default language is used.')) . "</small>";
		$out .= $rows;
		$out .= "<p class='SwiperImages__bar'" . ($shown >= $max ? ' hidden' : '') . "><button type='button' class='ui-button ui-widget ui-corner-all SwiperImages__add'><span class='ui-button-text'>" .
			$s->entities($this->_('Add image')) . "</span></button></p>";
		$out .= "</div>";
		return $out;
	}

	/**
	 * Fonts available for this field (fonts folder plus ticked fonts)
	 *
	 * @return array
	 */
	protected function availableFonts() {
		return SwiperSliderFonts::available(array(
			'fontsFolder' => $this->option('fontsFolder'),
			'fontsEnabled' => $this->option('fontsEnabled'),
		));
	}

	/**
	 * CKEditor settings for the font dropdowns (from the field settings)
	 *
	 * @return array Keys font_names, fontSize_sizes
	 */
	protected function fontOptions() {

		$sizes = array();
		foreach(explode(',', (string) $this->option('fontSizes')) as $size) {
			$size = (float) trim($size);
			if($size > 0 && $size <= 400) {
				$n = rtrim(rtrim(sprintf('%.2F', $size), '0'), '.');
				$sizes[$n] = "$n/{$n}px";
			}
		}

		$families = array();
		foreach(preg_split('/[\r\n]+/', (string) $this->option('fontFamilies')) as $line) {
			if(strpos($line, '|') === false) continue;
			list($label, $css) = explode('|', $line, 2);
			$label = trim(str_replace(array('/', ';'), '', $label));
			$css = trim(str_replace(array(';', '"'), array('', "'"), $css));
			// Same character set the sanitizer accepts when saving
			if($label === '' || $css === '' || !preg_match("/^[A-Za-z0-9 ,'_\\-]+$/", $css)) continue;
			$families[] = "$label/$css";
		}

		// Custom fonts (fonts folder and fonts ticked in the field settings)
		foreach(SwiperSliderFonts::families($this->availableFonts()) as $family) {
			$known = false;
			foreach($families as $f) {
				if(strcasecmp(substr($f, 0, strpos($f, '/')), $family) === 0) $known = true;
			}
			if(!$known) $families[] = "$family/'$family', sans-serif";
		}

		$options = array(
			// Alignment buttons write classes (no inline styles): the sanitizer keeps only these
			'specialChars' => $this->specialChars(),
			'justifyClasses' => array('swiper-align-left', 'swiper-align-center', 'swiper-align-right', 'swiper-align-justify'),
		);
		// Text color and background color buttons: the palette colors first, any other color through "More colors" (the sanitizer accepts any plain color)
		$colors = array();
		foreach($this->palette() as $c) $colors[] = strtoupper(substr($c[1], 1));
		if($colors) {
			$options['colorButton_colors'] = implode(',', $colors);
			$options['colorButton_enableMore'] = true; // "More colors" = any color
			$options['colorButton_colorsPerRow'] = 6;
		}
		if($sizes) $options['fontSize_sizes'] = implode(';', $sizes) . ';';
		if($families) $options['font_names'] = implode(';', $families) . ';';
		return $options;
	}

	/** Name of an icon as shown on the button (icon names are not translated; icons of the own folder have a label) */
	protected function iconLabel($icon) {
		if($icon === '') return '';
		$e = SwiperSliderIconSet::get($icon);
		return $e && !empty($e['l']) ? $e['l'] : $icon;
	}

	/**
	 * Font families of the field (settings and custom fonts) as CSS value => label
	 *
	 * @return array
	 */
	protected function fontFamilyChoices() {
		$o = $this->fontOptions();
		$out = array();
		if(empty($o['font_names'])) return $out;
		foreach(explode(';', $o['font_names']) as $entry) {
			$entry = trim($entry);
			if($entry === '' || strpos($entry, '/') === false) continue;
			list($label, $css) = explode('/', $entry, 2);
			if($css !== '') $out[$css] = $label;
		}
		return $out;
	}

	/**
	 * Toolbar items for the font controls: font family, size, bold, italic, underline, strikethrough
	 *
	 * @return string
	 */
	protected function fontToolbar() {
		$o = $this->fontOptions();
		return (isset($o['font_names']) ? 'Font, ' : '') . (isset($o['fontSize_sizes']) ? 'FontSize, ' : '') .
			'Bold, Italic, Underline, Strike, Subscript, Superscript, TextColor, BGColor, SwiperBox, JustifyLeft, JustifyCenter, JustifyRight, JustifyBlock, SpecialChar';
	}

	/**
	 * Typography entries of the Styles dropdown (upper case, small caps; letter spacing and line spacing have their own buttons)
	 *
	 * @param string $blockElement p (text editor) or div (headline editor, line breaks instead of paragraphs)
	 * @return array CKEditor style definitions
	 */
	protected function typographyStyles($blockElement) {
		$styles = array();
		$span = function($label, $class) use (&$styles) {
			$styles[] = array('name' => $label, 'element' => 'span', 'attributes' => array('class' => $class));
		};
		$span($this->_('Upper case'), 'swiper-uppercase');
		$span($this->_('Small caps'), 'swiper-smallcaps');
		return $styles;
	}

	/**
	 * Special characters offered by the editor's special character dialog
	 *
	 * @return string[]
	 */
	protected function specialChars() {
		return array('–', '—', '•', '→', '←', '©', '®', '™', '€', '…', '„', '“', '”', '«', '»', '°', '±', '×', '½', '¼', '¾', '✓', '★');
	}

	/**
	 * The color palette of the field settings
	 *
	 * @return array List of array(name, '#rrggbb')
	 */
	protected function palette() {
		$palette = array();
		foreach(preg_split('/[\r\n]+/', (string) $this->option('colorPalette')) as $line) {
			if(strpos($line, '|') === false) continue;
			list($name, $hex) = explode('|', $line, 2);
			$hex = SwiperSliderSanitizer::normalizeColor($hex);
			$name = trim(str_replace(array('<', '>', '"', "'"), '', $name));
			if($hex === '' || $name === '') continue;
			$palette[] = array($name, $hex);
		}
		return $palette;
	}

	/**
	 * Load the special character plugin (part of CKEditor) for an editor
	 *
	 * @param InputfieldCKEditor $ck
	 */
	protected function enableSpecialChars($ck) {
		$plugins = $ck->extraPlugins;
		if(!is_array($plugins)) $plugins = array_filter(array_map('trim', explode(',', (string) $plugins)));
		if(!in_array('specialchar', $plugins)) $plugins[] = 'specialchar';
		$ck->extraPlugins = $plugins;
	}

	/**
	 * Version string of an asset file: module version plus modification time (no "Modules > Refresh" needed after a change)
	 *
	 * @param string $file Path below assets/
	 * @return string
	 */
	protected function assetVersion($file) {
		$path = __DIR__ . '/assets/' . $file;
		return self::getModuleInfo()['version'] . (is_file($path) ? '.' . filemtime($path) : '');
	}

	/**
	 * Load the "Effects" dropdown plugin (assets/admin/ckplugins/swiperfx) for an editor
	 *
	 * @param InputfieldCKEditor $ck
	 */
	protected function enableEffects($ck) {
		$plugins = $ck->extraPlugins;
		if(!is_array($plugins)) $plugins = array_filter(array_map('trim', explode(',', (string) $plugins)));
		if(!in_array('swiperfx', $plugins)) $plugins[] = 'swiperfx';
		$ck->extraPlugins = $plugins;
	}

	/**
	 * Create the rich text editor (InputfieldCKEditor) of a text block, with its toolbar, plugins and assets
	 *
	 * @param string $name
	 * @param string $value
	 * @return InputfieldCKEditor|null Null when CKEditor is not installed
	 */
	protected function createEditor($name, $value) {

		$modules = $this->wire()->modules;
		if(!$modules->isInstalled('InputfieldCKEditor')) return null;
		$stylesSet = $this->typographyStyles('p');

		/** @var InputfieldCKEditor $ck */
		$ck = $modules->get('InputfieldCKEditor');
		$ck->attr('name', $name);
		$ck->attr('id', 'Inputfield_' . $name);
		$ck->attr('value', $value);
		$ck->rows = 4;
		// One shared configuration for all text blocks
		$ck->configName = 'InputfieldCKEditor_swiperslider';
		// Toolbar: styles, font, size, bold, italic, underline, alignment, lists, links, source view (the HTML is sanitized again on save)
		$ck->toolbar = 'Undo, Redo, Styles, SwiperLs, SwiperLh, SwiperTs, ' . $this->fontToolbar() . ', NumberedList, BulletedList, PWLink, Unlink, RemoveFormat, Source';
		$this->enableSpecialChars($ck);
		$this->enableEffects($ck);
		$fxItems = array();
		// Literal strings so that ProcessWire's translation tools find them
		$fxLabels = array(
			'soft' => $this->_('Soft shadow'),
			'hard' => $this->_('Hard shadow'),
			'echo' => $this->_('Echo'),
			'outline-dark' => $this->_('Outline dark'),
			'outline-light' => $this->_('Outline light'),
			'glow' => $this->_('Glow'),
			'long' => $this->_('Long shadow'),
		);
		foreach(SwiperSliderEffects::all() as $fxName => $fxDef) $fxItems[] = array('name' => $fxName, 'label' => isset($fxLabels[$fxName]) ? $fxLabels[$fxName] : $fxDef[0], 'css' => $fxDef[1]);
		$options = array_merge($this->fontOptions(), array(
			'swiperFx' => array('label' => $this->_('Effects'), 'title' => $this->_('Text effect (shadow, outline, glow)'), 'none' => $this->_('None'), 'items' => $fxItems),
			'swiperBgText' => $this->_('Text background color'),
			'swiperBox' => array('palette' => $this->palette(), 'title' => $this->_('Box background color'), 'none' => $this->_('None'), 'custom' => $this->_('Custom...'), 'background' => $this->_('Background'), 'gradient' => $this->_('Gradient end color'), 'noGradient' => $this->_('None (solid color)'), 'angle' => $this->_('Gradient angle')),
			'swiperLh' => array('label' => $this->_('Line spacing'), 'title' => $this->_('Line spacing of the selected paragraphs'), 'normal' => $this->_('Auto')),
			'swiperTs' => array(
				'title' => $this->_('Text shadow'), 'none' => $this->_('No text shadow'),
				'presets' => array('soft' => $this->_('Soft'), 'hard' => $this->_('Hard'), 'glow' => $this->_('Glow'), 'outline' => $this->_('Outline'), 'lift' => $this->_('Light edge')),
				'x' => $this->_('Horizontal offset'), 'y' => $this->_('Vertical offset'), 'blur' => $this->_('Blur'), 'opacity' => $this->_('Shadow opacity'),
				'color' => $this->_('Shadow color'), 'custom' => $this->_('Custom...'), 'palette' => $this->palette()),
			'swiperLs' => array('label' => $this->_('Letter spacing'), 'title' => $this->_('Letter spacing of the selected text'), 'normal' => $this->_('Auto')),
				'stylesSet' => $stylesSet,
				'extraAllowedContent' => 'p[data-swiper-lh](swiper-align-*){--sw-lh};li(swiper-align-*){--sw-lh};span(swiper-uppercase,swiper-smallcaps,swiper-ls-*,swiper-fx-*){--sw-ls,--sw-ts,--sw-ts-x,--sw-ts-y,--sw-ts-b,--sw-ts-a,--sw-ts-c}',
		));
		$ck->customOptions = json_encode($options);
		$ck->renderReady($this, false);
		// The plugin lives in this module; CKEditor's page script registers the URLs of external plugins from its page config
		$cfgAll = $this->wire()->config;
		$ckJs = $cfgAll->js('InputfieldCKEditor');
		if(is_array($ckJs)) {
			$ckJs['plugins']['swiperfx'] = $cfgAll->urls->get('SwiperSlider') . 'assets/admin/ckplugins/swiperfx/plugin.js?v=' . $this->assetVersion('admin/ckplugins/swiperfx/plugin.js');
			$cfgAll->js('InputfieldCKEditor', $ckJs);
		}
		return $ck;
	}

	/**
	 * Render the rich text editor of a text block
	 *
	 * Uses InputfieldCKEditor. In markup loaded via AJAX (a freshly uploaded slide) the page's script
	 * does not know the editor yet: its configuration travels in the "data-configdata" attribute and
	 * InputfieldSwiperSlider.js starts the editor after the markup was inserted.
	 *
	 * @param string $name
	 * @param string $value
	 * @return string
	 */
	protected function renderBlockEditor($name, $value) {

		$ajax = $this->wire()->config->ajax || $this->isAjax;
		$ck = $this->createEditor($name, $value);
		if($ck) {
			if($ajax) {
				$cfg = $this->wire()->config->js($ck->configName);
				if(is_array($cfg)) {
					$ck->attr('data-configdata', json_encode($cfg));
					$ck->attr('data-swiper-late', '1');
					return $ck->render();
				}
			} else {
				// Not started with the page: the editor starts when it comes into view (InputfieldSwiperSlider.js). The page's own start
				// routine would start every editor at once (72 editors with 6 slides take seconds), so the registration script that the
				// editor module writes behind the textarea is left out; the configuration is part of the page already (renderReady).
				$ck->attr('data-swiper-late', '1');
				$html = $ck->render();
				$html = preg_replace('#<script>\s*ProcessWire\.config\.InputfieldCKEditor\.editors\.[^<]*</script>#', '', $html);
				return $html;
			}
		}

		$note = $this->wire()->config->ajax || $this->isAjax
			? "<small class='SwiperSlideFields__note'>" . $this->wire()->sanitizer->entities($this->_('The rich text editor is available after saving the page.')) . "</small>"
			: '';

		return "<textarea class='SwiperSlideFields__textarea' rows='4' name='$name'>" .
			$this->wire()->sanitizer->entities($value) . "</textarea>$note";
	}

	/**
	 * Number of button rows (and elements) the form has: the saved buttons plus a few spare ones, at most the setting "max buttons"
	 *
	 * @param mixed $saved Saved buttons of the slide
	 * @return int
	 */
	protected function buttonLimit($saved) {
		$cap = (int) $this->option('maxButtons');
		$cap = $cap > 0 ? min($cap, SwiperSlide::MAX_BUTTONS) : SwiperSlide::MAX_BUTTONS;
		$count = is_array($saved) ? count($saved) : 0;
		return max(1, min($cap, max($count, 0) + self::SPARE_ROWS), min($cap, $count));
	}

	/** Highest number of the buttons the setting "max buttons" allows */
	protected function buttonCap() {
		$cap = (int) $this->option('maxButtons');
		return $cap > 0 ? min($cap, SwiperSlide::MAX_BUTTONS) : SwiperSlide::MAX_BUTTONS;
	}

	/**
	 * Highest icon number the form has elements for: the highest saved number plus a few spare ones
	 *
	 * @param mixed $saved Saved icons of the slide (number => settings)
	 * @return int
	 */
	protected function iconLimit($saved) {
		$top = 0;
		if(is_array($saved)) foreach(array_keys($saved) as $n) $top = max($top, (int) $n);
		return min(SwiperSlide::MAX_ICONS, $top + self::SPARE_ROWS);
	}

	/**
	 * Buttons editor of one slide
	 *
	 * @param string $id
	 * @param array $data
	 * @param array $langs
	 * @param bool $multi
	 * @return string
	 */
	protected function renderButtonsEditor($id, array $data, array $langs, $multi, $slide = null) {

		$s = $this->wire()->sanitizer;
		$max = (int) $this->option('maxButtons');
		$rows = isset($data['buttons']) && is_array($data['buttons']) ? array_values($data['buttons']) : array();

		// Older slides had one color setting for all buttons: buttons without settings of their own start with those values
		$legacy = array();
		if($slide instanceof SwiperSlide) {
			$bgs = $slide->backgrounds(true);
			if(isset($bgs['buttons'])) {
				$legacy['bg'] = $bgs['buttons']['c'];
				$legacy['bgA'] = $bgs['buttons']['a'];
				if($bgs['buttons']['p'] !== null) $legacy['bgP'] = $bgs['buttons']['p'];
				if($bgs['buttons']['r'] !== null) $legacy['bgR'] = $bgs['buttons']['r'];
			}
			$legacy['fg'] = $slide->buttonTextColor();
			$legacy['fgH'] = SwiperSliderSanitizer::normalizeColor((string) $slide->filedata('btnTextHover'));
			$legacy['bgH'] = SwiperSliderSanitizer::normalizeColor((string) $slide->filedata('btnBgHover'));
			$legacy = array_filter($legacy, function($v) { return $v !== '' && $v !== null; });
		}
		foreach($rows as $i => $row) {
			if(is_array($row) && !array_intersect_key($row, array('bg' => 1, 'bgA' => 1, 'bgP' => 1, 'bgPX' => 1, 'bgR' => 1, 'fg' => 1, 'fgH' => 1, 'bgH' => 1))) $rows[$i] = $row + $legacy;
		}

		$limit = $this->buttonLimit(isset($data['buttons']) ? $data['buttons'] : array());
		$out = "<div class='SwiperSlideFields__buttons' data-max='$limit' data-cap='" . $this->buttonCap() . "' data-next='" . count($rows) . "'>";
		$out .= "<div class='SwiperSlideFields__label'>" . $s->entities($this->_('Buttons')) . "</div>";
		$out .= "<input type='hidden' name='swiper_btn_present_$id' value='1'>";
		$out .= "<p class='SwiperSlideFields__nojs'>" .
			$s->entities($this->_('The admin JavaScript of the slider module was not loaded, so buttons cannot be added.')) . "</p>";
		$out .= "<div class='SwiperButtons__list'>";
		foreach($rows as $i => $row) {
			if(is_array($row)) $out .= $this->renderButtonRow($id, $i, $row, $langs, $multi);
		}
		$out .= "</div>";

		// Row template for the "add button" action (cloned by JavaScript)
		$out .= "<template class='SwiperButtons__template'>" . $this->renderButtonRow($id, '__INDEX__', array(), $langs, $multi) . "</template>";
		$out .= "<button type='button' class='ui-button ui-widget ui-corner-all SwiperButtons__add'>" .
			"<span class='ui-button-text'>" . $s->entities($this->_('Add button')) . "</span></button>";
		$out .= "<p class='SwiperAddNote description' hidden>" . $s->entities($this->_('To add more, save the page first.')) . "</p>";

		$out .= "</div>";

		return $out;
	}

	/**
	 * Icons of the slide: every icon is an element of its own (ico1 ...), added and removed here
	 *
	 * @param SwiperSlide $slide
	 * @param string $id
	 * @return string
	 */
	protected function renderIconsEditor(SwiperSlide $slide, $id, array $langs, $multi) {
		$s = $this->wire()->sanitizer;
		$saved = $slide->filedata('icons');
		$rows = '';
		$count = 0;
		if(is_array($saved)) {
			ksort($saved);
			foreach($saved as $n => $row) {
				$n = (int) $n;
				if($n < 1 || $n > SwiperSlide::MAX_ICONS || !is_array($row)) continue;
				$rows .= $this->renderIconRow($id, $n, $row, $langs, $multi);
				$count++;
			}
		}
		$icoLimit = $this->iconLimit($saved);
		$out = "<div class='SwiperSlideFields__icons' data-max='$icoLimit' data-cap='" . SwiperSlide::MAX_ICONS . "'>";
		$out .= "<div class='SwiperSlideFields__label'>" . $s->entities($this->_('Icons')) . "</div>";
		$out .= "<input type='hidden' name='swiper_ico_present_$id' value='1'>";
		$out .= "<p class='description'>" . $s->entities($this->_('Every icon is an element of its own on the slide: position, size (width of its box), rotation, animation and layer are set in the preview.')) . "</p>";
		$out .= "<div class='SwiperIcons__list'>$rows</div>";
		$out .= "<template class='SwiperIcons__template'>" . $this->renderIconRow($id, '__N__', array(), $langs, $multi) . "</template>";
		$out .= "<p class='SwiperIcons__bar'" . ($count >= $icoLimit ? ' hidden' : '') . "><button type='button' class='ui-button ui-widget ui-corner-all SwiperIcons__add'><span class='ui-button-text'>" .
			$s->entities($this->_('Add icon')) . "</span></button></p>";
		$out .= "<p class='SwiperAddNote description' hidden>" . $s->entities($this->_('To add more, save the page first.')) . "</p>";
		$out .= "</div>";
		return $out;
	}

	/**
	 * One icon row
	 *
	 * @param string $id
	 * @param int|string $n Number of the icon element (1-20) or the placeholder "__N__"
	 * @param array $row
	 * @param array $langs
	 * @param bool $multi
	 * @return string
	 */
	protected function renderIconRow($id, $n, array $row, array $langs, $multi) {
		$s = $this->wire()->sanitizer;
		$base = "swiper_ico_{$id}[$n]";
		$icon = SwiperSliderIcons::clean(isset($row['icon']) ? $row['icon'] : '');
		$color = SwiperSliderSanitizer::normalizeColor(isset($row['color']) ? $row['color'] : '');
		$sw = isset($row['sw']) && is_numeric($row['sw']) ? max(0.5, min(4, (float) $row['sw'])) : 2.0;
		$linkType = isset($row['linkType']) && $row['linkType'] === 'page' ? 'page' : 'url';
		$pageId = isset($row['pageId']) ? (int) $row['pageId'] : 0;
		$target = isset($row['target']) && $row['target'] === '_blank' ? '_blank' : '_self';
		$alt = isset($row['alt']) && is_string($row['alt']) ? $row['alt'] : '';
		$cssClass = SwiperSliderButton::cleanClasses(isset($row['class']) ? $row['class'] : '');
		$title = sprintf($this->_('Icon %d'), is_numeric($n) ? (int) $n : 0);
		$out = "<div class='SwiperIcons__row' data-n='$n' data-link-type='$linkType' data-fmt='" . $s->entities($this->_('Icon %d')) . "'>";
		$out .= "<div class='SwiperIcons__head'><div class='SwiperIcons__title'>" . $s->entities($title) . "</div>" .
			"<button type='button' class='SwiperIcons__remove' title='" . $s->entities($this->_('Remove this icon')) . "'><svg viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M3 6h18'/><path d='M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/><path d='M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6'/></svg></button></div>";
		$out .= "<div class='SwiperIcons__body'>";

		// Card 1: the icon (and the text screen readers read)
		$out .= "<div class='SwiperBCard SwiperBCard--icon'><div class='SwiperBCard__title'>" . $s->entities($this->_('Icon selection')) . "</div><div class='SwiperBCard__body'>";
		$out .= "<span class='SwiperIcon' data-empty-label='" . $s->entities($this->_('Choose icon')) . "'>";
		$out .= "<input type='hidden' class='SwiperIcon__value' name='{$base}[icon]' value='" . $s->entities($icon) . "'>";
		$out .= "<button type='button' class='SwiperIcon__choose' title='" . $s->entities($this->_('Choose icon')) . "'>" .
			"<span class='SwiperIcon__preview'>" . ($icon !== '' ? SwiperSliderIcons::svg($icon) : '') . "</span>" .
			"<span class='SwiperIcon__label'>" . $s->entities($icon !== '' ? $this->iconLabel($icon) : $this->_('Choose icon')) . "</span></button>";
		$out .= "</span>";
		// Color and line width are set in the settings next to the preview (Styling); the values are kept in these fields
		$out .= "<input type='hidden' class='SwiperIcons__colorinput' name='{$base}[color]' value='" . ($color !== '' ? $color : ($icon === '' ? '#ffffff' : '')) . "'>";
		$out .= "<input type='hidden' class='SwiperIcons__sw' name='{$base}[sw]' value='" . rtrim(rtrim(sprintf('%.2F', $sw), '0'), '.') . "'>";
		$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('Alternative text (optional)')) . "</span>" .
			"<input type='text' class='SwiperIcons__alt' maxlength='200' name='{$base}[alt]' value='" . $s->entities($alt) . "'>" .
			"<small class='SwiperIcons__althint'>" . $s->entities($this->_('Read by screen readers. Without it the icon is only decoration.')) . "</small></label>";
		$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('CSS class')) . "</span>" .
			"<input type='text' maxlength='100' class='SwiperIcons__class' placeholder='" . $s->entities($this->_('CSS class')) . "' title='" .
			$s->entities($this->_('Additional CSS class(es) for this icon, separated by spaces')) . "' name='{$base}[class]' value='" . $s->entities($cssClass) . "'>" .
			"<small class='SwiperIcons__althint'>" . $s->entities($this->_('With a CSS class the look of the icon comes from this class only: styling and rotation next to the preview are hidden.')) . "</small></label>";
		$out .= "</div></div>";

		// Card 2: optional link (same fields as the link of a button)
		$urlLines = '';
		foreach($langs as $i => $lang) {
			$langId = $lang ? (int) $lang->id : 0;
			$urlKey = 'url' . $this->langSuffix($lang);
			$urlValue = isset($row[SwiperSliderLang::key('url', $lang)]) ? (string) $row[SwiperSliderLang::key('url', $lang)] : '';
			if(!$this->isEditableLanguage($lang)) {
				$urlLines .= "<input type='hidden' name='{$base}[$urlKey]' value='" . $s->entities($urlValue) . "'>";
				continue;
			}
			$hidden = $multi && $i > 0 ? ' hidden' : '';
			$urlLines .= "<div class='SwiperButtons__urlline' data-lang='$langId'$hidden><div class='SwiperButtons__urlwrap'>" . "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('URL')) . "</span>" . "<input type='text' maxlength='500' class='SwiperButtons__url' placeholder='" .
				$s->entities($lang && !$lang->isDefault() ? $this->_('URL (empty = default language)') : 'https://') . "' " .
				"name='{$base}[$urlKey]' value='" . $s->entities($urlValue) . "'></label></div></div>";
		}
		$out .= "<div class='SwiperBCard SwiperBCard--link'><div class='SwiperBCard__title'>" . $s->entities($this->_('Optional link')) . "</div><div class='SwiperBCard__body SwiperBCard__linkgrid'>";
		$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('Link type')) . "</span>" . "<select name='{$base}[linkType]' class='SwiperButtons__linktype'>" .
			$this->options(array('url' => $this->_('URL'), 'page' => $this->_('Page')), $linkType) . "</select></label>";
		$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('Opens in')) . "</span>" . "<select name='{$base}[target]'>" .
			$this->options(array('_self' => $this->_('Same window'), '_blank' => $this->_('New window')), $target) . "</select></label>";
		$pageTitle = '';
		$pagePath = '';
		if($pageId > 0) {
			$p = $this->wire()->pages->get($pageId);
			$pageTitle = $p && $p->id ? (string) $p->get('title|name') : $this->_('Page not found');
			$pagePath = $p && $p->id ? $p->path . ' (ID ' . $pageId . ')' : 'ID ' . $pageId;
		}
		$out .= "<div class='SwiperBCard__target'>" . $urlLines;
		$out .= "<div class='SwiperButtons__pagebox'>" .
			"<span class='SwiperBtnField__label'>" . $s->entities($this->_('Page')) . "</span>" .
			"<input type='text' class='SwiperButtons__pagesearch' autocomplete='off' placeholder='" . $s->entities($this->_('Search page by title or ID')) . "' " .
			"data-empty='" . $s->entities($this->_('No pages found')) . "' data-title='" . $s->entities($pageTitle) . "' value='" . $s->entities($pageTitle) . "'>" .
			"<input type='hidden' class='SwiperButtons__page' name='{$base}[pageId]' value='" . ($pageId > 0 ? $pageId : '') . "'>" .
			"<small class='SwiperButtons__pagetitle'>" . $s->entities($pagePath) . "</small>" .
			"<ul class='SwiperButtons__results' role='listbox' hidden></ul></div>";
		$out .= "</div></div></div>";

		$out .= "</div></div>";
		// Same look as the other fields of the admin theme (UIkit): selects and text inputs get its form classes
		$out = preg_replace_callback('/<(select|input)\b([^>]*)>/', function($m) {
			if($m[1] === 'input' && !preg_match("/type='text'/", $m[2])) return $m[0];
			$cls = $m[1] === 'select' ? 'uk-select' : 'uk-input';
			if(preg_match("/\bclass='([^']*)'/", $m[2])) {
				$attrs = preg_replace("/\bclass='([^']*)'/", "class='$1 $cls'", $m[2], 1);
			} else {
				$attrs = $m[2] . " class='$cls'";
			}
			return '<' . $m[1] . $attrs . '>';
		}, $out);
		return $out;
	}

	/**
	 * One button row
	 *
	 * @param string $id
	 * @param int|string $index Row index or the placeholder "__INDEX__"
	 * @param array $row
	 * @param array $langs
	 * @param bool $multi
	 * @return string
	 */
	protected function renderButtonRow($id, $index, array $row, array $langs, $multi) {

		$s = $this->wire()->sanitizer;
		$base = "swiper_btn_{$id}[$index]";
		$linkType = isset($row['linkType']) && $row['linkType'] === 'page' ? 'page' : 'url';
		$pageId = isset($row['pageId']) ? (int) $row['pageId'] : 0;
		$target = isset($row['target']) && $row['target'] === '_blank' ? '_blank' : '_self';
		$cssClass = SwiperSliderButton::cleanClasses(isset($row['class']) ? $row['class'] : '');
		$icon = SwiperSliderIcons::clean(isset($row['icon']) ? $row['icon'] : '');
		$iconPos = isset($row['iconPos']) && $row['iconPos'] === 'after' ? 'after' : 'before';

		$out = "<div class='SwiperButtons__row' data-link-type='$linkType'>";
		// Number of the button (kept up to date by JavaScript when buttons are added, removed or moved)
		$number = is_numeric($index) ? (int) $index + 1 : 1;
		$removeBtn = "<button type='button' class='SwiperButtons__remove' title='" . $s->entities($this->_('Remove this button')) . "'><svg viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M3 6h18'/><path d='M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/><path d='M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6'/><path d='M10 11v6'/><path d='M14 11v6'/></svg><span>" . $s->entities($this->_('Remove button')) . "</span></button>";
		$out .= "<div class='SwiperButtons__head'>" . "<div class='SwiperButtons__title' data-fmt='" . $s->entities($this->_('Button %d')) . "'>" . $s->entities(sprintf($this->_('Button %d'), $number)) . "</div>" .
			"<span class='SwiperMove'><span class='SwiperMove__label' tabindex='0' title='" . $s->entities($this->_('The order decides which element is read first by screen readers and the Tab key, which one lies on top when elements overlap, and in which sequence "Stagger blocks" sets the start times. It does not change the position on the image. Texts always come before buttons.')) . "'>" . $s->entities($this->_('Order')) . " <span class='SwiperMove__info' aria-hidden='true'>i</span></span><span class='SwiperMove__btns'>" . "<button type='button' class='SwiperButtons__up' title='" . $s->entities($this->_('Move up one position')) . "' aria-label='" . $s->entities($this->_('Move up one position')) . "'><svg viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='m18 15-6-6-6 6'/></svg></button>" . "<button type='button' class='SwiperButtons__down' title='" . $s->entities($this->_('Move down one position')) . "' aria-label='" . $s->entities($this->_('Move down one position')) . "'><svg viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='m6 9 6 6 6-6'/></svg></button>" . "</span></span>" . $removeBtn . "</div>";

		// Card 1: content (label per language, shown/hidden together with headline and text by the language tabs)
		$out .= "<div class='SwiperBCard SwiperBCard--content'><div class='SwiperBCard__title'>" . $s->entities($this->_('Content')) . "</div><div class='SwiperBCard__body'>";
		$urlLines = '';
		foreach($langs as $i => $lang) {
			$langId = $lang ? (int) $lang->id : 0;
			$labelKey = 'label' . $this->langSuffix($lang);
			$urlKey = 'url' . $this->langSuffix($lang);
			$label = isset($row[SwiperSliderLang::key('label', $lang)]) ? (string) $row[SwiperSliderLang::key('label', $lang)] : '';
			$urlValue = isset($row[SwiperSliderLang::key('url', $lang)]) ? (string) $row[SwiperSliderLang::key('url', $lang)] : '';

			$labelMKey = 'labelm' . $this->langSuffix($lang);
			$labelM = isset($row[SwiperSliderLang::key('labelM', $lang)]) ? (string) $row[SwiperSliderLang::key('labelM', $lang)] : '';

			if(!$this->isEditableLanguage($lang)) {
				$out .= "<input type='hidden' name='{$base}[$labelKey]' value='" . $s->entities($label) . "'>";
				$out .= "<input type='hidden' name='{$base}[$labelMKey]' value='" . $s->entities($labelM) . "'>";
				$out .= "<input type='hidden' name='{$base}[$urlKey]' value='" . $s->entities($urlValue) . "'>";
				continue;
			}

			$hidden = $multi && $i > 0 ? ' hidden' : '';
			$isDefault = !$lang || $lang->isDefault();
			$mark = $isDefault ? "<span class='SwiperBtnField__req' title='" . $s->entities($this->_('Required')) . "' aria-hidden='true'>*</span>" : '';
			$out .= "<div class='SwiperButtons__langline' data-lang='$langId'$hidden>";
			$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('Button label')) . $mark . "</span>" .
				"<input type='text' maxlength='255' aria-required='" . ($isDefault ? 'true' : 'false') . "' class='SwiperButtons__labelinput' placeholder='" . $s->entities($this->_('Button label')) . "' " .
				"name='{$base}[$labelKey]' value='" . $s->entities($label) . "'></label>";
			// Own label for the mobile view (only shown while the preview is in the mobile view); empty = the label above
			$out .= "<label class='SwiperBtnField SwiperButtons__mlabel'><span class='SwiperBtnField__label'>" . $s->entities($this->_('Button label (mobile view)')) . "</span>" .
				"<input type='text' maxlength='255' class='SwiperButtons__labelinputm' placeholder='" . $s->entities($this->_('Empty = label of the desktop view')) . "' " .
				"name='{$base}[$labelMKey]' value='" . $s->entities($labelM) . "'><small class='SwiperButtons__mhint'>" . $s->entities($this->_('Use this field if the button text is too long for the mobile view. Leave it empty to use the text of the desktop view.')) . "</small></label>";
			$out .= "</div>";
			// The URL of the same language belongs to the link card (same data-lang, so the language tabs show and hide it too)
			$urlLines .= "<div class='SwiperButtons__urlline' data-lang='$langId'$hidden><div class='SwiperButtons__urlwrap'>" . "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('URL')) . $mark . "</span>" . "<input type='text' class='SwiperButtons__url' placeholder='" .
				$s->entities($lang && !$lang->isDefault() ? $this->_('URL (empty = default language)') : 'https://') . "' " .
				"name='{$base}[$urlKey]' value='" . $s->entities($urlValue) . "'></label></div></div>";
		}
		$out .= "</div></div>";

		// Card 2: link (type, target window, URL or page)
		$out .= "<div class='SwiperBCard SwiperBCard--link'><div class='SwiperBCard__title'>" . $s->entities($this->_('Link')) . "</div><div class='SwiperBCard__body SwiperBCard__linkgrid'>";
		$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('Link type')) . "</span>" . "<select name='{$base}[linkType]' class='SwiperButtons__linktype'>" .
			$this->options(array('url' => $this->_('URL'), 'page' => $this->_('Page')), $linkType) . "</select></label>";
		$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('Opens in')) . "</span>" . "<select name='{$base}[target]'>" .
			$this->options(array('_self' => $this->_('Same window'), '_blank' => $this->_('New window')), $target) . "</select></label>";

		$pageTitle = '';
		$pagePath = '';
		if($pageId > 0) {
			$p = $this->wire()->pages->get($pageId);
			$pageTitle = $p && $p->id ? (string) $p->get('title|name') : $this->_('Page not found');
			$pagePath = $p && $p->id ? $p->path . ' (ID ' . $pageId . ')' : 'ID ' . $pageId;
		}
		$out .= "<div class='SwiperBCard__target'>" . $urlLines;
		// Page search (see "Page search" in InputfieldSwiperSlider.js): the visible field searches by title or ID, the hidden field holds the ID
		$out .= "<div class='SwiperButtons__pagebox'>" .
			"<span class='SwiperBtnField__label'>" . $s->entities($this->_('Page')) . "<span class='SwiperBtnField__req' title='" . $s->entities($this->_('Required')) . "' aria-hidden='true'>*</span>" . "</span>" .
			"<input type='text' class='SwiperButtons__pagesearch' autocomplete='off' placeholder='" . $s->entities($this->_('Search page by title or ID')) . "' " .
			"data-empty='" . $s->entities($this->_('No pages found')) . "' data-title='" . $s->entities($pageTitle) . "' value='" . $s->entities($pageTitle) . "'>" .
			"<input type='hidden' class='SwiperButtons__page' name='{$base}[pageId]' value='" . ($pageId > 0 ? $pageId : '') . "'>" .
			"<small class='SwiperButtons__pagetitle'>" . $s->entities($pagePath) . "</small>" .
			"<ul class='SwiperButtons__results' role='listbox' hidden></ul></div>";
		$out .= "</div></div></div>";

		// Card 3: appearance (CSS class); closed after the icon settings below
		$out .= "<div class='SwiperBCard SwiperBCard--look'><div class='SwiperBCard__title'>" . $s->entities($this->_('Appearance')) . "</div>";
		$out .= "<label class='SwiperBtnField'><span class='SwiperBtnField__label'>" . $s->entities($this->_('CSS class')) . "</span>" . "<input type='text' maxlength='100' class='SwiperButtons__class' placeholder='" . $s->entities($this->_('CSS class')) . "' title='" .
			$s->entities($this->_('Additional CSS class(es) for this button, separated by spaces')) . "' name='{$base}[class]' value='" . $s->entities($cssClass) . "'></label>";
		// Icon: the button shows the chosen icon, a click opens the icon grid (see InputfieldSwiperSlider.js)
		$iconHtml = "<span class='SwiperIcon' data-empty-label='" . $s->entities($this->_('Icon')) . "'>";
		$iconHtml .= "<input type='hidden' class='SwiperIcon__value' name='{$base}[icon]' value='" . $s->entities($icon) . "'>";
		$iconHtml .= "<button type='button' class='SwiperIcon__choose' title='" . $s->entities($this->_('Choose icon')) . "'>" .
			"<span class='SwiperIcon__preview'>" . ($icon !== '' ? SwiperSliderIcons::svg($icon) : '') . "</span>" .
			"<span class='SwiperIcon__label'>" . $s->entities($icon !== '' ? $this->iconLabel($icon) : $this->_('Icon')) . "</span></button>";
		$iconClear = '';
		$iconClear .= "<button type='button' class='SwiperIcon__clear' title='" . $s->entities($this->_('Delete icon')) . "'" . ($icon === '' ? ' hidden' : '') . ">" .
			"<svg viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M3 6h18'/><path d='M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/><path d='M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6'/></svg>" .
			"<span>" . $s->entities($this->_('Delete icon')) . "</span></button>";
		$iconPosHtml = "<div class='SwiperStyling__ff SwiperStyling__iconpos'><label>" . $s->entities($this->_('Icon position')) . " <select name='{$base}[iconPos]' class='SwiperIcon__pos' title='" . $s->entities($this->_('Position of the icon')) . "'>" .
			$this->options(array('before' => $this->_('Icon before text'), 'after' => $this->_('Icon after text')), $iconPos) . "</select></label></div>";
		// The button to delete the icon (with all icon settings) stands right next to the icon button
		$iconHtml .= $iconClear;
		$iconHtml .= "</span>";
		$out .= "</div>";
		$out .= $this->renderButtonStyling(array('choose' => $iconHtml, 'pos' => $iconPosHtml, 'clear' => ''), $base, $row);

		$out .= "</div>";
		// Same look as the other fields of the admin theme (UIkit): selects and text inputs get its form classes
		$out = preg_replace_callback('/<(select|input)\b([^>]*)>/', function($m) {
			if($m[1] === 'input' && !preg_match("/type='text'/", $m[2])) return $m[0];
			$cls = $m[1] === 'select' ? 'uk-select' : 'uk-input';
			if(preg_match("/\bclass='([^']*)'/", $m[2])) {
				$attrs = preg_replace("/\bclass='([^']*)'/", "class='$1 $cls'", $m[2], 1);
			} else {
				$attrs = $m[2] . " class='$cls'";
			}
			return '<' . $m[1] . $attrs . '>';
		}, $out);
		return $out;
	}

	/**
	 * Live preview of the slide (iframe built by SwiperPreview.js) with the hidden inputs
	 * that store the position of the text block
	 *
	 * @param SwiperSlide $slide
	 * @param string $id
	 * @return string
	 */
	protected function renderPreview(SwiperSlide $slide, $id) {

		$s = $this->wire()->sanitizer;
		$main = $this->previewImage($slide, 1200);
		if(!$main) return '';

		$mobileSlide = $slide->getMobileImage();
		$mobile = $mobileSlide ? $this->previewImage($mobileSlide, 600) : null;

		// Same crops as the frontend: small screens use the mobile ratio (separate mobile image or the main image);
		// without a mobile ratio the separate mobile image keeps its own ratio and the main image the desktop ratio
		$ratio = $this->ratioArray($this->option('imageRatio')) ?: array($main['w'], $main['h']);
		$mobileRatio = $this->ratioArray($this->option('mobileRatio'))
			?: ($mobile ? array($mobile['w'], $mobile['h']) : $ratio);
		$mobileImage = $mobile ?: $main;
		if(!$mobile && ($cm = $slide->cropMobile())) $mobileImage['focus'] = array($cm[1], $cm[0]); // own mobile section

		$languages = $this->wire()->languages;
		$defaultLang = $languages && $languages->getDefault() ? (int) $languages->getDefault()->id : 0;

		// Elements of the preview: the text blocks and the buttons
		$elementLabels = array();
		for($b = 1; $b <= $this->blockCount(); $b++) $elementLabels[SwiperSlide::blockName($b)] = sprintf($this->_('Text %d'), $b);
		// Every button is an element of its own: as many as the form allows (at least those already saved)
		$btnMax = $this->buttonLimit($slide->filedata('buttons'));
		for($b = 1; $b <= $btnMax; $b++) $elementLabels[SwiperSlide::buttonName($b)] = sprintf($this->_('Button %d'), $b);
		for($b = 1; $b <= SwiperSlide::MAX_IMAGES; $b++) $elementLabels[SwiperSlide::imageName($b)] = sprintf($this->_('Image %d'), $b);
		for($b = 1, $icoMax = $this->iconLimit($slide->filedata('icons')); $b <= $icoMax; $b++) $elementLabels[SwiperSlide::iconName($b)] = sprintf($this->_('Icon %d'), $b);
		$buttonElements = $slide->buttonElements();

		$config = array(
			'fwWrap' => $this->previewWrapperClass(),
			'navHtml' => $this->previewNavigation(),
			'css' => $this->previewStylesheets(),
			'siteUrl' => $this->siteUrl(),
			'elements' => array_keys($elementLabels),
			'defaultLang' => $defaultLang,
			'blockImages' => $this->imageUrls($slide),
			'desktop' => array('img' => $main['url'], 'ratio' => $ratio, 'focus' => $main['focus'], 'size' => array($main['w'], $main['h'])),
			'mobile' => array('img' => $mobileImage['url'], 'ratio' => $mobileRatio, 'focus' => $mobileImage['focus'], 'size' => array($mobileImage['w'], $mobileImage['h'])) + ($mobile && $slide->cropMobileRect() ? array('rect' => $slide->cropMobileRect()) : array()),
			'legacy' => $slide->legacyBox(),
			'mobileRatioOption' => $this->ratioArray($this->option('mobileRatio')) ?: null,
			'mobileScale' => max(30, min(100, (int) $this->option('mobileFontScale'))) / 100,
			'shapes' => SwiperSliderShapes::all(),
			'bgPad' => max(0, min(64, (int) $this->option('bgPadding'))),
			'bgRad' => max(0, min(60, (int) $this->option('bgRadius'))),
			'contrast' => $this->contrastWarnings(),
			'labels' => array(
				'btnContrast' => $this->_('Button %n: the text is hard to read on its background (about %r : 1, at least 3 : 1 is recommended).'),
				'slide' => $this->_('Slide settings'),
				'mobileSize' => $this->_('Mobile text size'),
				'sizeDefault' => $this->_('Default'),
				'resetEl' => $this->_('Reset position'),
				'positioning' => $this->_('Positioning'),
				'gearContent' => $this->_('Content'),
				'gearLook' => $this->_('Styling'),
				'gearRot' => $this->_('Rotation'),
				'gearIcon' => $this->_('Icon'),
				'tabLayers' => $this->_('Layers'),
				'undo' => $this->_('Undo (Ctrl+Z)'),
				'helpBtn' => $this->_('Help: mouse and keyboard'),
				'help' => array(
					array($this->_('Drag an element'), $this->_('Move it. Drag its handle to change the width or size.')),
					array($this->_('Snapping'), $this->_('While moving, an element snaps to the center and the edges of the slide and to other elements (pink lines). Hold Alt to switch this off.')),
					array($this->_('Arrow keys'), $this->_('Move the selected element by 1 %. With Shift by 5 %, with Alt by 0.1 %.')),
					array($this->_('Delete'), $this->_('Hide the selected element in the shown view.')),
					array($this->_('Ctrl + Z / Ctrl + Y'), $this->_('Undo and redo layout changes.')),
					array($this->_('Alt + Up / Down'), $this->_('In the list of layers: bring the element forward or send it back.')),
					array($this->_('Double click on a layer'), $this->_('Open the settings of the element.')),
					array($this->_('Lock icon'), $this->_('In the list of layers: lock an element so it cannot be moved by accident.')),
				),
				'lockOn' => $this->_('Lock the element: it can no longer be moved or resized in the preview.'),
				'lockOff' => $this->_('Locked. Click to unlock the element.'),
				'pinOn' => $this->_('The preview follows the scrolling. Click to keep it in place.'),
				'pinOff' => $this->_('The preview stays in place. Click to let it follow the scrolling.'),
				'wTitle' => $this->_('Preview width: shows the slide at the width of other devices. The layout of the desktop or mobile view is shown, as on the website.'),
				'wLaptop' => $this->_('Laptop'),
				'wSmallLaptop' => $this->_('Small laptop'),
				'wTablet' => $this->_('Tablet'),
				'wTabletP' => $this->_('Tablet (portrait)'),
				'wPhone' => $this->_('Smartphone'),
				'wSmallPhone' => $this->_('Small smartphone'),
				'wTinyPhone' => $this->_('Very small smartphone'),
				'wLargePhone' => $this->_('Large smartphone'),
				'redo' => $this->_('Redo (Ctrl+Y)'),
				'tabSettings' => $this->_('Settings'),
				'iconRowsLabel' => $this->_('Icon %d'),
				'layerSlideHint' => $this->_('In the slide settings you can darken the background image with an overlay and choose the image sections for the desktop and the mobile view.'),
				'layerSlide' => $this->_('Slide (background)'),
				'sideEmptySlide' => $this->_('Or edit the settings of the whole slide, such as overlay and image section:'),
				'sideSlideBtn' => $this->_('Open slide settings'),
				'sideEmpty' => $this->_('Select an element in the preview or in the list of layers to see its settings.'),
				'gearPos' => $this->_('Position'),
				'gearMobile' => $this->_('Mobile settings'),
				'toContent' => $this->_('Go to the content of this element'),
				'toContentTitle' => $this->_('Scroll down to the fields with the content of this element'),
				'mobText' => $this->_('Text'),
				'mobZoom' => $this->_('Zoom'),
				'gearTip' => $this->_('Settings of this element for the current view (desktop or mobile): click to open the menu.'),
				'dfltColor' => $this->_('Default (%s)'),
				'colWhite' => $this->_('white'),
				'colTransparent' => $this->_('transparent'),
				'handleTip' => $this->_('Set text wrap: dragging moves where the text wraps to the next line. The font size stays the same. Line breaks set in the editor always stay.'),
				'hintZoom' => $this->_('Size of the whole element on small screens only. 100% = as on the desktop.'),
				'mobButton' => $this->_('Button'),
				'mobWidth' => $this->_('Width'),
				'hintQuick' => $this->_('Click a field to place the element at that spot of the slide.'),
				'hintFull' => $this->_('On small screens the element fills the whole width of the free area.'),
				'hintHeight' => $this->_('Makes the full width button flatter (left) or higher (right).'),
				'hintText' => $this->_('Changes the text size on small screens only.'),
				'hintLh' => $this->_('Distance between the lines on small screens. Auto keeps the normal value.'),
				'hintLs' => $this->_('Distance between the letters on small screens. Auto keeps the normal value.'),
				'mobReset' => $this->_('Reset'),
				'stylingPanel' => $this->_('Open the styling with the gear on the element in the preview (Styling).'),
				'hiddenD' => $this->_('Hidden on desktop'),
				'hiddenM' => $this->_('Hidden on mobile'),
				'hiddenDM' => $this->_('Hidden on desktop and on mobile'),
				'hiddenHere' => $this->_('This element is hidden in this view, so it has no further settings here.'),
				'stylingBoth' => $this->_('These settings apply to desktop and mobile. Switch to the desktop view to change them.'),
				'gearAnim' => $this->_('Animation'),
				'gearVis' => $this->_('Visibility'),
				'noAnim' => $this->_('Disable animation'),
				'tlHint' => $this->_('Select a text or button in the preview to set when it appears and disappears.'),
				'tlTitle' => $this->_('Timeline of %s'),
				'elNav' => $this->_('Elements of this slide'),
				'siteCss' => $this->_('For the preview, %1$s CSS file(s) and %2$s inline style block(s) were loaded from the website (%3$s).'),
				'siteCssFail' => $this->_('For the preview, the CSS of the website could not be loaded (%s).'),
				'siteCssNone' => $this->_('no stylesheets found'),
				'elNavTitle' => $this->_('Show the settings of this element'),
				'resetElInfo' => $this->_('Reset position: puts this element back to the default position and width. In the mobile view it takes the desktop position again; in the desktop view it goes back to its default place (below the first element).'),
				'buttonPreview' => $this->_('Button preview'),
				'buttonSizeNote' => $this->_('The size of the button can be set in the slide preview (settings of the button below the preview).'),
				'buttonSizeDesktop' => $this->_('Button size (desktop)'),
				'buttonSizeMobile' => $this->_('Button size (mobile)'),
				'textPreview' => $this->_('Text preview'),
				'removeBlock' => $this->_('Remove text block'),
				'mobileLh' => $this->_('Mobile line spacing'),
				'mobileLs' => $this->_('Mobile letter spacing'),
				'auto' => $this->_('Auto'),
			),
			'designWidth' => max(320, min(3000, (int) $this->option('previewWidth') ?: 1440)),
		);
		$json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$box = $slide->textBox();
		$boxMobile = $slide->textBox(true);

		$autoplay = $this->option('autoplay') ? max(1000, (int) $this->option('autoplayDelay')) / 1000 : 0;
		$tlText = array(
			'title' => $this->_('Timeline overview'),
			'play' => $this->_('Play'),
			'stop' => $this->_('Stop'),
			'pause' => $this->_('Pause'),
			'dragInfo' => $this->_('Drag a bar to move it. Drag its start or end to change the start or end time.'),
			'auto' => $this->_('Autoplay: slide changes'),
			'late' => $this->_('is still visible when the slide changes'),
			'never' => $this->_('would only appear after the slide has changed'),
			'empty' => $this->_('No timelines yet. Open "Timeline" in a card, or stagger all blocks:'),
			'stagger' => $this->_('Stagger blocks'),
			'staggerInfo' => $this->_('Stagger blocks: every text and button appears one after another with a fade-in. The step is the pause between two elements.'),
			'step' => $this->_('Step'),
			'clear' => $this->_('Clear all'),
			'clearInfo' => $this->_('Removes the timelines of all elements (all texts and buttons) at once.'),
		);
		$out = "<div class='SwiperPreview' data-autoplay='" . ($autoplay ? rtrim(rtrim(sprintf('%.1F', $autoplay), '0'), '.') : '') . "' data-tl-text='" . $s->entities(json_encode($tlText, JSON_UNESCAPED_UNICODE)) . "' data-config='" . $s->entities($json) . "'>";
		$out .= "<div class='SwiperPreview__bar'>";
		$out .= "<span class='SwiperPreview__views'>" .
			"<button type='button' class='SwiperPreview__view is-active' data-view='desktop' title='" . $s->entities($this->_('Desktop view: the slide as large screens show it. Position and width of the elements set here apply on all screens, unless the mobile view has its own position.')) . "'>" . "<svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><rect x='2' y='3' width='20' height='14' rx='2'/><path d='M8 21h8'/><path d='M12 17v4'/></svg><span>" . $s->entities($this->_('Desktop')) . "</span></button>" .
			"<button type='button' class='SwiperPreview__view' data-view='mobile' title='" . $s->entities($this->_('Mobile view: the slide as phones show it, with the mobile image and its own position, width and text size. Without its own position the desktop position is used.')) . "'>" . "<svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><rect x='6' y='2' width='12' height='20' rx='2'/><path d='M11 18h2'/></svg><span>" . $s->entities($this->_('Mobile')) . "</span></button></span>";
		$out .= "<button type='button' class='SwiperPreview__slidegear' title='" . $s->entities($this->_('Slide settings: settings that apply to the whole slide, such as the overlay darkness, the button style and the timeline. Click again to close.')) . "'>" . "<svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><circle cx='12' cy='12' r='3'/><path d='M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z'/></svg><span>" . $s->entities($this->_('Slide')) . "</span></button>";
		// Diagnosis of the website CSS: only an info icon (hover: tooltip, click: the line below the preview)
		$out .= "<button type='button' class='SwiperPreview__infobtn' aria-label='" . $s->entities($this->_('Information about the website CSS')) . "' title='" . $s->entities($this->_('Information about the website CSS')) . "'>" . "<svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><circle cx='12' cy='12' r='10'/><path d='M12 16v-4'/><path d='M12 8h.01'/></svg></button>";
		// The grid has its own row (checkbox left, the sliders appear next to it): showing them does not move anything else
		$out .= "</div>";
		$mainOut = $out;
		$out = "<div class='SwiperPreview__bar SwiperPreview__bar--grid'>";
		$out .= "<label class='SwiperPreview__gridtoggle' title='" . $s->entities($this->_('Draws a thin dashed outline around buttons and text blocks that have no visible background or border, so you can see where they end. When switched off, the dashed frames of the elements are hidden too (they appear when you hover over an element; it stays selectable). Only in this preview, not on the website.')) . "'><input type='checkbox' class='SwiperPreview__outl' checked> " . $s->entities($this->_('Show outlines for elements with a transparent background')) . "</label>";
		$out .= "<label class='SwiperPreview__gridtoggle' title='" . $s->entities($this->_('Grid: shows guide lines over the preview. Dragged elements snap to the lines; the line color and mesh size can be changed.')) . "'><input type='checkbox' class='SwiperPreview__grid'> " . $s->entities($this->_('Show grid lines for positioning')) . "</label>";
		// Both sliders form one group: when the row is too narrow the whole group moves to the next line
		$out .= "<span class='SwiperPreview__gridopts'>";
		$out .= "<label class='SwiperPreview__gridcontrast' hidden>" . $s->entities($this->_('Line color')) .
			" <span class='SwiperPreview__gridend'>" . $s->entities($this->_('white')) . "</span>" .
			"<input type='range' class='SwiperPreview__gridrange' min='0' max='100' step='5' value='0' title='" . $s->entities($this->_('Grid line contrast')) . "'>" .
			"<span class='SwiperPreview__gridend'>" . $s->entities($this->_('black')) . "</span></label>";
		$out .= "<label class='SwiperPreview__gridcontrast' hidden>" . $s->entities($this->_('Mesh size')) .
			" <span class='SwiperPreview__gridend'>" . $s->entities($this->_('fine')) . "</span>" .
			"<input type='range' class='SwiperPreview__gridsize' min='1' max='10' step='1' value='4' title='" . $s->entities($this->_('Grid mesh size')) . "'>" .
			"<span class='SwiperPreview__gridend'>" . $s->entities($this->_('coarse')) . "</span></label>";
		$out .= "</span>";
		// Field settings for small screens: the mobile view of the preview shows the slider without arrows / pagination
		$out .= "<input type='hidden' class='SwiperGeneral__val' data-gen='navm' value='" . ($this->option('hideNavMobile') ? '1' : '') . "'>" .
			"<input type='hidden' class='SwiperGeneral__val' data-gen='pagm' value='" . ($this->option('hidePagMobile') ? '1' : '') . "'>";
		$out .= "</span>";
		$out .= "</div>";
		$gridBar = $out; // shown directly below the preview frame
		$out = $mainOut;
		$defaultScale = max(30, min(100, (int) $this->option('mobileFontScale')));
		$out .= "<div class='SwiperPreview__scales' hidden>";
		$out .= "<span>" . $s->entities($this->_('Mobile text size')) . "</span>";
		foreach($elementLabels as $name => $label) {
			if(SwiperSlide::isImageName($name) || SwiperSlide::isIconName($name)) continue;
			$out .= "<label>" . $s->entities($label) . " <input type='range' class='SwiperPreview__scalerange' min='10' max='100' step='5' data-el='$name'><output></output></label>";
		}
		$out .= "<button type='button' class='SwiperPreview__scalereset'>" .
			$s->entities(sprintf($this->_('Default (%d%%)'), $defaultScale)) . "</button>";
		$out .= "</div>";
		$size = $slide->buttonSize();
		$btnExtra = "<div class='SwiperPreview__btnextra'>";
		$btnExtra .= "<div class='SwiperPreview__btnsize'>";
		$btnExtra .= "<span class='SwiperPreview__sublabel'>" . $s->entities($this->_('Button size')) . "</span>";
		$btnExtra .= "<span class='SwiperPreview__bgopts'><label><input type='range' class='SwiperPreview__btnrange' min='10' max='400' step='5' value='$size'><output>{$size}%</output></label>";
		$btnExtra .= "<button type='button' class='SwiperPreview__scalereset SwiperPreview__btnreset'>" . $s->entities($this->_('100%')) . "</button>" .
			"<button type='button' class='SwiperPreview__scalereset SwiperPreview__btnreset SwiperPreview__btninherit' title='" . $s->entities($this->_('The mobile view takes the button size of the desktop again')) . "' hidden>" . $s->entities($this->_('Like desktop')) . "</button></span></div>";
		$btnExtra .= "</div>";
		// Text backgrounds: palette or custom color, opacity, padding and corner radius per element
		$bgs = $slide->backgrounds(true);
		$timelines = $slide->timelines();
		$out .= "<div class='SwiperPreview__bgs'>";
		foreach($elementLabels as $name => $label) {
			$out .= "<div class='SwiperPreview__bgrow' data-el='$name' data-label='" . $s->entities($label) . "'" . (SwiperSlide::isButtonName($name) && !isset($buttonElements[$name]) ? ' hidden' : '') . ">";
			$out .= "<span class='SwiperPreview__bglabel'>" . $s->entities(SwiperSlide::isImageName($name) || SwiperSlide::isIconName($name) ? $label : sprintf($this->_('%s background'), $label)) . "</span>";
			$out .= "<span class='SwiperPreview__vis' data-el='$name'><span class='SwiperPreview__vislabel'>" . $s->entities($this->_('Hide on')) . "</span>" .
				"<button type='button' class='SwiperPreview__hide' data-hide='desktop' aria-pressed='false'><svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><rect x='2' y='3' width='20' height='14' rx='2'/><path d='M8 21h8'/><path d='M12 17v4'/></svg><span>" . $s->entities($this->_('Desktop')) . "</span></button>" .
				"<button type='button' class='SwiperPreview__hide' data-hide='mobile' aria-pressed='false'><svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><rect x='6' y='2' width='12' height='20' rx='2'/><path d='M11 18h2'/></svg><span>" . $s->entities($this->_('Mobile')) . "</span></button></span>";
			$out .= $this->renderAlign($id, $name, $slide->elementAlign($name), $slide->elementAlignMobile($name));
			$out .= $this->renderQuickPos($name);
			$out .= $this->renderFullWidth($id, $name, $slide->buttonFullMobile($name), $slide->buttonFullHeight($name), SwiperSlide::isButtonName($name));
			if(SwiperSlide::isIconName($name)) $out .= $this->renderIconLook($name);
			if(SwiperSlide::isImageName($name) || SwiperSlide::isIconName($name)) $out .= $this->renderRotation($name);
			if(SwiperSlide::isButtonName($name)) $out .= $btnExtra;
			$out .= $this->renderTimeline($id, $name, isset($timelines[$name]) ? $timelines[$name] : null, in_array($name, $slide->noAnimMobile(), true));
			$out .= "</div>";
		}
		$out .= "</div>";
		$out .= "<input type='hidden' name='swiper_zorder_$id' data-zorder='1' value='" . $s->entities($slide->zOrder() ? json_encode($slide->zOrder()) : '') . "'>";
		$out .= "<input type='hidden' name='swiper_btnsize_$id' data-btnsize='1' value='" . ($size === 100 ? '' : $size) . "'>";
		$sizeM = $slide->buttonSizeMobile();
		$out .= "<input type='hidden' name='swiper_btnsizem_$id' data-btnsizem='1' value='" . ($sizeM === null ? '' : $sizeM) . "'>";
		$hide = $slide->hiddenElements();
		$out .= "<input type='hidden' name='swiper_noanim_present_$id' value='1'>";
		// Mobile: switch off all animations of this slide (the JS moves this label into the timeline overview)
		$out .= "<label class='SwiperTlAll__nomAll'><input type='checkbox' name='swiper_noanimall_$id' value='1'" . ($slide->noAnimMobileAll() ? " checked" : "") . "> " . $s->entities($this->_('Disable all animations in the mobile view')) . "</label>";
		$out .= "<p class='SwiperTlAll__nomAllHint description'>" . $s->entities($this->_('You can also switch the animation off for a single element: open its settings (cog) in the mobile view and choose "Animation". This item only appears if the element has an animation.')) . "</p>";
		$out .= "<input type='hidden' name='swiper_hide_$id' data-hide='1' value='" . $s->entities($hide ? json_encode($hide) : '') . "'>";
		$out .= "<input type='hidden' name='swiper_bg_$id' data-bg='1' value='" . $s->entities($bgs ? json_encode($bgs) : '') . "'>";
		$out .= "<div class='SwiperPreview__notice' role='note'><svg viewBox='0 0 24 24' width='22' height='22' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z'/><path d='M12 9v4'/><path d='M12 17h.01'/></svg><span>" . $s->entities($this->_('The preview can differ slightly from the original on the website (fonts, framework styles, arrows, scripts). Check the result on the website.')) . "</span></div>";
		$out .= "<div class='SwiperPreview__main'>";
		$out .= "<div class='SwiperPrevGroup SwiperPrevGroup--view'><div class='SwiperPrevGroup__title'><span>" . $s->entities($this->_('Preview')) . "</span>" .
			"<button type='button' class='SwiperPreview__swap' data-to-mobile='" . $s->entities($this->_('Switch to mobile view')) . "' data-to-desktop='" . $s->entities($this->_('Switch to desktop view')) . "'>" .
			"<svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M7 4 3 8l4 4M3 8h14M17 12l4 4-4 4M21 16H7'/></svg>" .
			"<span class='SwiperPreview__swaptext'></span></button></div>";
		$out .= "<small class='SwiperPreview__hint'>" . $s->entities($this->_('To move an element, hover over it and drag it with the left mouse button held down. Mobile has its own position; without one it uses the desktop position.')) . "</small>";
		// Shown while the tab of a language other than the default is open: widths are then saved for that language only
		$out .= "<small class='SwiperPreview__langw' hidden data-text='" . $s->entities($this->_('Language %s: the width of the boxes is saved for this language only. The position stays the same in all languages.')) . "'>" .
			"<span class='SwiperPreview__langwtext'></span> <button type='button' class='SwiperPreview__langwreset'>" . $s->entities($this->_('Use default widths')) . "</button></small>";
		$out .= "<small class='SwiperPreview__siteinfo' style='display:block;opacity:.7' hidden></small>";
		$out .= "<div class='SwiperPreview__stage'>";
		$out .= "<div class='SwiperPreview__frame'><iframe class='SwiperPreview__iframe' sandbox='allow-same-origin' tabindex='-1' title='" .
			$s->entities($this->_('Slide preview')) . "'></iframe></div>";
		$out .= "<div class='SwiperLayers' hidden><div class='SwiperLayers__title'>" . $s->entities($this->_('Layers')) . "</div>" .
			"<ul class='SwiperLayers__list'></ul>" .
			"<small class='SwiperLayers__hint'>" . $s->entities($this->_('Top = in front. Drag an entry to change the order, click it to select the element, double-click to open its settings.')) . "</small></div>";
		$out .= "</div>";
		$out .= "<p class='SwiperPreview__zonehint'><span class='SwiperPreview__zonesample' aria-hidden='true'></span>" .
			$s->entities($this->_('The striped areas at the edges are blocked areas: the space for the prev/next arrows on the left and right, for the pagination at the bottom and a narrow margin at the top. Elements cannot be placed there, so that nothing overlaps when the arrows or the pagination are switched on (also when they are switched off or hidden on small screens).')) . "</p></div>";
		$out .= "<div class='SwiperPrevGroup SwiperPrevGroup--grid'><div class='SwiperPrevGroup__title'>" . $s->entities($this->_('Grid lines')) . "</div>" . $gridBar . "</div></div>";
		// Overlay: darkens the whole image so the text stays readable
		$overlay = max(0, min(80, (int) $slide->overlay));
		$out .= "<div class='SwiperOverlay'>";
		$out .= "<label for='swiper_overlay_$id'><span class='SwiperOverlay__title'>" . $s->entities($this->_('Overlay darkness')) . "</span>" .
			"<output class='SwiperOverlay__value'>{$overlay}%</output></label>";
		$out .= "<input type='range' id='swiper_overlay_$id' class='SwiperOverlay__range' name='swiper_overlay_$id' min='0' max='80' step='10' value='$overlay'>";
		$out .= "<small class='SwiperOverlay__notice'>" . $s->entities($this->_('Darkens the whole image with a black layer so that light text stays readable on bright photos. 0% = no overlay, 80% = very dark.')) . "</small>";
		$out .= "</div>";
		$layout = $slide->layout();
		$layoutMobile = $slide->layout(true);
		$scales = $slide->fontScales();
		$mtype = $slide->mobileType();
		$out .= "<input type='hidden' name='swiper_mtype_$id' data-mtype='1' value='" . $s->entities($mtype ? json_encode($mtype) : '') . "'>";
		$out .= "<input type='hidden' name='swiper_txfx_$id' data-txfx='1' value='" . $s->entities($slide->textFx() ? json_encode($slide->textFx()) : '') . "'>";
		$out .= "<input type='hidden' name='swiper_fontscale_$id' data-scale='1' value='" . $s->entities($scales ? json_encode($scales) : '') . "'>";
		$out .= "<input type='hidden' name='swiper_layout_$id' data-set='desktop' value='" . $s->entities($layout ? json_encode($layout) : '') . "'>";
		$out .= "<input type='hidden' name='swiper_layoutm_$id' data-set='mobile' value='" . $s->entities($layoutMobile ? json_encode($layoutMobile) : '') . "'>";
		$layoutLang = $slide->layoutLang();
		$out .= "<input type='hidden' name='swiper_layoutl_$id' data-langw='1' value='" . $s->entities($layoutLang ? json_encode($layoutLang) : '') . "'>";
		$out .= "<input type='hidden' name='swiper_box_$id' data-view='desktop' value='" . $s->entities($this->boxToString($box)) . "'>";
		$cm = $slide->cropMobile();
		$out .= "<input type='hidden' name='swiper_cropm_$id' value='" . ($cm ? (int) $cm[0] . ' ' . (int) $cm[1] : '') . "'>";
		$out .= "<input type='hidden' name='swiper_boxm_$id' data-view='mobile' value='" . $s->entities($this->boxToString($boxMobile)) . "'>";
		$out .= "</div>";

		return $out;
	}

	/**
	 * Data of the crop frames over the thumbnail (see "Crop frames" in InputfieldSwiperSlider.js)
	 *
	 * @param SwiperSlide $slide
	 * @return array w, h (original size), d (desktop ratio), m (mobile ratio of the main image or null), img, label
	 */
	protected function cropInfo(SwiperSlide $slide) {
		$w = max(1, (int) $slide->width);
		$h = max(1, (int) $slide->height);
		$d = $this->ratioArray($this->option('imageRatio')) ?: null;
		$m = $slide->getMobileImage() ? null : ($this->ratioArray($this->option('mobileRatio')) ?: null);
		$img = $this->previewImage($slide, 700);
		if(!$d && !$m) return array();
		return array('w' => $w, 'h' => $h, 'd' => $d, 'm' => $m, 'cm' => $slide->cropMobile(), 'mr' => $this->ratioArray($this->option('mobileRatio')) ?: null, 'pick' => $this->_('Please choose the image section you want'), 'intro' => $this->_('Move the frames so that the image section you want is shown on desktop and on mobile.'), 'dLabel' => $this->_('Desktop aspect ratio'), 'mLabel' => $this->_('Mobile aspect ratio'), 'mOff' => $this->_('Inactive: an own image is used for the mobile view.'), 'mMin' => self::MOBILE_MIN_WIDTH, 'lockX' => $this->_('The frame uses the whole available width: it can only be moved up or down.'), 'lockY' => $this->_('The frame uses the whole available height: it can only be moved to the left or right.'), 'lockXY' => $this->_('The frame uses the whole available space and cannot be moved.'), 'mWarn' => $this->_('The mobile section is only %1$d px wide (recommended: at least %2$d px). Upload a slider image at least %3$d px wide or use an own mobile image.'), 'img' => $img ? $img['url'] : '', 'label' => $this->_('Image section (drag the frames)'), 'hint' => $this->_('To activate a frame, click the view you want (desktop or mobile) on the right. Double-click the orange frame to use the section of the white frame again.'));
	}

	/**
	 * Image data for the preview: resized URL, size and focus point
	 *
	 * @param Pageimage $image
	 * @param int $width
	 * @return array|null Keys url, w, h, focus
	 */
	/**
	 * URL of an image file with its modification time: a replaced image keeps its name, so the browser must not show the old file
	 *
	 * @param Pageimage $image
	 * @return string
	 */
	protected function versionedUrl(Pageimage $image) {
		$url = (string) $image->url;
		if($url === '') return '';
		$t = @filemtime($image->filename());
		return $t ? $url . (strpos($url, '?') === false ? '?' : '&') . 'v=' . $t : $url;
	}

	protected function previewImage(Pageimage $image, $width) {

		$url = '';
		try {
			$sized = ($image->ext() === 'svg' || (int) $image->width <= $width) ? $image : $image->width($width);
			$url = $this->versionedUrl($sized);
		} catch(\Throwable $e) {
			$url = $this->versionedUrl($image);
		}
		if($url === '') return null;

		$focus = array(50, 50);
		try {
			$f = $image->focus();
			if(is_array($f) && isset($f['left'], $f['top'])) $focus = array((float) $f['left'], (float) $f['top']);
		} catch(\Throwable $e) {
			// keep the center
		}

		return array('url' => $url, 'w' => max(1, (int) $image->width), 'h' => max(1, (int) $image->height), 'focus' => $focus);
	}

	/**
	 * URL of a front end page whose stylesheets the preview copies (the edited page, else the home page)
	 *
	 * @return string
	 */
	protected function siteUrl() {
		$url = '';
		$page = $this->hasPage;
		if($page && $page->id && $page->viewable()) $url = $page->url;
		if($url === '') $url = $this->wire()->config->urls->root;
		return $url;
	}

	/**
	 * Options that decide the markup of the arrows, the pagination and the wrapper (as in the front end)
	 *
	 * @return array
	 */
	protected function navOptions() {
		$o = array();
		foreach(array('pagination', 'class', 'arrowSize', 'arrowSizeMobile', 'arrowStyle', 'pagStyle', 'pagSize') as $k) $o[$k] = $this->option($k);
		$o['pagination'] = (string) $o['pagination'];
		if(!$this->option('showPagination')) $o['pagination'] = 'none';
		return $o;
	}

	/**
	 * Classes of the slider wrapper in the preview: the same as on the website (look modifiers, own class)
	 *
	 * @return string
	 */
	protected function previewWrapperClass() {
		$o = $this->navOptions();
		return trim(SwiperSliderLook::wrapperClasses($o) . ' ' . SwiperSliderButton::cleanClasses((string) $o['class']));
	}

	/**
	 * Arrows and pagination as the front end shows them (static: no Swiper instance runs in the preview)
	 *
	 * @return string
	 */
	protected function previewNavigation() {
		$o = $this->navOptions();
		$out = '';
		$type = $o['pagination'];
		if(in_array($type, array('bullets', 'fraction', 'progressbar'), true)) {
			if($type === 'bullets') {
				$class = 'swiper-pagination swiper-pagination-clickable swiper-pagination-bullets swiper-pagination-horizontal';
				$inner = '';
				for($i = 0; $i < 3; $i++) $inner .= "<span class='swiper-pagination-bullet" . ($i === 0 ? ' swiper-pagination-bullet-active' : '') . "'></span>";
			} else if($type === 'fraction') {
				$class = 'swiper-pagination swiper-pagination-fraction swiper-pagination-horizontal';
				$inner = '<span class="swiper-pagination-current">1</span> / <span class="swiper-pagination-total">3</span>';
			} else {
				$class = 'swiper-pagination swiper-pagination-progressbar swiper-pagination-horizontal';
				$inner = '<span class="swiper-pagination-progressbar-fill" style="transform:translate3d(0,0,0) scaleX(0.333);transform-origin:left top"></span>';
			}
			$out .= "<div class='" . $class . "'>$inner</div>";
		}
		if($this->option('navigation')) {
			// Swiper puts this icon into the arrows with JavaScript
			$icon = '<svg class="swiper-navigation-icon" width="11" height="20" viewBox="0 0 11 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M0.38296 20.0762C0.111788 19.805 0.111788 19.3654 0.38296 19.0942L9.19758 10.2796L0.38296 1.46497C0.111788 1.19379 0.111788 0.754138 0.38296 0.482966C0.654131 0.211794 1.09379 0.211794 1.36496 0.482966L10.4341 9.55214C10.8359 9.9539 10.8359 10.6053 10.4341 11.007L1.36496 20.0762C1.09379 20.3474 0.654131 20.3474 0.38296 20.0762Z" fill="currentColor"/></svg>';
			foreach(array('prev', 'next') as $which) $out .= '<div class="swiper-button-' . $which . '">' . $icon . '</div>';
		}
		return $out;
	}

	/**
	 * Stylesheets loaded inside the preview: Swiper and the module CSS (the website CSS is read from the front end by SwiperPreview.js)
	 *
	 * @return string[]
	 */
	protected function previewStylesheets() {

		$base = $this->wire()->config->urls->get('SwiperSlider') . 'assets/';
		$v = self::getModuleInfo()['version'];
		$list = array(
			$base . 'vendor/swiper/swiper-bundle.min.css?v=' . $v,
			$base . 'frontend/slider.css?v=' . $this->assetVersion('frontend/slider.css'),
		);


		return $list;
	}

	/**
	 * Parse a ratio like "16:9"
	 *
	 * @param string $ratio
	 * @return array|null array(width, height)
	 */
	protected function ratioArray($ratio) {
		if(!preg_match('/^\s*(\d+(?:\.\d+)?)\s*[:x\/]\s*(\d+(?:\.\d+)?)\s*$/', (string) $ratio, $m)) return null;
		if((float) $m[1] <= 0 || (float) $m[2] <= 0) return null;
		return array((float) $m[1], (float) $m[2]);
	}

	/**
	 * Text block position as "x|y|w" for the hidden input
	 *
	 * @param array|null $box
	 * @return string
	 */
	protected function boxToString($box) {
		if(!is_array($box)) return '';
		return round($box['x'], 1) . '|' . round($box['y'], 1) . '|' . round($box['w'], 1);
	}

	/**
	 * Alignment of the buttons as three icon buttons (radio inputs); a hidden value for text blocks
	 *
	 * @param int|string $id Slide id
	 * @param string $name blk1 ... blk8 or buttons
	 * @param string $current left, center or right
	 * @return string
	 */
	protected function renderAlign($id, $name, $current, $mobile = null) {
		$s = $this->wire('sanitizer');
		// The alignment is set by the quick position grid (column left / center / right) and by the editor; only the value is kept
		// The alignment on small screens (empty = like on the desktop)
		return "<input type='hidden' name='swiper_alignel_{$id}_{$name}' value='" . $s->entities($current) . "'>" .
			"<input type='hidden' name='swiper_alignm_{$id}_{$name}' value='" . $s->entities((string) $mobile) . "'>";
	}

	/**
	 * Group "Rotation" of an image element (own item of the gear menu, shown in the settings panel next to the preview)
	 *
	 * @param string $name img1 ... img4
	 * @return string
	 */
	protected function renderRotation($name) {
		$s = $this->wire('sanitizer');
		$out = "<div class='SwiperRotGroup SwiperStyling__group SwiperStyling__group--rotation' data-el='$name'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Rotation')) . "</div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label>" . $s->entities($this->_('Angle')) . " <input type='range' class='SwiperPreview__bxrot' min='-180' max='180' step='1'><output></output></label>";
		$out .= "</span>";
		$out .= "<small class='SwiperStyling__rothint'>" . $s->entities($this->_('The corners of a rotated image can reach the arrows or the pagination. Nothing is corrected automatically: the preview shows the position as it will be on the website. Check it with the arrows and the pagination in mind.')) . "</small>";
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperStyling__groupreset' data-keys='rot'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";
		return $out;
	}

	/**
	 * Zoom of an icon or image element (the size of the icon on the desktop and, separately, on small screens; bound in SwiperPreview.js)
	 *
	 * @param string $name Element name (ico1 ...)
	 * @return string
	 */
	protected function renderIconZoom($name) {
		$s = $this->wire('sanitizer');
		$out = "<div class='SwiperIcoZoom' data-el='$name'>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label>" . $s->entities($this->_('Zoom')) . " <input type='range' class='SwiperPreview__izoom' min='-100' max='100' step='2'><output></output></label>";
		$out .= "</span>";
		$out .= "<div class='SwiperStyling__resetrow SwiperIcoZoom__resetrow'><button type='button' class='SwiperIcoZoom__reset'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";
		return $out;
	}

	/**
	 * Settings of an icon element in the panel next to the preview: color and line width (the values live in the fields of the icon row, see SwiperPreview.js)
	 *
	 * @param string $name Element name (ico1 ...)
	 * @return string
	 */
	protected function renderIconLook($name) {
		$s = $this->wire('sanitizer');
		// Background of the icon: shape (square, rounded square, circle), distance of the icon to the edge, color, gradient, border, box shadow
		$colRow = function($key, $caption, $noneLabel) use ($s) {
			$o = "<div class='SwiperIconLook__bcol SwiperPreview__btntext' data-bk='$key'><span class='SwiperPreview__sublabel'>" . $s->entities($caption) . "</span>";
			$o .= "<select class='SwiperIconLook__bsel'><option value=''>" . $s->entities($noneLabel) . "</option>";
			foreach($this->palette() as $c) $o .= "<option value='" . $s->entities($c[1]) . "'>" . $s->entities($c[0]) . "</option>";
			$o .= "<option value='custom'>" . $s->entities($this->_('Custom...')) . "</option></select>";
			$o .= "<input type='color' class='SwiperIconLook__bcus' value='#000000' hidden></div>";
			return $o;
		};
		$rng = function($key, $caption, $min, $max, $step) use ($s) {
			return "<label data-bkl='$key'>" . $s->entities($caption) . " <input type='range' data-bk='$key' min='$min' max='$max' step='$step'><output></output></label>";
		};
		$out = "<div class='SwiperIconLook' data-el='$name'>";
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--icon'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Icon')) . "</div>";
		$out .= "<div class='SwiperIconLook__color SwiperPreview__btntext'><span class='SwiperPreview__sublabel'>" . $s->entities($this->_('Icon color')) . "</span>";
		$out .= "<select class='SwiperIconLook__sel'><option value=''>" . $s->entities($this->_('Text color')) . "</option>";
		foreach($this->palette() as $c) $out .= "<option value='" . $s->entities($c[1]) . "'>" . $s->entities($c[0]) . "</option>";
		$out .= "<option value='custom'>" . $s->entities($this->_('Custom...')) . "</option></select>";
		$out .= "<input type='color' class='SwiperIconLook__custom' value='#ffffff' hidden></div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label>" . $s->entities($this->_('Line width of the icon')) . " <input type='range' class='SwiperIconLook__sw' min='25' max='200' step='5'><output></output></label>";
		$out .= "</span>";
		// Shadow of the icon (follows the outline of the icon): the same settings as the icon of a button
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Icon shadow')) . "</span><select class='SwiperIconLook__ics'>" .
			"<option value=''>" . $s->entities($this->_('No icon shadow')) . "</option>" .
			"<option value='soft'>" . $s->entities($this->_('Soft')) . "</option>" .
			"<option value='hard'>" . $s->entities($this->_('Hard')) . "</option>" .
			"<option value='glow'>" . $s->entities($this->_('Glow')) . "</option>" .
			"<option value='lift'>" . $s->entities($this->_('Light edge')) . "</option></select></label>";
		$out .= "<label>" . $s->entities($this->_('Horizontal offset')) . " <input type='range' class='SwiperIconLook__icsx' min='-20' max='20' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Vertical offset')) . " <input type='range' class='SwiperIconLook__icsy' min='-20' max='20' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Blur')) . " <input type='range' class='SwiperIconLook__icsb' min='0' max='40' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Shadow opacity')) . " <input type='range' class='SwiperIconLook__icsa' min='0' max='100' step='5'><output></output></label>";
		$out .= "</span>";
		$out .= "<div class='SwiperIconLook__shcol SwiperPreview__btntext' data-key='icsC'><span class='SwiperPreview__sublabel'>" . $s->entities($this->_('Shadow color')) . "</span>";
		$out .= "<select class='SwiperIconLook__shsel'><option value=''>" . $s->entities($this->_('Preset color')) . "</option>";
		foreach($this->palette() as $c) $out .= "<option value='" . $s->entities($c[1]) . "'>" . $s->entities($c[0]) . "</option>";
		$out .= "<option value='custom'>" . $s->entities($this->_('Custom...')) . "</option></select>";
		$out .= "<input type='color' class='SwiperIconLook__shcus' value='#000000' hidden></div>";
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperIconLook__reset' data-grp='icon'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--shape'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Form')) . "</div>";
		$out .= "<p class='SwiperStyling__fwnote'>" . $s->entities($this->_('This is the shape of the background behind the icon. The color of the background is set in the area Background.')) . "</p>";
		$formIcons = array(
			'' => array($this->_('No background'), '<rect x="3" y="3" width="18" height="18" rx="1" stroke-dasharray="3 3"/>'),
			'sq' => array($this->_('Square'), '<rect x="3" y="3" width="18" height="18"/>'),
			'round' => array($this->_('Rounded square'), '<rect x="3" y="3" width="18" height="18" rx="5"/>'),
			'squircle' => array($this->_('Squircle'), '<rect x="3" y="3" width="18" height="18" rx="8"/>'),
			'circle' => array($this->_('Circle'), '<circle cx="12" cy="12" r="9"/>'),
			'leaf' => array($this->_('Leaf'), '<path d="M3 3h9a9 9 0 0 1 9 9v9h-9a9 9 0 0 1-9-9z"/>'),
			'hex' => array($this->_('Hexagon'), '<path d="M12 3l9 4.5v9L12 21l-9-4.5v-9z"/>'),
			'burst' => array($this->_('Burst badge'), '<path d="M12.0 2.0L14.1 4.1L17.0 3.3L17.8 6.2L20.7 7.0L19.9 9.9L22.0 12.0L19.9 14.1L20.7 17.0L17.8 17.8L17.0 20.7L14.1 19.9L12.0 22.0L9.9 19.9L7.0 20.7L6.2 17.8L3.3 17.0L4.1 14.1L2.0 12.0L4.1 9.9L3.3 7.0L6.2 6.2L7.0 3.3L9.9 4.1z"/>')
		);
		$out .= "<div class='SwiperBtnShape SwiperIconLook__form' role='group'><div class='SwiperBtnShape__btns'>";
		foreach($formIcons as $fk => $fi) {
			$out .= "<button type='button' class='SwiperBtnShape__btn' data-ish='$fk' title='" . $s->entities($fi[0]) . "' aria-label='" . $s->entities($fi[0]) . "' aria-pressed='false'><svg viewBox='0 0 24 24' aria-hidden='true'" . ($fk === '' ? " style='fill:none;stroke:#fff;stroke-width:1.6'" : '') . ">" . $fi[1] . "</svg></button>";
		}
		$out .= "</div></div>";
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperIconLook__reset' data-grp='form'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--bg'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Background')) . "</div>";
		$out .= $colRow('c', $this->_('Background color'), $this->_('None'));
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>" . $rng('a', $this->_('Opacity'), 0, 100, 5) . "</span>";
		$out .= $colRow('g', $this->_('Gradient end color'), $this->_('None (solid color)'));
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>" . $rng('gd', $this->_('Gradient angle'), 0, 360, 15) . "</span>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>" . $rng('bw', $this->_('Border width'), 0, 12, 1) . "</span>";
		$out .= $colRow('bc', $this->_('Border color'), $this->_('None (text color)'));
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Shadow')) . "</span><select data-bksel='sh'><option value=''>" . $s->entities($this->_('No shadow')) . "</option><option value='soft'>" . $s->entities($this->_('Soft shadow')) . "</option><option value='hard'>" . $s->entities($this->_('Hard shadow')) . "</option></select></label>";
		$out .= $rng('sx', $this->_('Horizontal offset'), -30, 30, 1) . $rng('sy', $this->_('Vertical offset'), -30, 30, 1) . $rng('sb', $this->_('Blur'), 0, 60, 1) . $rng('sa', $this->_('Shadow opacity'), 0, 100, 5);
		$out .= "</span>";
		$out .= $colRow('sc', $this->_('Shadow color'), $this->_('Black (default)'));
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperIconLook__reset' data-grp='bg'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--pad'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Padding')) . "</div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>" . $rng('pd', $this->_('Distance icon to edge of shape'), 0, 40, 1) . "</span>";
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperIconLook__reset' data-grp='pad'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--zoom'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Zoom')) . "</div>";
		$out .= $this->renderIconZoom($name);
		$out .= "</div>";
		$out .= "</div>";
		return $out;
	}

	/**
	 * Quick position: nine cells (3 x 3) that place an element in the preview (see SwiperPreview.js, quickPlace)
	 *
	 * @param string $name Element name
	 * @return string
	 */
	protected function renderFullWidth($id, $name, $on, $height = 0, $isButton = true) {
		$s = $this->wire('sanitizer');
		return "<span class='SwiperFullWidth' data-el='" . $s->entities($name) . "'>" .
			"<input type='hidden' name='swiper_btnfull_{$id}_{$name}' value='" . ($on ? '1' : '') . "'>" .
			"<label class='SwiperSwitch' title='" . $s->entities($this->_('The element fills the whole width of its area in the mobile view')) . "'>" .
			"<input type='checkbox' class='SwiperFullWidth__cb' autocomplete='off'" . ($on ? " checked='checked'" : '') . ">" .
			"<span class='SwiperSwitch__track' aria-hidden='true'></span>" .
			"<span class='SwiperSwitch__text'><strong>" . $s->entities($this->_('Full width (mobile view)')) . "</strong></span></label>" .
			(!$isButton ? '' : "<label class='SwiperFullWidth__height'><span>" . $s->entities($this->_('Button height')) . "</span>" .
			"<input type='range' class='SwiperFullWidth__h' name='swiper_btnfullh_{$id}_{$name}' min='-100' max='100' step='1' value='" . (int) $height . "' title='" . $s->entities($this->_('Left: flatter, right: higher')) . "'>" .
			"<small class='SwiperMobHint'>" . $s->entities($this->_('Makes the full width button flatter (left) or higher (right).')) . "</small></label>") . "<small class='SwiperMobHint SwiperMobHint--full'>" . $s->entities($this->_('On small screens the element fills the whole width of the free area.')) . "</small></span>";
	}

	protected function renderQuickPos($name) {
		$s = $this->wire('sanitizer');
		$labels = array(
			array($this->_('Top left'), $this->_('Top center'), $this->_('Top right')),
			array($this->_('Middle left'), $this->_('Center'), $this->_('Middle right')),
			array($this->_('Bottom left'), $this->_('Bottom center'), $this->_('Bottom right')),
		);
		$out = "<span class='SwiperQuickPos' data-el='" . $s->entities($name) . "'><span class='SwiperQuickPos__label'>" . $s->entities($this->_('Quick position')) . "</span><span class='SwiperQuickPos__grid' role='group'>";
		foreach($labels as $r => $cols) {
			foreach($cols as $c => $label) {
				$out .= "<button type='button' class='SwiperQuickPos__cell' data-c='$c' data-r='$r' data-tip='" . $s->entities($label) . "' aria-label='" . $s->entities($label) . "'></button>";
			}
		}
		return $out . "</span><small class='SwiperMobHint'>" . $s->entities($this->_('Click a field to place the element at that spot of the slide.')) . "</small>" .
			"<span class='SwiperQuickPos__desk'><button type='button' class='SwiperQuickPos__deskbtn' title='" . $s->entities($this->_('Sets position and width of this element in the mobile view to the values of the desktop view.')) . "'>" .
			"<svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><rect x='2' y='3' width='20' height='14' rx='2'/><path d='M8 21h8'/><path d='M12 17v4'/></svg> " .
			$s->entities($this->_('Take position from desktop')) . "</button></span></span>";
	}

	/**
	 * Background color select (palette or custom color) of an element
	 *
	 * @return string
	 */
	protected function renderBgControls() {
		$s = $this->wire('sanitizer');
		$out = "<select class='SwiperPreview__bgcolor'><option value=''>" . $s->entities($this->_('None')) . "</option>";
		foreach($this->palette() as $c) {
			$out .= "<option value='" . $s->entities($c[1]) . "'>" . $s->entities($c[0]) . "</option>";
		}
		$out .= "<option value='custom'>" . $s->entities($this->_('Custom...')) . "</option></select>";
		$out .= "<input type='color' class='SwiperPreview__bgcustom' value='#000000' hidden>";
		return $out;
	}

	/**
	 * Opacity, padding and corner radius sliders of the background of an element (values are set by JavaScript)
	 *
	 * @return string
	 */
	protected function renderBgOpts() {
		$s = $this->wire('sanitizer');
		$out = "<span class='SwiperPreview__bgopts' hidden>";
		$out .= "<label>" . $s->entities($this->_('Opacity')) . " <input type='range' class='SwiperPreview__bga' min='0' max='100' step='5'><output></output></label>";
		$out .= "</span>";
		return $out;
	}

	/**
	 * "Shape" sliders (padding and corner radius of the background), with their own sub-label; shown with the background
	 *
	 * @return string
	 */
	protected function renderBgShape($button = false, $always = false, $part = 'all') {
		$s = $this->wire('sanitizer');
		$out = "<span class='SwiperPreview__bgopts SwiperPreview__bgshape" . ($always ? " SwiperPreview__always'" : "' hidden") . ">";
		// $part: 'all' (buttons), 'padding' (own area of the text blocks), 'radius' (part of the area "Form")
		if($part === 'padding') $out .= "<span class='SwiperStyling__sub'>" . $s->entities($this->_('Padding')) . "</span>";
		else if($part === 'all' || $part === 'shape') $out .= "<span class='SwiperStyling__sub'>" . $s->entities($this->_('Shape')) . "</span>";
		if($part === 'radius' || $part === 'shape') {
			$out .= "<label>" . $s->entities($this->_('Radius')) . " <input type='range' class='SwiperPreview__bgr' min='0' max='60' step='" . ($button ? 1 : 2) . "'><output></output></label></span>";
			return $out;
		}
		if($button) {
			// Buttons: height and width of the padding separately, and a reset of the whole shape
			$out .= "<label>" . $s->entities($this->_('Padding height')) . " <input type='range' class='SwiperPreview__bgp' min='0' max='4' step='0.05'><output></output></label>";
			$out .= "<label>" . $s->entities($this->_('Padding width')) . " <input type='range' class='SwiperPreview__bgpx' min='0' max='6' step='0.05'><output></output></label>";
		} else {
			$out .= "<label>" . $s->entities($this->_('Padding height')) . " <input type='range' class='SwiperPreview__bgp' min='0' max='4' step='0.125'><output></output></label>";
			$out .= "<label>" . $s->entities($this->_('Padding width')) . " <input type='range' class='SwiperPreview__bgpx' min='0' max='6' step='0.125'><output></output></label>";
		}
		if($part !== 'padding') $out .= "<label>" . $s->entities($this->_('Radius')) . " <input type='range' class='SwiperPreview__bgr' min='0' max='60' step='" . ($button ? 1 : 2) . "'><output></output></label>";
		$out .= "</span>";
		return $out;
	}

	/**
	 * "Styling" section of the buttons (inside every button row, the values apply to all buttons of the slide):
	 * background, opacity, padding, corner radius, text color, text color and background on hover
	 *
	 * @return string
	 */
	protected function renderButtonStyling($icon = array(), $base = '', array $row = array()) {
		$icon = array_merge(array('choose' => '', 'pos' => '', 'clear' => ''), (array) $icon);
		$s = $this->wire('sanitizer');
		$palette = $this->palette();
		$colorRow = function($key, $caption, $noneLabel) use ($s, $palette) {
			$out = "<div class='SwiperPreview__btntext' data-key='$key'>";
			$out .= "<span class='SwiperPreview__sublabel'>" . $s->entities($caption) . "</span>";
			$out .= "<select class='SwiperPreview__bgcolor SwiperPreview__textcolor'><option value=''>" . $s->entities($noneLabel) . "</option>";
			foreach($palette as $c) {
				$out .= "<option value='" . $s->entities($c[1]) . "'>" . $s->entities($c[0]) . "</option>";
			}
			$out .= "<option value='custom'>" . $s->entities($this->_('Custom...')) . "</option></select>";
			$out .= "<input type='color' class='SwiperPreview__bgcustom SwiperPreview__textcustom' value='#000000' hidden></div>";
			return $out;
		};
		// "Reset" at the end of every area: clears the values of that area (right aligned, own row)
		$resetRow = function($keys, $icon = false) use ($s) {
			return "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperStyling__groupreset' data-keys='$keys'" . ($icon ? " data-icon='1'" : '') . ">" . $s->entities($this->_('Reset')) . "</button></div>";
		};
		$ownClass = SwiperSliderButton::cleanClasses(isset($row['class']) ? $row['class'] : '') !== '';
		$out = "<div class='SwiperStyling SwiperStyling--buttons" . ($ownClass ? " is-own" : "") . "' data-el='buttons'>";
		// The values of this button (source of truth, read by SwiperPreview.js); empty = the CSS file decides
		foreach(array('bg' => 'bg', 'bgA' => 'a', 'bgP' => 'p', 'bgPX' => 'px', 'bgR' => 'r', 'fg' => 'fg', 'fgH' => 'fgh', 'bgH' => 'bgh', 'ff' => 'ff', 'fw' => 'fw', 'tt' => 'tt', 'ls' => 'ls', 'bdC' => 'bdc', 'bdH' => 'bdh', 'bdW' => 'bdw', 'bdS' => 'bds', 'sh' => 'sh', 'shA' => 'sha', 'shX' => 'shx', 'shY' => 'shy', 'shB' => 'shb', 'shC' => 'shc', 'isz' => 'isz', 'ig' => 'ig', 'tr' => 'tr', 'bgG' => 'bgg', 'bgD' => 'bgd', 'isw' => 'isw', 'icC' => 'icc', 'icH' => 'ich', 'ia' => 'ia', 'iaD' => 'iad', 'ics' => 'ics', 'icsx' => 'icsx', 'icsy' => 'icsy', 'icsb' => 'icsb', 'icsa' => 'icsa', 'icsC' => 'icsc', 'ts' => 'ts', 'tsx' => 'tsx', 'tsy' => 'tsy', 'tsb' => 'tsb', 'tsa' => 'tsa', 'tsC' => 'tsc', 'z' => 'z', 'zm' => 'zm', 'sp' => 'sp') as $key => $cls) {
			$val = isset($row[$key]) ? (string) $row[$key] : '';
			if(in_array($key, array('bg', 'fg', 'fgH', 'bgH', 'bdC', 'bdH', 'shC', 'bgG', 'icC', 'icH', 'tsC', 'icsC'), true)) $val = SwiperSliderSanitizer::normalizeColor($val);
			// Only values that are set are submitted (the name is added by SwiperPreview.js when one is set): the form has a row for every possible button
			// and PHP's max_input_vars (1000 by default) would be exceeded by the hundreds of empty fields
			$out .= "<input type='hidden' class='SwiperStyling__val' data-k='$key' data-name='{$base}[$key]'" . ($val !== '' ? " name='{$base}[$key]'" : '') . " value='" . $s->entities($val) . "'>";
		}
		$out .= "<div class='SwiperStyling__title'>" . $s->entities($this->_('Styling')) . "</div>";
		$out .= "<p class='SwiperStyling__ownnote'>" . $s->entities($this->_('This button has a CSS class of its own. Its look comes from that class only, so its styling settings are hidden. Remove the class to show them again.')) . "</p>";

		// Background: normal, on hover, then opacity / padding / radius (shown once a background is chosen)
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--bg'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Background')) . "</div>";
		$out .= "<div class='SwiperStyling__ctrls'><span class='SwiperPreview__sublabel'>" . $s->entities($this->_('Normal')) . "</span>";
		$out .= $this->renderBgControls() . "</div>";
		// Optional second color: the background becomes a linear gradient (needs a background color)
		$out .= $colorRow('bgG', $this->_('Gradient end color'), $this->_('None (solid color)'));
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'><label>" . $s->entities($this->_('Gradient angle')) . " <input type='range' class='SwiperPreview__bgd' min='0' max='360' step='15'><output></output></label></span>";
		$out .= $colorRow('bgH', $this->_('On hover'), $this->_('None (same as normal)'));
		$out .= $this->renderBgOpts();
		$out .= $resetRow('bg,bgA,bgH,bgG,bgD');
		$out .= "</div>";

		// Text color: normal and on hover
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--text'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Text')) . "</div>";
		$out .= $colorRow('fg', $this->_('Normal'), $this->_('None (use CSS file)'));
		$out .= $colorRow('fgH', $this->_('On hover'), $this->_('None (same as normal)'));
		// Font family of the button text (empty = the CSS file / framework decides)
		$out .= "<div class='SwiperStyling__ff'><label>" . $s->entities($this->_('Font family')) . " <select class='SwiperPreview__ffsel'><option value=''>" . $s->entities($this->_('(default)')) . "</option>";
		foreach($this->fontFamilyChoices() as $css => $label) $out .= "<option value='" . $s->entities($css) . "' style='font-family:" . $s->entities($css) . " !important'>" . $s->entities($label) . "</option>";
		$out .= "</select></label></div>";
		// Font weight, upper case and letter spacing of the button text
		$out .= "<div class='SwiperStyling__fw'><span class='SwiperPreview__sublabel'>" . $s->entities($this->_('Font weight')) . "</span><div class='SwiperPreview__fwbtns' role='group'>";
		$out .= "<button type='button' data-w='' data-tip='" . $s->entities($this->_('(default)')) . "' aria-label='" . $s->entities($this->_('(default)')) . "'><svg viewBox='0 0 24 24' width='15' height='15' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' aria-hidden='true'><circle cx='12' cy='12' r='8'/><path d='M6.3 17.7L17.7 6.3'/></svg></button>";
		foreach(array('400' => $this->_('Normal'), '500' => $this->_('Medium'), '600' => $this->_('Semi-bold'), '700' => $this->_('Bold'), '800' => $this->_('Extra bold')) as $w => $wl) {
			// The letter is drawn (stroke width = weight) because the admin font has no real in-between weights
			$sw = array('400' => '1.4', '500' => '2', '600' => '2.7', '700' => '3.4', '800' => '4.2');
			$out .= "<button type='button' data-w='$w' data-tip='" . $s->entities($wl) . "' aria-label='" . $s->entities($wl) . "'><svg viewBox='0 0 24 24' width='20' height='20' fill='none' stroke='currentColor' stroke-width='{$sw[$w]}' stroke-linecap='butt' stroke-linejoin='miter' aria-hidden='true'><path d='M4.5 20.5L12 3.5l7.5 17'/><path d='M7.8 14.5h8.4'/></svg></button>";
		}
		$out .= "</div><p class='SwiperStyling__fwnote'>" . $s->entities($this->_('Not every font supports all font weights. Weights the font does not have are dimmed and cannot be selected.')) . "</p></div>";
		$out .= "<label class='SwiperStyling__tt'><input type='checkbox' class='SwiperPreview__ttchk'> " . $s->entities($this->_('Upper case')) . "</label>";
		$out .= "<div class='SwiperStyling__fs'><label>" . $s->entities($this->_('Letter spacing')) . " <input type='range' class='SwiperPreview__lsr' min='-12' max='12' step='1'><output></output></label></div>";
		// Shadow of the letters (same as for the text blocks)
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Text shadow')) . "</span><select class='SwiperPreview__tssel'>" .
			"<option value=''>" . $s->entities($this->_('No text shadow')) . "</option>" .
			"<option value='soft'>" . $s->entities($this->_('Soft')) . "</option>" .
			"<option value='hard'>" . $s->entities($this->_('Hard')) . "</option>" .
			"<option value='glow'>" . $s->entities($this->_('Glow')) . "</option>" .
			"<option value='outline'>" . $s->entities($this->_('Outline')) . "</option>" .
			"<option value='lift'>" . $s->entities($this->_('Light edge')) . "</option></select></label>";
		$out .= "<label>" . $s->entities($this->_('Horizontal offset')) . " <input type='range' class='SwiperPreview__tsx' min='-20' max='20' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Vertical offset')) . " <input type='range' class='SwiperPreview__tsy' min='-20' max='20' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Blur')) . " <input type='range' class='SwiperPreview__tsb' min='0' max='40' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Shadow opacity')) . " <input type='range' class='SwiperPreview__tsa' min='0' max='100' step='5'><output></output></label>";
		$out .= "</span>";
		$out .= $colorRow('tsC', $this->_('Shadow color'), $this->_('Preset color'));
		$out .= $resetRow('fg,fgH,ff,fw,tt,ls,ts,tsx,tsy,tsb,tsa,tsC');
		$out .= "</div>";

		// Shape (corner radius) and padding of the background: two areas
		// Form of the button: corners (rectangle ... pill) or cut out (chevron, notched); the cut-out forms have no border
		$formIcons = array(
			'rect' => array($this->_('Rectangle'), '<rect x="2" y="7" width="20" height="10"/>'),
			'soft' => array($this->_('Slightly rounded corners'), '<rect x="2" y="7" width="20" height="10" rx="2"/>'),
			'round' => array($this->_('Strongly rounded corners'), '<rect x="2" y="7" width="20" height="10" rx="4"/>'),
			'pill' => array($this->_('Pill'), '<rect x="1" y="7" width="22" height="10" rx="5"/>'),
			'chev' => array($this->_('Chevron (arrow to the right)'), '<path d="M2 7h15l5 5-5 5H2z"/>'),
			'notl' => array($this->_('Notched, notch on the left'), '<path d="M2 7h20v10H2l4-5z"/>'),
			'notr' => array($this->_('Notched, notches on both sides'), '<path d="M2 7h20l-4 5 4 5H2l4-5z"/>')
		);
		$formPick = "<div class='SwiperBtnShape' role='group'><div class='SwiperBtnShape__btns'>";
		foreach($formIcons as $fk => $fi) {
			$formPick .= "<button type='button' class='SwiperBtnShape__btn' data-bsp='$fk' title='" . $s->entities($fi[0]) . "' aria-label='" . $s->entities($fi[0]) . "' aria-pressed='false'><svg viewBox='0 0 24 24' aria-hidden='true'>" . $fi[1] . "</svg></button>";
		}
		$formPick .= "</div><div class='SwiperBtnShape__hint' hidden>" . $s->entities($this->_('These forms have no border.')) . "</div></div>";
		$shapeHtml = $this->renderBgShape(true, true, 'shape');
		$shapeHtml = preg_replace('~</span>~', '</span>' . str_replace('$', '\\$', $formPick), $shapeHtml, 1);
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--shape'>" . $shapeHtml . $resetRow('bgR,sp') . "</div>";
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--pad'>" . $this->renderBgShape(true, true, 'padding') . $resetRow('bgP,bgPX') . "</div>";
		// Zoom: scales the whole button (text, padding, radius, border) in percent; the small view has its own value in the mobile settings
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--zoom'><div class='SwiperStyling__sub'>" . $s->entities($this->_('Zoom')) . "</div>"
			. "<span class='SwiperPreview__bgopts SwiperPreview__always'><label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Preset size')) . "</span><select class='SwiperPreview__btnzp'>"
			. "<option value=''>" . $s->entities($this->_('Custom (set with the slider)')) . "</option>"
			. "<option value='125'>" . $s->entities($this->_('Very small')) . " (125 %)</option>"
			. "<option value='160'>" . $s->entities($this->_('Small')) . " (160 %)</option>"
			. "<option value='200'>" . $s->entities($this->_('Medium')) . " (200 %)</option>"
			. "<option value='250'>" . $s->entities($this->_('Large')) . " (250 %)</option>"
			. "<option value='300'>" . $s->entities($this->_('Very large')) . " (300 %)</option>"
			. "</select></label></span>"
			. "<p class='SwiperStyling__fwnote'>" . $s->entities($this->_('Sets the zoom of the whole button to a fixed step. On small screens a smaller value is used automatically (can be changed in the mobile settings).')) . "</p>"
			. "<span class='SwiperPreview__bgopts SwiperPreview__always'><label>" . $s->entities($this->_('Size of the whole element')) . " <input type='range' class='SwiperPreview__btnz' min='-100' max='100' step='1'><output></output></label></span>"
			. $resetRow('z') . "</div>\n";

		// Border: an area of its own
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--border'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Border')) . "</div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label>" . $s->entities($this->_('Border width')) . " <input type='range' class='SwiperPreview__bdw' min='0' max='12' step='1'><output></output></label>";
		$out .= "</span>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Border style')) . "</span><select class='SwiperPreview__bdssel'><option value=''>" . $s->entities($this->_('Solid line')) . "</option><option value='dashed'>" . $s->entities($this->_('Dashed')) . "</option><option value='dotted'>" . $s->entities($this->_('Dotted')) . "</option><option value='double'>" . $s->entities($this->_('Double line')) . "</option></select></label>";
		$out .= "</span>";
		$out .= $colorRow('bdC', $this->_('Border color'), $this->_('None (use CSS file)'));
		$out .= $colorRow('bdH', $this->_('Border on hover'), $this->_('None (same as normal)'));
		$out .= $resetRow('bdW,bdS,bdC,bdH');
		$out .= "</div>";

		// Shadow: an area of its own (type and color)
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--shadow'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Shadow')) . "</div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Shadow')) . "</span><select class='SwiperPreview__shsel'><option value=''>" . $s->entities($this->_('No shadow')) . "</option><option value='soft'>" . $s->entities($this->_('Soft shadow')) . "</option><option value='hard'>" . $s->entities($this->_('Hard shadow')) . "</option></select></label>";
		$out .= "<label>" . $s->entities($this->_('Horizontal offset')) . " <input type='range' class='SwiperPreview__shx' min='-30' max='30' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Vertical offset')) . " <input type='range' class='SwiperPreview__shy' min='-30' max='30' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Blur')) . " <input type='range' class='SwiperPreview__shb' min='0' max='60' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Shadow opacity')) . " <input type='range' class='SwiperPreview__sha' min='0' max='100' step='5'><output></output></label>";
		$out .= "</span>";
		$out .= $colorRow('shC', $this->_('Shadow color'), $this->_('Black (default)'));
		$out .= $resetRow('sh,shA,shC,shX,shY,shB');
		$out .= "</div>";

		// Effects: speed of the change on hover
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--effects'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Hover transition')) . "</div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label>" . $s->entities($this->_('Color change duration')) . " <input type='range' class='SwiperPreview__tr' min='0' max='1000' step='50'><output></output></label>";
		$out .= "</span>";
		$out .= "<p class='SwiperStyling__fwnote'>" . $s->entities($this->_('How fast background, text color, border, shadow and icon color change when the mouse is over the button. The animation of the icon has its own duration in the Icon area.')) . "</p>";
		$out .= $resetRow('tr');
		$out .= "</div>";

		// Icon of this button
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--icon'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Icon')) . "</div>";
		$out .= $icon['choose'];
		$out .= $icon['pos'];
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label>" . $s->entities($this->_('Icon size')) . " <input type='range' class='SwiperPreview__isz' min='50' max='300' step='5'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Icon spacing')) . " <input type='range' class='SwiperPreview__ig' min='0' max='2.5' step='0.05'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Icon line width')) . " <input type='range' class='SwiperPreview__isw' min='50' max='200' step='10'><output></output></label>";
		$out .= "</span>";
		$out .= $colorRow('icC', $this->_('Icon color'), $this->_('None (same as text)'));
		$out .= $colorRow('icH', $this->_('Icon on hover'), $this->_('None (same as normal)'));
		// Shadow of the icon
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Icon shadow')) . "</span><select class='SwiperPreview__icssel'>" .
			"<option value=''>" . $s->entities($this->_('No icon shadow')) . "</option>" .
			"<option value='soft'>" . $s->entities($this->_('Soft')) . "</option>" .
			"<option value='hard'>" . $s->entities($this->_('Hard')) . "</option>" .
			"<option value='glow'>" . $s->entities($this->_('Glow')) . "</option>" .
			"<option value='lift'>" . $s->entities($this->_('Light edge')) . "</option></select></label>";
		$out .= "<label>" . $s->entities($this->_('Horizontal offset')) . " <input type='range' class='SwiperPreview__icsx' min='-20' max='20' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Vertical offset')) . " <input type='range' class='SwiperPreview__icsy' min='-20' max='20' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Blur')) . " <input type='range' class='SwiperPreview__icsb' min='0' max='40' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Shadow opacity')) . " <input type='range' class='SwiperPreview__icsa' min='0' max='100' step='5'><output></output></label>";
		$out .= "</span>";
		$out .= $colorRow('icsC', $this->_('Shadow color'), $this->_('Preset color'));
		// Animation of the icon while the mouse is over the button
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Icon animation on hover')) . "</span><select class='SwiperPreview__iasel'>" .
			"<option value=''>" . $s->entities($this->_('No animation')) . "</option>" .
			"<option value='rotate'>" . $s->entities($this->_('Rotate (one turn)')) . "</option>" .
			"<option value='spin'>" . $s->entities($this->_('Spin (endless)')) . "</option>" .
			"<option value='grow'>" . $s->entities($this->_('Grow')) . "</option>" .
			"<option value='pulse'>" . $s->entities($this->_('Pulse')) . "</option>" .
			"<option value='bounce'>" . $s->entities($this->_('Bounce')) . "</option>" .
			"<option value='shake'>" . $s->entities($this->_('Shake')) . "</option>" .
			"<option value='wiggle'>" . $s->entities($this->_('Wiggle')) . "</option>" .
			"<option value='flip'>" . $s->entities($this->_('Flip')) . "</option>" .
			"<option value='glow'>" . $s->entities($this->_('Glow')) . "</option></select></label>";
		$out .= "<label>" . $s->entities($this->_('Duration of one animation cycle')) . " <input type='range' class='SwiperPreview__iad' min='200' max='2000' step='50'><output></output></label>";
		$out .= "</span>";
		$out .= "<p class='SwiperStyling__fwnote'>" . $s->entities($this->_('Time of one turn, pulse or shake of the icon animation. The color change on hover is set in the area "Hover transition".')) . "</p>";
		$out .= "<div class='SwiperStyling__iconclear'>" . $icon['clear'] . "</div>";
		$out .= $resetRow('isz,ig,isw,icC,icH,ics,icsx,icsy,icsb,icsa,icsC,ia,iaD');
		$out .= "</div>";

		$out .= "</div>";
		return $out;
	}

	/**
	 * "Styling" section of a text block, below its editor: background, opacity, padding, corner radius
	 *
	 * @param int $n Text block number
	 * @return string
	 */
	protected function renderStyling($n, SwiperSlide $slide, $id, $lang = null, $kind = 'text') {
		$s = $this->wire('sanitizer');
		$palette = $this->palette();
		// Color select (palette or custom color) for border and shadow of a text block; the data-key says which value it sets
		$colorRow = function($key, $caption, $noneLabel) use ($s, $palette) {
			$out = "<div class='SwiperPreview__bxrow SwiperPreview__btntext' data-key='$key'>";
			$out .= "<span class='SwiperPreview__sublabel'>" . $s->entities($caption) . "</span>";
			$out .= "<select class='SwiperPreview__bgcolor SwiperPreview__bxsel SwiperPreview__textcolor'><option value=''>" . $s->entities($noneLabel) . "</option>";
			foreach($palette as $c) $out .= "<option value='" . $s->entities($c[1]) . "'>" . $s->entities($c[0]) . "</option>";
			$out .= "<option value='custom'>" . $s->entities($this->_('Custom...')) . "</option></select>";
			$out .= "<input type='color' class='SwiperPreview__bgcustom SwiperPreview__bxcustom SwiperPreview__textcustom' value='#000000' hidden></div>";
			return $out;
		};
		$isImg = $kind === 'img';
		$ownClass = !$isImg && $slide->blockClass($n) !== '';
		$out = "<div class='SwiperStyling SwiperStyling--text" . ($isImg ? " SwiperStyling--image" : "") . ($ownClass ? " is-own" : "") . "' data-el='" . ($isImg ? SwiperSlide::imageName($n) : "blk$n") . "'>";
		$out .= "<div class='SwiperStyling__title'>" . $s->entities($this->_('Styling')) . "</div>";
		if(!$isImg) $out .= "<p class='SwiperStyling__ownnote'>" . $s->entities($this->_('This text block has a CSS class of its own. Its look comes from that class only, so its styling settings are hidden. Remove the class to show them again.')) . "</p>";

		// Background: the same as the background of the buttons (without the hover color).
		// Text blocks: color, gradient and angle are set with the button of the editor (through the preview object);
		// only the opacity is shown here (and only when the block has a background color).
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--bg" . ($isImg ? "" : " SwiperStyling__group--transp") . "'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($isImg ? $this->_('Background') : $this->_('Transparency')) . "</div>";
		if($isImg) {
			$out .= "<div class='SwiperStyling__ctrls'><span class='SwiperPreview__sublabel'>" . $s->entities($this->_('Normal')) . "</span>";
			$out .= $this->renderBgControls() . "</div>";
			// Optional second color: the background becomes a linear gradient (needs a background color)
			$out .= $colorRow('g', $this->_('Gradient end color'), $this->_('None (solid color)'));
			$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'><label>" . $s->entities($this->_('Gradient angle')) . " <input type='range' class='SwiperPreview__bxgd' min='0' max='360' step='15'><output></output></label></span>";
		}
		$out .= $this->renderBgOpts();
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperStyling__groupreset' data-keys='" . ($isImg ? "c,a,g,gd" : "a") . "'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>\n\n";

		// Shape: padding and corner radius of the box (also for a box that has only a border or a shadow)
		// (not for image elements: no shape group there)
		$resetBg = function($keys) use ($s) {
			return "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperStyling__groupreset' data-keys='$keys'>" . $s->entities($this->_('Reset')) . "</button></div>";
		};
		if(!$isImg) {
			// Form of the box (needs a background color): the options come from SwiperSliderShapes
			$labels = array(
				'pill' => $this->_('Pill'), 'ellipse' => $this->_('Ellipse'), 'circle' => $this->_('Circle'),
				'bubble' => $this->_('Speech bubble left'), 'bubble-r' => $this->_('Speech bubble right'),
				'star5' => $this->_('Star (5 points)'), 'star6' => $this->_('Star (6 points)'), 'heart' => $this->_('Heart'),
				'diamond' => $this->_('Diamond'), 'hexagon' => $this->_('Hexagon'), 'triangle' => $this->_('Triangle'),
				'burst' => $this->_('Burst badge'), 'banner' => $this->_('Banner')
			);
			// Small clickable icons showing the form (black = inactive, blue = active)
			$iconPaths = array(
				'' => '<rect x="3" y="6" width="18" height="12" rx="1"/>',
				'pill' => '<rect x="1" y="7" width="22" height="10" rx="5"/>',
				'ellipse' => '<ellipse cx="12" cy="12" rx="11" ry="7"/>',
				'circle' => '<circle cx="12" cy="12" r="10"/>',
				'bubble' => '<path d="M3 3h18a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H11l-5 5v-5H3a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/>',
				'bubble-r' => '<path d="M3 3h18a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-3v5l-5-5H3a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/>'
			);
			$spSel = "<div class='SwiperShapePick' role='group' aria-label='" . $s->entities($this->_('Form')) . "'><span class='SwiperPreview__sublabel'>" . $s->entities($this->_('Form')) . "</span><div class='SwiperShapePick__btns'>";
			$spSel .= "<button type='button' class='SwiperShapePick__btn' data-sp='' title='" . $s->entities($this->_('No form (box)')) . "' aria-label='" . $s->entities($this->_('No form (box)')) . "' aria-pressed='false'><svg viewBox='0 0 24 24' aria-hidden='true'>" . $iconPaths[''] . "</svg></button>";
			foreach(SwiperSliderShapes::all() as $key => $shape) {
				$label = isset($labels[$key]) ? $labels[$key] : $key;
				if(isset($iconPaths[$key])) $svg = "<svg viewBox='0 0 24 24' aria-hidden='true'>" . $iconPaths[$key] . "</svg>";
				else $svg = "<svg viewBox='0 0 " . $shape['w'] . " " . $shape['h'] . "' preserveAspectRatio='xMidYMid meet' aria-hidden='true'><path d='" . $shape['d'] . "'/></svg>";
				$spSel .= "<button type='button' class='SwiperShapePick__btn' data-sp='" . $s->entities($key) . "' title='" . $s->entities($label) . "' aria-label='" . $s->entities($label) . "' aria-pressed='false'>" . $svg . "</button>";
			}
			$spSel .= "</div><div class='SwiperShapePick__hint' hidden>" . $s->entities($this->_('In this form the text is always centered.')) . "</div></div>";
			$out .= "<div class='SwiperStyling__group SwiperStyling__group--shape'><div class='SwiperStyling__sub'>" . $s->entities($this->_('Shape')) . "</div>" . $spSel . $this->renderBgShape(false, true, 'radius') . $resetBg('r,sp') . "</div>";
			// Padding: an own area (works with or without a form)
			$out .= "<div class='SwiperStyling__group SwiperStyling__group--pad'>" . $this->renderBgShape(false, true, 'padding') . $resetBg('p,px') . "</div>";
			// Zoom: scales the whole element (text, padding, radius, border) in percent
			$out .= "<div class='SwiperStyling__group SwiperStyling__group--zoom'><div class='SwiperStyling__sub'>" . $s->entities($this->_('Zoom')) . "</div>"
				. "<span class='SwiperPreview__bgopts SwiperPreview__always'><label>" . $s->entities($this->_('Size of the whole element')) . " <input type='range' class='SwiperPreview__bxz' min='-100' max='100' step='2'><output></output></label></span>"
				. $resetBg('z') . "</div>";
		}
		if($isImg) {
			// Zoom of an image element (25-500 %): the whole element, with its box, grows; an own area (tab) like for text blocks
			$out .= "<div class='SwiperStyling__group SwiperStyling__group--zoom'><div class='SwiperStyling__sub'>" . $s->entities($this->_('Zoom')) . "</div>"
				. "<span class='SwiperPreview__bgopts SwiperPreview__always'><label>" . $s->entities($this->_('Size of the whole element')) . " <input type='range' class='SwiperPreview__bxz' min='-100' max='100' step='2'><output></output></label></span>"
				. $resetBg('z') . "</div>";
		}

		// Border
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--border'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Border')) . "</div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label>" . $s->entities($this->_('Border width')) . " <input type='range' class='SwiperPreview__bxw' min='0' max='12' step='1'><output></output></label>";
		$out .= "</span>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Border style')) . "</span><select class='SwiperPreview__bxbs'><option value=''>" . $s->entities($this->_('Solid line')) . "</option><option value='dashed'>" . $s->entities($this->_('Dashed')) . "</option><option value='dotted'>" . $s->entities($this->_('Dotted')) . "</option><option value='double'>" . $s->entities($this->_('Double line')) . "</option></select></label>";
		$out .= "</span>";
		$out .= $colorRow('bc', $this->_('Border color'), $this->_('None (text color)'));
		$out .= $resetBg('bw,bc,bs');
		$out .= "</div>";

		// Shadow
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--shadow'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Shadow')) . "</div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Shadow')) . "</span><select class='SwiperPreview__bxsh'><option value=''>" . $s->entities($this->_('No shadow')) . "</option><option value='soft'>" . $s->entities($this->_('Soft shadow')) . "</option><option value='hard'>" . $s->entities($this->_('Hard shadow')) . "</option></select></label>";
		$out .= "<label>" . $s->entities($this->_('Horizontal offset')) . " <input type='range' class='SwiperPreview__bxshx' min='-30' max='30' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Vertical offset')) . " <input type='range' class='SwiperPreview__bxshy' min='-30' max='30' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Blur')) . " <input type='range' class='SwiperPreview__bxshb' min='0' max='60' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Shadow opacity')) . " <input type='range' class='SwiperPreview__bxsa' min='0' max='100' step='5'><output></output></label>";
		$out .= "</span>";
		$out .= $colorRow('sc', $this->_('Shadow color'), $this->_('Black (default)'));
		$out .= $resetBg('sh,sa,sc,sx,sy,sb');
		$out .= "</div>";

		// Text shadow of the whole text block (the shadow of single words is set in the editor)
		if(!$isImg) {
			$out .= "<div class='SwiperStyling__group SwiperStyling__group--textsh'>";
			$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Text shadow')) . "</div>";
			$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
			$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Text shadow')) . "</span><select class='SwiperPreview__bxts'>" .
				"<option value=''>" . $s->entities($this->_('No text shadow')) . "</option>" .
				"<option value='soft'>" . $s->entities($this->_('Soft')) . "</option>" .
				"<option value='hard'>" . $s->entities($this->_('Hard')) . "</option>" .
				"<option value='glow'>" . $s->entities($this->_('Glow')) . "</option>" .
				"<option value='outline'>" . $s->entities($this->_('Outline')) . "</option>" .
				"<option value='lift'>" . $s->entities($this->_('Light edge')) . "</option></select></label>";
			$out .= "<label>" . $s->entities($this->_('Horizontal offset')) . " <input type='range' class='SwiperPreview__bxtsx' min='-20' max='20' step='1'><output></output></label>";
			$out .= "<label>" . $s->entities($this->_('Vertical offset')) . " <input type='range' class='SwiperPreview__bxtsy' min='-20' max='20' step='1'><output></output></label>";
			$out .= "<label>" . $s->entities($this->_('Blur')) . " <input type='range' class='SwiperPreview__bxtsb' min='0' max='40' step='1'><output></output></label>";
			$out .= "<label>" . $s->entities($this->_('Shadow opacity')) . " <input type='range' class='SwiperPreview__bxtsa' min='0' max='100' step='5'><output></output></label>";
			$out .= "</span>";
			$out .= $colorRow('tsc', $this->_('Shadow color'), $this->_('Preset color'));
			$out .= $resetBg('ts,tsx,tsy,tsb,tsa,tsc');
			$out .= "</div>";
		}



		// The icon only exists for text blocks (text shadows are made in the editor)
		if(!$isImg) {
		// Text effects: only the text moves, the box (background, border) stays; starts when the box has appeared (timeline)
		$fxLabels = array(
			'' => $this->_('None'),
			'fly-left' => $this->_('Fly in from the left'),
			'fly-right' => $this->_('Fly in from the right'),
			'fly-up' => $this->_('Fly in from the top'),
			'fly-down' => $this->_('Fly in from the bottom'),
			'wipe-right' => $this->_('Wipe in to the right'),
			'wipe-left' => $this->_('Wipe in to the left'),
			'wipe-down' => $this->_('Wipe in downwards'),
			'wipe-up' => $this->_('Wipe in upwards'),
			'blur' => $this->_('Blur in'),
			'spacing' => $this->_('Letter spacing'),
			'flip-top' => $this->_('Flip down from the top'),
			'flip-bottom' => $this->_('Flip up from the bottom'),
			'zoom-big' => $this->_('Zoom in from large'),
			'zoom-small' => $this->_('Zoom in from small'),
			'skew' => $this->_('Skew in'),
			'rotate' => $this->_('Rotate in'),
			'bounce' => $this->_('Bounce in'),
			'typewriter' => $this->_('Typewriter'),
			'flash' => $this->_('Flash'),
		);
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--textfx'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Text effects')) . "</div>";
		$out .= "<label class='SwiperStyling__shlabel'><span>" . $s->entities($this->_('Text effect')) . "</span><select class='SwiperPreview__txfx'>" . $this->options($fxLabels, '') . "</select></label>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'><label>" . $s->entities($this->_('Effect duration')) . " <input type='range' class='SwiperPreview__txfxt' min='200' max='3000' step='100' value='800'><output></output></label></span>";
		$out .= "<p class='SwiperStyling__hint'>" . $s->entities($this->_('Only the text moves, the box with its background stays. The effect starts when the box has appeared (set in the timeline).')) . "</p>";
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperPreview__txfxplay'>" . $s->entities($this->_('Play effect')) . "</button> <button type='button' class='SwiperPreview__txfxreset'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";

		// Icon above or before the text (the same as the icon of the buttons, without the hover color)
		$out .= "<div class='SwiperStyling__group SwiperStyling__group--icon'>";
		$out .= "<div class='SwiperStyling__sub'>" . $s->entities($this->_('Icon')) . "</div>";
		$out .= "<span class='SwiperIcon' data-empty-label='" . $s->entities($this->_('Icon')) . "'>";
		$out .= "<input type='hidden' class='SwiperIcon__value' value=''>";
		$out .= "<button type='button' class='SwiperIcon__choose' title='" . $s->entities($this->_('Choose icon')) . "'><span class='SwiperIcon__preview'></span><span class='SwiperIcon__label'>" . $s->entities($this->_('Icon')) . "</span></button></span>";
		$out .= "<div class='SwiperStyling__ff SwiperStyling__iconpos'><label>" . $s->entities($this->_('Icon position')) . " <select class='SwiperPreview__bxip' title='" . $s->entities($this->_('Position of the icon')) . "'>" .
			$this->options(array('' => $this->_('Icon above text'), 'below' => $this->_('Icon below text'), 'left' => $this->_('Icon left of text'), 'right' => $this->_('Icon right of text')), '') . "</select></label></div>";
		$out .= "<span class='SwiperPreview__bgopts SwiperPreview__bdopts SwiperPreview__always'>";
		$out .= "<label>" . $s->entities($this->_('Icon size')) . " <input type='range' class='SwiperPreview__bxisz' min='50' max='400' step='10'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Icon spacing')) . " <input type='range' class='SwiperPreview__bxig' min='0' max='40' step='1'><output></output></label>";
		$out .= "<label>" . $s->entities($this->_('Icon line width')) . " <input type='range' class='SwiperPreview__bxiw' min='50' max='200' step='10'><output></output></label>";
		$out .= "</span>";
		$out .= $colorRow('ic', $this->_('Icon color'), $this->_('None (same as text)'));
		$out .= "<div class='SwiperStyling__iconclear'><button type='button' class='SwiperIcon__clear' title='" . $s->entities($this->_('Delete icon')) . "' hidden><svg viewBox='0 0 24 24' width='14' height='14' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><path d='M3 6h18'/><path d='M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/><path d='M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6'/></svg><span>" . $s->entities($this->_('Delete icon')) . "</span></button></div>";
		$out .= "<div class='SwiperStyling__resetrow'><button type='button' class='SwiperStyling__groupreset' data-keys='isz,ig,iw,ic' data-icon='1'>" . $s->entities($this->_('Reset')) . "</button></div>";
		$out .= "</div>";


		}

		$out .= "</div>";
		return $out;
	}

	/**
	 * Timeline controls of one element: start, visible for, in / out animation and animation duration
	 *
	 * @param int|string $id Slide id
	 * @param string $name blk1 ... blk8 or buttons
	 * @param array|null $tl Clean timeline values or null
	 * @return string
	 */
	protected function renderTimeline($id, $name, $tl, $noAnimMobile = false) {
		$s = $this->wire('sanitizer');
		$tl = $tl ?: array('s' => 0, 'd' => 0, 'in' => '', 'out' => '', 't' => 600);
		$base = "swiper_tl_{$id}_{$name}_";
		$anims = array(
			'' => $this->_('None'),
			'fade' => $this->_('Fade'),
			'up' => $this->_('Slide up'),
			'down' => $this->_('Slide down'),
			'left' => $this->_('From left'),
			'right' => $this->_('From right'),
			'zoom' => $this->_('Zoom'),
		);
		$open = ($tl['s'] > 0 || $tl['d'] > 0 || $tl['in'] !== '' || $tl['out'] !== '') ? ' open' : '';
		$out = "<details class='SwiperTl' data-el='" . $s->entities($name) . "'$open>";
		$out .= "<summary><span class='SwiperTl__title'>" . $s->entities($this->_('Timeline')) . "</span>";
		$out .= "<span class='SwiperTl__sum' data-always='" . $s->entities($this->_('Always visible')) . "'></span></summary>";
		$out .= "<div class='SwiperTl__bar' aria-hidden='true'><i></i></div>";
		$out .= "<div class='SwiperTl__fields'>";
		$out .= "<label>" . $s->entities($this->_('Appears after')) . "<span class='SwiperTl__num'><input type='number' name='{$base}s' min='0' max='60' step='0.1' value='" . (float) $tl['s'] . "'><em>s</em></span></label>";
		$out .= "<label>" . $s->entities($this->_('Visible for')) . "<span class='SwiperTl__num'><input type='number' name='{$base}d' min='0' max='120' step='0.1' value='" . (float) $tl['d'] . "' placeholder='0'><em>s</em></span><small>" . $s->entities($this->_('0 = until the end')) . "</small></label>";
		$out .= "<label>" . $s->entities($this->_('Appear effect')) . "<select name='{$base}in'>";
		foreach($anims as $k => $label) $out .= "<option value='$k'" . ($tl['in'] === $k ? ' selected' : '') . ">" . $s->entities($label) . "</option>";
		$out .= "</select></label>";
		$out .= "<label>" . $s->entities($this->_('Disappear effect')) . "<select name='{$base}out'>";
		foreach($anims as $k => $label) $out .= "<option value='$k'" . ($tl['out'] === $k ? ' selected' : '') . ">" . $s->entities($label) . "</option>";
		$out .= "</select></label>";
		$out .= "<label>" . $s->entities($this->_('Effect duration')) . "<span class='SwiperTl__num'><input type='number' name='{$base}t' min='100' max='3000' step='50' value='" . (int) $tl['t'] . "'><em>ms</em></span></label>";
		$out .= "<button type='button' class='SwiperTl__reset SwiperPreview__rowbtn' title='" . $s->entities($this->_('Reset this timeline: appears at once, stays visible, no effects')) . "'><svg class='SwiperPreview__ico' viewBox='0 0 24 24' width='16' height='16' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'><circle cx='12' cy='13' r='8'/><path d='M12 9v4l2.5 2'/><path d='M3 3v5h5'/></svg><span>" . $s->entities($this->_('Reset timeline')) . "</span></button>";
		$out .= "</div>";
		// Mobile view: switch the animation of this element off (only offered when the element has an animation)
		$out .= "<label class='SwiperTl__nom'><input type='checkbox' name='swiper_noanim_{$id}_{$name}' value='1'" . ($noAnimMobile ? " checked" : "") . "> " . $s->entities($this->_('Disable animation')) . "</label>";
		$out .= "<p class='SwiperTl__nomHint description'>" . $s->entities($this->_('Below a screen width of 767px the animation can be turned off to save battery and to avoid stuttering on slower devices.')) . "</p>";
		$out .= "</details>";
		return $out;
	}

	/**
	 * Parse and validate the submitted text backgrounds (JSON like {"headline":{"c":"#000000","a":60,"p":16,"r":8}})
	 *
	 * @param mixed $value
	 * @return array Element name => array(c, a, [p], [r])
	 */
	protected function parseBackgrounds($value) {
		$bgs = array();
		if(!is_string($value) || $value === '') return $bgs;
		$data = json_decode($value, true);
		if(!is_array($data)) return $bgs;
		foreach(SwiperSlide::$layoutElements as $name) {
			if(!isset($data[$name]) || !is_array($data[$name])) continue;
			$d = $data[$name];
			$c = SwiperSliderSanitizer::normalizeColor(isset($d['c']) ? $d['c'] : '');
			$bw = isset($d['bw']) && is_numeric($d['bw']) ? max(0, min(12, (int) round((float) $d['bw']))) : 0;
			$sh = isset($d['sh']) && in_array($d['sh'], array('soft', 'hard'), true) ? $d['sh'] : '';
			$ic = SwiperSliderIcons::clean(isset($d['i']) ? $d['i'] : '');
			$ts = isset($d['ts']) && in_array($d['ts'], array('soft', 'hard', 'glow', 'outline', 'lift'), true) ? $d['ts'] : '';
			$im = isset($d['mw']) || isset($d['mp']) || isset($d['mg']);
			$ics = SwiperSlide::isIconName($name) && isset($d['ics']) && in_array($d['ics'], array('soft', 'hard', 'glow', 'lift'), true) ? $d['ics'] : '';
			$rot = (SwiperSlide::isImageName($name) || SwiperSlide::isIconName($name)) && isset($d['rot']) && is_numeric($d['rot']) ? max(-180, min(180, (int) round((float) $d['rot']))) : 0;
			$zLo = SwiperSlide::isIconName($name) || SwiperSlide::isImageName($name) ? 25 : 50;
			$zHi = SwiperSlide::isIconName($name) || SwiperSlide::isImageName($name) ? 400 : 200;
			$zOk = preg_match('/^blk\d+$/', $name) || SwiperSlide::isIconName($name) || SwiperSlide::isImageName($name);
			$z = $zOk && isset($d['z']) && is_numeric($d['z']) ? max($zLo, min($zHi, (int) round((float) $d['z']))) : 100;
			$zm = $zOk && isset($d['zm']) && is_numeric($d['zm']) ? max($zLo, min($zHi, (int) round((float) $d['zm']))) : 0;
			if($zm === 100) $zm = 0;
			if($c === '' && $bw === 0 && $sh === '' && $ic === '' && $ts === '' && !$im && $ics === '' && $rot === 0 && $z === 100 && $zm === 0) continue;
			$bg = array('a' => 100);
			if($rot !== 0) $bg['rot'] = $rot;
			if($z !== 100) $bg['z'] = $z;
			if($zm !== 0) $bg['zm'] = $zm;
			if(SwiperSlide::isIconName($name)) {
				if(isset($d['ish']) && in_array($d['ish'], array('circle', 'round', 'squircle', 'leaf', 'hex', 'burst'), true)) $bg['ish'] = $d['ish'];
				if(isset($d['pd']) && is_numeric($d['pd'])) $bg['pd'] = max(0, min(40, (int) round((float) $d['pd'])));
			}
			if($ics !== '') {
				// Shadow of the icon of an icon element: preset and optional own values
				$bg['ics'] = $ics;
				foreach(array('icsx' => array(-20, 20), 'icsy' => array(-20, 20), 'icsb' => array(0, 40), 'icsa' => array(0, 100)) as $ik => $ir) {
					if(isset($d[$ik]) && is_numeric($d[$ik])) $bg[$ik] = max($ir[0], min($ir[1], (int) round((float) $d[$ik])));
				}
				$icsc = SwiperSliderSanitizer::normalizeColor(isset($d['icsc']) ? $d['icsc'] : '');
				if($icsc !== '') $bg['icsc'] = $icsc;
			}
			if($im) {
				// Image of the block (Styling > Image): position, width, spacing
				if(isset($d['mp']) && in_array($d['mp'], array('below', 'left', 'right'), true)) $bg['mp'] = $d['mp'];
				if(isset($d['mw']) && is_numeric($d['mw'])) $bg['mw'] = max(5, min(100, (int) round((float) $d['mw'])));
				if(isset($d['mg']) && is_numeric($d['mg'])) $bg['mg'] = max(0, min(60, (int) round((float) $d['mg'])));
			}
			if($c !== '') $bg['c'] = $c;
			if($c !== '' && preg_match('/^blk\d+$/', $name) && isset($d['sp'])) {
				// Shape of the text block (star, heart, speech bubble, ...)
				$sp = SwiperSliderShapes::clean($d['sp']);
				if($sp !== '') $bg['sp'] = $sp;
			}
			if($ts !== '') {
				// Text shadow: preset and optional own values
				$bg['ts'] = $ts;
				if(isset($d['tsx']) && is_numeric($d['tsx'])) $bg['tsx'] = max(-20, min(20, (int) round((float) $d['tsx'])));
				if(isset($d['tsy']) && is_numeric($d['tsy'])) $bg['tsy'] = max(-20, min(20, (int) round((float) $d['tsy'])));
				if(isset($d['tsb']) && is_numeric($d['tsb'])) $bg['tsb'] = max(0, min(40, (int) round((float) $d['tsb'])));
				if(isset($d['tsa']) && is_numeric($d['tsa'])) $bg['tsa'] = max(0, min(100, (int) round((float) $d['tsa'])));
				$tsc = SwiperSliderSanitizer::normalizeColor(isset($d['tsc']) ? $d['tsc'] : '');
				if($tsc !== '') $bg['tsc'] = $tsc;
			}
			if($ic !== '') {
				// Icon above or before the text
				$bg['i'] = $ic;
				if(isset($d['ip']) && in_array($d['ip'], array('below', 'left', 'right', 'before'), true)) $bg['ip'] = $d['ip'] === 'before' ? 'left' : $d['ip'];
				if(isset($d['isz']) && is_numeric($d['isz'])) $bg['isz'] = max(50, min(400, (int) round((float) $d['isz'])));
				if(isset($d['ig']) && is_numeric($d['ig'])) $bg['ig'] = max(0, min(40, (int) round((float) $d['ig'])));
				if(isset($d['iw']) && is_numeric($d['iw'])) $bg['iw'] = max(50, min(200, (int) round((float) $d['iw'])));
				$icc = SwiperSliderSanitizer::normalizeColor(isset($d['ic']) ? $d['ic'] : '');
				if($icc !== '') $bg['ic'] = $icc;
			}
			if(isset($d['a']) && is_numeric($d['a'])) $bg['a'] = max(0, min(100, (int) round((float) $d['a'])));
			if(isset($d['p']) && is_numeric($d['p'])) $bg['p'] = max(0, min(64, (int) round((float) $d['p'])));
			if(isset($d['r']) && is_numeric($d['r'])) $bg['r'] = max(0, min(60, (int) round((float) $d['r'])));
			if(isset($d['px']) && is_numeric($d['px'])) $bg['px'] = max(0, min(96, (int) round((float) $d['px'])));
			if($c !== '') {
				$g = SwiperSliderSanitizer::normalizeColor(isset($d['g']) ? $d['g'] : '');
				if($g !== '') {
					$bg['g'] = $g;
					if(isset($d['gd']) && is_numeric($d['gd'])) $bg['gd'] = max(0, min(360, (int) round((float) $d['gd'])));
				}
			}
			if($bw > 0) {
				$bg['bw'] = $bw;
				if(isset($d['bs']) && in_array($d['bs'], array('dashed', 'dotted', 'double'), true)) $bg['bs'] = $d['bs'];
				$bc = SwiperSliderSanitizer::normalizeColor(isset($d['bc']) ? $d['bc'] : '');
				if($bc !== '') $bg['bc'] = $bc;
			}
			if($sh !== '') {
				$bg['sh'] = $sh;
				if(isset($d['sa']) && is_numeric($d['sa'])) $bg['sa'] = max(0, min(100, (int) round((float) $d['sa'])));
				foreach(array('sx' => array(-30, 30), 'sy' => array(-30, 30), 'sb' => array(0, 60)) as $sk => $sr) {
					if(isset($d[$sk]) && is_numeric($d[$sk])) $bg[$sk] = max($sr[0], min($sr[1], (int) round((float) $d[$sk])));
				}
				$sc = SwiperSliderSanitizer::normalizeColor(isset($d['sc']) ? $d['sc'] : '');
				if($sc !== '') $bg['sc'] = $sc;
			}
			$bgs[$name] = $bg;
		}
		return $bgs;
	}

	/**
	 * Parse and validate the submitted visibility (JSON like {"blk2":{"desktop":true,"mobile":false}})
	 *
	 * @param mixed $value
	 * @return array Element name => array(desktop => 1, mobile => 1), only the flags that are set
	 */
	protected function parseHide($value) {
		$hide = array();
		if(!is_string($value) || $value === '') return $hide;
		$data = json_decode($value, true);
		if(!is_array($data)) return $hide;
		foreach(SwiperSlide::$layoutElements as $name) {
			if(!isset($data[$name]) || !is_array($data[$name])) continue;
			$flags = array();
			if(!empty($data[$name]['desktop'])) $flags['desktop'] = 1;
			if(!empty($data[$name]['mobile'])) $flags['mobile'] = 1;
			if($flags) $hide[$name] = $flags;
		}
		return $hide;
	}

	/**
	 * Parse and validate the submitted mobile text size overrides (JSON like {"headline":60,"text":70})
	 *
	 * @param mixed $value
	 * @return array Element name => percent (30-100)
	 */
	protected function parseFontScales($value) {
		$scales = array();
		if(!is_string($value) || $value === '') return $scales;
		$data = json_decode($value, true);
		if(!is_array($data)) return $scales;
		foreach(SwiperSlide::$layoutElements as $name) {
			if(preg_match('/^btn\d+$/', $name)) continue; // buttons: zoom of the small view instead
			if(isset($data[$name]) && is_numeric($data[$name])) {
				$scales[$name] = max(10, min(100, (int) round((float) $data[$name])));
			}
		}
		return $scales;
	}

	/**
	 * Parse and validate the submitted widths per language
	 *
	 * @param mixed $value JSON: language ID => array(desktop => array(element => width), mobile => ...)
	 * @return array|null
	 */
	protected function parseLayoutLang($value) {
		if(!is_string($value) || $value === '') return null;
		$data = json_decode($value, true);
		if(!is_array($data)) return null;
		$languages = $this->wire()->languages;
		$valid = array();
		if($languages) {
			foreach($languages as $lang) {
				if(!$lang->isDefault()) $valid[(string) $lang->id] = true;
			}
		}
		$out = array();
		foreach($data as $langId => $views) {
			if(!isset($valid[(string) $langId]) || !is_array($views)) continue;
			foreach(array('desktop', 'mobile') as $view) {
				if(empty($views[$view]) || !is_array($views[$view])) continue;
				foreach(SwiperSlide::$layoutElements as $name) {
					if(!isset($views[$view][$name]) || !is_numeric($views[$view][$name])) continue;
					$out[(string) $langId][$view][$name] = round(max(5, min(100, (float) $views[$view][$name])), 1);
				}
			}
		}
		return $out ?: null;
	}

	/**
	 * Parse and validate the submitted per-element layout (JSON)
	 *
	 * @param mixed $value JSON like {"headline":{"x":5,"y":10,"w":60},"text":{...},"buttons":{...}}
	 * @return array|null Valid elements (blk1 ... blk8, buttons), null when there are none
	 */
	protected function parseLayout($value) {
		if(!is_string($value) || $value === '') return null;
		$data = json_decode($value, true);
		if(!is_array($data)) return null;
		$layout = array();
		foreach(SwiperSlide::$layoutElements as $name) {
			if(!isset($data[$name]) || !is_array($data[$name])) continue;
			$b = $data[$name];
			if(!isset($b['x'], $b['y'], $b['w']) || !is_numeric($b['x']) || !is_numeric($b['y']) || !is_numeric($b['w'])) continue;
			$w = max(5, min(100, (float) $b['w']));
			$layout[$name] = array(
				// The frame of a zoomed image/icon may reach over the edge (only its visible part has to stay inside)
				'x' => round(max(-100, min(100, (float) $b['x'])), 1),
				'y' => round(max(-100, min(100, (float) $b['y'])), 1),
				'w' => round($w, 1),
			);
		}
		return $layout ?: null;
	}

	/**
	 * Parse and validate a submitted "x|y|w" value (percent of the slide)
	 *
	 * @param mixed $value
	 * @return array|null
	 */
	protected function parseBox($value) {
		if(!is_string($value) || $value === '') return null;
		$p = explode('|', $value);
		if(count($p) !== 3) return null;
		foreach($p as $n) if(!is_numeric($n)) return null;
		$w = max(5, min(100, (float) $p[2]));
		return array(
			'x' => round(max(-100, min(100, (float) $p[0])), 1),
			'y' => round(max(-100, min(100, (float) $p[1])), 1),
			'w' => round($w, 1),
		);
	}

	/**
	 * Text position, alignment and overlay
	 *
	 * @param SwiperSlide $slide
	 * @param string $id
	 * @return string
	 */
	protected function renderLayoutFields(SwiperSlide $slide, $id) {

		// The overlay setting lives below the preview (see renderPreview())
		return '';
	}

	/**
	 * Optional mobile image: preview, remove checkbox and file input
	 *
	 * @param SwiperSlide $slide
	 * @param string $id
	 * @return string
	 */
	protected function renderMobileField(SwiperSlide $slide, $id) {

		$s = $this->wire()->sanitizer;
		$mobile = $slide->getMobileImage();

		$out = "<div class='SwiperSlideFields__mobile' data-default-label='" . $s->entities($this->_('Default image')) . "' data-drop-label='" . $s->entities($this->_('Drag a new image file into this area to replace the image, or choose a file with the button.')) . "'" .
			" data-replace-name='swiper_replace_" . $s->entities($id) . "' data-replace-label='" . $s->entities($this->_('Replace image')) . "'" .
			" data-replace-title='" . $s->entities($this->_('Choose a new image file. It replaces this image when you save; the file name and all settings of the slide stay.')) . "'>";
		// Image section of the mobile image: a frame of the mobile ratio that can be moved and made smaller (not below MOBILE_MIN_WIDTH px)
		$mRatio = $this->ratioArray($this->option('mobileRatio'));
		$mRect = $slide->cropMobileRect();
		if($mRatio) {
			$out = substr($out, 0, -1) .
				" data-mcrop-ratio='" . $mRatio[0] . ':' . $mRatio[1] . "'" .
				" data-mcrop-min='" . self::MOBILE_MIN_WIDTH . "'" .
				" data-mcrop-url='" . $s->entities($mobile ? (string) ($this->previewImage($mobile, 700)['url'] ?? '') : '') . "'" .
				" data-mcrop-w='" . ($mobile ? (int) $mobile->width : 0) . "' data-mcrop-h='" . ($mobile ? (int) $mobile->height : 0) . "'" .
				" data-mcrop-title='" . $s->entities($this->_('Image section of the mobile image (drag the frame)')) . "'" .
				" data-mcrop-hint='" . $s->entities($this->_('Drag the frame to move it. Drag the corner to make it smaller or larger, the ratio stays. Double-click the frame to use the default section again.')) . "'" .
				" data-mcrop-size='" . $s->entities($this->_('Section width: %1$d px (minimum %2$d px)')) . "'" .
				" data-mcrop-tmin='" . $s->entities($this->_('Smaller is not possible: minimum width %d px.')) . "'" .
				" data-mcrop-tfix='" . $s->entities($this->_('The frame cannot be resized: the image is not wider than the minimum width of %d px.')) . "'" .
				" data-mcrop-tlock='" . $s->entities($this->_('The frame fills the whole image, so it cannot be moved.')) . "'" .
				" data-mcrop-warn='" . $s->entities($this->_('The image is %1$d × %2$d px. Recommended: at least %3$d × %4$d px, otherwise it looks blurred on high-resolution phones.')) . "'>";
			$out .= "<input type='hidden' name='swiper_cropr_$id' class='SwiperMobile__crop' value='" . ($mRect ? $s->entities(round($mRect[0], 2) . ' ' . round($mRect[1], 2) . ' ' . round($mRect[2], 2)) : '') . "'>";
		}
		$out .= "<div class='SwiperSlideFields__label'>" . $s->entities($this->_('Mobile image (optional)')) . "</div>";
		$out .= "<small>" . $s->entities($this->_('Shown on small screens instead of the main image. Leave empty to use the main image everywhere.')) . "</small>";

		// Current mobile image on the left, drop area with the button on the right
		$out .= "<div class='SwiperPicRow'><div class='SwiperMobile__current'>";
		if($mobile) {
			$thumb = '';
			try {
				$thumb = $this->versionedUrl($mobile->width(600));
			} catch(\Exception $e) {
				$thumb = '';
			}
			if($thumb) $out .= "<div><img src='" . $s->entities($thumb) . "' alt='' class='SwiperSlideFields__mobilethumb'></div>";
			// File name, size and dimensions: the same markup as under the main image (between the image and the remove checkbox)
			$mStats = str_replace(' ', '&nbsp;', (string) $mobile->filesizeStr) . ", " . (int) $mobile->width . "&times;" . (int) $mobile->height . " ";
			$out .= "<div class='SwiperMobile__file'><h2 class='InputfieldImageEdit__name'><span>" . $s->entities($mobile->basename(false)) . "</span>." . $s->entities($mobile->ext()) . "</h2>" .
				"<span class='InputfieldImageEdit__info'>$mStats</span></div>";
			$out .= "<label><input type='checkbox' name='swiper_mobile_remove_$id' value='1'> " .
				$s->entities($this->_('Remove mobile image')) . "</label>";
		}
		$out .= "</div>";

		// The file input is created by JavaScript when the button is clicked or a file is dropped. The core upload script
		// uses the FIRST input[type=file] inside the field as its upload input, so a real file input
		// inside a slide would take over the "Choose files" button of the whole field.
		$out .= "<div class='SwiperMobile__pick SwiperReplace'><p class='SwiperReplace__hint'>" . $s->entities($this->_('Drag a new mobile image into this area, or choose a file with the button.')) . "</p>" .
			"<button type='button' class='ui-button ui-widget ui-corner-all SwiperMobile__choose' " .
			"data-name='swiper_mobile_$id' title='" . $s->entities(sprintf($this->_('Recommended: at least %d px wide'), self::MOBILE_MIN_WIDTH)) . "'><span class='ui-button-text'>" . $s->entities($this->_('Choose mobile image')) . "</span></button> " .
			"<span class='SwiperMobile__filename SwiperReplace__filename'></span>" .
			"<small class='SwiperMobile__hint'>" . $s->entities(sprintf($this->_('Recommended: at least %d px wide (for Retina phones). Must be a real image file.'), self::MOBILE_MIN_WIDTH)) . "</small></div></div>";

		// Alt text of the mobile image (one input per language), shown as soon as there is a mobile image
		$langs = $this->languageList();
		$multi = count($langs) > 1;
		$out .= "<div class='SwiperMobile__alt'" . ($mobile ? '' : ' hidden') . "><div class='SwiperSlideFields__label'>" . $s->entities($this->_('Alt text of the mobile image (image description)')) . "</div>";
		foreach($langs as $li => $lang) {
			$lid = (string) ($lang ? (int) $lang->id : 0);
			$val = $mobile ? (string) ($lang ? $mobile->description($lang) : $mobile->description) : '';
			$out .= "<div class='SwiperImage__lang'" . ($multi ? " data-lang='$lid'" . ($li > 0 ? ' hidden' : '') : '') . ">";
			if($multi && $lang) $out .= "<span class='SwiperImage__langname'>" . $s->entities($lang->get('title|name')) . "</span>";
			$out .= "<input type='text' class='SwiperSlideFields__input' name='swiper_mobile_alt_{$id}_{$lid}' value='" . $s->entities($val) . "' maxlength='1024' autocomplete='off'></div>";
		}
		$out .= "<small>" . $s->entities($this->_('Read by screen readers on small screens. Leave empty to use the description of the main image.')) . "</small></div>";
		$out .= "</div>";
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Processing
	 * ---------------------------------------------------------------- */

	/**
	 * Process the extra fields of one slide
	 *
	 * @param WireInputData $input
	 * @param Pagefile $pagefile
	 * @param int $n
	 * @return bool
	 */
	protected function ___processInputFile(WireInputData $input, Pagefile $pagefile, $n) {

		$changed = parent::___processInputFile($input, $pagefile, $n);

		if(!$pagefile instanceof SwiperSlide || $pagefile->isAuxFile()) return $changed;
		if(!$this->value->has($pagefile)) return $changed; // deleted by the parent call

		$id = $this->pagefileId($pagefile);

		// The settings of the slide may arrive packed in one field (JSON), see InputfieldSwiperSlider.js
		$packKey = "swiper_pack_$id";
		if($input->$packKey !== null) $this->unpackFields($input, (string) $input->$packKey, $id);

		// Skip slides whose fields were not part of the form (e.g. AJAX requests)
		$present = "swiper_present_$id";
		if($input->$present === null) return $changed;

		$s = $this->wire()->sanitizer;
		$old = $pagefile->slideData();
		$new = $old;

		// Published
		$pubKey = "swiper_published_$id";
		if($input->{"swiper_pubmark_$id"} !== null) $new['published'] = $input->$pubKey ? 1 : 0;

		// Text blocks (rich text), per language
		foreach($this->languageList() as $lang) {
			if(!$this->isEditableLanguage($lang)) continue;
			$suffix = $this->langSuffix($lang);
			for($b = 1; $b <= $this->blockCount(); $b++) {
				$bKey = "swiper_blk{$b}{$suffix}_$id";
				if($input->$bKey !== null) {
					$this->setOrUnset($new, SwiperSliderLang::key(SwiperSlide::blockName($b), $lang), SwiperSliderSanitizer::cleanHtml((string) $input->$bKey));
				}
			}
		}
		// Slides saved before the text blocks: headline and text became blocks 1 and 2, drop the old values
		foreach(array_keys($new) as $k) {
			if(preg_match('/^(headline|text)\d*$/', $k)) unset($new[$k]);
		}

		// Layout
		$posKey = "swiper_pos_$id";
		if(in_array($input->$posKey, SwiperSlide::$textPositions, true)) $new['textPosition'] = $input->$posKey;
		// Text alignment per element (text blocks and buttons)
		$aligns = isset($new['align']) && is_array($new['align']) ? $new['align'] : array();
		foreach(SwiperSlide::$layoutElements as $el) {
			$v = $input->{"swiper_alignel_{$id}_{$el}"};
			if($v !== null && in_array($v, SwiperSlide::$textAligns, true)) $aligns[$el] = $v;
		}
		unset($aligns['buttons']); // old shared setting of all buttons
		if($aligns) $new['align'] = $aligns;
		else unset($new['align']);
		// Own alignment on small screens (empty = like on the desktop)
		$alignsM = isset($new['alignM']) && is_array($new['alignM']) ? $new['alignM'] : array();
		foreach(SwiperSlide::$layoutElements as $el) {
			$v = $input->{"swiper_alignm_{$id}_{$el}"};
			if($v === null) continue;
			if(in_array($v, SwiperSlide::$textAligns, true)) $alignsM[$el] = $v;
			else unset($alignsM[$el]);
		}
		if($alignsM) $new['alignM'] = $alignsM;
		else unset($new['alignM']);
		// Full width of a button on small screens (on / off) and its height setting (-100 ... 100, 0 = default)
		$fullM = isset($new['btnFullM']) && is_array($new['btnFullM']) ? $new['btnFullM'] : array();
		$fullH = isset($new['btnFullH']) && is_array($new['btnFullH']) ? $new['btnFullH'] : array();
		foreach(SwiperSlide::$layoutElements as $el) {
			if(!SwiperSlide::isButtonName($el)) continue;
			$v = $input->{"swiper_btnfull_{$id}_{$el}"};
			if($v !== null) {
				if((string) $v === '1') $fullM[$el] = 1;
				else unset($fullM[$el]);
			}
			$h = $input->{"swiper_btnfullh_{$id}_{$el}"};
			if($h !== null) {
				$h = max(-100, min(100, (int) $h));
				if($h !== 0) $fullH[$el] = $h;
				else unset($fullH[$el]);
			}
		}
		if($fullM) $new['btnFullM'] = $fullM;
		else unset($new['btnFullM']);
		if($fullH) $new['btnFullH'] = $fullH;
		else unset($new['btnFullH']);
		$overlayKey = "swiper_overlay_$id";
		if($input->$overlayKey !== null) $new['overlay'] = max(0, min(80, (int) $input->$overlayKey));

		// Free position of the text block (drag & drop preview), desktop and mobile
		$boxKey = "swiper_box_$id";
		if($input->$boxKey !== null) {
			$box = $this->parseBox($input->$boxKey);
			if($box) $new['textBox'] = $box;
			else unset($new['textBox']);
		}
		$boxMobileKey = "swiper_boxm_$id";
		if($input->$boxMobileKey !== null) {
			$box = $this->parseBox($input->$boxMobileKey);
			if($box) $new['textBoxMobile'] = $box;
			else unset($new['textBoxMobile']);
		}
		// Own section of the main image on small screens (top and left of the focus point in percent)
		$cropKey = "swiper_cropm_$id";
		if($input->$cropKey !== null) {
			if(preg_match('/^\s*(\d{1,3})\s+(\d{1,3})\s*$/', (string) $input->$cropKey, $m)) {
				$new['cropMobile'] = array(min(100, (int) $m[1]), min(100, (int) $m[2]));
			} else {
				unset($new['cropMobile']);
			}
		}
		// Own section of the separate mobile image: left, top and width of the frame in percent of the image
		$cropRKey = "swiper_cropr_$id";
		if($input->$cropRKey !== null) {
			if(preg_match('/^\s*(\d{1,3}(?:\.\d+)?)\s+(\d{1,3}(?:\.\d+)?)\s+(\d{1,3}(?:\.\d+)?)\s*$/', (string) $input->$cropRKey, $m)) {
				$new['cropMobileRect'] = array(min(100, (float) $m[1]), min(100, (float) $m[2]), max(1, min(100, (float) $m[3])));
			} else {
				unset($new['cropMobileRect']);
			}
		}
		// Separate positions of headline, text and buttons (replace the single block position)
		$layoutKey = "swiper_layout_$id";
		if($input->$layoutKey !== null) {
			$layout = $this->parseLayout($input->$layoutKey);
			if($layout) $new['layout'] = $layout;
			else unset($new['layout']);
		}
		$layoutMobileKey = "swiper_layoutm_$id";
		if($input->$layoutMobileKey !== null) {
			$layout = $this->parseLayout($input->$layoutMobileKey);
			if($layout) $new['layoutMobile'] = $layout;
			else unset($new['layoutMobile']);
		}
		// Widths per language
		$layoutLangKey = "swiper_layoutl_$id";
		if($input->$layoutLangKey !== null) {
			$byLang = $this->parseLayoutLang($input->$layoutLangKey);
			if($byLang) $new['layoutLang'] = $byLang;
			else unset($new['layoutLang']);
		}
		if(empty($new['layout'])) unset($new['layout'], $new['layoutMobile'], $new['layoutLang']); // a mobile layout needs a desktop layout
		else unset($new['textBox'], $new['textBoxMobile']);

		// A mobile position needs a desktop position, otherwise the desktop layout would change
		if(!empty($new['textBoxMobile']) && empty($new['textBox'])) {
			$new['textBox'] = $pagefile->legacyBox(isset($new['textPosition']) ? $new['textPosition'] : null);
		}

		// Mobile text size overrides per element
		$scaleKey = "swiper_fontscale_$id";
		if($input->$scaleKey !== null) {
			$scales = $this->parseFontScales($input->$scaleKey);
			if($scales) $new['fontScale'] = $scales;
			else unset($new['fontScale']);
		}

		// Text effects of the text blocks (Styling > Text effects)
		$fxKey = "swiper_txfx_$id";
		if($input->$fxKey !== null) {
			$fx = json_decode((string) $input->$fxKey, true);
			$clean = array();
			if(is_array($fx)) foreach($fx as $el => $d) {
				if(!is_string($el) || !preg_match('/^blk[1-8]$/', $el) || !is_array($d)) continue;
				if(empty($d['fx']) || !in_array($d['fx'], SwiperSlide::$textFxAnims, true)) continue;
				$t = isset($d['t']) && is_numeric($d['t']) ? (int) (round(max(200, min(3000, (float) $d['t'])) / 100) * 100) : 800;
				$clean[$el] = array('fx' => $d['fx'], 't' => $t);
			}
			if($clean) $new['txFx'] = $clean;
			else unset($new['txFx']);
		}

		// Line height and letter spacing of the text blocks on small screens (mtype); the old values for all screens are dropped
		unset($new['desktopType']);
		foreach(array('swiper_mtype_' => 'mobileType') as $prefix => $dataKey) {
			$mtypeKey = $prefix . $id;
			if($input->$mtypeKey === null) continue;
			$data = json_decode((string) $input->$mtypeKey, true);
			$mt = array();
			if(is_array($data)) {
				foreach(SwiperSlide::$layoutElements as $name) {
					if(SwiperSlide::isButtonName($name) || !isset($data[$name]) || !is_array($data[$name])) continue;
					$row = array();
					if(isset($data[$name]['lh']) && is_numeric($data[$name]['lh'])) $row['lh'] = round(max(0.8, min(3, (float) $data[$name]['lh'])), 2);
					if(isset($data[$name]['ls']) && is_numeric($data[$name]['ls'])) $row['ls'] = round(max(-0.2, min(0.5, (float) $data[$name]['ls'])), 3);
					if($row) $mt[$name] = $row;
				}
			}
			if($mt) $new[$dataKey] = $mt;
			else unset($new[$dataKey]);
		}

		// Layer order of the elements (JSON list of names, back to front)
		$zKey = "swiper_zorder_$id";
		if($input->$zKey !== null) {
			$zl = json_decode((string) $input->$zKey, true);
			$zout = array();
			if(is_array($zl)) {
				foreach($zl as $zn) if(is_string($zn) && in_array($zn, SwiperSlide::$layoutElements, true) && !in_array($zn, $zout, true)) $zout[] = $zn;
			}
			if($zout) $new['zOrder'] = $zout;
			else unset($new['zOrder']);
		}

		// Button size on small screens (percent), empty = like the desktop
		$sizeMKey = "swiper_btnsizem_$id";
		if($input->$sizeMKey !== null) {
			$sizeM = trim((string) $input->$sizeMKey);
			if(is_numeric($sizeM)) $new['btnSizeM'] = max(10, min(400, (int) round((float) $sizeM)));
			else unset($new['btnSizeM']);
		}

		// Button size (percent)
		$sizeKey = "swiper_btnsize_$id";
		if($input->$sizeKey !== null) {
			$size = (string) $input->$sizeKey;
			if(is_numeric($size) && (int) $size !== 100) $new['btnSize'] = max(10, min(400, (int) round((float) $size)));
			else unset($new['btnSize']);
		}

		// Elements hidden on desktop or mobile
		$hideKey = "swiper_hide_$id";
		if($input->$hideKey !== null) {
			$hide = $this->parseHide($input->$hideKey);
			if($hide) $new['hide'] = $hide;
			else unset($new['hide']);
		}

		// Text backgrounds per element
		$bgKey = "swiper_bg_$id";
		if($input->$bgKey !== null) {
			$bgs = $this->parseBackgrounds($input->$bgKey);
			if($bgs) $new['bg'] = $bgs;
			else unset($new['bg']);
		}

		// Timeline (appear / disappear) per element
		$timeline = isset($new['timeline']) && is_array($new['timeline']) ? $new['timeline'] : array();
		foreach(SwiperSlide::$layoutElements as $el) {
			$k = "swiper_tl_{$id}_{$el}_";
			if($input->{$k . 's'} === null) continue; // element not shown in the form: keep the saved values
			$tl = SwiperSlide::cleanTimeline(array(
				's' => $input->{$k . 's'}, 'd' => $input->{$k . 'd'}, 'in' => $input->{$k . 'in'},
				'out' => $input->{$k . 'out'}, 't' => $input->{$k . 't'},
			));
			if($tl) $timeline[$el] = $tl;
			else unset($timeline[$el]);
		}
		unset($timeline['buttons']); // old shared setting of all buttons
		if($timeline) $new['timeline'] = $timeline;
		else unset($new['timeline']);

		// Animation switched off on mobile (only elements that have an animation)
		if($input->{"swiper_noanim_present_$id"} !== null) {
			$off = array();
			foreach(SwiperSlide::$layoutElements as $el) {
				if($input->{"swiper_noanim_{$id}_{$el}"} && isset($timeline[$el])) $off[] = $el;
			}
			if($off) $new['noAnimM'] = $off;
			else unset($new['noAnimM']);
			if($input->{"swiper_noanimall_$id"}) $new['noAnimMAll'] = 1;
			else unset($new['noAnimMAll']);
		}

		// Icons (elements ico1 ... ico20)
		if($input->{"swiper_ico_present_$id"} !== null) {
			$icoKey = "swiper_ico_$id";
			$irows = $input->$icoKey;
			if(empty($irows) && isset($_POST[$icoKey]) && is_array($_POST[$icoKey])) $irows = $_POST[$icoKey];
			$icons = array();
			if(is_array($irows)) {
				foreach($irows as $n => $row) {
					$n = (int) $n;
					if($n < 1 || $n > SwiperSlide::MAX_ICONS || !is_array($row)) continue;
					$icon = SwiperSliderIcons::clean(isset($row['icon']) ? $row['icon'] : '');
					if($icon === '') continue; // an icon without a choice is not saved
					$d = array('icon' => $icon);
					// CSS classes of its own: the look comes from these classes only (no color, no line width)
					$cssClass = SwiperSliderButton::cleanClasses(isset($row['class']) ? $row['class'] : '');
					if($cssClass !== '') $d['class'] = $cssClass;
					$color = empty($row['textcolor']) && $cssClass === '' ? SwiperSliderSanitizer::normalizeColor(isset($row['color']) ? $row['color'] : '') : '';
					if($color !== '') $d['color'] = $color;
					$sw = isset($row['sw']) && is_numeric($row['sw']) ? max(0.5, min(4, round((float) $row['sw'] * 4) / 4)) : 2.0;
					if($sw != 2.0 && $cssClass === '') $d['sw'] = $sw;
					// Optional link: URL per language or a page, like the link of a button
					$d['linkType'] = isset($row['linkType']) && $row['linkType'] === 'page' ? 'page' : 'url';
					$pageId = isset($row['pageId']) ? (int) $row['pageId'] : 0;
					if($pageId > 0) $d['pageId'] = $pageId;
					$urlRemoved = false;
					foreach($this->languageList() as $lang) {
						$formKey = 'url' . $this->langSuffix($lang);
						if(!isset($row[$formKey])) continue;
						$raw = trim((string) $row[$formKey]);
						if($raw === '') continue;
						$u = SwiperSliderSanitizer::cleanUrl($raw);
						if($u === '') { $urlRemoved = true; continue; }
						$d[SwiperSliderLang::key('url', $lang)] = $u;
					}
					if($urlRemoved) {
						$this->flagArea('icons', $id);
						$this->warning($this->_('An icon link was removed because its protocol is not allowed (allowed: http, https, mailto, tel).'));
					}
					if(isset($row['target']) && $row['target'] === '_blank') $d['target'] = '_blank';
					$alt = isset($row['alt']) ? trim($s->text((string) $row['alt'])) : '';
					if($alt !== '') $d['alt'] = $alt;
					$icons[$n] = $d;
				}
			}
			ksort($icons);
			if($icons) $new['icons'] = $icons;
			else unset($new['icons']);
			// Settings of icons that do not exist (the form has a settings row for every possible icon) are not kept
			foreach(array('timeline', 'align', 'alignM', 'btnFullM', 'hide', 'layout', 'layoutMobile', 'fontScale', 'bg') as $k) {
				if(!isset($new[$k]) || !is_array($new[$k])) continue;
				foreach(array_keys($new[$k]) as $el) {
					if(SwiperSlide::isIconName($el) && !isset($icons[(int) substr($el, 3)])) unset($new[$k][$el]);
				}
				if(!$new[$k]) unset($new[$k]);
			}
			if(!empty($new['layoutLang']) && is_array($new['layoutLang'])) {
				foreach($new['layoutLang'] as $lid => $views) {
					foreach($views as $view => $els) {
						foreach(array_keys($els) as $el) {
							if(SwiperSlide::isIconName($el) && !isset($icons[(int) substr($el, 3)])) unset($new['layoutLang'][$lid][$view][$el]);
						}
						if(empty($new['layoutLang'][$lid][$view])) unset($new['layoutLang'][$lid][$view]);
					}
					if(empty($new['layoutLang'][$lid])) unset($new['layoutLang'][$lid]);
				}
				if(empty($new['layoutLang'])) unset($new['layoutLang']);
			}
			foreach(array('zOrder', 'noAnimM') as $k) {
				if(empty($new[$k]) || !is_array($new[$k])) continue;
				$new[$k] = array_values(array_filter($new[$k], function($el) use ($icons) { return !SwiperSlide::isIconName($el) || isset($icons[(int) substr($el, 3)]); }));
				if(!$new[$k]) unset($new[$k]);
			}
		}

		// Buttons
		$btnPresent = "swiper_btn_present_$id";
		if($input->$btnPresent !== null) {
			$btnKey = "swiper_btn_$id";
			$rows = $input->$btnKey;
			// WireInputData may drop nested arrays; fall back to the raw POST data (sanitized below)
			if(empty($rows) && isset($_POST[$btnKey]) && is_array($_POST[$btnKey])) $rows = $_POST[$btnKey];
			$this->curId = $id;
			$buttons = $this->processButtons($rows);
			if($buttons) $new['buttons'] = $buttons;
			else unset($new['buttons']);
			// Settings of buttons that do not exist (the form has a settings row for every possible button) are not kept
			$count = isset($new['buttons']) ? count($new['buttons']) : 0;
			foreach(array('timeline', 'align', 'alignM', 'btnFullM', 'btnFullH', 'hide', 'layout', 'layoutMobile', 'fontScale') as $k) {
				if(!isset($new[$k]) || !is_array($new[$k])) continue;
				foreach(array_keys($new[$k]) as $el) {
					if(SwiperSlide::isButtonName($el) && (int) substr($el, 3) > $count) unset($new[$k][$el]);
				}
				if(!$new[$k]) unset($new[$k]);
			}
			if(!empty($new['layoutLang']) && is_array($new['layoutLang'])) {
				foreach($new['layoutLang'] as $lid => $views) {
					foreach($views as $view => $els) {
						foreach(array_keys($els) as $el) {
							if(SwiperSlide::isButtonName($el) && (int) substr($el, 3) > $count) unset($new['layoutLang'][$lid][$view][$el]);
						}
						if(empty($new['layoutLang'][$lid][$view])) unset($new['layoutLang'][$lid][$view]);
					}
					if(empty($new['layoutLang'][$lid])) unset($new['layoutLang'][$lid]);
				}
				if(!$new['layoutLang']) unset($new['layoutLang']);
			}
			// The colors now belong to every button: drop the old slide-level values
			unset($new['btnText'], $new['btnTextHover'], $new['btnBgHover']);
			if(isset($new['bg']) && is_array($new['bg'])) {
				unset($new['bg']['buttons']);
				if(!$new['bg']) unset($new['bg']);
			}
		}

		// Images: alt text and removal per block and language (uploading happens in processInput)
		$blockImg = isset($new['blockImg']) && is_array($new['blockImg']) ? $new['blockImg'] : array();
		$blockAlt = isset($new['blockImgAlt']) && is_array($new['blockImgAlt']) ? $new['blockImgAlt'] : array();
		for($b = 1; $b <= SwiperSlide::MAX_IMAGES; $b++) {
			$bn = SwiperSlide::imageName($b);
			foreach($this->languageList() as $lang) {
				if(!$this->isEditableLanguage($lang)) continue;
				$lid = (string) ($lang ? (int) $lang->id : 0);
				$altKey = "swiper_ialt_{$id}_{$b}_{$lid}";
				if($input->$altKey !== null) {
					$alt = trim($s->text((string) $input->$altKey, array('maxLength' => 300)));
					if($alt !== '') $blockAlt[$bn][$lid] = $alt;
					else unset($blockAlt[$bn][$lid]);
				}
				$rmKey = "swiper_img_remove_{$id}_{$b}_{$lid}";
				if($input->$rmKey && !empty($blockImg[$bn][$lid])) {
					$file = $pagefile->pagefiles ? $pagefile->pagefiles->getFile((string) $blockImg[$bn][$lid]) : null;
					if($file instanceof SwiperSlide && $file->filedata('role') === SwiperSlide::ROLE_BLOCKIMG) parent::___processInputDeleteFile($file);
					unset($blockImg[$bn][$lid]);
				}
			}
			if(isset($blockImg[$bn]) && !$blockImg[$bn]) unset($blockImg[$bn]);
			if(isset($blockAlt[$bn]) && !$blockAlt[$bn]) unset($blockAlt[$bn]);
		}
		// CSS class(es) of the text blocks (the same in all languages); with a class the look comes from the class only
		$blockClass = isset($new['blockClass']) && is_array($new['blockClass']) ? $new['blockClass'] : array();
		for($b = 1; $b <= SwiperSlide::MAX_BLOCKS; $b++) {
			$bcKey = "swiper_bcls_{$id}_{$b}";
			if($input->$bcKey === null) continue;
			$cls = SwiperSliderButton::cleanClasses((string) $input->$bcKey);
			if($cls !== '') $blockClass[SwiperSlide::blockName($b)] = $cls;
			else unset($blockClass[SwiperSlide::blockName($b)]);
		}
		if($blockClass) $new['blockClass'] = $blockClass; else unset($new['blockClass']);

		// CSS class(es) of an image (the same in all languages); with a class the look comes from the class only
		$imgClass = isset($new['blockImgClass']) && is_array($new['blockImgClass']) ? $new['blockImgClass'] : array();
		for($b = 1; $b <= SwiperSlide::MAX_IMAGES; $b++) {
			$bn = SwiperSlide::imageName($b);
			$clsKey = "swiper_icls_{$id}_{$b}";
			if($input->$clsKey === null) continue;
			$cls = SwiperSliderButton::cleanClasses((string) $input->$clsKey);
			if($cls !== '' && isset($blockImg[$bn])) $imgClass[$bn] = $cls;
			else unset($imgClass[$bn]);
		}
		foreach(array_keys($imgClass) as $bn) if(!isset($blockImg[$bn])) unset($imgClass[$bn]);
		if($imgClass) $new['blockImgClass'] = $imgClass; else unset($new['blockImgClass']);
		if($blockImg) $new['blockImg'] = $blockImg; else unset($new['blockImg']);
		if($blockAlt) $new['blockImgAlt'] = $blockAlt; else unset($new['blockImgAlt']);

		// Mobile image removal (uploading a new one happens in processInput)
		$removeKey = "swiper_mobile_remove_$id";
		if($input->$removeKey) {
			$mobile = $pagefile->getMobileImage();
			if($mobile) $this->processInputDeleteFile($mobile);
			unset($new['mobileImage']);
		}


		if($new != $old) {
			// Values that are gone must be removed explicitly: setting an array does not reliably remove the keys that are missing in it
			foreach(array_keys(array_diff_key($old, $new)) as $removedKey) $pagefile->filedata(false, $removedKey);
			$pagefile->filedata($new);
			$changed = true;
		}

		return $changed;
	}

	/**
	 * Unpack the settings of a slide that were sent as one JSON field: name => value, names like "a[1][b]" become arrays.
	 * The values are set as if they had been submitted as single fields (also in $_POST for the nested arrays).
	 *
	 * @param WireInputData $input
	 * @param string $json
	 * @param string $id Slide id (only names of this slide are accepted)
	 */
	protected function unpackFields(WireInputData $input, $json, $id) {
		$data = json_decode($json, true);
		if(!is_array($data)) return;
		$arrays = array();
		foreach($data as $name => $value) {
			$name = (string) $name;
			if(strpos($name, 'swiper_') !== 0 || strpos($name, $id) === false || !is_scalar($value)) continue;
			$value = (string) $value;
			$pos = strpos($name, '[');
			if($pos === false) {
				$input->set($name, $value);
				continue;
			}
			$base = substr($name, 0, $pos);
			if(!preg_match_all('/\[([^\]]*)\]/', substr($name, $pos), $m) || !$m[1]) continue;
			if(!isset($arrays[$base])) $arrays[$base] = array();
			$ref = &$arrays[$base];
			foreach($m[1] as $key) {
				if(!isset($ref[$key]) || !is_array($ref[$key])) $ref[$key] = array();
				$ref = &$ref[$key];
			}
			$ref = $value;
			unset($ref);
		}
		foreach($arrays as $base => $arr) {
			$input->set($base, $arr);
			$_POST[$base] = $arr;
		}
	}

	/** @var string Slide whose input is being processed (for the area markers) */
	protected $curId = '';

	/**
	 * Remember that something in an area of a slide (texts, images, buttons, slide) had a problem when saving: after the page is
	 * shown again the tab of that area carries a red mark and the first one is opened.
	 *
	 * @param string $area texts, images, buttons or slide
	 * @param string $id Slide id
	 */
	protected function flagArea($area, $id) {
		$session = $this->wire()->session;
		if(!$session || $id === '' || $id === null) return;
		$all = $session->getFor('SwiperSlider', 'areaIssues');
		if(!is_array($all)) $all = array();
		$all[(string) $id][$area] = 1;
		$session->setFor('SwiperSlider', 'areaIssues', $all);
	}

	/**
	 * Areas with a problem from the last save of a slide (read once)
	 *
	 * @param string $id
	 * @return array Area => 1
	 */
	protected function takeAreaIssues($id) {
		$session = $this->wire()->session;
		if(!$session) return array();
		$all = $session->getFor('SwiperSlider', 'areaIssues');
		if(!is_array($all) || empty($all[(string) $id])) return array();
		$out = $all[(string) $id];
		unset($all[(string) $id]);
		$session->setFor('SwiperSlider', 'areaIssues', $all);
		return $out;
	}

	/**
	 * Sanitize the submitted buttons
	 *
	 * @param mixed $rows Submitted array (index => fields)
	 * @return array
	 */
	protected function processButtons($rows) {

		if(!is_array($rows)) return array();

		$s = $this->wire()->sanitizer;
		$max = (int) $this->option('maxButtons');
		$buttons = array();

		foreach($rows as $row) {
			if(!is_array($row)) continue;
			if($max > 0 && count($buttons) >= $max) {
				$this->flagArea('buttons', $this->curId);
				$this->warning(sprintf($this->_('Only %d buttons per slide are allowed, the rest was ignored.'), $max));
				break;
			}

			$button = array();
			$hasLabel = false;
			foreach($this->languageList() as $lang) {
				$formKey = 'label' . $this->langSuffix($lang);
				if(!isset($row[$formKey])) continue;
				$label = $s->text((string) $row[$formKey]);
				if($label !== '') {
					$button[SwiperSliderLang::key('label', $lang)] = $label;
					$hasLabel = true;
				}
			}

			// Label of the mobile view per language (empty = the normal label)
			foreach($this->languageList() as $lang) {
				$formKey = 'labelm' . $this->langSuffix($lang);
				if(!isset($row[$formKey])) continue;
				$labelM = $s->text((string) $row[$formKey]);
				if($labelM !== '') $button[SwiperSliderLang::key('labelM', $lang)] = $labelM;
			}

			$linkType = isset($row['linkType']) && $row['linkType'] === 'page' ? 'page' : 'url';
			$pageId = isset($row['pageId']) ? (int) $row['pageId'] : 0;

			// URL per language
			$hasUrl = false;
			$urlRemoved = false;
			foreach($this->languageList() as $lang) {
				$formKey = 'url' . $this->langSuffix($lang);
				if(!isset($row[$formKey])) continue;
				$raw = trim((string) $row[$formKey]);
				if($raw === '') continue;
				$url = SwiperSliderSanitizer::cleanUrl($raw);
				if($url === '') {
					$urlRemoved = true;
					continue;
				}
				$button[SwiperSliderLang::key('url', $lang)] = $url;
				$hasUrl = true;
			}
			if($urlRemoved) {
				$this->flagArea('buttons', $this->curId);
				$this->warning($this->_('A button URL was removed because its protocol is not allowed (allowed: http, https, mailto, tel).'));
			}

			// Drop empty rows
			if(!$hasLabel && !$hasUrl && $pageId < 1) continue;

			$button['linkType'] = $linkType;
			$button['pageId'] = max(0, $pageId);
			$button['target'] = isset($row['target']) && $row['target'] === '_blank' ? '_blank' : '_self';
			$cssClass = SwiperSliderButton::cleanClasses(isset($row['class']) ? $row['class'] : '');
			if($cssClass !== '') $button['class'] = $cssClass;
			$icon = SwiperSliderIcons::clean(isset($row['icon']) ? $row['icon'] : '');
			if($icon !== '') {
				$button['icon'] = $icon;
				$button['iconPos'] = isset($row['iconPos']) && $row['iconPos'] === 'after' ? 'after' : 'before';
			}

			// Own colors, padding and radius of this button
			foreach(array('bg', 'fg', 'fgH', 'bgH', 'bdC', 'bdH', 'shC', 'bgG', 'icC', 'icH', 'tsC', 'icsC') as $ck) {
				$c = SwiperSliderSanitizer::normalizeColor(isset($row[$ck]) ? (string) $row[$ck] : '');
				if($c !== '') $button[$ck] = $c;
			}
			if(isset($row['sp']) && in_array($row['sp'], array('pill', 'chev', 'notl', 'notr'), true)) $button['sp'] = $row['sp'];
			$ff = isset($row['ff']) ? trim(str_replace('"', "'", (string) $row['ff'])) : '';
			if($ff !== '' && strlen($ff) <= 120 && preg_match("/^[A-Za-z0-9 ,'_\\-]+$/", $ff)) $button['ff'] = $ff;
			if(isset($row['fw']) && in_array((string) $row['fw'], array('400', '500', '600', '700', '800'), true)) $button['fw'] = (string) $row['fw'];
			if(isset($row['tt']) && $row['tt'] === 'uppercase') $button['tt'] = 'uppercase';
			if(isset($row['sh']) && in_array($row['sh'], array('soft', 'hard'), true)) $button['sh'] = $row['sh'];
			if(isset($row['ts']) && in_array($row['ts'], array('soft', 'hard', 'glow', 'outline', 'lift'), true)) $button['ts'] = $row['ts'];
			if(isset($row['bdS']) && in_array($row['bdS'], array('dashed', 'dotted', 'double'), true)) $button['bdS'] = $row['bdS'];
			if($icon !== '' && isset($row['ics']) && in_array($row['ics'], array('soft', 'hard', 'glow', 'lift'), true)) {
				$button['ics'] = $row['ics'];
				foreach(array('icsx' => array(-20, 20), 'icsy' => array(-20, 20), 'icsb' => array(0, 40), 'icsa' => array(0, 100)) as $ik => $ir) {
					if(isset($row[$ik]) && $row[$ik] !== '' && is_numeric($row[$ik])) $button[$ik] = max($ir[0], min($ir[1], (int) $row[$ik]));
				}
			}
			if($icon !== '' && isset($row['ia']) && in_array($row['ia'], SwiperSliderButton::ICON_ANIMATIONS, true)) $button['ia'] = $row['ia'];
			// Opacity belongs to the background; padding (height, width), radius, border width and letter spacing work without one
			// Padding: pixels (older data) or em
			foreach(array('bgP' => array(64, 6), 'bgPX' => array(96, 10)) as $pk => $lim) {
				if(!isset($row[$pk])) continue;
				$pv = SwiperSliderButton::padding($row[$pk], $lim[0], $lim[1]);
				if($pv !== '') $button[$pk] = $pv;
			}
			foreach(array('bgA' => array(0, 100), 'bgR' => array(0, 60), 'bdW' => array(0, 12), 'shA' => array(0, 100), 'shX' => array(-30, 30), 'shY' => array(-30, 30), 'shB' => array(0, 60), 'isz' => array(50, 300), 'isw' => array(50, 200), 'tr' => array(0, 1000), 'bgD' => array(0, 360), 'ls' => array(-12, 12), 'tsx' => array(-20, 20), 'tsy' => array(-20, 20), 'tsb' => array(0, 40), 'tsa' => array(0, 100), 'z' => array(50, 300), 'zm' => array(50, 300)) as $nk => $range) {
				if($nk === 'bgA' && !isset($button['bg'])) continue;
				if(($nk === 'z' || $nk === 'zm') && isset($row[$nk]) && (int) $row[$nk] === 100) continue; // 100 % = no own value
				if(isset($row[$nk]) && $row[$nk] !== '' && is_numeric($row[$nk])) $button[$nk] = max($range[0], min($range[1], (int) $row[$nk]));
			}
			// Icon spacing: em ("0.5em") or, older data, px
			if(isset($row['ig']) && $row['ig'] !== '') {
				$igv = trim((string) $row['ig']);
				if(preg_match('/^\d+(\.\d+)?em$/', $igv)) $button['ig'] = round(max(0, min(2.5, (float) $igv)), 2) . 'em';
				else if(is_numeric($igv)) $button['ig'] = max(0, min(40, (int) round((float) $igv)));
			}
			// Duration of the icon animation: only together with an animation
			if(isset($button['ia']) && isset($row['iaD']) && $row['iaD'] !== '' && is_numeric($row['iaD'])) $button['iaD'] = max(200, min(2000, (int) $row['iaD']));

			$buttons[] = $button;
		}

		return $buttons;
	}

	/**
	 * Delete the linked mobile image together with its slide
	 *
	 * @param Pagefile $pagefile
	 */
	protected function ___processInputDeleteFile(Pagefile $pagefile) {
		if($pagefile instanceof SwiperSlide && !$pagefile->isAuxFile()) {
			$mobile = $pagefile->getMobileImage();
			if($mobile) parent::___processInputDeleteFile($mobile);
			// The images of the text blocks belong to the slide
			$map = $pagefile->filedata('blockImg');
			if(is_array($map)) {
				foreach($map as $langs) {
					if(!is_array($langs)) continue;
					foreach($langs as $basename) {
						$file = is_string($basename) && $pagefile->pagefiles ? $pagefile->pagefiles->getFile($basename) : null;
						if($file instanceof SwiperSlide && $file->filedata('role') === SwiperSlide::ROLE_BLOCKIMG) parent::___processInputDeleteFile($file);
					}
				}
			}
		}
		parent::___processInputDeleteFile($pagefile);
	}

	/**
	 * Process the form: core handling first, then mobile image uploads
	 *
	 * @param WireInputData $input
	 * @return $this
	 */
	public function ___processInput(WireInputData $input) {
		parent::___processInput($input);
		$this->processReplaceUploads();
		$this->processMobileUploads();
		$this->processMobileAlt($input);
		$this->processBlockImageUploads();
		return $this;
	}

	/**
	 * Replace the file of a slide by a new image (button "Replace image"): the new image takes the place of the file, so the name of the
	 * file and all settings of the slide stay. The new image must be of the same file type; the resized copies are made again.
	 */
	protected function processReplaceUploads() {

		if($this->isAjax || $this->wire()->config->ajax) return;
		if(!$this->value instanceof SwiperSliderArray) return;

		foreach($this->value->all() as $slide) {
			if($slide->isAuxFile()) continue;
			$id = $this->pagefileId($slide);
			$key = "swiper_replace_$id";
			if(empty($_FILES[$key]['name']) || is_array($_FILES[$key]['name'])) continue;

			/** @var WireUpload $ul */
			$ul = $this->wire(new WireUpload($key));
			$ul->setDestinationPath($this->destinationPath);
			$ul->setMaxFiles(1);
			$ul->setOverwrite(false);
			$ul->setAllowAjax(false);
			$ul->setValidExtensions($this->getAllowedExtensions(true));
			$filenames = $ul->execute();
			foreach($ul->getErrors() as $error) { $this->flagArea('slide', $id); $this->error($error); }
			if(!count($filenames)) continue;

			$this->replaceSlideFile($slide, $id, reset($filenames));
		}
	}

	/**
	 * Put an uploaded file (already in the destination folder) in place of the file of a slide
	 *
	 * Checks that it is a real image of the same file type. Messages and errors are reported to the editor.
	 *
	 * @param SwiperSlide $slide
	 * @param string $id Id used in the form field names (for the error mark)
	 * @param string $filename Name of the uploaded file in the destination folder
	 * @return bool True when the file was replaced
	 */
	protected function replaceSlideFile(SwiperSlide $slide, $id, $filename) {

		$path = rtrim($this->destinationPath, '/\\') . '/' . $filename;
		$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		$old = strtolower((string) $slide->ext());
		$same = function($e) { return $e === 'jpeg' ? 'jpg' : $e; };

		$ok = false;
		if(is_file($path)) {
			if($ext === 'svg') {
				$head = (string) @file_get_contents($path, false, null, 0, 4096);
				$ok = (bool) preg_match('/<svg[\s>]/i', $head);
			} else {
				$info = @getimagesize($path);
				$ok = $info && !empty($info[0]) && !empty($info[1]);
			}
		}
		if(!$ok) {
			@unlink($path);
			$this->flagArea('slide', $id);
			$this->error(sprintf($this->_('The image "%s" is not a valid image file and was not replaced.'), $filename));
			return false;
		}
		if($same($ext) !== $same($old)) {
			@unlink($path);
			$this->flagArea('slide', $id);
			$this->error(sprintf($this->_('The new image must have the same file type as the old one (.%1$s instead of .%2$s). Image "%3$s" was not replaced.'), $old, $ext, $slide->basename));
			return false;
		}

		$target = $slide->filename();
		$this->wire()->files->unlink($target);
		if(!$this->wire()->files->rename($path, $target)) {
			@unlink($path);
			$this->flagArea('slide', $id);
			$this->error(sprintf($this->_('Image "%s" could not be replaced.'), $slide->basename));
			return false;
		}
		if(method_exists($slide, 'removeVariations')) $slide->removeVariations();
		$this->message(sprintf($this->_('Image "%s" was replaced.'), $slide->basename));
		$this->trackChange('value');
		return true;
	}

	/**
	 * Alt texts of the mobile images (description of the mobile file, one input per language)
	 *
	 * @param WireInputData $input
	 */
	protected function processMobileAlt(WireInputData $input) {

		if($this->isAjax || $this->wire()->config->ajax) return;
		if(!$this->value instanceof SwiperSliderArray) return;
		$s = $this->wire()->sanitizer;

		foreach($this->value->all() as $slide) {
			if($slide->isAuxFile()) continue;
			$mobile = $slide->getMobileImage();
			if(!$mobile) continue;
			$id = $this->pagefileId($slide);
			foreach($this->languageList() as $lang) {
				$lid = (string) ($lang ? (int) $lang->id : 0);
				$key = "swiper_mobile_alt_{$id}_{$lid}";
				if($input->$key === null) continue; // the input was not part of the form
				$value = $s->text((string) $input->$key, array('maxLength' => 1024));
				$current = (string) ($lang ? $mobile->description($lang) : $mobile->description);
				if($value === $current) continue;
				if($lang) $mobile->description($lang, $value);
				else $mobile->set('description', $value);
				$this->trackChange('value');
			}
		}
	}

	/**
	 * Handle the optional mobile image file inputs of all slides
	 */
	protected function processMobileUploads() {

		// Plain form submit only; main image uploads via AJAX don't carry these inputs
		if($this->isAjax || $this->wire()->config->ajax) return;
		if(!$this->value instanceof SwiperSliderArray) return;

		foreach($this->value->all() as $slide) {

			$id = $this->pagefileId($slide);
			$key = "swiper_mobile_$id";
			if(empty($_FILES[$key]['name']) || is_array($_FILES[$key]['name'])) continue;

			/** @var WireUpload $ul */
			$ul = $this->wire(new WireUpload($key));
			$ul->setDestinationPath($this->destinationPath);
			$ul->setMaxFiles(1);
			$ul->setOverwrite(false);
			$ul->setAllowAjax(false);
			$ul->setValidExtensions($this->getAllowedExtensions(true));
			$filenames = $ul->execute();

			foreach($ul->getErrors() as $error) { $this->flagArea('slide', $id); $this->error($error); }
			if(!count($filenames)) continue;

			// The file must really be an image (extension alone is not enough); too narrow images only get a warning
			$filename = reset($filenames);
			$path = rtrim($this->destinationPath, '/\\') . '/' . $filename;
			if(strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'svg') {
				$info = is_file($path) ? @getimagesize($path) : false;
				if(!$info || empty($info[0]) || empty($info[1])) {
					@unlink($path);
					$this->flagArea('slide', $id);
					$this->error(sprintf($this->_('The mobile image "%s" is not a valid image file and was not added.'), $filename));
					continue;
				}
				if((int) $info[0] < self::MOBILE_MIN_WIDTH) {
					$this->flagArea('slide', $id);
					$this->warning(sprintf($this->_('The mobile image "%1$s" is only %2$d px wide (recommended: at least %3$d px); it may look blurry.'),
						$filename, (int) $info[0], self::MOBILE_MIN_WIDTH));
				}
			}

			// A new upload replaces an existing mobile image
			$previous = $slide->getMobileImage();
			if($previous) $this->processInputDeleteFile($previous);

			$added = $this->processInputAddFile(reset($filenames));
			if(!$added instanceof SwiperSlide) {
				$this->flagArea('slide', $id);
				$this->error($this->_('The mobile image could not be added (file limit reached?).'));
				continue;
			}

			$added->filedata('role', SwiperSlide::ROLE_MOBILE);
			$added->filedata('parent', $slide->basename);
			$slide->filedata('mobileImage', $added->basename);
			$this->trackChange('value');
		}
	}

	/**
	 * Handle the image files (elements img1 ... img4): one per slide, image and language
	 */
	protected function processBlockImageUploads() {

		if($this->isAjax || $this->wire()->config->ajax) return;
		if(!$this->value instanceof SwiperSliderArray) return;

		foreach($this->value->all() as $slide) {
			if($slide->isAuxFile()) continue;
			$id = $this->pagefileId($slide);
			for($b = 1; $b <= SwiperSlide::MAX_IMAGES; $b++) {
				foreach($this->languageList() as $lang) {
					$lid = (string) ($lang ? (int) $lang->id : 0);
					$key = "swiper_img_{$id}_{$b}_{$lid}";
					if(empty($_FILES[$key]['name']) || is_array($_FILES[$key]['name'])) continue;

					/** @var WireUpload $ul */
					$ul = $this->wire(new WireUpload($key));
					$ul->setDestinationPath($this->destinationPath);
					$ul->setMaxFiles(1);
					$ul->setOverwrite(false);
					$ul->setAllowAjax(false);
					$ul->setValidExtensions(array('png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'));
					$filenames = $ul->execute();
					foreach($ul->getErrors() as $error) { $this->flagArea('images', $id); $this->error($error); }
					if(!count($filenames)) continue;

					// The file must really be an image (SVG: an XML document with an svg root)
					$filename = reset($filenames);
					$path = rtrim($this->destinationPath, '/\\') . '/' . $filename;
					$ok = false;
					if(is_file($path)) {
						if(strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'svg') {
							$head = (string) @file_get_contents($path, false, null, 0, 4096);
							$ok = (bool) preg_match('/<svg[\s>]/i', $head);
						} else {
							$info = @getimagesize($path);
							$ok = $info && !empty($info[0]) && !empty($info[1]);
						}
					}
					if(!$ok) {
						@unlink($path);
						$this->flagArea('images', $id);
						$this->error(sprintf($this->_('The image "%s" is not a valid image file and was not added.'), $filename));
						continue;
					}

					$bn = SwiperSlide::imageName($b);
					$map = $slide->filedata('blockImg');
					if(!is_array($map)) $map = array();
					// A new upload replaces the existing image of this block and language
					if(!empty($map[$bn][$lid])) {
						$previous = $slide->pagefiles ? $slide->pagefiles->getFile((string) $map[$bn][$lid]) : null;
						if($previous instanceof SwiperSlide && $previous->filedata('role') === SwiperSlide::ROLE_BLOCKIMG) parent::___processInputDeleteFile($previous);
					}
					$added = $this->processInputAddFile($filename);
					if(!$added instanceof SwiperSlide) {
						$this->flagArea('images', $id);
						$this->error($this->_('The image could not be added (file limit reached?).'));
						continue;
					}
					$added->filedata('role', SwiperSlide::ROLE_BLOCKIMG);
					$added->filedata('parent', $slide->basename);
					$map[$bn][$lid] = $added->basename;
					$slide->filedata('blockImg', $map);
					$this->trackChange('value');
				}
			}
		}
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ---------------------------------------------------------------- */

	/**
	 * Languages to edit. A single null entry when the site is not multi-language.
	 *
	 * @return array Language|null
	 */
	protected function languageList() {
		$languages = $this->wire()->languages;
		if(!$languages) return array(null);
		$list = array();
		foreach($languages as $language) $list[] = $language;
		return $list ?: array(null);
	}

	/**
	 * Form field name suffix for a language (empty for the default language)
	 *
	 * @param Language|null $lang
	 * @return string
	 */
	protected function langSuffix($lang) {
		return ($lang && !$lang->isDefault()) ? (string) $lang->id : '';
	}

	/**
	 * May the current user edit this language?
	 *
	 * @param Language|null $lang
	 * @return bool
	 */
	protected function isEditableLanguage($lang) {
		$languages = $this->wire()->languages;
		if(!$lang || !$languages) return true;
		return (bool) $languages->editable($lang);
	}

	/**
	 * Read a setting of the field (sw_ prefix) with fallback to the default
	 *
	 * @param string $key
	 * @return mixed
	 */
	protected function option($key) {
		$defaults = SwiperSliderArray::defaultOptions();
		$field = $this->hasField;
		$value = $field ? SwiperSliderArray::storedValue($field, $key) : null;
		return $value === null ? ($defaults[$key] ?? null) : $value;
	}

	/**
	 * Build <option> tags
	 *
	 * @param array $options value => label
	 * @param string $selected
	 * @return string
	 */
	protected function options(array $options, $selected) {
		$s = $this->wire()->sanitizer;
		$out = '';
		foreach($options as $value => $label) {
			$sel = (string) $value === (string) $selected ? " selected='selected'" : '';
			$out .= "<option value='" . $s->entities((string) $value) . "'$sel>" . $s->entities((string) $label) . "</option>";
		}
		return $out;
	}

	/**
	 * Set a value in the array, or remove the key when the value is empty
	 *
	 * @param array $data
	 * @param string $key
	 * @param string $value
	 */
	protected function setOrUnset(array &$data, $key, $value) {
		if($value === '') unset($data[$key]);
		else $data[$key] = $value;
	}

	/**
	 * Hint below an image: shown width, original width and the widths that are delivered (srcset)
	 *
	 * @param SwiperSlide $slide
	 * @param int $n Image number
	 * @param \ProcessWire\Pagefile $file
	 * @return string HTML, empty for SVG/GIF or when unknown
	 */
	protected function imageSizeHint(SwiperSlide $slide, $n, $file) {
		if(in_array(strtolower($file->ext()), array('svg', 'gif'), true)) return '';
		$orig = (int) $file->width();
		$design = max(320, min(3000, (int) $this->option('previewWidth') ?: 1440));
		$shown = $slide->imageDisplayWidth($n, $design);
		if($orig <= 0 || $shown <= 0) return '';
		$widths = SwiperSlide::imageSteps($shown, $orig);
		$s = $this->wire()->sanitizer;
		$text = sprintf($this->_('Shown at about %1$d px, original %2$d px.'), $shown, $orig) . ' ';
		$text .= $widths
			? sprintf($this->_('Delivered: %s px (smaller versions are made automatically).'), implode(' / ', $widths))
			: $this->_('The original is delivered (it is already small enough).');
		return "<small class='SwiperBImg__sizehint'>" . $s->entities($text) . "</small>";
	}
}
