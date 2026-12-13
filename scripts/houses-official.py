"""Official sunglasses of the other houses (read on their own sites, 2026-12-12) -> data/houses-official.json + webp in public/media/official/houses/.

Raw listings live in data/houses-raw/ (one file per house, as read in the browser). Every photo is the house's own photo of that exact reference.
Once this file exists the catalogue shows only official references (see Catalog::build).
Run:        python -I scripts/houses-official.py <project-dir>      (downloads cached in var/campaign/houses/dl/)
Self-check: python -I scripts/houses-official.py --selftest
"""
import hashlib, json, os, re, sys, urllib.request
from concurrent.futures import ThreadPoolExecutor

UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'
FIT_SHAPE = {'Round': 'round', 'Oval': 'oval', 'Cat-eye': 'cat-eye', 'Rectangle': 'rectangle', 'Aviator': 'aviator'}

# Dutch (Dior) and English words -> the shop's five shapes and its frame colours.
SHAPE_WORDS = [('Aviator', r'piloten|pilot|aviator|navigator'), ('Cat-eye', r'vlinder|cat-?eye|butterfly'), ('Round', r'\bronde?\b|\bround\b|pantos|achthoekig'),
               ('Oval', r'ovale?\b|\boval\b'), ('Rectangle', r'vierkant|rechthoek|masker|mask|square|rectang|shield|screen|clubmaster')]
COLOUR_WORDS = [('tortoise', r'tortoise|havana|schildpad'), ('gold', r'\bgold|goud'), ('silver', r'silver|zilver|palladium'), ('black', r'zwart|black'),
                ('transparent', r'transparant|transparent|crystal|kristal'), ('white', r'wit\b|ivoor|ivory|white'), ('brown', r'bruin|brown|chocolate'),
                ('grey', r'grijs|grey|gray|taupe'), ('pink', r'roze|rose|pink'), ('blue', r'blauw|blue'), ('red', r'rood|rode|\bred\b')]
COLOUR_GROUP = {'black': 'black', 'tortoise': 'tortoise', 'gold': 'gold', 'silver': 'silver', 'transparent': 'clear', 'white': 'clear',
                'brown': 'brown', 'grey': 'colour', 'pink': 'colour', 'blue': 'colour', 'red': 'colour'}


FILTER_COLOURS = {'black', 'tortoise', 'gold', 'silver', 'clear', 'colour'}  # Catalog::COLOURS
GENERIC = set('cat-eye frame frameless mask with crystals geometric shape navigator specialized fit oval rectangular round square pantos pilot shield the iconic metal plaque logo eyewear collection'.split())
BACKDROP = (243, 239, 230)  # --oat, the product tile


def clean_name(brand, name):
    """The house's name without the word sunglasses or a repeated brand; '' when only a description is left (Gucci, Chanel, Prada list shapes)."""
    n = re.sub(r'(?i)\bsun ?glasses\b', ' ', name)
    n = re.sub(r'(?i)^\s*' + re.escape(brand) + r'\b', ' ', n)
    n = ' '.join(n.split())
    return '' if set(n.lower().split()) <= GENERIC else n[:1].upper() + n[1:]


def display_name(brand, name, model, taken):
    """A descriptive or repeated name gets the house's own model reference (Chanel A71833, Gucci A00EQF, Prada SPRD20)."""
    n = clean_name(brand, name)
    return f'{n} {model[:6]}'.strip() if not n or taken[(brand, n)] > 1 else n


def to_backdrop(im):
    """Scale each channel so the studio backdrop (corner pixel) becomes the tile colour: every house's packshot sits on one surface."""
    bg = im.getpixel((2, 2))
    return im.point([min(255, round(v * BACKDROP[c] / max(bg[c], 1))) for c in range(3) for v in range(256)])


def recenter(im, margin=.14):
    """Centre the frame on a square of its own backdrop (Fendi and Gucci place it low or against an edge)."""
    from PIL import ImageChops
    bg = im.getpixel((2, 2))
    diff = ImageChops.difference(im, Image_new(im.mode, im.size, bg)).convert('L').point(lambda v: 255 if v > 18 else 0)
    box = diff.getbbox()
    if not box:
        return im
    w, h = box[2] - box[0], box[3] - box[1]
    side = int(max(w, h) * (1 + 2 * margin))
    left, top = (box[0] + box[2]) // 2 - side // 2, (box[1] + box[3]) // 2 - side // 2
    if 0 <= left and 0 <= top and left + side <= im.size[0] and top + side <= im.size[1]:
        return im.crop((left, top, left + side, top + side))  # fits: the photo's own backdrop, no seam
    canvas = Image_new(im.mode, (side, side), bg)  # frame shot near an edge (Fendi): extend the flat studio backdrop
    canvas.paste(im, (-left, -top))
    return canvas


