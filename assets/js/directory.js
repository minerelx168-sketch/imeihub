(() => {
    const root = document.querySelector('.directory');
    if (!root) return;
    const search = root.querySelector('input');
    const filters = root.querySelectorAll('[data-filter]');
    const count = root.querySelector('.dir-count');
    const empty = root.querySelector('.dir-empty');
    const items = Array.from(root.querySelectorAll('.dir-card'), card => ({
        card,
        text: [card.querySelector('h2').textContent, card.querySelector('p').textContent,
               card.dataset.models || '', card.dataset.type || ''].join(' ').toLowerCase()
    }));
    let type = 'all';

    function refresh() {
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        let total = 0;
        for (const {card, text} of items) {
            card.hidden = (type !== 'all' && type !== card.dataset.type) ||
                !terms.every(term => text.includes(term));
            if (!card.hidden) total++;
        }
        count.textContent = total + ' ' + count.dataset.unit + (total === 1 ? '' : 's');
        empty.hidden = total !== 0;
    }
    function setType(value) {
        type = value;
        filters.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.filter === type)));
        refresh();
    }
    filters.forEach(button => button.addEventListener('click', () => setType(button.dataset.filter)));
    search.addEventListener('input', refresh);
    empty.querySelector('button').addEventListener('click', () => {
        search.value = '';
        setType('all');
        search.focus();
    });
    root.querySelector('.dir-tools').hidden = false;
    refresh();
})();
