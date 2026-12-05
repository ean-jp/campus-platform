-- Gives every EXISTING seeded product its photo (items 1-43, plus demo items 101-104 if you ran seed_p4_vendor_demo.sql).
-- For anyone who already imported schema.sql + seed.sql. Safe to run more than once.
-- It replaces only the seeded photos (paths starting assets/images/items/); photos vendors uploaded are untouched.
-- Run in phpMyAdmin (SQL tab) or:  mysql -u root campus_platform < database/migrations/2026_12_05_seed_item_images.sql

USE campus_platform;

-- LIKE with % matches any text: only the seeded photo paths are removed
DELETE FROM item_images WHERE file_path LIKE 'assets/images/items/%';

-- Photos live in public/assets/images/items (re-generate this block with database/tools/use_item_photos.py).
INSERT INTO item_images (item_id, file_path, alt_text, sort_order)
SELECT i.id, m.p, LEFT(i.name, 150), 0
FROM items i
JOIN (
  SELECT 1 AS id, 'assets/images/items/1.jpg' AS p UNION ALL
  SELECT 2 AS id, 'assets/images/items/2.jpg' AS p UNION ALL
  SELECT 3 AS id, 'assets/images/items/3.jpg' AS p UNION ALL
  SELECT 4 AS id, 'assets/images/items/4.jpg' AS p UNION ALL
  SELECT 5 AS id, 'assets/images/items/5.jpg' AS p UNION ALL
  SELECT 6 AS id, 'assets/images/items/6.jpg' AS p UNION ALL
  SELECT 7 AS id, 'assets/images/items/7.jpg' AS p UNION ALL
  SELECT 8 AS id, 'assets/images/items/8.jpg' AS p UNION ALL
  SELECT 9 AS id, 'assets/images/items/9.jpg' AS p UNION ALL
  SELECT 10 AS id, 'assets/images/items/10.jpg' AS p UNION ALL
  SELECT 11 AS id, 'assets/images/items/11.jpg' AS p UNION ALL
  SELECT 12 AS id, 'assets/images/items/12.jpg' AS p UNION ALL
  SELECT 13 AS id, 'assets/images/items/13.jpg' AS p UNION ALL
  SELECT 14 AS id, 'assets/images/items/14.jpg' AS p UNION ALL
  SELECT 15 AS id, 'assets/images/items/15.jpg' AS p UNION ALL
  SELECT 16 AS id, 'assets/images/items/16.jpg' AS p UNION ALL
  SELECT 17 AS id, 'assets/images/items/17.jpg' AS p UNION ALL
  SELECT 18 AS id, 'assets/images/items/18.jpg' AS p UNION ALL
  SELECT 19 AS id, 'assets/images/items/19.jpg' AS p UNION ALL
  SELECT 20 AS id, 'assets/images/items/20.jpg' AS p UNION ALL
  SELECT 21 AS id, 'assets/images/items/21.jpg' AS p UNION ALL
  SELECT 22 AS id, 'assets/images/items/22.jpg' AS p UNION ALL
  SELECT 23 AS id, 'assets/images/items/23.jpg' AS p UNION ALL
  SELECT 24 AS id, 'assets/images/items/24.jpg' AS p UNION ALL
  SELECT 25 AS id, 'assets/images/items/25.jpg' AS p UNION ALL
  SELECT 26 AS id, 'assets/images/items/26.jpg' AS p UNION ALL
  SELECT 27 AS id, 'assets/images/items/27.jpg' AS p UNION ALL
  SELECT 28 AS id, 'assets/images/items/28.jpg' AS p UNION ALL
  SELECT 29 AS id, 'assets/images/items/29.jpg' AS p UNION ALL
  SELECT 30 AS id, 'assets/images/items/30.jpg' AS p UNION ALL
  SELECT 31 AS id, 'assets/images/items/31.jpg' AS p UNION ALL
  SELECT 32 AS id, 'assets/images/items/32.jpg' AS p UNION ALL
  SELECT 33 AS id, 'assets/images/items/33.jpg' AS p UNION ALL
  SELECT 34 AS id, 'assets/images/items/34.jpg' AS p UNION ALL
  SELECT 35 AS id, 'assets/images/items/35.jpg' AS p UNION ALL
  SELECT 36 AS id, 'assets/images/items/36.jpg' AS p UNION ALL
  SELECT 37 AS id, 'assets/images/items/37.jpg' AS p UNION ALL
  SELECT 38 AS id, 'assets/images/items/38.jpg' AS p UNION ALL
  SELECT 39 AS id, 'assets/images/items/39.jpg' AS p UNION ALL
  SELECT 40 AS id, 'assets/images/items/40.jpg' AS p UNION ALL
  SELECT 41 AS id, 'assets/images/items/41.jpg' AS p UNION ALL
  SELECT 42 AS id, 'assets/images/items/42.jpg' AS p UNION ALL
  SELECT 43 AS id, 'assets/images/items/43.jpg' AS p UNION ALL
  SELECT 101 AS id, 'assets/images/items/101.jpg' AS p UNION ALL
  SELECT 102 AS id, 'assets/images/items/102.jpg' AS p UNION ALL
  SELECT 103 AS id, 'assets/images/items/103.jpg' AS p UNION ALL
  SELECT 104 AS id, 'assets/images/items/104.jpg' AS p
) m ON m.id = i.id
WHERE NOT EXISTS (SELECT 1 FROM item_images x WHERE x.item_id = i.id);
