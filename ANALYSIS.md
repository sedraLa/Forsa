# Forsa Job Board API — System Analysis

---

## System Overview

Forsa is an API-only job board platform. Candidates search for jobs and submit applications. Companies post job listings and review incoming applications. Admins manage the global skills taxonomy. There are no frontend pages — all interaction is through the REST API.

---

## User Roles

| Role | Description |
|---|---|
| `candidate` | Registers, manages their own profile and skills, uploads a CV, applies for jobs, and can withdraw applications |
| `company` | Creates and manages companies, posts job listings, and manages application statuses |
| `admin` | Creates, updates, and deletes skills used across the platform |

Registration via `POST /api/v1/auth/register` always assigns the `candidate` role. The server enforces this regardless of any `role` field in the request body.

---

## Main Entities

### Users
Hold authentication credentials and a role. Each user has exactly one role. Candidates have a `CandidateProfile`. Company users belong to one or more companies through the `company_user` pivot, which records their `membership_role` (owner or hr).

### Companies
A company has a name, city, description, website, and a verification status (pending / verified / rejected). Verification is managed by admins and not exposed through self-service endpoints. Each company has many `JobListings` and many `Users`.

### JobListings
Belong to a Company. Have a lifecycle: `draft → published → closed`. A published job can also become `expired` when its `application_deadline` passes (set automatically by the scheduler). The `slug` is generated from the title on creation by the `JobListingObserver`, guaranteed unique.

### Skills
A global list managed by admins. Candidates attach skills to their profile through the `candidate_skill` pivot. Jobs have required skills through the `job_skill` pivot.

### Applications
A candidate submits one application per job. The unique constraint on `(job_listing_id, candidate_profile_id)` enforces this at the database level. Applications move through a status workflow.

### Attachments
A polymorphic table storing file metadata. Currently used for CV files attached to `CandidateProfile`. The file content is stored on the `local` disk under `storage/app/private`. Paths and disk names are never exposed through the API.

### ActivityLog
Records status changes on applications. Each log captures `causer_id`, the subject polymorphically, the event name, and the old and new values as JSON.

---

## Database Relationships

```
User ──────────────────────────── CandidateProfile
  │                                     │
  │ belongs_to_many (company_user)      │ has_many
  │                                     │
Company ─── has_many ─── JobListing ──── Application ◄── belongs_to ── CandidateProfile
                              │
                       belongs_to_many (job_skill)
                              │
                            Skill ◄── belongs_to_many (candidate_skill) ── CandidateProfile
```

---

## Business Rules

**Registration:** Always creates a `candidate` account. Role escalation through registration is impossible.

**Job visibility:** Only `published` jobs with a future (or absent) `application_deadline` are visible to public requests. The `PublicJobScope` global scope enforces this. Company management endpoints explicitly bypass it using `withoutGlobalScope(PublicJobScope::class)`.

**Job status transitions:**
- A draft job can be published (`PATCH /publish`), which sets `published_at`.
- A published job can be closed (`PATCH /close`).
- A published job with a past `application_deadline` is set to `expired` by the `jobs:expire` scheduler command.
- Closed and expired jobs cannot be published again.
- Status is never accepted from request input on update endpoints.

**Application rules:**
- Only candidates with a `CandidateProfile` can apply.
- Only published, deadline-valid jobs can receive applications.
- One application per candidate per job (enforced by DB unique constraint).
- Duplicate attempts return HTTP 409.

**Application status transitions:**

| From | Allowed next statuses (company) |
|---|---|
| submitted | reviewing, rejected |
| reviewing | interview, accepted, rejected |
| interview | accepted, rejected |
| accepted | — (terminal) |
| rejected | — (terminal) |
| withdrawn | — (terminal) |

Companies can only set: `reviewing`, `interview`, `accepted`, `rejected`.  
Candidates can only withdraw (sets status to `withdrawn`) from `submitted`, `reviewing`, or `interview`.

**Company membership:** Both `owner` and `hr` members can manage job listings and applications. Verification fields (`verification_status`, `verified_at`, `verified_by`) are excluded from `$fillable` on the Company model and cannot be changed through any company-facing endpoint.

---

## CV Upload and Access Security

Upload is restricted to `role:candidate`. The file passes two layers of validation:

1. Laravel's `mimes:pdf` and `max:5120` rules (content-based MIME, 5 MB maximum).
2. `PdfFileScanner` checks the file's magic bytes for `%PDF`, rejects known executable headers (`MZ`, `\x7fELF`, shebangs, `<?php`), and confirms the MIME type via `finfo`.

Files are stored on the `local` disk with a UUID filename under `cvs/`. The original name, MIME type, and size are stored in the `attachments` table. The path and disk name are never returned to clients.

**Download access rules (`GET /api/v1/candidate/cv`):**

| Who | Condition | Access |
|---|---|---|
| Candidate (self) | No `profile_id` param | Own CV only |
| Admin | Any `profile_id` | Always granted |
| Company user | `profile_id` provided | Only if the candidate has an application to a job owned by the user's company |

---

## Events, Listeners, and Notifications

### Events
| Event | Dispatched when |
|---|---|
| `ApplicationCreated` | Candidate submits successfully, after DB commit |
| `ApplicationStatusChanged` | Company changes status or candidate withdraws, after DB commit |

Events are dispatched via `DB::afterCommit()` to avoid firing on rolled-back transactions.

### Listeners
| Listener | Event | Action |
|---|---|---|
| `SendNewApplicationNotification` | `ApplicationCreated` | Notifies all owner and HR members of the company |
| `SendApplicationStatusNotification` | `ApplicationStatusChanged` | Notifies the candidate only for `accepted` or `rejected` |

Both listeners implement `ShouldQueue`. Notifications are delivered through the `database` channel.

### Notifications
| Notification | Recipient | Trigger |
|---|---|---|
| `NewApplicationNotification` | Company owners and HR | New application submitted |
| `ApplicationStatusNotification` | Candidate | Status changed to accepted or rejected |
| `WeeklyCompanySummaryNotification` | Company owners and HR | Weekly scheduler command |

---

## Caching and Rate Limiting

### Job listing cache
`JobCache` uses a version key in the cache. All listing and detail cache keys include the current version. Calling `JobCache::invalidate()` increments the version, which makes all previously cached keys unreachable without deleting them. This cache is invalidated when:
- A job is created, updated, or deleted (via `JobListingObserver`).
- The `jobs:expire` command expires one or more jobs.

### Rate limiting
| Limiter name | Limit | Key | Routes |
|---|---|---|---|
| `login` | 5/min | IP + email | `POST /auth/login` |
| `register` | 10/min | IP | `POST /auth/register` |
| `public-jobs` | 60/min | IP | `GET /jobs`, `GET /jobs/{slug}` |
| `admin` | 30/min | user ID | Admin skill endpoints |
| `applications` | 10/min | user ID | `POST /jobs/{slug}/applications` |

---

## Scheduled Commands

| Command | Frequency | Purpose |
|---|---|---|
| `jobs:expire` | Daily | Marks published jobs with past deadlines as `expired`, invalidates cache |
| `companies:weekly-summary` | Mondays at 08:00 | Sends weekly application counts to company members |

Both use `withoutOverlapping()`. The scheduler is registered in `bootstrap/app.php` using Laravel 12's `->withSchedule()` method.

---

## Security Headers

The `SecurityHeaders` middleware is registered globally and adds the following headers to every response:

| Header | Value |
|---|---|
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), payment=()` |

`Content-Security-Policy` is not set — this is an API-only application returning JSON; CSP is not applicable.

---

## Design Decisions

**Global Scope bypass:** `PublicJobScope` is bypassed with `withoutGlobalScope()` only in company management controllers and the `JobListingObserver`. This is explicit and local — there is no broad use of `withoutGlobalScopes()`.

**No `$fillable` for protected fields on Application:** `status`, `job_listing_id`, and `candidate_profile_id` are set server-side only. This prevents mass-assignment vulnerabilities.

**Version-based cache invalidation:** A single cache increment key invalidates all listing and detail entries without needing wildcard deletes, which are unsupported by most cache drivers.

**Database notifications only:** No SMTP credentials are configured. All notifications use the `database` channel. This is intentional for the current environment and can be extended by adding channel configurations later.

**No Horizon:** Laravel Horizon requires `ext-pcntl` and `ext-posix`, which are Linux-only. This project is developed on Windows and those extensions are not available. The queue connection is configured for Redis; a standard `php artisan queue:work` process serves as the worker.

**Code coverage:** Neither Xdebug nor PCOV is installed in the development environment. Coverage was not measured. The test suite contains 201 tests with 494 assertions, all passing.
