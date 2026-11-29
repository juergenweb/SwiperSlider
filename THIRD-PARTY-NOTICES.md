# Third-party notices

SwiperSlider itself is released under the MIT License (see `LICENSE`). It contains the following third-party works.
All of them are open source and compatible with the MIT License.

## Swiper

- Used for: the slider on the website (`assets/vendor/swiper/swiper-bundle.min.js` and `.css`, unchanged)
- Version: 14.3.0
- Copyright (c) 2014-2026 Vladimir Kharlampidi
- License: MIT, the license text is in `assets/vendor/swiper/LICENSE`
- https://swiperjs.com

## Lucide (and Feather)

- Used for: the icon set of the slides (`assets/icons/icons.json`, a selection of 216 icons) and for the small icons
  of the admin interface (in `assets/admin/InputfieldSwiperSlider.css` and `.js`)
- Copyright (c) Lucide Contributors 2022, and for the parts that come from Feather (c) Cole Bemis 2013-2022
- License: ISC (Lucide) and MIT (Feather), the license texts are in `assets/icons/LICENSE.txt`
- https://lucide.dev

## Not part of the module

- **ProcessWire** (the CMS and its CKEditor and admin theme) is used, but not delivered with the module.
- **Development tools** for the tests (PHPUnit, Vitest, jsdom, Playwright, axe-core) are installed with
  `composer install` and `npm install` and are not part of the module or of a release archive.
- **Icon sets or fonts that you add yourself** (a folder with your own icons, font files in `site/assets`) keep their
  own licenses. Please check them before you use them on a website.
