-- Login accounts for the six sample providers, so the provider dashboard can be used and demoed.
-- Run AFTER schema.sql and seed.sql:
--   mysql -u root campus_platform < database/seed_provider_accounts.sql
-- Every account uses the password:  Password123!
-- Re-runnable: it removes the six accounts first and creates them again.
--
--   email                         linked to provider
--   advisor.a@ashesi.edu.gh       1  Academic Advisor A
--   advisor.b@ashesi.edu.gh       2  Academic Advisor B
--   tutor.a@ashesi.edu.gh         3  Peer Tutor A
--   counsellor.a@ashesi.edu.gh    5  Counsellor A
--   career.a@ashesi.edu.gh        6  Career Advisor A
--   tutor.b@ashesi.edu.gh         4  Peer Tutor B

USE campus_platform;

DELETE FROM users WHERE id BETWEEN 101 AND 106;   -- providers.user_id becomes NULL again, user_emails rows go too

-- ordinary user accounts (role = user); what makes them providers is the link below, not a role
INSERT INTO users (id, full_name, email, phone, password_hash, account_type, role, status, email_verified_at) VALUES
(101, 'Academic Advisor A', 'advisor.a@ashesi.edu.gh',    '0240000101', '$2y$10$24G8vZkOkrd5FLM2tUxuxe5R1RUGP8qaAV42IYm0wgWR83ZFDS8hC', 'ashesi', 'user', 'active', NOW()),
(102, 'Academic Advisor B', 'advisor.b@ashesi.edu.gh',    '0240000102', '$2y$10$24G8vZkOkrd5FLM2tUxuxe5R1RUGP8qaAV42IYm0wgWR83ZFDS8hC', 'ashesi', 'user', 'active', NOW()),
(103, 'Peer Tutor A',       'tutor.a@ashesi.edu.gh',      '0240000103', '$2y$10$24G8vZkOkrd5FLM2tUxuxe5R1RUGP8qaAV42IYm0wgWR83ZFDS8hC', 'ashesi', 'user', 'active', NOW()),
(104, 'Peer Tutor B',       'tutor.b@ashesi.edu.gh',      '0240000104', '$2y$10$24G8vZkOkrd5FLM2tUxuxe5R1RUGP8qaAV42IYm0wgWR83ZFDS8hC', 'ashesi', 'user', 'active', NOW()),
(105, 'Counsellor A',       'counsellor.a@ashesi.edu.gh', '0240000105', '$2y$10$24G8vZkOkrd5FLM2tUxuxe5R1RUGP8qaAV42IYm0wgWR83ZFDS8hC', 'ashesi', 'user', 'active', NOW()),
(106, 'Career Advisor A',   'career.a@ashesi.edu.gh',     '0240000106', '$2y$10$24G8vZkOkrd5FLM2tUxuxe5R1RUGP8qaAV42IYm0wgWR83ZFDS8hC', 'ashesi', 'user', 'active', NOW());

-- INSERT ... SELECT copies rows from a query instead of typing VALUES
INSERT INTO user_emails (user_id, email, is_ashesi, verified_at)
SELECT id, email, 1, NOW() FROM users WHERE id BETWEEN 101 AND 106;

-- link each account to its provider profile (this link is what opens the dashboard)
UPDATE providers SET user_id = 101 WHERE name = 'Academic Advisor A';
UPDATE providers SET user_id = 102 WHERE name = 'Academic Advisor B';
UPDATE providers SET user_id = 103 WHERE name = 'Peer Tutor A';
UPDATE providers SET user_id = 104 WHERE name = 'Peer Tutor B';
UPDATE providers SET user_id = 105 WHERE name = 'Counsellor A';
UPDATE providers SET user_id = 106 WHERE name = 'Career Advisor A';
