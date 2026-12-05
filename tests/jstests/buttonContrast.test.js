import { describe, it, expect, beforeAll } from 'vitest';
import { loadPreview } from './helpers.js';

let S;
beforeAll(() => { S = loadPreview(); });

describe('colour maths', () => {
  it('parses rgb, rgba, space syntax and transparent', () => {
    expect(S.parseCssColor('rgb(173, 199, 67)')).toEqual({ r: 173, g: 199, b: 67, a: 1 });
    expect(S.parseCssColor('rgba(0, 0, 0, 0.5)').a).toBe(0.5);
    expect(S.parseCssColor('rgb(10 20 30 / 25%)')).toEqual({ r: 10, g: 20, b: 30, a: 0.25 });
    expect(S.parseCssColor('transparent').a).toBe(0);
    expect(S.parseCssColor('red')).toBeNull();
    expect(S.parseCssColor('')).toBeNull();
  });

  it('black on white is 21 : 1, equal colours 1 : 1', () => {
    const black = { r: 0, g: 0, b: 0 }, white = { r: 255, g: 255, b: 255 };
    expect(S.contrastRatio(black, white)).toBeCloseTo(21, 5);
    expect(S.contrastRatio(white, black)).toBeCloseTo(21, 5);
    expect(S.contrastRatio(white, white)).toBeCloseTo(1, 5);
  });

  it('white on the green of the real warning is about 1.9 : 1', () => {
    expect(S.contrastRatio({ r: 255, g: 255, b: 255 }, { r: 173, g: 199, b: 67 })).toBeCloseTo(1.9, 1);
  });

  it('composites a semi-transparent colour over a base', () => {
    const c = S.compositeColor({ r: 0, g: 0, b: 0, a: 0.5 }, { r: 200, g: 100, b: 50 });
    expect(c).toEqual({ r: 100, g: 50, b: 25, a: 1 });
    expect(S.compositeColor({ r: 9, g: 9, b: 9, a: 0 }, { r: 1, g: 2, b: 3 })).toEqual({ r: 1, g: 2, b: 3, a: 1 });
  });
});

describe('button measurement', () => {
  function make(styles, backdrop) {
    const fake = Object.create(S.Preview.prototype);
    fake.doc = { defaultView: { getComputedStyle: () => ({ backgroundImage: 'none', ...styles }) } };
    fake.sampleBackdrop = () => backdrop;
    return fake;
  }
  const btn = { getBoundingClientRect: () => ({}) };

  it('opaque background needs no image', () => {
    const p = make({ color: 'rgb(255, 255, 255)', backgroundColor: 'rgb(173, 199, 67)' }, null);
    expect(p.buttonContrast(btn)).toBeCloseTo(1.9, 1);
  });

  it('transparent background is measured over the image', () => {
    const p = make({ color: 'rgb(255, 255, 255)', backgroundColor: 'rgba(0, 0, 0, 0)' }, { r: 20, g: 20, b: 20, a: 1 });
    expect(p.buttonContrast(btn)).toBeGreaterThan(10);
    const light = make({ color: 'rgb(255, 255, 255)', backgroundColor: 'rgba(0, 0, 0, 0)' }, { r: 240, g: 240, b: 240, a: 1 });
    expect(light.buttonContrast(btn)).toBeLessThan(1.3);
  });

  it('semi-transparent background is mixed with the image', () => {
    const p = make({ color: 'rgb(255, 255, 255)', backgroundColor: 'rgba(0, 0, 0, 0.5)' }, { r: 255, g: 255, b: 255, a: 1 });
    expect(p.buttonContrast(btn)).toBeCloseTo(S.contrastRatio({ r: 255, g: 255, b: 255 }, { r: 127.5, g: 127.5, b: 127.5 }), 5);
  });

  it('gives null when it cannot be told (no image, gradient)', () => {
    expect(make({ color: 'rgb(255,255,255)', backgroundColor: 'rgba(0,0,0,0)' }, null).buttonContrast(btn)).toBeNull();
    expect(make({ color: 'rgb(255,255,255)', backgroundColor: 'rgb(0,0,0)', backgroundImage: 'linear-gradient(red, blue)' }, null).buttonContrast(btn)).toBeNull();
  });
});

describe('note under the preview', () => {
  it('lists only buttons below 3 : 1 with the measured value', () => {
    const p = Object.create(S.Preview.prototype);
    const mk = (n, ratio) => {
      const classes = new Set();
      const b = { offsetWidth: 10, classList: { toggle: (c, on) => (on ? classes.add(c) : classes.delete(c)) }, ratio, classes };
      return { getAttribute: () => 'btn' + n, querySelector: () => b, b };
    };
    const wraps = [mk(1, 1.94), mk(2, 7.5)];
    p.cfg = { labels: {} };
    p.doc = {};
    p.langNote = null;
    p.contrastNote = { hidden: true, textContent: '' };
    p.parts = { layer: { querySelectorAll: () => wraps } };
    p.buttonContrast = (b) => b.ratio;
    p.checkButtonContrast();
    expect(p.contrastNote.hidden).toBe(false);
    expect(p.contrastNote.textContent).toContain('Button 1');
    expect(p.contrastNote.textContent).toContain('1.9');
    expect(p.contrastNote.textContent).not.toContain('Button 2');
    expect(wraps[0].b.classes.has('sw-lowc')).toBe(true);
    expect(wraps[1].b.classes.has('sw-lowc')).toBe(false);
    wraps[0].b.ratio = 5;
    p.checkButtonContrast();
    expect(p.contrastNote.hidden).toBe(true);
  });

  it('shows nothing when the warnings are switched off in the module settings', () => {
    const p = Object.create(S.Preview.prototype);
    const b = { offsetWidth: 10, classList: { toggle() {} } };
    const wrap = { getAttribute: () => 'btn1', querySelector: () => b };
    p.cfg = { labels: {}, contrast: false };
    p.doc = {};
    p.langNote = null;
    p.contrastNote = { hidden: false, textContent: 'old' };
    p.parts = { layer: { querySelectorAll: () => [wrap] } };
    p.buttonContrast = () => 1.2;
    p.checkButtonContrast();
    expect(p.contrastNote.hidden).toBe(true);
    expect(p.contrastNote.textContent).toBe('');
  });
});
