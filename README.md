# SwiperSlider for ProcessWire

Responsive slider for ProcessWire based on [Swiper](https://swiperjs.com) (bundled locally, no CDN).
A page can hold any number of slides. Every slide has an image, several multilingual
rich text blocks, any number of multilingual buttons and an optional separate image for small screens.

Demo: [https://www.mannikocht.com/](https://www.mannikocht.com/)

* Fieldtype `FieldtypeSwiperSlider` + Inputfield `InputfieldSwiperSlider`
* Built on `FieldtypeImage` / `InputfieldImage`: upload, drag & drop sorting, focus point, renaming and
  image resizing come from the ProcessWire core
* Slide data is stored as JSON in the `filedata` column of the field table (no extra tables)
* Requires ProcessWire 3.0.200+ and PHP 8.1+. LanguageSupport is optional (single-language sites work).
* Rich text uses `InputfieldCKEditor` (if installed; otherwise a plain textarea is used, content is sanitized either way)

<p>
  <img src="docs/images/website-desktop.png" alt="The slider on a website, desktop view" width="640">
  <img src="docs/images/website-phone.png" alt="The same slider on a phone" width="180">
</p>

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

![The live preview in the page editor](docs/images/admin-preview.png)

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
`swiper-uppercase`, `swiper-smallcaps`, `swiper-ls-narrow|wide|wider`, `swiper-lh-tightest|tighter|tight|normal|loose`, defined in `slider.css`; change the values there). The line height is stored as `data-swiper-lh` in the editor and converted to the class when saving. It applies to the paragraph (headline: the selected lines). The toolbar also has subscript, superscript and a special character
dialog (dashes, bullets, arrows, quotes, ©, ®, ™, € and more).

**Text effects** (dropdown "Effects" next to "Styles" in the text editor): `swiper-fx-soft|hard|echo|outline-dark|outline-light|glow|long` on a `<span>`, one per text, combinable with the typography classes above. The effects are defined in `classes/SwiperSliderEffects.php` (editor, preview, sanitizer) and in `slider.css` (website); change both when you adjust a value. The editor plugin is `assets/admin/ckplugins/swiperfx/`.

## Text alignment

Text blocks are aligned with the alignment buttons of the CKEditor. The **buttons** have their own **Alignment** (left, center, right) in the Buttons card. Slides saved with the former general alignment keep it for their text blocks.

The **Overlay darkness** slider (0-80%) sits below the preview and darkens the whole image so light text stays readable.

## Own tab in the page editor

Field settings, tab **Input**: tick **Show in its own tab** (and optionally enter a **Tab label**, default is the field label).
The slider then appears in a tab next to *Content* instead of between the other fields. This is ProcessWire's own
"Presentation: Tab" in one step; hidden or locked presentations are not changed.

## Accordion in the slide list

In the list view of the field every slide is closed after the page has loaded: a header with an arrow, the title
(first text of the first language, else the file name) and an "Unpublished" badge. A click on the header, the thumbnail or the row (or Enter / Space
on the header) opens the slide's settings. Opening a slide closes the one that was open. Slides that were just uploaded start open. The thumbnail stays visible and can still
be dragged to sort, and the trash icon works on a closed slide. The grid view keeps its edit panel.

![The list of slides](docs/images/admin-slide-list.png)

![One open slide](docs/images/admin-slide.png)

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

The tests are only needed if you want to work on the module. They are in the folder `tests` and are not part of the download archive of a release (see `.gitattributes`).

| Kind | Needs | Command |
|---|---|---|
| PHP unit tests | PHP 8.2+ and [Composer](https://getcomposer.org) | `composer install`, then `vendor/bin/phpunit` |
| JavaScript tests | Node.js 20+ | `npm install`, then `npm test` |
| Browser tests (layout, accessibility) | Node.js, Chromium | `npx playwright install chromium`, then `npm run test:e2e` |
| Integration tests | a ProcessWire development installation | `vendor/bin/phpunit -c phpunit-integration.xml` |
| Admin tests | a ProcessWire development installation with a login | `npm run test:e2e` with environment variables |

On GitHub the workflow `.github/workflows/tests.yml` runs on every push and pull request: a syntax check of all PHP files with PHP 8.1 to 8.5 (the module requires 8.1), PHPUnit with PHP 8.2 to 8.5 (PHPUnit 11 needs 8.2), Vitest and the browser tests of the website. The integration tests and the admin tests need a ProcessWire installation and are only run locally.

Some tests are configured with environment variables. How you set them depends on your system:

```
# Windows (Command Prompt)           # Linux / macOS
set PW_ROOT=C:\path\to\site          export PW_ROOT=/path/to/site
```

**Unit tests** are fast and need no ProcessWire. They include the security tests of the HTML sanitizer.

**Integration tests** (save in the admin, round trip of a slider, multilingual save, website output, module setup, replacing an image, packed form fields, hostile data) boot a real ProcessWire installation and use its database and files. Run them only against a development installation, never against a live site. `PW_ROOT` is the root of that installation (the folder with `index.php`, `wire/` and `site/`). If the module is installed in `site/modules/SwiperSlider`, the root is found automatically and `PW_ROOT` is not needed. Test data is named `swiperslider-test-...` and removed again after each test.

One integration test (`ModuleLifecycleTest::testUninstallAndInstallAgain`) uninstalls the three modules for real and installs them again. That deletes the module settings and is impossible on a site that has slider fields, so it is skipped unless you set `PW_LIFECYCLE=1`, and then only runs on a site without any slider field (an empty development installation).

**JavaScript tests** (`tests/jstests`, Vitest with jsdom): start of the sliders, configuration, arrows and pagination, text scaling, alt text of mobile images, the data helpers of the admin preview and the packing of the form fields before saving. `tests/fixtures/pack-contract.json` is shared with an integration test, so the packing in the browser and the unpacking on the server cannot drift apart.

**Browser tests** (`tests/e2e`, Playwright with real Chromium) load the real `slider.css`, Swiper and `slider-init.js` and measure the layout, for example that free text blocks keep out of the arrows and the pagination. `accessibility.spec.js` checks the markup of the module on desktop and phone with axe-core. If a Chromium is already installed, `PW_CHROMIUM_PATH` can point to it.

Two kinds of browser tests need a real site and are skipped without these variables:

| Variable | Meaning |
|---|---|
| `PW_SITE_URL` | A page with a slider on your development site, for example `https://example.test/`. Adds the accessibility test of the real website. |
| `PW_ADMIN_URL` | Address of the admin, for example `https://example.test/processwire/`. |
| `PW_ADMIN_USER`, `PW_ADMIN_PASS` | Login of an admin. |
| `PW_EDIT_ID` (or `PW_EDIT_URL`) | Page with a slider field, in the admin. Nothing is saved. |
| `PW_EDIT_TAB` | Optional: name of the tab that contains the slider. |

With the admin variables set, `tests/e2e/admin-preview.spec.js` tests the live preview in the real admin: dragging, width, keeping inside the slide, undo/redo.

The images of this README (`docs/images`) are made from a real site with `npm run screenshots`; the variables are described at the top of `scripts/screenshots.js`. `npm run test:all` runs the JavaScript and the browser tests.

## License

SwiperSlider is released under the [MIT License](LICENSE).

It uses [Swiper](https://swiperjs.com) (MIT) and a selection of [Lucide](https://lucide.dev) icons (ISC, parts MIT). The notices are in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md). Icons or fonts that you add yourself keep their own licenses.
