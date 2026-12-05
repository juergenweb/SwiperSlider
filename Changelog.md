# Changelog

## 1.1.0 – 2026-12-05

### Added
- Live preview: buttons are now checked for readability. The contrast between the button text and its background is measured from the real (computed) styles of the website, including semi-transparent or missing backgrounds, which are measured over the slide image. Below 3 : 1 a note appears under the preview.
- Module setting "Warn about low contrast": turns off the contrast warnings (the new note for buttons and the check of the text on the image in the checklist). On by default.

### Changed
- Zoom of text blocks: the range is now 50 % to 400 % (before 50 % to 200 %), on the desktop and on small screens. Text that is scaled down a lot on a phone (wide design width) can now be enlarged enough. Saved values stay as they are.

### Fixed
- Styling menu: opening an area (e.g. "Shadow") after scrolling down in another open area now always jumps to the start of the opened area. Before, the heading could end up below the fixed header of the admin.

## 1.0.1 – 2026-12-03

### Fixed
- PHP 8.5: removed the call of `imagedestroy()` in the contrast check of the text on the image. The function is deprecated since PHP 8.5 and has had no effect since PHP 8.0, so the notice "Deprecated: Function imagedestroy() is deprecated" no longer appears.

## 1.0.0 – 2026-11-28

First public release of SwiperSlider.
