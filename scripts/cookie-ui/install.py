"""Refresh the optional cookie controls on IMEIHub's two reviewed live JS assets."""
import re, subprocess, argparse, hashlib, os, shutil, tempfile
from pathlib import Path

ROOT = Path('/opt/imeihub')
PINS = {'includes/layout.php':None, 'privacy.php':None,
        'assets/js/google-ads-events.js':'0a42ee5a8d2b637705ad99710a158c2d5be994d1356a863e2793dee72929291a',
        'assets/analytics.js': 'fc47e9834ee69bc6f869f6c7e31fff1ff6e990ce39aa05ea1a4df7922954ecc6',
        'assets/js/main.js': '0067ad1bf12a6e4df1aac44b3dfc3534012575004813a1e3382d61ed0ba6c241'}

BANNER = r"""  const banner = document.createElement('aside');
  banner.id = 'ih-cookies';
  banner.setAttribute('aria-labelledby', 'ih-cookie-title');
  banner.setAttribute('aria-describedby', 'ih-cookie-info');
  banner.innerHTML = `
    <style>
      #ih-cookies {
        --gap: clamp(12px, 2vw, 24px);
        --gutter: clamp(14px, 2vw, 28px);
        --base: calc(var(--gap) + env(safe-area-inset-bottom, 0px));
        --chat: 0px;
        position: fixed; z-index: 9999; bottom: var(--base);
        left: calc(var(--gap) + env(safe-area-inset-left, 0px));
        right: calc(var(--gap) + env(safe-area-inset-right, 0px));
        width: auto; max-width: none; margin: 0; max-height: 86vh;
        max-height: calc(100dvh - var(--base) - env(safe-area-inset-top, 0px) - 12px);
        overflow-y: auto; overscroll-behavior: contain;
        padding: 8px var(--gutter) 14px;
        background: #fff; border: 1px solid #dce1ef; border-radius: 18px;
        box-shadow: 0 12px 44px #11183d24, 0 2px 6px #11183d0a;
        font: 400 .875rem/1.5 var(--font, system-ui, sans-serif);
        color: #475569; overflow-wrap: anywhere; text-align: left;
      }
      #ih-cookies, #ih-cookies * { box-sizing: border-box }
      #ih-cookies .ih-cookie-head { display: flex; gap: 10px; align-items: center }
      #ih-cookies svg { width: 36px; height: 36px; flex: none; padding: 6px;
        border-radius: 12px; background: #eef2ff; color: #4f46e5 }
      #ih-cookie-title { font-size: 1.0625rem; font-weight: 700; line-height: 1.25; color: #101932 }
      #ih-cookies p { font: inherit; color: inherit; margin: 6px 0 14px }
      #ih-cookies a { color: #4338ca; font-weight: 600; text-decoration: underline; text-underline-offset: 3px }
      #ih-cookies .ih-cookie-actions { display: flex; flex-wrap: wrap; gap: 10px }
      #ih-cookies button { font: 600 .9375rem/1.25 var(--font, system-ui, sans-serif);
        min-height: 46px; cursor: pointer; border: 1px solid #cbd5e1;
        border-radius: 12px; background: #fff; color: #26344d;
        padding: 10px; flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere }
      #ih-cookies .ih-cookie-accept { background: #4f46e5; color: white; border-color: #4f46e5 }
      #ih-cookies .ih-cookie-close { flex: 0 0 44px; margin: 0 -9px 0 auto; padding: 0;
        font: 400 25px/1 system-ui; color: #52617a; border: none; background: transparent }
      #ih-cookies :focus-visible { outline: 3px solid #2563eb; outline-offset: 2px }
      #ih-cookies button:disabled { background: #e2e8f0; color: #475569; border-color: #cbd5e1; cursor: wait }
      #ih-cookies [role=status] { margin: 10px 0 0; font-weight: 500 }
      @media (hover: hover) {
        #ih-cookies button:enabled:hover { background: #eef2ff; color: #3730a3 }
        #ih-cookies .ih-cookie-accept:enabled:hover { background: #3730a3; color: #fff }
      }
      body:has(#ih-cookies) #illustrative-activity { display: none }
      body:has(#tidio-chat-iframe) #ih-cookies { --chat: 72px }
      #ih-cookies .ih-cookie-actions, #ih-cookies [role=status] { margin-right: var(--chat) }
      @media (min-width: 52em) {
        #ih-cookies {
          display: grid; align-items: center; gap: 4px 16px;
          grid-template-columns: 42px minmax(0, 1fr) 19rem 44px;
          padding-top: 18px; padding-bottom: 18px;
          padding-right: calc(var(--gutter) + var(--chat));
        }
        #ih-cookies .ih-cookie-head { display: contents }
        #ih-cookies svg { grid-area: 1 / 1 / 3 / 2; width: 42px; height: 42px; padding: 8px }
        #ih-cookie-title { grid-area: 1 / 2 }
        #ih-cookies #ih-cookie-info { grid-area: 2 / 2; margin: 0; max-width: 84ch }
        #ih-cookies .ih-cookie-actions { grid-area: 1 / 3 / 3 / 4; margin: 0 }
        #ih-cookies .ih-cookie-close { grid-area: 1 / 4 / 3 / 5; width: 44px; margin: 0 }
        #ih-cookies [role=status] { grid-column: 2 / -1; margin: 0 }
      }
      @media (max-height: 460px) {
        #ih-cookies { padding-top: 6px; padding-bottom: 12px }
        #ih-cookies p { margin: 2px 0 10px }
      }
      #ih-cookies .ih-cookie-manage { background:#eef2ff; color:#303fc4; border-color:#e0e7ff }
      #ih-cookies .ih-cookie-accept { flex-grow: 1.5 }
      #ih-options {
        width:min(520px,calc(100% - 24px)); max-height:90vh; max-height:90dvh;
        padding:clamp(16px,4vw,24px); margin:auto; border:none; border-radius:20px;
        color:#17213a; background:white; box-shadow:0 24px 70px #101b383d; overflow:auto;
        font:400 .875rem/1.5 var(--font,system-ui,sans-serif); overscroll-behavior:contain
      }
      #ih-options::backdrop { background:rgba(15,23,42,.54) }
      html:has(#ih-options[open]) { overflow:hidden }
      #ih-options .ih-top { display:flex; align-items:center; justify-content:space-between; gap:8px }
      #ih-options h2 { font:700 1.2rem/1.3 var(--font,system-ui,sans-serif); margin:0; color:#111b32 }
      #ih-options .ih-exit { border-radius:50%; padding:0; flex:0 0 44px; min-height:44px;
        font-size:24px; font-weight:400; color:#536078; border-color:#dfe4f2 }
      #ih-options p { color:#536078; margin:6px 0 18px }
      #ih-options label { display:flex; align-items:center; justify-content:space-between; gap:14px;
        padding:14px 16px; margin:10px 0; border:1px solid #e1e5ee; border-radius:14px; cursor:pointer }
      #ih-options label:first-of-type { cursor:default }
      #ih-options strong { display:block; font-size:.94rem; margin-bottom:3px; line-height:1.4 }
      #ih-options small { display:block; font-size:.83rem; line-height:1.5; color:#536078 }
      #ih-options input { appearance:none; -webkit-appearance:none; flex:none; width:44px; height:26px;
        border-radius:99px; border:0; background:#c7d0de; padding:3px; margin:0; cursor:pointer }
      #ih-options input::before { content:''; display:block; width:20px; height:20px; border-radius:50%;
        background:white; box-shadow:0 1px 3px #16203a33 }
      #ih-options input:checked { background:#4148ed }
      #ih-options input:checked::before { transform:translateX(18px) }
      #ih-options input:disabled { opacity:.56; cursor:default }
      #ih-options .ih-buttons { display:flex; gap:8px; margin-top:22px; flex-wrap:wrap }
      #ih-options .ih-buttons button { background:#eef2ff; color:#3041c9; border:0; border-radius:30px;
        padding:10px 12px; font-size:.875rem; flex:1 1 auto }
      #ih-options .ih-buttons button:last-child { background:#3348eb; color:white }
      #ih-options .ih-buttons button:hover { filter:brightness(.94) }
      @media(max-width:480px) {
        #ih-options .ih-buttons { display:grid; grid-template-columns:1fr 1fr; margin-top:16px }
        #ih-options .ih-buttons button:last-child { grid-column:1/-1 }
        #ih-options label { padding:12px; gap:10px }
      }
      @media(forced-colors:active) { #ih-options input { appearance:auto } }
    </style>
    <div class="ih-cookie-head">
      <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
        <path d="M13 2.2A9.9 9.9 0 1 0 21.8 11a4.2 4.2 0 0 1-5-4.2A4.2 4.2 0 0 1 13 2.2Z"/>
        <path d="M7.5 10h.2m5.8 2h.2M10 16.5h.2M18 2.5h.1M21.5 6h.1" stroke-width="2.6"/>
      </svg>
      <strong id="ih-cookie-title">Cookie preferences</strong>
      <button type="button" class="ih-cookie-close" aria-label="Close and reject optional cookies" title="Close without accepting">×</button>
    </div>
    <p id="ih-cookie-info">We use essential cookies to enable our website to function properly, and we use analytical and marketing cookies only with your consent. <a href="/privacy.php">Privacy policy</a></p>
    <div class="ih-cookie-actions">
      <button type="button" class="ih-cookie-manage" aria-haspopup="dialog">Manage cookies</button>
      <button type="button" class="ih-cookie-accept">Accept</button>
    </div>
    <p role="status" hidden></p>
    <dialog id="ih-options" aria-labelledby="ih-options-title" aria-describedby="ih-options-desc">
      <div class="ih-top"><h2 id="ih-options-title">Manage cookies</h2>
        <button type="button" class="ih-exit" aria-label="Close and reject optional cookies" autofocus>×</button>
      </div>
      <p id="ih-options-desc">Choose which cookies to allow. You can change your choices at any time on our <a href="/privacy.php">Privacy policy</a> page.</p>
      <label><span><strong>Essential cookies</strong><small>Keep you signed in, support checkout and remember your preferences. Always active.</small></span>
        <input type="checkbox" role="switch" checked disabled aria-label="Essential cookies"></label>
      <label><span><strong>Analytics cookies</strong><small>Help us understand how visitors use IMEIHub with Google Analytics.</small></span>
        <input type="checkbox" role="switch" id="ih-stats" aria-label="Analytics cookies"></label>
      <label><span><strong>Marketing cookies</strong><small>Help Google Ads measure conversions and show more relevant ads.</small></span>
        <input type="checkbox" role="switch" id="ih-ads" aria-label="Marketing cookies"></label>
      <div class="ih-buttons">
        <button type="button" id="ih-reject">Reject all</button>
        <button type="button" id="ih-save">Save choices</button>
        <button type="button" id="ih-all">Accept all</button>
      </div>
    </dialog>`;

  const find = s => banner.querySelector(s);
  const dialog = find('#ih-options');
  const allow = find('.ih-cookie-accept');
  const manage = find('.ih-cookie-manage');
  const status = find('[role=status]');
  const stats = find('#ih-stats'), ads = find('#ih-ads');
  const show = () => { if (!banner.isConnected) document.body.append(banner); };
  function preferences() {
    if (busy) return;
    show();
    stats.checked = active();
    ads.checked = marketing();
    dialog.showModal();
  }
  function commit(a,m) {
    if (dialog.open) dialog.close();
    if (!busy || (!a && !m)) saveChoice(a ? 'granted' : 'denied', m);
  }
  manage.onclick = preferences;
  allow.onclick = find('#ih-all').onclick = () => commit(true,true);
  find('#ih-save').onclick = () => commit(stats.checked,ads.checked);
  find('#ih-reject').onclick = find('.ih-cookie-close').onclick = find('.ih-exit').onclick = () => commit(false,false);
  dialog.oncancel = e => { e.preventDefault(); commit(false,false); };
  const controls = window.ihMarketing;
  const marketing = () => !!controls?.enabled();
  async function saveChoice(value, adsAllowed) {
    const version = ++revision;
    let refresh = false;
    busy = true; allow.disabled = manage.disabled = true;
    status.hidden = false; status.textContent = 'Saving…';
    try {
      if (!controls) throw new Error('Missing marketing controls');
      if (!adsAllowed) refresh = controls.set(false);
      if (value === 'denied') stop();
      const result = await request({choice: value, action: 'choice', ...(value === 'granted' ? {attribution: attribution()} : {})});
      if (version !== revision) return;
      if (result.choice !== value) throw new Error('Choice not saved');
      if (adsAllowed) controls.set(true);
      choice = result.choice; expires = result.expires_at;
      if (choice === 'granted') start(); else stop();
      banner.remove(); status.textContent = ''; status.hidden = true;
      try { localStorage.setItem('imeihub_analytics_notice', String(Date.now())); } catch {}
      if (refresh && location.pathname === '/privacy.php') location.reload();
    } catch {
      if (version !== revision) return;
      stop();
      try { controls?.set(false); } catch {}
      show(); status.hidden = false; status.textContent = 'Could not save your choices. Please try again.';
    } finally {
      if (version === revision) busy = allow.disabled = manage.disabled = false;
    }
  }
"""
MARKETING = r"""(() => {
  'use strict';
  if (window.ihMarketing) return;
  const aw = 'AW-18364295086';
  const key = '__Host-ih_marketing=';
  const read = () => document.cookie.split('; ').find(c => c.startsWith(key))?.slice(key.length);
  const enabled = () => read() === 'yes';
  let loaded = false;
  const tag = () => {
    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    return window.gtag;
  };
  const permissions = value => ({ad_storage:value, ad_user_data:value, ad_personalization:value});
  tag()('consent','default', {...permissions('denied'), analytics_storage:'denied'});
  function apply() {
    const ok = enabled();
    window['ga-disable-' + aw] = !ok;
    tag()('consent','update',permissions(ok ? 'granted' : 'denied'));
    if (!ok) {
      for (const entry of document.cookie.split('; ')) {
        const name = entry.split('=')[0];
        if (/^(?:_gcl_[a-zA-Z0-9_]+|__gads|__gpi|__eoi)$/.test(name)) {
          for (const suffix of ['', '; Domain=imeihub.net']) document.cookie = name + '=; Secure; Path=/; Max-Age=0' + suffix;
        }
      }
      return;
    }
    if (loaded) return;
    loaded = true;
    if (!document.querySelector('script[src^="https://www.googletagmanager.com/gtag/js"]')) {
      const js = document.createElement('script');
      js.async = true; js.referrerPolicy = 'no-referrer';
      js.src = 'https://www.googletagmanager.com/gtag/js?id=' + aw;
      document.head.append(js); tag()('js',new Date());
    }
    tag()('config',aw);
    const publisher = () => {
      if (!enabled() || !document.querySelector('meta[name="ih-adsense"]')) return;
      const js = document.createElement('script');
      js.async = true; js.crossOrigin = 'anonymous';
      js.src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-8804051531515219';
      document.head.append(js);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',publisher,{once:true});
    else publisher();
  }
  window.ihMarketing = {enabled, known: () => ['yes','no'].includes(read()), set(ok) {
    const value = ok ? 'yes' : 'no';
    document.cookie = key + value + '; Max-Age=2592000; Secure; Path=/; SameSite=Lax';
    if (read() !== value) throw new Error('Preference unavailable');
    const refresh = loaded && !ok;
    apply();
    return refresh;
  }};
  window.addEventListener('storage', e => {
    if (e.key === 'imeihub_analytics_notice') apply();
  });
  window.addEventListener('pageshow',e => { if(e.persisted) apply(); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) apply(); });
  apply();
})();"""
def require(ok, msg):
    if not ok:
        raise RuntimeError(msg)

