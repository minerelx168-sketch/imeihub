"""One-time reviewed IMEIHub wallet and directory UI deployment. Run with python3 -I."""
import os, sys, subprocess as sp, tempfile, hashlib, stat, shutil, fcntl, time, re
from pathlib import Path
from html.parser import HTMLParser
ROOT=Path('/opt/imeihub')
APP='imeihub-app-1'
REV='a9a0e9a25c83cead6910ce54ce334ee37b01b748'
OLD='e19a8c00a5b18107b41af2a65adeea7e942f76bd'
FILES=['assets/css/directory.css','assets/js/directory.js','assets/css/topup.css','services.php','brands.php','topup.php']
def require(ok,msg):
    if not ok: raise RuntimeError(msg)
def run(*args,data=None):
    return sp.run(args,input=data,stdout=sp.PIPE,check=True,timeout=60).stdout
def docker(*args,data=None):
    return run('docker','exec','-i','-u','www-data',APP,*args,data=data)
def get(path):
    p=ROOT/path
    require(p.resolve()==p and (not p.exists() or p.is_file()),'Unexpected path '+path)
    return p.read_bytes() if p.exists() else None
def sha(s):
    return hashlib.sha256(s).hexdigest() if s is not None else 'absent'
def put(path,data,mode):
    p=ROOT/path
    if data is None:
        p.unlink()
        return
    with tempfile.NamedTemporaryFile(dir=p.parent,prefix='.stage-',delete=False) as f:
        stage=Path(f.name)
        try:
            f.write(data); f.flush(); os.fsync(f.fileno())
            os.fchown(f.fileno(),mode[0],mode[1]); os.fchmod(f.fileno(),mode[2])
            os.replace(stage,p)
        finally:
            if stage.exists(): stage.unlink()
class Links(HTMLParser):
    def __init__(self,html,prefix):
        super().__init__(); self.links=[]; self.prefix=prefix; self.feed(html.decode())
    def handle_starttag(self,t,a):
        url=dict(a).get('href') or ''
        if t=='a' and url.startswith(self.prefix):self.links.append(url)
def probe():
    return {p:docker('php','-r',"""$s=file_get_contents('http://127.0.0.1/'.$argv[1],false,stream_context_create(['http'=>['header'=>"Host: imeihub.net\\r\\nX-Forwarded-Proto: https\\r\\n",'timeout'=>8,'follow_location'=>0]]));if(!$s||!str_contains($http_response_header[0],' 200 '))exit(1);echo $s;""",p) for p in ('services.php','brands.php')}
def graceful():
    run('docker','exec',APP,'apache2ctl','-k','graceful')
    time.sleep(2)
def apply(new,prior):
    before=probe()
    def links(p,h):return Links(h,'/'+p.split('.')[0][:-1]+'.php?slug=').links
    for p,h in before.items():require(links(p,h),'No baseline links: '+p)
    for p,b in new.items():
        if p.endswith('.php'):docker('php','-n','-l',data=b)
    run('docker','exec',APP,'apache2ctl','configtest')
    changed=[p for p in FILES if new[p]!=prior[p]]
    if not changed:
        print('Already installed');return
    backup=Path(tempfile.mkdtemp(prefix='imeihub-wallet-dir-',dir='/var/backups'))
    print('Backup:',backup,flush=True)
    modes={}
    for p in changed:
        modes[p]=(0,0,0o644)
        if prior[p] is not None:
            st=(ROOT/p).stat()
            modes[p]=(st.st_uid,st.st_gid,stat.S_IMODE(st.st_mode))
            f=backup/p;f.parent.mkdir(exist_ok=True,parents=True);shutil.copy2(ROOT/p,f)
            require(f.read_bytes()==prior[p],'File changed: '+p)
    done=[]
    try:
        for p in changed:
            require(get(p)==prior[p],'Changed since preflight: '+p)
            put(p,new[p],modes[p]);done.append(p)
            require(get(p)==new[p],'Write mismatch '+p)
            require(docker('php','-n','-r','echo hash_file("sha256",$argv[1]);','/var/www/html/'+p).decode()==sha(new[p]),'Container mismatch '+p)
        graceful()
        for p,h in probe().items():
            require(b'class="dir-hero"' in h and b'/assets/js/directory.js?' in h and links(p,h)==links(p,before[p]),'Directory verification failed: '+p)
            print(p,len(links(p,h)),'links verified')
        print('INSTALLED',REV,'Check the signed-in wallet separately.')
    except BaseException:
        for p in reversed(done):
            if get(p)==new[p]:put(p,prior[p],modes[p])
        graceful()
        print('Rollback attempted: verify against',backup)
        raise
def install():
    require(os.geteuid()==0,'Use sudo')
    os.environ.clear()
    os.environ.update(PATH='/usr/sbin:/usr/bin:/sbin:/bin',HOME='/root',GIT_TERMINAL_PROMPT='0',GIT_CONFIG_NOSYSTEM='1',GIT_CONFIG_GLOBAL='/dev/null',LANG='C.UTF-8')
    os.umask(0o077)
    lock=open('/run/lock/imeihub-frontend-wallet.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    require(run('docker','inspect','-f','{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}',APP).strip()==str(ROOT).encode(),'Unexpected app mount')
    require(b'extraHead' in get('includes/layout.php') and b'function icon(' in get('includes/icons.php'),'Layout differs')
    with tempfile.TemporaryDirectory() as work:
        def git(*args):return run('git','-C',work,*args)
        git('init','-q')
        git('fetch','-q','--no-tags','--no-recurse-submodules','--depth=3','https://github.com/minerelx168-sketch/imeihub.git','refs/heads/production')
        require(git('rev-parse','FETCH_HEAD').decode().strip()==REV,'Production moved. Recheck before installing.')
        new={p:git('show',REV+':'+p) for p in FILES}
        prior={p:get(p) for p in FILES}
        blocked=[]
        for p in FILES:
            if prior[p]==new[p]:continue
            base=git('show',OLD+':'+p) if p.endswith('.php') else None
            if prior[p]==base:continue
            print('VM difference:',p,sha(prior[p]))
            if base and prior[p]:
                import difflib
                for line in difflib.unified_diff(base.decode().splitlines(),prior[p].decode().splitlines(),n=0):
                    if line.startswith('@@'): print(line.strip())
            blocked.append(p)
        require(not blocked,'STOP: no files changed. Review VM differences first: '+', '.join(blocked))
        apply(new,prior)
if __name__=='__main__':install()
