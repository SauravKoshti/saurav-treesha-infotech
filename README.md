# Product API — Laravel 11 (Interview Task)

REST **Product API** with **CSV bulk import** via a **queued job**. Authenticated users upload a CSV; the API returns **202** immediately while `ProcessProductImport` runs in the background. Poll **`GET /api/imports/{id}`** for progress and per-row errors.

**Stack (per spec):** Laravel 11, PHP 8.2+, MySQL 8 (or MariaDB 10.6+), **Redis** queue driver, Laravel Sanctum, PHPUnit.

---

## Setup (fresh clone)

```bash
git clone <your-public-repo-url>
cd <project-folder>

composer install

cp .env.example .env
php artisan key:generate
```

### Configure `.env`

- **Database:** MySQL 8 — set `DB_CONNECTION=mysql` and your `DB_*` credentials (defaults are shown in `.env.example`).
- **Queue:** **`QUEUE_CONNECTION=redis`** (required by the task). Start Redis locally (`redis-server` or Docker) before the worker.
- **Session:** `SESSION_DRIVER=array` is fine for this API-only app (see `.env.example`).

Create the database, then:

```bash
php artisan migrate
php artisan db:seed   # optional: saurav@example.com / secret123 + 3 products
```

**CSV uploads** are stored under **`storage/app/imports/`** (filesystem disk `imports`).

---

## Run the application

Terminal 1 — HTTP:

```bash
php artisan serve
```

Terminal 2 — queue worker (exact command for reviewers):

```bash
php artisan queue:work --queue=default
```

Ensure **Redis** is reachable (`REDIS_HOST`, `REDIS_PORT` in `.env`).

---

## Run tests

```bash
php artisan test
```

Tests use **SQLite in-memory** via `phpunit.xml` so CI / laptops without MySQL still pass. The minimum required import test is included (`ImportTest`).

---

## How to test (follows task spec)

### 1) CSV format you must use

The file must have a **header row**, then data rows. Columns **in this exact order**:

```text
sku,name,price,stock,category
PEN-001,Pen,10.00,50,Stationery
PEN-002,Pencil,5.00,100,Stationery
```

- **`sku`**: non-empty, unique in the database and unique within this file (per row order).
- **`price`**: numeric, ≥ 0 (otherwise `price must be >= 0`).
- **`stock`**: non‑negative integer (digits only; no decimals).

The job reads the file with **`fopen()` + `fgetcsv()`** (streaming, not `file_get_contents`). It skips the header, validates each row, inserts valid products, and records `{ "row": <line>, "message": "<reason>" }` for failures (data row numbers start at **1** after the header).

### 2) Automated tests (required minimum + more)

The spec’s minimum test is implemented as **`ImportTest::test_post_products_import_dispatches_job_and_creates_pending_log`** (PHPUnit). It:

- Fakes the queue (`Queue::fake()`).
- Posts `POST /api/products/import` with CSV content `sku,name,price,stock,category` + one data row.
- Asserts **202**, `import_log_id` + `status_url`, `ProcessProductImport` pushed, and an `import_logs` row with **`pending`**.

Run everything:

```bash
php artisan test
```

Other tests cover auth, products, **`ProcessProductImport::failed()`**, **`ProductImportService`**, import polling, and (where applicable) end‑to‑end import with **`QUEUE_CONNECTION=sync`** in `phpunit.xml`.

### 3) Manual end-to-end check (reviewers / demo)

1. **Migrate & seed** (optional user + products): `php artisan migrate` then `php artisan db:seed`.
2. **Redis** running; `.env` has `QUEUE_CONNECTION=redis`.
3. **Terminal A:** `php artisan serve`
4. **Terminal B:** `php artisan queue:work --queue=default`
5. **Get a token:** `POST /api/register` or `POST /api/login` (see curl below).
6. **Upload:** `POST /api/products/import` with multipart field **`file`** (max 2 MB), e.g. `samples/products.csv` (3 valid rows + 1 invalid duplicate SKU).
7. **Poll:** `GET /api/imports/{id}` with the `import_log_id` from the **202** response until `status` is `completed` or `failed`.

**Expected poll JSON shape (200):**

```json
{
  "id": 1,
  "filename": "products.csv",
  "status": "completed",
  "total_rows": 4,
  "imported_count": 3,
  "failed_count": 1,
  "errors": [
    { "row": 4, "message": "sku duplicated in this file" }
  ]
}
```

(Exact counts depend on your CSV; the sample file ends with a duplicate `PEN-001` row.)

**Job behaviour (for code review):**

- `ProcessProductImport`: `$tries = 3`, `backoff(): [10, 30]`, **`failed(\Throwable $e)`** sets `status` → `failed` and `errors` → `[["message" => …]]` if all retries are exhausted.
- Only the **owner** can call `GET /api/imports/{id}`; others get **404** (spec allows 403 or 404).

### 4) Postman

Import **`postman_collection.json`** in Postman: run **Auth** first (token is saved), then **Import → Upload CSV** (pick `samples/products.csv`), then **Poll import status**.

