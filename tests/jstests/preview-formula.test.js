import { describe, it, expect } from 'vitest';
import { source } from './helpers.js';

/**
 * The strip next to the arrows in the admin preview is a formula in SwiperPreview.js. The browser tests
 * (tests/e2e/arrows.spec.js) check the real arrows of the website against exactly these numbers; this test makes sure
 * the formula in the source still has them, so the two cannot drift apart.
 */
describe('arrow strip formula of the admin preview', () => {
  const js = source('assets/admin/SwiperPreview.js');

  it('uses the offset and the arrow width of slider.css', () => {
    expect(js).toContain("var armW = ((mobView && mkm ? 8 : 12) + 41.6 * arrowK + 8)");
  });

  it('uses the font sizes of the arrow sizes small and large (12 px and 21 px, medium is 16 px)', () => {
    expect(js).toContain('? 12 / 16 : (/swiper-slider--arrows-l/.test(this.cfg.fwWrap || \'\') ? 21 / 16 : 1)');
  });

  it('slider.css has the same numbers', () => {
    const css = source('assets/frontend/slider.css');
    expect(css).toMatch(/width: 2\.6em;/);
    expect(css).toMatch(/swiper-button-prev \{ left: var\(--swiper-navigation-sides-offset, 12px\); \}/);
    expect(css).toMatch(/swiper-button-prev \{ left: var\(--swiper-navigation-sides-offset, 8px\); \}/);
    expect(css).toMatch(/--swiper-navigation-sides-offset|font-size: 12px/);
  });
});
