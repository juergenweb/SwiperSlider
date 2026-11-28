# Changelog

## 1.0.0 – 2026-11-28

### Added
- Screenshots in the README, made by `npm run screenshots` (`scripts/screenshots.js`).
- Accessibility tests with axe-core (`tests/e2e/accessibility.spec.js`): the markup of the module on desktop and phone, accessible names of arrows and bullets, keyboard use; optionally the real website (`PW_SITE_URL`).
- Security tests: about 100 known attacks on the rich text, links, classes, colors and fonts (`SwiperSliderSecurityTest`), and hostile data rendered by the real module (`SecurityOutputTest`).
- GitHub Actions workflow `.github/workflows/tests.yml`: PHP syntax check for 8.1 to 8.4, PHPUnit, Vitest and Playwright on every push.
- Images are delivered with `srcset` in fixed steps (the slider makes the smaller versions). The image settings show the displayed and the delivered size.
- Test suite in `tests/`: PHPUnit 11 (unit tests and integration tests against a real ProcessWire installation), JavaScript tests (Vitest) and browser tests (Playwright). See the README, section "Tests".

### Changed
- "Replace image": the step after the upload (check, replace the file, remove the resized copies) is now its own method, `replaceSlideFile()`, so it can be tested. Behavior unchanged.
- Admin preview: the free zone next to the arrows now uses the same values as the website (12 px from the edge, 8 px on small screens with a set arrow size, arrow width 2.6 em), so the same position gives the same result in preview and on the website.

### Fixed
- PHP 8.5: removed the calls of `imagedestroy()` (deprecated, it has had no effect since PHP 8.0).
- Saving a slide: settings that are no longer sent (for example an emptied text block) are now removed from the saved data instead of staying behind.
- Fonts: weights written as two words in the file name (SemiBold, ExtraBold, ExtraLight, UltraLight, DemiBold, also with Italic, e.g. SemiBoldItalic) are now recognized. Before, "Poppins-SemiBold.ttf" became the family "Poppins SemiBold" with weight 400.
- Checklist: a text block that only contains a non-breaking space (what the editor leaves in an empty paragraph) is no longer reported as "hard to read on the image".

- Module settings: the result of the icon folder check ("x icons found" / "Folder not found") was hidden when the form was shown without submitted data.

### Removed
- Unused code for a slide-wide button background and for the mobile text size of buttons (`bgStyle()`, `buttonScaleStyle()` and the matching CSS rules). Old data is not affected: a former slide-wide button box is still applied to every button.
- Timing log of the renderer.
- Two empty, obsolete files: `classes/SwiperSliderFramework.php`, `classes/SwiperSliderIconFont.php` (and its language file).
