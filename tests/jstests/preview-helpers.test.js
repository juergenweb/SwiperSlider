import { describe, it, expect, beforeAll, beforeEach } from 'vitest';
import { loadPreview } from './helpers.js';

let pv;
beforeAll(() => { pv = loadPreview(); });
beforeEach(() => { pv.setElements(['blk1', 'blk2', 'btn1', 'btn2', 'img1', 'ico1']); });

describe('element names', () => {
  it('knows buttons, images and icons', () => {
    expect(pv.isBtn('btn1')).toBe(true);
    expect(pv.isBtn('btn20')).toBe(true);
    expect(pv.isBtn('buttons')).toBe(false);
    expect(pv.isBtn('blk1')).toBe(false);
    expect(pv.isImg('img3')).toBe(true);
    expect(pv.isImg('image')).toBe(false);
    expect(pv.isIco('ico10')).toBe(true);
  });
});

describe('boxes', () => {
  it('reads "x|y|w"', () => {
    expect(pv.parseBox('10|20.5|60')).toEqual({ x: 10, y: 20.5, w: 60 });
  });

  it.each([['', null], [null, null], ['1|2', null], ['1|2|3|4', null], ['a|b|c', null], ['1|2|x', null]])('rejects %j', (v, r) => {
    expect(pv.parseBox(v)).toBe(r);
  });

  it('rounds to one decimal place', () => {
    expect(pv.round(12.345)).toBe(12.3);
    expect(pv.round(12.35)).toBe(12.4);
  });

  it('clamps', () => {
    expect(pv.clamp(5, 0, 10)).toBe(5);
    expect(pv.clamp(-5, 0, 10)).toBe(0);
    expect(pv.clamp(50, 0, 10)).toBe(10);
  });
});

describe('default frame of an element without a saved position', () => {
  const first = { x: 5, y: 10, w: 60 };

  it('a button stands at the bottom right on the desktop, the next ones above it', () => {
    expect(pv.defaultBox('btn1', 2, first, false)).toEqual({ x: 71, y: 72, w: 25 });
    expect(pv.defaultBox('btn2', 3, first, false)).toEqual({ x: 71, y: 60, w: 25 });
  });

  it('a button stands at the bottom center on small screens', () => {
    expect(pv.defaultBox('btn1', 2, first, true)).toEqual({ x: 20, y: 70, w: 60 });
    expect(pv.defaultBox('btn2', 3, first, true)).toEqual({ x: 20, y: 58, w: 60 });
  });

  it('buttons never leave the slide (y between 0 and 90)', () => {
    expect(pv.defaultBox('btn20', 3, first, false).y).toBe(0);
    expect(pv.defaultBox('btn1', 3, { x: 5, y: 10, w: 60 }, false).y).toBeLessThanOrEqual(90);
  });

  it('other elements start below the first one, an icon is narrow', () => {
    expect(pv.defaultBox('blk2', 1, first, false)).toEqual({ x: 5, y: 22, w: 60 });
    expect(pv.defaultBox('ico1', 5, first, false)).toEqual({ x: 5, y: 12 + 10 > 90 ? 90 : 22, w: 8 });
    expect(pv.defaultBox('img1', 4, first, false).y).toBe(22);
  });

  it('is limited to 90 % in height', () => {
    expect(pv.defaultBox('blk2', 9, { x: 0, y: 80, w: 50 }, false).y).toBe(90);
  });
});

describe('positions of all elements (parseSet / setToString)', () => {
  const json = JSON.stringify({ blk1: { x: 5, y: 10, w: 60 }, btn1: { x: 70, y: 80, w: 25 } });

  it('reads the saved frames and fills the missing elements with defaults', () => {
    const set = pv.parseSet(json, false, {});
    expect(set.blk1).toEqual({ x: 5, y: 10, w: 60 });
    expect(set.btn1).toEqual({ x: 70, y: 80, w: 25 });
    expect(set.blk2).toEqual({ x: 5, y: 22, w: 60 });
  });

  it('remembers which buttons only have a default position', () => {
    const dflt = {};
    pv.parseSet(json, false, dflt);
    expect(dflt).toEqual({ btn2: true });
  });

  it.each([[''], ['not json'], ['null'], ['5'], ['{}'], ['{"blk1":{"x":"a","y":1,"w":2}}']])('gives no set for %j', (v) => {
    expect(pv.parseSet(v, false, {})).toBeNull();
  });

  it('writes only the known elements, rounded', () => {
    const set = pv.parseSet(JSON.stringify({ blk1: { x: 5.123, y: 10.987, w: 60.04 } }), false, {});
    const out = JSON.parse(pv.setToString(set));
    expect(out.blk1).toEqual({ x: 5.1, y: 11, w: 60 });
    expect(Object.keys(out)).toEqual(['blk1', 'blk2', 'btn1', 'btn2', 'img1', 'ico1']);
  });

  it('empty string without a set', () => {
    expect(pv.setToString(null)).toBe('');
  });

  it('round trip keeps the values', () => {
    const set = pv.parseSet(json, false, {});
    expect(pv.parseSet(pv.setToString(set), false, {})).toEqual(set);
  });
});

