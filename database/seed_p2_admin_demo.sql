-- P2 demo data for the admin pages (OPTIONAL, for testing and the demo).
-- Run AFTER schema.sql, seed.sql and seed_p4_vendor_demo.sql:
--   mysql -u root campus_platform < database/seed_p2_admin_demo.sql
-- Gives the admin something to look at: open reports, and a few bookings
-- (including one with private provider notes, to prove the admin pages never show them).
-- Re-runnable: it removes the rows it created first.

USE campus_platform;

-- clean up a previous run
DELETE FROM reports WHERE reason LIKE '[demo]%';
DELETE FROM bookings WHERE slot_id IN (1, 2, 40);
UPDATE time_slots SET is_booked = 0 WHERE id IN (1, 2, 40);

-- reported products (reporter: Ashesi buyer 2 and guest 3)
INSERT INTO reports (item_id, reporter_id, reason) VALUES
(35, 2, '[demo] The photo does not match the product.'),
(35, 3, '[demo] Price looks wrong compared with the shop.'),
(12, 3, '[demo] The description says it is fresh but it was sold out.');

-- bookings: take three free slots and book them for student 2
UPDATE time_slots SET is_booked = 1 WHERE id IN (1, 2, 40);
INSERT INTO bookings (user_id, slot_id, status, provider_notes) VALUES
(2, 1,  'confirmed', NULL),
(2, 2,  'confirmed', NULL),
(2, 40, 'confirmed', 'demo: private counselling note');   -- the admin activity page must NOT show this text
