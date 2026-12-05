# Campus Platform

**CS341 Web Technologies Final**

**Live site:** <https://campusplatform.wuaze.com>

A web app for Ashesi University with two parts:

- **Marketplace**: students and local vendors sell food, books, electronics and more. Buyers order and pay on pickup or delivery.
- **Campus Resources**: Ashesi students book Academic Advising, Peer Tutoring, Counselling and Career Services.

Built for the Web Technologies course with HTML, CSS, JavaScript, PHP 8, MySQL, sessions, cookies and a REST API. There is no framework.

## Team

| Name | Student ID |
|---|---|
| Paa Ekow Ean Ackon | 21902028 |
| Ivan Nii Armah Addo | 78002028 |
| Tetteh Quayenortey | 56612028 |
| Akosua Twumwaa Boateng - Mensah | 66942028 |
| Daniel Ekpale | 26372028 |

## Use the live site

Open <https://campusplatform.wuaze.com> on a phone or laptop. There is nothing to install.

### Create an account

1. Go to **Sign up** and fill in your details.
2. Choose which email to use:
   - An `@ashesi.edu.gh` email gives you the **Marketplace and Campus Resources**.
   - Any other email (such as Gmail) gives you a **guest** account with the **Marketplace** only.
3. Check your email for a **6-digit code**. Look in your spam or junk folder if you don't see it.
4. Enter the code to verify your account. It expires after 10 minutes and allows 5 tries.
5. **Log in** with your email and password. If you forget your password, use **Forgot password** to reset it with a code.

### Buy something

1. Browse a category or search for a product.
2. Add items to your cart and go to checkout.
3. For food, choose pickup or delivery. Guests also enter a phone number.
4. Place the order and pay on pickup or delivery.
5. Follow its progress under **My orders**.

### Book a campus service (Ashesi accounts only)

1. Open **Campus Resources** and choose a service and provider.
2. Pick a free time slot and confirm.
3. See, reschedule or cancel it under **My bookings**.

### Sell on the platform

1. Log in and submit the **Become a vendor** form.
2. Wait for the admin to approve your shop.
3. Use the vendor dashboard to add products, handle incoming orders and view your sales.

Provider access cannot be requested through sign-up. The admin links it to an account.

## Who can do what

| Role | What they can do |
|---|---|
| **Guest** (any email) | Browse, buy, track orders, report or review products |
| **Ashesi student** (`@ashesi.edu.gh`) | Everything a guest can do, plus book, cancel and reschedule campus appointments |
| **Vendor** (approved by the admin) | Manage products and photos, handle orders, see sales, edit the shop profile |
| **Provider** (linked by the admin) | Publish time slots, mark appointments completed or no-show, keep private notes |
| **Admin** | Approve vendors, suspend users, manage categories, services and providers, handle reports, see all activity |

The account type comes from the email domain and is decided on the server. Vendor and provider access come from the `vendors` and `providers` tables. The server checks these on every request.

## Run it locally (XAMPP)

1. Install **XAMPP** (PHP 8.2 or newer) and start **Apache** and **MySQL**.
2. Put the project at `C:\xampp\htdocs\campus-platform`.
3. Copy `.env.example` to `.env`. The defaults match XAMPP. For email, set `MAIL_DRIVER=log` (codes go to the PHP error log) or fill in the Gmail settings.
4. Run `composer install` in the project folder (installs PHPMailer).
5. In **phpMyAdmin → Import**, load these files in this order:
   1. `database/schema.sql` (creates the database and tables)
   2. `database/seed.sql` (sample users, shops, products, services and slots)
   3. Optional demo data: `seed_p4_vendor_demo.sql`, `seed_provider_accounts.sql`, `seed_p2_admin_demo.sql`
6. Open <http://localhost/campus-platform/public/login.html>.

**Check the API:** <http://localhost/campus-platform/public/api/v1/ping> should return `{"success":true,"data":{"pong":true}}`. If it gives a 404, enable `mod_rewrite` and set `AllowOverride All` in Apache's `httpd.conf`.

## Test logins (local setup)

All of these use the password **`Password123!`**.

| Role | Email |
|---|---|
| Admin | `admin@campus-platform.test` |
| Ashesi student | `ama.mensah@ashesi.edu.gh` |
| Guest | `kofi.owusu@gmail.com` |
| Vendor (Kente Corner) | `vendor5@campus-platform.test` |
| Provider (Academic Advisor A) | `advisor.a@ashesi.edu.gh` (needs `seed_provider_accounts.sql`) |

There's also a quick test page, `public/dev-login.php`, which only works when `APP_ENV=development`.

> Change these passwords before putting the site online. They are public in `seed.sql`.

## Main pages

| Area | Start page |
|---|---|
| Shop | `public/shop/index.html` |
| Vendor dashboard | `public/vendor/index.html` |
| Admin | `public/admin/index.html` |
| Campus Resources | `public/resources` |
| Provider dashboard | `public/resources/provider/dashboard` |

## How it fits together

```
browser page (HTML + JS)
   │  fetch() via api.js  →  /api/v1/...   (JSON, with session cookie + CSRF token)
   ▼
public/index.php  →  Router  →  middleware (requireLogin / requireAdmin / ...)
   ▼
Controller  →  PDO prepared statements  →  MySQL
   ▼
{ "success": true, "data": ... }   or   { "success": false, "error": ... }
```

```
app/
  Core/         Router, Database (PDO), Session, Csrf, Response, Env
  Middleware/   AuthMiddleware (role checks on every request)
  Models/       User, LoginAttempt
  Controllers/  Auth, Admin/, Marketplace/, Vendor/, Resources/
  Services/     mail, verification codes, remember-me, shop helpers
  Views/        PHP pages for Campus Resources
config/routes/  one route file per team member
database/       schema, seed data, migrations
public/         index.php, .htaccess, HTML pages, assets (css, js, images), uploads
```

## Security

- **SQL injection:** every query is a PDO prepared statement.
- **XSS:** PHP escapes output with `htmlspecialchars`, and JavaScript builds pages with `textContent`, never `innerHTML`.
- **CSRF:** every POST, PATCH and DELETE must carry the session's token.
- **Passwords:** stored only as `password_hash` (bcrypt). The session ID is replaced after login.
- **Sessions:** cookies are `HttpOnly` and `SameSite`, and there's a 30-minute idle logout.
- **Brute force:** 5 wrong passwords in 15 minutes locks the account temporarily.
- **Email codes:** 6 digits, stored hashed, expire in 10 minutes, and allow 5 tries.
- **Remember me:** a random token is stored hashed in the database, never the password.
- **Access control:** roles are re-checked from the database on every request. Vendors and providers only ever touch their own rows.
- **Uploads:** checked by their real file type, max 2 MB, given random names, and PHP is switched off in `uploads/`.
- **No double booking:** booking a slot is a single guarded `UPDATE ... WHERE is_booked = 0`. Checkout runs in one transaction, so stock can't go below zero.
- **Privacy:** counselling notes are visible only to the provider, never the admin.