def Image_new(mode, size, colour):
    from PIL import Image
    return Image.new(mode, size, colour)


def word(table, text, default=None):
    return next((value for value, pattern in table if re.search(pattern, text, re.I)), default)


def material_of(text):
    t = text.lower()
    return 'rimless' if 'rimless' in t else 'metal' if re.search(r'metal|metaal', t) and not re.search(r'acetate|acetaat', t) else 'acetate' if re.search(r'acetate|acetaat', t) else None


def dior(lines):
    seen = set()
    for sku, title, views in lines:
        family = sku.split('_')[0]
        if family in seen or re.search(r'skibril|blauwlicht|\bbril met\b', title):
            continue
        seen.add(family)
        price = int(re.search(r'([\d.]+),00$', title).group(1).replace('.', ''))
        text = title[:title.rfind(' ')]
        tokens = text.split()
        cut = next((i for i, t in enumerate(tokens) if re.fullmatch(r'[A-Z]\d[A-Z]', t)), 1) + 1  # model codes like S1I, R2U, B7I; else 'DiorTag SU'
        base = 'https://assets.christiandior.com/is/image/diorprod/' + sku.replace('_', '') + '_SBG_'
        known = [v for v in views.split(',') if v]
        guesses = known or ['E03', 'E03-1', 'E03-2', 'E03-3', 'E03-4']
        yield {'brand': 'Dior', 'name': ' '.join(tokens[:cut]), 'model': sku, 'price': price, 'shape': word(SHAPE_WORDS, text, 'Rectangle'),
               'colour': word(COLOUR_WORDS, text), 'material': material_of(text), 'desc': text,
               'photos': [base + v + '?wid=1600&fmt=jpg&qlt=90' for v in sorted(guesses, key=lambda v: (not v.startswith('E03'), v))], 'first_only': not known}


def celine(lines):
    shape = {'mask': 'Rectangle', 'round': 'Round', 'rectangular': 'Rectangle', 'graphic': 'Rectangle', 'unknown': None}
    for sku, folder, name, price, ids in lines:
        photos = [f'https://image.celine.com/asset/{u}/{sku.replace(".", "-")}_{i}.jpg?im=Resize=(1600)' for u, i in (x.split(':') for x in ids.split())]
        yield {'brand': 'Celine', 'name': name, 'model': sku, 'price': int(price), 'shape': shape[folder], 'colour': None, 'material': None, 'desc': name, 'photos': photos}


def chanel(items):
    for p in items:
        if 'Eyeglasses' in p['name']:
            continue
        look = p['desc'].split(' - ')[1]
        yield {'brand': 'Chanel', 'name': p['name'], 'model': p['sku'], 'price': p['price'], 'shape': word(SHAPE_WORDS, p['name'], 'Rectangle'),
               'colour': word(COLOUR_WORDS, look), 'material': material_of(look), 'desc': look, 'photos': [p['img']]}


def milan(brand, host, folder, lines):
    """Prada and Miu Miu share one image layout; views: three-quarter, front, detail, worn."""
    for code, name, price in lines:
        a, b, c = code.split('_')[:3]
        base = f'https://www.{host}/content/dam/{folder}/S/{a[:3]}/{a}/{b}{c}/{code}_'
        yield {'brand': brand, 'name': name, 'model': code.split('_')[0], 'price': int(price), 'shape': None, 'colour': None, 'material': None, 'desc': name,
               'photos': [base + v + '.jpg/_jcr_content/renditions/cq5dam.web.hebebed.2400.2400.jpg' for v in ('SLR', 'SLF', 'SLD', 'MDL')], 'worn': 3, 'detail': 2}


