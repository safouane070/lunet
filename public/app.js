import {t} from './language.js';
import './motion.js?v=4';
import './tryon.js?v=3';
import './filters.js?v=3';
document.documentElement.classList.add('js');

const toast = document.querySelector('[data-toast]');
let toastTimer;
function announce(message) {
  if (!toast) return;
  toast.textContent = t(message);
  toast.classList.add('is-visible');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 4500);
}

const menu = document.getElementById('mobile-menu');
const menuTrigger = document.querySelector('[data-open-menu]');
menuTrigger?.addEventListener('click', () => {
  menu.showModal();
  menuTrigger.setAttribute('aria-expanded', 'true');
});
menu?.addEventListener('close', () => menuTrigger?.setAttribute('aria-expanded', 'false'));
menu?.querySelector('[data-close-dialog]')?.addEventListener('click', () => menu.close());
menu?.addEventListener('click', (event) => {
  if (event.target === menu) {
    const box = menu.getBoundingClientRect();
    if (event.clientX < box.left || event.clientX > box.right) menu.close();
  }
  if (event.target.closest('a')) menu.close();
});

// Restart a one-shot CSS animation class (a second save replays it) and drop it when done.
const replay = (element, name) => {
  element.classList.remove(name);
  void element.offsetWidth;
  element.classList.add(name);
  const done = (event) => {
    if (event.target !== element) return; // the heart icon's own end bubbles up first; wait for the ring
    element.classList.remove(name);
    element.removeEventListener('animationend', done);
  };
  element.addEventListener('animationend', done);
};

document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-save-form]');
    if (!form) return;
    event.preventDefault();
    const button = form.querySelector('button');
    if (button.disabled) return;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(form.action, {method: 'POST', body: new FormData(form), headers: {'X-Requested-With': 'XMLHttpRequest'}});
      if (!response.ok) throw new Error('Could not save');
      const data = await response.json();
      document.querySelectorAll('[data-selection-count]').forEach((count) => {
        if (count.textContent !== String(data.count)) replay(count, 'is-bumped');
        count.textContent = data.count;
        count.hidden = !data.count;
      });
      if (data.selected) replay(button, 'is-popping');
      document.querySelectorAll('[data-save-form]').forEach((other) => {
        const id = other.querySelector('input[name="id"]').value;
        const saved = data.ids.includes(id);
        const control = other.querySelector('button');
        control.classList.toggle('is-saved', saved);
        control.setAttribute('aria-pressed', String(saved));
        const label = other.querySelector('[data-save-label]');
        if (label) label.textContent = t(saved ? 'Saved to your selection' : 'Save to my selection');
        else control.setAttribute('aria-label', t(saved ? 'Remove this frame from your selection' : 'Save this frame to your selection'));
      });
      if (document.querySelector('[data-selection-page]')) {
        window.location.reload();
        return;
      }
      announce(data.selected ? 'Saved to your selection.' : data.count === 12 && !data.ids.includes(form.querySelector('input[name="id"]').value) ? 'Your selection is full. Remove a frame first.' : 'Removed from your selection.');
    } catch {
      announce('Could not save. Check your connection or refresh the page.');
    } finally {
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
});

document.querySelectorAll('[data-gallery]').forEach((gallery) => {
  const main = gallery.querySelector('[data-main-image]');
  const thumbs = [...gallery.querySelectorAll('[data-image]')];
  const show = (button) => {
    const visible = thumbs.filter((thumb) => !thumb.hidden);
    main.srcset = button.dataset.srcset ?? ''; // first, or the browser also fetches the large file
    main.src = button.dataset.image;
    main.classList.toggle('is-packshot', button.dataset.image.includes('/packshots/'));
    main.alt = `${gallery.dataset.photoLabel} ${visible.indexOf(button) + 1}`;
    gallery.querySelector('[data-gallery-index]').textContent = visible.indexOf(button) + 1;
    gallery.querySelector('[data-gallery-total]').textContent = visible.length;
    thumbs.forEach((thumb) => {
      thumb.classList.toggle('is-active', thumb === button);
      thumb.setAttribute('aria-pressed', String(thumb === button));
    });
  };
  thumbs.forEach((button) => button.addEventListener('click', () => show(button)));
  const total = gallery.querySelector('[data-gallery-total]');
  if (total) total.textContent = thumbs.filter((thumb) => !thumb.hidden).length;
  // Colourway picker: the gallery shows that colourway plus the shared photos; details follow.
  document.querySelectorAll('[data-colourway-pick]').forEach((pick) => {
    pick.addEventListener('click', () => {
      const way = pick.dataset.colourwayPick;
      thumbs.forEach((thumb) => { thumb.hidden = thumb.dataset.colourway !== undefined && thumb.dataset.colourway !== way; });
      document.querySelectorAll('[data-colourway-pick]').forEach((other) => {
        other.classList.toggle('is-active', other === pick);
        other.setAttribute('aria-pressed', String(other === pick));
      });
      document.querySelector('[data-colourway-name]').textContent = pick.dataset.name;
      document.querySelector('[data-detail-frame]').textContent = pick.dataset.frame;
      document.querySelector('[data-detail-lens]').textContent = pick.dataset.lens;
      const model = document.querySelector('[data-detail-model]');
      if (model) model.textContent = pick.dataset.model;
      show(thumbs.find((thumb) => thumb.dataset.colourway === way) || thumbs.find((thumb) => !thumb.hidden));
    });
  });
});

const filters = document.getElementById('filter-panel');
const filterTrigger = document.querySelector('[data-open-filters]');
const backdrop = document.querySelector('[data-filter-backdrop]');
function closeFilters() {
  filters?.classList.remove('is-open');
  filters?.removeAttribute('role');
  filters?.removeAttribute('aria-modal');
  document.body.classList.remove('has-filters');
  if (backdrop) backdrop.hidden = true;
  filterTrigger?.setAttribute('aria-expanded', 'false');
  filterTrigger?.focus();
}
filterTrigger?.addEventListener('click', () => {
  filters.classList.add('is-open');
  filters.setAttribute('role', 'dialog');
  filters.setAttribute('aria-modal', 'true');
  document.body.classList.add('has-filters');
  backdrop.hidden = false;
  filterTrigger.setAttribute('aria-expanded', 'true');
  filters.querySelector('[data-close-filters]').focus();
});
document.querySelector('[data-close-filters]')?.addEventListener('click', closeFilters);
backdrop?.addEventListener('click', closeFilters);
document.addEventListener('keydown', (event) => {
  if (!filters?.classList.contains('is-open')) return;
  if (event.key === 'Escape') closeFilters();
  if (event.key === 'Tab') {
    const controls = [...filters.querySelectorAll('button,a,input')].filter((element) => element.getClientRects().length && !element.disabled);
    const first = controls[0], last = controls.at(-1);
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  }
});
window.matchMedia('(min-width: 761px)').addEventListener('change', (event) => {
  if (event.matches && filters?.classList.contains('is-open')) closeFilters();
});
document.querySelector('[data-error-summary]')?.focus();

