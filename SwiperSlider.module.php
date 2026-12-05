<?php namespace ProcessWire;

/**
 * SwiperSlider
 *
 * Main module of the SwiperSlider package. It installs the Fieldtype/Inputfield pair,
 * serves the (locally vendored) Swiper assets and can inject them automatically
 * into pages that contain a slider.
 *
 * Usage in a template:
 *   echo $page->slider->render();
 *
 * Assets are injected automatically (setting "Inject assets automatically"). When
 * turned off, call these in your layout instead:
 *   echo $modules->get('SwiperSlider')->renderStyles();   // inside <head>
 *   echo $modules->get('SwiperSlider')->renderScripts();  // before </body>
 *
 * @property bool|int $autoAssets Inject CSS/JS automatically when a slider was rendered
 * @property bool|int $baseCss Also load the minimal base stylesheet (slider.css)
 * @property bool|int $contrastWarnings Warn about text and buttons that are hard to read (checklist and live preview)
 */
class SwiperSlider extends WireData implements Module, ConfigurableModule {

	/**
	 * @return array
	 */
	public static function getModuleInfo() {
		return array(
			'title' => 'Swiper Slider',
			'version' => 110,
			'summary' => 'Responsive slider based on Swiper with multilingual texts and buttons per slide. Installs a Fieldtype and an Inputfield.',
			'icon' => 'sliders',
			'autoload' => true,
			'singular' => true,
			'requires' => array('ProcessWire>=3.0.200', 'PHP>=8.1.0'),
			'installs' => array('FieldtypeSwiperSlider'),
		);
	}

	/**
	 * Assets were requested by a rendered slider on this request
	 *
	 * @var bool
	 */
	protected $requested = false;

	/**
	 * Which asset groups have already been output on this request
	 *
	 * @var array
	 */
	protected $printed = array('css' => false, 'js' => false);

	public function __construct() {
		parent::__construct();
		$this->set('autoAssets', 1);
		$this->set('baseCss', 1);
		$this->set('contrastWarnings', 1);
	}

	public function init() {
		$this->wire()->classLoader->addNamespace('ProcessWire', __DIR__ . '/classes/');
	}

	/**
	 * Adds "Save + keep slider open" to the save button of the page editor (only on pages that have a slider field)
	 *
	 * The page is saved as usual; the script of the slider field opens the slide again afterwards.
	 *
	 * @param HookEvent $event
	 */
	public function hookSubmitActions(HookEvent $event) {
		$actions = $event->return;
		if(!is_array($actions)) return;
		$page = $event->object->getPage();
		if(!$page || !$page->id || !$page->fieldgroup) return;
		$has = false;
		foreach($page->fieldgroup as $field) {
			if($field->type instanceof FieldtypeSwiperSlider) { $has = true; break; }
		}
		if(!$has) return;
		$label = $this->_('Save + keep slider open');
		$first = reset($actions);
		$actions['swiper_stay'] = is_array($first) ? array('value' => 'swiper_stay', 'icon' => 'sliders', 'label' => $label) : $label;
		$event->return = $actions;
	}