describe('mobile text sizes', () => {
  it('reads percent as fractions and limits them to 10 - 100 %', () => {
    expect(pv.parseScales('{"blk1":70,"blk2":5,"btn1":250}')).toEqual({ blk1: 0.7, blk2: 0.1, btn1: 1 });
  });

  it('ignores broken input', () => {
    expect(pv.parseScales('')).toEqual({});
    expect(pv.parseScales('x')).toEqual({});
    expect(pv.parseScales('{"blk1":"abc"}')).toEqual({});
  });

  it('writes percent again, nothing when empty', () => {
    expect(JSON.parse(pv.scalesToString({ blk1: 0.7 }))).toEqual({ blk1: 70 });
    expect(pv.scalesToString({})).toBe('');
  });
});

describe('padding of buttons', () => {
  it('reads px (old data) and em values', () => {
    expect(pv.padToPx('12', 16)).toBe(12);
    expect(pv.padToPx('0.6em', 20)).toBeCloseTo(12, 6);
    expect(pv.padToPx('', 16)).toBe(0);
    expect(pv.padToPx(null, 16)).toBe(0);
    expect(pv.padToPx('abc', 16)).toBe(0);
  });

  it('writes em', () => {
    expect(pv.pxToPad(16, 16)).toBe('1em');
    expect(pv.pxToPad(10, 16)).toBe('0.625em');
    expect(pv.pxToPad(-4, 16)).toBe('0em');
  });

  it('gives a CSS length for the preview', () => {
    expect(pv.padCss('0.5em')).toBe('0.5em');
    expect(pv.padCss('12')).toBe('12px');
    expect(pv.padCss('x')).toBe('0px');
  });

  it('icon spacing: em, old px, default 0.5em', () => {
    expect(pv.igEm('')).toBe(0.5);
    expect(pv.igEm('0.75em')).toBe(0.75);
    expect(pv.igEm('8')).toBe(0.5);
    expect(pv.igEm('16')).toBe(1);
  });
});

describe('colors', () => {
  it.each([
    ['#FFF', '#ffffff'], ['#abc', '#aabbcc'], ['#A1B2C3', '#a1b2c3'], ['  #000 ', '#000000'],
    ['rgb(255, 0, 10)', '#ff000a'], ['rgb(0,0,0)', '#000000'],
  ])('%j -> %j', (v, r) => expect(pv.normalizeColor(v)).toBe(r));

  it.each([['red'], ['#ggg'], ['#12345'], ['rgb(300,0,0)'], ['url(x)'], ['']])('rejects %j', (v) => {
    expect(pv.normalizeColor(v)).toBe('');
  });
});

describe('inline styles (same rules as the PHP sanitizer)', () => {
  it('keeps checked font size, color and family', () => {
    expect(pv.cleanStyle('font-size: 24px; color: #FFF; font-family: "Open Sans", sans-serif')).toBe("font-size:24px;color:#ffffff;font-family:'Open Sans', sans-serif;");
  });

  it('drops everything else', () => {
    expect(pv.cleanStyle('position:absolute; background:url(x); margin:0')).toBe('');
    expect(pv.cleanStyle('color: red')).toBe('');
    expect(pv.cleanStyle('font-size: 500px')).toBe('');
    expect(pv.cleanStyle('font-size: 0px')).toBe('');
    expect(pv.cleanStyle('font-size: 2vw')).toBe('');
    expect(pv.cleanStyle('font-family: a{b}')).toBe('');
    expect(pv.cleanStyle('font-family: a(b)')).toBe('');
  });

  it('limits the text shadow values', () => {
    expect(pv.cleanStyle('--sw-ts-x: 50')).toBe('--sw-ts-x:20px;');
    expect(pv.cleanStyle('--sw-ts-x: -50')).toBe('--sw-ts-x:-20px;');
    expect(pv.cleanStyle('--sw-ts-b: -5')).toBe('--sw-ts-b:0px;');
    expect(pv.cleanStyle('--sw-ts-b: 99')).toBe('--sw-ts-b:40px;');
    expect(pv.cleanStyle('--sw-ts-a: 250')).toBe('--sw-ts-a:100;');
    expect(pv.cleanStyle('--sw-ts: glow')).toBe('--sw-ts:glow;');
    expect(pv.cleanStyle('--sw-ts: evil')).toBe('');
  });

  it('limits the letter spacing to +-1', () => {
    expect(pv.cleanStyle('--sw-ls: 0.05')).toBe('--sw-ls:0.05;');
    expect(pv.cleanStyle('--sw-ls: 5')).toBe('');
  });
});

