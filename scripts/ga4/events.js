  // Inside the existing signed-consent closure. No new tag, storage or API calls.
  const route = location.pathname;
  const page = route.startsWith('/article/') ? 'article' :
    route === '/' || route === '/index.php' ? 'home' : route.includes('/',1) ? 'directory' : route.slice(1).replace(/\.php$/, '');
  const codes = new Set('IMEI_BASIC APPLE_BASIC APPLE_CARRIER_LITE APPLE_CARRIER_PRO APPLE_CARRIER_PRO_PLUS APPLE_MAX_INFO APPLE_ICLOUD_STATUS APPLE_ICLOUD_CLEAN APPLE_ICLOUD_CLEAN_SN APPLE_ICLOUD_ID_HINT APPLE_MAC_ICLOUD_STATUS APPLE_MAC_ICLOUD_CLEAN APPLE_MDM APPLE_MDM_SN APPLE_MDM_FMI APPLE_WARRANTY APPLE_WARRANTY_SN APPLE_PART_NUMBER APPLE_SIM_LOCK APPLE_GSX_TETHER APPLE_CASE_REPAIR_HISTORY APPLE_SOLD_BY_COVERAGE APPLE_SOLD_BY_HISTORY APPLE_GSX_LIGHT APPLE_FULL_GSX APPLE_GSX_MAX BLACKLIST_SIMPLE BLACKLIST_FULL SAMSUNG_INFO SAMSUNG_KNOX XIAOMI_STATUS HUAWEI_INFO HONOR_INFO MOTOROLA_INFO LENOVO_INFO PIXEL_INFO TMOBILE_USA TMOBILE_USA_PRO VERIZON_USA_PRO YANDEX_ALICE HLR_LOOKUP NUMBER_TYPE PING_SMS PING_SMS_S2'.split(' '));
  const publicSlugs = new Set('free-imei-check apple-basic apple-icloud apple-icloud-status apple-warranty apple-sim-lock apple-mdm apple-full-gsx blacklist samsung-info huawei-info xiaomi-status pixel-info motorola-info apple samsung huawei xiaomi oppo vivo realme oneplus motorola nokia sony google'.split(' '));
  const slugOf = u => publicSlugs.has(u.searchParams.get('slug')) ? u.searchParams.get('slug') : 'other';
  const eligible = () => started && active() && window['ga-disable-' + id] === false;
  const emit = (name, fields = {}) => {
    if (!eligible()) return;
    try { window.gtag('event', name, {...base(), page_kind: page, ...fields}); }
    catch { /* Optional analytics never controls navigation or form submission. */ }
  };
  const service = form => {
    const code = form.querySelector('select[name="code"]')?.value || form.dataset.code;
    return codes.has(code) ? {service_code:code, check_tier:code === 'IMEI_BASIC' ? 'free' : 'paid'} :
      {service_code:'other', check_tier:'unknown'};
  };
  function observeJourney() {
    if (page === 'guest-checkout') return;
    if (['brand','service'].includes(page)) emit('detail_view', {catalog_item:slugOf(sourceURL)});
    const destinations = new Map(['services','brands','articles','service','brand','check','topup','signup','login','contact','orders','guest-checkout','api-docs'].map(x=>['/'+x+'.php',x]));
    destinations.set('/', 'home');
    document.addEventListener('click', e => {
      if (!eligible()) return;
      const filter = e.target.closest('.dir-filters [data-filter]')?.dataset.filter;
      if (['free','premium','all'].includes(filter)) emit('catalog_filter', {filter_type:filter});
      const a = e.target.closest('a[href]');
      if (!a) return;
      let u;
      try { u = new URL(a.href); } catch { return; }
      if (u.origin !== location.origin) return;
      const destination = u.pathname.startsWith('/article/') ? 'article' : destinations.get(u.pathname);
      if (!destination) return;
      const placement = a.closest('.article-body') ? 'article_body' : a.closest('.ih-reading') ? 'related' :
        a.closest('#result') ? 'result' : a.closest('.ih-options') ? 'shortcut' : a.closest('header') ? 'header' :
        a.closest('footer') ? 'footer' : a.closest('.dir-card,.brand-tile') ? 'catalog' : 'body';
      const fields = {destination, placement};
      if (['brand','service'].includes(destination)) fields.catalog_item = slugOf(u);
      if (codes.has(a.dataset.serviceCode)) fields.service_code = a.dataset.serviceCode;
      emit('navigation_click', fields);
    }, true);
    let searchTimer;
    document.querySelector('.dir-search input')?.addEventListener('input', () => {
      clearTimeout(searchTimer);
      if (!eligible()) return;
      const version = revision;
      searchTimer = setTimeout(() => {
        if (version !== revision) return;
        const count = document.querySelectorAll('.dir-card:not([hidden])').length;
        emit('catalog_search', {result_range:count === 0 ? 'none' : count < 4 ? '1-3' : '4+'});
      }, 600);
    });
    document.querySelectorAll('details').forEach(el => el.addEventListener('toggle', () => {
      if (el.open && el.querySelector('summary')) emit('disclosure_open');
    }));
    const article = document.querySelector('.article-body');
    if (article) {
      const milestones = new Set([25,50,75,90]);
      const measure = () => {
        if (!eligible() || document.hidden) return;
        const rect = article.getBoundingClientRect();
        if (rect.height <= 0) return;
        for (const depth of milestones) {
          if ((innerHeight - rect.top) * 100 >= rect.height * depth) {
            milestones.delete(depth);
            emit('article_depth', {depth_percent:depth});
          }
        }
      };
      window.addEventListener('scroll', measure, {passive:true});
      measure();
    }
    const form = document.querySelector('#imei-form,#check-form');
    const result = document.getElementById('result');
    if (!form || !result) return;
    let focused = false, attempt;
    form.addEventListener('focusin', e => {
      if (!focused && eligible() && e.target.matches('#imei')) {
        focused = true;
        emit('checker_focus', service(form));
      }
    });
    form.querySelector('select[name="code"]')?.addEventListener('change', () => emit('checker_select', service(form)));
    form.addEventListener('submit', () => {
      attempt = null;
      if (!eligible()) return;
      const fields = service(form);
      emit('checker_submit', fields);
      // The checker renders progress synchronously only after validation.
      const current = {fields, start:performance.now(), pending:false, validated:false};
      attempt = current;
      queueMicrotask(() => {
        if (attempt !== current) return;
        if (result.matches('.result--progress')) { current.validated = true; emit('lookup_start', fields); }
        else {
          attempt = null;
          if (!result.hidden && result.querySelector('.result-banner--warn')) emit('checker_invalid', fields);
        }
      });
    }, true);
    const finish = outcome => {
      if (!attempt) return;
      const {fields,start} = attempt;
      attempt = null;
      const ms = performance.now() - start;
      emit('lookup_outcome', {...fields, outcome, wait_band:ms < 2000 ? 'under_2s' : ms < 10000 ? '2_10s' : ms < 30000 ? '10_30s' : '30s_plus'});
    };
    new MutationObserver(() => {
      if (!attempt?.validated || result.hidden || !result.matches('.result--report')) return;
      if (result.querySelector('.result-processing')) {
        if (!attempt.pending) emit('lookup_pending', attempt.fields);
        attempt.pending = true;
      } else if (result.querySelector('.result-banner--success')) finish('success');
      else if (result.querySelector('a[href="/topup.php"]')) finish('low_credit');
      else if (result.querySelector('.result-banner--error')) finish('error');
      else if (result.querySelector('.result-banner--warn')) finish('warning');
    }).observe(result, {childList:true});
    new MutationObserver(records => {
      if (attempt?.validated && records.some(r => [...r.addedNodes].some(n => n.id === 'credit-popup'))) finish('low_credit');
    }).observe(document.body, {childList:true});
    resetJourney = () => { attempt = null; focused = false; clearTimeout(searchTimer); };
  }
  let resetJourney = () => {};
