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
    with tempfile.NamedTemporaryFile(dir=p.parent,prefix='.stage-',suffix=p.suffix,delete=False) as f:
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
def check_wallet():
    status=docker('php','-r',"""$r=get_headers('http://127.0.0.1/topup.php',false,stream_context_create(['http'=>['header'=>"Host: imeihub.net\\r\\nX-Forwarded-Proto: https\\r\\n",'timeout'=>8,'follow_location'=>0]])); if(!$r || !preg_match('/ 30[2378] /',$r[0]) || !preg_grep('~^Location: (?:https://imeihub[.]net)?/login[.]php~i',$r))exit(1); echo 'OK';""")
    require(status==b'OK','Login redirect failed')
    print('Wallet login redirect verified')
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
        check_wallet()
        print('INSTALLED',REV,'Check the signed-in wallet separately.')
    except BaseException:
        for p in reversed(done):
            if get(p)==new[p]:put(p,prior[p],modes[p])
        graceful()
        print('Rollback attempted: verify against',backup)
        raise
# Adapt presentation only: the VM owns the entire payment implementation.
VM_SHA='45d6b144ddfac77e5b88167bfc149a6b3963891e214fd76d82f436e1b0ec73e7'
EXTRA_CSS='/* Keep native category disclosures, allowance, pending orders and checkout controls. */\n.topup-shell .container.container--narrow { width: 100%; max-width: 1060px; }\n.topup-shell .container > .dashboard-subtitle {\n    background: url("WALLET_ICON") no-repeat right 4% center / auto 105%,\n                linear-gradient(112deg,#161b50,#3930a0 63%,#4e55d9);\n    color: #e0e7ff;\n    border-radius: 22px;\n    font-size: 1rem;\n    padding: 25px min(40%,180px) 25px 28px;\n    overflow-wrap: anywhere;\n    margin: 0 0 20px;\n}\n.topup-shell .dashboard-subtitle strong { display:block; font-size:2rem; line-height:1.25; color:white; letter-spacing:-.03em; }\n.topup-shell .container .topup-allowance {\n    background: #edf1ff; color:#302c80; border:1px solid #cdd7ff;\n    padding:14px 18px; border-radius:14px; margin:0 0 20px;\n}\n.topup-shell .topup-allowance p { margin:4px 0 0; color:#45516c; }\n.topup-shell .alert { overflow-wrap:anywhere; }\n.topup-shell .topup-form { align-items:start; }\n.topup-shell #topup-form > fieldset {\n    background:white; border-radius:22px; padding:var(--pad);\n    box-shadow:0 14px 38px -20px #263a7633, 0 0 0 1px #dfe5f4;\n    min-width:0; margin:0;\n}\n.topup-shell #topup-form legend { float:left; width:100%; }\n.topup-shell #topup-form legend + * { clear:both; }\n.topup-shell #topup-form legend::before {\n    content:"1"; display:inline-grid; place-items:center; width:27px; height:27px;\n    background:#e9ebff; color:#4338ca; border-radius:50%; margin-right:10px; font-size:.88rem;\n}\n.topup-shell #topup-form fieldset:nth-of-type(2) legend::before {content:"2";}\n.topup-shell .topup-custom input[type=number] { background:white; border:1px solid #98a5bf; width:100%; min-width:0; border-radius:11px; }\n.topup-shell .topup-custom input:focus { border-color:#4338ca; box-shadow:0 0 0 3px #e0e7ff; }\n.topup-shell .pm-list { clear:both; grid-template-columns:minmax(0,1fr); }\n.topup-shell .pm-list .payment-category { border:1px solid #dce3f3; border-radius:14px; background:white; padding:0; margin:0; }\n.topup-shell .payment-category > summary {\n    cursor:pointer; padding:14px; color:#252655; font-weight:600;\n    background:#f5f7ff; border-radius:14px; min-height:48px; overflow-wrap:anywhere;\n}\n.topup-shell .payment-category[open] > summary { color:#3730a3; background:#eef0ff; border-radius:14px 14px 0 0; }\n.topup-shell .payment-category > summary small { color:#505b76; margin-left:6px; font-weight:500; }\n.topup-shell .payment-category > summary:focus-visible { outline:3px solid #5146d9; outline-offset:2px; }\n.topup-shell .payment-category .pm-card { border:none; margin:0; border-radius:12px; padding:14px; }\n.topup-shell .payment-category .pm-card + .pm-card { border-top:1px solid #dfe5f4; }\n.topup-shell .pm-card .pm-btn:disabled { cursor:not-allowed; }\n.topup-shell .pm-card .pm-btn:disabled:not(.loading) { background:#e6ebf3; color:#46516b; opacity:1; }\n.topup-shell .pm-unavailable { font-size:.85rem; color:#934414; overflow-wrap:anywhere; }\n.topup-shell .topup-storage-note { clear:both; overflow-wrap:anywhere; }\n@media (max-width:880px) {\n    .topup-shell .container.container--narrow { max-width:620px; }\n}\n@media (max-width:560px) {\n    .topup-shell .container > .dashboard-subtitle { padding:20px 39% 20px 18px; background-size:37% auto,cover; }\n    .topup-shell .payment-category .pm-card { flex-wrap:wrap; padding:12px; }\n    .topup-shell .payment-category .pm-btn { flex-basis:100%; }\n    .topup-shell .pm-card-meta > span {white-space:normal;}\n}\n'
def wallet(new,prior):
    from urllib.parse import quote
    src=prior['topup.php']
    require(src is not None,'Missing VM wallet')
    art=re.search(r'<svg viewBox="0 0 160 120".*?</svg>',new['topup.php'].decode(),re.S)
    require(art,'Missing wallet art')
    svg=art.group().replace('<svg ','<svg xmlns="http://www.w3.org/2000/svg" ',1)
    css=re.sub(r'\.wallet(?![\w-])','.topup-shell',new['assets/css/topup.css'].decode())
    css+='\n'+EXTRA_CSS.replace('WALLET_ICON','data:image/svg+xml,'+quote(svg,safe=''))
    css=css.encode()
    link=('<link rel="stylesheet" href="/assets/css/topup.css?v='+sha(css)[:16]+'">\n').encode()
    orig=src.replace(link,b'',1)
    require(sha(orig)==VM_SHA,'STOP: wallet differs from reviewed VM version: '+sha(src))
    # Insert a stylesheet in the body immediately before the existing section.
    hits=list(re.finditer(rb"""<section\s+class\s*=\s*['"]topup-shell['"]""",orig))
    require(len(hits)==1,'STOP: unexpected wallet section')
    i=hits[0].start()
    updated=orig[:i]+link+orig[i:]
    require(updated.replace(link,b'',1)==orig and src in (orig,updated),'Wallet integrity failure')
    new['topup.php']=updated
    new['assets/css/topup.css']=css
    print('Verified original wallet, PHP and JS retained:',sha(orig))
    print('Wallet stylesheet:',sha(css)[:16])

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
        wallet(new,prior)
        blocked=[]
        for p in FILES:
            if prior[p]==new[p]:continue
            if p=='topup.php':continue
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
