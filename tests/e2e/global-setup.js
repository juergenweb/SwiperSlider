const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('@playwright/test');

/** Where the admin tests find the login (not committed, see .gitignore) */
const AUTH_FILE = path.join(__dirname, '.auth', 'admin.json');

/**
 * Logs in to the ProcessWire admin ONCE for all admin tests (ProcessWire throttles repeated logins).
 * Only when PW_ADMIN_USER and PW_ADMIN_PASS are set; otherwise the admin tests are skipped anyway.
 */
module.exports = async function globalSetup() {
  const user = process.env.PW_ADMIN_USER, pass = process.env.PW_ADMIN_PASS;
  if(!user || !pass) return;
  const adminUrl = (process.env.PW_ADMIN_URL || 'http://webseite2.test/processwire/').replace(/\/?$/, '/');
  const browser = await chromium.launch(process.env.PW_CHROMIUM_PATH ? { executablePath: process.env.PW_CHROMIUM_PATH } : {});
  try {
    const page = await browser.newPage();
    await page.goto(adminUrl);
    if(await page.locator('input[name="login_name"]').count()) {
      await page.fill('input[name="login_name"]', user);
      await page.fill('input[name="login_pass"]', pass);
      await Promise.all([page.waitForNavigation(), page.click('button[name="login_submit"], input[name="login_submit"]')]);
    }
    if(await page.locator('input[name="login_name"]').count()) {
      const text = (await page.locator('body').innerText()).slice(0, 300).replace(/\s+/g, ' ');
      throw new Error('Login to the admin failed (wrong login, or ProcessWire throttles logins: wait a minute). ' + text);
    }
    fs.mkdirSync(path.dirname(AUTH_FILE), { recursive: true });
    await page.context().storageState({ path: AUTH_FILE });
  } finally {
    await browser.close();
  }
};
module.exports.AUTH_FILE = AUTH_FILE;
