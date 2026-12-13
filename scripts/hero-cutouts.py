"""Transparent cut-outs of the curated home frames (data/home.json) -> public/media/hero/<id>.webp.
Cut from the studio packshot, whose plain oat background gives a clean mask; the page draws the shadow."""
import json, os, sys
from PIL import Image
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))

def trim(image, margin=0.04):
    """Crop to the frame plus a small margin; asserts something was found."""
    box = image.getchannel('A').point(lambda a: 255 if a > 24 else 0).getbbox()
    assert box, 'empty cut-out'
    pad = int(max(box[2] - box[0], box[3] - box[1]) * margin)
    return image.crop((max(box[0] - pad, 0), max(box[1] - pad, 0), min(box[2] + pad, image.width), min(box[3] + pad, image.height)))

if __name__ == '__main__' and sys.argv[1:] == ['--selftest']:
    probe = Image.new('RGBA', (400, 400)); probe.paste((255, 0, 0, 255), (100, 150, 300, 250))
    assert trim(probe).size == (216, 116), trim(probe).size  # 200x100 frame + 8 px margin each side
    print('HERO CUTOUT SELFTEST PASSED')
elif __name__ == '__main__':
    from rembg import new_session, remove
    session = new_session('isnet-general-use')
    home = json.load(open(os.path.join(ROOT, 'data', 'home.json')))
    shots = json.load(open(os.path.join(ROOT, 'data', 'packshots.json')))
    out = os.path.join(ROOT, 'public', 'media', 'hero'); os.makedirs(out, exist_ok=True)
    for pid in home['hero']:
        src = os.path.join(ROOT, 'public', shots[pid]['packshot']['large'].lstrip('/'))
        cut = trim(remove(Image.open(src).convert('RGB'), session=session, post_process_mask=True))
        cut.save(os.path.join(out, f'{pid}.webp'), quality=90)
        print(pid, cut.size, flush=True)
