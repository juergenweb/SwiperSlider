const { test, expect } = require('@playwright/test');
const { openPage, sliderPage, freeBlock } = require('./fixture');

/**
 * The admin preview (assets/admin/SwiperPreview.js, Preview.prototype.obstacles) keeps a strip next to the arrows free:
 * (offset + arrow width + 8 px gap), with the numbers of slider.css. These tests measure the REAL arrows in the browser,
 * so the numbers of the preview cannot drift away from the website unnoticed.
 */
const GAP = 8; // GAP of avoidControls() in slider-init.js

/** Strip (px) the preview formula reserves next to an arrow */
function previewStrip({ size = 'm', mobile = false, mk = 0 }) {
  let k = size === 's' ? 12 / 16 : size === 'l' ? 21 / 16 : 1;
  if(mobile && mk) k *= mk / 100;
  return (mobile && mk ? 8 : 12) + 41.6 * k + GAP;
}

async function arrowStrip(page) {
  return page.evaluate(() => {
    const slider = document.querySelector('.swiper').getBoundingClientRect();
    const prev = document.querySelector('.swiper-button-prev').getBoundingClientRect();
    const next = document.querySelector('.swiper-button-next').getBoundingClientRect();
    return { prev: prev.right - slider.left + 8, next: slider.right - next.left + 8, prevW: prev.width, prevLeft: prev.left - slider.left };
  });
}

test.describe('arrow strip: preview formula = website', () => {
  for(const size of ['s', 'm', 'l']) {
    test('desktop, arrow size ' + size, async ({ page }) => {
      await page.setViewportSize({ width: 1200, height: 700 });
      await openPage(page, sliderPage({ wrapClass: size === 'm' ? '' : 'swiper-slider--arrows-' + size }));
      const m = await arrowStrip(page);
      expect(m.prev).toBeCloseTo(previewStrip({ size }), 1);
      expect(m.next).toBeCloseTo(previewStrip({ size }), 1);
    });
  }

  for(const mk of [85, 75, 60]) {
    test('small screen, arrow size on small screens ' + mk + ' %', async ({ page }) => {
      await page.setViewportSize({ width: 390, height: 700 });
      await openPage(page, sliderPage({ wrapClass: 'swiper-slider--arrows-mk-' + mk }));
      const m = await arrowStrip(page);
      expect(m.prev).toBeCloseTo(previewStrip({ mobile: true, mk }), 1);
      expect(m.next).toBeCloseTo(previewStrip({ mobile: true, mk }), 1);
    });
  }

  test('small screen without a set arrow size keeps the desktop values', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 700 });
    await openPage(page, sliderPage());
    const m = await arrowStrip(page);
    expect(m.prev).toBeCloseTo(previewStrip({ mobile: true }), 1);
  });

  test('the arrow is 12 px from the edge', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 700 });
    await openPage(page, sliderPage());
    expect((await arrowStrip(page)).prevLeft).toBeCloseTo(12, 1);
  });
});

test.describe('free text blocks keep out of the arrows and the pagination', () => {
  async function box(page, id) {
    return page.evaluate((id) => {
      const slide = document.querySelector('.swiper-slide').getBoundingClientRect();
      const r = document.querySelector('#' + id + ' p').getBoundingClientRect();
      return { l: r.left - slide.left, r: r.right - slide.left, t: r.top - slide.top, b: r.bottom - slide.top };
    }, id);
  }

  test('a block at the left edge is moved right of the arrow', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 700 });
    await openPage(page, sliderPage({ blocks: freeBlock('a', 0, 40, 30) }));
    const b = await box(page, 'a');
    expect(b.l).toBeGreaterThanOrEqual(previewStrip({}) - 1);
  });

  test('a block at the right edge is moved left of the arrow', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 700 });
    await openPage(page, sliderPage({ blocks: freeBlock('a', 75, 40, 25) }));
    const b = await box(page, 'a');
    expect(b.r).toBeLessThanOrEqual(1200 - previewStrip({}) + 1);
  });

  test('a block in the middle stays where it is', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 700 });
    await openPage(page, sliderPage({ blocks: freeBlock('a', 30, 40, 40) }));
    const b = await box(page, 'a');
    expect(b.l).toBeCloseTo(360, 0);
  });

  test('a block at the bottom ends above the pagination', async ({ page }) => {
    await page.setViewportSize({ width: 1200, height: 700 });
    await openPage(page, sliderPage({ blocks: freeBlock('a', 30, 92, 40) }));
    const g = await page.evaluate(() => {
      const slide = document.querySelector('.swiper-slide').getBoundingClientRect();
      return document.querySelector('.swiper-pagination').getBoundingClientRect().top - slide.top;
    });
    const b = await box(page, 'a');
    expect(b.b).toBeLessThanOrEqual(g - GAP + 1);
  });
});

test.describe('text scaling', () => {
  test('--sw-w-scale follows the slider width', async ({ page }) => {
    await page.setViewportSize({ width: 720, height: 700 });
    await openPage(page, sliderPage({ designWidth: 1440 }));
    const v = await page.evaluate(() => document.querySelector('.swiper-slider').style.getPropertyValue('--sw-w-scale'));
    expect(v).toBe('0.500');
  });

  test('changes when the window is resized', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 700 });
    await openPage(page, sliderPage({ designWidth: 1440 }));
    await page.setViewportSize({ width: 360, height: 700 });
    await page.waitForTimeout(150);
    const v = await page.evaluate(() => document.querySelector('.swiper-slider').style.getPropertyValue('--sw-w-scale'));
    expect(v).toBe('0.250');
  });
});
