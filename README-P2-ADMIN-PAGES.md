# Admin pages (Person 2) – front end

These pages sit on top of Person 2's admin API (`config/routes/admin.php`, `app/Controllers/Admin/`).
They use Person 3's `styles.css` kit plus a small `admin.css`.

| Page | What the admin does there | API it calls |
|---|---|---|
| `admin/index.html` | Counts, things to do, orders chart, bookings per service | `GET /admin/stats` |
| `admin/vendors.html` | Approve / reject / suspend / re-activate shops | `GET /admin/vendors`, `POST /admin/vendors/{id}/status` |
| `admin/users.html` | Search users, suspend / re-activate | `GET /admin/users`, `POST /admin/users/{id}/status` |
| `admin/reports.html` | Dismiss, hide, remove or restore reported products | `GET /admin/reports`, `POST /admin/reports/{id}/action` |
| `admin/categories.html` | Add, rename, reorder, switch off categories | `GET/POST /admin/categories`, `PATCH /admin/categories/{id}` |
| `admin/services.html` | Services and providers for campus resources | `/admin/services`, `/admin/providers` |
| `admin/activity.html` | Read-only orders and bookings | `GET /admin/orders`, `GET /admin/bookings` |

Every page first calls `GET /admin/me`:
- not logged in -> sent to `login.html?next=...`
- logged in but not admin -> "Admin access only" message
- admin -> CSRF token saved in `<meta name="csrf-token">`, header drawn, page loads

Safety: everything is built with `textContent` (never `innerHTML` with data); every change
asks "Are you sure?" first; buttons come from what the server says is allowed
(`next_steps`, `actions`), so the page never offers a move the server would refuse.

Test: open `dev-login.php`, pick **Test Admin**, then go to `admin/index.html`.
