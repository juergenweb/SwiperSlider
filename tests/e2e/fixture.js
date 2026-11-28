const fs = require('node:fs');
const path = require('node:path');

const root = path.join(__dirname, '..', '..');
const HOST = 'http://swiper.test';
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.html': 'text/html' };

/**
 * Serves the real frontend files of the module (Swiper, slider.css, slider-init.js) under http://swiper.test/
 * and the given HTML page under /page.html, then opens the page.
 */
async function openPage(page, html) {
  await page.route(HOST + '/**', (route) => {
    const url = new URL(route.request().url());
    if(url.pathname === '/page.html') return route.fulfill({ status: 200, contentType: 'text/html', body: html });
    const file = path.join(root, decodeURIComponent(url.pathname));
    if(!file.startsWith(root) || !fs.existsSync(file) || fs.statSync(file).isDirectory()) return route.fulfill({ status: 404, body: 'not found' });
    return route.fulfill({ status: 200, contentType: TYPES[path.extname(file)] || 'application/octet-stream', body: fs.readFileSync(file) });
  });
  await page.goto(HOST + '/page.html');
  // slider-init.js starts the slider on load; wait until Swiper has marked it and the first measuring run (50 ms) is done
  await page.waitForSelector('.swiper.swiper-initialized');
  await page.waitForTimeout(250);
}

/**
 * Page with one slider as the module writes it.
 * @param {object} o
 * @param {string} o.wrapClass Extra classes of the wrapper (swiper-slider--arrows-l, swiper-slider--arrows-mk-85 ...)
 * @param {string} o.blocks HTML of the freely placed elements of the slide
 * @param {number} o.designWidth
 */
function sliderPage({ wrapClass = '', blocks = '', designWidth = 1440, pagination = true } = {}) {
  const config = JSON.stringify({ navigation: true, pagination: pagination ? { clickable: true } : false, loop: false, speed: 0 });
  return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
    '<link rel="stylesheet" href="/assets/vendor/swiper/swiper-bundle.min.css"><link rel="stylesheet" href="/assets/frontend/slider.css">' +
    '<style>body{margin:0}</style></head><body>' +
    '<section class="swiper-slider ' + wrapClass + '" data-design-width="' + designWidth + '" style="--swiper-slider-mobile-scale:0.7;--swiper-slider-mobile-auto:1">' +
    '<div class="swiper" data-swiper-config=\'' + config + '\'><div class="swiper-wrapper">' +
    '<div class="swiper-slide" style="height:400px">' + blocks + '</div><div class="swiper-slide" style="height:400px"></div></div>' +
    (pagination ? '<div class="swiper-pagination"></div>' : '') +
    '<div class="swiper-button-prev"></div><div class="swiper-button-next"></div></div></section>' +
    '<script src="/assets/vendor/swiper/swiper-bundle.min.js"></script><script src="/assets/frontend/slider-init.js"></script></body></html>';
}

/** A freely placed text block (x, y, w in percent of the slide) */
function freeBlock(id, x, y, w, text = 'Headline text') {
  return '<div id="' + id + '" class="swiper-slide__content swiper-slide__content--free" style="--sw-x:' + x + '%;--sw-y:' + y + '%;--sw-w:' + w + '%">' +
    '<div class="swiper-slide__block"><p style="margin:0;font:16px/1.4 sans-serif;color:#000">' + text + '</p></div></div>';
}

module.exports = { openPage, sliderPage, freeBlock };
