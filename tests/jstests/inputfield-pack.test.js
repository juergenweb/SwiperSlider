import { describe, it, expect, beforeAll, beforeEach } from 'vitest';
import { source } from './helpers.js';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

/**
 * The submit handler of InputfieldSwiperSlider.js: leaves out the settings of elements that do not exist and packs the
 * settings of every slide into one field (PHP's max_input_vars). The packed field is read by unpackFields() in
 * InputfieldSwiperSlider.module.php; tests/fixtures/pack-contract.json is the contract for both sides.
 */
const contract = JSON.parse(readFileSync(join(dirname(fileURLToPath(import.meta.url)), '..', 'fixtures', 'pack-contract.json'), 'utf8'));
const ID = '7f3a';
const fill = (s) => s.replaceAll('{id}', ID);

beforeAll(() => {
  // the handler is one self-contained block of the file; the rest of the file needs the admin page
  const js = source('assets/admin/InputfieldSwiperSlider.js');
  const start = js.indexOf('(function() {\n\t\tvar off = [];');
  const endMarker = "window.addEventListener('pageshow', enable);\n\t})();";
  const end = js.indexOf(endMarker);
  expect(start).toBeGreaterThan(0);
  expect(end).toBeGreaterThan(start);
  window.scrollTo = () => {};
  (0, eval)(js.slice(start, end + endMarker.length));
});

let form;
beforeEach(() => {
  delete window.ProcessWire;
  document.body.innerHTML = fill(contract.html);
  form = document.querySelector('form');
});

/** Sends the form like a click on "Save"; returns the event */
function submit() {
  const e = new Event('submit', { bubbles: true, cancelable: true });
  form.dispatchEvent(e);
  return e;
}

const packField = () => form.querySelector('input[data-swiper-pack]');
const named = (name) => form.querySelector('[name="' + name + '"]');

describe('packing the settings of a slide', () => {
  it('writes the settings into one hidden field, named swiper_pack_<id>', () => {
    submit();
    expect(packField()).not.toBeNull();
    expect(packField().type).toBe('hidden');
    expect(packField().name).toBe('swiper_pack_' + ID);
    expect(form.querySelectorAll('input[data-swiper-pack]').length).toBe(1);
  });

  it('packs exactly what the server expects (contract)', () => {
    submit();
    const expected = Object.fromEntries(Object.entries(contract.packed).map(([k, v]) => [fill(k), v]));
    expect(JSON.parse(packField().value)).toEqual(expected);
  });

  it('switches the packed fields off, so they are not sent twice', () => {
    submit();
    for (const name of Object.keys(contract.packed)) {
      expect(named(fill(name)).disabled, name).toBe(true);
    }
  });

  it.each(contract.notLeftInTheForm)('leaves %s as a normal field', (name) => {
    submit();
    expect(named(fill(name)).disabled).toBe(false);
  });

  it('does not touch the file input', () => {
    submit();
    expect(named('swiper_replace_' + ID).disabled).toBe(false);
    expect(JSON.parse(packField().value)['swiper_replace_' + ID]).toBeUndefined();
  });

  it('leaves out unchecked boxes and the content of a <template>', () => {
    submit();
    const packed = JSON.parse(packField().value);
    expect(packed['swiper_noanim_' + ID + '_blk2']).toBeUndefined();
    expect(Object.keys(packed).some((k) => k.includes('[9]'))).toBe(false);
  });

  it('does not send settings of an icon that does not exist, not even packed', () => {
    submit();
    const field = named('swiper_tl_' + ID + '_ico3_start');
    expect(field.disabled).toBe(true);
    expect(JSON.parse(packField().value)['swiper_tl_' + ID + '_ico3_start']).toBeUndefined();
  });

  it('reuses the field when the form is sent a second time', () => {
    submit();
    submit();
    expect(form.querySelectorAll('input[data-swiper-pack]').length).toBe(1);
  });

  it('packs every slide of the form for itself', () => {
    document.body.innerHTML = '<form>' + fill(contract.html).replace(/<\/?form>/g, '') +
      fill(contract.html).replace(/<\/?form>/g, '').replaceAll(ID, '9b2c') + '</form>';
    form = document.querySelector('form');
    submit();
    const packs = [...form.querySelectorAll('input[data-swiper-pack]')].map((i) => i.name).sort();
    expect(packs).toEqual(['swiper_pack_7f3a', 'swiper_pack_9b2c']);
    // each pack holds only the names of its own slide
    form.querySelectorAll('input[data-swiper-pack]').forEach((p) => {
      const id = p.name.replace('swiper_pack_', '');
      Object.keys(JSON.parse(p.value)).forEach((k) => expect(k).toContain(id));
    });
  });

  it('ignores a form without slides', () => {
    document.body.innerHTML = '<form><input name="title" value="x"></form>';
    form = document.querySelector('form');
    expect(() => submit()).not.toThrow();
    expect(form.querySelector('input[data-swiper-pack]')).toBeNull();
    expect(form.querySelector('[name="title"]').disabled).toBe(false);
  });
});

describe('rows of elements that do not exist', () => {
  it('leaves out the fields of a hidden background row', () => {
    form.insertAdjacentHTML('beforeend', '<div class="SwiperPreview__bgrow" hidden><input name="swiper_bg_x" value="1"></div>');
    submit();
    expect(named('swiper_bg_x').disabled).toBe(true);
  });

  it('keeps the fields of a visible row', () => {
    form.insertAdjacentHTML('beforeend', '<div class="SwiperPreview__bgrow"><input name="swiper_bg_y" value="1"></div>');
    submit();
    expect(named('swiper_bg_y').disabled).toBe(false);
  });
});

describe('after a pageshow (back button)', () => {
  it('switches the fields on again', () => {
    submit();
    expect(named('swiper_alignel_' + ID + '_blk1').disabled).toBe(true);
    window.dispatchEvent(new Event('pageshow'));
    expect(named('swiper_alignel_' + ID + '_blk1').disabled).toBe(false);
  });
});

describe('too many fields (max_input_vars)', () => {
  const limit = (max) => {
    window.ProcessWire = { config: { SwiperSlider: { maxInputVars: max, maxInputMsg: 'Form has %1$d fields, only %2$d are allowed.' } } };
  };

  it('sends the form when it fits', () => {
    limit(1000);
    expect(submit().defaultPrevented).toBe(false);
    expect(document.getElementById('SwiperFieldLimit')).toBeNull();
  });

  it('stops the form and says why when it does not fit', () => {
    limit(3);
    const e = submit();
    expect(e.defaultPrevented).toBe(true);
    const box = document.getElementById('SwiperFieldLimit');
    expect(box).not.toBeNull();
    expect(box.getAttribute('role')).toBe('alert');
    expect(box.textContent).toMatch(/^Form has \d+ fields, only 3 are allowed\.$/);
  });

  it('switches the fields on again when it stops the form', () => {
    limit(3);
    submit();
    expect(named('swiper_alignel_' + ID + '_blk1').disabled).toBe(false);
  });

  it('shows the message only once', () => {
    limit(3);
    submit();
    submit();
    expect(document.querySelectorAll('#SwiperFieldLimit').length).toBe(1);
  });
});
