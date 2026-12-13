// Fitting room UI. Loaded on demand by public/tryon.js. The live mirror is the Jeeliz engine with GlassesDB frames;
// each product opens on its closest real frame (Catalog::tryOnMatch), and the swatches are that frame's real colourways.
import * as mirror from './jeeliz.js';

const dialog = document.getElementById('virtual-tryon');
const $ = selector => dialog.querySelector(selector);
const $$ = selector => [...dialog.querySelectorAll(selector)];
const stage = $('[data-stage]');
const status = $('[data-status]');
const labels = JSON.parse(dialog.dataset.labels || '{}');
const saved = new Set(JSON.parse(dialog.dataset.selection || '[]'));
const cache = new Map();
let current = null, frames = [], sku = null, source = null, request = 0, faceTimer = 0;

// Swatch colours for GlassesDB frame and lens colours (named in data/glassesdb.json).
const FRAME = {black: '#151515', tortoise: 'linear-gradient(135deg,#3a2112,#8a5527 45%,#2a160b)', gold: 'linear-gradient(135deg,#f3dc9a,#b8893d)',
  silver: 'linear-gradient(135deg,#f3f4f5,#9a9ea3)', gunmetal: 'linear-gradient(135deg,#7a7d82,#2f3134)', crystal: 'linear-gradient(135deg,#f4f1ea,#cfc8bb)',
  brown: '#5b3a22', blue: '#2c4a7a', red: '#9c2b2b', pink: '#d99aa6', purple: '#6b4d8a', grey: '#8a8c8f', white: '#f2f0ea', green: '#3d5a3a', orange: '#d9762b', yellow: '#e2c541'};
const LENS = {grey: '#2b2d2f', brown: '#5a3a24', green: '#33402c', blue: '#2f5ea8', pink: '#c98f8f', purple: '#6d5a95', yellow: '#d8b638', orange: '#d47a32', clear: '#e8ecef', red: '#a3363a'};

const say = key => { status.textContent = key ? dialog.dataset[key] ?? key : ''; status.hidden = !key; };
const busy = on => { $('[data-loader]').hidden = !on; };

async function product(id) {
  if (!cache.has(id)) cache.set(id, fetch(`/try-on/products/${encodeURIComponent(id)}`, {headers: {Accept: 'application/json'}}).then(r => { if (!r.ok) throw new Error(r.status); return r.json(); }));
  try { return await cache.get(id); } catch (error) { cache.delete(id); throw error; }
}

function variantLabel(v) {
  return [labels[v.frame] ?? v.frame, v.lens && (labels[`lens-${v.lens}`] ?? v.lens), v.gradient && labels.gradient, v.mirror && labels.mirror].filter(Boolean).join(' · ');
}

function renderVariants() {
  const group = $('[data-variants]');
  group.replaceChildren(...current.tryOn.variants.map(v => {
    const button = Object.assign(document.createElement('button'), {type: 'button', className: 'studio-swatch studio-variant'});
    button.role = 'radio'; button.dataset.sku = v.sku;
    button.setAttribute('aria-checked', String(v.sku === sku));
    button.setAttribute('aria-label', variantLabel(v)); button.title = variantLabel(v);
    button.style.setProperty('--swatch', FRAME[v.frame] ?? '#888');
    button.style.setProperty('--lens', LENS[v.lens] ?? LENS.grey);
    return button;
  }));
  const active = current.tryOn.variants.find(v => v.sku === sku);
  $('[data-variant-label]').textContent = active ? variantLabel(active) : '';
}

function renderFrames() {
  $('[data-frame-count]').textContent = frames.length;
  $('[data-frames]').replaceChildren(...frames.map(item => {
    const button = Object.assign(document.createElement('button'), {type: 'button', className: 'studio-frame'});
    button.dataset.id = item.id;
    button.setAttribute('aria-label', `${item.brand} ${item.name}`);
    const img = Object.assign(document.createElement('img'), {src: item.image ?? '/favicon.svg', alt: '', loading: 'lazy', width: 96, height: 96});
    const name = Object.assign(document.createElement('span'), {textContent: item.brand});
    button.append(img, name);
    return button;
  }));
}

async function setSku(next) {
  sku = next;
  renderVariants();
  if (mirror.isRunning()) { stage.classList.add('is-changing'); await mirror.load(sku); stage.classList.remove('is-changing'); }
}

async function select(item) {
  current = item;
  $('[data-start-name]').textContent = item.brand;
  $('[data-start-brand]').textContent = `${item.name} · ${item.reference}`;
  const startImage = $('[data-start-image]');
  startImage.src = item.image ?? ''; startImage.hidden = !item.image;
  $('[data-current-name]').textContent = item.brand;
  $('[data-current-brand]').textContent = item.name;
  $('[data-current-ref]').textContent = item.reference;
  $('[data-frame-note]').textContent = dialog.dataset.frameNote.replace('%frame%', item.tryOn.name);
  $$('[data-current-link]').forEach(a => { a.href = item.url; });
  $('[data-save-id]').value = item.id;
  const isSaved = saved.has(item.id), save = $('[data-save-form] button');
  save.setAttribute('aria-pressed', String(isSaved));
  save.querySelector('[data-save-label]').textContent = isSaved ? dialog.dataset.savedLabel : dialog.dataset.saveLabel;
  $$('.studio-frame').forEach(b => b.setAttribute('aria-current', String(b.dataset.id === item.id)));
  mirror.prefetch(item.tryOn.sku);
  await setSku(item.tryOn.sku);
}

