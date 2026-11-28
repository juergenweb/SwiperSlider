# SwiperSlider for ProcessWire

Responsive slider for ProcessWire based on [Swiper](https://swiperjs.com) (bundled locally, no CDN).
A page can hold any number of slides. Every slide has an image, several multilingual
rich text blocks, any number of multilingual buttons and an optional separate image for small screens.

* Fieldtype `FieldtypeSwiperSlider` + Inputfield `InputfieldSwiperSlider`
* Built on `FieldtypeImage` / `InputfieldImage`: upload, drag & drop sorting, focus point, renaming and
  image resizing come from the ProcessWire core
* Slide data is stored as JSON in the `filedata` column of the field table (no extra tables)
* Requires ProcessWire 3.0.200+ and PHP 8.1+. LanguageSupport is optional (single-language sites work).
* Rich text uses `InputfieldCKEditor` (if installed; otherwise a plain textarea is used, content is sanitized either way)

## Installation

1. Copy the folder `SwiperSlider` to `/site/modules/`.
2. In the admin go to *Modules > Refresh*, then install **Swiper Slider**. This also installs the Fieldtype and the Inputfield.
3. Create a field of type **Swiper Slider** (e.g. named `slider`), review the settings, save, and add it to a template.
4. Save the field settings once (even without changes) so the file extension list is stored.

## Usage

```php
<?php
// Output the slider with the defaults of the field
echo $page->slider->render();

// Override options for one call
echo $page->slider->render([
    'effect' => 'fade',
    'autoplay' => false,
    'class' => 'hero-slider',
    'label' => 'Highlights',   // accessible name of the carousel
]);
```

CSS and JavaScript are injected automatically into `</head>` and before `</body>` of pages that contain a
slider. Turn this off in the module settings and output the assets yourself if you prefer:

```php
<?php
$slider = $modules->get('SwiperSlider');
echo $slider->renderStyles();   // inside <head>
echo $slider->renderScripts();  // before </body>
```

### Working with slides in code

```php
<?php
// Iterating $page->slider returns EVERY file of the field, including unpublished slides and
// the helper files used as mobile images. This is intentional: ProcessWire saves a field
// by iterating it, so filtering the iteration would delete data on $page->save().
// Use these methods for output instead:
foreach($page->slider->slides() as $slide) {      // published slides only
    foreach($slide->blocks as $n => $html) echo $html; // text blocks with content (number => sanitized HTML), current language, output as-is
    echo $sanitizer->entities($slide->headlineText); // plain text of the first block
    echo $slide->url;                             // the slide itself is the (main) image, so ->size() etc. work
    foreach($slide->buttons as $button) {         // only buttons with label and link
        echo "<a href='" . $sanitizer->entities($button->href) . "'>" . $sanitizer->entities($button->label) . "</a>";
    }
    if($slide->mobileImage) echo $slide->mobileImage->url;
}

$page->slider->all();        // all slides including unpublished (without mobile helper files)
```

### Customizing the markup

Copy `views/slider.php` and/or `views/slide.php` to `/site/templates/SwiperSlider/`. Files there win over the
module's views. The variables available in each view are documented at the top of the files.

Colors and spacing of the base stylesheet can be changed with CSS custom properties on `.swiper-slider`
(see `assets/frontend/slider.css`).

Hooks:

```php
<?php
// Add or change any Swiper option (e.g. enable free mode)
$wire->addHookAfter('SwiperSliderRenderer::getSwiperConfig', function(HookEvent $e) {
    $config = $e->return;
    $config['freeMode'] = true;
    $e->return = $config;
});

// Change the markup of a single slide
$wire->addHookAfter('SwiperSliderRenderer::renderSlide', function(HookEvent $e) {
    $e->return = str_replace('swiper-slide', 'swiper-slide my-slide', $e->return);
});
```

## Field settings

| Group | Settings |
|---|---|
| Slider behavior | effect (slide, fade, cube, coverflow, flip, cards, creative zoom/stack/tilt), speed, loop, autoplay and delay, pause on hover, arrows, pagination type, keyboard, slides per view (mobile / 768px / 1200px), space between, grab cursor |
| Frontend images | srcset widths, image ratio, mobile widths, mobile ratio, mobile breakpoint, WebP |
| Slide content | maximum buttons per slide, allowed button styles |

All of them can be overridden per `render()` call using the same names without the `sw_` prefix.

## Admin behavior

* **Published** toggle per slide. Unpublished slides stay in the admin but are not output on the frontend.
* **Language tabs** switch headline, text and button labels together. Languages the user may not edit keep their values.
* **Buttons**: label per language, link to a page (by ID) or a URL, target, style. Allowed URL schemes: `http`, `https`, `mailto`, `tel` and relative URLs.
* **Mobile image** (optional): shown below the breakpoint instead of the main image. It is stored as an additional file in the same
  field, flagged `role = mobile` in its filedata, hidden from the slide list and deleted together with its slide.
  If you set a *Maximum files* limit on the field, remember that mobile images count as files.
* On upload the mobile image is checked: files that are not real images are rejected (error message), and images narrower than 780 px (enough for 390 px wide Retina screens) produce a warning.
* Newly uploaded slides show a plain textarea until the page is saved, because the editor cannot be initialized in markup that
  the core injects after an AJAX upload. The content is sanitized in the same way.

## Live preview and text position

Every slide in the page editor shows a preview (iframe) with the real frontend markup and CSS. Headline, text, button labels,
alignment and overlay update while you type, the language tabs switch the preview language.

**Headline, text and buttons can each be positioned on their own**: drag an element to move it, drag the handle on the right edge of a
moved element to change its width. As long as nothing was moved, the three elements stay together in one block. The first time you
move something, every element gets its own position (starting where it is now).

**Width per language**: a text that is longer in one language breaks differently in a box of the same width. Open the tab of that
language (not the default language) and drag the right edge of the box: the width is then saved for this language only (desktop and
mobile separately), the position stays shared. A note under the preview shows when you are editing the width of a language; *Use default
widths* removes them again. The website uses the width of the language the page is shown in.

Use *Desktop* / *Mobile* to give small screens their own layout; without a mobile layout the desktop layout is used. *Reset position*
returns to the default: in the desktop view it clears desktop and mobile, in the mobile view only the mobile layout.

* Positions are stored in percent of the slide (`x`, `y`, `w`) per element and output as CSS custom properties `--sw-x`, `--sw-y`,
  `--sw-w` (small screens: `--sw-xm`, `--sw-ym`, `--sw-wm`) on one block per element:
  `.swiper-slide__content--free.swiper-slide__content--blk1` (`--blk2` ..., `--buttons`). The small screen rules apply below 767px.
* To see your fonts and colors in the preview, enter the stylesheet(s) of your website in the field setting **Preview stylesheets**,
  one per line, e.g. `/site/templates/styles/main.css`. The preview is rendered at 1440px (desktop) or 390px (mobile) and scaled to fit.
* In your own `slide.php` view: `$slide->layout()` is not null when the elements are positioned separately, `$slide->elementStyle('blk1')`
  returns the inline style of an element; otherwise `$slide->textBoxStyle()` / `$slide->textPosition` position the single block. Copy the
  default `views/slide.php` as a starting point.

## Text blocks

A slide has several free text blocks instead of a fixed headline and text. Each block is a rich text editor; the field setting
**Text blocks per slide** (1-8, default 4) sets how many exist. Block 1 is always shown, **Add text block** reveals the next one and
the **x** next to a block empties and hides it (empty blocks are not saved or output). Every block is a `<div class="swiper-slide__block">`
(no heading tags: use the editor for bold or bigger text) and has its own position, background box and mobile text size in the preview.
Slides saved before this feature are converted automatically: the old headline becomes block 1, the old text block 2 (positions,
backgrounds and mobile sizes are taken over).

### Hide on desktop or mobile

Every text block and the buttons have a **Hide on** row with two toggles (*Desktop*, *Mobile*) in the preview controls. A pressed toggle hides the element
on that device class: the frontend adds the class `swiper-hide-desktop` (hidden from 768 px) or `swiper-hide-mobile` (hidden below 768 px) to the block.
In the preview the element stays visible but faded in the view where it is hidden, so it can still be moved.

## Custom fonts

Fonts you add are offered in the font dropdown of the editors, shown in the preview and the editing areas, and loaded on the website
automatically (only the families a slide really uses, with `font-display: swap`).

- **Fonts folder:** put font files (`woff2` recommended, also `woff`, `ttf`, `otf`) into `/site/assets/SwiperSlider/fonts/` (the folder is created
  when you open the field settings; you can change it there). It lies outside the module, so module updates never touch it. Weight and style come from
  the file name: `Montserrat-700-italic.woff2`, `Open_Sans-BoldItalic.woff2`, `Lora[wght].woff2` (variable font).
- **Search the site:** the button *Search site for fonts* in the field settings saves the form and searches `/site/templates` and `/site/assets`
  (not cache, logs, sessions, backups) for font files and for `@font-face` rules in CSS files. Tick the fonts to offer. Fonts marked *(CSS)* are
  already loaded by your website CSS and are not written again; for the others the module writes the `@font-face` rules.
- Fonts from a CDN such as Google Fonts are not found; add them to **Font families in the editor** by hand.
- Make sure the license of a font allows its use on a website.

## Typography

The **Styles** dropdown of both editors offers upper case, small caps, three letter spacings and three line heights (stored as the classes
`swiper-uppercase`, `swiper-smallcaps`, `swiper-ls-narrow|wide|wider`, `swiper-lh-tightest|tighter|tight|normal|loose`, defined in `slider.css`; change the values

**Text effects** (dropdown "Effects" next to "Styles" in the text editor): `swiper-fx-soft|hard|echo|outline-dark|outline-light|glow|long` on a `<span>`, one per text, combinable with the typography classes above. The effects are defined in `classes/SwiperSliderEffects.php` (editor, preview, sanitizer) and in `slider.css` (website); change both when you adjust a value. The editor plugin is `assets/admin/ckplugins/swiperfx/`.
there). The line height is stored as `data-swiper-lh` in the editor and converted to the class when saving. It applies to the paragraph (headline: the selected lines). The toolbar also has subscript, superscript and a special character
dialog (dashes, bullets, arrows, quotes, ©, ®, ™, € and more).

## Text alignment

Text blocks are aligned with the alignment buttons of the CKEditor. The **buttons** have their own **Alignment** (left, center, right) in the Buttons card. Slides saved with the former general alignment keep it for their text blocks.

The **Overlay darkness** slider (0-80%) sits below the preview and darkens the whole image so light text stays readable.

## CSS frameworks (UIkit, Bootstrap)

Field settings, group **CSS framework**:

- **Framework preset** – `UIkit 3`, `Bootstrap 5`, `Pico 2` or `Bulma 1`. Buttons get the framework classes (`uk-button uk-button-primary`,
  `btn btn-primary`; the module's button style name decides the variant), the prev/next arrows use the
  framework's own markup (`uk-slidenav-previous`, `carousel-control-prev-icon`) and, with UIkit, the bullets become a
  `uk-dotnav`. Bootstrap keeps Swiper's bullets because it has no stand-alone dot navigation.
  With a preset the pagination types are drawn by the framework as well: UIkit 3 shows the progress bar as
  `uk-progress` and the number indicator ("Fraction") as a `uk-label` ("2 / 5"), Bootstrap 5 shows the progress bar as
  `progress` and the number indicator as a `badge`. They are updated by the module's own paging code (`renderCustom`), so no extra script is needed.
  Everything else (Pico, Bulma) keeps Swiper's look.
  Pico 2 and Bulma 1 have no slider elements at all, so only the buttons are adapted (Pico: `role="button"` plus
  `secondary`/`contrast`/`outline`; Bulma: `button is-primary`, `is-link`, `is-light`, ...) and arrows and bullets keep
  Swiper's look (use *Arrow class* / *Pagination class* or your own CSS).
  With a preset the style select of a button offers the framework's own styles, named by their CSS classes
  (UIkit: `uk-button-default`, `uk-button-primary`, `uk-button-secondary`, `uk-button-danger`, `uk-button-text`) and the framework's
  base class (`uk-button`, `btn`, `button`) is always added. Frameworks with button sizes (UIkit `uk-button-small`/`-large`,
  Bootstrap `btn-sm`/`btn-lg`, Bulma `is-small`/`is-normal`/`is-medium`/`is-large`) also get a size select; Pico has none. The field setting *Button styles* is only used without a preset.
- **Plain styling** – switches the module's own button look off (padding, colors, border). Always on with a preset.
  Colors, padding and corner radius that you set per element in the slide editor still apply.
- **Button class / Arrow class / Pagination class** – extra classes for every button, the arrows and the pagination.
  They work with or without a preset (e.g. your own framework). Single buttons can add more classes in the slide editor.

The framework's CSS and JavaScript (UIkit also needs its icons script) must be loaded by your website; this module does not
load them. The admin preview reads the stylesheets from your website, so it shows the same look.

### Adding a framework

A framework is one JSON file, no code: `frameworks/NAME.json` in the module (UIkit, Bootstrap, Pico and Bulma are there as examples).
Put your own file into `/site/templates/SwiperSlider/frameworks/NAME.json` so updates of the module do not touch it; a file with the
same name there replaces the module's file. The name of the file is the value stored in the field setting, it shows up in
*Framework preset* with its `label`.

```json
{
    "label": "My Framework",
    "buttons": {
        "base": "btn",
        "attrs": "",
        "styles": { "primary": "btn-primary", "secondary": "btn-secondary" },
        "default": "btn-primary"
    },
    "arrows": null,
    "dots": null
}
```

`buttons.styles` maps a style key (stored with the button) to the framework's classes; these classes are what the editor sees in the
style select. `buttons.sizes` does the same for the size select (leave it out when the framework has no button sizes). `arrows`, `dots` and `custom` (progress bar, number indicator) are optional; `null` keeps Swiper's own look. See
`frameworks/uikit.json` for all keys.
Own templates copied to `/site/templates/SwiperSlider/` should use the new variables of `slider.php`
(`$arrowPrevHtml`, `$arrowNextHtml`, `$paginationParts`) and `$renderer->buttonClasses($button)` in `slide.php`.

## Own tab in the page editor

Field settings, tab **Input**: tick **Show in its own tab** (and optionally enter a **Tab label**, default is the field label).
The slider then appears in a tab next to *Content* instead of between the other fields. This is ProcessWire's own
"Presentation: Tab" in one step; hidden or locked presentations are not changed.

## Accordion in the slide list

In the list view of the field every slide is closed after the page has loaded: a header with an arrow, the title
(first text of the first language, else the file name) and an "Unpublished" badge. A click on the header, the thumbnail or the row (or Enter / Space
on the header) opens the slide's settings. Opening a slide closes the one that was open. Slides that were just uploaded start open. The thumbnail stays visible and can still
be dragged to sort, and the trash icon works on a closed slide. The grid view keeps its edit panel.

## Crop frames (image section)

When an image ratio (and, without a separate mobile image, a mobile ratio) is set, every slide shows the whole image with dashed frames in these ratios. Drag the frames to choose the section: the position is stored as the ProcessWire focus point of the image (the original file is not changed) and the preview updates live. A frame cannot be resized; the focus zoom is not used. A separate mobile image has its own focus point in the core image editor.

The orange (mobile) frame has its own section: it is stored per slide as `cropMobile` (top/left in percent) and used for the mobile crop of the main image in the frontend and the preview. Until it is moved it follows the white frame; a double click on it resets it.

The orange frame always lies inside the white one: it is the largest frame of the mobile ratio that fits into the desktop frame (e.g. 4:3 inside 3:1 is as high as the 3:1 frame), and it can only be moved inside it. So the mobile view never shows anything the desktop view does not show; the frontend cuts the mobile image from exactly this section (ProcessWire `cropExtra`), the preview shows the same. Without a desktop ratio the white frame is the whole image.

## Button colors (per button)

Every button has its own "Styling" card: background (with opacity, padding and corner radius), background on hover, text color and text color on hover. Empty = the CSS file decides (hover: same as normal). The values are stored in the button row (`bg`, `bgA`, `bgP`, `bgR`, `fg`, `fgH`, `bgH`) and rendered as inline CSS custom properties on the button (`--sw-b-bg`, `--sw-b-pad`, `--sw-b-rad`, `--sw-b-fg`, `--sw-b-fgh`, `--sw-b-bgh`). Only the button size stays a setting of the whole slide. Slides saved with the former slide-level colors (`btnText`, `btnTextHover`, `btnBgHover`, background of the buttons) show those values in every button and move them into the buttons on the next save.

## Mobile line and letter spacing

In the mobile view the settings of a text block (gear on the block) have "Mobile line spacing" and "Mobile letter spacing" with − / + buttons. The first click starts from the value the text has now; "Auto" removes the override. Stored per block as `mobileType` (line height factor 0.8–3, letter spacing −0.1–0.5 em) and applied below 767 px with `--sw-m-lh` / `--sw-m-ls`. Buttons are not affected.

## Translations

`languages/de.csv` is a ProcessWire translation file (same format as the CSV export of
Setup > Languages: columns `en`, `de`, `description`, `file`, `hash`) with the German translation of every
text of the module. Import it at Setup > Languages > German > "Add file" (CSV upload field), then save.
For another language copy the file, rename the second column to the language name and translate it.
Placeholders such as `%d`, `%s` and `{{index}}` must stay unchanged.

The same German texts are in `RockLanguage/DE/*.json` (one file per PHP file), which ProcessWire reads without an import. Both must be kept in step: every new text goes into the JSON files (under `translations`, key = md5 of the English text) and into `languages/de.csv`.

## Every button is an element

On small screens (below 768 px) the text size also follows the slider width relative to a 390 px phone, as the preview shows it: in a wider "mobile" window (tablet, narrow browser) the text grows together with the boxes instead of staying phone-sized.

Like the text blocks, every button is an element of its own (`btn1`, `btn2` ... `btn20`, in the order of the button list): own position and width (desktop and mobile), timeline, text alignment, "hide on desktop / mobile" and mobile text size. Slides saved before use the former shared settings of all buttons for every button; the buttons start below each other and keep their settings once the slide is saved. Without separate positions (one shared text box) the buttons still stand side by side.

## Checklist per slide

Every slide has a checklist at the end of its settings, and a number of open points in the header of a closed slide. It only gives hints and blocks nothing:
- **Image:** description for screen readers (without one the first text is used), image size against the sizes the slider makes
- **Buttons:** label, link, and linked pages that are gone or not public (such buttons are not shown on the website)
- **Translations:** texts, button labels and the image description that are missing in a language (visitors then see the default language)
- **Timeline:** elements that start after the slider has moved on, or are still visible when it does
- **Hidden elements:** elements that are hidden on desktop and on mobile, so nobody sees them

The checklist shows the state of the last save. The checks are in `classes/SwiperSliderChecks.php`.

## Image sizes (srcset)

Images are delivered with `srcset` in fixed steps, so a logo that is shown 350 px wide is not delivered at 1600 px. The slider makes the smaller versions itself; the original is only used when it is already small enough. The image settings of a slide show the size the image is displayed at, and the size that is delivered. The design width is the option "preview width" (default 1440 px).

## Tests

The tests are in the folder `tests`. The PHP tests need PHPUnit (Composer), the JavaScript tests need Node.js (npm). They are not part of the download archive of a release (see `.gitattributes`).

```
composer install
```

On GitHub the workflow `.github/workflows/tests.yml` runs on every push and pull request: a syntax check of all PHP files with PHP 8.1 to 8.4 (the module requires 8.1), PHPUnit with PHP 8.2 to 8.4 (PHPUnit 11 needs 8.2), Vitest and the Playwright tests of the website. The integration tests and the tests of the admin preview need a ProcessWire installation and are run locally.

**Unit tests** (fast, no ProcessWire needed):

```
vendor/bin/phpunit
```

**Integration tests** (save in the admin, round trip of a slider, multilingual save, website output, module setup, replacing an image, packed form fields, hostile data) boot a real ProcessWire installation and use its database and files. Run them only against a development installation, never against a live site. Set `PW_ROOT` to the ProcessWire root (the folder with `index.php`, `wire/` and `site/`):

```
set PW_ROOT=C:\laragon\www\mysite
vendor\bin\phpunit -c phpunit-integration.xml
```

(Linux/macOS: `PW_ROOT=/var/www/mysite vendor/bin/phpunit -c phpunit-integration.xml`.) Without `PW_ROOT` the ProcessWire root is expected five folders above `tests/integrationtests`, which is the case when the module is installed in `site/modules/SwiperSlider`. Test data is named `swiperslider-test-...` and removed again after each test.

**JavaScript tests** (`tests/jstests`, Vitest with jsdom, fast): start of the sliders, configuration, arrows and pagination, text scaling, alt text of mobile images. For the admin preview (`SwiperPreview.js`) they test the data helpers (positions, boxes, colors, styles, zoom, crop) and the zones next to the arrows and the pagination. The file has no exports; the test adds a line that hands the functions out, the file itself is not changed. For the admin form (`InputfieldSwiperSlider.js`) they test the submit handler: the settings of a slide are packed into one field (because of `max_input_vars`), settings of elements that do not exist are left out, and a form with too many fields is stopped with a message. `tests/fixtures/pack-contract.json` is shared with an integration test, so the packing in the browser and the unpacking on the server cannot drift apart.

```
npm install
npm test
```

**Browser tests** (`tests/e2e`, Playwright with real Chromium): they load the real `slider.css`, Swiper and `slider-init.js` and measure the layout, for example that free text blocks keep out of the arrows and the pagination, and that the arrow strip of the admin preview matches the real arrows of the website.

```
npx playwright install chromium
npm run test:e2e
```

The accessibility tests (`tests/e2e/accessibility.spec.js`, axe-core) check the markup of the module on desktop and phone without any setup. To check the real website too, set `PW_SITE_URL` (for example `set PW_SITE_URL=http://webseite2.test/`).

The tests of the admin preview (`tests/e2e/admin-preview.spec.js`: dragging, width, keeping inside the slide, undo/redo) need a real ProcessWire admin. They are skipped unless these environment variables are set (use a test page, nothing is saved):

```
set PW_EDIT_ID=1234
set PW_ADMIN_URL=http://webseite2.test/processwire/
set PW_ADMIN_USER=admin
set PW_ADMIN_PASS=...
npm run test:e2e
```

`npm run test:all` runs both. If a Chromium is already installed, `PW_CHROMIUM_PATH` can point to it.
