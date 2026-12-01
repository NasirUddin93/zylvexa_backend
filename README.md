# Zylvexa Backend

[![CI](https://github.com/NasirUddin93/zylvexa_backend/actions/workflows/ci.yml/badge.svg)](https://github.com/NasirUddin93/zylvexa_backend/actions/workflows/ci.yml)
[![Deploy](https://github.com/NasirUddin93/zylvexa_backend/actions/workflows/deploy.yml/badge.svg)](https://github.com/NasirUddin93/zylvexa_backend/actions/workflows/deploy.yml)

The inquiry API and admin dashboard behind [zylvexa.com](https://zylvexa.com).

Contact and quote requests submitted on the website are forwarded here by the Next.js frontend
([zylvexa_frontend](https://github.com/NasirUddin93/zylvexa_frontend)). The backend stores them,
emails the team, and gives staff an admin panel at **admin.zylvexa.com** to track and answer every lead.

| | |
|---|---|
| Framework | Laravel 13 · PHP 8.5 |
| Admin panel | Filament 5 |
| Database | MySQL 8.4 |
| Queue | Laravel database queue (notification emails) |
| Tests | PHPUnit 12 · Laravel Pint |
| Runtime | Docker (`serversideup/php` Nginx + PHP-FPM) on a Contabo VPS |

---

## How it fits together

```
Visitor ──▶ zylvexa.com (Next.js)
               │  validates, rate-limits, spam-checks the form
               ▼
        POST /api/v1/inquiries   (server-to-server, Bearer key, private Docker network)
               │
               ▼
      ┌─────────────────────┐     queue      ┌──────────────────────┐
      │ zylvexa_backend     │ ─────────────▶ │ "New inquiry" email  │
      │ stores the inquiry  │                │ to the team          │
      └─────────┬───────────┘                └──────────────────────┘
                ▼
      admin.zylvexa.com/admin  — staff triage, assign, reply, add notes
```

The API is not public: in production it is reachable only from the frontend container, and Nginx returns
`404` for `/api/*` on the admin domain.

## Features

**Inquiry API**
- `POST /api/v1/inquiries` for `contact` and `quote` submissions
- Shared-secret Bearer authentication (constant-time comparison) and rate limiting
- Validation mirrors the website's Zod schemas; header-injection and other malformed input is rejected
- Each inquiry gets a human-friendly reference such as `ZX-34LHAK`
- Visitor IPs are stored only as a hash; consent time is recorded

**Admin dashboard (Filament)**
- Dashboard widgets: new / open inquiries, this month, average response time, 30-day chart, "waiting for a reply" list
- Inquiry list with search, filters and bulk status changes
- Statuses: New → In progress → Responded → Closed, or Spam
- Per-inquiry actions: *Reply by email*, *Assign to me*, *Mark as responded*, *Spam*, soft delete and restore
- Internal notes on each inquiry
- User management; only users flagged as admin can sign in

**Notifications**
- Queued "new inquiry" email to the addresses in `INQUIRY_NOTIFY_EMAILS`, with customer text safely escaped

---

## API

### `POST /api/v1/inquiries`

```http
POST /api/v1/inquiries
Authorization: Bearer <FRONTEND_API_KEY>
Accept: application/json
Content-Type: application/json
```

| Field | Contact | Quote | Notes |
|---|---|---|---|
| `type` | `contact` | `quote` | required |
| `name` | required | required | 2–100 chars, single line |
| `email` | required | required | valid email |
| `company`, `phone`, `country` | optional | optional | |
| `subject` | required | — | 3–150 chars |
| `message` | required (≥ 10) | required (≥ 20) | up to 5,000 chars |
| `interest`, `budget`, `timeline` | — | required | |
| `consent` | `true` | `true` | required |
| `meta.ip`, `meta.user_agent` | optional | optional | set by the frontend; IP is hashed |

**Responses**

| Status | Meaning |
|---|---|
| `201` | Stored — `{"data":{"reference":"ZX-34LHAK","type":"contact","status":"new","created_at":"…"}}` |
| `401` | Missing or wrong API key |
| `422` | Validation errors — `{"message":"…","errors":{"field":["…"]}}` |
| `429` | Rate limit exceeded |
| `503` | `FRONTEND_API_KEY` is not configured on the server |

Example:

```bash
curl -X POST http://127.0.0.1:8001/api/v1/inquiries \
  -H "Authorization: Bearer $FRONTEND_API_KEY" \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"type":"contact","name":"Jane Doe","email":"jane@example.com","subject":"Hello","message":"I would like a demo.","consent":true}'
```

### `GET /up`

Health check used by Docker and the deploy pipeline. Returns `200` when the app boots.

---

## Local development

### Requirements

- PHP 8.5 with the `intl`, `bcmath`, `pdo_mysql` and `mbstring` extensions (Ubuntu: `sudo apt install php8.5-intl php8.5-mysql php8.5-bcmath php8.5-mbstring`)
- Composer 2
- MySQL 8 (local install or a Docker container)

### Setup

```bash
git clone git@github.com:NasirUddin93/zylvexa_backend.git
cd zylvexa_backend
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env` — the values below are the ones that matter:

```dotenv
APP_NAME=Zylvexa
APP_URL=http://127.0.0.1:8001

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=zylvexa_db
DB_USERNAME=root
DB_PASSWORD=

# Shared secret with the frontend (same value as BACKEND_API_KEY there): openssl rand -hex 32
FRONTEND_API_KEY=
# Who receives the "new inquiry" email (comma-separated)
INQUIRY_NOTIFY_EMAILS=you@example.com

MAIL_MAILER=log   # emails are written to storage/logs/laravel.log locally
```

Create the database, run the migrations and create your admin account:

```bash
php artisan migrate
php artisan zylvexa:create-admin
```

### Run

```bash
php artisan serve --port=8001          # app + admin panel
php artisan queue:work                 # in a second terminal, sends the notification emails
```

- Admin panel: <http://127.0.0.1:8001/admin>
- Point the frontend at it with `BACKEND_API_URL=http://127.0.0.1:8001` in its `.env.local`.

### Tests and code style

The test suite runs against a real MySQL database named `zylvexa_db_test` (see `phpunit.xml`); create it once.

```bash
php artisan test          # 18 feature tests: API, notifications, admin dashboard, admin command
vendor/bin/pint           # fix code style
vendor/bin/pint --test    # check only (what CI runs)
```

---

## Admin accounts

There is no default login. Create or promote an admin with:

```bash
php artisan zylvexa:create-admin                                  # interactive
php artisan zylvexa:create-admin --name="Jane Doe" --email=jane@zylvexa.com   # still asks for the password
```

If the email already exists, the user is promoted to admin. In production run it inside the container:

```bash
docker exec -it zylvexa-backend php artisan zylvexa:create-admin
```

---

## CI/CD

| Workflow | Trigger | What it does |
|---|---|---|
| [`ci.yml`](.github/workflows/ci.yml) | every pull request and push to `master` | Pint + PHPUnit against MySQL 8.4; builds the production Docker image (no push) |
| [`deploy.yml`](.github/workflows/deploy.yml) | CI succeeds on `master`, or *Run workflow* | Builds `ghcr.io/nasiruddin93/zylvexa-backend:sha-<commit>` → uploads `compose.yaml` → **backs up MySQL** → starts the new image (migrations run on boot) → health-checks `/up` → rolls back to the previous image if it fails |

**Roll back** to any earlier build: *Actions → Deploy → Run workflow* and enter an `image_tag` such as `sha-1a2b3c4`.
An image rollback does not undo migrations — restore the matching pre-deploy dump for that.

**Required GitHub configuration** (environment `production`): `VPS_HOST`, `VPS_USER`, `VPS_SSH_KEY`,
`VPS_HOST_FINGERPRINT`, and optionally `VPS_PORT`.

## Production

Runs on the VPS in `/opt/zylvexa/backend` with three containers from [`compose.yaml`](compose.yaml):

| Container | Role |
|---|---|
| `zylvexa-backend` | Laravel + Filament (Nginx + PHP-FPM), bound to `127.0.0.1:8100`, runs migrations on start |
| `zylvexa-backend-queue` | `queue:work` — sends notification emails |
| `zylvexa-mysql` | MySQL 8.4, no published port, private to this stack |

Host Nginx serves `admin.zylvexa.com` using [`nginx/admin.zylvexa.conf`](nginx/admin.zylvexa.conf).
The frontend reaches the API at `http://zylvexa-backend:8080` over the shared `zylvexa-net` Docker network.
Server setup, environment variables, TLS, backups and troubleshooting are covered step by step in the
project's deployment plan (`plan/deployment_plan.md`).

---

## Project structure

```
app/
├── Console/Commands/CreateAdminUser.php     zylvexa:create-admin
├── Enums/                                   InquiryType, InquiryStatus (labels + colours)
├── Filament/
│   ├── Resources/Inquiries/                 list, view, edit, notes relation manager
│   ├── Resources/Users/                     admin user management
│   └── Widgets/                             stats, 30-day chart, waiting-for-reply table
├── Http/
│   ├── Controllers/Api/V1/InquiryController.php
│   ├── Middleware/EnsureFrontendApiKey.php
│   ├── Requests/StoreInquiryRequest.php     validation rules
│   └── Resources/InquiryResource.php        API response shape
├── Models/                                  Inquiry, InquiryNote, User
└── Notifications/NewInquiryReceived.php     queued email
config/inquiries.php                         FRONTEND_API_KEY, INQUIRY_NOTIFY_EMAILS
routes/api.php                               /api/v1/inquiries
.github/workflows/                           ci.yml, deploy.yml
compose.yaml · Dockerfile · nginx/           production setup
```

## Security

- Never commit `.env` files or database dumps — `.env*`, `DB_backup/` and `*.sql` are git-ignored.
- Keep `APP_DEBUG=false` in production.
- Rotate `FRONTEND_API_KEY` together with the frontend's `BACKEND_API_KEY`.
- Report security issues privately to the maintainers rather than opening a public issue.

---

© Zylvexa. All rights reserved.
