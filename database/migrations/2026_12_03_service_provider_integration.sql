
USE campus_platform;

START TRANSACTION;

-- Update the Writing Centre service.
UPDATE resource_services
SET name = 'Writing Centre',
    description = 'Receive support with academic writing and assignments.'
WHERE id = 4
  AND name = 'Career Services';

UPDATE providers
SET name = 'Writing Centre Tutor A'
WHERE id = 6
  AND service_id = 4
  AND name = 'Career Advisor A';

-- Development-only provider accounts.
-- Uses the existing sample password hash from seed.sql.

SET @demo_hash = '$2y$10$24G8vZkOkrd5FLM2tUxuxe5R1RUGP8qaAV42IYm0wgWR83ZFDS8hC';

INSERT INTO users
(full_name, email, password_hash, account_type,
 role, status, email_verified_at)
VALUES
('Academic Advisor A', 'advisor.a@campus-platform.test',
 @demo_hash, 'guest', 'user', 'active', NOW()),

('Academic Advisor B', 'advisor.b@campus-platform.test',
 @demo_hash, 'guest', 'user', 'active', NOW()),

('Peer Tutor A', 'tutor.a@campus-platform.test',
 @demo_hash, 'guest', 'user', 'active', NOW()),

('Peer Tutor B', 'tutor.b@campus-platform.test',
 @demo_hash, 'guest', 'user', 'active', NOW()),

('Counsellor A', 'counsellor.a@campus-platform.test',
 @demo_hash, 'guest', 'user', 'active', NOW()),

('Writing Centre Tutor A', 'writing.a@campus-platform.test',
 @demo_hash, 'guest', 'user', 'active', NOW())

ON DUPLICATE KEY UPDATE email = users.email;

-- Register verified provider emails.

INSERT INTO user_emails
(user_id, email, is_ashesi, verified_at)
SELECT id, email, 0, NOW()
FROM users
WHERE email IN (
    'advisor.a@campus-platform.test',
    'advisor.b@campus-platform.test',
    'tutor.a@campus-platform.test',
    'tutor.b@campus-platform.test',
    'counsellor.a@campus-platform.test',
    'writing.a@campus-platform.test'
)
ON DUPLICATE KEY UPDATE email = user_emails.email;

-- Link providers to their respective login accounts.

UPDATE providers p
JOIN users u ON u.email = CASE p.id
    WHEN 1 THEN 'advisor.a@campus-platform.test'
    WHEN 2 THEN 'advisor.b@campus-platform.test'
    WHEN 3 THEN 'tutor.a@campus-platform.test'
    WHEN 4 THEN 'tutor.b@campus-platform.test'
    WHEN 5 THEN 'counsellor.a@campus-platform.test'
    WHEN 6 THEN 'writing.a@campus-platform.test'
END
SET p.user_id = u.id
WHERE p.user_id IS NULL
  AND p.id BETWEEN 1 AND 6;

COMMIT;

-- Verify provider integration.

SELECT
    p.id AS provider_id,
    p.name AS provider_name,
    s.name AS service_name,
    u.id AS user_id,
    u.email,
    u.status
FROM providers p
JOIN resource_services s
    ON p.service_id = s.id
LEFT JOIN users u
    ON p.user_id = u.id
ORDER BY p.id;
