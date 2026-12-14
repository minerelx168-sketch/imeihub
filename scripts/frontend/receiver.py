#!/usr/bin/python3 -I
"""Install a reviewed copy outside the web root. Never execute scripts from the fetched tree."""
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess as sp
import sys
import tempfile

STATE = Path('/var/lib/imeihub-frontend')
BIN = Path('/opt/imeihub-frontend')
BASE = 'ff1361fbb281f513ee865a4a3dab9ea1736a954b'
REQUEST = '.github/frontend-request'
FILES = ('assets/css/check-guides.css', 'assets/js/check-guides.js',
         'data/check-questions.php', 'includes/check-guides.php',
         'brand.php', 'service.php', 'index.php')


def require(ok, reason):
    if not ok:
        raise SystemExit(reason)


def parse(raw):
    require(re.fullmatch(rb'(check|plan|deploy [0-9a-f]{64})\n', raw), 'Invalid request')
    return raw.decode().strip()


def lint(path):
    if path.suffix == '.css':
        css = path.read_text()
        require('.ih-guide' in css and css.count('{') == css.count('}'), 'Invalid guide CSS')
        return
    cmd = ['php', '-n', '-l'] if path.suffix == '.php' else ['node', '--check']
    sp.run(cmd + [str(path)], check=True, stdout=sp.DEVNULL, stderr=sp.DEVNULL, timeout=20)


def git(*args):
    return sp.check_output(['git', '--no-replace-objects', '--git-dir', str(STATE / 'git'),
                            *args], timeout=90)


def head(sha):
    git('fetch', '--no-tags', '--no-recurse-submodules', 'origin', 'refs/heads/production')
    require(git('rev-parse', 'FETCH_HEAD').decode().strip() == sha, 'Stale request')
    require(len(git('rev-list', '--parents', '-1', sha).split()) == 2, 'Single parent required')
    require(git('diff', '--name-only', '--no-renames', sha+'^', sha).splitlines()
            == [REQUEST.encode()], 'Request must be the only change')
    return parse(git('show', sha+':'+REQUEST))


def blob(rev, name):
    spec = rev + ':' + name
    require(git('ls-tree', rev, '--', name).startswith(b'100644 blob '), 'Invalid file: '+name)
    require(int(git('cat-file', '-s', spec)) <= 1048576, 'Oversize: '+name)
    return git('cat-file', 'blob', spec)


def snapshot(root):
    result = {}
    for name in FILES:
        path = root / name
        require(path.resolve() == path and path.parent.is_dir(), 'Unsafe path: '+name)
        if not path.exists():
            require(name in FILES[:4] and not path.is_symlink(), 'Missing: '+name)
            result[name] = None
        else:
            require(path.is_file() and path.stat().st_nlink == 1 and path.stat().st_size <= 1048576,
                    'Not an ordinary file: '+name)
            result[name] = path.read_bytes()
    return result


def trusted(root):
    for directory in {p for name in FILES for p in (root / name).parents}:
        st = directory.stat()
        require(st.st_uid == 0 and not st.st_mode & 0o022, 'Unsafe writable directory: '+str(directory))


def digest(files):
    return {k: hashlib.sha256(v).hexdigest() if v is not None else None for k, v in files.items()}


def presentation(rev, name):
    """Remove the reference PR's pricing and form changes before three-way merge."""
    data = blob(rev, name)
    if name != 'service.php' or rev == BASE:
        return data
    original = blob(BASE, name)
    def region(src, start, end):
        require(src.count(start) == 1 and src.count(end) == 1, 'Review service template anchors')
        left = src.index(start)
        return src[left:src.index(end, left)]
    # Both sides present identical upstream commerce sections to git merge-file.
    # This leaves the VM's own pricing, offer, form and guest checkout intact.
    for start, end in [(b'// Canonical fallback prices', b'// Extract returned fields'),
                       (b"'@type'         => 'Offer'", b"'@type'         => 'WebPage'")]:
        data = data.replace(region(data, start, end), region(original, start, end))
    end = b'    <section class="service-body">'
    incoming = region(data, b'            <?php if ($available): ?>', end)
    existing = region(original, b'            <form id="imei-form"', end)
    data = data.replace(incoming, existing)
    require(b'$available' not in data, 'Unexpected availability dependency')
    return data


def candidate(old, sha, live, dest):
    output = {}
    drift = False
    for name in FILES:
        target = presentation(sha, name)
        base = None if old == BASE and name in FILES[:4] else presentation(old, name)
        current = live[name]
        if current not in (target, base):
            require(current is not None and base is not None, 'File collision: '+name)
            with tempfile.TemporaryDirectory(dir=dest) as temp:
                inputs = [Path(temp) / k for k in ('live', 'base', 'new')]
                for path, data in zip(inputs, (current, base, target)):
                    path.write_bytes(data)
                merge = sp.run(['git', 'merge-file', '-p', *inputs], stdout=sp.PIPE, timeout=15)
                require(merge.returncode == 0, 'Merge conflict: '+name)
                target = merge.stdout
                if target != current:
                    print('Review local merge:', name)
                    drift = True
        path = dest / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(target)
        lint(path)
        output[name] = target
    return output, drift


