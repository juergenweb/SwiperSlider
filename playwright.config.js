// Browser tests (real Chromium, real layout): the frontend files are loaded from the module folder.
// Normally "npx playwright install chromium" is enough. PW_CHROMIUM_PATH can point to an existing Chromium instead.
const { defineConfig } = require('@playwright/test');

module.exports = defineConfig({
  testDir: 'tests/e2e',
  testMatch: '**/*.spec.js',
  globalSetup: require.resolve('./tests/e2e/global-setup.js'), // logs in once for the admin tests (only when PW_ADMIN_USER is set)
  reporter: 'list',
  use: {
    browserName: 'chromium',
    launchOptions: process.env.PW_CHROMIUM_PATH ? { executablePath: process.env.PW_CHROMIUM_PATH } : {},
  },
});
