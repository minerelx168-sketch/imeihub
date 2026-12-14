(() => {
    'use strict';
    const form = document.getElementById('imei-form');
    const field = form?.querySelector('#imei');
    const result = document.getElementById('result');
    if (!field || !result) return;
    const key = 'imeihub.check-transfer.v1';
    const next = document.querySelector('.ih-next');
    const popular = document.querySelector('nav.ih-options');
    const select = form.querySelector('select[name=code]');
    const code = () => select?.value || form.dataset.code;
    // Only select an existing, enabled option. Never submit or set the cost.
    const requested = new URLSearchParams(location.search).get('check');
    const shortcuts = ['APPLE_CARRIER_LITE', 'SAMSUNG_KNOX', 'MOTOROLA_INFO'];
    const choose = select && location.hash === '#checker' && shortcuts.includes(requested);
    const enabled = value => [...select.options].some(option =>
        option.value === value && !option.matches(':disabled'));
    if (choose && enabled(requested)) {
        select.value = requested;
        select.dispatchEvent(new Event('change', {bubbles:true}));
    }
    function valid(value) {
        if (!/^\d{15}$/.test(value) || /^0+$/.test(value)) return false;
        return [...value].reduce((sum, c, i) => {
            const d = Number(c) * (i % 2 ? 2 : 1);
            return sum + (d > 9 ? d - 9 : d);
        }, 0) % 10 === 0;
    }
    // A single tab, a single destination and an explicit click. Never auto-submit a paid request.
    try {
        const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
        sessionStorage.removeItem(key);
        if (saved && !field.value && saved.code === code() && valid(saved.imei) &&
            Date.now() >= saved.at && Date.now() - saved.at < 300000) {
            field.value = saved.imei;
            field.dispatchEvent(new Event('input', {bubbles:true}));
        }
    } catch (_) { /* Still allow manual entry when browser storage is unavailable. */ }
    document.addEventListener('click', event => {
        const link = event.target.closest?.('a.ih-choice[data-service-code]');
        if (!link || link.origin !== location.origin ||
            event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const target = link.dataset.serviceCode;
        if (link.pathname !== '/service.php' &&
            !(shortcuts.includes(target) && link.getAttribute('href') === '/?check=' + target + '#checker')) return;
        try {
            sessionStorage.removeItem(key);
            if (valid(field.value)) sessionStorage.setItem(key, JSON.stringify({
                code:link.dataset.serviceCode, imei:field.value, at:Date.now()
            }));
        } catch (_) {}
    });
    const hint = document.createElement('small');
    hint.id = 'ih-input-note';
    hint.className = 'ih-input-note';
    hint.setAttribute('role','status');
    form.after(hint);
    field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'),hint.id].filter(Boolean).join(' '));
    function explain() {
        const n = field.value.length;
        hint.textContent = !n ? 'Find your IMEI in Settings or dial *#06#.' :
            n < 15 ? n + ' of 15 digits' : valid(field.value) ? '15 digits · Format valid' :
            n === 15 ? 'Check the digits against your phone. The checksum failed.' : 'Enter only one 15-digit IMEI.';
    }
    if (choose && code() !== requested) {
        hint.textContent = 'That report is unavailable. Select a service and review its price before continuing.';
        select.selectedIndex = -1;
    } else if (choose) {
        hint.textContent = 'Selected: ' + select.selectedOptions[0].textContent.trim() + '. Review before submitting.';
        select.focus({preventScroll:true});
    } else explain();
    field.addEventListener('input', () => {
        explain();
        if (next) next.hidden = true;
    });
    // The home form can already run a paid check. Never suggest the same report again.
    if (popular && select) {
        const refresh = () => popular.querySelectorAll('[data-service-code]').forEach(link => {
            link.hidden = link.dataset.serviceCode === code() || !enabled(link.dataset.serviceCode);
        });
        select.addEventListener('change', () => { refresh(); explain(); });
        refresh();
    }
    let submitted = '';
    form.addEventListener('submit', event => {
        if (choose && select.selectedIndex < 0) {
            event.preventDefault();
            event.stopImmediatePropagation();
            select.focus();
            return;
        }
        if (form.classList.contains('loading')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        submitted = field.value;
        if (next) next.hidden = true;
        if (/^0{15}$/.test(submitted)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            explain();
            field.focus();
        }
    }, true);
    if (next) new MutationObserver(() => {
        next.hidden = result.hidden || submitted !== field.value || !valid(submitted) ||
            !result.querySelector('.result-banner--success');
    }).observe(result, {childList:true, attributes:true, attributeFilter:['hidden']});
})();
