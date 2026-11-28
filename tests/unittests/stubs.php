<?php namespace ProcessWire;

// Minimal stand-ins for ProcessWire core classes and functions, only as far as the unit tests need them.

if(!class_exists('ProcessWire\\Wire')) {
	class FakeSanitizer {
		public function entities($str) {
			return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
		}
	}

	class Wire {
		public function __construct() {}

		/**
		 * Fake "fuel" of wire(): the sanitizer; no languages, user or pages unless a test sets
		 * $GLOBALS['swiper_test_fuel'] (e.g. languages, user, pages). wire($object) returns the object (as in ProcessWire).
		 */
		public function wire($name = null) {
			if(is_object($name)) return $name;
			$fuel = array_merge(array('sanitizer' => new FakeSanitizer(), 'languages' => null, 'user' => null, 'pages' => null), $GLOBALS['swiper_test_fuel'] ?? array());
			if($name === null) return (object) $fuel;
			return $fuel[$name] ?? null;
		}

		/** Translation function of Wire: the text itself */
		public function _($text) {
			return $text;
		}
	}
}
if(!class_exists('ProcessWire\\WireData')) {
	class WireData extends Wire {
		protected $data = array();
		public function set($key, $value) { $this->data[$key] = $value; return $this; }
		public function setArray(array $data) { foreach($data as $k => $v) $this->data[$k] = $v; return $this; }
		public function get($key) { return $this->data[$key] ?? null; }
		public function __get($key) { return $this->get($key); }
	}
}
if(!class_exists('ProcessWire\\Pageimage')) {
	class Pageimage extends Wire {
		/** @var array Slide data (what Pageimage::filedata() would return), set by the tests */
		public $filedataValues = array();

		public function filedata($key = null, $value = null) {
			if($key === null) return $this->filedataValues;
			return $this->filedataValues[$key] ?? null;
		}

		public function get($key) {
			return null;
		}
	}
}
if(!class_exists('ProcessWire\\Pageimages')) {
	/** Collection of files (what SwiperSliderArray extends): items are set directly by the tests */
	class Pagefiles extends Wire implements \IteratorAggregate, \Countable {
		public $items = array();
		/** @var object|null The field the collection belongs to (get($key) is all that is used) */
		public $field = null;
		public function getIterator(): \Iterator { return new \ArrayIterator($this->items); }
		public function count(): int { return count($this->items); }
		public function getField() { return $this->field; }
		public function add($item) { $this->items[] = $item; return $this; }
	}
	class Pageimages extends Pagefiles {}
}
if(!class_exists('ProcessWire\\WireCache')) {
	class WireCache { const expireNever = 0; }
}
if(!interface_exists('ProcessWire\\Module')) {
	interface Module {}
	interface ConfigurableModule {}
}
if(!class_exists('ProcessWire\\HookEvent')) {
	/** A hook call: the object it is about, and the value that is returned */
	class HookEvent {
		public $object = null;
		public $return = null;
	}
}
if(!class_exists('ProcessWire\\FieldtypeSwiperSlider')) {
	/** Only to answer "is this field a slider field?" (instanceof) */
	class FieldtypeSwiperSlider {}
}
if(!function_exists('ProcessWire\\__')) {
	function __($text) {
		return $text;
	}
}
if(!function_exists('ProcessWire\\wire')) {
	/**
	 * Fake of the global wire(): tests set $GLOBALS['swiper_test_fuel'] (e.g. languages, user)
	 */
	function wire($name = null) {
		$fuel = $GLOBALS['swiper_test_fuel'] ?? array();
		$fuel = array_merge(array('languages' => null, 'user' => null), $fuel);
		if($name === null) return (object) $fuel;
		return $fuel[$name] ?? null;
	}
}
