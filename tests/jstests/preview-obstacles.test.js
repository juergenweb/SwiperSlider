import { describe, it, expect, beforeAll } from 'vitest';
import { loadPreview } from './helpers.js';

let pv;
beforeAll(() => { pv = loadPreview(); });

/** Minimal stand-in for a preview: only what Preview.prototype.obstacles() reads */
function fakePreview({ width = 720, height = 400, view = 'desktop', fwWrap = '', designWidth = 1440, nodes = [] } = {}) {
  const rect = (l, t, w, h) => ({ left: l, top: t, width: w, height: h, right: l + w, bottom: t + h });
  return {
    view,
    cfg: { fwWrap, designWidth },
    parts: { slide: { getBoundingClientRect: () => rect(0, 0, width, height) } },
    doc: {
      querySelectorAll: () => nodes.map((n) => ({
        classList: { contains: (c) => n.cls === c },
        getBoundingClientRect: () => rect(n.l, n.t, n.w, n.h),
      })),
    },
  };
}

const run = (o) => pv.Preview.prototype.obstacles.call(fakePreview(o));
const byKind = (list, kind) => list.filter((z) => z.kind === kind);

describe('zones next to the arrows and the pagination (no arrows measured)', () => {
  it('reserves 12 px + 41.6 px arrow + 8 px gap per side, scaled to the preview width', () => {
    // 720 px wide preview of a 1440 px design: scale 0.5
    const list = run({});
    const armW = (12 + 41.6 + 8) * 0.5 / 720 * 100;
    expect(byKind(list, 'prev')[0].r).toBeCloseTo(armW, 6);
    expect(byKind(list, 'next')[0].l).toBeCloseTo(100 - armW, 6);
  });

  it('keeps the arrow strips free over the whole height', () => {
    const [prev] = byKind(run({}), 'prev');
    expect(prev.t).toBe(-1000);
    expect(prev.b).toBe(1000);
  });

  it('reserves the pagination at the bottom (8 + 28 + 8 px, scaled)', () => {
    const [pag] = byKind(run({}), 'pag');
    expect(pag.t).toBeCloseTo(100 - (8 + 28 + 8) * 0.5 / 400 * 100, 6);
    expect(pag.b).toBe(1000);
  });

  it('blocks a narrow strip at the top edge (24 px at the design width)', () => {
    const [top] = byKind(run({}), 'top');
    expect(top.b).toBeCloseTo(24 * 0.5 / 400 * 100, 6);
  });

  it('has the same strip width in percent at every preview width', () => {
    // The design is scaled, so a preview of 1440 px has full-size arrows
    const full = byKind(run({ width: 1440 }), 'prev')[0].r;
    expect(full).toBeCloseTo((12 + 41.6 + 8) / 1440 * 100, 6);
    const half = byKind(run({ width: 720 }), 'prev')[0].r;
    expect(half).toBeCloseTo(full, 6);
  });

  it('follows the arrow size setting (small 12 px, large 21 px font)', () => {
    const small = byKind(run({ fwWrap: 'swiper-slider--arrows-s' }), 'prev')[0].r;
    const large = byKind(run({ fwWrap: 'swiper-slider--arrows-l' }), 'prev')[0].r;
    expect(small).toBeCloseTo((12 + 41.6 * 12 / 16 + 8) * 0.5 / 720 * 100, 6);
    expect(large).toBeCloseTo((12 + 41.6 * 21 / 16 + 8) * 0.5 / 720 * 100, 6);
  });

  it('uses the small-screen numbers in the mobile view (390 px design width, 8 px from the edge with a set arrow size)', () => {
    const list = run({ width: 195, height: 400, view: 'mobile', fwWrap: 'swiper-slider--arrows-mk-75' });
    const armW = (8 + 41.6 * 0.75 + 8) * 0.5 / 195 * 100; // 195 px = half of 390
    expect(byKind(list, 'prev')[0].r).toBeCloseTo(armW, 6);
  });

  it('keeps 12 px from the edge in the mobile view without a set arrow size', () => {
    const list = run({ width: 195, view: 'mobile' });
    expect(byKind(list, 'prev')[0].r).toBeCloseTo((12 + 41.6 + 8) * 0.5 / 195 * 100, 6);
  });

  it('ignores the arrow size of small screens on the desktop', () => {
    const a = byKind(run({ fwWrap: 'swiper-slider--arrows-mk-60' }), 'prev')[0].r;
    const b = byKind(run({}), 'prev')[0].r;
    expect(a).toBeCloseTo(b, 6);
  });

  it('uses the design width of the field setting', () => {
    const list = run({ width: 720, designWidth: 720 }); // scale 1
    expect(byKind(list, 'prev')[0].r).toBeCloseTo((12 + 41.6 + 8) / 720 * 100, 6);
  });
});

describe('measured arrows and pagination', () => {
  it('uses the measured arrow (plus 8 px gap) when it is wider than the minimum strip', () => {
    // arrow at 100..180 px of a 720 px preview: right edge 180 + 8 px gap = 188 px = 26.1 %
    const list = run({ nodes: [{ cls: 'swiper-button-prev', l: 100, t: 100, w: 80, h: 80 }] });
    expect(byKind(list, 'prev')).toHaveLength(1);
    expect(byKind(list, 'prev')[0].r).toBeCloseTo(188 / 720 * 100, 6);
  });

  it('keeps the minimum strip when the measured arrow is smaller', () => {
    const list = run({ nodes: [{ cls: 'swiper-button-prev', l: 2, t: 100, w: 10, h: 20 }] });
    const armW = (12 + 41.6 + 8) * 0.5 / 720 * 100;
    expect(byKind(list, 'prev')[0].r).toBeCloseTo(armW, 6);
  });

  it('does the same on the right side', () => {
    const list = run({ nodes: [{ cls: 'swiper-button-next', l: 540, t: 100, w: 80, h: 80 }] });
    expect(byKind(list, 'next')[0].l).toBeCloseTo((540 - 8) / 720 * 100, 6);
  });

  it('takes a measured pagination at the bottom (with 8 px gap above)', () => {
    const list = run({ nodes: [{ cls: 'swiper-pagination', l: 300, t: 360, w: 120, h: 20 }] });
    expect(byKind(list, 'pag')[0].t).toBeCloseTo((360 - 8) / 400 * 100, 6);
  });

  it('does not take hidden arrows (no size) as measured', () => {
    const list = run({ nodes: [{ cls: 'swiper-button-prev', l: 0, t: 0, w: 0, h: 0 }] });
    expect(byKind(list, 'prev')).toHaveLength(1);
    expect(byKind(list, 'prev')[0].l).toBe(-1000);
  });

  it('returns nothing for a preview without size', () => {
    expect(run({ width: 0 })).toEqual([]);
  });

  it('returns nothing before the slide exists', () => {
    expect(pv.Preview.prototype.obstacles.call({ parts: null })).toEqual([]);
  });
});
