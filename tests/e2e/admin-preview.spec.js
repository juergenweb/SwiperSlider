const { test, expect } = require('@playwright/test');

/**
 * Dragging and scaling in the preview of the ProcessWire admin (assets/admin/SwiperPreview.js).
 *
 * These tests run against a REAL admin page of a local ProcessWire. They are skipped unless the page is given:
 *
 *   PW_EDIT_ID     id of a page with a slider field and a first slide that has a text block (block 1)
 *   PW_EDIT_TAB    optional, label of the tab that holds the slider field (otherwise all tabs are tried)
 *   PW_ADMIN_URL   optional, address of the admin (default http://webseite2.test/processwire/)
 *   PW_EDIT_URL    optional, the whole edit address instead of PW_EDIT_ID
 *   PW_ADMIN_USER  login of an admin
 *   PW_ADMIN_PASS  its password
 *
 * Use a test page: the tests change the layout in the form, but never save it (the page is left without saving).
 */
const ADMIN_URL = (process.env.PW_ADMIN_URL || 'http://webseite2.test/processwire/').replace(/\/?$/, '/');
const EDIT_URL = process.env.PW_EDIT_URL || (process.env.PW_EDIT_ID ? ADMIN_URL + 'page/edit/?id=' + encodeURIComponent(process.env.PW_EDIT_ID) : '');
const USER = process.env.PW_ADMIN_USER;
const PASS = process.env.PW_ADMIN_PASS;

test.skip(!EDIT_URL || !USER || !PASS, 'set PW_EDIT_URL, PW_ADMIN_USER and PW_ADMIN_PASS to run the tests of the admin preview');

/** Not logged in: the login happens once in global-setup.js */
if(EDIT_URL && USER && PASS) test.use({ storageState: require('./global-setup').AUTH_FILE });

/**
 * The slider field often sits in a tab of the page (and is loaded when the tab is opened): PW_EDIT_TAB names it,
 * otherwise the tabs are opened one after the other until the slides show up.
 */
async function openTabWithSlider(page) {
  const found = () => page.locator('.InputfieldSwiperSlider .gridImage').count().then((n) => n > 0);
  const visible = () => page.locator('.InputfieldSwiperSlider .gridImage').first().isVisible();
  if(await found() && await visible()) return;
  const tabs = page.getByRole('tab');
  const wanted = process.env.PW_EDIT_TAB;
  if(wanted) {
    await tabs.filter({ hasText: wanted }).first().click();
    return;
  }
  const names = (await tabs.allInnerTexts()).map((t) => t.trim());
  for(let i = 0; i < names.length; i++) {
    if(!names[i] || /ansehen|view|löschen|delete|trash/i.test(names[i])) continue; // these leave the page
    await tabs.nth(i).click();
    await page.waitForTimeout(800);
    if(await found() && await visible()) return;
  }
}

/**
 * Opens the page with the slider and the first slide whose preview shows the text block 1 (slides are closed rows:
 * a click on the row opens one, the others close). Returns that preview and the frame inside it.
 */
async function openPreview(page) {
  await page.setViewportSize({ width: 1500, height: 1000 });
  await page.goto(EDIT_URL);
  if(await page.locator('input[name="login_name"]').count()) throw new Error('Not logged in: global-setup.js did not run or the login expired');
  await openTabWithSlider(page);
  const items = page.locator('.InputfieldSwiperSlider .gridImage');
  await items.first().waitFor({ state: 'visible', timeout: 20000 });
  const count = await items.count();
  for(let i = 0; i < count; i++) {
    const item = items.nth(i);
    if(!(await item.evaluate((el) => el.classList.contains('SwiperItem--open')))) await item.locator('.SwiperItem__head').first().click();
    const preview = item.locator('.SwiperPreview').first();
    const frame = preview.frameLocator('iframe.SwiperPreview__iframe');
    try {
      await frame.locator('.sw-layer [data-el="blk1"]').waitFor({ state: 'visible', timeout: 8000 });
    } catch(err) {
      continue; // this slide has no text block 1 (or no preview): the next one
    }
    await preview.scrollIntoViewIfNeeded();
    await page.waitForTimeout(1800); // the frames are measured again after fonts and images (150, 500, 1500 ms)
    return { preview, frame };
  }
  throw new Error('No slide with a text block 1 found on ' + EDIT_URL + ' (use a page whose slider has a slide with text)');
}

const layout = async (preview, view = 'desktop') => JSON.parse(await preview.locator('input[data-set="' + view + '"]').inputValue());

