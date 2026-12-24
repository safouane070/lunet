"""Makes a 1080 px version of every heavy official product photo, so phones do not download the 1600 px file.

Photos under 60 kB are skipped: a second size would save next to nothing. Catalog picks up the new files by itself
(it looks for <name>-1080.webp next to <name>-1600.webp). Run after adding photos: python scripts/medium-photos.py
"""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

from PIL import Image

PHOTOS = Path(__file__).resolve().parent.parent / 'public' / 'media' / 'official'
MIN_BYTES = 60_000
WIDTH = 1080


def make(large: Path) -> int:
    """Returns the bytes saved per download, 0 when no smaller version is needed."""
    medium = large.with_name(large.name.replace('-1600.webp', '-1080.webp'))
    if large.stat().st_size < MIN_BYTES or medium.exists():
        return 0
    with Image.open(large) as photo:
        if photo.width <= WIDTH:
            return 0
        height = round(photo.height * WIDTH / photo.width)
        photo.resize((WIDTH, height), Image.Resampling.LANCZOS).save(medium, 'WEBP', quality=82, method=6, icc_profile=photo.info.get('icc_profile'))
    return large.stat().st_size - medium.stat().st_size


if __name__ == '__main__':
    with ThreadPoolExecutor(4) as pool:
        saved = [bytes_ for bytes_ in pool.map(make, sorted(PHOTOS.rglob('*-1600.webp'))) if bytes_]
    print(f'{len(saved)} photos made, {sum(saved) / 1024 / max(len(saved), 1):.0f} kB smaller on average')
