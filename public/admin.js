// LUNET admin: plain progressive enhancement; every form also works without this file.
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

// Filters apply as soon as a dropdown changes.
$$('[data-autosubmit]').forEach((select) => select.addEventListener('change', () => select.form.requestSubmit()));

// Ask before a destructive form submits.
$$('form[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
  if (!window.confirm(form.dataset.confirm)) event.preventDefault();
}));

// Warn before leaving a form with unsaved edits.
$$('[data-dirty-guard]').forEach((form) => {
  let dirty = false;
  const note = form.querySelector('[data-dirty-note]');
  const mark = () => { dirty = true; if (note) note.hidden = false; };
  form.addEventListener('input', mark);
  form.addEventListener('change', mark);
  form.addEventListener('lunet:changed', mark);
  form.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', (event) => { if (dirty) event.preventDefault(); });
});

// Drag to reorder (mouse); the arrow buttons do the same for keyboard users.
function sortable(list, itemSelector, onChange) {
  let dragged = null;
  list.addEventListener('dragstart', (event) => {
    dragged = event.target.closest(itemSelector);
    if (!dragged) return;
    event.dataTransfer.effectAllowed = 'move';
    requestAnimationFrame(() => dragged.classList.add('is-dragging'));
  });
  list.addEventListener('dragover', (event) => {
    const over = event.target.closest(itemSelector);
    if (!dragged || !over || over === dragged) return;
    event.preventDefault();
    $$('.is-over', list).forEach((el) => el.classList.remove('is-over'));
    over.classList.add('is-over');
    const box = over.getBoundingClientRect();
    const after = (event.clientY - box.top) / box.height > 0.5 || (event.clientX - box.left) / box.width > 0.5;
    over.parentNode.insertBefore(dragged, after ? over.nextSibling : over);
  });
  list.addEventListener('dragend', () => {
    if (!dragged) return;
    dragged.classList.remove('is-dragging');
    $$('.is-over', list).forEach((el) => el.classList.remove('is-over'));
    dragged = null;
    onChange();
  });
}

// Inputs inside repeated rows carry data-name; their real names are rebuilt from the row order.
function renumber(rows, prefix) {
  rows.forEach((row, i) => $$('[data-name]', row).forEach((input) => { input.name = `${prefix}[${i}][${input.dataset.name}]`; }));
}

/* ---------- Product list ---------- */
const bulkForm = document.querySelector('[data-bulk]');
if (bulkForm) {
  const bar = document.querySelector('[data-bulkbar]');
  const rows = $$('[data-row-check]');
  const all = document.querySelector('[data-check-all]');
  const scopeAll = document.querySelector('[data-scope-all]');
  const refresh = () => {
    const selected = rows.filter((box) => box.checked).length;
    bar.hidden = selected === 0;
    bar.querySelector('[data-selected-count]').textContent = scopeAll?.checked ? scopeAll.parentElement.textContent.trim().replace(/^alle /, '') : selected;
    all.checked = selected > 0 && selected === rows.length;
    all.indeterminate = selected > 0 && selected < rows.length;
    if (!selected && scopeAll) scopeAll.checked = false;
  };
  all.addEventListener('change', () => { rows.forEach((box) => { box.checked = all.checked; }); refresh(); });
  rows.forEach((box) => box.addEventListener('change', refresh));
  scopeAll?.addEventListener('change', refresh);
  bulkForm.addEventListener('submit', (event) => {
    if (scopeAll?.checked && !window.confirm(`Deze actie geldt voor ${scopeAll.parentElement.textContent.trim()}. Doorgaan?`)) event.preventDefault();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !bar.hidden) { rows.forEach((box) => { box.checked = false; }); refresh(); }
  });
  // Typing a price in a row saves that row on Enter or when the field is left.
  $$('.admin-price-input').forEach((input) => {
    const start = input.value;
    input.addEventListener('change', () => {
      if (input.value === start) return;
      input.classList.add('is-saving');
      document.getElementById(input.getAttribute('form')).requestSubmit();
    });
  });
}