---

## API endpoints (curl examples)

Base URL examples use `http://127.0.0.1:8000`. Replace `<token>` with the Bearer token from register or login.

### `POST /api/register` — 201

```bash
curl -s -X POST http://127.0.0.1:8000/api/register \
  -H "Content-Type: application/json" \
  -d '{"name":"Saurav","email":"saurav@example.com","password":"secret123","password_confirmation":"secret123"}'
```

### `POST /api/login` — 200 (401 on bad password)

```bash
curl -s -X POST http://127.0.0.1:8000/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"saurav@example.com","password":"secret123"}'
```

### `POST /api/logout` — 200

```bash
curl -s -X POST http://127.0.0.1:8000/api/logout \
  -H "Authorization: Bearer <token>"
```

### `GET /api/products` — paginated, 15 per page

```bash
curl -s http://127.0.0.1:8000/api/products \
  -H "Authorization: Bearer <token>"
```

### `POST /api/products` — 201

```bash
curl -s -X POST http://127.0.0.1:8000/api/products \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{"name":"Pen","sku":"PEN-001","price":10.00,"stock":50,"category":"Stationery","status":"active"}'
```

### `GET /api/products/{id}` — 200 / 404

```bash
curl -s http://127.0.0.1:8000/api/products/1 \
  -H "Authorization: Bearer <token>"
```

### `DELETE /api/products/{id}` — 204 / 404

```bash
curl -s -o /dev/null -w "%{http_code}" -X DELETE http://127.0.0.1:8000/api/products/1 \
  -H "Authorization: Bearer <token>"
```

### `POST /api/products/import` — 202 (multipart)

```bash
curl -s -X POST http://127.0.0.1:8000/api/products/import \
  -H "Authorization: Bearer <token>" \
  -F "file=@samples/products.csv"
```

### `GET /api/imports/{id}` — poll status (own imports only → 404 if not yours)

```bash
curl -s http://127.0.0.1:8000/api/imports/1 \
  -H "Authorization: Bearer <token>"
```

### Extra (not in minimal spec): `PUT` / `PATCH /api/products/{id}`

Partial updates are supported for convenience; the task only required list/create/show/delete.

---

## Sample CSV

Committed at **`samples/products.csv`**: **3 valid rows** and **1 invalid row** (duplicate SKU vs an earlier row).

Expected header and column order:

```text
sku,name,price,stock,category
```

---

## Project structure (review checklist)

| Concern | Location |
|--------|----------|
| Validation | `app/Http/Requests/` |
| Product JSON shape | `app/Http/Resources/ProductResource.php` |
| Import processing | `app/Services/ProductImportService.php` |
| Queue job | `app/Jobs/ProcessProductImport.php` |
| Routes | `routes/api.php` |
| HTTP bootstrap | `bootstrap/app.php` (Laravel 11 — no `App\Http\Kernel.php`) |

---

## Trade-offs & notes

- **`ProcessProductImport` constructor** — The spec shows `ProcessProductImport(ImportLog $log)` only. The uploaded file’s relative path is stored on **`import_logs.stored_path`** so the job stays serializable without a second constructor argument.
- **File location** — Imports use **`storage/app/imports/`** via a dedicated `imports` disk in `config/filesystems.php`, matching the task wording (not `storage/app/private/...`).
- **`total_rows`** — Set when the job finishes scanning the file (consistent with “count inside the job”); initial value is `0` while `pending` / `processing`.
- **Tests vs production DB** — `phpunit.xml` forces SQLite `:memory:` and an `APP_KEY` so `php artisan test` works without MySQL; production / interview demo should use **MySQL 8** + **Redis** as specified.
- **Import authorization** — Other users’ logs return **404** (not 403) to avoid leaking IDs; acceptable per spec (“403 or 404”).
- **Optional `PATCH`/`PUT` products** — Added for usability; can be ignored if you only grade the spec endpoints.
- **`declare(strict_types=1);`** — Used on **our** application code (`app/`, `routes/api.php`, `routes/web.php`, custom migrations, factories, seeders, tests). Stock Laravel files (`config/`, `bootstrap/app.php`, `artisan`, `public/index.php`, default framework migrations) stay in the usual Laravel style without strict types.
- **Import DB transaction** — `ProductImportService` wraps the processing pass (`processing` → row inserts → final `completed` stats) in a single `DB::transaction()` so a failed run does not leave a mix of partial product rows and mismatched counts; the file handle is closed in a `finally` block.
- **Uploaded files are not deleted** after a successful import; safe cleanup could be added later.

---

## Submission checklist (verify before HR handoff)

- [ ] Public GitHub repo
- [ ] `composer install` clean on fresh clone
- [ ] `php artisan migrate` clean
- [ ] `php artisan test` passes
- [ ] `php artisan queue:work` runs with **Redis** + `QUEUE_CONNECTION=redis`
- [ ] `samples/products.csv` present
- [ ] `.env` **not** committed; **`.env.example`** committed
- [ ] `vendor/` and `node_modules/` not committed

Good luck with the walkthrough.
