(() => {
  const root = document.querySelector('.listing');
  const form = root.querySelector('.filters');
  const cards = [...root.querySelectorAll('.event-card')];
  function filter() {
    const query = form.elements.q.value.trim();
    const category = form.elements.category.value;
    const params = new URLSearchParams();
    if (query) params.set('q', query);
    if (category) params.set('category', category);
    let count = 0;
    for (const card of cards) {
      card.hidden = (category && category !== card.dataset.category) ||
        !card.dataset.search.toLowerCase().includes(query.toLowerCase());
      if (!card.hidden) count++;
      const details = new URLSearchParams(params);
      details.set('event', card.id);
      card.querySelector('a').href = '?' + details;
    }
    root.querySelector('.results span').textContent = count + (count === 1 ? ' event' : ' events');
    root.querySelector('.results a').hidden = !query && !category;
    root.querySelector('.empty').hidden = count !== 0;
    const next = location.pathname + (params.toString() ? '?' + params : '');
    if (next !== location.pathname + location.search) history.replaceState(null, '', next);
  }
  form.addEventListener('input', filter);
  form.addEventListener('change', filter);
  form.addEventListener('submit', event => { event.preventDefault(); filter(); });
  window.addEventListener('pageshow', filter);
})();
