const form = document.querySelector('[data-filter-form]');

if (form) {
  let request;
  let pending;
  const panel = document.getElementById('filter-panel');

  async function update(url, push = true) {
    request?.abort();
    const current = new AbortController();
    request = current;
    const results = document.querySelector('.catalog-results');
    results.setAttribute('aria-busy', 'true');
    document.querySelector('.collection-page').classList.add('is-filtering');
    try {
      const response = await fetch(url, {signal: current.signal});
      if (!response.ok) throw new Error('Collection unavailable');
      const next = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (current.signal.aborted) return;
      results.replaceChildren(...next.querySelector('.catalog-results').childNodes);
      results.animate([{opacity: .5}, {opacity: 1}], {duration: 180, easing: 'ease-out'});  // new results settle in, no hard cut
      const total = next.querySelector('.collection-total').textContent;
      document.querySelector('.collection-total').textContent = total;
      panel.querySelector('[data-filter-result-count]').textContent = next.querySelector('[data-filter-result-count]').textContent;
      const nextInputs = [...next.querySelectorAll('input[form="collection-form"]')];
      panel.querySelectorAll('input[form="collection-form"]').forEach(input => {
        const fresh = nextInputs.find(item => item.name === input.name && item.value === input.value);
        if (!fresh) return;
        input.checked = fresh.checked;
        input.disabled = fresh.disabled;
        const count = input.closest('label').querySelector('small');
        if (count) count.textContent = fresh.closest('label').querySelector('small').textContent;
      });
      document.getElementById('zoeken').value = next.getElementById('zoeken').value;
      document.getElementById('sort').value = next.getElementById('sort').value;
      const preview = document.querySelector('[name="preview"]');  // only rendered while the try-on is enabled
      if (preview) preview.checked = Boolean(next.querySelector('[name="preview"]')?.checked);
      document.querySelectorAll('[data-audience]').forEach(link => {
        const fresh = [...next.querySelectorAll('[data-audience]')].find(item => item.dataset.audience === link.dataset.audience);
        link.setAttribute('aria-current', fresh.getAttribute('aria-current'));
      });
      const trigger = document.querySelector('[data-open-filters]');
      trigger.querySelector('.filter-count')?.remove();
      const count = next.querySelector('.filter-count');
      if (count) trigger.append(count.cloneNode(true));
      if (push && url.href !== location.href) history.pushState({}, '', url);
      document.title = next.title;
      // Language links must retain the currently applied filters as well.
      document.querySelectorAll('.language-options a').forEach(link => {
        const target = new URL(url);
        target.searchParams.set('lang', new URL(link.href).searchParams.get('lang'));
        link.href = target;
      });
    } catch (error) {
      if (error.name !== 'AbortError') window.location.assign(url);
    } finally {
      if (!current.signal.aborted) {
        results.removeAttribute('aria-busy');
        document.querySelector('.collection-page').classList.remove('is-filtering');
      }
    }
  }

  function apply() {
    clearTimeout(pending);
    const params = new URLSearchParams(new FormData(form));
    for (const [key, value] of [...params]) if (!value) params.delete(key);
    update(new URL(form.action + '?' + params));
  }

  document.addEventListener('change', event => {
    if (event.target.form === form) apply();
  });
  document.getElementById('zoeken').addEventListener('input', () => {
    clearTimeout(pending);
    pending = setTimeout(apply, 300);
  });
  form.addEventListener('submit', event => {
    event.preventDefault();
    apply();
    if (event.submitter?.matches('[data-close-after-filter]')) {
      panel.querySelector('[data-close-filters]').click();
    }
  });
  document.addEventListener('click', event => {
    const audience = event.target.closest('[data-audience]');
    if (audience) {
      event.preventDefault();
      panel.querySelectorAll('[name="gender[]"]').forEach(input => {
        input.checked = input.value === audience.dataset.audience;
      });
      apply();
      return;
    }
    const link = event.target.closest('.active-filters a, .filter-top a, .pagination a, .empty-state a');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey) return;
    event.preventDefault();
    update(new URL(link.href));
    if (link.closest('.pagination')) {
      document.querySelector('.audience-tabs').scrollIntoView({block: 'start'});
    }
  });
  window.addEventListener('popstate', () => update(new URL(location.href), false));
}
