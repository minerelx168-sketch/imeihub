"""Public read-only verification; Python 3.10+ and lxml. No orders or real IMEIs."""
import json,sys,re
from pathlib import Path
from urllib.request import build_opener, HTTPRedirectHandler,Request
from lxml import html,etree
class Direct(HTTPRedirectHandler):
 def redirect_request(self,*args,**kw):return None
opener=build_opener(Direct)
site='https://imeihub.net'
manifest=json.loads(Path(__file__).with_name('pages.json').read_text())
mode = sys.argv[1] if len(sys.argv) == 3 else None
if len(sys.argv)>1 and mode not in ('--fixtures','--capture','--compare'):
 raise SystemExit('Usage: verify.py [--fixtures DIRECTORY | --capture FILE | --compare FILE]')
def read(p):
 if mode=='--fixtures':return (Path(sys.argv[2])/str(manifest['paths'].index(p))).read_bytes()
 with opener.open(Request(site+p,headers={'Cache-Control':'no-cache','User-Agent':'IMEIHub-Release-Check/153'}),timeout=20) as r:
  if r.status!=200 or r.geturl()!=site+p:raise ValueError('HTTP/redirect')
  return r.read(8000000)
def test(ok,msg):
 if not ok:raise ValueError(msg)
norm=lambda s:' '.join(s.split())
from functools import lru_cache
from concurrent.futures import ThreadPoolExecutor

@lru_cache(None)
def page(path):
 return html.fromstring(read(path).decode('utf-8'))

options = page('/').xpath('//select[@id="service-select"]//option[@value]')
menu = {o.get('value'):[o.get('data-cost'),norm(o.text_content())] for o in options}
shortcuts = {'APPLE_CARRIER_LITE','SAMSUNG_KNOX','MOTOROLA_INFO'}
test(len(menu)==len(options) and shortcuts.union(manifest['codes'].values()) <= menu.keys(), 'Missing/duplicate service code')
if mode in ('--capture','--compare'):
 paths = sorted(page('/services.php').xpath('//a[starts-with(@href,"/service.php?slug=")]/@href'))
 test(paths==sorted('/service.php?slug='+s for s in manifest['codes']), 'Unexpected service catalog; review before publishing')
 def service(path):
  doc = page(path)
  code = manifest['codes'][path.split('=')[1]]
  test(doc.xpath('//form[@id="imei-form"]/@data-code')==[code], 'Service mismatch: '+path)
  return [norm(doc.xpath('//h1')[0].text_content()), doc.xpath('//form[@id="imei-form"]/@data-paid'),
          doc.xpath('//a[starts-with(@href,"/guest-checkout.php")]/@href')]
 with ThreadPoolExecutor(4) as pool:
  observed = {'menu':menu, 'services':dict(zip(paths,pool.map(service,paths)))}
 file = Path(sys.argv[2])
 if mode=='--capture':
  file.write_text(json.dumps(observed,sort_keys=True))
  print('Saved public service labels, prices, codes and guest destinations')
  sys.exit(0)
 test(json.loads(file.read_text())==observed, 'Service menu, price, form or guest destination changed')
 print('Verified unchanged service menu, pricing and guest destinations')
urls=set(etree.fromstring(read('/sitemap.php'),parser=etree.XMLParser(resolve_entities=False,no_network=True)).xpath('//*[local-name()="loc"]/text()'))
for p,key in [('/assets/js/check-guides.js?v=2',b'APPLE_CARRIER_LITE'),('/assets/css/check-guides.css?v=1',b'.ih-guide')]:
 test(key in read(p),p+' missing or stale')
def verify(p):
 doc=page(p)
 test(site+p in urls and doc.xpath('//link[@rel="canonical"]/@href')==[site+p],'sitemap/canonical')
 test(len(doc.xpath('//h1'))==1,'H1')
 test(doc.xpath('//script[starts-with(@src,"/assets/js/check-guides.js")]') and doc.xpath('//link[starts-with(@href,"/assets/css/check-guides.css")]'),'assets')
 links=set(doc.xpath('//a[contains(@class,"ih-choice")]/@href'))
 for a in doc.xpath('//a[contains(@class,"ih-choice")]'):
  code = a.get('data-service-code')
  href = a.get('href','')
  if code in shortcuts:
   test(href=='/?check='+code+'#checker', 'Wrong selector destination')
  else:
   test(href.startswith('/service.php?slug=') and code in menu and manifest['codes'].get(href.split('=')[1])==code, 'Wrong service destination')
 if p=='/':
  test({'/?check=APPLE_CARRIER_LITE#checker','/service.php?slug=apple-icloud-status','/service.php?slug=blacklist'} <= links,'homepage shortcuts')
 elif p.startswith('/brand'):
  test(doc.xpath('//form[@id="imei-form" and @data-paid="0" and @data-code="IMEI_BASIC"]//input[@id="imei"]') and links,'free checker')
 else:
  slug=p.split('=')[1]
  graphs=[json.loads(s) for s in doc.xpath('//script[@type="application/ld+json"]/text()')]
  nodes=[node for g in graphs for node in g.get('@graph',[]) if node.get('@type')=='FAQPage']
  test(len(nodes)==1,'FAQPage count')
  pairs=[(norm(x['name']),norm(x['acceptedAnswer']['text'])) for x in nodes[0]['mainEntity']]
  visible=[(norm(d.xpath('summary')[0].text_content()),norm(d.xpath('p')[0].text_content())) for d in doc.xpath('//*[@id="faq"]//details')]
  test(len(pairs)>=2 and pairs==visible,'FAQ mismatch')
  test(pairs[0][0]==manifest['questions'][slug] and norm(doc.xpath('//p[@class="lede"]')[0].text_content())==' '.join(pairs[0]),'answer-first')
  test(doc.xpath('//form[@id="imei-form"]/@data-code')==[manifest['codes'][slug]] or 'Currently unavailable' in doc.text_content(),'service state')
failed=[]
for path in manifest['paths'][3:]:
 try:verify(path);print('PASS',path)
 except Exception as e:failed.append(path);print('FAIL',path,str(e)[:150])
count=len(manifest['paths'])-3
print('OFFLINE FIXTURES' if mode=='--fixtures' else 'PUBLIC WEB',count-len(failed),'of',count)
sys.exit(bool(failed))
