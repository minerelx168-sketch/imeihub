"""Offline browser contract. Pass a directory containing both original public assets."""
import sys,time,shutil
from pathlib import Path
from playwright.sync_api import sync_playwright
from install import build, PINS
assets=build({n:(Path(sys.argv[1])/n).read_bytes() for n in PINS})
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=shutil.which("chromium"))
    p=browser.new_page()
    errors=[]
    p.on("pageerror",lambda e:errors.append(str(e)))
    p.set_default_timeout(3000)
    def intercept(r):
        if '/api/analytics-consent.php' in r.request.url:
            choice=(r.request.post_data_json or {}).get('choice',consent)
            r.fulfill(json={'ok':True,'choice':choice,'expires_at':int(time.time())+3600})
        elif '/assets/analytics.js' in r.request.url:
            r.fulfill(body=assets['analytics.js'],content_type='application/javascript')
        elif r.request.resource_type=='document':
            r.fulfill(body=doc,content_type='text/html')
        else:
            r.abort()
    p.route('**/*',intercept)
    base="""<script>window.calls=[];window.gtag=(...a)=>calls.push(a)</script>
    <script defer data-measurement-id="G-FLX8X5L00G" src="/assets/analytics.js"></script>
    <form id="imei-form"><input id="imei" value="123456789012345"><select name="code"><option>IMEI_BASIC</option><option>APPLE_BASIC</option></select></form>
    <div id="result"></div><a href="/topup.php?order=secret" onclick="return false">Pay</a>"""
    names=lambda:p.evaluate("calls.filter(x=>x[0]==='event').map(x=>x[1])")
    consent='granted'
    doc=base
    p.goto('https://imeihub.net/?token=secret')
    assert not names() and not p.evaluate('!!window.ihAnalytics')
    consent=None
    p.goto('https://imeihub.net/?q=private')
    p.get_by_text('Accept',exact=True).wait_for()
    p.click('a')
    assert not names()
    p.click('button.btn')
    p.wait_for_function('calls.length>=2')
    p.select_option('select','APPLE_BASIC')
    p.focus('#imei')
    p.evaluate("""() => {
      const f=document.querySelector('form');
      f.onsubmit=e=>{e.preventDefault();result.className='result result--report';result.innerHTML='<b class="result-banner--warn">secret</b>'};
      f.requestSubmit();
    }""")
    p.evaluate("""() => {
      const f=document.querySelector('form');
      f.onsubmit=e=>{e.preventDefault();result.className='result result--progress';result.innerHTML='progress'};
      f.requestSubmit();
    }""")
    for klass in ['result-processing','result-processing','result-banner--success','result-banner--success']:
        p.evaluate("""k=>{result.className='result result--report';result.innerHTML='<span class="'+k+'">secret</span>'}""",klass)
    p.click('a')
    before=names()
    print(before)
    assert before==['page_view','checker_select','checker_focus','checker_submit','checker_invalid','checker_submit','lookup_start','lookup_pending','lookup_outcome','navigation_click']
    payload=p.evaluate('JSON.stringify(calls)')
    assert not any(x in payload for x in ['private','secret','123456789012345','purchase'])
    p.evaluate('ihAnalytics.preferences()')
    p.get_by_label('Close and decline analytics cookies').click()
    p.click('a')
    assert names()==before
    consent='granted'
    doc="""<link rel="canonical" href="https://imeihub.net/article/test-guide"><script>window.calls=[];window.gtag=(...a)=>calls.push(a)</script><section class="article-body" style="height:3000px"></section>"""
    p.goto('https://imeihub.net/article/test-guide')
    p.add_script_tag(content=assets['js/main.js'].decode())
    p.wait_for_function("calls.some(x=>x[1]==='page_view')")
    p.evaluate('scrollTo(0,3000)')
    p.wait_for_function("calls.filter(x=>x[1]==='article_depth').length===4")
    assert names().count('page_view')==1 and not errors,errors
    print(names())
    doc=base+'<div class="dir-search"><input></div><div class="dir-filters"><button data-filter="free">Free</button></div><div class="dir-card" hidden></div>'
    p.goto('https://imeihub.net/services.php')
    p.wait_for_function("calls.some(x=>x[1]==='page_view')")
    p.click('[data-filter]')
    p.fill('.dir-search input','private@example.com')
    p.wait_for_function("calls.some(x=>x[2]?.result_range==='none')")
    assert names()==['page_view','catalog_filter','catalog_search']
    assert 'private@example.com' not in p.evaluate('JSON.stringify(calls)')
    p.evaluate("""() => {
      const f=document.querySelector('form');
      f.onsubmit=e=>{e.preventDefault();result.className='result result--progress'};
      f.requestSubmit();
    }""")
    p.evaluate("""() => {const popup=document.createElement('div');popup.id='credit-popup';document.body.append(popup)}""")
    assert p.evaluate("calls.filter(x=>x[2]?.outcome==='low_credit').length") == 1
    assert not errors,errors
    print(names())
    browser.close()
