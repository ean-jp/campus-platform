#!/usr/bin/env python3
"""
Point the marketplace at the photos you dropped into public/assets/images/items/.

For each item id N it uses the first file found among N.jpg, N.jpeg, N.png, N.webp
and falls back to the illustration N.svg. Then it rewrites:
  - the item_images insert in database/seed.sql and database/seed_p4_vendor_demo.sql
  - database/migrations/2026_12_05_seed_item_images.sql
  - the mock JSON under public/assets/mock (items, item details, vendors, cart)

Run from the project root, any time you add or replace a photo:
    python3 database/tools/use_item_photos.py
Safe to run again and again.
"""
import os, re, glob

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
IMG_DIR = os.path.join(ROOT, 'public', 'assets', 'images', 'items')
PREFIX = 'assets/images/items/'
EXTS = ['jpg', 'jpeg', 'png', 'webp', 'svg']
SEED_IDS = list(range(1, 44))
DEMO_IDS = [101, 102, 103, 104]
MAX_BYTES = 2 * 1024 * 1024   # same limit as the vendor upload form


# Find the photo file for one product id (any allowed extension), or None
def pick(item_id):
    for ext in EXTS:
        if os.path.exists(os.path.join(IMG_DIR, f'{item_id}.{ext}')):
            return f'{item_id}.{ext}'
    return None


# Read a text file
def read(p):
    with open(os.path.join(ROOT, p), encoding='utf-8') as f:
        return f.read()


# Write a text file
def write(p, s):
    with open(os.path.join(ROOT, p), 'w', encoding='utf-8', newline='') as f:
        f.write(s)


# Build the SQL "INSERT INTO item_images ..." block for these products
def statement(ids, files):
    rows = ' UNION ALL\n  '.join(f"SELECT {i} AS id, '{PREFIX}{files[i]}' AS p" for i in ids)
    return ("-- Photos live in public/assets/images/items (re-generate this block with database/tools/use_item_photos.py).\n"
            "INSERT INTO item_images (item_id, file_path, alt_text, sort_order)\n"
            "SELECT i.id, m.p, LEFT(i.name, 150), 0\nFROM items i\nJOIN (\n  " + rows + "\n) m ON m.id = i.id\n"
            "WHERE NOT EXISTS (SELECT 1 FROM item_images x WHERE x.item_id = i.id);\n")


BLOCK = re.compile(r"-- Photos[^\n]*\n(?:-- [^\n]*\n)*INSERT INTO item_images.*?\);\n", re.S)   # regex that finds the old photo block in the .sql files so it can be replaced


# Check every photo, then rewrite the photo blocks in seed.sql and the demo/migration files
def main():
    files = {}
    for i in SEED_IDS + DEMO_IDS:
        f = pick(i)
        if f is None:
            print(f'  ! no image at all for item {i}; skipping it')
        else:
            files[i] = f
    photos = {i: f for i, f in files.items() if not f.endswith('.svg')}
    for i, f in photos.items():
        if os.path.getsize(os.path.join(IMG_DIR, f)) > MAX_BYTES:
            print(f'  ! {f} is over 2 MB: shrink it, the site loads slowly with big files')

    # SQL seeds
    for path, ids in (('database/seed.sql', SEED_IDS), ('database/seed_p4_vendor_demo.sql', DEMO_IDS)):
        s = read(path)
        ids = [i for i in ids if i in files]
        new, n = BLOCK.subn(lambda m: statement(ids, files), s, count=1)
        if n != 1:
            raise SystemExit(f'Could not find the item_images block in {path}')
        write(path, new)

    # migration for databases that were already imported: replace old seeded rows, keep vendor uploads
    ids = [i for i in SEED_IDS + DEMO_IDS if i in files]
    write('database/migrations/2026_12_05_seed_item_images.sql',
          "-- Gives every EXISTING seeded product its photo (items 1-43, plus demo items 101-104 if you ran seed_p4_vendor_demo.sql).\n"
          "-- For anyone who already imported schema.sql + seed.sql. Safe to run more than once.\n"
          "-- It replaces only the seeded photos (paths starting assets/images/items/); photos vendors uploaded are untouched.\n"
          "-- Run in phpMyAdmin (SQL tab) or:  mysql -u root campus_platform < database/migrations/2026_12_05_seed_item_images.sql\n\n"
          "USE campus_platform;\n\n"
          "DELETE FROM item_images WHERE file_path LIKE 'assets/images/items/%';\n\n"
          + statement(ids, files))

    # mock JSON
    pat = re.compile(r'assets/images/items/(\d+)\.(?:jpg|jpeg|png|webp|svg)')
    changed = 0
    for jf in glob.glob(os.path.join(ROOT, 'public/assets/mock/**/*.json'), recursive=True):
        if os.sep + 'vendor' + os.sep in jf:      # vendor-dashboard samples use their own made-up ids
            continue
        s = open(jf, encoding='utf-8').read()
        new = pat.sub(lambda m: PREFIX + files.get(int(m.group(1)), m.group(0).split('/')[-1]), s)
        if new != s:
            open(jf, 'w', encoding='utf-8', newline='').write(new)
            changed += 1

    print(f'{len(photos)} real photo(s) in use, {len(files) - len(photos)} item(s) still on the illustration.')
    print(f'Updated seed.sql, seed_p4_vendor_demo.sql, the migration and {changed} mock file(s).')
    if photos:
        print('Photos found for item ids:', ', '.join(str(i) for i in sorted(photos)))


if __name__ == '__main__':
    main()
