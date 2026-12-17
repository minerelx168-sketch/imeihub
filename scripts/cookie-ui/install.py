"""Refresh the optional cookie controls on IMEIHub's two reviewed live JS assets."""
import argparse, hashlib, os, shutil, tempfile
from pathlib import Path

ROOT = Path('/opt/imeihub/assets')
PINS = {'analytics.js': 'fc47e9834ee69bc6f869f6c7e31fff1ff6e990ce39aa05ea1a4df7922954ecc6',
        'js/main.js': '0067ad1bf12a6e4df1aac44b3dfc3534012575004813a1e3382d61ed0ba6c241'}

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
        padding: 10px; flex: 1 1 6em; min-width: 0; overflow-wrap: anywhere }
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
          grid-template-columns: 42px minmax(0, 1fr) 16rem 44px;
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
    </style>
    <div class="ih-cookie-head">
      <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
        <path d="M13 2.2A9.9 9.9 0 1 0 21.8 11a4.2 4.2 0 0 1-5-4.2A4.2 4.2 0 0 1 13 2.2Z"/>
        <path d="M7.5 10h.2m5.8 2h.2M10 16.5h.2M18 2.5h.1M21.5 6h.1" stroke-width="2.6"/>
      </svg>
      <strong id="ih-cookie-title">Analytics cookies</strong>
      <button type="button" class="ih-cookie-close" aria-label="Close and decline analytics cookies" title="Close without accepting">×</button>
    </div>
    <p id="ih-cookie-info">Allow optional cookies to measure visits, searches and check outcomes? We exclude your input and report details. <a href="/privacy.php">Privacy policy</a></p>
    <div class="ih-cookie-actions">
      <button type="button" class="ih-cookie-decline">Decline</button>
      <button type="button" class="ih-cookie-accept">Accept</button>
    </div>
    <p role="status" hidden></p>`;
  const allow = banner.querySelector('.ih-cookie-accept');
  const deny = banner.querySelector('.ih-cookie-decline');
  const status = banner.querySelector('[role=status]');
  banner.querySelector('.ih-cookie-close').addEventListener('click', () => deny.click());
"""

def require(ok, msg):
    if not ok:
        raise RuntimeError(msg)

def digest(data):
    return hashlib.sha256(data).hexdigest()

def build(original):
    for name, sha in PINS.items():
        require(digest(original[name]) == sha, 'Unexpected VM asset: '+name)
    src = original['analytics.js'].decode()
    before = "  const banner = document.createElement('aside');"
    after = "  const show = () =>"
    require(src.count(before) == src.count(after) == 1, 'Unknown consent script')
    start = src.index(before)
    end = src.index(after, start)
    analytics = (src[:start] + BANNER + src[end:]).encode()
    # The article and brand fallback embeds the digest instead of using filemtime.
    loader = original['js/main.js']
    prefix = b'/assets/analytics.js?v='
    key = prefix + PINS['analytics.js'][:16].encode()
    require(loader.count(key) == 1, 'Unknown analytics loader')
    return {'analytics.js': analytics,
            'js/main.js': loader.replace(key, prefix + digest(analytics)[:16].encode())}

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
    if args.action=='plan':
        return
    if not undo:
        backup = Path(tempfile.mkdtemp(dir='/var/backups',prefix='imeihub-cookie-ui-'))
        (backup/'js').mkdir()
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
