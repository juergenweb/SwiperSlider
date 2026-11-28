import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { FakeSwiper, fakeMatchMedia, runSliderInit, sliderHtml } from './helpers.js';

let media;

function setup(html, { reduceMotion = false, search = '' } = {}) {
  document.body.innerHTML = html;
  FakeSwiper.instances = [];
  globalThis.Swiper = FakeSwiper;
  media = { matches: (q) => (/prefers-reduced-motion/.test(q) ? reduceMotion : false) };
  window.matchMedia = fakeMatchMedia(media);
  window.history.replaceState({}, '', '/' + search);
  delete window.SwiperSliderModule;
  runSliderInit();
}

afterEach(() => {
  delete globalThis.Swiper;
  document.body.innerHTML = '';
  vi.restoreAllMocks();
});

describe('start of the sliders', () => {
  it('starts Swiper with the parsed configuration', () => {
    setup(sliderHtml({ config: { loop: true, speed: 600 } }));
    expect(FakeSwiper.instances).toHaveLength(1);
    expect(FakeSwiper.instances[0].config.loop).toBe(true);
    expect(FakeSwiper.instances[0].config.speed).toBe(600);
  });

  it('starts every slider of the page', () => {
    setup(sliderHtml() + sliderHtml());
    expect(FakeSwiper.instances).toHaveLength(2);
  });

  it('ignores a broken configuration', () => {
    setup(sliderHtml().replace(/data-swiper-config='[^']*'/, "data-swiper-config='{broken'"));
    expect(FakeSwiper.instances).toHaveLength(0);
  });

  it('does nothing when Swiper is not loaded', () => {
    document.body.innerHTML = sliderHtml();
    delete globalThis.Swiper;
    window.matchMedia = fakeMatchMedia({});
    expect(() => runSliderInit()).not.toThrow();
  });

  it('does not start a slider twice', () => {
    setup(sliderHtml());
    window.SwiperSliderModule.init();
    window.SwiperSliderModule.init();
    expect(FakeSwiper.instances).toHaveLength(1);
  });

  it('starts sliders that were added later (init of the public module object)', () => {
    setup(sliderHtml());
    document.body.insertAdjacentHTML('beforeend', sliderHtml());
    window.SwiperSliderModule.init();
    expect(FakeSwiper.instances).toHaveLength(2);
  });
});

describe('motion preference', () => {
  it('removes autoplay and the transition time when the visitor wants less motion', () => {
    setup(sliderHtml({ config: { autoplay: { delay: 3000 }, speed: 800 } }), { reduceMotion: true });
    const cfg = FakeSwiper.instances[0].config;
    expect(cfg.autoplay).toBeUndefined();
    expect(cfg.speed).toBe(0);
  });

  it('keeps autoplay and speed otherwise', () => {
    setup(sliderHtml({ config: { autoplay: { delay: 3000 }, speed: 800 } }));
    const cfg = FakeSwiper.instances[0].config;
    expect(cfg.autoplay).toEqual({ delay: 3000 });
    expect(cfg.speed).toBe(800);
  });
});

describe('pagination and arrows', () => {
  it('hands the pagination element of the same slider to Swiper', () => {
    setup(sliderHtml({ config: { pagination: { clickable: true } } }));
    const cfg = FakeSwiper.instances[0].config;
    expect(cfg.pagination.clickable).toBe(true);
    expect(cfg.pagination.el).toBe(document.querySelector('.swiper-pagination'));
  });

  it('drops the pagination when the element is missing', () => {
    setup(sliderHtml({ config: { pagination: { clickable: true } }, pagination: false }));
    expect(FakeSwiper.instances[0].config.pagination).toBeUndefined();
  });

  it('hands both arrows to Swiper', () => {
    setup(sliderHtml({ config: { navigation: true } }));
    const nav = FakeSwiper.instances[0].config.navigation;
    expect(nav.prevEl).toBe(document.querySelector('.swiper-button-prev'));
    expect(nav.nextEl).toBe(document.querySelector('.swiper-button-next'));
  });

  it('drops the navigation when the arrows are missing', () => {
    setup(sliderHtml({ config: { navigation: true }, navigation: false }));
    expect(FakeSwiper.instances[0].config.navigation).toBeUndefined();
  });

  it('two sliders on one page use their own elements', () => {
    setup(sliderHtml({ config: { navigation: true } }) + sliderHtml({ config: { navigation: true } }));
    const [a, b] = FakeSwiper.instances;
    expect(a.config.navigation.prevEl).not.toBe(b.config.navigation.prevEl);
    expect(a.el.contains(a.config.navigation.prevEl)).toBe(true);
    expect(b.el.contains(b.config.navigation.prevEl)).toBe(true);
  });

  it('copies the accessible name of the arrows and bullets into the tooltip', () => {
    setup(sliderHtml({ config: { navigation: true, pagination: {} } }));
    expect(document.querySelector('.swiper-button-prev').getAttribute('title')).toBe('Previous slide');
    expect(document.querySelector('.swiper-button-next').getAttribute('title')).toBe('Next slide');
    expect(document.querySelector('.swiper-pagination-bullet').getAttribute('title')).toBe('Go to slide 1');
  });

  it('updates the tooltip when the labels change (slide change)', () => {
    setup(sliderHtml({ config: { navigation: true } }));
    const prev = document.querySelector('.swiper-button-prev');
    prev.setAttribute('aria-label', 'Zurück');
    FakeSwiper.instances[0].emit('slideChange');
    expect(prev.getAttribute('title')).toBe('Zurück');
  });
});

describe('text scaling with the slider width', () => {
  function widthOf(el, w) {
    Object.defineProperty(el, 'clientWidth', { configurable: true, get: () => w });
  }

  function start(width, designWidth = 1440) {
    document.body.innerHTML = sliderHtml({ designWidth });
    const root = document.querySelector('.swiper-slider');
    widthOf(root, width);
    FakeSwiper.instances = [];
    globalThis.Swiper = FakeSwiper;
    window.matchMedia = fakeMatchMedia({});
    runSliderInit();
    return root;
  }

  it('scales the text down below the design width', () => {
    const root = start(720);
    expect(root.style.getPropertyValue('--sw-w-scale')).toBe('0.500');
  });

  it('never scales above 1', () => {
    expect(start(2000).style.getPropertyValue('--sw-w-scale')).toBe('1');
  });

  it('shows full size at the design width', () => {
    expect(start(1440).style.getPropertyValue('--sw-w-scale')).toBe('1');
  });

  it('treats a hair below the design width as full size (no flicker)', () => {
    expect(start(1439).style.getPropertyValue('--sw-w-scale')).toBe('1');
  });

  it('scales slightly below the design width (only the last hair counts as full size)', () => {
    expect(start(1300).style.getPropertyValue('--sw-w-scale')).toBe('0.903');
    expect(start(1438).style.getPropertyValue('--sw-w-scale')).toBe('0.999');
  });

  it('sets the small-screen scale relative to 390 px', () => {
    expect(start(390).style.getPropertyValue('--sw-m-scale')).toBe('1.000');
    expect(start(195).style.getPropertyValue('--sw-m-scale')).toBe('0.500');
    expect(start(780).style.getPropertyValue('--sw-m-scale')).toBe('2.000');
  });

  it('sets only the small-screen scale without a design width', () => {
    const root = start(500, 0);
    expect(root.style.getPropertyValue('--sw-w-scale')).toBe('');
    expect(root.style.getPropertyValue('--sw-m-scale')).toBe('1.282');
  });

  it('sets nothing while the slider has no width (hidden)', () => {
    const root = start(0);
    expect(root.style.getPropertyValue('--sw-w-scale')).toBe('');
    expect(root.style.getPropertyValue('--sw-m-scale')).toBe('');
  });

  it('follows the window size (without ResizeObserver)', () => {
    const root = start(1440);
    widthOf(root, 720);
    window.dispatchEvent(new Event('resize'));
    expect(root.style.getPropertyValue('--sw-w-scale')).toBe('0.500');
  });
});

describe('own alt text of a separate mobile image', () => {
  const img = (extra = '') => '<img src="a.jpg" alt="Desktop" data-alt-mobile="Mobil" ' + extra + '>';

  it('uses the desktop text on wide screens', () => {
    setup(img());
    expect(document.querySelector('img').getAttribute('alt')).toBe('Desktop');
  });

  it('uses the mobile text on small screens', () => {
    document.body.innerHTML = img();
    window.matchMedia = fakeMatchMedia({ matches: true });
    runSliderInit();
    expect(document.querySelector('img').getAttribute('alt')).toBe('Mobil');
  });

  it('asks for 767 px by default and for the own breakpoint when given', () => {
    document.body.innerHTML = img() + img('data-alt-bp="991"');
    const state = { matches: false };
    window.matchMedia = fakeMatchMedia(state);
    runSliderInit();
    expect(state.queries).toContain('(max-width: 767px)');
    expect(state.queries).toContain('(max-width: 991px)');
  });

  it('swaps the text when the screen size changes', () => {
    document.body.innerHTML = img();
    const state = { matches: false };
    window.matchMedia = fakeMatchMedia(state);
    runSliderInit();
    state.matches = true;
    state.listeners.forEach((fn) => fn());
    expect(document.querySelector('img').getAttribute('alt')).toBe('Mobil');
    state.matches = false;
    state.listeners.forEach((fn) => fn());
    expect(document.querySelector('img').getAttribute('alt')).toBe('Desktop');
  });

  it('prepares an image only once', () => {
    document.body.innerHTML = img();
    const state = { matches: false };
    window.matchMedia = fakeMatchMedia(state);
    runSliderInit();
    window.SwiperSliderModule.init();
    expect(state.listeners).toHaveLength(1);
  });
});

describe('diagnostics', () => {
  it('shows nothing without ?swiper-debug=1', () => {
    setup(sliderHtml());
    expect(document.getElementById('swiper-debug-box')).toBeNull();
  });
});
