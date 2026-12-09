# Forsa Job Board API

A RESTful API for a job board platform built with Laravel 12. Candidates browse and apply for jobs, companies post and manage listings, and admins manage platform skills.

---

## Features

- Sanctum token authentication with role-based access control
- Public job search with filters, pagination, and response caching
- Candidate profiles, skills, CV upload, and job applications
- Company management with job listing lifecycle (draft → published → closed)
- Application status workflow with activity logging
- Queued events and database notifications
- PDF CV scanning and protected download with access control
- Artisan commands and scheduled tasks
- Security headers on all responses
- Rate limiting on auth, public, and admin endpoints

---

## Technology Stack

| Component | Version |
|---|---|
| PHP | ^8.3 |
| Laravel | ^13.17 (Laravel 12 API) |
| MySQL | 8.x |
| Redis | 7.x (queue and cache) |
| Predis | ^3.8 |
| Laravel Sanctum | ^4.5 |

---

## Requirements

- PHP 8.3+ with extensions: `pdo_mysql`, `json`, `mbstring`, `openssl`, `fileinfo`
- Composer
- MySQL 8+
- Redis 7+

---

## Installation

```bash
git clone <repository-url> forsa
cd forsa
composer install
cp .env.example .env
php artisan key:generate
```

---

## Environment Setup

Edit `.env` with your local values:

```dotenv
APP_NAME=Forsa
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=forsa
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=redis
CACHE_STORE=redis

REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379

FILESYSTEM_DISK=local
```

---

## Database Setup

```bash
php artisan migrate
```

To seed initial data (optional):

```bash
php artisan db:seed
```

---

## Running the Application

```bash
php artisan serve
```

The API is available at `http://localhost:8000/api/v1`.

---

## Running the Queue Worker

```bash
php artisan queue:work
```

Notifications and event listeners are queued. The worker must be running to process them.

> **Note:** Redis must be running. If Redis is unavailable at runtime, change `QUEUE_CONNECTION=sync` and `CACHE_STORE=array` in `.env` for local development without Redis.

---

## Scheduler Setup

Register the scheduler cron on the server:

```
* * * * * cd /path/to/forsa && php artisan schedule:run >> /dev/null 2>&1
```

During local development:

```bash
php artisan schedule:work
```

---

## Artisan Commands

| Command | Description |
|---|---|
| `php artisan jobs:expire` | Marks published jobs with past deadlines as expired |
| `php artisan companies:weekly-summary` | Sends weekly application summaries to company members |

---

## Authentication

The API uses Laravel Sanctum token authentication.

**Register** (candidates only):

```
POST /api/v1/auth/register
```

**Login:**

```
POST /api/v1/auth/login
```

Returns a bearer token. Include it in subsequent requests:

```
Authorization: Bearer <token>
```

---

## Roles and Permissions

| Role | Capabilities |
|---|---|
| `candidate` | Profile, skills, CV, job applications |
| `company` | Company profile, job listings, application management |
| `admin` | Skill management |

Registration always assigns the `candidate` role. Company and admin accounts are created separately.

---

## Running Tests

```bash
php artisan test
```

The test suite uses a dedicated MySQL database (`forsa_test`). Configure it in `phpunit.xml`. Tests do not require Redis — the test environment uses the `sync` queue and `array` cache.

**Last verified result:** 201 tests, 494 assertions, all passing.

---

## Code Coverage

Coverage measurement requires Xdebug or PCOV. Neither is available in the current environment. To enable:

```bash
# Install PCOV (Linux/WSL)
pecl install pcov
# Then run:
php artisan test --coverage --min=75
```

---

## Project Structure

```
app/
  Console/Commands/     Artisan commands
  Contracts/            Interfaces (FileScannerInterface)
  Enums/                Backed string enums
  Events/               ApplicationCreated, ApplicationStatusChanged
  Exceptions/           Custom exceptions
  Http/
    Controllers/        Route controllers (grouped by role)
    Middleware/         CheckRole, SecurityHeaders
    Requests/           Form request validation
    Resources/          API resources
  Listeners/            Event listeners
  Models/               Eloquent models
  Notifications/        Database notifications
  Observers/            JobListingObserver
  Providers/            AppServiceProvider
  Scopes/               PublicJobScope
  Services/             ApplicationService, JobCache, PdfFileScanner
database/
  migrations/
routes/
  api.php               All API routes
  console.php           Artisan route commands
tests/
  Feature/              HTTP integration tests
  Unit/                 Service and logic unit tests
```

---

## License

MIT
