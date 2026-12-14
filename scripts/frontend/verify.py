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
if len(sys.argv)>1 and (len(sys.argv)!=3 or sys.argv[1]!='--fixtures'): raise SystemExit('Usage: python3 verify.py [--fixtures DIRECTORY]')
def read(p):
 if len(sys.argv)>1:return (Path(sys.argv[2])/str(manifest['paths'].index(p))).read_bytes()
 with opener.open(Request(site+p,headers={'Cache-Control':'no-cache','User-Agent':'IMEIHub-Release-Check/153'}),timeout=20) as r:
  if r.status!=200 or r.geturl()!=site+p:raise ValueError('HTTP/redirect')
  return r.read(8000000)
def test(ok,msg):
 if not ok:raise ValueError(msg)
norm=lambda s:' '.join(s.split())
urls=set(etree.fromstring(read('/sitemap.php'),parser=etree.XMLParser(resolve_entities=False,no_network=True)).xpath('//*[local-name()="loc"]/text()'))
for p,key in [('/assets/js/check-guides.js?v=1',b'imeihub.check-transfer.v1'),('/assets/css/check-guides.css?v=1',b'.ih-guide')]:
 test(key in read(p),p+' missing or stale')
def verify(p):
 doc=html.fromstring(read(p).decode('utf-8'))
 test(site+p in urls and doc.xpath('//link[@rel="canonical"]/@href')==[site+p],'sitemap/canonical')
 test(len(doc.xpath('//h1'))==1,'H1')
 test(doc.xpath('//script[starts-with(@src,"/assets/js/check-guides.js")]') and doc.xpath('//link[starts-with(@href,"/assets/css/check-guides.css")]'),'assets')
 links=set(doc.xpath('//a[contains(@class,"ih-choice")]/@href'))
 if p=='/':
  test(all('/service.php?slug='+slug in links for slug in ('apple-carrier-lite','apple-icloud-status','blacklist')),'homepage shortcuts')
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
print('OFFLINE FIXTURES' if len(sys.argv)>1 else 'PUBLIC WEB',27-len(failed),'of 27')
sys.exit(bool(failed))
