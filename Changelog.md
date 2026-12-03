# Changelog

## 1.0.1 – 2026-12-03

### Fixed
- PHP 8.5: removed the call of `imagedestroy()` in the contrast check of the text on the image. The function is deprecated since PHP 8.5 and has had no effect since PHP 8.0, so the notice "Deprecated: Function imagedestroy() is deprecated" no longer appears.

## 1.0.0 – 2026-11-28

First public release of SwiperSlider.