def ysl(lines):
    """Saint Laurent: one front photo per model; the listing gives Small/Medium, the DAM serves Large (1600x2000)."""
    for code, slug, price, path in lines:
        name = ' '.join(w.upper() if re.fullmatch(r'sl|m?\d+|m', w) else w.capitalize() for w in slug.split('-'))
        large = re.sub(r'(/|^|-)(Small|Medium)([/-])', r'\1Large\3', path, count=1).replace('/Small-', '/Large-').replace('/Medium-', '/Large-')
        yield {'brand': 'Saint Laurent', 'name': name, 'model': code, 'price': int(price), 'shape': None, 'colour': None, 'material': None, 'desc': name,
               'photos': ['https://saint-laurent.dam.kering.com/' + large]}


FENDI_LINES = ['five-sisters', 'first-crystal', 'ffold', 'screen', 'eclipse', 'line', 'soul', 'tube', 'sky', 'travel']


def fendi(lines):
    """Fendi: one colourway per model (first 6 code letters); photos front, three-quarter, detail (the three-quarter shot touches the edge). Their CDN only answers a real browser (scripts/houses-browser-dl.py)."""
    seen = set()
    for code, slug, price in lines:
        if code[:6] in seen:
            continue
        seen.add(code[:6])
        line = next(l for l in FENDI_LINES if slug.startswith(l))
        rest = slug[len(line) + 1:].replace('-', ' ')
        base = f'https://static.fendi.com/dam/is/image/fendi/{code}_'
        yield {'brand': 'Fendi', 'name': 'Fendi ' + ('FFold' if line == 'ffold' else line.replace('-', ' ').title()), 'model': code, 'price': int(price),
               'shape': None, 'colour': word(COLOUR_WORDS, rest), 'material': material_of(rest), 'desc': rest,
               'photos': [base + v + '?wid=1600&hei=1600' for v in ('01', '02', '03')], 'detail': 2, 'browser_only': True}


def gucci(lines):
    """Gucci: front packshot plus two worn photos; the CDN serves 640 px and only to a real browser."""
    shapes = {'square': 'Rectangle', 'rectangular': 'Rectangle', 'geometric': 'Rectangle', 'mask': 'Rectangle', 'round': 'Round', 'oval': 'Oval', 'cat-eye': 'Cat-eye', 'navigator': 'Aviator'}
    for code, slug, price, path in lines:
        name = slug.replace('sunglases', 'sunglasses').replace('-', ' ').capitalize().replace('Cat eye', 'Cat-eye')
        shape = next((v for k, v in shapes.items() if slug.startswith(k) or slug.startswith('frameless-' + k) or slug.startswith('specialized-fit-' + k)), None)
        base = 'https://media.gucci.com/style/' + path.replace('_001_100_', '_{v}_100_')
        yield {'brand': 'Gucci', 'name': name, 'model': code, 'price': int(price), 'shape': shape, 'colour': None, 'material': None, 'desc': name,
               'photos': [base.replace('{v}', v) for v in ('001', '002', '003')], 'worn': 1, 'browser_only': True}


def read_lines(path, parts):
    with open(path, encoding='utf8') as f:
        return [l.rstrip('\n').split('~')[:parts] for l in f if l.strip() and not l.startswith('#')]


def family(e):
    """The model a colourway belongs to, as each house codes it: the key that ties its women's and men's listings together."""
    m = e['model']
    return m if e['brand'] in ('Prada', 'Miu Miu') else m.split('_')[0] if e['brand'] == 'Dior' else m.split('.')[0] if e['brand'] == 'Celine' else m[:6]


def with_audience(women, men):
    """A model in both of a house's listings is unisex (shown once); one only on the men's listing is added for men."""
    men_families = {family(e) for e in men}
    women_families = {family(e) for e in women}
    for e in women:
        e['audience'] = 'unisex' if family(e) in men_families else 'women'
    extra, seen = [], set()
    for e in men:
        if family(e) not in women_families and family(e) not in seen:
            seen.add(family(e)); e['audience'] = 'men'; extra.append(e)
    return women, extra


def entries(root):
    """Every listing in data/houses-raw: the women's listings first (their references stay as they were), then men-only models."""
    raw = os.path.join(root, 'data/houses-raw')
    lines = lambda name, parts: read_lines(os.path.join(raw, name), parts) if os.path.exists(os.path.join(raw, name)) else []
    houses = [(dior, 'dior', 3), (celine, 'celine', 5), (None, 'chanel', 0), (lambda l: milan('Prada', 'prada.com', 'pradabkg_products', l), 'prada', 3),
              (lambda l: milan('Miu Miu', 'miumiu.com', 'miumiubkg_products', l), 'miumiu', 3), (ysl, 'ysl', 4), (fendi, 'fendi', 3), (gucci, 'gucci', 4)]
    men_only = []
    for parse, name, parts in houses:
        if parse is None:  # Chanel's listing has no gender split
            yield from chanel(json.load(open(os.path.join(raw, 'chanel.json'), encoding='utf8')))
            continue
        women, extra = with_audience(list(parse(lines(name + '.txt', parts))), list(parse(lines(name + '-men.txt', parts))))
        yield from women
        men_only += extra
    yield from men_only


