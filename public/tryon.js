// Opens the fitting room at once and loads the studio (Jeeliz mirror) only when needed.
const STUDIO = '/studio.js?v=50';
let studio;
const load = () => (studio ??= import(STUDIO).catch(error => { studio = null; throw error; }));

document.addEventListener('pointerover', event => { if (event.target.closest?.('[data-try-on]')) load().catch(() => {}); }, {passive: true});
document.addEventListener('click', async event => {
  const button = event.target.closest('[data-try-on]');
  if (!button) return;
  event.preventDefault();
  const dialog = document.getElementById('virtual-tryon');
  if (!dialog.open) dialog.showModal();
  dialog.querySelector('[data-loader]').hidden = false;
  try { (await load()).openStudio(button.dataset.productId); }
  catch { const status = dialog.querySelector('[data-status]'); status.hidden = false; status.textContent = dialog.dataset.error; dialog.querySelector('[data-loader]').hidden = true; }
});