/** Drags from one point to another with small steps (Alt: no sticking to guide lines) */
async function drag(page, from, to, { alt = true } = {}) {
  if(alt) await page.keyboard.down('Alt');
  await page.mouse.move(from.x, from.y);
  await page.mouse.down();
  const steps = 12;
  for(let i = 1; i <= steps; i++) await page.mouse.move(from.x + (to.x - from.x) * i / steps, from.y + (to.y - from.y) * i / steps);
  await page.mouse.up();
  if(alt) await page.keyboard.up('Alt');
}

const center = (b) => ({ x: b.x + b.width / 2, y: b.y + b.height / 2 });

/**
 * The handle of the text block that is shown: the right one, or the left one for blocks in the right half. The blocks are
 * rebuilt after a click (select), so the handle is looked for until one with a size exists.
 */
async function shownHandle(page, frame) {
  const sel = '.sw-layer [data-el="blk1"] > .sw-handle';
  let found = null;
  for(let i = 0; i < 40 && !found; i++) {
    for(const side of ['r', 'l']) {
      const box = await frame.locator(sel + '-' + side).boundingBox().catch(() => null);
      if(box && box.width > 0 && box.height > 0) { found = { box, left: side === 'l' }; break; }
    }
    if(!found) await page.waitForTimeout(150);
  }
  if(!found) throw new Error('No handle with a size on the text block 1 (it is a full-width, locked or own-size element?)');
  return found;
}

test.describe('admin preview: dragging', () => {
  test('a text block follows the mouse', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    const slideBox = await frame.locator('.swiper-slide').first().boundingBox();
    const before = (await layout(preview)).blk1;
    const box = await block.boundingBox();
    // towards the middle of the slide, so no edge or arrow is in the way
    const sx = before.x < 50 ? 1 : -1, sy = before.y < 50 ? 1 : -1;
    const dx = 50 * sx, dy = 30 * sy;
    await drag(page, center(box), { x: center(box).x + dx, y: center(box).y + dy });

    const after = (await layout(preview)).blk1;
    expect(after.x - before.x).toBeCloseTo(dx / slideBox.width * 100, 0);
    expect(after.y - before.y).toBeCloseTo(dy / slideBox.height * 100, 0);
    expect(after.w).toBe(before.w); // moving does not change the width
  });

  test('a text block cannot be dragged out of the slide', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    const slide = await frame.locator('.swiper-slide').first().boundingBox();
    const box = await block.boundingBox();
    for(const target of [{ x: slide.x + slide.width + 400, y: slide.y + slide.height + 400 }, { x: slide.x - 400, y: slide.y - 400 }]) {
      const from = center(await block.boundingBox());
      await drag(page, from, target);
      const now = await block.boundingBox();
      const tol = 2;
      expect(now.x).toBeGreaterThanOrEqual(slide.x - tol);
      expect(now.y).toBeGreaterThanOrEqual(slide.y - tol);
      expect(now.x + now.width).toBeLessThanOrEqual(slide.x + slide.width + tol);
      expect(now.y + now.height).toBeLessThanOrEqual(slide.y + slide.height + tol);
    }
    const l = (await layout(preview)).blk1;
    expect(l.x).toBeGreaterThanOrEqual(-0.5);
    expect(l.y).toBeGreaterThanOrEqual(-0.5);
  });

  test('the frame stays out of the strip next to the arrows', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    const slide = await frame.locator('.swiper-slide').first().boundingBox();
    // drag to the far left edge at the height of the arrows (the middle of the slide)
    await drag(page, center(await block.boundingBox()), { x: slide.x - 200, y: slide.y + slide.height / 2 });
    const l = (await layout(preview)).blk1;
    // the arrow (12 px offset + 41.6 px) and the gap (8 px) are about 4.5 % of a 1440 px slide: the block must not start at 0
    const strip = (12 + 41.6 + 8) / 1440 * 100;
    const arrowZone = await frame.locator('.swiper-button-prev').count();
    if(arrowZone) expect(l.x).toBeGreaterThan(strip * 0.5);
  });

  test('moving with the arrow keys changes the position a little', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    const before = (await layout(preview)).blk1;
    await block.click();
    // the keys are read inside the preview: its document must have the focus
    await block.evaluate((el) => el.ownerDocument.defaultView.focus());
    await page.keyboard.press(before.x < 50 ? 'ArrowRight' : 'ArrowLeft');
    const after = (await layout(preview)).blk1;
    expect(Math.abs(after.x - before.x)).toBeGreaterThan(0);
    expect(Math.abs(after.x - before.x)).toBeLessThan(5);
  });
});