def replace(root, files):
    # Stage beside each destination so os.replace never crosses filesystems.
    for name, data in files.items():
        dst = root / name
        if data is None:
            dst.unlink(missing_ok=True)
            continue
        if dst.exists() and dst.read_bytes() == data:
            continue
        fd, tmp = tempfile.mkstemp(dir=dst.parent, prefix='.frontend-', suffix=dst.suffix)
        try:
            with os.fdopen(fd, 'wb') as stream:
                stream.write(data)
                stream.flush()
                os.fsync(fd)
                os.fchmod(fd, 0o644)
            os.replace(tmp, dst)
        finally:
            Path(tmp).unlink(missing_ok=True)


def hook(action):
    sp.run([BIN / 'site', action], check=True, timeout=45, stdout=sp.DEVNULL)


def activate(root, sha, live, new):
    path = STATE / 'releases' / sha
    path.mkdir(parents=True)
    for name, data in live.items():
        if data is not None:
            f = path / name
            f.parent.mkdir(parents=True, exist_ok=True)
            f.write_bytes(data)
    (path / 'before.json').write_text(json.dumps(digest(live)))
    pending = STATE / 'pending'
    hook('preflight')
    verifier = ['/usr/bin/python3', '-I', BIN / 'verify.py']
    snapshot_path = path / 'catalog.json'
    sp.run([*verifier, '--capture', snapshot_path], check=True, timeout=120)
    require(snapshot(root) == live, 'Live files changed during preparation')
    require(head(sha).startswith('deploy '), 'Stale request')
    pending.write_text(sha)
    try:
        replace(root, new)
        hook('reload')
        hook('health')
        sp.run([*verifier, '--compare', snapshot_path], check=True, timeout=360)
        require(snapshot(root) == new, 'Unexpected live drift')
        pending.replace(STATE / 'last')
    except BaseException:
        print('Activation failed; restoring previous files.', flush=True)
        replace(root, {k: live[k] for k in reversed(FILES)})
        hook('reload')
        hook('health')
        pending.unlink()
        raise


def process(sha):
    require(not (STATE / 'pending').exists(), 'Interrupted release: inspect backups first')
    action = head(sha)
    require(action != 'check', 'No remote operation requested')
    root = Path((STATE / 'webroot').read_text().strip())
    require(root.is_absolute() and root.resolve(strict=True) == root and root != Path('/')
            and not STATE.is_relative_to(root) and not BIN.is_relative_to(root), 'Invalid site root')
    trusted(root)
    hook('preflight')
    live = snapshot(root)
    last = STATE / 'last'
    old = last.read_text() if last.exists() else BASE
    git('merge-base', '--is-ancestor', old, sha)
    with tempfile.TemporaryDirectory(dir=STATE) as tmp:
        new, drift = candidate(old, sha, live, Path(tmp))
        payload = [old, digest(live), digest(new)]
        token = hashlib.sha256(json.dumps(payload, sort_keys=True).encode()).hexdigest()
        print('Plan:', token, flush=True)
        if live == new:
            print('Already current; no writes.')
            return
        if action == 'plan':
            review = STATE / 'review' / token
            if not review.exists():
                shutil.copytree(tmp, review)
            print('Plan only. For a local merge the VM owner must approve this digest.')
            return
        require(action == 'deploy '+token, 'Plan changed; request a fresh plan')
        review = STATE / 'review' / token
        require(review.is_dir() and snapshot(review) == new, 'Missing or modified plan')
        if drift:
            require((review / 'approved').is_file(), 'Local merge requires VM review')
        require(head(sha) == action, 'Request changed')
        activate(root, sha, live, new)
        print('Activated:', sha)


if __name__ == '__main__':
    if sys.argv[1:] == ['--check']:
        parse(Path(REQUEST).read_bytes())
        for filename in FILES:
            file = Path(filename)
            require(file.resolve() == Path.cwd() / file, 'Symlink in release')
            lint(file)
        print('Validated seven frontend files; service catalog excluded')
    else:
        require(len(sys.argv) == 1, 'No arguments accepted')
        sha = sys.stdin.buffer.readline(42)
        require(re.fullmatch(rb'[0-9a-f]{40}\n', sha), 'Invalid request SHA')
        os.umask(0o077)
        os.chdir(STATE)
        with open('lock', 'a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
            process(sha.decode().strip())
