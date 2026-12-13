"""Official Cartier sunglasses (cartier.com, reviewed by eye 2026-12-11) -> data/cartier-official.json + webp in public/media/official/.

Every photo here is Cartier's own photo of that exact reference, so a worn shot always shows the frame it sits next to.
Run from anywhere:  python -I scripts/cartier-official.py <project-dir>      (downloads in var/campaign/official/dl/<ref>-<i>.bin)
Self-check:          python -I scripts/cartier-official.py --selftest
"""
import hashlib, json, os, sys

# A None size = Cartier gives one one-piece lens width (the 99 mm Panthère mask), not a per-eye size.
# family: name, shape, material, lens/bridge/temple mm, colourways [(ref, frame, lens, gradient, photo indexes in page order)], worn = (ref, index)
FAMILIES = [
    ('clash-octagon', 'Clash de Cartier', 'Rectangle', 'metal', (53, 21, 145), [('00834', 'gold', 'brown', True, [0, 4, 1, 2, 3]), ('00835', 'gold', 'grey', False, [1, 0])], ('00834', 1)),
    ('panthere-mask', 'Panthère de Cartier', 'Cat-eye', 'rimless', None, [('00823', 'gold', 'grey', False, [0, 1, 2, 3]), ('00824', 'gold', 'burgundy', True, [0, 2, 1]), ('00822', 'gold', 'green', True, [1, 0])], ('00823', 1)),
    ('santos-square', 'Santos de Cartier', 'Rectangle', 'metal', (54, 21, 145), [('00792', 'gold', 'green', False, [0, 2, 1, 3, 4])], ('00792', 1)),
    ('c-motif-oval', 'Classic C motif', 'Oval', 'rimless', (55, 18, 140), [('00797', 'gold', 'blue', True, [0, 1]), ('00796', 'gold', 'grey', True, [0, 1])], ('00797', 1)),
    ('panthere-hexagon', 'Panthère de Cartier', 'Oval', 'rimless', (55, 20, 145), [('00821', 'silver', 'green', True, [1, 3, 0, 2])], ('00821', 0)),
    ('panthere-rimless', 'Panthère de Cartier', 'Rectangle', 'rimless', (56, 18, 140), [('00805', 'silver', 'blue', True, [0, 1, 2, 3])], ('00805', 1)),
    ('panthere-oval-metal', 'Panthère de Cartier', 'Oval', 'metal', (53, 21, 135), [('00803', 'gold', 'grey', False, [0, 2, 1, 3, 4, 5])], ('00803', 1)),
    ('panthere-oval-acetate', 'Panthère de Cartier', 'Oval', 'acetate', (52, 18, 140), [('00800', 'tortoise', 'brown', False, [0, 2, 1, 3, 4]), ('00798', 'black', 'grey', False, [0, 1])], ('00800', 1)),
    ('panthere-cat-eye', 'Panthère de Cartier', 'Cat-eye', 'acetate', (56, 19, 140), [('00827', 'black', 'grey', True, [0, 2, 1, 3])], ('00827', 1)),
    ('santos-aviator', 'Santos de Cartier', 'Aviator', 'metal', (58, 17, 145), [('00825', 'silver', 'grey', False, [1, 0, 2])], ('00825', 0)),
    ('capsule-round', 'Capsule de Cartier', 'Round', 'metal', (46, 26, 140), [('00809', 'gold', 'grey', False, [1, 0, 2, 3]), ('00865', 'gold', 'brown', False, [0])], ('00809', 0)),
    ('clash-oval', 'Clash de Cartier', 'Oval', 'metal', (52, 20, 135), [('00784', 'gold', 'violet', False, [0, 1, 2]), ('00783', 'gold', 'grey', True, [0])], ('00784', 1)),
    ('c-motif-rectangle', 'Classic C motif', 'Rectangle', 'rimless', (56, 18, 140), [('00799', 'silver', 'blue', True, [1, 0, 2, 3, 4])], None),
    ('signature-c-octagon', 'Signature C de Cartier', 'Round', 'metal', (48, 22, 145), [('00789', 'gold', 'green', False, [1, 0, 2, 3]), ('00793', 'gold', 'grey', False, [0, 1, 2, 3])], None),
    # The frame in the LUNET homepage hero (Cartier FW25 campaign); grey lenses with a pink mirror, read 2026-12-12.
    ('clash-cat-eye', 'Clash de Cartier', 'Cat-eye', 'rimless', (60, 16, 140), [('00745', 'gold', 'grey', False, [0, 2, 1, 3, 5])], ('00745', 1)),
    # Hero photo summer-2 is Cartier's own worn shot of this precious frame (white gold, diamond panther head), read 2026-12-12.
    ('panthere-precious-cat-eye', 'Panthère de Cartier', 'Cat-eye', 'rimless', (56, 18, 140), [('ESP00026', 'silver', 'grey', False, [0, 1, 2, 3, 4, 5])], ('ESP00026', 1)),
]
# Cartier's close-up of the frame itself (no model), used where the shop shows craft rather than a face.
DETAIL = {'clash-octagon': ('00834', 3), 'clash-oval': ('00784', 2), 'santos-square': ('00792', 3), 'panthere-hexagon': ('00821', 2),
          'panthere-rimless': ('00805', 3), 'panthere-oval-metal': ('00803', 3), 'panthere-oval-acetate': ('00800', 3), 'panthere-cat-eye': ('00827', 3), 'clash-cat-eye': ('00745', 5),
          'panthere-precious-cat-eye': ('ESP00026', 4)}
