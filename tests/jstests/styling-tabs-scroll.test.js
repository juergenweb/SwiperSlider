import { describe, it, expect, beforeAll, beforeEach, vi } from 'vitest';
import { source } from './helpers.js';

/**
 * Styling menu (areas as an accordion): after an area is opened, its heading is scrolled to just below the fixed header of the
 * admin. The two helpers are cut out of InputfieldSwiperSlider.js (the rest of the file needs the admin page).
 */
let js;
beforeAll(() => {
  js = source('assets/admin/InputfieldSwiperSlider.js');
  const start = js.indexOf('\t/** Height of the fixed or sticky header');
  const end = js.indexOf('\tfunction initButtonTabs() {');
  expect(start).toBeGreaterThan(0);
  expect(end).toBeGreaterThan(start);
  (0, eval)(js.slice(start, end) + '\nglobalThis.alignTab = alignTab;');
});

function header(bottom, position = 'fixed') {
  const h = document.createElement('div');
  h.id = 'pw-masthead';
  h.style.position = position;
  h.getBoundingClientRect = () => ({ top: 0, bottom, height: bottom });
  document.body.appendChild(h);
  return h;
}

beforeEach(() => {
  document.body.innerHTML = '';
  window.requestAnimationFrame = (fn) => { fn(); return 1; };
  window.scrollBy = vi.fn();
  vi.useFakeTimers();
});

describe('headerClearance', () => {
  it('is the height of the fixed header plus 12px of air', () => {
    header(70);
    expect(window.SwiperSliderModule.headerClearance()).toBe(82);
  });

  it('counts a sticky header too', () => {
    header(64, 'sticky');
    expect(window.SwiperSliderModule.headerClearance()).toBe(76);
  });

  it('falls back to 80px (plus air) when no header is found', () => {
    expect(window.SwiperSliderModule.headerClearance()).toBe(92);
  });

  it('ignores a header that is part of the page flow', () => {
    header(70, 'static');
    expect(window.SwiperSliderModule.headerClearance()).toBe(92);
  });
});

describe('alignTab', () => {
  function tab(top) {
    const b = document.createElement('button');
    document.body.appendChild(b);
    b.getBoundingClientRect = () => ({ top });
    return b;
  }

  it('scrolls up when the heading sits below its place (content moved)', () => {
    header(70);
    alignTab(tab(300));
    expect(window.scrollBy).toHaveBeenCalledWith(0, 300 - 82);
  });

  it('scrolls back when the heading is hidden behind the header', () => {
    header(70);
    alignTab(tab(20));
    expect(window.scrollBy).toHaveBeenCalledWith(0, 20 - 82);
  });

  it('does nothing when the heading is already in place', () => {
    header(70);
    alignTab(tab(82));
    expect(window.scrollBy).not.toHaveBeenCalled();
  });

  it('checks again after the layout has settled', () => {
    header(70);
    let top = 150;
    const b = document.createElement('button');
    document.body.appendChild(b);
    b.getBoundingClientRect = () => ({ top });
    alignTab(b);
    expect(window.scrollBy).toHaveBeenCalledTimes(1);
    top = 200; // layout changed after the first correction
    vi.advanceTimersByTime(150);
    expect(window.scrollBy).toHaveBeenCalledTimes(2);
    expect(window.scrollBy).toHaveBeenLastCalledWith(0, 200 - 82);
  });

  it('does nothing for a button that is no longer in the page', () => {
    header(70);
    const b = tab(300);
    b.remove();
    alignTab(b);
    expect(window.scrollBy).not.toHaveBeenCalled();
  });
});

describe('click handler of the tabs', () => {
  it('aligns only when an area is opened, not when it is closed', () => {
    const m = /var open = g\.el\.classList\.contains\('is-tabhidden'\);[\s\S]*?if\(open\) alignTab\(b\);/.exec(js);
    expect(m).not.toBeNull();
  });
});