/* ---------- Product editor ---------- */
const editor = document.querySelector('[data-editor]');
if (editor) {
  const ways = editor.querySelector('[data-ways]');
  const photos = editor.querySelector('[data-photos]');
  const changed = () => editor.dispatchEvent(new Event('lunet:changed'));
  const wayLabel = (row, i) => `${i + 1} · ${row.querySelector('[data-name="frame"]').value}/${row.querySelector('[data-name="lens"]').value}`;

  // Keep every photo's colourway dropdown in step with the colourway rows (renumbered, relabelled, removed).
  const syncWays = (removedIndex = null) => {
    const rows = $$('[data-way]', ways);
    rows.forEach((row, i) => { row.querySelector('[data-way-n]').textContent = i + 1; });
    renumber(rows, 'colourways');
    $$('[data-way-select]', photos).forEach((select) => {
      let value = select.value === '' ? null : Number(select.value);
      if (removedIndex !== null && value !== null) value = value === removedIndex ? null : value > removedIndex ? value - 1 : value;
      select.replaceChildren(new Option('Alle versies', ''), ...rows.map((row, i) => new Option(wayLabel(row, i), String(i))));
      select.value = value === null ? '' : String(value);
    });
  };
  ways.addEventListener('change', () => syncWays());
  editor.querySelector('[data-add-way]').addEventListener('click', () => {
    ways.append(editor.querySelector('[data-way-template]').content.firstElementChild.cloneNode(true));
    syncWays();
    ways.lastElementChild.querySelector('input').focus();
    changed();
  });
  ways.addEventListener('click', (event) => {
    const button = event.target.closest('[data-remove-way]');
    if (!button) return;
    const row = button.closest('[data-way]');
    const index = $$('[data-way]', ways).indexOf(row);
    row.remove();
    syncWays(index);
    changed();
  });

  const syncPhotos = () => {
    const rows = $$('[data-photo]', photos);
    rows.forEach((row, i) => { row.querySelector('[data-photo-n]').textContent = i + 1; });
    renumber(rows, 'photos');
  };
  sortable(photos, '[data-photo]', () => { syncPhotos(); changed(); });
  photos.addEventListener('click', (event) => {
    const button = event.target.closest('[data-move]');
    if (!button) return;
    const row = button.closest('[data-photo]');
    const [first, second] = Number(button.dataset.move) < 0 ? [row, row.previousElementSibling] : [row.nextElementSibling, row];
    if (!first || !second) return;
    photos.insertBefore(first, second);
    syncPhotos();
    button.focus();
    changed();
  });
  photos.addEventListener('change', (event) => {
    if (event.target.matches('[data-photo-hide]')) event.target.closest('[data-photo]').classList.toggle('is-off', event.target.checked);
  });
  editor.addEventListener('submit', (event) => {
    const visible = $$('[data-photo-hide]', photos).filter((box) => !box.checked).length;
    if (photos.children.length && !visible) { event.preventDefault(); window.alert('Laat minstens één foto zichtbaar.'); }
  });
}

/* ---------- Homepage ---------- */
const options = $$('#all-products option');
const pickProduct = (value) => {
  const option = options.find((o) => o.value === value.trim());
  return option && { id: option.value.slice(-12), img: option.dataset.img, brand: option.dataset.brand, name: option.dataset.name };
};
$$('[data-chips]').forEach((list) => {
  const section = list.closest('.admin-card');
  const form = list.closest('form');
  const changed = () => form.dispatchEvent(new Event('lunet:changed'));
  sortable(list, '[data-chip]', changed);
  list.addEventListener('click', (event) => {
    if (event.target.closest('[data-remove-chip]')) { event.target.closest('[data-chip]').remove(); changed(); }
  });
  const add = section.querySelector('[data-add-chip]');
  add.addEventListener('change', () => {
    const product = pickProduct(add.value);
    if (!product) return;
    const ids = $$('input[type=hidden]', list).map((input) => input.value);
    if (ids.includes(product.id)) { add.setCustomValidity('Staat er al in.'); add.reportValidity(); return; }
    if (ids.length >= Number(list.dataset.max)) { add.setCustomValidity(`Maximaal ${list.dataset.max}.`); add.reportValidity(); return; }
    add.setCustomValidity('');
    const chip = document.querySelector('[data-chip-template]').content.firstElementChild.cloneNode(true);
    const hidden = chip.querySelector('input');
    hidden.name = list.dataset.field;
    hidden.value = product.id;
    chip.querySelector('img').src = product.img;
    chip.querySelector('strong').textContent = product.brand;
    chip.querySelector('strong + span').textContent = product.name;
    chip.querySelector('[data-remove-chip]').setAttribute('aria-label', `Verwijder ${product.brand} ${product.name}`);
    list.append(chip);
    add.value = '';
    changed();
  });
  add.addEventListener('input', () => add.setCustomValidity(''));
});
$$('[data-shape]').forEach((row) => {
  const input = row.querySelector('[data-shape-input]');
  input.addEventListener('change', () => {
    const product = pickProduct(input.value);
    const id = row.querySelector('[data-shape-id]');
    const img = row.querySelector('[data-shape-img]');
    if (!product) { input.setCustomValidity('Kies een product uit de lijst.'); input.reportValidity(); return; }
    input.setCustomValidity('');
    id.value = product.id;
    img.src = product.img;
    img.hidden = false;
  });
});
