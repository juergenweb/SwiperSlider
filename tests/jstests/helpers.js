import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');

/** Source of a file of the module (path relative to the module folder) */
export function source(path) {
  return readFileSync(join(root, path), 'utf8');
}

/** Stand-in for Swiper: remembers the configuration it was started with */
export class FakeSwiper {
  static instances = [];

  constructor(el, config) {
    this.el = el;
    this.config = config;
    this.handlers = {};
    el.swiper = this;
    if (config.navigation && config.navigation.prevEl) {
      this.navigation = { prevEl: config.navigation.prevEl, nextEl: config.navigation.nextEl };
    }
    if (config.pagination && config.pagination.el) {
      this.pagination = { el: config.pagination.el, bullets: Array.from(config.pagination.el.querySelectorAll('.swiper-pagination-bullet')) };
    }
    FakeSwiper.instances.push(this);
  }

  on(name, fn) {
    (this.handlers[name] = this.handlers[name] || []).push(fn);
  }

  emit(name) {
    (this.handlers[name] || []).forEach((fn) => fn());
  }
}

/** matchMedia stand-in: `state.matches` decides for every query, the queries are recorded */
export function fakeMatchMedia(state) {
  state.queries = [];
  state.listeners = [];
  return (query) => {
    state.queries.push(query);
    return {
      get matches() { return typeof state.matches === 'function' ? state.matches(query) : !!state.matches; },
      media: query,
      addEventListener: (type, fn) => state.listeners.push(fn),
    };
  };
}

/**
 * Runs slider-init.js in the test page (like a <script> tag): DOM and globals must be ready before.
 * The script starts itself when the page is ready.
 */
export function runSliderInit() {
  (0, eval)(source('assets/frontend/slider-init.js'));
}

/** A slider element as the module writes it (the parts are optional) */
export function sliderHtml({ config = {}, pagination = true, navigation = true, designWidth = 1440, slides = 2 } = {}) {
  const cfg = JSON.stringify(config).replace(/'/g, '&#39;');
  let html = '<div class="swiper-slider" data-design-width="' + designWidth + '"><div class="swiper" data-swiper-config=\'' + cfg + '\'>';
  html += '<div class="swiper-wrapper">';
  for (let i = 0; i < slides; i++) html += '<div class="swiper-slide">Slide ' + (i + 1) + '</div>';
  html += '</div>';
  if (pagination) html += '<div class="swiper-pagination"><span class="swiper-pagination-bullet" aria-label="Go to slide 1"></span></div>';
  if (navigation) html += '<div class="swiper-button-prev" aria-label="Previous slide"></div><div class="swiper-button-next" aria-label="Next slide"></div>';
  html += '</div></div>';
  return html;
}

/**
 * Loads assets/admin/SwiperPreview.js in the test page and returns its inner functions.
 * The file is one closure with no exports: for the test, a line that hands the functions out is added before the closing
 * `})();`. The file itself stays as it is.
 */
export function loadPreview() {
  let js = source('assets/admin/SwiperPreview.js');
  const end = js.lastIndexOf('})();');
  if (end < 0) throw new Error('SwiperPreview.js: closing "})();" not found');
  const names = ['parseBox', 'parseSet', 'parseScales', 'scalesToString', 'setToString', 'defaultBox', 'isBtn', 'isImg', 'isIco', 'stepOf',
    'round', 'clamp', 'padToPx', 'pxToPad', 'igEm', 'padCss', 'normalizeColor', 'cleanStyle', 'zoomToPos', 'posToZoom',
    'parseBgs', 'bgsToString', 'parseHide', 'hideToString', 'isEmptyHtml', 'mobileCrop', 'objectPosition', 'parseCssColor', 'compositeColor', 'relLuminance', 'contrastRatio', 'esc', 'Preview'];
  js = js.slice(0, end) + 'globalThis.__swPreview = {' + names.map((n) => n + ': ' + n).join(', ') +
    ', setElements: function(e) { ELEMENTS = e; }, getElements: function() { return ELEMENTS; } };\n' + js.slice(end);
  delete globalThis.__swPreview;
  (0, eval)(js);
  return globalThis.__swPreview;
}
