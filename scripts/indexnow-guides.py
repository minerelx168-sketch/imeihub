"""Run after the frontend release. Only submit the approved, verified public pages."""
import argparse
import json
import re
import subprocess
import urllib.request
import xml.etree.ElementTree as ET
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
BASE = "https://imeihub.net"
KEY = "6c151f714879aa47cb800be971c20be1"  # publicly hosted IndexNow verification file


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Page(HTMLParser):
    def __init__(self):
        super().__init__()
        self.canonical = []
        self.script = False
        self.blocked = False

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "link" and a.get("rel") == "canonical":
            self.canonical.append(a.get("href"))
        if tag == "script" and a.get("src") == "/assets/js/check-guides.js?v=1":
            self.script = True
        if tag == "meta" and a.get("name") in ("robots", "bingbot"):
            self.blocked |= "noindex" in a.get("content", "").lower()


def fetch(url):
    with urllib.request.build_opener(NoRedirect).open(url, timeout=20) as response:
        if response.status != 200 or "noindex" in response.headers.get("X-Robots-Tag", "").lower():
            raise ValueError(url)
        return response.read().decode()


def verify(paths, read=fetch):
    urls = []
    for path in paths:
        if not re.fullmatch(r"/(?:(?:brand|service)\.php\?slug=[a-z0-9-]+|article/[a-z0-9-]+)?", path):
            raise ValueError(path)
        urls.append(BASE + path)
    if not urls or len(urls) > 10000 or len(set(urls)) != len(urls):
        raise ValueError("Invalid batch")
    if read(BASE + "/" + KEY + ".txt").strip() != KEY:
        raise ValueError("Key mismatch")
    locations = {e.text for e in ET.fromstring(read(BASE + "/sitemap.php")).findall(".//{*}loc")}
    if not locations.issuperset(urls):
        raise ValueError("Missing sitemap URLs: " + str(set(urls) - locations))
    for asset in ["js/check-guides.js", "css/check-guides.css"]:
        if read(BASE + "/assets/" + asset + "?v=1") != (ROOT / "assets" / asset).read_text():
            raise ValueError("Asset mismatch: " + asset)
    for url in urls:
        page = Page()
        page.feed(read(url))
        if page.blocked or page.canonical != [url] or not page.script:
            raise ValueError("Page not ready: " + url)
    return urls


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--submit", action="store_true")
    args = parser.parse_args()
    paths = json.loads(subprocess.check_output(["php", "tests/check-guides.php"], cwd=ROOT))
    urls = verify(paths)
    print("Verified", len(urls), "pages")
    if args.submit:
        data = dict(host="imeihub.net", key=KEY, keyLocation=f"{BASE}/{KEY}.txt", urlList=urls)
        request = urllib.request.Request("https://api.indexnow.org/indexnow", json.dumps(data).encode(),
                                         {"Content-Type": "application/json"})
        with urllib.request.build_opener(NoRedirect).open(request, timeout=30) as response:
            if response.status not in (200, 202):
                raise RuntimeError(response.status)
            print("IndexNow response", response.status)
