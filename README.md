# smf-young-tech-challenge — Receipt & Invoice Automation

A Laravel application that turns receipt/invoice files (JPG, PNG, PDF) into
structured data. Upload a file, queue it for processing, and the app runs
OCR plus a local AI agent to extract:

```json
{
  "contractor": { "name": "TechMarket Sp. z o.o.", "address": "ul. Poznanska 48, Jankowice", "nip": "5262831503" },
  "items": [
    { "name": "Monitor 24 cale", "quantity": 1, "unitPrice": 899.0, "value": 899.0 }
  ],
  "payment": { "amount": 1418.15, "currency": "PLN", "method": "przelew", "date": "2026-07-02" }
}
```

Any field that cannot be determined is `null`. Extracted data is also saved
into a normalized schema (contractors, invoices, invoice_items, payments)
with full CRUD over invoices.

## Tech stack

- **Laravel 12** (PHP 8.3), SQLite
- **Tesseract OCR** for images, **pdftotext** (poppler) for PDFs
- **Ollama** (local Llama model) for structured field extraction
- Laravel **database queue** — one receipt processed at a time, FIFO
- Session-based auth, minimal HTML/CSS/vanilla JS frontend
- **Swagger UI** at `/api/docs`
- Single **Docker** container

## Requirements

- Docker
- [Ollama](https://ollama.com) running on the host with a model pulled:

  ```bash
  ollama pull llama3.2
  ```

  The app works without Ollama too — files still process, but all extracted
  fields come back `null` with an explanatory error message.

## Run it

```bash
docker build -t receipt-app .
```

**On Linux (recommended):** Ollama listens on `127.0.0.1` only by default,
which containers on the bridge network cannot reach. Host networking
sidesteps that:

```bash
docker run -d --name receipt-app \
  --network=host \
  -e OLLAMA_URL=http://127.0.0.1:11434 \
  -v receipt-data:/app/data \
  receipt-app
```

**On Docker Desktop (Mac/Windows)** — or on Linux with Ollama configured to
listen on all interfaces (`OLLAMA_HOST=0.0.0.0`):

```bash
docker run -d --name receipt-app \
  -p 8080:8080 \
  --add-host=host.docker.internal:host-gateway \
  -v receipt-data:/app/data \
  receipt-app
```

Then open:

- **http://localhost:8080** — the app (login/register + dashboard)
- **http://localhost:8080/api/docs** — Swagger API documentation

A sample invoice to try is included at [`samples/sample-invoice.pdf`](samples/sample-invoice.pdf).

The `-v receipt-data:/app/data` volume persists the SQLite database and
uploaded files across container restarts.

Configuration (see `.env.example`; pass overrides with `docker run -e ...`):

| Variable          | Default                             | Meaning                          |
| ----------------- | ----------------------------------- | -------------------------------- |
| `OLLAMA_URL`      | `http://host.docker.internal:11434` | Base URL of the Ollama API       |
| `OLLAMA_MODEL`    | `llama3.2`                          | Model used for extraction        |
| `TESSERACT_LANGS` | `eng+pol`                           | OCR languages (English + Polish) |
| `APP_DATA`        | `/app/data`                         | Where SQLite + uploads live      |

### Running without Docker

PHP 8.3+, Composer, `tesseract-ocr` (with `pol` data) and `poppler-utils`
must be installed, then:

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan queue:work &      # the OCR queue worker
php artisan serve --port=8080
```

## Run the tests

```bash
docker build -t receipt-app .
docker run --rm receipt-app php artisan test
```

The suite (PHPUnit feature tests) covers auth, upload validation (extension
and file-content checks), per-user data isolation, queueing behaviour, the
full OCR → extraction → invoice pipeline (with a faked Ollama), extraction
fallbacks, invoice CRUD, and real `pdftotext`/`tesseract` runs.

## Architecture

```
┌────────────────────────────── docker container ─────────────────────────────┐
│                                                                              │
│  php artisan serve (:8080)                    php artisan queue:work         │
│  ├── / and /dashboard (Blade + vanilla JS)    └── ProcessReceipt job:        │
│  ├── /api/docs (Swagger UI)                        1. pop oldest job (FIFO)  │
│  └── /api/* REST endpoints                         2. tesseract OCR          │
│        │ writes uploads to data/uploads/              or pdftotext           │
│        │ writes metadata + jobs to SQLite          3. Ollama extraction      │
│        ▼                                           4. save invoice rows      │
│   data/database.sqlite  ◄──────────────────────────────┘                     │
│   (users, receipts, contractors, invoices,                                   │
│    invoice_items, payments, jobs, sessions)                                  │
└──────────────────────────────────────┬───────────────────────────────────────┘
                                       │ HTTP
                            host: Ollama (:11434)
```

Two processes run in the one container (started by `docker/start.sh`):

1. **Web server** — `php artisan serve` with the standard Laravel HTTP
   kernel. Requests never do heavy work, so the UI stays responsive while
   files are processed in the background.
2. **Queue worker** — `php artisan queue:work` against the `database`
   queue driver. Jobs are processed **one at a time, strictly FIFO**: queue
   five files in quick succession and they run one after another while the
   dashboard shows "processing…" and polls for status.

### Processing pipeline

1. *Process* click → `POST /api/receipts/{id}/process` marks the receipt
   `queued` and dispatches a `ProcessReceipt` job (a receipt already queued
   or processing is not queued twice).
2. The worker picks the job, sets status `processing`, and extracts raw
   text: **PDF → `pdftotext`** (no OCR needed), **JPG/PNG → `tesseract`**
   (`eng+pol`).
3. The text goes to Ollama (`/api/generate`, `format: json`) with a prompt
   asking for contractor (name/address/NIP), line items (name, quantity,
   unit price, value) and payment (amount, currency, method, date).
4. The model output is normalized into that exact schema, stored as JSON on
   the receipt, and written into the normalized tables (`contractors` are
   reused by NIP, `invoices`, `invoice_items`, `payments`). Status becomes
   `done` — or `error` if the file itself could not be read. If extraction
   fails part-way (Ollama down, invalid output, empty OCR text), fields are
   `null` and `error_message` explains why.

### Data model

- `users` — username (unique), password (bcrypt via Laravel's hashed cast)
- `receipts` — uploaded file metadata: owner, original filename, stored
  path, MIME type, status (`uploaded → queued → processing → done|error`),
  extracted JSON, error message. Files live on disk in `data/uploads/`
  under random names — never inside SQLite.
- `contractors` — name, address, NIP (deduplicated per user by NIP)
- `invoices` — links receipt + contractor; date, total, currency
- `invoice_items` — name, quantity, unit price, value
- `payments` — amount, currency, method, date
- `jobs` / `sessions` — Laravel queue and session tables

### Security

- Passwords hashed with bcrypt (Laravel's `hashed` cast).
- Session-based authentication with CSRF protection on all mutating
  requests (`X-CSRF-TOKEN` header, HttpOnly session cookie, session id
  regenerated on login).
- Every receipt/invoice query is scoped to the authenticated user — users
  can never see, process, or delete each other's data (covered by tests).
- Uploads validated by extension **and** actual file content; stored under
  random names; never executed or served back.
- OCR commands run via Symfony Process with argument arrays (no shell
  interpolation).

## REST API

Interactive documentation: **http://localhost:8080/api/docs** (Swagger UI,
spec in [`public/openapi.yaml`](public/openapi.yaml)).

| Method   | Endpoint                     | Description                             |
| -------- | ---------------------------- | --------------------------------------- |
| `POST`   | `/api/register`              | Create account `{username, password}`   |
| `POST`   | `/api/login`                 | Log in (session cookie)                 |
| `POST`   | `/api/logout`                | End the session                         |
| `GET`    | `/api/me`                    | Current user                            |
| `POST`   | `/api/receipts`              | Upload (multipart `file`: jpg/png/pdf)  |
| `GET`    | `/api/receipts`              | List your files                         |
| `GET`    | `/api/receipts/{id}`         | Retrieve one (incl. extracted data)     |
| `DELETE` | `/api/receipts/{id}`         | Delete file + metadata                  |
| `POST`   | `/api/receipts/{id}/process` | Queue for OCR + extraction (FIFO)       |
| `GET`    | `/api/receipts/{id}/status`  | Processing status                       |
| `GET`    | `/api/receipts/{id}/json`    | The extracted JSON                      |
| `GET`    | `/api/invoices`              | List invoices (+contractor/items/payments) |
| `POST`   | `/api/invoices`              | Create an invoice manually              |
| `GET`    | `/api/invoices/{id}`         | Retrieve one invoice                    |
| `PUT`    | `/api/invoices/{id}`         | Update an invoice                       |
| `DELETE` | `/api/invoices/{id}`         | Delete an invoice                       |

## Project layout

```
app/Http/Controllers/   Auth, Receipt, Invoice controllers
app/Jobs/               ProcessReceipt queue job
app/Models/             User, Receipt, Contractor, Invoice, InvoiceItem, Payment
app/Services/           TextExtractor (OCR), InvoiceDataExtractor (Ollama)
config/extraction.php   Ollama + tesseract configuration
database/migrations/    schema
public/                 static frontend assets + openapi.yaml
resources/views/        login, dashboard, Swagger pages
routes/web.php          pages + /api/* endpoints
samples/                sample invoice PDF to try
tests/Feature/          the test suite
docker/                 container entrypoint + php.ini
```
