import { defineConfig } from 'vitest/config';

// Unit tests of the JavaScript (jsdom, no browser). The browser tests (real layout) are in tests/e2e, see playwright.config.js.
export default defineConfig({
  test: {
    environment: 'jsdom',
    include: ['tests/jstests/**/*.test.js'],
  },
});