function live(on) {
  dialog.classList.toggle('is-live', on);
  $('[data-start-panel]').hidden = on;
  $('[data-stage-bar]').hidden = !on;
  $('[data-mirror]').hidden = !on;
}

async function begin(photo = null) {
  if (!current) return;
  const ticket = request;
  busy(true); say(photo ? 'loading' : 'cameraStarting');
  live(true); // the engine sizes itself to its placeholder, which must be visible first
  try {
    await mirror.start({
      placeHolder: $('[data-mirror]'), canvas: $('#JeelizVTOWidgetCanvas'), sku, photo,
      // The engine reports "no face" while it is still searching; only speak up if that lasts.
      onFace: found => {
        if (ticket !== request) return;
        clearTimeout(faceTimer);
        if (found) say(''); else faceTimer = setTimeout(() => ticket === request && say(photo ? 'noFacePhoto' : 'noFace'), 4000);
      },
    });
    if (ticket !== request || !dialog.open) { await mirror.stop(); return; }
    source = photo ? 'photo' : 'camera';
    mirror.setScale(Number($('[data-fit-scale]').value) / 100);
    const label = $('[data-source-label]');
    label.textContent = source === 'camera' ? label.dataset.photoLabel : label.dataset.cameraLabel;
    say('');
  } catch (error) {
    live(false);
    say({'camera-denied': 'cameraDenied', 'camera-unavailable': 'noCamera', 'photo-unreadable': 'noFacePhoto'}[error.code] ?? 'error');
  } finally { busy(false); }
}

async function stop() {
  request++;
  clearTimeout(faceTimer);
  await mirror.stop();
  live(false); source = null; say('');
  $('[data-adjust]').setAttribute('aria-pressed', 'false');
}

export async function openStudio(id) {
  const ticket = ++request;
  if (!dialog.open) dialog.showModal();
  busy(true);
  try {
    const item = await product(id);
    if (ticket !== request) return;
    frames = [item, ...item.more];
    renderFrames();
    await select(item);
    say('');
  } catch { say('error'); }
  finally { if (ticket === request) busy(false); }
}

$('[data-use-camera]').addEventListener('click', () => begin());
$('[data-upload]').addEventListener('change', event => { const file = event.target.files[0]; event.target.value = ''; if (file?.type.startsWith('image/')) begin(file); });
$('[data-source]').addEventListener('click', () => (source === 'camera' ? $('[data-upload]').click() : begin()));
$('[data-frames]').addEventListener('click', event => {
  const item = frames.find(f => f.id === event.target.closest('.studio-frame')?.dataset.id);
  if (item) select(item);
});
$('[data-variants]').addEventListener('click', event => {
  const button = event.target.closest('.studio-variant');
  if (button) setSku(button.dataset.sku);
});
$('[data-variants]').addEventListener('keydown', event => { // arrow keys move within the colour group
  const swatch = event.target.closest('.studio-variant');
  if (!swatch || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
  const group = [...swatch.parentElement.children], step = (event.key === 'ArrowRight') === (document.dir !== 'rtl') ? 1 : -1;
  const next = group[(group.indexOf(swatch) + step + group.length) % group.length];
  next.focus(); next.click(); event.preventDefault();
});
$('[data-fit-scale]').addEventListener('input', event => {
  $('[data-fit-output]').textContent = `${event.target.value}%`;
  mirror.setScale(Number(event.target.value) / 100);
});
$('[data-adjust]').addEventListener('click', event => {
  const on = event.currentTarget.getAttribute('aria-pressed') !== 'true';
  event.currentTarget.setAttribute('aria-pressed', String(on));
  mirror.adjust(on);
  say(on ? 'adjusting' : '');
});
$('[data-snapshot]').addEventListener('click', async () => {
  const blob = mirror.isRunning() && await mirror.snapshot();
  if (!blob) return;
  const file = new File([blob], `lunet-${current?.reference ?? 'try-on'}.png`, {type: 'image/png'});
  if (navigator.canShare?.({files: [file]}) && matchMedia('(pointer:coarse)').matches) {
    try { await navigator.share({files: [file], title: 'LUNET'}); return; } catch { /* fall back to download */ }
  }
  const link = Object.assign(document.createElement('a'), {href: URL.createObjectURL(file), download: file.name});
  link.click(); setTimeout(() => URL.revokeObjectURL(link.href), 4000);
  say('saved'); setTimeout(() => status.textContent === dialog.dataset.saved && say(''), 2500);
});
$('[data-studio-close]').addEventListener('click', () => dialog.close());
dialog.addEventListener('close', stop);
dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
document.addEventListener('visibilitychange', () => { if (document.hidden && source === 'camera') stop(); });
window.addEventListener('pagehide', () => mirror.stop());
// app.js flips aria-pressed after a save; remember it so switching frames shows the right state.
const saveButton = $('[data-save-form] button');
new MutationObserver(() => {
  if (!current) return;
  if (saveButton.getAttribute('aria-pressed') === 'true') saved.add(current.id); else saved.delete(current.id);
}).observe(saveButton, {attributes: true, attributeFilter: ['aria-pressed']});