describe('hidden elements', () => {
  it('reads and writes only elements that are hidden somewhere', () => {
    const hide = pv.parseHide('{"blk1":{"desktop":1,"mobile":0},"blk2":{"desktop":0,"mobile":0},"zzz":{"desktop":1}}');
    expect(hide).toEqual({ blk1: { desktop: true, mobile: false } });
    expect(JSON.parse(pv.hideToString(hide))).toEqual({ blk1: { desktop: true, mobile: false } });
  });

  it('writes nothing when nothing is hidden', () => {
    expect(pv.hideToString({})).toBe('');
    expect(pv.hideToString({ blk1: { desktop: false, mobile: false } })).toBe('');
  });

  it('ignores broken input', () => {
    expect(pv.parseHide('x')).toEqual({});
    expect(pv.parseHide('')).toEqual({});
  });
});

describe('boxes and looks of the elements (parseBgs / bgsToString)', () => {
  it('limits and normalizes the values', () => {
    const bgs = pv.parseBgs(JSON.stringify({ blk1: { c: '#FFF', a: 50, bw: 99, sh: 'evil', rot: 500 } }));
    expect(bgs.blk1.c).toBe('#ffffff');
    expect(bgs.blk1.bw).toBe(12);
    expect(bgs.blk1.sh).toBeUndefined(); // unknown shadow
  });

  it('limits the zoom: text blocks 50-400, icons and images 25-400, 100 means "no zoom"', () => {
    expect(pv.parseBgs('{"blk1":{"c":"#000","z":500}}').blk1.z).toBe(400);
    expect(pv.parseBgs('{"blk1":{"c":"#000","zm":300}}').blk1.zm).toBe(300); // small screens: same range
    expect(pv.parseBgs('{"blk1":{"c":"#000","z":10}}').blk1.z).toBe(50);
    expect(pv.parseBgs('{"blk1":{"c":"#000","z":100}}').blk1.z).toBeUndefined(); // 100 % is not stored
    expect(pv.parseBgs('{"ico1":{"c":"#000","z":1000}}').ico1.z).toBe(400);
    expect(pv.parseBgs('{"img1":{"c":"#000","z":1}}').img1.z).toBe(25);
  });

  it('ignores a rotation of a text block or a button (as the PHP side does: only images and icons rotate)', () => {
    expect(pv.parseBgs('{"blk1":{"c":"#000","rot":90}}').blk1.rot).toBeUndefined();
    expect(pv.parseBgs('{"btn1":{"c":"#000","rot":90}}').btn1.rot).toBeUndefined();
  });

  it('keeps rotation for icons and images (-180 to 180)', () => {
    expect(pv.parseBgs('{"img1":{"c":"#000","rot":500}}').img1.rot).toBe(180);
    expect(pv.parseBgs('{"ico1":{"c":"#000","rot":-500}}').ico1.rot).toBe(-180);
  });

  it('only keeps text shadow presets that exist', () => {
    expect(pv.parseBgs('{"blk1":{"ts":"glow"}}').blk1.ts).toBe('glow');
    expect(pv.parseBgs('{"blk1":{"ts":"nope","c":"#000"}}').blk1.ts).toBeUndefined();
  });

  it('only saves elements that show something', () => {
    expect(pv.bgsToString({ blk1: { c: '', bw: 0, sh: '' } })).toBe('');
    expect(pv.bgsToString({})).toBe('');
    const out = JSON.parse(pv.bgsToString({ blk1: { c: '#000000', a: 80, p: 10 } }));
    expect(out.blk1).toEqual({ a: 80, c: '#000000', p: 10 });
  });

  it('saves a border only with a width', () => {
    const out = JSON.parse(pv.bgsToString({ blk1: { c: '#000000', bw: 0, bc: '#ff0000' } }));
    expect(out.blk1.bc).toBeUndefined();
    const out2 = JSON.parse(pv.bgsToString({ blk1: { c: '#000000', bw: 2, bc: '#ff0000' } }));
    expect(out2.blk1.bw).toBe(2);
    expect(out2.blk1.bc).toBe('#ff0000');
  });

  it('round trip keeps a box', () => {
    const src = JSON.stringify({ blk1: { c: '#112233', a: 70, p: 12, r: 6, bw: 2, bc: '#ffffff', sh: 'soft' } });
    const again = JSON.parse(pv.bgsToString(pv.parseBgs(src)));
    expect(again.blk1).toMatchObject({ c: '#112233', a: 70, p: 12, r: 6, bw: 2, bc: '#ffffff', sh: 'soft' });
  });

  it('ignores broken input', () => {
    expect(pv.parseBgs('x')).toEqual({});
    expect(pv.parseBgs('')).toEqual({});
    expect(pv.parseBgs('{"blk1":"x"}')).toEqual({});
  });
});