test.describe('admin preview: width of a text block', () => {
  test('the width stays between the minimum and the edge of the slide', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    await block.click();
    const slide = await frame.locator('.swiper-slide').first().boundingBox();
    const before = (await layout(preview)).blk1;
    const { box: h, left } = await shownHandle(page, frame);

    // as far as possible to the right (right handle) or left (left handle) = wider; the opposite = narrower
    const wide = { x: left ? slide.x - 300 : slide.x + slide.width + 300, y: center(h).y };
    const narrow = { x: left ? slide.x + slide.width + 300 : slide.x - 300, y: center(h).y };

    await drag(page, center(h), wide);
    const widest = (await layout(preview)).blk1;
    expect(widest.w).toBeGreaterThanOrEqual(before.w - 0.1);
    expect(widest.x).toBeGreaterThanOrEqual(-0.1);
    expect(widest.x + widest.w).toBeLessThanOrEqual(100.1);

    await page.waitForTimeout(400);
    const h2 = (await shownHandle(page, frame)).box;
    await drag(page, center(h2), narrow);
    const narrowest = (await layout(preview)).blk1;
    // The lower limit is the narrowest frame in which the text still fits (textLimits(): 0.5 % at the least), not MIN_WIDTH
    expect(narrowest.w).toBeGreaterThanOrEqual(0.5 - 0.1);
    expect(narrowest.w).toBeLessThanOrEqual(widest.w);
    const info = await block.evaluate((el) => {
      const b = el.querySelector('.swiper-slide__block');
      return { text: (b.textContent || '').trim().slice(0, 60), blockPx: Math.round(b.getBoundingClientRect().width), framePx: Math.round(el.getBoundingClientRect().width), overflow: b.scrollWidth > b.clientWidth + 1 };
    });
    test.info().annotations.push({ type: 'narrowest', description: JSON.stringify({ w: narrowest.w, ...info }) });
    expect(info.overflow, 'the text does not stick out of its block: ' + JSON.stringify(info)).toBe(false);
  });

  test('the left edge or the right edge stays where it was', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    await block.click();
    const slide = await frame.locator('.swiper-slide').first().boundingBox();
    const before = (await layout(preview)).blk1;
    await page.waitForTimeout(400);
    const { box: h, left: useLeft } = await shownHandle(page, frame);
    await drag(page, center(h), { x: center(h).x + (useLeft ? 60 : -60), y: center(h).y });
    const after = (await layout(preview)).blk1;
    if(useLeft) expect(after.x + after.w).toBeCloseTo(before.x + before.w, 0); // right edge stays
    else expect(after.x).toBeCloseTo(before.x, 0); // left edge stays
    expect(slide.width).toBeGreaterThan(0);
  });
});

test.describe('admin preview: undo', () => {
  test('undo and redo take a drag back and forth', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    const start = await preview.locator('input[data-set="desktop"]').inputValue();
    const before = JSON.parse(start).blk1;
    const box = await block.boundingBox();
    const sx = before.x < 50 ? 1 : -1;
    await drag(page, center(box), { x: center(box).x + 70 * sx, y: center(box).y });
    const moved = await preview.locator('input[data-set="desktop"]').inputValue();
    expect(moved).not.toBe(start);

    await page.waitForTimeout(1500); // the snapshot is taken when the values have been stable for one check
    await preview.locator('.SwiperPreview__hist--undo').first().click();
    await expect.poll(() => preview.locator('input[data-set="desktop"]').inputValue()).toBe(start);

    await preview.locator('.SwiperPreview__hist--redo').first().click();
    await expect.poll(() => preview.locator('input[data-set="desktop"]').inputValue()).toBe(moved);
  });

  test('Ctrl+Z in the preview undoes the drag', async ({ page }) => {
    const { preview, frame } = await openPreview(page);
    const block = frame.locator('.sw-layer [data-el="blk1"]');
    const start = await preview.locator('input[data-set="desktop"]').inputValue();
    const before = JSON.parse(start).blk1;
    const box = await block.boundingBox();
    await drag(page, center(box), { x: center(box).x + 70 * (before.x < 50 ? 1 : -1), y: center(box).y });
    await page.waitForTimeout(1500);
    await block.click({ position: { x: 3, y: 3 }, trial: true }).catch(() => {});
    await page.keyboard.press('Control+z');
    await expect.poll(() => preview.locator('input[data-set="desktop"]').inputValue()).toBe(start);
  });
});

test.describe('admin preview: the layout is sent with the form', () => {
  test('the layout field holds numbers for every element, rounded to one decimal place', async ({ page }) => {
    const { preview } = await openPreview(page);
    const l = await layout(preview);
    for(const [name, b] of Object.entries(l)) {
      for(const k of ['x', 'y', 'w']) {
        expect(typeof b[k], name + '.' + k).toBe('number');
        expect(Math.round(b[k] * 10) / 10, name + '.' + k).toBe(b[k]);
      }
    }
  });
});
