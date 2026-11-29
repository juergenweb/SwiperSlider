<?php

declare(strict_types=1);

namespace SwiperSlider\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The language files (RockLanguage/DE/*.json and languages/de.csv) match the texts in the code:
 * every translatable text has a German translation and no translation is left over from a removed text.
 * (ProcessWire shows leftovers as "unused" in the translation tool.)
 */
final class TranslationFilesTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return array<string, array<string, string>> file => [md5 of the text => text] of all _(), __(), _x() and _n() calls with literal texts */
    private static function textsInCode(): array
    {
        $root = self::root();
        $files = array_merge(glob($root . '/*.module.php') ?: [], glob($root . '/classes/*.php') ?: [], glob($root . '/views/*.php') ?: []);
        $result = [];
        foreach ($files as $path) {
            $tokens = token_get_all((string) file_get_contents($path));
            $count = count($tokens);
            $found = [];
            for ($i = 0; $i < $count; $i++) {
                if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING || !in_array($tokens[$i][1], ['_', '__', '_x', '_n'], true)) continue;
                $before = $i - 1;
                while ($before >= 0 && is_array($tokens[$before]) && $tokens[$before][0] === T_WHITESPACE) $before--;
                if ($before >= 0 && is_array($tokens[$before]) && $tokens[$before][0] === T_FUNCTION) continue; // definition, not a call
                $k = $i + 1;
                while (is_array($tokens[$k]) && $tokens[$k][0] === T_WHITESPACE) $k++;
                if ($tokens[$k] !== '(') continue;
                $args = [];
                $current = null;
                $depth = 0;
                for ($k++; $k < $count; $k++) {
                    $t = $tokens[$k];
                    if (is_array($t) && $t[0] === T_WHITESPACE) continue;
                    if ($t === '(') { $depth++; $current = false; continue; }
                    if ($t === ')') { if ($depth === 0) break; $depth--; continue; }
                    if ($depth > 0) continue;
                    if ($t === ',') { $args[] = $current; $current = null; continue; }
                    if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
                        $text = substr($t[1], 1, -1);
                        $text = $t[1][0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $text) : stripcslashes($text);
                        $current = $current === null ? $text : ($current === false ? false : $current . $text);
                    } elseif ($t !== '.') {
                        $current = false;
                    }
                }
                $args[] = $current;
                if ($args[0] === false || $args[0] === null) continue;
                switch ($tokens[$i][1]) {
                    case '_x': $found[md5($args[0] . (string) ($args[1] ?? ''))] = $args[0]; break;
                    case '_n': $found[md5($args[0])] = $args[0]; if (is_string($args[1] ?? null)) $found[md5($args[1])] = $args[1]; break;
                    default: $found[md5($args[0])] = $args[0];
                }
            }
            if ($found) $result[substr($path, strlen($root) + 1)] = $found;
        }
        return $result;
    }

    /** @return array<string, array<string, string>> file => [hash => German text] from the JSON files */
    private static function jsonTranslations(): array
    {
        $result = [];
        foreach (glob(self::root() . '/RockLanguage/DE/*.json') ?: [] as $path) {
            $data = json_decode((string) file_get_contents($path), true);
            if (!is_array($data)) self::fail(basename($path) . ' is not valid JSON');
            $file = str_replace('site/modules/SwiperSlider/', '', (string) $data['file']);
            foreach ($data['translations'] as $hash => $row) $result[$file][$hash] = (string) $row['text'];
        }
        return $result;
    }

    public function testEveryTextInTheCodeHasAGermanTranslation(): void
    {
        $json = self::jsonTranslations();
        $missing = [];
        foreach (self::textsInCode() as $file => $texts) {
            foreach ($texts as $hash => $text) {
                if (!isset($json[$file][$hash]) || trim($json[$file][$hash]) === '') $missing[] = $file . ': ' . mb_substr($text, 0, 80);
            }
        }
        $this->assertSame([], $missing, "Texts without a translation:\n" . implode("\n", $missing));
    }

    public function testNoTranslationIsLeftOverFromARemovedText(): void
    {
        $code = self::textsInCode();
        $unused = [];
        foreach (self::jsonTranslations() as $file => $rows) {
            foreach ($rows as $hash => $german) {
                if (!isset($code[$file][$hash])) $unused[] = $file . ': ' . mb_substr($german, 0, 80);
            }
        }
        $this->assertSame([], $unused, "Translations that no text in the code uses:\n" . implode("\n", $unused));
    }

    public function testTheCsvFileMatchesTheJsonFiles(): void
    {
        $json = self::jsonTranslations();
        $handle = fopen(self::root() . '/languages/de.csv', 'rb');
        $this->assertNotFalse($handle);
        $header = fgetcsv($handle, 0, ',', '"', '');
        $this->assertSame(['en', 'de', 'description', 'file', 'hash'], $header);
        $seen = [];
        $problems = [];
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            if ($row === [null]) continue;
            [$en, $german, , $path, $hash] = $row;
            $file = str_replace('site/modules/SwiperSlider/', '', $path);
            $key = $file . '|' . $hash;
            if (isset($seen[$key])) $problems[] = 'twice: ' . $en;
            $seen[$key] = true;
            if (!isset($json[$file][$hash])) $problems[] = 'only in the CSV: ' . mb_substr($en, 0, 80);
            elseif ($json[$file][$hash] !== $german) $problems[] = 'differs from the JSON: ' . mb_substr($en, 0, 80);
            if (md5($en) !== $hash) $problems[] = 'hash does not belong to the text: ' . mb_substr($en, 0, 80);
        }
        fclose($handle);
        foreach ($json as $file => $rows) {
            foreach ($rows as $hash => $german) {
                if (!isset($seen[$file . '|' . $hash])) $problems[] = 'only in the JSON: ' . $file . ' ' . mb_substr($german, 0, 60);
            }
        }
        $this->assertSame([], $problems, "CSV and JSON differ:\n" . implode("\n", $problems));
    }
}