def product(n, e, stems, attrs=None, name=None):
    key = e['brand'] + ':' + e['model']
    seen = (attrs or {}).get(key) or [None, None, None]  # read by eye from the packshot (data/houses-attributes.json) where the house names nothing
    colour = COLOUR_GROUP.get(e['colour'])
    e = {**e, 'shape': e['shape'] or seen[0], 'material': e['material'] or seen[1]}
    pid = hashlib.sha256(('house-official:' + key).encode()).hexdigest()[:12]
    images = [{'small': f'/media/official/houses/{s}-640.webp', 'large': f'/media/official/houses/{s}-1600.webp', 'colourway': None} for s in stems]
    shape = e['shape']
    return {
        'id': pid, 'sourceId': 'official:' + key, 'brand': e['brand'], 'name': name or e['name'], 'price': e['price'], 'model': e['model'],
        'reference': f'LN-H{n:03d}', 'material': e['material'], 'colour': colour if colour in FILTER_COLOURS else seen[2] or colour, 'shape': shape, 'images': images, 'colourways': [],
        'worn': e.get('worn') if e.get('worn', 99) < len(images) else None, 'detail': e.get('detail') if e.get('detail', 99) < len(images) else None,
        'local': True, 'coverIndex': 0, 'packshot': True, 'official': True, 'assortment': False,
        'sourceTitle': f"{e['brand']} {e['name']} {e['model']} {e['desc']}", 'position': -50 + n, 'audience': e.get('audience'),
        'fit': {'shape': FIT_SHAPE.get(shape, 'rectangle'), 'material': 'metal' if e['material'] == 'rimless' else (e['material'] or 'acetate'), 'finish': e['colour'] or 'black',
                'lens': 'smoke', 'mm': {'lens': 54, 'bridge': 18, 'temple': 145, 'measured': False}},
    }


def fetch(url, dest):
    if os.path.exists(dest):
        return True
    try:
        with urllib.request.urlopen(urllib.request.Request(url, headers={'User-Agent': UA}), timeout=30) as r:
            data = r.read()
        if len(data) < 2000:
            return False
        open(dest, 'wb').write(data)
        return True
    except Exception:
        return False


def build(root):
    from PIL import Image
    dl, out = os.path.join(root, 'var/campaign/houses/dl'), os.path.join(root, 'public/media/official/houses')
    os.makedirs(dl, exist_ok=True); os.makedirs(out, exist_ok=True)
    items = list(entries(root))
    jobs = []
    for e in items:
        stem = re.sub(r'[^a-z0-9]+', '-', (e['brand'] + '-' + e['model']).lower())
        e['stems'] = [f'{stem}-{i}' for i in range(len(e['photos']))]
        jobs += [(u, os.path.join(dl, s + '.bin')) for u, s in zip(e['photos'], e['stems']) if not e.get('browser_only')]
    with ThreadPoolExecutor(8) as pool:
        ok = dict(zip([d for _, d in jobs], pool.map(lambda j: fetch(*j), jobs)))
    ok = {**{os.path.join(dl, s + '.bin'): os.path.exists(os.path.join(dl, s + '.bin')) for e in items for s in e['stems']}, **ok}
    products = []
    attrs = json.load(open(os.path.join(root, 'data/houses-attributes.json'), encoding='utf8'))
    from collections import Counter
    taken = Counter((e['brand'], clean_name(e['brand'], e['name'])) for e in items)
    for e in items:
        stems = [s for s in e['stems'] if ok[os.path.join(dl, s + '.bin')]]
        if e.get('first_only'):
            stems = stems[:1]  # guessed Dior views: keep the first that exists
        if not stems:
            print('no photo:', e['brand'], e['model']); continue
        if e.get('worn') is not None and len(stems) < len(e['stems']):
            e.pop('worn'); e.pop('detail', None)  # a missing view shifts the indexes
        for s in stems:
            for size in (640, 1600):
                target = os.path.join(out, f'{s}-{size}.webp')
                if not os.path.exists(target):
                    with Image.open(os.path.join(dl, s + '.bin')) as im:
                        im = im.convert('RGB')
                        if e.get('browser_only') and s == stems[0]:
                            im = recenter(im)  # the cover only: worn and detail photos stay as shot
                        if s == stems[0]:
                            im = to_backdrop(im)
                        im.thumbnail((size, size), Image.LANCZOS); im.save(target, 'WEBP', quality=86, method=6)
        products.append(product(len(products) + 1, e, stems, attrs, display_name(e['brand'], e['name'], e['model'], taken)))
    with open(os.path.join(root, 'data/houses-official.json'), 'w', encoding='utf8') as f:
        json.dump(products, f, ensure_ascii=False, indent=1)
    from collections import Counter
    print(len(products), 'products', dict(Counter(p['brand'] for p in products)), sum(len(p['images']) for p in products), 'photos')