	public function ready() {
		// Safety net when the browser check was bypassed: PHP cut the form at max_input_vars, so nothing could be saved
		$limit = (int) ini_get('max_input_vars');
		if($limit > 0 && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST)) {
			$cnt = 0;
			array_walk_recursive($_POST, function() use (&$cnt) { $cnt++; });
			if($cnt >= $limit && !isset($_POST['submit_save'])) {
				$this->wire()->session->error(sprintf($this->_('The form was cut off at %d fields (PHP setting max_input_vars) and was not saved. Please increase max_input_vars in php.ini (e.g. to 5000) and restart the web server.'), $limit));
			}
		}
		$this->addHookAfter('Page::render', $this, 'hookInjectAssets');
		// Page editor: extra way to save on pages that have a slider field
		$this->addHookAfter('ProcessPageEdit::getSubmitActions', $this, 'hookSubmitActions');
		// Page search of the button link field in the page editor
		if($this->wire()->config->ajax && $this->wire()->input->get('swiper_pagesearch') !== null) $this->pageSearch();
	}

	/**
	 * JSON answer of the page search (title, name or ID), only for users who can edit pages
	 */
	protected function pageSearch() {
		$user = $this->wire()->user;
		$sanitizer = $this->wire()->sanitizer;
		header('Content-Type: application/json; charset=utf-8');
		if(!$user->isLoggedin() || !$user->hasPermission('page-edit')) {
			http_response_code(403);
			echo '[]';
			exit;
		}
		$pages = $this->wire()->pages;
		$q = trim((string) $sanitizer->text($this->wire()->input->get('swiper_pagesearch')));
		$items = array();
		$add = function($p) use (&$items) {
			if(!$p || !$p->id || isset($items[$p->id]) || !$p->viewable()) return;
			$items[$p->id] = array('id' => (int) $p->id, 'title' => (string) $p->get('title|name'), 'path' => (string) $p->path);
		};
		if($q !== '') {
			if(ctype_digit($q)) $add($pages->get((int) $q));
			$sel = $sanitizer->selectorValue($q);
			foreach($pages->find("title|name%=$sel, include=hidden, has_parent!=" . $this->wire()->config->adminRootPageID . ", sort=title, limit=15") as $p) $add($p);
		}
		echo json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}

	/**
	 * Called by the renderer: a slider is on this page, so assets are needed
	 */
	public function assetsRequested() {
		$this->requested = true;
	}

	/**
	 * Get the URL of the module's assets folder
	 *
	 * @return string
	 */
	public function assetsUrl() {
		return $this->wire()->config->urls->get('SwiperSlider') . 'assets/';
	}

	/**
	 * Get the pinned Swiper version (used for cache busting)
	 *
	 * @return string
	 */
	public function swiperVersion() {
		$file = __DIR__ . '/assets/vendor/swiper/VERSION';
		return is_file($file) ? trim((string) file_get_contents($file)) : '0';
	}

	/**
	 * Version string of one of the module's own asset files: module version plus the file's modification time, so a
	 * changed file is loaded again without "Modules > Refresh" (the module version alone is cached)
	 *
	 * @param string $file Path below assets/
	 * @return string
	 */
	public function assetVersion($file) {
		$path = __DIR__ . '/assets/' . $file;
		return $this->getModuleInfo()['version'] . (is_file($path) ? '.' . filemtime($path) : '');
	}

	/**
	 * Render the <link> tags for the stylesheets
	 *
	 * @return string
	 */
	public function renderStyles() {
		if($this->printed['css']) return '';
		$this->printed['css'] = true;
		$url = $this->assetsUrl();
		$v = $this->swiperVersion();
		$out = "<link rel=\"stylesheet\" href=\"{$url}vendor/swiper/swiper-bundle.min.css?v=$v\">\n";
		if($this->baseCss) {
			$out .= "<link rel=\"stylesheet\" href=\"{$url}frontend/slider.css?v=" . $this->assetVersion('frontend/slider.css') . "\">\n";
		}
		return $out;
	}

	/**
	 * Render the <script> tags (Swiper bundle and the init script)
	 *
	 * @return string
	 */
	public function renderScripts() {
		if($this->printed['js']) return '';
		$this->printed['js'] = true;
		$url = $this->assetsUrl();
		$v = $this->swiperVersion();
		return "<script src=\"{$url}vendor/swiper/swiper-bundle.min.js?v=$v\"></script>\n" .
			"<script src=\"{$url}frontend/slider-init.js?v=" . $this->assetVersion('frontend/slider-init.js') . "\"></script>\n";
	}

	/**
	 * Render both styles and scripts
	 *
	 * @return string
	 */
	public function renderAssets() {
		return $this->renderStyles() . $this->renderScripts();
	}

	/**
	 * Insert the assets into the rendered HTML of a page
	 *
	 * Only runs on the frontend, only when a slider was rendered, and only once per asset group.
	 *
	 * @param HookEvent $event
	 */
	public function hookInjectAssets(HookEvent $event) {

		if(!$this->autoAssets || !$this->requested) return;

		/** @var Page $page */
		$page = $event->object;
		if($page->template->name === 'admin') return;

		$html = $event->return;
		if(!is_string($html)) return;

		$head = stripos($html, '</head>');
		$body = strripos($html, '</body>');
		if($head === false && $body === false) return; // not a full HTML document (partial render)

		// Insert the later position first so the earlier offset stays valid
		if($body !== false) {
			$scripts = $this->renderScripts();
			if($scripts !== '') $html = substr($html, 0, $body) . $scripts . substr($html, $body);
		}
		if($head !== false) {
			$styles = $this->renderStyles();
			if($styles !== '') $html = substr($html, 0, $head) . $styles . substr($html, $head);
		}

		$event->return = $html;
	}

	/**
	 * Module settings
	 *
	 * @param array $data
	 * @return InputfieldWrapper
	 */
	public static function getModuleConfigInputfields(array $data) {

		$inputfields = new InputfieldWrapper();
		$modules = wire()->modules;

		/** @var InputfieldCheckbox $f */
		$f = $modules->get('InputfieldCheckbox');
		$f->attr('name', 'autoAssets');
		$f->label = __('Inject assets automatically');
		$f->description = __('Adds the Swiper CSS to <head> and the scripts before </body> of every page that contains a slider.');
		$f->attr('checked', !isset($data['autoAssets']) || !empty($data['autoAssets']));
		$inputfields->add($f);

		/** @var InputfieldCheckbox $f */
		$f = $modules->get('InputfieldCheckbox');
		$f->attr('name', 'baseCss');
		$f->label = __('Load base stylesheet');
		$f->description = __('Minimal layout styles for slides, texts and buttons. Turn off if you style everything yourself.');
		$f->attr('checked', !isset($data['baseCss']) || !empty($data['baseCss']));
		$inputfields->add($f);

		/** @var InputfieldCheckbox $f */
		$f = $modules->get('InputfieldCheckbox');
		$f->attr('name', 'contrastWarnings');
		$f->label = __('Warn about low contrast');
		$f->description = __('Shows a warning in the checklist (text on the image) and in the live preview (button text on its background) when a text is hard to read. Turn off if you do not want these hints.');
		$f->attr('checked', !isset($data['contrastWarnings']) || !empty($data['contrastWarnings']));
		$inputfields->add($f);

		wire()->classLoader->addNamespace('ProcessWire', __DIR__ . '/classes/');
		// a posted value (unsaved form) wins, but only in a real POST request; otherwise an empty post value would hide the saved folder
		$posted = wire()->input->requestMethod('POST') ? wire()->input->post('iconFolder') : null;
		$folderValue = is_string($posted) ? trim($posted) : (isset($data['iconFolder']) ? trim((string) $data['iconFolder']) : '');

		/** @var InputfieldText $f */
		$f = $modules->get('InputfieldText');
		$f->attr('name', 'iconFolder');
		$f->label = __('Icon folder (SVG, optional)');
		$f->description = __('Offers your own icons in the icon selection, in addition to the standard icons. Enter a folder with SVG files, relative to the web root, e.g. site/templates/icons/fontawesome/svgs');
		$f->notes = __('The file name is the name of the icon, a subfolder is a group with its own tab in the selection (e.g. solid, regular, brands). Works with any collection of SVG icons (Font Awesome, Lucide, Bootstrap Icons, Heroicons ...). The icons are placed directly in the page, nothing is loaded from the folder on the website. Leave empty to use the standard icons only. You need the rights to use the icons.');
		$f->attr('value', $folderValue);
		$f->attr('placeholder', 'site/templates/icons/fontawesome/svgs');
		$inputfields->add($f);

		if($folderValue !== '') {
			$r = SwiperSliderIconSet::resolveFolder($folderValue);
			$status = '';
			if($r['path'] === '') {
				$status = "<p style='color:#b3380f'>" . wire()->sanitizer->entities($r['error']) . "</p>";
			} else {
				$info = SwiperSliderIconSet::inspect($r['path']);
				if(!$info['ok']) {
					$status = "<p style='color:#b3380f'>" . wire()->sanitizer->entities($info['error']) . "</p>";
				} else {
					$groups = array();
					foreach($info['groups'] as $g => $n) $groups[] = wire()->sanitizer->entities($g) . ' (' . (int) $n . ')';
					$status = "<p style='color:#1b7a34'>&#10003; " . wire()->sanitizer->entities(sprintf(__('%1$d icons found in %2$s'), $info['count'], $folderValue)) . "</p>" .
						"<p>" . wire()->sanitizer->entities(__('Groups:')) . ' ' . implode(', ', $groups) . "</p>";
				}
			}
			/** @var InputfieldMarkup $m */
			$m = $modules->get('InputfieldMarkup');
			$m->label = __('Icon folder: result');
			$m->value = $status;
			$inputfields->add($m);
		}

		return $inputfields;
	}
}