describe('zoom slider (logarithmic)', () => {
  it('has 100 % in the middle', () => {
    expect(pv.zoomToPos(100, 'blk1')).toBe(0);
    expect(pv.posToZoom(0, 'blk1')).toBe(100);
    expect(pv.posToZoom(0, 'img1')).toBe(100);
  });

  it('reaches the limits at the ends (text 50-400 %, icons and images 25-400 %)', () => {
    expect(pv.posToZoom(100, 'blk1')).toBe(400);
    expect(pv.posToZoom(-100, 'blk1')).toBe(50);
    expect(pv.posToZoom(100, 'img1')).toBe(400);
    expect(pv.posToZoom(-100, 'ico1')).toBe(25);
  });

  it('is the inverse of itself', () => {
    [50, 70, 100, 140, 200, 370].forEach((z) => expect(pv.posToZoom(pv.zoomToPos(z, 'blk1'), 'blk1')).toBeCloseTo(z, -1));
  });

  it('text: 200 % is no longer the end of the slider', () => {
    expect(pv.zoomToPos(200, 'blk1')).toBeLessThan(100);
    expect(pv.zoomToPos(400, 'blk1')).toBe(100);
    expect(pv.zoomToPos(50, 'blk1')).toBe(-100);
  });

  it('buttons: 50 % to 300 % and snap to the preset sizes', () => {
    expect(pv.posToZoom(-100, 'btn1')).toBe(50);
    expect(pv.posToZoom(100, 'btn1')).toBe(300);
    expect(pv.posToZoom(0, 'btn1')).toBe(100);
    const snapped = pv.posToZoom(pv.zoomToPos(125, 'btn1'), 'btn1');
    expect(snapped).toBe(125);
  });
});

describe('empty HTML', () => {
  it.each([[''], ['<p></p>'], ['<p>&nbsp;</p>'], ['<p> <br> </p>']])('%j is empty', (h) => expect(pv.isEmptyHtml(h)).toBe(true));
  it('text is not empty', () => expect(pv.isEmptyHtml('<p>a</p>')).toBe(false));
});

describe('image section (focus point and crop)', () => {
  it('without sizes the focus point is used as it is', () => {
    expect(pv.objectPosition({ focus: [30, 70] })).toBe('30% 70%');
    expect(pv.objectPosition({})).toBe('50% 50%');
  });

  it('a square image in a wide frame moves with the focus point (vertical only)', () => {
    // image 1000x1000, frame 2:1 -> the window is half as high; focus 50 % -> centered
    expect(pv.objectPosition({ size: [1000, 1000], ratio: [2, 1], focus: [50, 50] })).toBe('50.00% 50.00%');
    // focus at the top: the window stays at the top edge
    expect(pv.objectPosition({ size: [1000, 1000], ratio: [2, 1], focus: [50, 0] })).toBe('50.00% 0.00%');
    expect(pv.objectPosition({ size: [1000, 1000], ratio: [2, 1], focus: [50, 100] })).toBe('50.00% 100.00%');
  });

  it('an image with the ratio of the frame has nothing to move', () => {
    expect(pv.objectPosition({ size: [2000, 1000], ratio: [2, 1], focus: [10, 90] })).toBe('50.00% 50.00%');
  });

  it('the mobile section lies inside the desktop section and has the mobile ratio', () => {
    const c = pv.mobileCrop({ size: [2000, 1000], ratio: [2, 1], focus: [50, 50] }, { ratio: [1, 1], focus: [50, 50] });
    // the whole image is the desktop section; the largest 1:1 section is 1000 x 1000 px = half the width
    expect(c.w).toBeCloseTo(0.5, 6);
    expect(c.h).toBeCloseTo(1, 6);
    expect(c.x).toBeCloseTo(0.25, 6);
    expect(c.y).toBeCloseTo(0, 6);
  });

  it('the mobile section follows its own focus point but stays inside the desktop section', () => {
    const c = pv.mobileCrop({ size: [2000, 1000], ratio: [2, 1], focus: [50, 50] }, { ratio: [1, 1], focus: [0, 50] });
    expect(c.x).toBeCloseTo(0, 6);
    const c2 = pv.mobileCrop({ size: [2000, 1000], ratio: [2, 1], focus: [50, 50] }, { ratio: [1, 1], focus: [100, 50] });
    expect(c2.x).toBeCloseTo(0.5, 6);
  });

  it('gives nothing without sizes', () => {
    expect(pv.mobileCrop({ ratio: [2, 1] }, { ratio: [1, 1] })).toBeNull();
  });
});

describe('escaping', () => {
  it('escapes HTML characters', () => {
    expect(pv.esc('<a href="x">&</a>')).not.toMatch(/[<>"]/);
  });
});