# Retail prices on cartier.com/en-fr, EUR, read 2026-12-11; every colourway of a family has the same price.
PRICES = {"clash-octagon": 1400, "panthere-mask": 1200, "santos-square": 1300, "c-motif-oval": 1100, "panthere-hexagon": 1200, "panthere-rimless": 1300, "panthere-oval-metal": 1050, "panthere-oval-acetate": 1200, "panthere-cat-eye": 940, "santos-aviator": 1400, "capsule-round": 2100, "clash-oval": 1400, "c-motif-rectangle": 1100, "signature-c-octagon": 940, "clash-cat-eye": 1700, "panthere-precious-cat-eye": 31000}
# Octagon and hexagon frames file under Geometric in the shop; their try-on keeps the nearest standard shape above.
GEOMETRIC = {'clash-octagon', 'signature-c-octagon', 'panthere-hexagon'}
FIT_SHAPE = {'Round': 'round', 'Oval': 'oval', 'Cat-eye': 'cat-eye', 'Rectangle': 'rectangle', 'Aviator': 'aviator'}
ref_code = lambda ref: ref if ref[0].isalpha() else 'ESW' + ref  # precious frames carry their own ESP prefix
FIT_LENS = {'grey': 'smoke', 'brown': 'brown', 'green': 'green', 'blue': 'blue', 'violet': 'rose', 'burgundy': 'rose'}


