const { test, expect } = require('@playwright/test');
const { openPage } = require('./fixture');

/**
 * Accessibility of the website output, checked with axe-core in a real browser.
 *
 * 1. A page with the markup of the module (views/slider.php, views/slide.php) and the real Swiper a11y settings:
 *    runs everywhere, also in CI.
 * 2. The real website (PW_SITE_URL, e.g. http://webseite2.test/): only when PW_SITE_URL is set.
 *
 * Rules that depend on the page around the slider (landmarks, page title, language of the page) are switched off,
 * because they test the template of the site and not the module.
 */
const axeSource = require('node:fs').readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
const PAGE_RULES = ['region', 'landmark-one-main', 'page-has-heading-one', 'document-title', 'html-has-lang', 'html-lang-valid'];

// 1x1 px image as a data URI: the test needs no files
const IMG = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

function modulePage() {
  const config = JSON.stringify({
    navigation: true, pagination: { clickable: true }, loop: false, speed: 0,
    a11y: { enabled: true, prevSlideMessage: 'Previous slide', nextSlideMessage: 'Next slide', firstSlideMessage: 'This is the first slide',
      lastSlideMessage: 'This is the last slide', paginationBulletMessage: 'Go to slide {{index}}', containerMessage: 'Image slider',
      containerRoleDescriptionMessage: 'Slider', slideRole: 'group', slideLabelMessage: 'Slide {{index}} of {{slidesLength}}' },
  }).replace(/'/g, '&#39;');
  const slide = (n) => '<div class="swiper-slide"><picture class="swiper-slide__picture"><img class="swiper-slide__image" src="' + IMG + '" alt="Picture ' + n + '" width="1200" height="400"></picture>' +
    '<span class="swiper-slide__overlay swiper-slide__overlay--30" aria-hidden="true"></span>' +
    '<div class="swiper-slide__content swiper-slide__content--free" style="--sw-x:10%;--sw-y:20%;--sw-w:60%"><div class="swiper-slide__block"><h2 style="margin:0;color:#fff;background:#000">Headline ' + n + '</h2><p style="margin:0;color:#fff;background:#000">Text of slide ' + n + '</p></div></div>' +
    '<div class="swiper-slide__buttons"><a class="swiper-slide__button" href="/more-' + n + '/">More about ' + n + '</a></div></div>';
  return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Test</title><meta name="viewport" content="width=device-width,initial-scale=1">' +
    '<link rel="stylesheet" href="/assets/vendor/swiper/swiper-bundle.min.css"><link rel="stylesheet" href="/assets/frontend/slider.css"><style>body{margin:0}.swiper-slide{height:400px}</style></head><body><main>' +
    '<section id="swiper-1" class="swiper-slider" data-mobile-bp="767" data-design-width="1440" style="--swiper-slider-mobile-scale:0.7;--swiper-slider-mobile-auto:1" aria-roledescription="carousel" aria-label="Image slider">' +
    '<div class="swiper" data-swiper-config=\'' + config + '\'><div class="swiper-wrapper">' + slide(1) + slide(2) + slide(3) + '</div>' +
    '<div class="swiper-pagination"></div><div class="swiper-button-prev"></div><div class="swiper-button-next"></div></div></section></main>' +
    '<script src="/assets/vendor/swiper/swiper-bundle.min.js"></script><script src="/assets/frontend/slider-init.js"></script></body></html>';
}

/** Runs axe on the slider and returns a readable list of the violations */
async function violations(page, selector, extraDisabled = []) {
  await page.evaluate(axeSource);
  const result = await page.evaluate(async ({ selector, disabled }) => {
    const rules = {};
    disabled.forEach((id) => { rules[id] = { enabled: false }; });
    const r = await window.axe.run({ include: [[selector]] }, { rules, resultTypes: ['violations'] });
    return r.violations.map((v) => ({ id: v.id, impact: v.impact, help: v.help, nodes: v.nodes.map((n) => n.target.join(' ') + ' | ' + n.html.slice(0, 140) + ((n.any[0] && n.any[0].message) ? ' | ' + n.any[0].message : '')) }));
  }, { selector, disabled: PAGE_RULES.concat(extraDisabled) });
  return result;
}
const text = (list) => list.map((v) => v.id + ' (' + v.impact + '): ' + v.help + '\n   ' + v.nodes.join('\n   ')).join('\n');

test.describe('axe-core: markup of the module', () => {
  for(const [name, width] of [['desktop', 1200], ['phone', 390]]) {
    test(name + ': no violations', async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
      await openPage(page, modulePage());
      const list = await violations(page, '.swiper-slider');
      expect(list, text(list)).toEqual([]);
    });
  }

  test('arrows and bullets have an accessible name', async ({ page }) => {
    await openPage(page, modulePage());
    for(const sel of ['.swiper-button-prev', '.swiper-button-next', '.swiper-pagination-bullet']) {
      const labels = await page.locator(sel).evaluateAll((els) => els.map((e) => e.getAttribute('aria-label')));
      expect(labels.length, sel).toBeGreaterThan(0);
      for(const l of labels) expect((l || '').trim(), sel + ' has no aria-label').not.toBe('');
    }
  });

  test('the arrows work with the keyboard', async ({ page }) => {
    await openPage(page, modulePage());
    const next = page.locator('.swiper-button-next');
    await next.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('.swiper-slide-active')).toHaveAttribute('aria-label', /2 of 3/);
  });
});

test.describe('axe-core: the real website', () => {
  test.skip(!process.env.PW_SITE_URL, 'PW_SITE_URL is not set (e.g. http://webseite2.test/)');

  for(const [name, width] of [['desktop', 1200], ['phone', 390]]) {
    test(name + ': no violations in the slider', async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
      await page.goto(process.env.PW_SITE_URL);
      await page.waitForSelector('.swiper-slider .swiper-initialized', { timeout: 10000 });
      await page.waitForTimeout(500);
      const list = await violations(page, '.swiper-slider');
      expect(list, text(list)).toEqual([]);
    });
  }
});