def selftest():
    d = list(dior([('DBOWS1IXR_10A1', 'Dior Bow S1I Zwarte vierkante zonnebril 450,00', 'E03-1,E01'),
                   ('DBOWS1IXR_20A1', 'Dior Bow S1I Bruine vierkante zonnebril 450,00', 'E03'),
                   ('DALPM3UAT_41A7', 'DiorAlps M3U Matroze skibril 1.100,00', 'E03'),
                   ('DSYMA2UXR_J2A1', 'Dior Symbol Water Lily A2U Pilotenzonnebril met lichtgrijs kleurverloop 1.300,00', '')]))
    assert [x['name'] for x in d] == ['Dior Bow S1I', 'Dior Symbol Water Lily A2U'], 'one per family, no ski goggles'
    assert d[0]['price'] == 450 and d[1]['price'] == 1300 and d[0]['shape'] == 'Rectangle' and d[1]['shape'] == 'Aviator' and d[0]['colour'] == 'black'
    assert d[0]['photos'][0].endswith('E03-1?wid=1600&fmt=jpg&qlt=90') and d[1]['first_only']
    c = list(chanel([{'sku': 'A1', 'name': 'Oval Sunglasses', 'desc': 'Oval Sunglasses - Metal Gold - referentie: A1', 'img': 'x', 'price': 590},
                     {'sku': 'A2', 'name': 'Square Eyeglasses', 'desc': 'x - Acetate Black - y', 'img': 'x', 'price': 1}]))
    assert len(c) == 1 and c[0]['shape'] == 'Oval' and c[0]['colour'] == 'gold' and c[0]['material'] == 'metal'
    m = next(milan('Prada', 'prada.com', 'pradabkg_products', [('SPRD20_E26O_FE10R_C_U056', 'Prada sunglasses', '320')]))
    assert m['photos'][0] == 'https://www.prada.com/content/dam/pradabkg_products/S/SPR/SPRD20/E26OFE10R/SPRD20_E26O_FE10R_C_U056_SLR.jpg/_jcr_content/renditions/cq5dam.web.hebebed.2400.2400.jpg'
    p = product(1, dict(m, stems=None), ['a', 'b', 'c', 'd'])
    assert p['worn'] == 3 and p['detail'] == 2 and p['colour'] is None and p['shape'] is None and p['packshot'] and p['official']
    assert product(2, dict(m), ['a'])['worn'] is None, 'worn index only when that photo exists'
    y = list(ysl([('791905Y99631017', 'sl-m137-amelia', '450', 'm/732f2920df25b427/Small-791905Y99631017_A.jpg'),
                  ('736443Y99562336', 'sl-596-dune', '360', 'asset/814f/Medium/736443Y99562336_A.jpg')]))
    assert y[0]['name'] == 'SL M137 Amelia' and y[0]['photos'][0].endswith('m/732f2920df25b427/Large-791905Y99631017_A.jpg')
    assert y[1]['name'] == 'SL 596 Dune' and y[1]['photos'][0].endswith('asset/814f/Large/736443Y99562336_A.jpg'), y[1]
    f = list(fendi([('FOL162V1PF1YBJ', 'ffold-black-acetate-sunglasses', '360'), ('FOL162V1PF1YBK', 'ffold-dark-havana-acetate-sunglasses', '360'),
                    ('FOL611V1PF1YBF', 'five-sisters-black-acetate-sunglasses', '390')]))
    assert [x['name'] for x in f] == ['Fendi FFold', 'Fendi Five Sisters'] and f[0]['colour'] == 'black' and f[0]['material'] == 'acetate'
    g = next(gucci([('859485J07402323', 'cat-eye-sunglasses', '350', 'X_640x640/1/859485_J0740_2323_001_100_0000_Light.jpg')]))
    assert g['shape'] == 'Cat-eye' and g['photos'][1].endswith('2323_002_100_0000_Light.jpg') and g['name'] == 'Cat-eye sunglasses'
    from PIL import Image
    im = Image.new('RGB', (100, 100), (250, 250, 250)); im.paste((0, 0, 0), (60, 70, 100, 90))
    c = recenter(im)
    assert c.size[0] == c.size[1] and c.getbbox() and c.getpixel((c.size[0] // 2, c.size[1] // 2)) == (0, 0, 0) and c.getpixel((1, 1)) == (250, 250, 250)
    w = list(fendi([('FOL162V1PF1YBJ', 'ffold-black-acetate-sunglasses', '360'), ('FOL611V1PF1YBF', 'five-sisters-black-acetate-sunglasses', '390')]))
    mn = list(fendi([('FOL611V1PF1YBX', 'five-sisters-havana-acetate-sunglasses', '390'), ('FOL531V1TF0M7X', 'sky-black-sunglasses', '390')]))
    w, extra = with_audience(w, mn)
    assert [x['audience'] for x in w] == ['women', 'unisex'] and [(x['name'], x['audience']) for x in extra] == [('Fendi Sky', 'men')]
    dm = list(dior([('DTAGSUXR_48A0', 'DiorTag SU Transparant blauw-grijze vierkante zonnebril 370,00', 'E03'),
                    ('SUTS17UXR_F0A0', 'DiorBlackSuit S17U Grijze navigatorzonnebril 370,00', ''),
                    ('SUITC2UXR_13A0', 'DiorBlackSuit C2U Zwarte zonnebril in clubmasterstijl 370,00', '')]))
    assert [x['name'] for x in dm] == ['DiorTag SU', 'DiorBlackSuit S17U', 'DiorBlackSuit C2U'] and [x['shape'] for x in dm] == ['Rectangle', 'Aviator', 'Rectangle']
    assert family(dm[0]) == 'DTAGSUXR' and family(next(celine([('EM004CMLB.GTU7', 'unknown', 'Metal Frame 29 Sunglasses', '390', 'u:1')]))) == 'EM004CMLB'
    assert next(gucci([('A000P8J07402323', 'specialized-fit-navigator-sunglasses', '350', 'X/A000P8_J0740_2323_001_100_0000_Light.jpg')]))['shape'] == 'Aviator'
    from collections import Counter
    taken = Counter({('Prada', ''): 1, ('Celine', 'Katz'): 1, ('Prada', 'Linea Rossa'): 2})
    assert display_name('Celine', 'Katz Sunglasses', 'EP000CPLB', taken) == 'Katz'
    assert display_name('Gucci', 'Rectangular frame sunglasses', 'A00EQFI33308069', taken) == 'A00EQF'
    assert display_name('Prada', 'Prada sunglasses with the iconic metal plaque', 'SPRD20', taken) == 'SPRD20'
    assert display_name('Prada', 'Prada Linea Rossa sunglasses', 'SPSA01', taken) == 'Linea Rossa SPSA01'
    assert display_name('Miu Miu', 'Miu Ombre sunglasses', 'SMU01', Counter()) == 'Miu Ombre'
    q = product(1, {'brand': 'Prada', 'model': 'X', 'name': 'n', 'price': 1, 'shape': None, 'colour': 'brown', 'material': None, 'desc': ''}, ['s'], {'Prada:X': ['Oval', 'acetate', 'tortoise']}, 'X')
    assert (q['shape'], q['material'], q['colour'], q['name']) == ('Oval', 'acetate', 'tortoise', 'X'), q
    from PIL import Image
    assert to_backdrop(Image.new('RGB', (4, 4), (231, 231, 231))).getpixel((0, 0)) == BACKDROP
    print('HOUSES OFFICIAL SELFTEST PASSED')


if __name__ == '__main__':
    selftest() if sys.argv[1:] == ['--selftest'] else build(sys.argv[1])
