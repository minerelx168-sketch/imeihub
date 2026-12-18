"""Build the optional GA4 delta against the two reviewed public assets only."""
import argparse, hashlib, os, shutil, tempfile
from pathlib import Path

ROOT = Path('/opt/imeihub/assets')
HERE = Path(__file__).resolve().parent
PINS = {'analytics.js':'97c6dbd942cb4917d398234a8b74decd9eab6c7286d2ff34eb7130e6036c4f5b',
        'js/main.js':'aca8ed1056406fed12d0dae5cd4ac85dd0af746bee632ce6278c8376d57b36ef'}

def require(ok, msg):
    if not ok:
        raise RuntimeError(msg)

def digest(data):
    return hashlib.sha256(data).hexdigest()

def build(original):
    for name, sha in PINS.items():
        require(digest(original[name]) == sha, 'Unexpected VM asset: '+name)
    src = original['analytics.js'].decode()
    def change(old, new):
        nonlocal src
        require(src.count(old)==1, old)
        src = src.replace(old,new)
    change('const publicPath = p =>', '''const article = /^\\/article\\/[a-z][a-z0-9-]{1,120}$/.test(location.pathname) &&
    !/\\d{6}/.test(location.pathname) && !!document.querySelector('.article-body') &&
    document.querySelector('link[rel="canonical"]')?.href === location.origin + location.pathname;
  const publicPath = p => article || p === '/brand.php' ||''')
    change('if (publicText(slug)', 'if (publicSlugs.has(slug) && publicText(slug)')
    change('landing_path: sourceURL.pathname', "landing_path: article ? '/article.php' : route === '/brand.php' ? '/brands.php' : sourceURL.pathname")
    change('  const stop = () => {', (HERE/'events.js').read_text()+'\n  const stop = () => {\n    resetJourney();')
    change("window.gtag('event', 'page_view', base());", """window.gtag('event', 'page_view', {...base(), page_kind:page});
    try { observeJourney(); } catch { /* keep the existing checkout integration available */ }""")
    change('We use optional analytics cookies to improve your experience.', 'Allow optional analytics cookies to measure reading, navigation, service searches and check outcomes? We exclude your input and report details.')
    change("  const lifetime =", "  if (window.ihAnalytics) return;\n  const lifetime =")
    ga = src.encode()
    # Some public routes omit the deferred tag. Do not load on private routes.
    loader = '''
;(() => {
  if (location.protocol !== 'https:' || !['imeihub.net','www.imeihub.net'].includes(location.hostname)) return;
  if (window.ihAnalytics || document.querySelector('script[data-measurement-id]')) return;
  if (!(location.pathname.startsWith('/article/') && document.querySelector('.article-body')) &&
      !(location.pathname === '/brand.php' && document.querySelector('h1'))) return;
  const script = document.createElement('script');
  script.dataset.measurementId = 'G-FLX8X5L00G';
  script.src = '/assets/analytics.js?v=VERSION';
  script.referrerPolicy = 'no-referrer';
  document.head.append(script);
})();
'''
    return {'analytics.js':ga, 'js/main.js':original['js/main.js']+loader.replace('VERSION',digest(ga)[:16]).encode()}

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
        require(backup and backup.resolve()==backup and backup.parent==Path('/var/backups') and backup.name.startswith('imeihub-ga4-'),'Invalid backup')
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
        backup = Path(tempfile.mkdtemp(dir='/var/backups',prefix='imeihub-ga4-'))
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