def digest(data):
    return hashlib.sha256(data).hexdigest()

def build(original):
    for name, sha in PINS.items():
        require(not sha or digest(original[name]) == sha, 'Unexpected VM asset: '+name)
    def once(src, old, replacement):
        require(src.count(old)==1, 'Unexpected VM markup: '+str(old[:58]))
        return src.replace(old, replacement)

    ga = original['assets/analytics.js'].decode()
    i = ga.index("  const banner = document.createElement('aside');")
    j = ga.index("  const verify = async", i)
    ga = ga[:i] + BANNER + ga[j:]
    ga = once(ga, "preferences() { show(); }", "preferences() { preferences(); }")
    ga = once(ga, "if (current.choice === null) show();", "if (current.choice === null || !controls?.known()) show(); else if (!dialog.open) banner.remove();")
    ga = once(ga, "expires = result.expires_at; start();", "expires = result.expires_at; start(); if (!controls?.known()) show(); else if (!dialog.open) banner.remove();")
    ga = once(ga, "const verify = async () => {", "const verify = async () => {\n    if (busy) return;")
    ga = once(ga, "if (!active()) return;\n    window['ga-disable-'", "if (!active()) return;\n    window.gtag?.('consent','update',{analytics_storage:'granted'});\n    window['ga-disable-'")
    ga = once(ga, "// Do not issue global consent commands: the pre-existing Ads tag is untouched.", "window.gtag?.('consent','update',{analytics_storage:'denied'});")
    ga = ga.encode()
    loader = original['assets/js/main.js']
    prefix = b'/assets/analytics.js?v='
    loader = once(loader, prefix + PINS['assets/analytics.js'][:16].encode(), prefix + digest(ga)[:16].encode())
    events = once(original['assets/js/google-ads-events.js'], b'if (!destination ||', b'if (!window.ihMarketing?.enabled() || !destination ||')

    layout = original['includes/layout.php'].decode()
    aw = r'<script\s+async\s+src="https://www\.googletagmanager\.com/gtag/js\?id=AW-18364295086"></script>\s*<script>\s*window\.dataLayer\s*=\s*window\.dataLayer\s*\|\|\s*\[\];\s*function gtag\(\)\s*\{\s*dataLayer\.push\(arguments\);?\s*\}\s*gtag\("js",\s*new Date\(\)\);\s*gtag\("config",\s*"AW-18364295086"\);\s*</script>'
    matches = re.findall(aw,layout)
    require(len(matches)==1, 'STOP: expected one literal Google Ads block in includes/layout.php. No files changed.')
    require(layout[:layout.index(matches[0])].rfind('?>') > layout[:layout.index(matches[0])].rfind('<?'), 'Ads block is not literal HTML')
    layout = once(layout,matches[0],'<script>\n'+MARKETING+'\n</script>')
    publisher = '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-8804051531515219" crossorigin="anonymous"></script>'
    layout = once(layout, publisher, '<meta name="ih-adsense" content="optional">')
    policy = original['privacy.php'].decode()
    policy = once(policy, 'Existing advertising tags are separate from this optional GA4 choice.', 'Advertising is a separate choice in Manage cookies.')
    policy = policy.replace('unless you explicitly select Accept,','unless you opt in,').replace('only after you select Accept.', 'only after you allow analytics.').replace('cookies after Accept.', 'cookies after you allow analytics.')
    policy = once(policy, 'Existing advertising tags are not changed by this GA4 update.', 'Google Ads and AdSense are enabled only with marketing consent. A first-party preference cookie remembers that choice for up to 30 days.')
    policy = once(policy,'Select Analytics privacy below to reopen your choice, then select × to close without accepting or withdraw consent.', 'Select Manage cookies below to change your choices. Select Reject all or × to withdraw both optional permissions.')
    policy = once(policy, '>Analytics privacy</button>', '>Manage cookies</button>')
    return {'includes/layout.php':layout.encode(),'privacy.php':policy.encode(),'assets/js/google-ads-events.js':events,
            'assets/analytics.js':ga,'assets/js/main.js':loader}

