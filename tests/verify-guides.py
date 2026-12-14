"""Offline release check. No real requests or payment credentials."""
import json
import re
import runpy
import subprocess
import sys
from pathlib import Path
from urllib.parse import quote, urlsplit, parse_qs

root = Path(__file__).resolve().parents[1]
gate = runpy.run_path(str(root / 'scripts/indexnow-guides.py'))
base = gate['BASE']
key = gate['KEY']
fixtures = Path(sys.argv[1]) if len(sys.argv) == 2 else None


def php(*args):
    return subprocess.check_output(['php', *args], cwd=root, text=True)


def read(url):
    assert url.startswith(base + '/')
    path = url[len(base):]
    if path.startswith('/assets/') or path == '/' + key + '.txt':
        return (root / path[1:].split('?')[0]).read_text()
    if fixtures:
        return (fixtures / 'rendered' / quote(path,safe='')).read_text()
    article = path.startswith('/article/')
    slug = path.split('/')[-1] if article else parse_qs(urlsplit(url).query).get('slug',[''])[0]
    template = 'article.php' if article else urlsplit(url).path[1:] or 'index.php'
    assert template in ('article.php','brand.php','service.php','index.php','sitemap.php')
    return php('-r', """
        $_SERVER['HTTP_HOST']='imeihub.net';
        $_SERVER['REQUEST_URI']=$argv[1];
        if ($argv[2]!=='') $_GET['slug']=$argv[2];
        require $argv[3];
    """, path, slug, template)


def check(url):
    text = read(url)
    if 'id="imei-form"' in text:
        assert text.count('id="imei-form"') == text.count('id="imei"') == 1, url
        assert 'rss+xml' in text, url
        graphs = re.findall(r'<script type="application/ld\+json">(.*?)</script>',text,re.S)
        assert graphs, url
        for graph in graphs:
            json.loads(graph)
    elif url != base + '/sitemap.php' and not url.endswith('.txt') and '/assets/' not in url:
        raise AssertionError(url)
    return text


paths = json.loads((fixtures / 'manifest').read_text() if fixtures else php('tests/check-guides.php'))
print('Verified',len(gate['verify'](paths,check)),'pages')
for bad in ['/guest-checkout.php','/service.php?slug=blacklist&imei=1','//example.org']:
    try:
        gate['verify']([bad],read)
    except ValueError:
        continue
    raise AssertionError(bad)