def product(n, family):
    key, name, shape, material, size, ways, worn = family
    images, colourways, worn_index, detail_index = [], [], None, None
    for w, (ref, frame, lens_colour, gradient, photos) in enumerate(ways):
        colourways.append({'ref': ref_code(ref), 'frame': frame, 'lens': lens_colour, 'gradient': gradient})
        for i in photos:
            if worn == (ref, i):
                worn_index = len(images)
            if DETAIL.get(key) == (ref, i):
                detail_index = len(images)
            base = f'/media/official/{ref}-{i}'
            images.append({'small': base + '-640.webp', 'large': base + '-1600.webp', 'colourway': w if len(ways) > 1 else None})
    first = ways[0]
    return {
        'id': hashlib.sha256(('cartier-official:' + key).encode()).hexdigest()[:12], 'sourceId': 'cartier.com:' + ref_code(first[0]),
        'brand': 'Cartier', 'name': name, 'price': PRICES[key], 'model': ref_code(first[0]), 'reference': f'LN-C{n:02d}', 'material': material,
        'colour': first[1], 'shape': 'Geometric' if key in GEOMETRIC else shape, 'images': images, 'colourways': colourways if len(ways) > 1 else [],
        'worn': worn_index, 'detail': detail_index, 'local': True, 'coverIndex': 0, 'packshot': True, 'official': True, 'assortment': False,
        'sourceTitle': f'Cartier {name} sunglasses ' + ' '.join(ref_code(w[0]) for w in ways), 'position': -100 + n, 'audience': 'unisex',
        'fit': {'shape': FIT_SHAPE[shape], 'material': 'metal' if material == 'rimless' else material, 'finish': first[1],
                'lens': FIT_LENS[first[2]] + ('-gradient' if first[3] and first[2] in ('grey', 'brown') else ''),
                'mm': dict(zip(('lens', 'bridge', 'temple'), size), measured=True) if size else {'lens': 66, 'bridge': 0, 'temple': 145, 'measured': False}},
    }


def selftest():
    p = [product(n, f) for n, f in enumerate(FAMILIES, 1)]
    assert len({x['id'] for x in p}) == len(p), 'ids unique'
    clash = p[0]
    assert clash['images'][clash['worn']]['small'] == '/media/official/00834-1-640.webp', 'worn index points at the worn photo'
    assert [i['colourway'] for i in clash['images']] == [0, 0, 0, 0, 0, 1, 1] and clash['colourways'][1]['ref'] == 'ESW00835'
    assert p[1]['fit']['mm']['measured'] is False and p[0]['fit']['mm'] == {'lens': 53, 'bridge': 21, 'temple': 145, 'measured': True}
    assert clash['images'][clash['detail']]['small'] == '/media/official/00834-3-640.webp', 'detail index points at the close-up'
    assert all((x['detail'] is not None) == (f[0] in DETAIL) for x, f in zip(p, FAMILIES)), 'every DETAIL photo exists'
    assert clash['price'] == 1400 and all(isinstance(x['price'], int) for x in p)
    assert p[2]['colourways'] == [] and p[2]['images'][0]['colourway'] is None, 'single colourway: no picker'
    precious = p[-1]
    assert precious['model'] == 'ESP00026' and precious['images'][precious['worn']]['small'] == '/media/official/ESP00026-1-640.webp'
    assert all(x['audience'] == 'unisex' for x in p), 'Cartier sunglasses are unisex'
    hero = p[-2]
    assert hero['model'] == 'ESW00745' and hero['price'] == 1700 and hero['images'][hero['worn']]['small'] == '/media/official/00745-1-640.webp'
    print('CARTIER OFFICIAL SELFTEST PASSED')


def build(root):
    from PIL import Image
    src, out = os.path.join(root, 'var/campaign/official/dl'), os.path.join(root, 'public/media/official')
    os.makedirs(out, exist_ok=True)
    products = [product(n, f) for n, f in enumerate(FAMILIES, 1)]
    for p in products:
        for image in p['images']:
            stem = os.path.basename(image['small'])[:-len('-640.webp')]
            with Image.open(os.path.join(src, stem + '.bin')) as im:
                im = im.convert('RGB')
                for size in (640, 1600):
                    copy = im.copy(); copy.thumbnail((size, size), Image.LANCZOS)
                    copy.save(os.path.join(out, f'{stem}-{size}.webp'), 'WEBP', quality=86, method=6)
    with open(os.path.join(root, 'data/cartier-official.json'), 'w', encoding='utf8') as f:
        json.dump(products, f, ensure_ascii=False, indent=1)
    print(len(products), 'products,', sum(len(p['images']) for p in products), 'photos')


if __name__ == '__main__':
    selftest() if sys.argv[1:] == ['--selftest'] else build(sys.argv[1])
