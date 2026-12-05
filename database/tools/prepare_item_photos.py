#!/usr/bin/env python3
"""
Turns a folder of raw product photos into the 800x600 (4:3) JPGs the shop cards use,
saved as public/assets/images/items/<item_id>.jpg.

    python3 database/tools/prepare_item_photos.py "path/to/raw photos folder"
    python3 database/tools/use_item_photos.py        # then point the site at them

Each photo is either CROPPED to fill the frame (food / full-bleed shots) or FITTED whole onto a
matching background (product shots, tall bottles and cups) so nothing important is cut off.
File names (without extension) are matched to item ids in NAME_TO_ID below.
"""
import os, sys
from PIL import Image, ImageFilter, ImageOps, ImageStat

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
OUT = os.path.join(ROOT, 'public', 'assets', 'images', 'items')
W, H = 800, 600

NAME_TO_ID = {   # downloaded file name -> product id
    'jollof rice w chicken': 1, 'waakye': 2, 'banku': 3, 'fried rice': 4, 'red red beans': 5, 'kenkey': 6,
    'rice and stew': 7, 'salad bowl': 8, 'meat pie': 9, 'samosas': 10, 'doughnuts': 11, 'bofrot': 12,
    'springrolls': 13, 'peanuts': 14, 'chips': 15, 'fruit cup': 16, 'iced coffee': 17, 'mango smoothie': 18,
    'sobolo': 19, 'orange juice': 20, 'hot chocolate': 21, 'bottled water': 22, 'a4 notebook': 23,
    'ballpoint': 24, 'highlighter pens': 25, 'calculator': 26, 'sticky notes': 27, 'printer paper': 28,
    'usb flash drive': 29, 'pencil case': 30, 'bracelet': 31, 'kente tote bag': 32, 'ashesi hoodie': 33,
    'beaded necklace': 34, 'baseball cap': 35, 'kente bow tie': 36, 'backback': 37, 'backpack': 37,
    'phone charger': 38, 'earphones': 39, 'powerbank': 40, 'phone case': 41, 'laptop stand': 42,
    'bluetooth speaker': 43,
    'wireless earbuds': 101, 'economics textbook': 102, 'chin chin': 103, 'desk lamp': 104,
}
# Full-bleed photos that look better filling the frame (everything else is fitted whole).
CROP = {1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 12, 13, 15, 27, 31, 36, 37, 40}
# Trim stray watermarks/logos before processing: id -> (left, top, right, bottom) as fractions
PRECROP = {43: (0.0, 0.15, 1.0, 1.0)}
# White studio shots whose edges have shadows: use the corner colour as a flat background
FLAT = {23, 30, 32, 101, 102}
MAX_UPSCALE_TO_FILL = 3.2   # a crop that needs more enlarging than this is fitted instead


# Average colour of the picture's edges (used to fill empty space)
def border_color(im):
    """Return a colour if the picture's edge is nearly uniform (studio shot), else None."""
    w, h = im.size
    t = max(2, min(w, h) // 40)
    strips = [im.crop((0, 0, w, t)), im.crop((0, h - t, w, h)), im.crop((0, 0, t, h)), im.crop((w - t, 0, w, h))]
    stats = [ImageStat.Stat(s) for s in strips]
    if max(max(s.stddev) for s in stats) > 30 or sum(sum(s.mean) / 3 for s in stats) / 4 < 150 and max(max(s.stddev) for s in stats) > 14:
        return None
    return tuple(int(sum(s.mean[i] for s in stats) / 4) for i in range(3))


# Crop the picture so it fills the whole square
def crop_fill(im):
    return ImageOps.fit(im, (W, H), Image.LANCZOS, centering=(0.5, 0.5))


# Colour of the top-left corner (for plain studio backgrounds)
def corner_color(im):
    w, h = im.size
    t = max(3, min(w, h) // 25)
    px = []
    for box in ((0, 0, t, t), (w - t, 0, w, t), (0, h - t, t, h), (w - t, h - t, w, h)):
        px.append(ImageStat.Stat(im.crop(box)).mean)
    return tuple(int(max(p[i] for p in px)) for i in range(3))


# Shrink the whole picture into the square and fill the rest with a background colour
def fit_whole(im, item_id=None):
    flat = corner_color(im) if item_id in FLAT else border_color(im)
    if flat:
        bg = Image.new('RGB', (W, H), flat)
    else:   # soft blurred copy of the photo itself behind it
        bg = ImageOps.fit(im, (W, H), Image.LANCZOS).filter(ImageFilter.GaussianBlur(28))
        bg = Image.blend(bg, Image.new('RGB', (W, H), (255, 255, 255)), 0.25)
    scale = min(W / im.width, H / im.height, 2.6)
    fg = im.resize((max(1, round(im.width * scale)), max(1, round(im.height * scale))), Image.LANCZOS)
    bg.paste(fg, ((W - fg.width) // 2, (H - fg.height) // 2))
    return bg


# Open one photo, crop or fit it, save it as items/<id>.jpg
def process(path, item_id):
    im = ImageOps.exif_transpose(Image.open(path)).convert('RGB')
    if item_id in PRECROP:
        l, t, r, b = PRECROP[item_id]
        im = im.crop((round(l * im.width), round(t * im.height), round(r * im.width), round(b * im.height)))
    need = max(W / im.width, H / im.height)
    mode = 'crop' if item_id in CROP and need <= MAX_UPSCALE_TO_FILL else 'fit'
    out = crop_fill(im) if mode == 'crop' else fit_whole(im, item_id)
    out.save(os.path.join(OUT, f'{item_id}.jpg'), 'JPEG', quality=88, optimize=True, progressive=True)
    return mode


# only runs when this file is started directly (not when imported)
if __name__ == '__main__':
    if len(sys.argv) != 2 or not os.path.isdir(sys.argv[1]):
        sys.exit('Usage: python3 database/tools/prepare_item_photos.py "<folder of raw photos>"')
    os.makedirs(OUT, exist_ok=True)
    done, unknown = {}, []
    for f in sorted(os.listdir(sys.argv[1])):
        stem, ext = os.path.splitext(f)
        if ext.lower() not in ('.jpg', '.jpeg', '.png', '.webp'):
            continue
        item_id = NAME_TO_ID.get(stem.strip().lower())
        if item_id is None:
            unknown.append(f); continue
        done[item_id] = process(os.path.join(sys.argv[1], f), item_id)
        print(f'{item_id:>3}  {f:32} -> {item_id}.jpg ({done[item_id]})')
    print(f'\n{len(done)} photo(s) prepared.')
    if unknown:
        print('Not matched to any item (rename them, or add them to NAME_TO_ID):', ', '.join(unknown))
