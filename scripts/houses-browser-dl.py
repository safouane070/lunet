"""Download the photos whose CDN answers only a real browser (Fendi, Gucci) into var/campaign/houses/dl/, for scripts/houses-official.py.

Opens a visible Chrome window (headless is refused by those CDNs). Already downloaded files are skipped.
Run: python -I scripts/houses-browser-dl.py <project-dir>
"""
import importlib.util, os, re, sys
from playwright.sync_api import sync_playwright

root = sys.argv[1]
spec = importlib.util.spec_from_file_location('houses', os.path.join(root, 'scripts/houses-official.py'))
houses = importlib.util.module_from_spec(spec); spec.loader.exec_module(houses)
dl = os.path.join(root, 'var/campaign/houses/dl')
os.makedirs(dl, exist_ok=True)
jobs = []
for e in houses.entries(root):
    if e.get('browser_only'):
        stem = re.sub(r'[^a-z0-9]+', '-', (e['brand'] + '-' + e['model']).lower())
        jobs += [(u, os.path.join(dl, f'{stem}-{i}.bin')) for i, u in enumerate(e['photos']) if not os.path.exists(os.path.join(dl, f'{stem}-{i}.bin'))]
print(len(jobs), 'photos to fetch')
saved = 0
with sync_playwright() as p:
    browser = p.chromium.launch(channel='chrome', headless=False)
    page = browser.new_page()
    for url, dest in jobs:
        try:
            r = page.goto(url, timeout=25000)
            body = r.body() if r else b''
            if r and r.status == 200 and len(body) > 2000:
                open(dest, 'wb').write(body); saved += 1
        except Exception as error:
            print('failed', url[-70:], str(error)[:60])
    browser.close()
print(saved, 'saved')
