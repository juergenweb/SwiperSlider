<?php namespace ProcessWire;

/**
 * Helper for reading multi-language values stored in a flat array.
 *
 * Storage convention (same as ProcessWire core): the default language uses the plain key
 * ("headline"), every other language appends its page ID ("headline1012").
 */
class SwiperSliderLang {

	/**
	 * Get the storage key for a given language
	 *
	 * @param string $key Base key, e.g. "headline"
	 * @param Language|null $language Null or default language returns the plain key
	 * @return string
	 */
	public static function key($key, $language = null) {
		if(!$language || !$language->id || $language->isDefault()) return $key;
		return $key . $language->id;
	}

	/**
	 * Get a localized value, falling back to the default language when empty
	 *
	 * @param array $data Source data
	 * @param string $key Base key
	 * @param Language|null $language Language to read, null = current user language
	 * @return string
	 */
	public static function value(array $data, $key, $language = null) {

		$languages = wire()->languages;
		$default = isset($data[$key]) && is_string($data[$key]) ? $data[$key] : '';

		if(!$languages) return $default;
		if($language === null) $language = wire()->user->language;
		if(!$language || !$language->id || $language->isDefault()) return $default;

		$langKey = $key . $language->id;
		$value = isset($data[$langKey]) && is_string($data[$langKey]) ? $data[$langKey] : '';

		// Treat markup-only values (e.g. "<p></p>") as empty so the fallback applies
		if(trim(strip_tags($value, '<img>')) === '') return $default;

		return $value;
	}
}