def swap(p, old, new):
    fd, tmp = tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,'wb') as f:
            f.write(new)
            f.flush()
            os.fsync(fd)
        st = p.stat()
        os.chown(tmp, st.st_uid, st.st_gid)
        os.chmod(tmp, st.st_mode & 0o777)
        require(p.read_bytes()==old and Path(tmp).read_bytes()==new,'Concurrent edit or write error')
        os.replace(tmp,p)
    finally:
        Path(tmp).unlink(missing_ok=True)

def run():
    parser = argparse.ArgumentParser()
    parser.add_argument('action', choices=['plan','install','rollback'])
    parser.add_argument('--backup',type=Path)
    args = parser.parse_args()
    for name in PINS:
        p = ROOT/name
        require(p.resolve()==p and p.is_file() and p.stat().st_nlink==1, str(p))
    backup = args.backup
    undo = args.action=='rollback'
    if undo:
        require(backup and backup.resolve()==backup and backup.parent==Path('/var/backups') and backup.name.startswith('imeihub-cookie-ui-'),'Invalid backup')
    original = {n:((backup if undo else ROOT)/n).read_bytes() for n in PINS}
    new = build(original)
    if undo:
        original,new = new,original
    for n in PINS:
        require((ROOT/n).read_bytes()==original[n], 'File changed: '+n)
        print(n, digest(new[n]))
        if n.endswith('.php'):
            subprocess.run(['docker','exec','-i','-u','www-data','imeihub-app-1','php','-n','-l'], input=new[n], check=True)
    if args.action=='plan':
        return
    if not undo:
        backup = Path(tempfile.mkdtemp(dir='/var/backups',prefix='imeihub-cookie-ui-'))
        (backup/'assets/js').mkdir(parents=True)
        (backup/'includes').mkdir()
        for n in PINS:
            shutil.copy2(ROOT/n,backup/n)
            require((backup/n).read_bytes()==original[n], 'Backup mismatch')
        print('Backup:',backup,flush=True)
    done = []
    try:
        for n in (reversed(PINS) if undo else PINS):
            swap(ROOT/n,original[n],new[n])
            done.append(n)
            require((ROOT/n).read_bytes()==new[n], 'Verification failed')
    except BaseException:
        for n in reversed(done):
            swap(ROOT/n,new[n],original[n])
        raise
    print('Verified',args.action)

if __name__=='__main__':
    run()
