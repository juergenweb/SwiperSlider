/**
 * Takes the screenshots for the README (docs/images/*.png) from a real ProcessWire site.
 *
 *   set PW_SITE_URL=http://webseite2.test/            page with the slider (website)
 *   set PW_EDIT_ID=1                                  page with the slider (admin)   (or PW_EDIT_URL)
 *   set PW_ADMIN_USER=...  set PW_ADMIN_PASS=...      login of an admin
 *   set PW_ADMIN_URL=http://webseite2.test/processwire/   (optional)
 *   set PW_EDIT_TAB=Startseiten Slider                (optional, tab that holds the slider)
 *   set PW_CHROMIUM_PATH=...                          (optional)
 *   npm run screenshots
 *
 * Nothing is saved in the admin. Which images are made depends on the variables that are set.
 * Look at the images before you commit them: they show the content of your test page.
 */
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('@playwright/test');

const OUT = path.join(__dirname, '..', 'docs', 'images');
const ADMIN_URL = (process.env.PW_ADMIN_URL || 'http://webseite2.test/processwire/').replace(/\/?$/, '/');
const EDIT_URL = process.env.PW_EDIT_URL || (process.env.PW_EDIT_ID ? ADMIN_URL + 'page/edit/?id=' + encodeURIComponent(process.env.PW_EDIT_ID) : '');
const SITE_URL = process.env.PW_SITE_URL || '';
const USER = process.env.PW_ADMIN_USER, PASS = process.env.PW_ADMIN_PASS;
const made = [], failed = [];

async function shot(name, fn) {
  try {
    await fn(path.join(OUT, name));
    made.push(name);
  } catch(err) {
    failed.push(name + ': ' + String(err.message || err).split('\n')[0]);
  }
}

async function website(browser) {
  for(const [name, width, scale] of [['website-desktop.png', 1200, 1], ['website-phone.png', 390, 2]]) {
    await shot(name, async (file) => {
      const context = await browser.newContext({ viewport: { width, height: 900 }, deviceScaleFactor: scale });
      try {
        const page = await context.newPage();
        await page.goto(SITE_URL);
        await page.waitForSelector('.swiper-slider .swiper-initialized', { timeout: 15000 });
        await page.waitForTimeout(1500);
        await page.locator('.swiper-slider').first().screenshot({ path: file });
      } finally {
        await context.close();
      }
    });
  }
}

async function openTabWithSlider(page) {
  const ready = async () => (await page.locator('.InputfieldSwiperSlider .gridImage').count()) > 0 && await page.locator('.InputfieldSwiperSlider .gridImage').first().isVisible();
  if(await ready()) return;
  const tabs = page.getByRole('tab');
  if(process.env.PW_EDIT_TAB) { await tabs.filter({ hasText: process.env.PW_EDIT_TAB }).first().click(); return; }
  const names = (await tabs.allInnerTexts()).map((t) => t.trim());
  for(let i = 0; i < names.length; i++) {
    if(!names[i] || /ansehen|view|löschen|delete|trash/i.test(names[i])) continue;
    await tabs.nth(i).click();
    await page.waitForTimeout(800);
    if(await ready()) return;
  }
}

async function admin(browser) {
  const context = await browser.newContext({ viewport: { width: 1500, height: 1000 } });
  try {
    const page = await context.newPage();
    await page.goto(ADMIN_URL);
    if(await page.locator('input[name="login_name"]').count()) {
      await page.fill('input[name="login_name"]', USER);
      await page.fill('input[name="login_pass"]', PASS);
      await Promise.all([page.waitForNavigation(), page.click('button[name="login_submit"], input[name="login_submit"]')]);
    }
    if(await page.locator('input[name="login_name"]').count()) throw new Error('Login to the admin failed');
    await page.goto(EDIT_URL);
    await openTabWithSlider(page);
    const items = page.locator('.InputfieldSwiperSlider .gridImage');
    await items.first().waitFor({ state: 'visible', timeout: 20000 });

    // 1. The list of slides (all rows closed)
    await shot('admin-slide-list.png', async (file) => {
      for(let i = 0, n = await items.count(); i < n; i++) {
        const item = items.nth(i);
        if(await item.evaluate((el) => el.classList.contains('SwiperItem--open'))) await item.locator('.SwiperItem__head').first().click();
      }
      await page.waitForTimeout(500);
      await page.locator('.InputfieldSwiperSlider').first().screenshot({ path: file });
    });

    // 2. One open slide with its live preview (the first slide that has a text block)
    const count = await items.count();
    for(let i = 0; i < count; i++) {
      const item = items.nth(i);
      if(!(await item.evaluate((el) => el.classList.contains('SwiperItem--open')))) await item.locator('.SwiperItem__head').first().click();
      const preview = item.locator('.SwiperPreview').first();
      try {
        await preview.frameLocator('iframe.SwiperPreview__iframe').locator('.sw-layer [data-el="blk1"]').waitFor({ state: 'visible', timeout: 8000 });
      } catch(err) { continue; }
      await preview.scrollIntoViewIfNeeded();
      await page.waitForTimeout(1800);
      await shot('admin-preview.png', (file) => preview.screenshot({ path: file }));
      await shot('admin-slide.png', (file) => item.screenshot({ path: file }));
      return;
    }
    failed.push('admin-preview.png / admin-slide.png: no slide with a text block found');
  } finally {
    await context.close();
  }
}

(async () => {
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await chromium.launch(process.env.PW_CHROMIUM_PATH ? { executablePath: process.env.PW_CHROMIUM_PATH } : {});
  try {
    if(SITE_URL) await website(browser); else console.log('PW_SITE_URL is not set: no website images');
    if(EDIT_URL && USER && PASS) await admin(browser); else console.log('PW_EDIT_ID (or PW_EDIT_URL), PW_ADMIN_USER and PW_ADMIN_PASS are not all set: no admin images');
  } finally {
    await browser.close();
  }
  made.forEach((n) => console.log('made   docs/images/' + n));
  failed.forEach((n) => console.log('FAILED ' + n));
  process.exit(failed.length ? 1 : 0);
})();
