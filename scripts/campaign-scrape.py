"""Collect official eyewear campaign / on-model photos from the houses' own sites with Scrapling.

  python -I scripts/campaign-scrape.py review   # small review copies -> var/campaign/review/<house>/NN.jpg + index.json
  python -I scripts/campaign-scrape.py fetch     # full-size copies of the picks in data/campaign-picks.json -> var/campaign/raw/
  python -I scripts/campaign-scrape.py --selftest

Downloads are untrusted data: they only ever land under var/campaign/ and are opened with PIL, never executed.
"""
import io, json, os, re, sys
from urllib.parse import urljoin

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'var', 'campaign')
PAGES = {
    'cartier': ['https://www.cartier.com/en-nl/bags-and-accessories/sunglasses',
                'https://www.cartier.com/en-nl/bags-and-accessories/sunglasses/santos-de-cartier',
                'https://www.cartier.com/en-nl/bags-and-accessories/sunglasses/panthere-de-cartier',
                'https://www.cartier.com/en-nl/bags-and-accessories/sunglasses/premiere-de-cartier',
                'https://www.cartier.com/en-nl/bags-and-accessories/sunglasses/signature-c-de-cartier',
                'https://www.cartier.com/en-nl/collections/set-for-you-eyewear'],
    'miumiu': ['https://www.miumiu.com/nl/en/eyewear/c/11192EU'],
    'prada': ['https://www.prada.com/nl/en/womens/accessories/sunglasses/c/10086EU',
              'https://www.prada.com/nl/en/mens/accessories/sunglasses/c/10163EU'],
    'bottega': ['https://www.bottegaveneta.com/en-nl/women-collection-nl/women-eyewear/sunglasses'],
}
URL_RE = re.compile(r'(?:https://[^"\'\s,()]+|/(?:content/)?dam/[^"\'\s,()]+)\.(?:jpe?g)', re.I)
MAX_PER_HOUSE = 48
MAX_BYTES = 8 * 1024 * 1024


def candidates(house, urls):
    """Map raw image URLs on a page to {key: (review_url, full_url)}, keeping only eyewear campaign / on-model shots."""
    out = {}
    for u in urls:
        low = u.lower()
        if house == 'cartier':
            if '_megamenu' in low or 'logo' in low or not any(w in low for w in ('eyewear', 'sunglass', 'insert', 'santos', 'panthere', 'premiere', 'lunette')):
                continue
            stem = re.sub(r'\.transform\..*$', '', u)
            out.setdefault(stem, (stem + '.transform.car2image.jpeg' if '.transform.' in u else stem, stem + '.transform.car2imagehd.jpeg' if '.transform.' in u else stem))
        elif house in ('miumiu', 'prada'):
            base = u.split('/_jcr_content/')[0]
            if base.endswith('_MDL.jpg') or ('card' in base.lower() and ('eyewear' in base.lower() or 'accessories' in base.lower())):
                tag = 'hE7E3DA' if house == 'miumiu' else 'hebebed'
                prod = '/pradabkg_products/' in base or '/miumiubkg_products/' in base
                small = f'{base}/_jcr_content/renditions/cq5dam.web.{tag}.800.800.jpg' if prod else base
                big = f'{base}/_jcr_content/renditions/cq5dam.web.{tag}.2400.2400.jpg' if prod else base
                out.setdefault(base, (small, big))
        elif house == 'bottega':
            m = re.search(r'/asset/([0-9a-f-]{36})/(?:Original-Ecom/)?(?:Large|Medium|Small|Thumbnail|Small_thumbnail)-?/?(.+\.jpg)', u)
            if m and re.match(r'\d{6}V', m.group(2).split('-')[-1]):
                key = m.group(1)
                small = re.sub(r'/(Large|Small_thumbnail|Thumbnail|Small)([/-])', r'/Medium\2', u.split('?')[0])
                big = re.sub(r'/(Medium|Small_thumbnail|Thumbnail|Small)([/-])', r'/Large\2', u.split('?')[0])
                out.setdefault(key, (small, big))
    return out


def get(url):
    from scrapling.fetchers import Fetcher
    return Fetcher.get(url, impersonate='chrome', timeout=30, stealthy_headers=True)


def save_image(url, path, max_side=None):
    """Download one image, check it is a real image, re-encode as JPEG (drops anything else in the file)."""
    from PIL import Image
    r = get(url)
    if r.status != 200 or len(r.body) > MAX_BYTES:
        return None
    im = Image.open(io.BytesIO(r.body)); im.load(); im = im.convert('RGB')
    if max_side: im.thumbnail((max_side, max_side))
    im.save(path, quality=88)
    return im.size


def review():
    index = {}
    for house, pages in PAGES.items():
        found = {}
        for page in pages:
            r = get(page)
            body = r.body.decode('utf8', 'ignore')
            found.update(candidates(house, {urljoin(page, u) for u in URL_RE.findall(body)}))
        d = os.path.join(OUT, 'review', house); os.makedirs(d, exist_ok=True)
        index[house] = []
        for n, (small, big) in enumerate(list(found.values())[:MAX_PER_HOUSE]):
            path = os.path.join(d, f'{n:02d}.jpg')
            try:
                size = save_image(small, path, 600)
            except Exception as e:  # a broken or blocked asset is skipped, not fatal
                size = None; print(house, n, 'skip', str(e)[:80])
            if size: index[house].append({'n': n, 'file': path, 'review': small, 'full': big})
        print(house, len(found), 'candidates,', len(index[house]), 'saved', flush=True)
    json.dump(index, open(os.path.join(OUT, 'review', 'index.json'), 'w'), indent=1)


def fetch():
    picks = json.load(open(os.path.join(ROOT, 'data', 'campaign-picks.json')))
    index = json.load(open(os.path.join(OUT, 'review', 'index.json')))
    d = os.path.join(OUT, 'raw'); os.makedirs(d, exist_ok=True)
    for name, (house, n) in picks.items():
        item = next(i for i in index[house] if i['n'] == n)
        size = save_image(item['full'], os.path.join(d, f'{name}.jpg')) or save_image(item['review'], os.path.join(d, f'{name}.jpg'))
        print(name, house, n, size, flush=True)


if __name__ == '__main__':
    if sys.argv[1:] == ['--selftest']:
        c = candidates('prada', ['https://x/content/dam/pradabkg_products/S/A_MDL.jpg/_jcr_content/renditions/cq5dam.web.hebebed.600.600.jpg',
                                 'https://x/content/dam/pradabkg_products/S/A_SLF.jpg'])
        assert list(c) == ['https://x/content/dam/pradabkg_products/S/A_MDL.jpg'] and c[list(c)[0]][1].endswith('2400.2400.jpg'), c
        c = candidates('cartier', ['https://c/dam/car/_Megamenu/eyewear/x.jpg.transform.car2image.jpeg', 'https://c/content/dam/car/plp/INSERT_Eyewear26.jpg'])
        assert list(c) == ['https://c/content/dam/car/plp/INSERT_Eyewear26.jpg'], c
        c = candidates('bottega', ['https://b/asset/04bc2257-e3a6-4cc6-8766-032f46d72a9e/Small/872374V2Q306035_A.jpg', 'https://b/asset/0684c9cc-a45b-48ef-9f85-d30e220f0eeb/Small/jodie.jpg'])
        assert len(c) == 1 and '/Large/' in list(c.values())[0][1], c
        print('CAMPAIGN SCRAPE SELFTEST PASSED')
    elif sys.argv[1:] == ['review']:
        review()
    elif sys.argv[1:] == ['fetch']:
        fetch()
    else:
        print(__doc__)
