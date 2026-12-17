# KU HOME API — Project Memory

## Project Summary
**KU HOME API** is a hotel management REST API for Kasetsart University (KU). It handles room bookings, payments, front-desk operations (check-in/check-out), housekeeping tasks, and room management. The API is consumed by a separate frontend client.

## Tech Stack
| Layer | Technology |
|---|---|
| Runtime | PHP 8.3+ |
| Framework | Laravel 13 |
| Auth | Laravel Sanctum 4 (token-based API auth) |
| Database | PostgreSQL (Supabase) — will migrate to organization server in future |
| Queue | `database` driver |
| Cache | `database` store |
| Session | `database` driver |
| Testing | PHPUnit 12 |
| Code Style | Laravel Pint |
| Frontend Assets | Vite (minimal, API-only project) |
| Dev Tools | Laravel Tinker, Laravel Pail (log streaming) |

## Development Commands
```bash
composer run setup     # Install deps, generate key, migrate, build assets
composer run dev       # Concurrent: serve, queue, pail logs, vite
composer run test      # Clear config + run PHPUnit tests
php artisan serve      # Start dev server only
```

## 📁 Project Structure

```
hotel/
├── app/
│   ├── Casts/
│   │   └── PgBoolean.php              # 🌟 Custom cast: PHP bool ↔ PostgreSQL boolean (strict typing fix)
│   ├── Console/Commands/
│   │   ├── CleanupExpiredDrafts.php   # Scheduled 02:00 — hard-delete expired draft bookings
│   │   ├── CleanupImages.php          # 🖼️ Scheduled 02:30 — sweep orphan slip files/rows + rejected retention
│   │   └── DailyRoomMaintenance.php   # Scheduled daily — cluster auto-assign (RoomAllocator) + flag dirty
│   ├── Http/
│   │   ├── Controllers/Api/V1/        # All controllers (REST API, /api/v1/)
│   │   │   ├── AuthController.php     # login, register, logout
│   │   │   ├── UserController.php     # user CRUD, profile, verification
│   │   │   ├── BookingController.php  # booking CRUD, status transitions, room assignment (RoomAllocator)
│   │   │   ├── RoomController.php     # rooms & room types listing, availability
│   │   │   ├── PaymentController.php  # ❄️ FROZEN webhook (410), requestPayment (admin, walk-in cash)
│   │   │   ├── FrontDeskController.php# walk-in bookings, check-in/out, record payments (🧹 checkout creates typed task)
│   │   │   ├── DashboardController.php# 🧹 housekeeping dashboard (Phase A: listTasks/createTask/assignTask/acceptTask/updateStatus)
│   │   │   ├── AddonRateController.php
│   │   │   ├── ImageController.php    # 🖼️ serve image file ผ่าน signed URL (images.file)
│   │   │   └── MockController.php     # 🚧 DRAFT / TESTING — mock availability-ranges สำหรับ frontend
│   │   ├── Middleware/
│   │   │   └── CheckRole.php          # role-based authorization (user.role vs allowed roles)
│   │   └── Requests/                  # 24 Form Requests (Store*/Update* per model)
│   ├── Models/                        # 13 Eloquent models (most use UUID via HasUuids)
│   │   ├── User.php                   # UUID PK, role field, status (active|inactive)
│   │   ├── Booking.php                # UUID, confirmation (atomic counter), PgBoolean is_paid
│   │   ├── BookingRoom.php            # 🌟 check_in/out + guests JSON + BR-level state machine + bed_preference
│   │   ├── Room.php                   # transitionStatusTo() + topology (floor/side/pos/bed_type)
│   │   ├── RoomType.php               # PgBoolean extra_bed_enabled
│   │   ├── Payment.php                # 🔓 unfrozen (19/08/26 ลบ payment_method) — integer amount (integer baht, 11/09/26)
│   │   ├── Receipt.php                # ❄️ legacy (frozen 24/07/26) — integer amount, atomic receipt_no
│   │   ├── BookingConfirmation.php    # 🌟 NEW (24/07/26): payment proof table, state machine pending→verified|rejected
│   │   ├── Addon.php / AddonRate.php  # 🌟 AddonRate = server-side price lookup
│   │   ├── HousekeepingTask.php / HousekeepingPhoto.php # 🧹 Phase A: task state machine + types
│   │   ├── StockInventory.php         # 🧹 Phase A: master stock (replaces HousekeepingInventory)
│   │   └── Image.php                  # 🖼️ (19/08/26) ระบบรูปจริงจัง: morph + private disk + signed URL 15 นาที + auto-delete-file
│   ├── Services/
│   │   └── RoomAllocator/             # 🏨 Phase 4 (14/07/26): v3 Walking Distance cluster algorithm
│   │       ├── RoomAllocator.php      # ⭐ Entry: allocate(Collection $brs) → AllocationResult
│   │       ├── Topology.php           # globalPos() + walkingDist() — port จาก playground
│   │       ├── Weights.php            # value object โหลดจาก config/allocation.php
│   │       ├── CostCalculator.php     # cost() (guide) + walkCost() (🏆 Final Judge Σ pairwise)
│   │       ├── BipartiteMatcher.php   # Kuhn's algorithm (slot ↔ room position)
│   │       ├── BookingPriority.php    # เรียง queue: Suite → X09 → BedPref → Most rooms → Checkout
│   │       ├── X09Seeder.php          # pin Deluxe 3-bed (builtin≥2) ถ้า booking ต้องการ extra bed
│   │       ├── Dto/                   # RoomDto, BookingRequestDto, AllocationResult
│   │       └── Algorithms/            # Algorithm interface + A/C/D/FF + HybridPlus (EA = production)
│   └── Providers/AppServiceProvider.php  # 🏨 Phase 5 binding: RoomAllocator + Weights (fixed 15/07/26)
├── routes/
│   ├── api.php                        # 🎯 All REST routes (/api/v1/, public/auth/admin groups)
│   ├── console.php                    # Scheduled commands (DailyRoomMaintenance)
│   └── web.php
├── database/
│   ├── migrations/                    # 26 migrations (UUID PKs, PgBoolean, atomic sequences, topology)
│   │   ├── 2026_06_04_043100_create_booking_sequences_table.php  # confirmation counter
│   │   ├── 2026_06_04_150000_create_receipt_sequences_table.php  # receipt counter
│   │   ├── 2026_06_18_150000_move_guests_to_booking_rooms.php    # 🌟 refactor
│   │   ├── 2026_06_19_110000_create_addon_rates_table.php        # 🌟 server-side pricing
│   │   ├── 2026_07_03_000000_drop_children_from_bookings_table.php
│   │   ├── 2026_07_13_105530_add_topology_to_rooms_table.php           # 🏨 floor/side/pos/bed_type
│   │   └── 2026_07_13_105531_add_bed_preference_to_booking_rooms_table.php # 🏨 king_size|any (rename 27/08/26)
│   ├── seeders/                       # DatabaseSeeder, RoomSeeder (100 rooms), UserSeeder, AddonRateSeeder
│   └── factories/UserFactory.php
├── tests/
│   ├── TestCase.php                   # Base: actingAsAdmin(), actingAsUser(), createAdmin()
│   ├── Feature/                       # 8 files — HTTP integration (SQLite in-memory + RefreshDatabase)
│   │   ├── AuthTest.php (9)           #  BookingTest.php (14)   FrontDeskTest.php (8)
│   │   ├── PaymentTest.php (4)        #  RoomTest.php (9)       RouteProtectionTest.php (20)
│   │   └── UserTest.php (6)
│   └── Unit/                          # state machine + algorithm coverage
│       ├── BookingStateTest.php (23)  #  all transitions + role restrictions
│       ├── RoomStateTest.php (23)     #  all transitions + edge cases
│       └── RoomAllocator/             # 🏨 Phase 6: algorithm tests (33 tests, 50 assertions)
│           ├── TopologyTest.php (12)           # globalPos + walkingDist (pure unit)
│           ├── CostCalculatorTest.php (13)     # cost + walkCost + breakdown (pure unit)
│           └── RoomAllocatorIntegrationTest.php (8) # end-to-end allocate() via DB
├── docs/                              # 📚 Documentation & interactive tools
│   ├── api_guide.md                   # API reference (state machines, enums, validation)
│   ├── database-er.md                 # ER diagram
│   ├── project-status.md              # 📊 % complete per module (overall ~75%)
│   ├── playground.md                  # 🎮 AI agent guide for room-algorithm playground
│   ├── plan_for_test.md               # Plan: preset cases + metrics (✅ done)
│   ├── room-algorithm-playground.html # 🎮 Single-file interactive algorithm tester (A-I)
│   ├── room-algorithm-explainer.html  # Reference doc for algorithms A-E
│   ├── algo_test/                     # 🏨 v3 playground (Walking Distance Final Judge)
│   │   ├── room-algorithm-playground-eav3.html        # final algorithm (EA = Hybrid+)
│   │   └── room-algorithm-flow-explained.md           # 📐 Paper อธิบาย flow + math
│   ├── test-presets.cjs               # 🧪 node vm test harness (153 runs, 11 assertions)
│   ├── _extracted.js                  # extracted JS from playground (analyze)
│   └── API Bin v2 (KU HOME API).xlsx  # API collection export
├── process/                           # Monthly Process Reports (DD_M_YY.md, every 16th)
├── test_scripts/                      # Manual API test scripts (php, run from root)
│   ├── api_guide.php                  # 🔗 Full lifecycle test (recommended)
│   ├── api_test_chain.php             # 10-phase chained integration test
│   ├── test_get_bookings.php          # quick GET /bookings
│   └── quick_test.php                 # set admin role + list users
├── config/                            # Laravel config (auth, sanctum, database, cors, queue, ...)
│   └── allocation.php                 # 🏨 Phase 3: weights + caps (env-tunable)
├── cline.md                           # 📖 This file — project memory for AI agents
├── plan_re_booking.md / plan_re_booking_final.md  # booking refactor plans (used)
├── composer.json                      # PHP 8.3, Laravel 13, Sanctum 4, Pint, Pail
├── package.json                       # Vite (minimal — API-only project)
└── phpunit.xml                        # SQLite in-memory test config
```

### Key Conventions in Structure
- **Controllers**: all under `App\Http\Controllers\Api\V1\` (REST `/api/v1/` prefix)
- **No API Resources/Transformers**: Models returned directly (no wrapper class)
- **No Policy classes**: Authorization via `CheckRole` middleware only
- **UUID everywhere**: Most models use `HasUuids` trait (string PK, `$incrementing=false`)
- **Boolean columns**: Use `PgBoolean` cast (NOT PHP `true`/`false` directly — PostgreSQL strict typing)
- **Throttle**: `5,1` on login/booking; `10,1` on lookup routes
- **Th-file tools**: `docs/room-algorithm-playground.html` + `docs/algo_test/` are single-file HTML+CSS+JS (algorithm R&D)
- **Service layer**: `app/Services/RoomAllocator/` is the first service namespace (Phase 4, 14/07/26) — pure classes, no container binding, invoked via `app(...)`

## 📊 Project Status Report

> ไฟล์รายงานภาพรวมโปรเจกต์เป็น % — ลงรายละเอียดทั้ง 14 โมดูล + Priority Roadmap + Weighted Average

- **ไฟล์:** `docs/project-status.md`
- **Last Updated:** 2026-06-29
- **Overall:** ~75% complete, ~60% production-ready

| Module | % |
|---|---|
| 🔐 Auth/Login | 70% (ยังไม่เชื่อม KU/Google SSO) |
| 👤 User CRUD | 100% |
| 🛏️ Room & RoomType | 100% |
| 📅 Booking CRUD | 95% |
| 🚶 Front Desk | 100% |
| 💳 Payment | **30%** (🔴 ยังไม่มี gateway + HMAC) |
| 🧾 Receipt | **30%** (🔴 design ยังไม่ final) |
| 🧹 Housekeeping | **90%** (✅ Phase A refactor done — Phase B WebSocket เหลือ) |
| ➕ Addon & AddonRate | 95% |
| 🖼️ Image System | **90%** (✅ 19/08/26: private disk + `images` table + signed URL — ใช้กับสลิปแล้ว · เหลือ: ไม่มี generic upload endpoint โดยตั้งใจ) |
| 🎟️ Discount | 20% (🚧 draft) |

---

## Architecture Overview

### API Versioning
All API routes are prefixed with `/api/v1/`. Defined in `routes/api.php`.

### Standardized API Response Format
All endpoints use consistent JSON format:
```json
// Success
{ "status": "success", "message": "...", ...relevant_fields }

// Error
{ "status": "error", "message": "..." }
```
No `data` wrapper — resources are returned directly at top level (e.g., `booking`, `rooms`, `user`).

### Authentication & Authorization
- **Auth**: Laravel Sanctum (bearer token). Login returns a token used in `Authorization: Bearer <token>` header.
- **Role Middleware**: `CheckRole` middleware (`app/Http/Middleware/CheckRole.php`) checks `user->role` against allowed roles.
- **Roles**: `user`, `guest`, `ku_member`, `staff`, `admin`, `housekeeping`, `system`
- **Login Rate Limit**: `throttle:5,1` (5 requests per minute)

### Route Groups
| Group | Auth | Middleware | Key Operations |
|---|---|---|---|
| Public | None | — | Login, register, room availability, room types, payment webhook |
| Authenticated | `auth:sanctum` | — | Logout, view own bookings, create booking, user profile, discount validation |
| Admin | `auth:sanctum` | `role:admin` | User CRUD, booking status management, room status management, payment requests, housekeeping tasks, front-desk operations |

### Draft / Testing Routes (🚧)
These routes exist but are **not for production use**:
- `POST /bookings/validate-discount` — Discount system incomplete (only `WELCOME10`)

> 🖼️ **(19/08/26)**: `POST /upload-image` (draft, unauthenticated) ถูกถอดออก — แทนด้วยระบบรูปจริง (ไฟล์บน private disk + `images` table + `GET /images/{id}/file` signed URL)

> 🌟 **Refactor (18/06/26)**: Removed `POST /bookings/lookup` and `POST /bookings/{id}/request-payment` — non-member/guest access disabled. All users must login.

### Controllers (all in `App\Http\Controllers\Api\V1\`)
- `AuthController` — login, register, logout
- `UserController` — user CRUD, profile, verification (Eloquent-based)
- `BookingController` — booking CRUD, status transitions, room assignment
- `RoomController` — rooms & room types listing, availability, per-day availability calendar, status updates
- `PaymentController` — ❄️ webhook frozen (410), requestPayment (admin walk-in)
- `FrontDeskController` — walk-in bookings, check-in, check-out, record payments
- `ImageController` — 🖼️ (19/08/26) serve image file ผ่าน signed URL · 🔐 (26/10/26) เพิ่ม `auth:sanctum` + ownership check (เจ้าของรูปตาม imageable / admin — ดูหัวข้อ "ระบบรูปจริงจัง") + exempt RequireJsonAccept
- `DashboardController` — housekeeping dashboard (cleaning tasks, status updates)

### Request Validation
Form Requests are used for validation, located in `app/Http/Requests/`. Pattern: `Store{Model}Request` / `Update{Model}Request`.

## Domain Models

### Entity Relationship Map
```
User ──1:N──> Booking
User ──1:N──> HousekeepingTask (assigned_to)
User ──1:N──> Payment (received_by)

Booking ──1:N──> BookingRoom
Booking ──1:N──> Payment
Booking ──1:N──> Receipt

BookingRoom ──N:1──> RoomType    (เลือกประเภทห้องตอนจอง)
BookingRoom ──N:1──> Room        (nullable — assign เลขห้องตอน check-in)
BookingRoom ──1:1──> Addon       (addon ผูกกับแต่ละ booking room line)
BookingRoom ──1:N──> Guests      (🌟 เก็บใน JSON column `guests` — รองรับหลายคนต่อห้อง)

AddonRate                     (🌟 default prices แยกตาราง — server-side lookup, ไม่ trust client)

Room ──N:1──> RoomType
Room ──1:N──> HousekeepingTask
Room ──1:N──> BookingRoom

Payment ──N:1──> User (receiver)
Payment ──1:N──> Receipt

Receipt ──N:1──> Booking
Receipt ──N:1──> Payment

HousekeepingTask ──N:1──> Room
HousekeepingTask ──N:1──> User (assigned_to)
HousekeepingTask ──1:N──> HousekeepingPhoto
HousekeepingTask ──1:N──> HousekeepingInventory

Image ── polymorphic (imageable_type + imageable_id) 🚧 DRAFT
```

### Key Models

#### User (`app/Models/User.php`)
- **Primary Key**: UUID (`$incrementing = false`, `$keyType = 'string'`)
- **Fillable**: name, email, password, role, title, phone, nationality, auth_provider (`status` จงใจไม่ fillable — ดูหัวข้อ "🔐 User status")
- **Casts**: password→hashed

#### Booking (`app/Models/Booking.php`)
- **Primary Key**: UUID (HasUuids trait)
- **Fillable**: user_id, confirmation, source, status, total_amount, is_paid, payment_deadline
- **Casts**: total_amount→integer, is_paid→**PgBoolean** (🌟 Fix 03/07/26 — PostgreSQL strict typing), payment_deadline→datetime
- **Status Field**: string, managed by `transitionStatus()` state machine
- **Relationships**: user (BelongsTo), bookingRooms (HasMany), payments (HasMany), receipts (HasMany)
- **Confirmation**: Generated via `generateUniqueConfirmation()` — atomic counter with `booking_sequences` table (format: `YYYYMM-XXXXX`)
- **Accessors**: `primary_guest_name` — resolves the first guest name from `bookingRooms.guests` JSON (fallback: user name or "Customer")
- 🌟 **Refactor (25/06/26)**: `check_in`/`check_out` moved to `booking_rooms` (each room has its own dates). Booking is a pure container tracking payment/admin flow only.
- 🌟 **Refactor (18/06/26)**: Guest fields (guest_title, guest_name, guest_email, guest_phone, guest_nationality, is_ku_member, children) moved to `booking_rooms`. Booking now only tracks **who booked** via `user_id`.

#### BookingRoom (`app/Models/BookingRoom.php`)
- **Primary Key**: UUID (HasUuids trait)
- **Fillable**: booking_id, room_type_id, room_id (nullable — assign at check-in), check_in, check_out, guests (JSON), children, status, bed_preference (🏨 king_size|any — rename 27/08/26, เดิม twin)
- **Casts**: check_in→date, check_out→date, guests→array, children→integer
- **Status Field**: string, managed by `transitionStatus()` BR-level state machine (draft→confirmed→checked_in→checked_out/no_show)
- **Relationships**: booking (BelongsTo), roomType (BelongsTo), room (BelongsTo), addon (HasOne)
- 🌟 **Refactor (25/06/26)**: `check_in`/`check_out` + `status` now live here (BR-level state machine). Each room can have different dates within the same booking.
- 🏨 **Phase 1 (13/07/26)**: เพิ่ม `bed_preference` ('twin' | null=any) — hard constraint ใน RoomAllocator (ไม่ใช่ soft cost) · 🌟 **Rename (27/08/26)**: ค่าที่ request ได้เปลี่ยนเป็น 'king_size' | null=any

#### Room (`app/Models/Room.php`)
- **Primary Key**: UUID
- **Status Field**: string (all lowercase), managed by `transitionStatusTo()` state machine
- **Fillable**: room_type_id, room_number, status, builtin_extra_beds, status_updated_at, status_updated_by, **floor, side, pos, bed_type** (🏨 Phase 1, 13/07/26)
- **Casts**: status_updated_at→datetime, builtin_extra_beds→integer (🌟 Fix 03/07/26)
- **Topology** (🏨 Phase 1): `floor` (5-9), `side` (V1/V2A/V2B), `pos` (within side), `bed_type` (twin|king_size — king_size = ชั้น 8 ทุกห้อง + Suite ({f}07, {f}18) ทุกชั้น 🛏️ 02/12/26; 🌟 rename 27/08/26 เดิม double|twin)
- **Relationships**: roomType (BelongsTo), bookingRooms (HasMany), housekeepingTasks (HasMany)

#### RoomType (`app/Models/RoomType.php`)
- **Primary Key**: UUID
- **Casts**: extra_bed_enabled→**PgBoolean**, max_guests→integer, max_extra_beds→integer, extra_bed_price→integer, rate_daily_general→integer (🌟 Fix 03/07/26)

#### Payment (`app/Models/Payment.php`)
- **Primary Key**: UUID (HasUuids trait)
- **Fillable**: booking_id, amount, status, reference_number, received_by (🌟 19/08/26: ลบ payment_method)
- **Casts**: amount→integer บาทล้วน (💰 11/09/26 satang→baht; legacy #30 Fixed)
- **Relationships**: booking (BelongsTo), receiver (BelongsTo User via received_by), receipts (HasMany)

#### Receipt (`app/Models/Receipt.php`)
- **Primary Key**: UUID (HasUuids trait)
- **Fillable**: receipt_no, booking_id, payment_id, amount, billing_name, billing_address
- **Casts**: amount→integer บาทล้วน (💰 11/09/26 satang→baht; legacy #30 Fixed)
  
## State Machines

### Booking Status Flow (Container — 🌟 Refactor 25/08/26: เพิ่ม pending และ verify_error)
```
draft ──> pending ──> paid ──> confirmed ──> complete
  │          │          ▲          ▲
  │          │          │          │
  │          └──> verify_error (admin reject สลิป)
  │                 │
  │                 └──> pending (user/guest/admin ส่งสลิปใหม่)
  │                     │          │
  └─────────────────────┘ (admin/system — เงินสดหน้าเคาน์เตอร์ / webhook อนาคต)
  └─────────────────────────────┘ (admin walk-in skips ไป confirmed เลย)

Role restrictions:
  draft → pending        : user, guest, admin (ส่งสลิป POST /bookings/{id}/confirm — mirror BookingConfirmation)
  draft → paid           : admin, system (front-desk เก็บเงินสด / webhook อนาคต — user ทำตรงๆ ไม่ได้อีกต่อไป)
  pending → paid         : admin only (verify สลิปผ่าน — set is_paid=true ตอนนี้)
  pending → verify_error : admin only (reject สลิป)
  verify_error → pending : user, guest, admin (ส่งสลิปใหม่)
  draft → confirmed      : admin only (walk-in — skips payment)
  paid → confirmed       : admin only
  confirmed → complete   : admin, system (auto when all BR finished)
```

**❌ ไม่มี `cancelled` แล้ว** — draft ที่หมดอายุจะถูก **hard delete** โดย `CleanupExpiredDrafts` command
**🧹 `pending` และ `verify_error` ที่หมด deadline ไม่ถูก cleanup ลบ** (ห้องยังถูก hold ไว้ตาม availability และรอ user ส่งสลิปใหม่)
**⚠️ `checked_in` / `checked_out` / `no_show` อยู่ที่ `BookingRoom` (BR-level state machine) ไม่ใช่ booking container**
**⚠️ `PUT /bookings/{id}/status` (admin — เดิม `PUT /bookings/update/{id}`) validation ยังเป็น `in:draft,paid,confirmed,complete`** — ไม่มี `pending` หรือ `verify_error` โดยตั้งใจ (เกิดจาก slip submission/rejection เท่านั้น)

### BookingRoom Status Flow (BR-level — 🌟 Refactor 25/06/26)
```
draft ──> confirmed ──> checked_in ──> checked_out
                 │
                 └──> no_show

Role restrictions (via FrontDeskController):
  confirmed → checked_in  : admin only
  checked_in → checked_out: admin only
  confirmed → no_show     : admin only
```

### Room Status Flow (all lowercase)
```
available ──> occupied ──> checkout_makeup ──> available (via housekeeping done)
    │              │
    │              └──> prep_checkin ──> available / dirty / occupied
    ├──> dirty ──> available / checkout_makeup
    ├──> maintenance ──> * (any status)
    └──> reserved_closed ──> * (any status)
```

Valid room statuses: `available`, `occupied`, `checkout_makeup`, `dirty`, `prep_checkin`, `maintenance`, `reserved_closed`

## Console Commands
- `DailyRoomMaintenance` (`app/Console/Commands/DailyRoomMaintenance.php`) — Scheduled daily. 🏨 **Phase 5 (14/07/26)**: เรียง bookings ตาม BookingPriority (Suite → X09 → Twin → Most rooms → Checkout) แล้วเรียก `RoomAllocator` (Hybrid+ v3 cluster) แทน first-available greedy แบบเดิม — booking ที่จัดยากได้สิทธิ์เลือกก่อน
- `CleanupExpiredDrafts` (`app/Console/Commands/CleanupExpiredDrafts.php`) — Scheduled daily at 02:00. Transitions expired draft bookings (past `payment_deadline`) to `deleted` via `system` role.

## Database
- **Current**: PostgreSQL (Supabase)
- **Future**: Organization's own server
- **Migrations**: 26 migrations covering all entities + topology + bed_preference
- **Seeders**: `DatabaseSeeder`, `RoomSeeder` (🏨 100 rooms: 5 floors × V1/V2A/V2B), `UserSeeder`, `AddonRateSeeder`
- **UUIDs**: Most models use UUID primary keys via `HasUuids` trait or manual `$incrementing = false`

## Monthly Process Reports (`process/`)

โฟลเดอร์ `process/` เก็บ **Monthly Process Report** — รายงานประจำเดือนที่บันทึกงานที่ทำ, issues ที่แก้, tests ที่ผ่าน
- **Schedule:** รายงานทุกวันที่ 16 ของเดือน หรือเมื่อมีการ update สำคัญ
- **Naming:** `DD_M_YY.md` (เช่น `16_5_26.md` = พฤษภาคม 2026, `16_6_26.md` = มิถุนายน 2026)
- **ดูเพิ่มเติม:** `process/README.md`

## Test Scripts (`test_scripts/`)

โฟลเดอร์รวมสคริปต์ทดสอบ API แบบ manual (ไม่ใช่ PHPUnit) — รันจาก **root directory** เท่านั้น

| ไฟล์ | ประเภท | รายละเอียด |
|---|---|---|
| `api_guide.php` | API Test | Full lifecycle: Seed → Booking → Payment → Confirm → Check-in → Check-out (auto cleanup) |
| `api_test_chain.php` | API Test | 10-phase chained integration test |
| `test_get_bookings.php` | API Test | Quick test: Login + GET /bookings |
| `quick_test.php` | DB Utility | Set user role to admin + list all users |
| `tinker_test.php` | Tinker Snippet | สำหรับ copy-paste ลง `php artisan tinker` |

```bash
php test_scripts/api_guide.php          # 🔗 Full Chain Guide (แนะนำ)
php test_scripts/api_test_chain.php     # 🔗 Chained Integration Test
php test_scripts/test_get_bookings.php  # 📋 Quick GET /bookings test
php test_scripts/quick_test.php         # 🔧 Set admin role + list users
```

> **หมายเหตุ**: `setup_test.php` ถูกลบแล้ว (ซ้ำกับ `quick_test.php`), `move_form_SB_plan.md` ลบแล้ว (ใช้เสร็จ), `api_bin_output.txt` อยู่ใน `.gitignore`

## Conventions
- **Language**: Code comments often in Thai with emoji markers
- **Error responses**: Some error messages are in Thai
- **API responses**: Standardized JSON format (`status`, `message`, + resource fields)
- **No `data` wrapper**: Resources returned at top level
- **No resources/transformers**: Models are returned directly (no API Resource classes)
- **No policy classes**: Authorization handled via `CheckRole` middleware only
- **No events/listeners**: Booking/Payment state changes are synchronous
- **Draft/testing methods**: Marked with `🚧 DRAFT / TESTING` comment prefix

## ✅ Refactor (2026-06-18): Booking Structure Overhaul

> **สรุปการเปลี่ยนแปลงครั้งใหญ่** — โครงสร้าง booking & booking room ถูก refactor ทั้งระบบ

### 🎯 การเปลี่ยนแปลงหลัก

1. **❌ Non-member/Guest access disabled** — `POST /bookings`, `POST /bookings/lookup`, `POST /bookings/{id}/request-payment` ถูกลบจาก public routes
   - `POST /bookings` ย้ายไป protected (`auth:sanctum`) — ทุกคนต้อง login ก่อนจอง
   - `lookupBooking()` และ `requestPaymentForGuest()` ใน `PaymentController` ถูกลบทิ้ง
   - Guest/non-member ไม่สามารถใช้งานระบบ booking ได้โดยตรงอีกต่อไป

2. **🚶 Walk-in ใช้ staff user** — `FrontDeskController::walkIn()` ไม่สร้าง guest user อีกต่อไป
   - ใช้ `verified_by` (staff/admin ID) เป็น `user_id` ของ booking
   - ข้อมูลผู้เข้าพักเก็บใน `booking_rooms.guests` (JSON) แทน
   - Payload ใหม่: `verified_by`, `room_id`, `nights`, `guests[]`, `children`

3. **👥 Guest data moved to `booking_rooms`** — รองรับผู้เข้าพักหลายคนต่อห้อง
   - ลบ columns: `guest_title`, `guest_name`, `guest_email`, `guest_phone`, `guest_nationality`, `is_ku_member`, `children` จาก `bookings` table
   - เพิ่ม columns: `guests` (JSON array), `children` ใน `booking_rooms` table
   - `Booking::primary_guest_name` accessor — ดึงชื่อแขกคนแรกจาก `bookingRooms.guests` JSON

### 📁 Files Changed

| Category | Files |
|---|---|
| Migration | `2026_06_18_150000_move_guests_to_booking_rooms.php` |
| Models | `Booking.php`, `BookingRoom.php` |
| Controllers | `BookingController.php`, `FrontDeskController.php`, `PaymentController.php` |
| Requests | `StoreBookingRequest.php`, `UpdateBookingRequest.php` |
| Routes | `routes/api.php` |
| Tests | `BookingTest.php`, `FrontDeskTest.php`, `PaymentTest.php`, `RouteProtectionTest.php` |

### 🗄️ Migration Required

⚠️ **ต้องรัน `php artisan migrate` หลังจาก pull code นี้** — migration จะ:
1. เพิ่ม `guests` (JSON) + `children` (integer) columns ใน `booking_rooms`
2. ย้ายข้อมูลเดิมจาก `bookings.guest_*` fields ไป `booking_rooms.guests` JSON
3. ลบ `guest_*` และ `children` columns ออกจาก `bookings`

### 🔄 Draft Prevention Logic

- **ก่อน**: ป้องกัน spam ด้วย `guest_email` (public route)
- **หลัง**: ป้องกัน spam ด้วย `user_id` (เพราะทุกคนต้อง login แล้ว)

---

## ✅ Scrutinize: Test Quality Hardening (2026-06-29)

> ตรวจสอบ test files ทั้งหมดเพื่อหา **false confidence** — tests ที่ assert แค่ status code 200 แต่ไม่เช็คว่าข้อมูลจริงๆ กลับมาถูกต้องไหม เสริม assertions ให้ตรวจจับ bugs ได้จริง

### 🎯 การเปลี่ยนแปลงหลัก

เสริม assertions ใน **8 weak tests** ให้ verify payload จริง ไม่ใช่แค่ status code:

| File | Test | เดิม (Weak) | ใหม่ (Hardened) |
|---|---|---|---|
| `BookingTest` | `test_authenticated_user_can_create_booking` | เช็คแค่ 201 + `booking_rooms.children` | + ตรวจ `total_amount` calculated server-side (3000), booking linkage, guests JSON content |
| `BookingTest` | `test_authenticated_user_can_get_own_bookings` | เช็คแค่ 200 | + ใส่ noise booking ของ user อื่น + ยืนยันว่า user เห็นแค่ booking ตัวเอง (no cross-user leak) |
| `RoomTest` | `test_anyone_can_list_rooms` | เช็คแค่ 200 | + ยืนยันว่า rooms ที่สร้าง ปรากฏในผลลัพธ์ |
| `RoomTest` | `test_anyone_can_list_room_types` | เช็คแค่ 200 | + ยืนยัน room type ที่สร้าง ปรากฏในผลลัพธ์ (UUID cast เป็น string ก่อนเปรียบเทียบ) |
| `RoomTest` | `test_anyone_can_check_availability` | เช็คแค่ 200 (ไม่มี parameters เลย!) | + ใส่ check_in/check_out + ยืนยัน available_rooms ≥ 1 |
| `PaymentTest` | (1 test) | *(เสริมใน session ก่อน)* | — |
| `UserTest` | (1 test) | *(เสริมใน session ก่อน)* | — |

### 🧪 Test Results (2026-06-29)

```
BookingTest:  12 passed (24 assertions)
RoomTest:      9 passed (18 assertions)
PaymentTest:   4 passed (7 assertions)
UserTest:      6 passed (11 assertions)
─────────────────────────────────────────
Total:        31 passed (60 assertions)
```

### 💡 Patterns Applied

1. **Negative noise tests** — ใส่ข้อมูลที่ต้องถูกกรองออก (เช่น booking ของ user อื่น) เพื่อยืนยันว่า logic filter ทำงานจริง
2. **Server-side calculation checks** — verify ว่า `total_amount` ถูกคำนวณที่ server ไม่ใช่ trust จาก client
3. **Payload content checks** — ไม่ใช่แค่ status code แต่ต้องเช็คว่าข้อมูลที่คาดหวังกลับมาจริงๆ
4. **UUID type safety** — cast เป็น string ก่อนเปรียบเทียบระหว่าง model object กับ JSON response

### 🔗 Related Session Work

- **FrontDeskController scrutinize** — ตรวจพบ bugs ใน walkIn flow (guest data linkage, amount calculation) และแก้ไขแล้ว

---

## ✅ Tested Changes (2026-06-05)

> การเปลี่ยนแปลงเหล่านี้ผ่าน automated test ทั้งหมดแล้ว — **121 tests, 164 assertions, 0 failures**

### Route Restructuring (`routes/api.php`) — ✅ Verified by RouteProtectionTest
- ย้าย `PUT /bookings/update/{id}` จาก Public → Admin group (`auth:sanctum` + `role:admin`)
- ย้าย `GET /bookings/search` จาก Public → Admin group (`auth:sanctum` + `role:admin`)
- ย้าย User CRUD routes เข้า `role:admin` middleware
- ย้าย `PUT /rooms/{id}/status` เข้า `role:admin` middleware
- ย้าย `POST /payments` เข้า `role:admin` middleware
- เพิ่ม `throttle:5,1` ให้ `POST /login` (เดิมไม่มี)
- เพิ่ม `throttle:5,1` ให้ `POST /bookings` (เดิมไม่มี — #6 fixed)
- เพิ่ม `throttle:10,1` ให้ `POST /bookings/lookup` (เดิมไม่มี)
- เพิ่ม `throttle:5,1` ให้ `POST /bookings/{id}/request-payment` (เดิมไม่มี)
- ~~**Bug fix**: Route `GET /bookings/search` ต้องอยู่ก่อน `GET /bookings/{id}`~~ → ❌ **ลบแล้ว**: merged เข้า `GET /bookings?term=` (see #14 fix)

### New Endpoints — ✅ Verified by BookingTest, PaymentTest
- **`POST /bookings/lookup`** — Guest ค้นหาบุ๊กกิ้งด้วย confirmation + email/phone
- **`POST /bookings/{id}/request-payment`** — Guest ขอลิงก์ชำระเงิน (email verification)

### Bug Fixes Found & Verified by Tests
- **`BookingController::updateStatus()`** — แก้ response key ซ้ำ: `'status'` → `'booking_status'`
- **`BookingController::store()`** — `guest_nationality` ส่ง `null` ทับ default → แก้ migration เป็น `nullable()`
- **`FrontDeskController::walkIn()`** — User.firstOrCreate ไม่มี `email` (NOT NULL) → เพิ่ม auto email
- **`FrontDeskController::walkIn()`** — BookingRoom.create ใส่ `room_price`, `subtotal` ซึ่งไม่มีใน schema → ลบออก
- **`FrontDeskController::recordPayment()`** — `$validated['reference_number']` undefined → เพิ่ม `?? null`
- **`UserController::update()`** — Role escalation vulnerability → user ไม่สามารถเปลี่ยน role ผ่าน profile update ได้แล้ว

### Test Suite (121 tests)
| File | Tests | Coverage |
|---|---|---|
| `tests/Unit/BookingStateTest` | 23 | Booking status state machine (all transitions + role restrictions) |
| `tests/Unit/RoomStateTest` | 23 | Room status state machine (all transitions + edge cases) |
| `tests/Feature/AuthTest` | 9 | Register, login, logout, me, 401 |
| `tests/Feature/BookingTest` | 14 | CRUD (auth required), search via `?term=`, validation, status transitions, draft prevention (by user_id), rate limiting |
| `tests/Feature/FrontDeskTest` | 8 | Walk-in, check-in (incl. draft rejection), check-out, full integration flow, record payment, room type mismatch |
| `tests/Feature/PaymentTest` | 4 | Payment request, webhook (removed guest email verification tests) |
| `tests/Feature/RoomTest` | 9 | List rooms/types, availability, status update + transitions, availability query consistency |
| `tests/Feature/RouteProtectionTest` | 20 | Public vs authenticated vs admin route access (added create_booking_requires_auth) |
| `tests/Feature/UserTest` | 6 | User CRUD, profile update, role escalation prevention |

### Base Test Infrastructure
- `tests/TestCase.php` — Base with `actingAsAdmin()`, `actingAsUser()`, `createAdmin()` helpers
- All tests use SQLite in-memory + `RefreshDatabase` trait

---

## ✅ Fixed Issues (สรุป)

> ปัญหาทั้งหมดนี้แก้ไขแล้วและผ่าน automated tests — 121 tests, 164 assertions, 0 failures

| # | ปัญหา | วันที่แก้ |
|---|---|---|
| #6 | Public booking routes ไม่มี rate limiting | 2026-06-04 |
| #8 | `Booking` model `$guarded = []` → เปลี่ยนเป็น `$fillable` | 2026-06-04 |
| #9 | `StoreBookingRequest` ยอมรับ server-only fields → ลบออก | 2026-06-04 |
| #10 | Confirmation number `rand()` collision → atomic counter | 2026-06-04 |
| #12 | ไม่มี test coverage → 118 tests | 2026-06-04 |
| #13 | `DailyRoomMaintenance` log สถานะผิด → เก็บ original status | 2026-06-04 |
| #14 | `bookingSearch` inconsistent → merged เข้า `getBookings()` | 2026-06-04 |
| #15 | Register allows admin role escalation → pick safe fields only | 2026-06-04 |
| #16 | Guest can spam draft bookings → เช็ค `guest_email` | 2026-06-04 |
| #11 | Booking list ไม่มี pagination → `paginate(15)` | 2026-06-04 |
| #22 | `DailyRoomMaintenance` ไม่มี schedule → มีอยู่แล้วใน `routes/console.php` | 2026-06-04 |
| #23 | Expired draft cleanup → สร้าง `CleanupExpiredDrafts` command + schedule | 2026-06-04 |
| #24 | `LIKE` wildcard abuse → escape `%` และ `_` | 2026-06-04 |
| #25 | Dead route `GET /bookings/addons` → ลบแล้ว | 2026-06-04 |
| #26 | Room state machine `occupied → prep_checkin` ขัดแย้งกับ flow document → เพิ่ม `occupied` เข้า allowed transitions | 2026-06-05 |
| #27 | Addon model `$guarded = []` → `$fillable` | 2026-06-05 |
| #28 | `requestPaymentForGuest()` OR logic อ่อนแอ → AND logic + บังคับ `guest_email` | 2026-06-05 |
| #29 | Webhook ไม่เช็ค `payment_deadline` → เพิ่ม deadline check | 2026-06-05 |
| #33 | `DB::raw('TRUE')` PostgreSQL-specific → `true` (portable) | 2026-06-05 → 🔄 **Reworked 03/07/26**: `true` พังบน PostgreSQL จริง (PDO ส่ง integer 0/1) → ใช้ **PgBoolean custom cast** แทน (ดู root cause fix) |
| #34 | `$totalGuests` dead code → ลบแล้ว | 2026-06-05 |
| #35 | Walk-in `guest_email` ไม่ unique → `walkin-{phone}@hotel.local` | 2026-06-05 |
| #17 | `Room` + `BookingRoom` `$guarded = []` → `$fillable` + Room เพิ่ม `HasUuids` | 2026-06-04 |
| #18 | `recordPayment` ไม่อัปเดต `is_paid` → แก้ + auto Receipt | 2026-06-04 |
| #19 | Receipt number `rand()` → atomic counter `receipt_sequences` | 2026-06-04 |
| #21 | `lookupBooking` OR brute-force → AND + บังคับ `guest_email` | 2026-06-04 |
| #31 | Room availability query inconsistent → `whereIn` ให้ตรงกับ booking logic | 2026-06-05 |
| #32 | `checkIn()` assign rooms ไม่ตรวจ room type → เพิ่ม validation | 2026-06-05 |
| #36 | `BookingController::updateStatus()` ดึง error code จาก exception โดยไม่ validate → `$statusCode = $e->getCode() ?: 500` | 2026-06-05 |
| #37 | `BookingController::createBooking()` ดึง error code จาก exception โดยไม่ validate → แยก business logic (422) จาก unexpected errors | 2026-06-05 |
| #38 | `PaymentController::webhook()` exception handler ไม่มี `DB::rollBack()` → เพิ่มแล้ว (เดิมมีอยู่แล้ว) | 2026-06-05 |
| #39 | `BookingController::createBooking()` `$e->getCode()` อาจ return invalid HTTP code → แยก 422 business logic จาก 500 server errors | 2026-06-05 |
| #40 | **Security**: Exception message รั่วใน error responses → ซ่อน message สำหรับ unexpected errors, คง message เฉพาะ business logic exceptions | 2026-06-05 |
| #41 | `Room` model redundant UUID config → ลบ `$incrementing`, `$keyType`, `$guarded` ที่ซ้ำซ้อนเพราะใช้ `HasUuids` trait แล้ว | 2026-06-05 |
| #30 | Payment/Receipt `amount` type mismatch → standardize เป็น `integer` (satang/cents) ทั้ง DB column + model cast + validation | 2026-06-05 |

---

## ✅ Whole-Project Scrutinize (2026-07-03)

> ตรวจสอบทั้งโปรเจกต์ด้วย `scrutinize` skill — วิเคราะห์ Models/Relations, Controllers/Logic, Requests/Seeders/Docs แบบ end-to-end พบและแก้ bugs **18 ข้อ** (H1 skipped — webhook เป็น mock)

### 🏆 Root Cause Fix: PostgreSQL Strict Boolean Typing

ระหว่างทำงานหนูค้นพบ root cause ที่ซ่อนอยู่: **PostgreSQL strict typing ไม่ยอมรับ integer 0/1 ใน boolean column** แต่ Eloquent `boolean` cast ส่ง PHP `false`/`true` ผ่าน PDO → กลายเป็น integer `0`/`1` → PostgreSQL ปฏิเสธ (Datatype mismatch)

- **ทางแก้เดิม**: `DB::raw('TRUE'/'FALSE')` หรือ string `'true'`/`'false'` กระจัดกระจาย → ไม่สวย และนักพัฒนาใหม่เผลอใช้ PHP bool แล้วพัง
- **ทางแก้ใหม่**: **`App\Casts\PgBoolean`** (Custom Cast class) — แปลง PHP bool ↔ SQL boolean literal อัตโนมัติ ทำงานได้ทั้ง PostgreSQL (strict) และ MySQL/SQLite (lenient)
- **Apply ครบทุก boolean column**: `is_paid`, `extra_bed_enabled`, `is_active` (`is_ku_member` drop 2026-09-08 · `ver` drop 2026-11-27)

> 🔒 **Re-litigation Freeze (03/08/26 — บันทึกตามคำสั่งนายท่าน):**
> เคย scrutinize + พยายามแก้ทางอื่นมาแล้ว แต่ **ไม่ work** → `PgBoolean` (emit `DB::raw('TRUE'/'FALSE')` ตอน write) คือ **final solution**.
> ทางเลือกที่ลองแล้วพังบน PostgreSQL จริง:
> - ใช้ plain PHP `true`/`false` ตรงๆ (PDO แปลงเป็น int `0`/`1` → PostgreSQL ปฏิเสธ)
> - ใช้ string `'true'`/`'false'` (type mismatch)
> - พึ่ง Eloquent built-in `boolean` cast (ตัวเดียวกันกับที่พัง)
>
> **ห้ามลอง "ปรับปรุง" หรือ "ทำให้ง่ายขึ้น" อีก** — ถ้านึกอยาก refactor แสดงว่ากำลังจะแกนำ bug กลับมา ปล่อยมันไว้แบบนี้ได้เลย

### 🔴 HIGH (5 ข้อ — แก้ครบ)

| Bug | การแก้ |
|-----|-------|
| **H2** orphan `bookings.children` column | migration ใหม่ `2026_07_03_drop_children_from_bookings_table` |
| **H3** `is_paid` write 2 วิธีไม่สอดคล้อง | unify ผ่าน Eloquent + PgBoolean |
| **H4** `StorePaymentRequest.booking_id` required-but-ignored | เปลี่ยนเป็น `sometimes` (front-desk ใช้ URL param) |
| **H5** payment pending ซ้ำ → orphan payments | guard reject ถ้ามี pending อยู่ (1 payment/booking) |
| **Root** PostgreSQL strict boolean | **PgBoolean custom cast** (ดูด้านบน) |

### 🟡 MEDIUM (4 ข้อ — แก้ครบ)

| Bug | การแก้ |
|-----|-------|
| **M1** Seeder ส่ง boolean เป็น string (`'false'`) | ใช้ PHP `false`/`true` จริง (PgBoolean จัดการ) — `RoomSeeder`, `AddonRateSeeder` |
| **M2** duplicate receipts (webhook ยิงซ้ำ) | idempotency guard `if (!Receipt::where('payment_id')->exists())` |
| **M3** webhook พังเมื่อ booking จ่ายแล้ว | guard `if ($booking->status === 'draft')` ก่อน transitionStatus |
| **M4** Dead validation (`status` field) | ลบออกจาก `StorePaymentRequest` + `UpdatePaymentRequest` |

### 🟢 LOW (5 ข้อ — แก้ครบ)

| Bug | การแก้ |
|-----|-------|
| **L1** Missing casts | `Room` (+datetime/integer), `HousekeepingTask` (+datetime×2), `RoomType` (+integer×4) |
| **L2** Missing inverse relationships | `Payment::receipts()`, `HousekeepingTask::room()/assignee()/photos()/inventories()`, `Room::housekeepingTasks()` |
| **L3** DashboardController set task status ตรงๆ | guard `if ($task->status === 'done') throw` |
| **L4** Defense-in-depth gap | `checkOut`/`markNoShow`/`recordPayment` เพิ่ม in-controller role check |
| **L5** ImageController unvalidated polymorphic fields | `StoreImageRequest` +`imageable_id`/`imageable_type` |

### 🧹 Dead Code
- **DC1**: ลบ dead import `UpdateBookingRequest` ใน `BookingController`

### 📄 Docs Drift (`docs/api_guide.md`)
- **D1**: State machine section — ลบ `cancelled`/`deleted` ให้ตรง `Booking::transitionStatus` + เพิ่ม BR-level state machine แยก
- **D2**: Receipt prefix `RCP-` → `REC-`
- **D3**: `payment_method` enum — ลบ `qr`/`other`
- **D4**: `amount` rule `min:1` → `min:0`
- **D5**: `password` rule — ลบ `confirmed`

### 🧪 Test Results (2026-07-03)
```
120 passed (206 assertions) — เพิ่มจาก 116 → +4 tests ใหม่
```
Tests ใหม่: `test_request_payment_rejects_when_pending_exists`, `test_receipt_idempotent_on_duplicate_webhook`, `test_webhook_does_not_crash_when_booking_already_paid`, `test_record_payment_without_body_booking_id`

---

## ✅ Room Allocation Algorithm Port (2026-07-14)

> **พอร์ต algorithm v3 (Walking Distance Final Judge) จาก playground เข้า backend** — แทนที่ first-available greedy แบบเดิมด้วย Hybrid+ (EA) cluster algorithm แบบ end-to-end พร้อมใช้งานจริง

### 🎯 การเปลี่ยนแปลงหลัก

เปลี่ยนวิธีจัดห้องจาก **"assign ทีละ BR แยกกัน"** (first-available greedy) → **"จัดห้องทั้ง booking เป็น cluster"** (ระยะเดินใกล้กันที่สุด) ตาม algorithm ใน `docs/algo_test/room-algorithm-playground-eav3.html`

| ส่วน | เดิม | ใหม่ |
|---|---|---|
| Algorithm | `BookingRoom::assignAvailableRoom()` (first-available greedy ทีละ BR) | `RoomAllocator::allocate()` (Hybrid+ = C+D+A+FF tie-breaker, ทั้ง booking) |
| Topology | ไม่มี (8 ห้อง 101-302) | `floor`/`side`/`pos`/`bed_type` columns + 100 ห้อง (5 ชั้น × V1/V2A/V2B) |
| Cost | ไม่มี (sort ตาม builtin_extra_beds) | `costFunction` (guide) + `walkCost` (🏆 Final Judge Σ pairwise) |
| bed_preference | ไม่มี | hard constraint (`twin` → ต้อง bed_type=twin เท่านั้น) |
| X09 priority | ไม่มี | pin Deluxe 3-bed ถ้า booking ต้องการ extra bed ก่อนรัน algo |

### 📐 Phase Breakdown

| Phase | ไฟล์ | สิ่งที่ทำ |
|---|---|---|
| **1. Schema** | 2 migrations ใหม่ | `rooms` +floor/side/pos/bed_type · `booking_rooms` +bed_preference |
| **2. Seeder** | `RoomSeeder.php` rewrite | 8 ห้อง → 100 ห้อง (5 ชั้น × 20) ตาม topology KU HOME |
| **3. Config** | `config/allocation.php` ใหม่ | weights (floor/side/pos/bed/walk) + caps ผ่าน `.env` |
| **4. Service** | `app/Services/RoomAllocator/` (16 ไฟล์ใหม่) | Topology, Weights, Dto, CostCalculator, BipartiteMatcher, BookingPriority, X09Seeder, 4 algorithms + HybridPlus + RoomAllocator |
| **5. Wire-up** | `BookingController` + `DailyRoomMaintenance` | เปลี่ยนจาก `assignAvailableRoom()` → `RoomAllocator::allocate()` |
| **6. Tests** | `tests/Unit/RoomAllocator/` (3 ไฟล์) | 33 tests: Topology (12) + CostCalculator (13) + Integration (8) |

### 🧠 Algorithm Overview (port จาก playground)

**4 algorithms + Hybrid+ tie-breaker (EA = production):**
- **A (Block Contiguous)** — หาห้องติดกันจริง + bipartite matching · ถ้าไม่เจอ → ok:false → ตัดออก
- **C (Coordinate + Cost)** — brute-force global min (n≤2 เสมอ · n=3 len≤80 · …) + multi-seed greedy fallback
- **D (Greedy Seed + Expand)** — seed + proximity expand (|Δfloor| + |ΔglobalPos|×0.5 + side penalty)
- **FF (Floor-First)** — edge seed + in-floor expand · overflow fallback ถ้าไม่มีชั้นจุครบ
- **EA (Hybrid+)** — รันทั้ง 4 → filter ok → เลือก min(walkCost) · tie → C ชนะ

**2 ชั้น cost:**
- `costFunction` (guide) — multi-dimension: floorSpread + sideMismatch + posSpread² + bedWaste + bedPrefPenalty
- `walkCost` (🏆 Final Judge) — Σ pairwise walking dist × w.walk + floor penalty · ใช้ rank ข้าม algorithm

### 🐛 Bug ที่แก้ระหว่าง port (สำคัญ!)

1. **Mass-assignment protection** — `Room` + `BookingRoom` model ไม่ได้ list topology columns ใน `$fillable` → algorithm ไม่เห็น floor/side/pos/bed_type ทั้งหมด → แก้โดยเพิ่มใน `$fillable`
2. **bed_preference เป็น hard constraint** — เดิมวางเป็น soft penalty (+100) ใน costFunction ทำให้ Hybrid+ เลือก cluster แน่นที่ผิด preference ได้ → เปลี่ยนเป็น filter ในทุก algorithm (`matchesBedPreference()`)
3. **`??` ใน string interpolation** `"{$x ?? 'y'}"` ไม่ support → ใช้ตัวแปรแยก

### 📁 Files Changed (22 new + 4 modified)

| Category | Files |
|---|---|
| Migrations | `2026_07_13_105530_add_topology_to_rooms_table`, `2026_07_13_105531_add_bed_preference_to_booking_rooms_table` |
| Config | `config/allocation.php` (new) |
| Seeder | `RoomSeeder.php` (rewrite — 8 → 100 rooms) |
| Models | `Room.php` (+fillable), `BookingRoom.php` (+fillable) |
| Service | `app/Services/RoomAllocator/` (16 new files) |
| Controllers | `BookingController.php` (autoAssignRooms) |
| Commands | `DailyRoomMaintenance.php` (priority sort + allocator) |
| Tests | `tests/Unit/RoomAllocator/` (TopologyTest, CostCalculatorTest, RoomAllocatorIntegrationTest) |

### 🗄️ Migration Required

⚠️ **ต้องรัน `php artisan migrate:fresh --seed`** (นายท่านเลือกใช้ fresh) เพราะ:
1. Seeder เปลี่ยนจาก 8 → 100 ห้อง (ข้อมูลเดิมใช้ไม่ได้)
2. Algorithm ต้องการ topology columns ทุกห้อง

### 🚀 การใช้งาน

API endpoint `PUT /api/v1/bookings/{id}/assign-rooms` ทำงานเหมือนเดิม แต่ response มี `allocation` debug info เพิ่ม:
```json
{
  "status": "success",
  "booking": { ... },
  "allocation": {
    "winner": "Coordinate + Cost",   // algorithm ที่ชนะ
    "cost": 12.0,                    // walkCost (ยิ่งต่ำยิ่ง cluster แน่น)
    "algo": "Hybrid+ (C+D+A+FF)"
  }
}
```

ปรับ weights ได้ผ่าน `.env`:
```
ALLOC_WEIGHT_FLOOR=50
ALLOC_WEIGHT_SIDE=8
ALLOC_WEIGHT_POS=3
ALLOC_WEIGHT_BED=5
ALLOC_WEIGHT_WALK=1
```

### 🧪 Test Results (2026-07-14)
```
153 passed (256 assertions) — เพิ่มจาก 120 → +33 tests ใหม่ (algorithm)
```
Tests ใหม่ครอบคลุม: Topology (globalPos/walkingDist), CostCalculator (cost/walkCost/breakdown), Integration (solo/mixed/X09/twin/cluster/overlap/no-room)

### 🔗 Related Docs

- `docs/algo_test/room-algorithm-playground-eav3.html` — final algorithm playground (EA = Hybrid+)
- `docs/algo_test/room-algorithm-flow-explained.md` — 📐 Paper อธิบาย flow + math + ตัวอย่าง

---

## ✅ Housekeeping Refactor — Phase A (2026-07-15)

> **เปลี่ยน housekeeping จาก "งานกองกลาง auto ตอน checkout" → "ระบบจัดการงานเต็มรูปแบบ มีหลาย type, assign/accept ได้"**
>
> **Decisions (นายท่านเลือก):** D1=Phase A ก่อน (polling), D2=Daily wire สร้าง pre_checkin, D3=Master stock (ลอย)

### 🎯 การเปลี่ยนแปลงหลัก

| ส่วน | เดิม | ใหม่ (Phase A) |
|---|---|---|
| Task status | `pending \| in_progress \| done` (no state machine) | `unassigned → accepted → in_progress → done` (state machine + lock) |
| Task type | ไม่มี (แยกด้วย `checked_out_at`) | `pre_checkin \| checkout \| checkout_then_in \| daily \| monthly \| group` |
| Assign | `assigned_to` มี column แต่ไม่มี code เขียน | housekeeper accept เอง / admin assign (skip accepted) |
| Routes | `role:admin` ทั้งคู่ | แยก admin (`listTasks/createTask/assignTask`) vs shared `role:admin,housekeeping` (`unassigned/accept/status`) |
| prep_checkin | dead state (ไม่มี code set) | `DailyRoomMaintenance` Phase 2: set + สร้าง task `pre_checkin` อัตโนมัติ |
| ห้อง dirty | mark dirty แต่ไม่สร้าง task → ไม่ขึ้น dashboard | mark dirty + สร้าง task `daily` (gap ปิดแล้ว) |
| Stock | `HousekeepingInventory` (ผูก task) | `StockInventory` (master ลอย — D3) |
| Dashboard ID | `first()` ตาม `room_id` (สับสนหลาย task/ห้อง) | ใช้ `task_id` (Fix S-B2) |

### 🔴 Scrutinize Findings ที่ปิดหมด

| # | Finding | วิธีแก้ |
|---|---|---|
| **S-B1** | `pre_checkin` trigger ไม่มีจุดเกิดจริง | `DailyRoomMaintenance` Phase 2 สร้างให้ (D2) |
| **S-B2** | `checkout` vs `checkout_then_in` overlap + duplicate | task_id แทน room_id + duplicate guard + auto-detect rush |
| **S-B3** | ลบ table แต่ `inventories()` relation ค้าง | ลบ relation + import |
| **S-B4** | housekeeper route/role ไม่มี | แยก routes + seed user + in-controller role check |
| **L3 (dead code)** | guard `done→*` อยู่หลัง `first()` ที่กรอง done ออกแล้ว | ย้าย guard เข้า `HousekeepingTask::transitionStatus()` — ทำงานจริง |

### 🐛 Bonus Bug ที่เจอระหว่างทำ

- **RoomAllocator binding** — `app(RoomAllocator::class)` พัง (BindingResolutionException) เพราะ container ไม่สามารถ autowire `Weights` (ต้องการ `int $floor` primitive) ได้ → เพิ่ม binding ใน `AppServiceProvider` (existing bug ตั้งแต่ Phase 5 14/07 — `DailyRoomMaintenance` พังใน production จริง ไม่เคยถูก test)

### 📁 Files Changed (Phase A)

| Category | Files |
|---|---|
| Migration | `2026_07_15_100000_refactor_housekeeping_tasks_and_add_stock_inventories` (drop `housekeeping_inventories` + add task_type/accepted_at/scheduled_for + create `stock_inventories`) |
| Models | ❌ `HousekeepingInventory` · ✨ `StockInventory` · ✏️ `HousekeepingTask` (state machine + $fillable) · ✏️ `Room` (prep_checkin transition) |
| Providers | ✏️ `AppServiceProvider` (RoomAllocator/Weights binding) |
| Seeder | ✏️ `UserSeeder` (+housekeeping user) |
| Requests | ✏️ `StoreHousekeepingTaskRequest`, `UpdateHousekeepingTaskRequest` · ✨ `AssignTaskRequest` |
| Controller | ✏️ `DashboardController` (rewrite — 6 methods) · ✏️ `FrontDeskController::checkOut` |
| Command | ✏️ `DailyRoomMaintenance` (Phase 2 prep_checkin + Phase 3 dirty+task) |
| Routes | ✏️ `routes/api.php` (split admin vs shared) |
| Tests | ✨ `HousekeepingTaskTest` (16 tests) · ✏️ `RouteProtectionTest`, `TestCase` (+housekeeping helpers) |

### 🗄️ Migration Required (Breaking)

⚠️ **ต้องรัน `php artisan migrate:fresh --seed`** เพราะ:
1. Drop `housekeeping_inventories` table
2. Status `pending → unassigned` migration
3. Seeder เพิ่ม housekeeping user

### 🧪 Test Results (2026-07-15)
```
173 passed (300 assertions) — เพิ่มจาก 153 → +20 tests ใหม่ (housekeeping)
```
Tests ใหม่ครอบคลุม: state machine lifecycle + terminal lock + role gating (admin/housekeeping/user) + duplicate prevention + pre_checkin trigger + checkout_then_in detection + done→available

### 🔗 Phase B (เลื่อน — WebSocket)
- ทำหลัง polling พิสูจน์ว่าไม่พอ
- Stack: Laravel Reverb + Echo
- Auth gap (S-B5): API-only + Sanctum → ใช้ public channel หรือ custom auth driver

---



> ปัญหาที่ตรวจพบจาก Scrutinize Report แต่ยังไม่ได้แก้ไข (อัปเดต: 2026-06-05)

### 🔴 Blocker (ร้ายแรง — deploy จริงไม่ได้)

- **#4: Webhook ไม่มี HMAC signature verification** — `POST /payment/webhook` ไม่มีการตรวจสอบลายเซ็น ใครก็ปลอมการชำระเงินได้
  - ต้องเพิ่ม: HMAC signature check (`X-Webhook-Signature` header) หรือ shared secret token
  - ไฟล์: `PaymentController.php:159`
  - ⏳ **รอหัวหน้าคุยเรื่อง Payment Gateway** — ยังไม่รู้ว่าใช้ Gateway อะไร, signature format ยังไง

### 🟠 Major (สำคัญ — ควรแก้ก่อน production)

*(ไม่มี — #20 แก้แล้ววันที่ 2026-06-19)*

### 🟡 Resolved (แก้ไขแล้ววันที่ 2026-06-05)

- **#40: Exception message รั่วใน error responses** — ✅ แก้แล้ว
  - ปัญหา: หลาย controller ส่ง `$e->getMessage()` ตรงๆ ใน 500 response → รั่ว DB connection info, file paths
  - แก้: Business logic errors (422) ส่ง message ได้, unexpected errors (500) ส่ง generic message + `Log::error()` สำหรับ debug
  - ไฟล์ที่แก้: `BookingController`, `PaymentController`, `DashboardController`, `FrontDeskController`, `RoomController`

- **#41: Room model redundant UUID config** — ✅ แก้แล้ว
  - ปัญหา: `Room` model มีทั้ง `HasUuids` trait และ manual `$incrementing = false`, `$keyType = 'string'`, `$guarded = []` → redundant
  - แก้: ลบ manual config ที่ซ้ำซ้อน เพราะ `HasUuids` trait จัดการให้อยู่แล้ว

- **#48: Slot leak — ห้อง draft ของบิลที่เลย draft แล้ว หลุดจากการนับ slot (overbooking)** — ✅ แก้แล้ว (2026-10-27)
  - **ปัญหา / Root Cause:** `BookingRoom::scopeHoldingSlot()` นับห้อง `draft` เฉพาะเมื่อ `payment_deadline` ของบิลแม่ยังไม่ผ่าน (15 นาที) แต่ flow ออนไลน์ (verify สลิป / `PUT /bookings/update/{id}`) เดินเฉพาะสถานะ container บิลแม่ โดยไม่ได้ย้ายสถานะห้องออกจาก `draft` เลย ทำให้บิลที่ container เป็น `pending/verify_error/paid/confirmed` ค้างห้อง `draft` ตลอดชีวิตบิล และเมื่อเกิน deadline 15 นาที ห้องจะหลุดจากการนับ slot ทันที ส่งผลให้ห้องถูกมองเป็นห้องว่างและเกิด overbooking จริง
  - **หลักฐานบน Production (ku-home.ku.ac.th ตรวจ 2026-10-27):** ตรวจพบ 37 บิล / 50 ห้อง มีห้องค้าง `draft` 100% (`confirmed×draft` 22, `pending×draft` 25, `paid×draft` 1, `draft×draft` 2) และเกิด overbooking จริงที่ห้อง 508 วันที่ 24–25 ต.ค. ถูก assign ซ้ำ 2 บิล (`202610-00099` + `202610-00093`) โดย `CleanupExpiredDrafts` ลบเฉพาะ container draft จึงไม่กวาดบิลเหล่านี้
  - **การตัดสินใจ 4 ข้อ (owner decision 2026-10-27):**
    1. แก้ที่ `scopeHoldingSlot()` เท่านั้น — ไม่ sync สถานะห้อง draft→confirmed ตอน verify/updateStatus เพื่อเลี่ยง migration และ regression
    2. ห้อง `draft` ยึด slot เมื่อ container ∈ `pending, verify_error, paid, confirmed` — ไม่สน deadline และไม่รวม `complete` (บิลจบ = คืนห้องเข้า pool) ส่วนบิล container `draft` คงพฤติกรรมเดิมทุกอย่าง (เกิน 15 นาทีปล่อย / deadline null หรือ deferred ยึด)
    3. `markNoShow` ยอมรับห้อง `draft` หรือ `confirmed` (guard 2) และเพิ่ม promotion สองสเต็ป `draft → confirmed → no_show` ก่อน mark
    4. `checkIn` ด้วยมือ (`assigned_rooms`) เพิ่ม overlap guard ป้องกัน assign ห้องที่มี BR อื่น (holdingSlot) ยึดทับช่วงพัก (HTTP 422)
  - **ไฟล์ที่แก้:** `app/Models/BookingRoom.php`, `app/Http/Controllers/Api/V1/FrontDeskController.php`, tests 3 ไฟล์ (`DraftSlotReleaseTest`, `BookingAutoAssignRoomsTest`, `FrontDeskTest`), docs 3 ไฟล์ (`AGENTS.md`, `docs/api_guide.md`, `cline.md`)

- **#30: Payment/Receipt amount type mismatch** — ✅ แก้แล้ว
  - ปัญหา: `Booking.total_amount` cast เป็น `integer` แต่ `Payment.amount` เป็น `decimal:2`, `Receipt.amount` ไม่มี cast → เวลา `$totalPaid >= $booking->total_amount` เปรียบเทียบข้าม type
  - แก้: Standardize ทุก amount field เป็น `integer` (satang/cents) — เปลี่ยน DB column `decimal→bigint`, model cast `decimal:2→integer`, validation `numeric→integer`
  - ไฟล์ที่แก้: `Payment.php`, `Receipt.php`, `StorePaymentRequest.php`, 2 migrations ใหม่

---

## ✅ Booking Confirmation Table + Payments/Receipts Freeze (2026-07-24)

> **แยก payment info ออกจาก bookings container → table ใหม่ `booking_confirmations`** + ❄️ freeze `payments`/`receipts` เป็น read-only legacy
>
> **Decisions (นายท่านเลือก):** สร้าง table ใหม่ (ไม่ยัด column ใน bookings) · 1:N history (ไม่ unique) · 1 pending max guard · row ใหม่ทุกครั้ง · verify/reject by confirmation_id · freeze webhook + ลบ Receipt::create

### 🎯 การเปลี่ยนแปลงหลัก

| ส่วน | เดิม | ใหม่ |
|---|---|---|
| Payment flow | webhook (mock, no HMAC) draft→paid + Receipt::create | user `POST /bookings/{id}/confirm` ส่ง slip → admin verify/reject |
| Storage | `payments` (1:N) + `receipts` (1:1) | `booking_confirmations` (1:N history) |
| Receipt | auto-generate ตอน webhook/recordPayment | ❄️ deprecated — ไม่สร้าง row ใหม่ |
| Webhook | draft→paid + receipt (mock) | ❄️ `410 GONE` |
| recordPayment | Payment + Receipt | Payment only (walk-in/cash admin) |
| Confirmation state | n/a | `pending → verified \| rejected` (terminal) |

### 🔄 Flow

```
USER  POST /bookings/{id}/confirm (slip+time)
   └─► สร้าง confirmation (pending) + booking draft→paid
        └─ [1 pending max guard — กัน spam]

ADMIN PUT /booking-confirmations/{id}/verify  → pending→verified + booking paid→confirmed
ADMIN PUT /booking-confirmations/{id}/reject  → pending→rejected, booking ค้าง paid
ADMIN GET  /booking-confirmations/pending     → dashboard list (FIFO)

USER (re-submit หลัง reject) → สร้าง row ใหม่ pending (row rejected เก่ายังอยู่ใน history)
```

### 📁 Files Changed (6 new + 7 modified)

| Category | Files |
|---|---|
| Migration | `2026_07_24_140000_create_booking_confirmations_table` |
| Models | ✨ `BookingConfirmation.php` (state machine) · ✏️ `Booking.php` (+`confirmations()` HasMany) |
| Requests | ✨ `ConfirmBookingRequest` (multipart slip validation) · ✨ `ReviewConfirmationRequest` |
| Controller | ✨ `BookingConfirmationController` (confirm/verify/reject/pending) |
| Routes | ✏️ `routes/api.php` (+4 routes: 1 user + 3 admin) |
| Freeze | ✏️ `PaymentController` (webhook → 410) · ✏️ `FrontDeskController::recordPayment` (ลบ Receipt::create) |
| Tests | ✨ `BookingConfirmationTest` (19 tests) · ✏️ `PaymentTest` (ลบ webhook tests) · ✏️ `FrontDeskTest` (assert no receipt) |
| Docs | ✏️ `api_guide.md`, `database-er.md`, `cline.md` |

### 🗄️ Migration Required

⚠️ **ต้องรัน `php artisan migrate`** — migration จะสร้าง `booking_confirmations` table (ไม่ได้แตะ payments/receipts เดิม เพราะ freeze)

### 🧪 Test Results (2026-07-24)
```
188 passed (343 assertions) — เพิ่มจาก 173 → +15 net (19 ใหม่ - 4 ลบ webhook)
```
Tests ใหม่ครอบคลุม: confirm happy path + ownership + state guards + deadline + 1-pending-max + slip validation + verify/reject + re-submit history + terminal lock + webhook 410

---

## ✅ Audit Log — Booking/BookingRoom State Changes (2026-08-04)

> 📌 **เป้าหมาย:** เมื่อ status ของ Booking หรือ BookingRoom เปลี่ยน → บันทึก audit row (ใคร/role/from/to/เมื่อไหร่) + เปิด endpoint ให้ admin อ่าน

### 🎯 การเปลี่ยนแปลงหลัก

| ส่วน | รายละเอียด |
|---|---|
| Table ใหม่ | `status_change_logs` (polymorphic — `entity_type` + `entity_id`) |
| Chokepoint | เขียน log **ใน** `transitionStatus()` ของ `Booking` + `BookingRoom` (ห้าม bypass) |
| Endpoint | `GET /api/v1/bookings/{id}/status-logs` (admin) → log ของ booking + ทุก booking_room |
| Model | `StatusChangeLog` (HasUuids, append-only) |

### 🤔 Decision: polymorphic ตารางเดียว vs สองตารางแยก

**เลือก polymorphic ตารางเดียว** (`status_change_logs`) เพราะ:
1. ขยาย entity ใหม่ในอนาคตง่าย (Room/HousekeepingTask) — เพิ่ม `entity_type` ใหม่ได้เลย
2. โครงสร้างเดียวกันทุก entity → query/UI/logic รวมศูนย์

**Trade-off ที่ยอมรับ:**
- ไม่ใส่ FK constraint บน `entity_id` (polymorphic → morph target หลายตาราง ใส่ FK ไม่ได้) → ความเสี่ยง orphan row
- ลดความเสี่ยง: row ถูกสร้างเฉพาะตอนที่ entity มีอยู่จริง (ใน `transitionStatus()` ของ model ที่ load มาแล้ว) + booking delete จะไม่ cascade ไป log (ตั้งใจ — audit trail ต้องอยู่ต่อแม้ booking ถูกลบ)

> 🔒 **ห้ามเปลี่ยนเป็นสองตาราง** (re-litigation freeze) — เลือกแล้ว ตามที่นายท่านตัดสินใจใน plan

### 🤔 Decision: เขียน log ใน transitionStatus() ไม่ใช่ observer/event

เหตุผล 3 ข้อ (ไม่ re-litigate):
1. **Project ตั้งใจหลีกเลี่ยง events/listeners** (`cline.md:395` — "No events/listeners … state changes are synchronous")
2. **Observer ไม่เห็น `$userRole`** — role guard อยู่ใน scope `transitionStatus()` เท่านั้น ถ้าใช้ `::updated` hook จะไม่รู้ role ที่ authorize transition
3. **`transitionStatus()` เป็น chokepoint เดียว** — grep ยืนยันว่าไม่มี controller ไหน `->status =` ตรงๆ นอกเมธอดนี้เลย → เขียนที่เดียวครอบคลุมหมด

### 🤔 Decision: ไม่แก้ signature `transitionStatus()`

ถ้าเพิ่ม `causer_id` เข้า signature = breaking change กระทบ caller ~12 แห่ง → ใช้ `Auth::id()` resolve จาก request context ณ runtime แทน (non-breaking). `causer_id` เป็น nullable เพราะ system/queue transition (เช่น `syncStatusFromRooms`) ไม่มี user ล็อกอิน

### 🔄 Transaction Safety

log row ถูกเขียนหลัง `$this->save()` **ในไม่ใช่ try/catch ปกป้อง** เพราะ:
- caller ส่วนใหญ่ (เช่น `FrontDeskController`) ห่อ `transitionStatus()` ใน `DB::transaction()` → log rollback ไปด้วยถ้า transition ที่ตามมา fail
- test `test_audit_log_rolls_back_with_transition_on_failure` ยืนยันพฤติกรรมนี้

### 📁 Files Changed (2 new + 4 modified + 1 test new)

| ไฟล์ | การเปลี่ยน |
|---|---|
| ✨ `database/migrations/2026_08_04_100000_create_status_change_logs_table.php` | สร้างใหม่ |
| ✨ `app/Models/StatusChangeLog.php` | สร้างใหม่ |
| ✏️ `app/Models/Booking.php` | +`use Auth`, `use StatusChangeLog`; +8 บรรทัดใน `transitionStatus()` |
| ✏️ `app/Models/BookingRoom.php` | +`use Auth`, `use StatusChangeLog`; +10 บรรทัดใน `transitionStatus()` |
| ✏️ `app/Http/Controllers/Api/V1/BookingController.php` | +`use StatusChangeLog`; +method `statusLogs()` |
| ✏️ `routes/api.php` | +1 route ใต้ `role:admin` |
| ✨ `tests/Feature/StatusChangeLogTest.php` | สร้างใหม่ (10 tests) |
| ✏️ `AGENTS.md`, `docs/api_guide.md`, `cline.md` | อัปเดต doc |

### 🗄️ Migration Required

⚠️ **ต้องรัน `php artisan migrate`** — migration จะสร้าง `status_change_logs` table (ไม่แตะ table เดิม)

### 🧪 Test Results (2026-08-04)
```
198 passed (370 assertions) — เพิ่มจาก 188 → +10 net (10 audit log tests ใหม่)
```
Tests ใหม่ครอบคลุม: booking transition log + system null causer + invalid transition (no log) + BR transition + BR no_show + syncStatusFromRooms system log + admin endpoint 200 + non-admin 403 + 404 missing booking + transaction rollback safety

### 🔮 Future Extension (ไม่ใช่ scope รอบนี้)

Polymorphic table ออกแบบให้ขยายได้:
- เพิ่ม `entity_type = 'room'` → ใช้ `Room::transitionStatusTo()` เขียน log
- เพิ่ม `entity_type = 'housekeeping_task'` → ใช้ `HousekeepingTask::transitionStatus()` เขียน log
- เพิ่ม `entity_type = 'booking_confirmation'` → ใช้ `BookingConfirmation` state machine

เมื่อขยาย ให้เขียน log ใน `transitionStatus()` ของ model นั้น (chokepoint pattern เดียวกัน) และอัปเดต `StatusChangeLog` model docblock สำหรับ `entity_type` values ใหม่


---

## ✅ Availability Per-Day Calendar Endpoint (2026-08-10)

> เพิ่ม endpoint `GET /api/v1/availability-per-day` — คืนจำนวนห้องว่างรายวัน × ราย room type สำหรับทำ calendar view ที่ frontend (ทำงานคู่กับ `/availability` เดิมที่คืนเลขเดียวต่อ range)

### 🎯 การเปลี่ยนแปลงหลัก
- **Route:** `GET /v1/availability-per-day?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD` (public, ไม่ auth) — เพิ่มใน `routes/api.php` sibling ของ `/availability`
- **Method:** `RoomController::availabilityPerDay()` — คืน **ทุก room type** (ไม่ filter) × ทุกคืนในช่วง
- **Output shape:** minimal ตามที่นายท่านขอ + `room_type_id`/`name_en`/`name_th`:
  ```json
  {
    "status": "success", "message": "...",
    "start_date": "2026-08-10", "end_date": "2026-08-12",
    "room_types": [
      { "room_type_id": "uuid", "name_en": "...", "name_th": "...",
        "2026-08-10": 8, "2026-08-11": 7, "2026-08-12": 9 }
    ]
  }
  ```

### 🤔 Decision: Semantics ของ "ห้องว่างคืนนั้น"
- **Total rooms (ตัวตั้ง)** = ห้องที่ `status NOT IN (maintenance, reserved_closed)` → **ตรงกับ `BookingController::createBooking` และ `BookingRoom::assignAvailableRoom`** (ไม่ใช่ `status='available'` เหมือน `/availability` เดิมที่ under-count)
- **Occupied** = booking_rooms ที่ status ∈ (draft, confirmed, checked_in) และ overlap คืนนั้น — half-open `check_in <= D < check_out` (checkout day free) → ตรงกับ `/availability` + `createBooking` 100%
- **ข้อจำกัดตามธรรมชาติ (ล็อกไว้):** total = snapshot ณ today ของ sellable rooms ไม่ใช่ future-aware maintenance schedule (ถ้าวันนี้ maintenance แต่อนาคตซ่อมเสร็จ calendar ก็ยังตัดออก) → **consistent กับ booking-time check เป็นหลัก** ป้องกัน over-promise

### 🤔 Decision: Matrix one-query approach (ไม่ใช่ N×M ในลูป)
แทนที่จะวน query ทีละวัน × room type ใช้ "load once, fill matrix":
1. query room_types ทั้งหมดพร้อม `withCount rooms whereNotIn(status, [maintenance, reserved_closed])` (1 query)
2. query booking_rooms ที่ overlap `[start, end+1]` **ครั้งเดียว** (1 query)
3. PHP วนแต่ละ BR fill occupied count ลง matrix `[room_type_id][date]` เฉพาะคืนใน [start, end]
4. compute `available = max(0, total − occupied)` แต่ละ cell

→ **3 queries ตลอด ไม่ว่าจะกี่วัน** (vs. `days × room_types` queries แบบ naive). สำคัญมากเพราะ route public + ไม่ auth.

### 🛡️ DoS Guard
Public route → cap `(end − start) ≤ 365` คืน (366 max) → เกินปฏิเสธด้วย 422 `{"status":"error","message":"Date range cannot exceed 366 days"}` กัน JSON bomb และ memory spike (เช่น 100 ปี × ทุก room type)

### 📁 Files Changed (1 controller edit + 1 route + doc)
- `app/Http/Controllers/Api/V1/RoomController.php` — เพิ่ม `use App\Models\BookingRoom` + `use Carbon\CarbonPeriod` + method `availabilityPerDay()`
- `routes/api.php` — เพิ่ม `Route::get('/availability-per-day', [RoomController::class, 'availabilityPerDay'])`
- `cline.md` — section นี้ + อัปเดต controller description (บรรทัด 209)

### 🔮 Future Extension (ไม่ใช่ scope รอบนี้)
- ถ้า calendar ต้องการ future-aware maintenance schedule → ต้องการ `room_maintenance_schedule` table (วันที่เริ่ม/จบ maintenance) แล้ว query เข้า matrix เพิ่ม
- ถ้า frontend ต้องการ rate ด้วย → embed `daily_rate` เหมือน `/availability` (ตอนนี้ minimal ตามคำขอ)
- ถ้าโดน abuse หนัก → เพิ่ม `throttle:10,1` เฉพาะ route หรือ cache ผลลัพธ์ short-TTL


## ✅ Sold-out Intervals + Unavailable Dates Endpoints (2026-08-10)

> เพิ่ม endpoint availability อีก 2 ตัว ทำงานคู่กับ `/availability-per-day` แต่ตอบ use-case อื่น:
> - `GET /availability-ranges` — คืน **intervals** วัน sold-out **ราย room_type** (กลุ่มวันติดกันเป็น `{start_date,end_date}`) เบากว่า per-day matrix
> - `GET /unavailable-dates` — คืน **flat list** วันที่จองไม่ได้เลย (**ทุก room type เต็ม**) สำหรับ disable วันในปฏิทินแบบรวม

### 🎯 การเปลี่ยนแปลงหลัก
- **Route:** `GET /v1/availability-ranges` + `GET /v1/unavailable-dates` (public, sibling ของ `/availability-per-day`)
- **Methods:** `RoomController::availabilityRanges()` + `RoomController::unavailableDates()`
- **Output shapes:**
  ```json
  // /availability-ranges — แยกราย room_type, intervals กลุ่มติดกัน
  { "status":"success", "room_types": [
    { "room_type_id":"uuid","name_en":"...","intervals":[ {"start_date":"2026-08-12","end_date":"2026-08-13"} ] }
  ]}

  // /unavailable-dates — flat list รวมทุก type
  { "status":"success", "unavailable_dates": ["2026-08-12","2026-08-13"] }
  ```

### 🤔 Decision: Semantics ต่างกันยังไง
| Endpoint | Granularity | Shape | "เต็ม" หมายถึง |
|---|---|---|---|
| `/availability-per-day` | ราย room_type × รายวัน | matrix (เลขห้องว่าง) | n/a (คืนจำนวน) |
| `/availability-ranges` | ราย room_type | intervals กลุ่มติดกัน | type นั้น occupied >= total |
| `/unavailable-dates` | รวมทุก type | flat list รายวัน | **sum across types = 0** |

→ total/occupied semantics เหมือนกันทั้ง 3 ตัว (status NOT IN maintenance/reserved_closed, BR ∈ draft/confirmed/checked_in, half-open `check_in <= D < check_out`)

### 🤔 Decision: Edge case `total_rooms = 0`
- **`/availability-ranges`** — `total=0` ไม่ถือว่า sold-out (คืน `intervals: []`) เพราะ frontend มัก disable เฉพาะวันที่เคยมีห้องแต่หมดแล้ว
- **`/unavailable-dates`** — **degenerate guard:** ถ้าไม่มี room type เลย หรือ `sum(total) === 0` → คืน `[]` เลย ป้องกัน false-positive ว่าทุกวัน "เต็ม" ทั้งที่จริงคือไม่มีห้องขายอยู่แล้ว (สำคัญใน dev/test DB ที่ยังไม่มีข้อมูล)

### 🛡️ DoS Guard / Performance
- Public routes → cap `(end − start) ≤ 365` คืน เหมือน `/availability-per-day`
- Reuse matrix one-query approach (3 queries ตลอด ไม่ว่าจะกี่วัน)

### 📁 Files Changed
- `app/Http/Controllers/Api/V1/RoomController.php` — เพิ่ม `availabilityRanges()` + `unavailableDates()`
- `routes/api.php` — เพิ่ม 2 routes ใน public block
- `tests/Feature/RoomTest.php` — เพิ่ม 3 tests สำหรับ availability-ranges + 3 tests สำหรับ unavailable-dates
- `docs/api_guide.md` — เพิ่ม 2 sections ตาม pattern เดียวกับ `/availability-per-day`


## ✅ Add Rooms to Draft Booking Endpoint (2026-08-10)

> เพิ่ม endpoint `POST /api/v1/bookings/{bookingId}/rooms` — เพิ่มห้องเข้า booking ที่สร้างไปแล้ว **เฉพาะเมื่อ booking อยู่ในสถานะ `draft`** ทำให้ user/admin ปรับแต่ง cart ก่อน confirm ได้

### 🎯 การเปลี่ยนแปลงหลัก
- **Route:** `POST /v1/bookings/{bookingId}/rooms` (auth:sanctum + throttle:5,1) — วางใน protected group sibling ของ `createBooking`
- **Method:** `BookingController::addRooms(AddBookingRoomsRequest, $bookingId)` — reuse logic จาก `createBooking` (availability check + pricing + create BR + Addon) แต่ไม่สร้าง Booking ใหม่
- **Request shape:** array `booking_rooms.*` เหมือน `StoreBookingRequest` (ไม่มี `source` เพราะ booking สร้างไปแล้ว)
- **Output:** `{"status":"success","booking_id","added_amount","total_amount","payment_deadline"}` (HTTP 200)

### 🔒 Constraints (state machine)
- **Draft guard:** `if ($booking->status !== 'draft')` → **422** "ไม่สามารถเพิ่มห้องได้ เนื่องจากการจองไม่ได้อยู่ในสถานะ draft ค่ะ" — **core constraint ของ feature**
- **Authorization:** เจ้าของ booking (`user_id === Auth::id()`) **หรือ** admin → ใช้ได้; คนอื่น → **403** (pattern เดียวกับ `showById`)
- **Availability check** เหมือน `createBooking` เป๊ะ — นับ `['draft','confirmed','checked_in']` BRs ที่ overlap + batch overlaps ภายใน request; reject ถ้าเกิน `Room::where('room_type_id',$rtId)->count()`
- **Pricing** อ่านจาก `GlobalRate` server-side เท่านั้น (ป้องกัน price manipulation #20) เหมือน `createBooking`

### 🤔 Decision: ไม่เรียก RoomAllocator / transitionStatus
- **ไม่เรียก RoomAllocator** — draft booking ยังไม่จ่ายห้องจริง (room allocation เกิดตอน `paid`/`confirmed` ผ่าน `autoAssignRooms`) → สร้าง BR ด้วย `room_id = null`
- **ไม่เรียก `transitionStatus()`** — ห้องใหม่ถูกสร้างด้วย `status='draft'` ตรงๆ (initial state ไม่ใช่ transition target) เหมือน `createBooking` บรรทัด 233
- **ไม่เขียน status_change_logs เอง** — ไม่มี transition เกิดขึ้นใน endpoint นี้ → audit log ยังสอดคล้องกับ state machine

### 🤔 Decision: สร้าง AddBookingRoomsRequest ใหม่ (ไม่ใช้ StoreBookingRoomRequest)
- `StoreBookingRoomRequest` + `UpdateBookingRoomRequest` ที่มีอยู่เป็น **flat (single room) + unused scaffold** (grep: zero usages) และไม่มี `addons` rules
- สร้าง `AddBookingRoomsRequest` ใหม่เป็น nested array shape (`booking_rooms.*`) ตรงกับ `createBooking` → reuse validation + Thai messages pattern เดิม ไม่ทำซ้ำ semantics

### 🤔 Decision: existing count รวมห้องใน booking นี้เอง
- availability query ไม่ `where('booking_id', '!=', $booking->id)` exclude — เพราะห้องที่อยู่ใน booking นี้มี `status='draft'` และ overlap อยู่แล้ว นับเข้าไปด้วยถูกต้อง (มันจองไปแล้วจริงๆ)
- ถ้า exclude ออกจะทำให้ over-count available → risk overbooking ข้าม booking

### 📁 Files Changed (1 new + 2 modified + 1 doc)
- `app/Http/Requests/AddBookingRoomsRequest.php` — **(new)** form request nested array + Thai messages
- `app/Http/Controllers/Api/V1/BookingController.php` — เพิ่ม import + method `addRooms()` วางก่อน `createBooking()`
- `routes/api.php` — เพิ่ม `POST /v1/bookings/{bookingId}/rooms`
- `cline.md` — section นี้

### 🗄️ Migration Required
**ไม่ต้อง** — ไม่มี schema change; ใช้ตารางที่มีอยู่ (`bookings`, `booking_rooms`, `addons`, `global_rates`)

### 🧪 Test Results (2026-08-10)
- **198 passed (370 assertions)** — existing suite ไม่พัง (ไม่มี test ใหม่สำหรับ endpoint นี้ใน scope รอบนี้ — ถ้าจะเพิ่ม unit/feature test ให้ตรงกับ `BookingTest` pattern: create draft → add rooms → assert total_amount; add rooms ให้ `paid` booking → assert 422)
- `vendor/bin/pint --dirty` — ผ่าน (3 files)
- `php artisan route:list` — route ลงทะเบียน: `POST api/v1/bookings/{bookingId}/rooms → BookingController@addRooms`

### 🔮 Future Extension (ไม่ใช่ scope รอบนี้)
- ~~**Remove rooms** (delete BR จาก draft booking + recompute total)~~ — ✅ **ทำแล้ว (17/08/26)** ดู section "Draft Deletion + Draft BR Update/Delete" ด้านล่าง
- ~~**Update individual room** (เปลี่ยน room_type/date/addons ของ BR ใน draft) — repurpose `UpdateBookingRoomRequest`~~ — ✅ **ทำแล้ว (17/08/26)** (rewrite เป็น flat `sometimes` rules)
- **Feature test** สำหรับ addRooms (draft/paid/owner/admin/availability-exhausted cases)


## ✅ Draft Booking Deletion + Draft BookingRoom Update/Delete (2026-08-17)

> เพิ่ม 3 endpoints ให้ผู้ใช้จัดการ cart ตอน draft ได้ครบวงจร: ลบ draft booking ทั้งใบ / แก้ไขห้องรายห้อง / ลบห้องออกจาก booking — ปิด gap ที่เคยมีแค่ `addRooms` (เพิ่มได้อย่างเดียว)

### 🎯 Endpoints ใหม่ (ทั้งหมด auth:sanctum + throttle:5,1 + ownership: เจ้าของหรือ admin)
- `DELETE /v1/bookings/{bookingId}` → `BookingController@destroyBooking` — booking ต้องเป็น `draft`
- `PUT /v1/bookings/{bookingId}/rooms/{bookingRoomId}` → `updateRoom` — **BR=draft และ booking=draft**
- `DELETE /v1/bookings/{bookingId}/rooms/{bookingRoomId}` → `destroyRoom` — **BR=draft และ booking=draft**, ห้องสุดท้าย 422

### 🔒 Constraints (state machine)
- **ไม่เพิ่ม state ใหม่** — การลบคือ hard delete ไม่ใช่ transition (ไม่มี `cancelled`/`deleted` state เหมือนเดิม) แต่**เขียน audit log** `draft → deleted` (entity_type `booking`/`booking_room`) ใน `status_change_logs` ก่อนลบ — เก็บ trail แบบ append-only ไว้แม้ row หาย
- **destroyBooking cascade** เหมือน `CleanupExpiredDrafts`: addon ทุกห้อง → BR → payments (frozen) → confirmations (defense-in-depth) → booking — ทำใน `DB::transaction` + `lockForUpdate` booking row + re-check draft (กัน race กับ confirm/verify ที่กำลัง draft→paid)
- **updateRoom**: แก้ได้ทุก field **ยกเว้น** `room_id` (กฎ RoomAllocator) / `status` (กฎ transitionStatus) / `booking_id` — ถ้าแก้ room_type_id/check_in/check_out จะ availability re-check โดย `where('id','!=',$br->id)` **ตัดตัวเองออกจาก count** (ต่างจาก addRooms ที่นับรวม — เพราะที่นี่แก้ห้องเดิม ไม่ใช่เพิ่มใหม่)
- **Repricing ทั้ง server-side**: คิดราคาห้องใหม่จาก `global_rates` (room rate × nights + extra_bed × rate × nights + breakfast + early/late) → update กลับ `addons` row → คำนวณ `total_amount` ของ booking ใหม่ทั้งใบผ่าน helper `recalculateBookingTotal()` (draft อายุ ≤24 ชม. — rate drift ไม่มีนัยสำคัญ)
- **`payment_deadline` คงเดิม** เหมือน addRooms
- **ห้องสุดท้ายลบไม่ได้ (422)** — decision กับนายท่าน: กันเกิด draft เปล่าที่ไปล็อกโควตา "มี draft ค้าง" ของผู้ใช้ (สร้าง booking ใหม่ไม่ได้) — ให้ใช้ `DELETE /bookings/{id}` แทน
- BR ต้องอยู่ใต้ booking ที่ระบุ (`$booking->bookingRooms()->where('id',...)`) — ใส่ BR id ของ booking อื่น = **404** ไม่ใช่ 403 (ไม่ leak การมีอยู่ของ BR)

### 🐛 Bug ที่เจอระหว่างทำ
- **`status_change_logs.role` NOT NULL ชนกับ `$user->role` เป็น null** — `users.role` มี DB default `'user'` แต่ model ที่สร้างผ่าน factory ใน tests ไม่ back-fill default (attribute เป็น null ใน memory) → insert log พัง 500. Fix: `$user->role ?? 'user'` ตอนเขียน log (production ทุก user มี role จริงเสมอ — แค่กันขอบ)

### 📁 Files Changed
- `app/Http/Controllers/Api/V1/BookingController.php` — เพิ่ม `destroyBooking()`, `updateRoom()`, `destroyRoom()` + private `recalculateBookingTotal()`
- `app/Http/Requests/UpdateBookingRoomRequest.php` — **rewrite** จาก unused scaffold เดิม (มี booking_id/room_id) เป็น flat `sometimes` rules + Thai messages
- `routes/api.php` — 3 routes ใหม่ใน protected group
- `tests/Feature/BookingTest.php` — เพิ่ม 17 tests + helper `createDraftBooking()`
- `docs/api_guide.md` — 3 endpoint sections ใหม่ + state machine notes
- `AGENTS.md` — State Machines section อัปเดต

### 🗄️ Migration Required
**ไม่ต้อง** — ไม่มี schema change

### 🧪 Test Results (2026-08-17)
- `php artisan test` — **225 passed (458 assertions)** (BookingTest 30 tests: 17 ใหม่ + 13 เดิม)
- `vendor/bin/pint --dirty` — ผ่าน (4 files, fixed unused import 1 จุด)


## ✅ Batch Update Booking Rooms (2026-08-19)

> `PUT /v1/bookings/{bookingId}/rooms` — แก้ไข booking room **หลายห้องพร้อมกัน** (payload ต่างกันได้รายห้อง, all-or-nothing) — นายท่านเลือก design ทาง B (per-room payload) จาก 2 ทางที่เสนอ (A = payload เดียว apply ทุกห้อง / B = array `rooms[]` ระบุ `booking_room_id` รายแถว)

### 🎯 Endpoint ใหม่ (auth:sanctum + throttle:5,1 + ownership: เจ้าของหรือ admin)
- `PUT /v1/bookings/{bookingId}/rooms` → `BookingController@updateRooms` — **BR ทุกห้องใน batch=draft และ booking=draft**
- Route รายห้องเดิม `PUT .../rooms/{bookingRoomId}` **ยังอยู่ครบถ้วน** (backward compat — ไม่แตะ)

### 🔒 Constraints / การตัดสินใจสำคัญ
- **All-or-nothing** — pre-flight ทุกห้อง (ต้องเป็นของ booking นี้ + draft) ก่อนเขียนอะไร; ห้องใด fail ระหว่าง transaction = rollback ทั้งชุด (422) ; มี BR id ของ booking อื่นสักอัน = 404 ทั้ง batch
- **`booking_room_id` ซ้ำใน batch ไม่ได้** — validation `distinct` (422)
- **Availability check จาก final state ของทั้ง batch** (จุดที่ delicate ที่สุด):
  - existing count ใช้ `whereNotIn('id', $batchIds)` — ตัด **ทุกห้องใน batch** ออก (ต่างจาก updateRoom ที่ตัดตัวเดียว) เพราะห้องเหล่านี้มีอยู่แล้วเป็น draft rows
  - batch overlap นับจากค่า final ของ **ทุกห้องใน batch รวมห้องที่ไม่ได้เปลี่ยน shape** (guests-only) — ถ้านับเฉพาะ shape-changed ห้อง unchanged ที่ยังยึดพื้นที่อยู่จะหายไปจากการนับ → overbook (มี test กันไว้: `test_batch_update_rejects_when_batch_overbooks_type`)
  - ตรวจเฉพาะห้อง shape-changed (ส่ง room_type_id/check_in/check_out) — ห้อง unchanged ผ่านมาแล้วโดย invariant (occupancy ของมันไม่เพิ่ม)
- **🐛 Gap ที่เจอ: validation `after:rooms.*.check_in` ผ่านเงียบๆ เมื่อไม่ส่ง check_in มาด้วย** (verify ด้วย tinker — เช่นส่งแต่ check_out ย้อนหลัง หรือส่งแต่ check_in ทับ check_out เดิม) → เพิ่ม **effective-dates guard ใน controller**: `check_out ≤ check_in` จากค่า final (ใหม่ถ้าส่ง ไม่งั้นเดิม) = 422 (มี test กันไว้) — หมายเหตุ: updateRoom รายห้องเดิมมี gap เดียวกันนี้กับ `after:check_in` แต่ไม่ได้แตะใน session นี้
- Repricing server-side รายห้อง (เหมือน updateRoom) + `recalculateBookingTotal()` **ครั้งเดียว**ท้าย transaction · `payment_deadline` คงเดิม · ไม่มี state transition ใหม่ / ไม่แตะ audit trail
- Response: `booking_rooms` array เรียงตามลำดับ `rooms` ใน request + `total_amount`

### 📁 Files Changed
- `app/Http/Requests/UpdateBookingRoomsRequest.php` — **สร้างใหม่** (array `rooms[]` + `booking_room_id` required/uuid/distinct + flat rules เหมือน UpdateBookingRoomRequest ทุก field)
- `app/Http/Controllers/Api/V1/BookingController.php` — เพิ่ม `updateRooms()` (ไม่แตะ `updateRoom()` เดิม)
- `routes/api.php` — route ใหม่ใต้ throttle:5,1 (ไม่ชน route รายห้องเพราะไม่มี segment ที่สาม)
- `tests/Feature/BookingTest.php` — เพิ่ม 7 tests (happy path 2 ห้องต่าง field กัน / id ซ้ำ 422 / id ต่าง booking 404 atomic / ห้องไม่ draft 422 atomic / overbook final-state / วันที่กลับข้าง 422 / ส่งเดี่ยว check_out ก่อน check_in เดิม 422)
- `test_scripts/test_draft_ops_remote.php` — เพิ่ม section 3.5 (batch 200 + total, id ซ้ำ 422, id แปลกปลอม 404, ไม่มี token 401, restore สถานะเดิมให้ section 4 ทำงานเหมือนเดิม)
- `docs/api_guide.md` — section ใหม่ระหว่าง PUT รายห้องกับ DELETE

### 🗄️ Migration Required
**ไม่ต้อง** — ไม่มี schema change

### 🧪 Test Results (2026-08-19)
- `php artisan test` — **232 passed (480 assertions)** (BookingTest 37 tests: 7 ใหม่ + 30 เดิม)
- `vendor/bin/pint --dirty` — ผ่าน (fixed style 1 จุดใน test script)


## ✅ ลบ payment_method ทุก flow + ปลด freeze payments (2026-08-19)

> **Flow การชำระเงินเหลือ "ส่งสลิป → รอแอดมินตรวจ" อย่างเดียว** — นายท่านสั่งลบ `payment_method` ออกจากทั้ง flow ใหม่ (`booking_confirmations`) และ legacy (`payments`) พร้อมปลด freeze ตาราง payments
>
> **Decisions (นายท่านเลือก):** ลบทั้งสองฝั่ง + unfreeze payments · `transfer_time` เป็น **optional** (`nullable|date|before_or_equal:now`) · `slip_image` บังคับเสมอ · `receipts` ยัง frozen · webhook ยัง 410

### 🎯 การเปลี่ยนแปลงหลัก

| ส่วน | เดิม | ใหม่ |
|---|---|---|
| `POST /bookings/{id}/confirm` | `payment_method` required (cash/credit_card/transfer) + slip/time เฉพาะ transfer | ลบ method · `slip_image` required เสมอ · `transfer_time` optional |
| `booking_confirmations` table | มี `payment_method` nullable | **drop column** |
| `payments` table (🔓 unfrozen) | มี `payment_method` NOT NULL | **drop column** |
| `POST /payments` + `POST /front-desk/{id}/payment` | ต้องส่ง `payment_method` | ไม่รับ/ไม่เก็บแล้ว (ส่งมาก็ถูก ignore) |
| Response ที่ serialize model | มี `payment_method` | หายไป (breaking — frontend `ku-home` ต้องเลิกอ่าน field นี้) |

### 📁 Files Changed
- Migration: ✨ `2026_08_19_100000_drop_payment_method_columns` (drop ทั้งสองตาราง, down() คืนเป็น nullable)
- Requests: ✏️ `ConfirmBookingRequest` (ลบ required_if ทั้งหมด) · `StorePaymentRequest` · `UpdatePaymentRequest`
- Controllers: ✏️ `BookingConfirmationController::confirm` (store slip ตรงๆ ไม่ต้อง hasFile guard) · `PaymentController::requestPayment` · `FrontDeskController::recordPayment`
- Models: ✏️ `BookingConfirmation` · `Payment` (ลบจาก fillable)
- Tests: ✏️ `BookingConfirmationTest` (rename `test_owner_can_submit_confirmation_with_slip` · `test_cash_payment_does_not_require_slip` → `test_transfer_time_is_optional` · `test_transfer_requires_slip_image` → `test_confirm_requires_slip_image`) · `PaymentTest` · `FrontDeskTest`
- Scripts: ✏️ `test_scripts/api_test_chain.php`, `api_test_remote.php`, `api_guide.php`
- Docs: ✏️ `api_guide.md` · `booking-verify-flow.md` · `database-er.md` · `AGENTS.md` (Frozen section)

### 🗄️ Migration Required
⚠️ **ต้องรัน `php artisan migrate`** — drop column `payment_method` จาก `booking_confirmations` + `payments` (ข้อมูลใน column นี้หายถาวร — ตั้งใจ)

### 🧪 Test Results (2026-08-19)
- `php artisan migrate` — ผ่าน (drop column ทั้งสองตาราง)
- `php artisan test` — **232 passed (481 assertions)** (BookingConfirmationTest 19 · PaymentTest 3 · FrontDeskTest 14 ผ่านครบ)
- `vendor/bin/pint --dirty` — ผ่าน (fixed 9 style issues รวม pre-existing ในไฟล์ที่แตะ)

---

## ✅ ระบบรูปจริงจัง: private disk + images table + signed URL (2026-08-19 #2)

> **สลิปเลิกเก็บบน public disk + path column แล้ว** — ย้ายมาเป็นระบบรูปกลางที่ปลอดภัยและขยายได้
>
> **Decisions (นายท่านเลือก):** Disk + `images` table polymorphic (ไม่เอา BLOB ใน DB — เหตุผล: มือใหม่ฝั่ง server + deploy บน company server, DB ต้องเบา, ย้ายไป S3/Supabase ภายหลังได้โดยไม่แก้ schema) · สลิปเป็น **private + ดูผ่าน signed URL อายุ 15 นาที** · ขอบเขตแบบเต็ม (ถอด draft `/upload-image`) · มี cleanup
>
> 🔐 **Amendment (26/10/26)** — เพิ่ม `auth:sanctum` + ownership check + `$hidden` (นายท่านสั่ง) — ดูท้ายหัวข้อนี้

### 🎯 การเปลี่ยนแปลงหลัก

| ส่วน | เดิม | ใหม่ |
|---|---|---|
| ที่เก็บไฟล์สลิป | `public` disk (`storage/app/public/slips/` — URL ถาวรใครมีลิงก์ก็เห็น) | **`local` private disk** (`storage/app/private/slips/` — เว็บเปิดตรงๆ ไม่ได้) |
| DB | path string ใน `booking_confirmations.slip_image` | **drop column** — สลิป 1 ใบ = 1 row ใน `images` (morph `slipImage()`) |
| `images` table | 🚧 draft (`url` + morph หลวม, ไม่มี index) | ของจริง: `path`/`disk`/`mime_type`/`size`/`original_name`/`uploaded_by` + morph index |
| ดูรูป | `Storage::url()` = URL ถาวร | **`GET /api/v1/images/{id}/file`** + signed URL อายุ 15 นาที (ออกให้เฉพาะ response ของเจ้าของ/admin) |
| `POST /upload-image` | 🚧 draft **ไม่มี auth** ใครก็อัปได้ | **ถอดออก** (route + `upload()` + `StoreImageRequest`) |
| ตอน booking ถูก hard-delete | ไฟล์สลิปตาย (path ค้างใน row ที่ cascade หาย) | `destroyBooking` + `CleanupExpiredDrafts` ลบ Image row ก่อน (hook ลบไฟล์ให้) |
| Cleanup | ไม่มี (ไฟล์สะสม) | **`app:cleanup-images`** รอบ 02:30: ไฟล์กำพร้า → ลบ · row กำพร้า → ลบ · rejected เกิน `SLIP_RETENTION_DAYS` (default 30) → ลบรูปคง confirmation · **verified ห้ามลบ** (หลักฐานการเงิน) |

> 🎯 **Amendment (08/12/26, wayfinder `booking-burst-hardening` ticket 02):** retention ทั้ง 3 ค่าของ `app:cleanup-images` (สลิป rejected 30 / evidence 365 / รูปแม่บ้าน 90 วัน) ย้ายจาก `env()` ตรง ๆ ใน `CleanupImages` ไปอ่านผ่าน **`config/image_retention.php`** แล้ว (ผูก env key ชื่อเดิม `SLIP_RETENTION_DAYS` / `CHECKIN_EVIDENCE_RETENTION_DAYS` / `HOUSEKEEPING_PHOTO_RETENTION_DAYS` — `.env` ทุกที่ใช้ต่อได้ทันที · default + ข้อความ log คงเดิมทุกตัว) — เหตุผล: `env()` คืน `null` เมื่อมีใครเปิด `config:cache` แล้ว retention เงียบ ๆ กลายเป็น default · มติ owner 2026-12-08: ทำเพื่อกันกับดักอนาคต **แต่ยังงดเปิด `config:cache`/`route:cache` บน server** · test เพิ่มใน `CleanupImagesTest` (override config เปลี่ยนอายุตัดจริง + ไม่ override = default 30/365/90 + verified ไม่ถูกแตะ)

### 🔐 RequireJsonAccept exemption (จุดเดียวในระบบ — บันทึกตามกติกา AGENTS.md)
`GET /images/{id}/file` ใช้ `->withoutMiddleware([RequireJsonAccept::class])` เพราะ frontend fetch รูปส่ง `Accept: image/avif,image/webp,...` (ไม่มี JSON/wildcard) — ไม่ exempt แล้วรูปทุกใบโดน 406 · route มี `auth:sanctum` + `signed` + `throttle:10,1` คุม · ผ่าน test `test_signed_url_accepts_image_accept_header` กัน regression

### 🔐 Amendment (26/10/26) — auth:sanctum + ownership check + $hidden

> **ที่มา:** owner ทบทวน design พบว่า "signed URL ออกให้เฉพาะผู้มีสิทธิ์" เป็นการคุมแบบ soft — URL ที่หลุด (log/cache) ใครก็เปิดได้ใน 15 นาที → นายท่านสั่งเพิ่ม token auth จริง + ซ่อน field ภายใน

- **กติกาสิทธิ์ `GET /images/{id}/file` (นายท่านเลือก "เก็บ signed URL + เพิ่ม auth" / "owner ตาม type"):**
  - `admin` ผ่านทุกประเภท · **เจ้าของตาม imageable:** `BookingConfirmation` (สลิป) / `BookingRoom` (evidence) → `booking.user_id` · `HousekeepingTask` (รูปเก็บห้อง) → `assigned_to` · type ไม่รู้จัก → **admin เท่านั้น (fail-closed)** · org booking (`user_id = null`) → admin เท่านั้น (เดียวกับ `showById`)
  - Response: ไม่มี token = **401** (ตรวจก่อน signature ตาม middleware priority) · token ถูกแต่ไม่ใช่เจ้าของ = **403** · signature พัง/หมดอายุ (login แล้ว) = **403** เหมือนเดิม
  - **ผลข้างเคียงที่ owner รับทราบ:** staff ยัง list evidence ได้ (role:admin,staff) แต่**เปิดไฟล์เองไม่ได้** — ถ้าหน้างาน staff ต้องเปิด ให้กลับมาเพิ่ม `staff` ใน allowed ที่ `ImageController::show`
- **`Image` model เพิ่ม `$hidden = [path, disk, imageable_id, imageable_type, uploaded_by, metadata]`** — JSON เหลือ `id/mime_type/size/original_name/category/timestamps/url` · `$hidden` กระทบเฉพาะ serialization — hook `deleting`, ImageController, `CleanupImages`, hand-built payload ใน FrontDesk/Dashboard controllers ใช้ attribute ตรง ๆ ไม่กระทบ
- **Frontend (repo ku-home) ต้องแก้ตาม:** เลิก `<img src="{url}">` → `fetch(url, { headers: { Authorization: Bearer } })` → `blob()` → `URL.createObjectURL` — `<img>` แนบ header ไม่ได้
- **bootstrap/app.php เพิ่ม 2 จุด (26/10/26):** `$middleware->redirectGuestsTo(fn () => null)` + `$exceptions->render(AuthenticationException → 401 JSON สำหรับ /api/*)` — เพราะ route นี้ exempt RequireJsonAccept ทำให้ request anonymous ที่ส่ง `Accept: image/*` ลุยถึง `Authenticate` แล้วเดิมพยายาม redirect `route('login')` (ไม่มีจริง) → 500 — ตอนนี้เป็น 401 JSON ตาม error shape ของระบบ
- **Signed URL ยังอยู่ครบ** (15 นาที, `SIGNED_URL_TTL_MINUTES`) — กลายเป็นชั้นที่ 2 เสริม token · test `BookingConfirmationTest` ที่ assert `signature=` ยังผ่าน

### 🧠 พฤติกรรมสำคัญที่ต้องจำ
- **`Image` model**: serialize แล้วมี appended `url` (signed URL สดทุกครั้ง) + field ภายในถูก `$hidden` (26/10/26) · **ลบ row = ลบไฟล์อัตโนมัติ** (hook `deleting`) — call site ไหนลบ Image ไม่ต้องลบไฟล์เอง
- `confirm()` เก็บไฟล์ใน transaction แต่ไฟล์ไม่ transactional → catch มี best-effort delete + command 02:30 เก็บรอยสอดคล้องอีกชั้น
- ไม่มี generic upload endpoint โดยตั้งใจ — รูปเกิดจาก flow ของเจ้าของเสมอ (วันนี้คือ confirm) เพื่อกันอัปโหลดอิสระแบบ draft เดิม
- **ทางไปต่อ:** `HousekeepingPhoto` (draft ลอย — มี model/migration/requests แต่ไม่มี route) ควรย้ายมาใช้ `images` table (morph `HousekeepingTask`) แล้ว drop ตาราง `housekeeping_photos` — ยังไม่ทำในรอบนี้

### 📁 Files Changed
- Migrations: ✨ `2026_08_19_110000_reshape_images_table` (drop+recreate — ตารางเดิมเป็น draft ไม่มีข้อมูล production) · `2026_08_19_110100_drop_slip_image_from_booking_confirmations`
- Models: ✏️ `Image` (เขียนใหม่หมด) · `BookingConfirmation` (ลบ fillable `slip_image` + เพิ่ม `slipImage()` morphOne)
- Controllers: ✏️ `BookingConfirmationController` (store local + สร้าง Image + eager `slipImage` ใน verify/reject/pending) · `ImageController` (เขียนใหม่: `show()` stream ไฟล์) · `BookingController::destroyBooking` (ลบรูปก่อน cascade)
- Routes: ✏️ `api.php` (ลบ `/upload-image` · เพิ่ม `images.file` signed) · `console.php` (schedule 02:30)
- Commands: ✨ `CleanupImages` · ✏️ `CleanupExpiredDrafts` (ลบรูปก่อนลบ booking)
- Requests: 🗑️ `StoreImageRequest`
- Tests: ✏️ `BookingConfirmationTest` (fake `local` disk + อ้าง morph แทน column) · ✏️ `BookingTest` (แก้ flaky `rand()` room_number → counter) · ✨ `ImageTest` · ✨ `CleanupImagesTest`
- Docs: ✏️ `api_guide.md` · `cline.md` (ไฟล์นี้) · `AGENTS.md`

### 🗄️ Migration Required
⚠️ **ต้องรัน `php artisan migrate`** (หรือ `migrate:fresh --seed` บน dev): ตาราง `images` ถูกสร้างใหม่ (ข้อมูล draft เดิมหาย — ตั้งใจ) + **drop column `booking_confirmations.slip_image`** (path เดิมอ่านไม่ได้อีก — dev-only) · สลิปเก่าใน `storage/app/public/slips/` ตัดทิ้งได้ด้วยมือ

### 🧪 Test Results (2026-08-19)
- `php artisan test` — **256 passed (553 assertions)** (BookingConfirmationTest 18 · ImageTest 7 · CleanupImagesTest 7 ผ่านครบ)
- `vendor/bin/pint --dirty` — ผ่าน (fixed 5 style issues)
- `php artisan migrate` (dev SQLite) — ผ่านทั้ง 2 migration


## ✅ Standardize PUT /bookings/{bookingId}/rooms payload key to `booking_rooms` (2026-08-19)

> **Standardize payload key** — เปลี่ยน head key ของ batch room update จาก `rooms` เป็น `booking_rooms` ให้สอดคล้องกับ `POST /bookings` และ `POST /bookings/{bookingId}/rooms`
>
> **Files Changed:**
> - `app/Http/Requests/UpdateBookingRoomsRequest.php` (`rooms` → `booking_rooms`)
> - `app/Http/Controllers/Api/V1/BookingController.php` (`$validated['rooms']` → `$validated['booking_rooms']`)
> - `tests/Feature/BookingTest.php` (update batch tests)
> - `test_scripts/test_draft_ops_remote.php` (section 3.5)
> - `docs/api_guide.md` & `AGENTS.md`

## ✅ Smart DB Diffing & Shape Checking for Booking Room Updates (2026-08-20)

> **Optimize room updates** — เพิ่ม logic "Smart DB Diffing" ในทั้ง `updateRoom` (single) และ `updateRooms` (batch) เพื่อป้องกันการเช็ค availability ที่หนักและป้องกันคำสั่ง SQL UPDATE ที่ซ้ำซ้อน
> 
> **ปัญหาเดิม:** การกดบันทึกโดยไม่เปลี่ยนข้อมูลอะไรเลย (เช่น กด save ห้องเดิม) ทำให้เกิด availability overlap check ที่ต้องดึงข้อมูลห้องเยอะมาก และ update timestamp ใน DB แม้ข้อมูลไม่เปลี่ยน
> 
> **สิ่งที่แก้ไข:**
> - เทียบ `$request` กับ current DB state ของ BookingRoom และ Addon (มีการ cast date และ bool เพื่อเปรียบเทียบ type ให้ตรงกัน)
> - **Shape change detection**: จะเช็ค availability/overlap ก็ต่อเมื่อมีการเปลี่ยน `room_type_id`, `check_in`, หรือ `check_out` จริงๆ
> - **Update prevention**: จะส่ง array ให้ Eloquent `update()` ก็ต่อเมื่อข้อมูลต่างจาก DB 
> - ปรับ payload `PUT /bookings/{bookingId}/rooms` (batch) ให้ return relation กลับมาครบ (`addon`, `roomType`, `room`) เหมือน endpoint เดี่ยว
> 
> **Files Changed:**
> - `app/Http/Controllers/Api/V1/BookingController.php` (updateRoom, updateRooms)
> - `tests/Feature/BookingTest.php` (เพิ่ม 2 tests สำหรับเช็ค smart diffing และ payload shape)
> - `docs/api_guide.md` (เพิ่ม note ⚡ Smart Diffing)

## 🚧 Paused Rate Limiting (Throttle) on Booking Creation & Add Rooms Endpoints (2026-08-20)

> **Pause throttle for development/testing** — ปลด middleware `throttle:5,1` ชั่วคราวออกจาก:
> - `POST /api/v1/bookings`
> - `POST /api/v1/bookings/{bookingId}/rooms`
>
> **Files Changed:**
> - `routes/api.php` (remove `throttle:5,1` on both routes + comment marker)
> - `tests/Feature/BookingTest.php` (update `test_create_booking_route_has_rate_limiting`)

## ✅ Return `booking_rooms` in Create Booking Response & Support Guest `firstName`/`lastName`/`email`/`phone` (2026-08-20)

> **Response & Schema Improvements** — ปรับปรุงการจองห้องพัก 2 ส่วนหลัก:
> 1. `POST /api/v1/bookings` (และ `POST /api/v1/bookings/{id}/rooms`) ส่งคืน `booking_rooms` array พร้อม eager loaded relations (`addon`, `room_type`, `room`) และ `confirmation` ใน response ทันที (ไม่ต้องยิง `GET /bookings/{id}` ซ้ำ)
> 2. แยกชื่อผู้เข้าพัก `guests.*` เป็น `firstName` และ `lastName` (รองรับทั้ง camelCase และ snake_case `first_name`/`last_name` พร้อม legacy `name` fallback) + เพิ่ม optional `email` และ `phone`
>
> **Files Changed:**
> - `app/Http/Requests/StoreBookingRequest.php`, `AddBookingRoomsRequest.php`, `UpdateBookingRoomRequest.php`, `UpdateBookingRoomsRequest.php`, `StoreBookingRoomRequest.php`
> - `app/Http/Controllers/Api/V1/BookingController.php` (`createBooking`, `addRooms`, `applyUserFilter`)
> - `app/Http/Controllers/Api/V1/FrontDeskController.php` (walk-in guest validation)
> - `app/Models/BookingRoom.php` (`getPrimaryGuestNameAttribute` accessors)
> - `tests/Feature/BookingTest.php`
> - `test_scripts/test_create_booking_remote.php` (remote live domain test script)
> - `docs/api_guide.md` & `cline.md`
>
> **Testing:**
> - PHPUnit: `259 passed (610 assertions)`
## ✅ Remove `guests.*.is_ku_member` + Drop `booking_rooms.has_children` (2026-08-21)

> **Schema Cleanup & Simplification** — ลบฟิลด์ที่ไม่จำเป็นออกจากการจองห้องพัก:
> 1. **`guests.*.is_ku_member`**: ลบ validation rules ออกจากทุก FormRequest และ Controller พร้อมเพิ่ม `stripGuestFields()` เพื่อ strip `is_ku_member` ออกจาก guests JSON ก่อนบันทึกหรือทำ dirty diffing (หาก client เก่าส่งมาจะถูก ignore เงียบๆ) — **คง `users.is_ku_member` ระดับ User ไว้ตามเดิม**
> 2. **`booking_rooms.has_children`**: ลบ validation rules, Model `$fillable` และ `$casts` (`PgBoolean`), และสร้าง migration drop column `has_children` ออกจากตาราง `booking_rooms`
> 3. **`addons.breakfast`**: คงไว้ทั้งหมด (nullable/optional) ตามเดิม
>
> **Files Changed:**
> - `app/Http/Requests/StoreBookingRequest.php`, `AddBookingRoomsRequest.php`, `StoreBookingRoomRequest.php`, `UpdateBookingRoomRequest.php`, `UpdateBookingRoomsRequest.php`
> - `app/Http/Controllers/Api/V1/BookingController.php`, `FrontDeskController.php`
> - `app/Models/BookingRoom.php`
> - `database/migrations/2026_08_21_100000_drop_has_children_from_booking_rooms_table.php` (New migration)
> - `tests/Feature/BookingTest.php`, `FrontDeskTest.php`, `StatusChangeLogTest.php`, `tests/Unit/BookingStateTest.php`, `tests/Unit/RoomAllocator/RoomAllocatorIntegrationTest.php`
> - `docs/api_guide.md`, `docs/booking-verify-flow.md`, `docs/database-er.md`
> - `postman/KU_HOME_API.postman_collection.json`
> - `test_scripts/api_guide.php`, `api_test_chain.php`, `api_test_remote.php`, `test_create_booking_remote.php`, `test_batch_rooms_multi_remote.php`, `test_draft_ops_remote.php`
>
> **Testing:**
> - PHPUnit: Full suite `259 passed (609 assertions)`


## ✅ Refactor `/unavailable-dates` เป็นราย room type (2026-08-23)

> **Breaking Change (response shape)** — `GET /v1/unavailable-dates` เดิมคืน flat list `unavailable_dates` วันที่ **ทุก room type เต็มพร้อมกัน** (รวมทุกประเภทเป็น list เดียว) → ตอนนี้คืน **แยกราย room type** ผ่าน `room_types[]` เหมือน `/availability-per-day` และ `/availability-ranges`
>
> **Response ใหม่:**
> ```
> room_types: [
>   { room_type_id, name_en, name_th, unavailable_dates: [Y-m-d, ...] }
> ]
> ```
> - sold-out logic ต่อ type = `total_rooms > 0 && occupied >= total_rooms` — เหมือน `availabilityRanges` เป๊ะ (type ไม่มีห้องขาย `total=0` → `unavailable_dates: []` ไม่ถือว่า sold-out ทุกวัน)
> - ลบ degenerate guard เดิม ("ไม่มี room type / sum(total)=0 → คืน `[]`") — per-type logic + เงื่อนไข `total > 0` จัดการกรณีนี้เองตามธรรมชาติ
> - ถ้า frontend อยากได้พฤติกรรมเดิม (วันที่จองไม่ได้เลยทุกประเภท) → intersect `unavailable_dates` ของทุก type ฝั่ง client
> - validation (`start_date`/`end_date` required) + DoS guard (cap 366 คืน) + occupied matrix approach คงเดิมทุกอย่าง
>
> **Files Changed:**
> - `app/Http/Controllers/Api/V1/RoomController.php` — rewrite `unavailableDates()` (comment header อธิบาย diff กับ `availabilityRanges`)
> - `tests/Feature/RoomTest.php` — rewrite 2 tests เดิมเป็น per-type + เพิ่ม `test_unavailable_dates_type_with_no_sellable_rooms_is_never_sold_out`
> - `docs/api_guide.md` — อัปเดต section `/unavailable-dates` + ระบุ BREAKING
> - `postman/KU_HOME_API.postman_collection.json` — rename entry "Flat" → "Per-Type"
>
> **Testing:**
> - `php artisan test --filter=RoomTest` — `19 passed (60 assertions)` (รวม unavailable-dates 4 tests)

## ✅ Mock Endpoint + Default Window (today → +6 เดือน) สำหรับ Availability Endpoints (2026-08-24)

> **Feature & DX Improvement** — เพิ่ม mock sold-out intervals endpoint สำหรับ frontend testing และปรับ default date window สำหรับ 3 availability endpoints:
> 1. **`GET /api/v1/mock/availability-ranges` (Mock endpoint):**
>    - สร้าง `MockController@availabilityRanges` พร้อม `🚧 DRAFT / TESTING`
>    - ไม่อ่านข้อมูล DB — วันที่คำนวณสัมพันธ์กับ `Carbon::today()` (ไม่มีวันหมดอายุ, window = today → today+30):
>      - **Superior** (fake UUID `...0001`): 2 intervals (`[today+5, today+8]`, `[today+15, today+18]`)
>      - **Deluxe** (fake UUID `...0002`): 1 interval (`[today+10, today+12]`)
>      - **Suite** (fake UUID `...0003`): 0 intervals (`[]`)
>    - Response shape & message ตรงกับ endpoint จริงทุกประการ
>    - 🗑️ **Deletion plan (ตัดสินใจแบบ doc-only — ไม่ใส่ env gate, 24/08/26):** ลบ endpoint นี้ (controller + route + tests + docs) เมื่อ frontend ย้ายไปใช้ `/availability-ranges` จริง — **อย่าปล่อยขึ้น production**
> 2. **Default Window `today → today+6 เดือน` เมื่อไม่ส่ง params:**
>    - แก้ไข 3 endpoints ใน `RoomController`: `/availability-per-day`, `/availability-ranges`, `/unavailable-dates`
>    - ใช้ `$request->mergeIfMissing(['start_date' => today])` และ `$request->mergeIfMissing(['end_date' => start + 6 เดือน])` ก่อน validation
>    - หากส่ง `start_date` อย่างเดียว → `end_date` default เป็น `start_date + 6 เดือน`
>    - Validation rules & 422 error shape คงเดิมทุกกรณี
>
> **Files Changed:**
> - `app/Http/Controllers/Api/V1/MockController.php` (New controller)
> - `app/Http/Controllers/Api/V1/RoomController.php` (`availabilityPerDay`, `availabilityRanges`, `unavailableDates`)
> - `routes/api.php` (Register mock route)
> - `tests/Feature/RoomTest.php` (Update default window tests + add mock endpoint test)
> - `docs/api_guide.md` & `cline.md`
>
> **Testing:**
> - `php artisan test --filter=RoomTest` — `22 passed (81 assertions)`
> - Full PHPUnit suite: `263 passed (634 assertions)`

## ✅ Booking Container เพิ่ม state `pending` ก่อน `paid` (2026-08-25)

> **State Machine Change** — booking container มี state `pending` แล้ว mirror กับ `BookingConfirmation` flow:
> ก่อนหน้านี้ user ส่งสลิป = booking `draft → paid` + `is_paid=true` **ทันทีทั้งที่ยังไม่มีใครตรวจ** — ทำให้ 'paid' โกหก (และถ้า admin reject สลิป booking จะค้าง `paid` ตลอดไป = dead-end)

**Flow ใหม่:**
1. user `POST /bookings/{id}/confirm` → confirmation `pending` + booking `draft → pending` (ยังไม่ set is_paid)
2. admin verify → confirmation `verified` + booking `pending → paid → confirmed` + `is_paid=true` (ทำใน transaction เดียว)
3. admin reject → confirmation `rejected` + booking `pending → draft` (กลับ draft ให้ user ส่งสลิปใหม่ = row ใหม่)

**Transition map ที่เปลี่ยน (`Booking::transitionStatus()`):**
- เพิ่ม: `draft → pending` (user, guest, admin) · `pending → paid` (admin) · `pending → draft` (admin)
- **ตัด `user`/`guest` ออกจาก `draft → paid`** — เหลือ admin, system เท่านั้น (เงินสดหน้าเคาน์เตอร์ FrontDesk / webhook อนาคต) — user ต้องผ่าน pending เสมอ

**จุดที่ไม่เปลี่ยน (ตรวจสอบแล้ว):**
- Availability queries ทั้งหมด (`draft,confirmed,checked_in`) เช็คที่ **BR-level** status — BR state machine ไม่กระทบ
- `CleanupExpiredDrafts` ยังลบเฉพาะ `draft` — **pending ที่หมด deadline ไม่ถูกลบ** (เงินอาจโอนแล้ว รอ admin ตรวจ; reject แล้วกลับ draft จะถูกเก็บเอง)
- `PUT /bookings/{id}/status` (เดิม `PUT /bookings/update/{id}`) validation `in:draft,paid,confirmed,complete` — ไม่เพิ่ม `pending` (pending เกิดจาก slip submission เท่านั้น)
- แก้/ลบ booking rooms ยังจำกัดเฉพาะ `draft` — booking ระหว่าง `pending` แก้ไม่ได้ (สลิกกำลังรอตรวจ)
- FrontDesk `recordPayment` `draft → paid` (role admin) ยังใช้ได้ตามเดิม

**Legacy data:** ก่อน deploy ถ้ามี booking ค้าง `paid` ที่ confirmation ยัง `pending` — verify ยังทำงาน (branch `if status === 'paid'` เก็บไว้ → confirmed ได้เลย)

**Files Changed:**
- `app/Models/Booking.php` (transitionStatus map + docblock)
- `app/Http/Controllers/Api/V1/BookingConfirmationController.php` (confirm/verify/reject + is_paid ย้ายไป set ตอน verify)
- `tests/Unit/BookingStateTest.php` (pending transitions + user draft→paid ต้อง fail แล้ว)
- `tests/Feature/BookingConfirmationTest.php` (assert ใหม่ + full-flow test)
- `tests/Feature/StatusChangeLogTest.php` (draft→paid by user → draft→pending by user)
- `docs/api_guide.md`, `AGENTS.md`, `cline.md`

**Testing:**
- Full PHPUnit suite: `270 passed (650 assertions)`

## ✅ Booking Container เพิ่ม state `verify_error` แทนการกลับ `draft` เมื่อ admin reject สลิป (2026-08-25)

> **State Machine Refinement** — เมื่อ admin reject สลิป (`PUT /booking-confirmations/{id}/reject`) booking จะเปลี่ยนเป็น `verify_error` แทนการกลับเป็น `draft`
> เพื่อแยกแยะสถานะ "สลิปมีปัญหา/ไม่ผ่าน" ออกจาก "การจองใหม่ที่ยังไม่เคยส่งสลิป"

**Flow:**
1. user `POST /bookings/{id}/confirm` → confirmation `pending` + booking `draft → pending` (หรือ `verify_error → pending`)
2. admin verify → confirmation `verified` + booking `pending → paid → confirmed` + `is_paid=true`
3. admin reject → confirmation `rejected` + booking `pending → verify_error` (รอ user ส่งสลิปใหม่)
4. user re-submit → booking `verify_error → pending` (ส่งใหม่ได้เสมอแม้ payment_deadline ผ่านไปแล้ว)

**จุดสำคัญ:**
- `verify_error` **ไม่ถูก `CleanupExpiredDrafts` ลบ** (ห้องยังถูก hold ไว้ตาม availability และรอ user ส่งสลิปใหม่เมื่อไหร่ก็ได้)
- `POST /bookings/{id}/confirm` ตรวจ `payment_deadline` เฉพาะสถานะ `draft` เท่านั้น — สถานะ `verify_error` ได้รับการยกเว้นให้ส่งใหม่ได้ตลอด
- ทางออกเดียวของ `verify_error` คือการส่งสลิปใหม่ (`verify_error → pending`)

**Files Changed:**
- `app/Models/Booking.php` (`transitionStatus` validTransitions map + docblock)
- `app/Http/Controllers/Api/V1/BookingConfirmationController.php` (confirm guard รับ `['draft', 'verify_error']` + skip deadline guard สำหรับ `verify_error` + reject transition ไป `verify_error`)
- `tests/Unit/BookingStateTest.php` (test valid `pending → verify_error`, `verify_error → pending`, and invalid transition guards)
- `tests/Feature/BookingConfirmationTest.php` (assert reject gives `verify_error`, re-submit from `verify_error`, and re-submit after deadline expired)
- `docs/api_guide.md`, `AGENTS.md`, `docs/booking-verify-flow.md`, `docs/database-er.md`, `postman/KU_HOME_API.postman_collection.json`, `cline.md`

**Testing:**
- Full PHPUnit suite: `278 passed (662 assertions)`


## ✅ Addon early check-in / late check-out: default rate 100 THB + response booleans + late_checkOut typo family fix (2026-08-26)

> **3 เรื่องใน task เดียว** — ปรับ default rate, เพิ่ม boolean ใน response ให้ format เหมือนตอน create, และคุม booking-room format ให้เหมือนกันทุก endpoint
> (พบบั๊กพันธุ์เดียวกันซ้อนอยู่ 3 จุด แก้ครบในรอบเดียว)

**1) Default rate ปรับลด:**
- `early_checkin` / `late_checkout`: 30000 → **10000 satang (100 THB)** ทั้งคู่
- แก้ทั้ง `GlobalRateSeeder` + data migration `2026_08_26_100000_update_early_late_addon_default_rates.php` (DB เดิมไม่ต้อง fresh reseed; down คืน 30000)
- ไม่แต้ `addons` rows เดิมราย booking (นโยบาย freeze ราคาตอนคิดแล้ว)

**2) Response booleans (format เหมือนตอน create):**
- `Addon::$appends = ['early_checkin', 'late_checkout']` + accessors derive จาก `*_price > 0`
- ทุก API ที่ serialize addon (create/add/update/batch-update/getBookings/showById/assign-rooms) ได้ boolean ชื่อ field เดียวกับ input `addons.early_checkin` / `addons.late_checkout` อัตโนมัติ

**3) Booking-room format เดียวกันทุก API:**
- `autoAssignRooms` เดิม load แค่ `bookingRooms.room` → ตอนนี้ `addon` + `roomType` + `room` ครบเหมือน endpoint อื่นทุกตัว

**🐞 Bug fix — `lateCheckOut_price` typo family (พบระหว่างเขียน regression test):**
- Column จริงคือ `late_checkOut_price` (c เล็ก) แต่โค้ดเขียน `lateCheckOut_price` (C ใหญ่) 3 จุดใน `BookingController`:
  1. `updateRoom`/`updateRooms` fallback เวลาไม่ส่ง `addons` key → อ่านไม่เจอ → **late checkout ถูก reprice เป็น 0 เงียบๆ**
  2. `$addonData` array key ผิด → dirty-check เทียบของผิด → **แก้ราคา late checkout ผ่าน update ห้องไม่ได้เลยตลอดมา**
  3. `recalculateBookingTotal()` → **ราคา late checkout หายจาก total_amount ทุกครั้งที่คิดยอดใหม่** (บั๊กเงินจริง)
- แก้ทั้ง 3 จุดเป็น `late_checkOut_price`

**Files Changed:**
- `database/seeders/GlobalRateSeeder.php` (rate 10000 ทั้งคู่)
- `database/migrations/2026_08_26_100000_update_early_late_addon_default_rates.php` (ใหม่ — data migration)
- `app/Models/Addon.php` ($appends + accessors)
- `app/Http/Controllers/Api/V1/BookingController.php` (typo 3 จุด + autoAssignRooms relations)
- `tests/Feature/BookingTest.php` (response booleans + regression ไม่ส่ง addons ต้องคงราคา + เปิด/ปิดผ่าน addons ต้องเขียนได้)
- `tests/Feature/GlobalRateSeederTest.php` (ใหม่ — ตรวจค่า seed)
- `docs/api_guide.md`, `cline.md`

**Testing:**
- Full PHPUnit suite: `287 passed (696 assertions)` (เดิม 285 — เพิ่ม 3 tests ใหม่ ลบ 1 รวม)


## ✅ Booking Room JSON format refactor across all APIs (2026-08-26)

> **Refactor Booking Room JSON response format across all endpoints** — frontend ใช้ `room_type_id` / `room_id` lookup ข้อมูลห้องเองโดยตรง จึงตัด `room_type` / `room` nested object ออก และย้าย `early_checkin` / `late_checkout` boolean ขึ้นมาอยู่ที่ระดับ `booking_room`

**1)ย้าย boolean early_checkin / late_checkout ขึ้นระดับ booking_room:**
- `BookingRoom::$appends = ['early_checkin', 'late_checkout']` + accessors `getEarlyCheckinAttribute()` / `getLateCheckoutAttribute()` derive จาก `$this->addon?->early_checkIn_price > 0` และ `$this->addon?->late_checkOut_price > 0`
- `Addon` ถอด `$appends` + accessors ออก (เก็บเฉพาะ field ราคาและจำนวน)

**2) ซ่อน room_type / room relations จาก JSON serialization:**
- `BookingRoom::$hidden = ['roomType', 'room']` ป้องกันการหลุดของ relation object ในทุก response
- `BookingController` trim eager loading 7 จุด (`getBookings`, `addRooms`, `updateRoom`, `updateRooms`, `createBooking`, `showById`, `autoAssignRooms`) ให้โหลดเฉพาะ `bookingRooms.addon` (คง `recalculateBookingTotal` ที่ใช้ `$br->roomType` ภายใน)

**Files Changed:**
- `app/Models/BookingRoom.php` ($appends, $hidden, accessors)
- `app/Models/Addon.php` (ลบ $appends และ accessors)
- `app/Http/Controllers/Api/V1/BookingController.php` (trim eager loading 7 จุด)
- `tests/Feature/BookingTest.php` (อัปเดต 4 tests: `test_authenticated_user_can_create_booking`, `test_create_booking_returns_early_late_boolean_addons`, `test_update_room_without_addons_key_keeps_early_late_prices`, `test_batch_update_booking_rooms_returns_mutated_rooms`)
- `test_scripts/api_guide.php` (step 8b ใช้ `room_id` ตรงๆ)
- `test_scripts/test_create_booking_remote.php` (เช็ค `room_type_id` + booleans)
- `docs/api_guide.md` (อัปเดต 7 response examples + schema tables)
- `cline.md`


## ✅ Implement Discount System v2.1 (2026-08-27)

> **Implement Discount System v2.1** — ระบบส่วนลดสำหรับห้องพักแบบครบวงจร (Admin CRUD, Quota Pools, Lifecycle Redemptions, Real-time Repricing, Preview Endpoints) ตามสเปก D1–D13

### 📋 Key Decisions & Architecture (D1–D13)
- **D1 ฐานคำนวณส่วนลด:** เฉพาะค่าห้องพัก (`room_amount = rate × nights`) — ค่า addon (breakfast, extra bed, early check-in, late check-out) ไม่ถูกหักส่วนลด
- **D2 Discount Types:** `percent` (1–100), `fixed` (satang ต่อ booking_room), `set_room_price` (satang ราคาห้องต่อคืน)
- **D3 Targeting:** `room_type_ids` (JSON nullable) — `null` = ใช้ได้ทุกประเภทห้อง
- **D4 Windows:** `usable_from/until` (datetime vs now) + `stay_from/until` (date vs check_in/check_out)
- **D5–D6 Quotas & All-or-Nothing:** 1 eligible booking_room = 1 slot; ทั้ง global (`max_uses`) และ per-user (`max_uses_per_user`) นับรวม `held` + `used`; ถ้า quota เหลือไม่พอ $K$ ห้อง จะปฏิเสธ 422 ทั้งชุด
- **D7–D8 Lifecycle & Auto-Release:** apply บน draft → `held` (คงค้างตลอด `pending` / `verify_error` / resubmit); เข้า `paid` หรือ `confirmed` → `used` ถาวรผ่าน hook ใน `Booking::transitionStatus()`; คืน slot อัตโนมัติด้วย DB Foreign Key cascade เมื่อลบ booking, booking_room หรือโค้ด
- **D9 Single Source of Truth:** `DiscountService` (`app/Services/Discount/DiscountService.php`) จัดการ quota, reprice, apply, remove ทั้งหมด
- **D10 Known Behavior:** booking `verify_error` ที่ user ทิ้งไว้ = HELD slot ค้าง (เหมือนห้องที่ค้าง)
- **D11 Oversell Protection:** pessimistic lock (`lockForUpdate()`), post-insert assertion ใน transaction เดียวกัน

### 📁 Files Changed
- **Migrations:** ✨ `database/migrations/2026_08_27_110000_create_discount_system_tables.php` (ตาราง `discounts`, `discount_redemptions`, เพิ่ม `discount_code` ใน `bookings` และ `room_amount`, `discount_amount` ใน `booking_rooms`)
- **Models:** ✨ `app/Models/Discount.php` (`PgBoolean` cast, uppercase code mutator) · ✨ `app/Models/DiscountRedemption.php` · ✏️ `app/Models/Booking.php` (fillable + hook `transitionStatus`) · ✏️ `app/Models/BookingRoom.php` (fillable + integer casts)
- **Services:** ✨ `app/Services/Discount/DiscountService.php` (`applyToDraft`, `removeFromDraft`, `isEligible`, `computeForRoom`, `reprice`)
- **Controllers:** ✨ `app/Http/Controllers/Api/V1/DiscountController.php` (`preview`, `index`, `store`, `update`, `toggleActive`) · ✏️ `app/Http/Controllers/Api/V1/BookingController.php` (ลบ draft `validateDiscount`, เพิ่ม `setDiscountCode`, `destroyDiscountCode`, integrate ใน `createBooking`, `addRooms`, `updateRoom`, `updateRooms`, `destroyRoom`, `recalculateBookingTotal`)
- **Requests:** ✏️ `app/Http/Requests/StoreBookingRequest.php` (เพิ่ม `discount_code` rule & messages)
- **Routes:** ✏️ `routes/api.php` (ลบ draft route, เพิ่ม `POST /discounts/validate`, `PUT/DELETE /bookings/{id}/discount-code`, admin routes `/discounts*`)
- **Seeders:** ✨ `database/seeders/DiscountSeeder.php` (`WELCOME10`) · ✏️ `database/seeders/DatabaseSeeder.php`
- **Tests:** ✨ `tests/Feature/DiscountTest.php` (26 test cases ครบทุก scenario)
- **Docs:** ✏️ `docs/api_guide.md` · ✏️ `AGENTS.md` · ✏️ `cline.md`

### 🗄️ Migration Required
⚠️ **ต้องรัน `php artisan migrate`** (หรือ `migrate:fresh --seed` บน dev)

### 🧪 Test Results
- `php artisan test` — **313 passed (810 assertions)** (100% green full suite)
- `vendor/bin/pint --dirty` — ผ่าน (clean code style)

### 🔧 Scrutinize Fixes (2026-08-27, ต่อจาก review) — bug #42–#45

> ผลจากการ scrutinize แบบ end-to-end: พบ 7 findings, แก้ 5 ข้อ + เพิ่ม regression tests 7 cases (`DiscountTest` → **33 passed**)

- **#42 Validation error กลายเป็น HTTP 500:** `BookingController::setDiscountCode()` เรียก `$request->validate()` ใน try/catch `\Exception` — `ValidationException` มี `getCode()=0` ตกไป branch 500. **Fix:** rethrow `ValidationException` ก่อน generic catch (คืน 422 มาตรฐาน Laravel)
- **#43 Admin rename โค้ดที่มี hold = draft พัง:** `bookings.discount_code` เป็น string snapshot — rename แล้ว `reprice()`/re-apply หาโค้ดไม่เจอ → hold ค้างแต่ส่วนลดหาย แก้ draft ไม่ได้. **Fix:** closure rule ใน `DiscountController::update()` ปฏิเสธ (422) การเปลี่ยน `code` เมื่อ `$discount->redemptions()->exists()` — ส่งชื่อเดิม (case-insensitive match) ยังเป็น no-op ได้; rename ได้ปกติเมื่อไม่มี redemption. *ระยะยาว: พิจารณา FK `discount_id` แทน string*
- **#44 Half-set stay window:** validation เดิมยอมรับ `stay_from` อย่างเดียว แต่ `isEligible()` ตีความเป็น "ไม่ eligible ทุกห้อง" → preview 200 แต่ apply 422. **Fix:** `required_with` บังคับเป็นคู่ทั้ง store/update
- **#45 Duplicate code ต่าง case → 500:** DB unique rule จับไม่ได้ (`welcome10` vs `WELCOME10`) — mutator uppercase ก่อน insert เลยชน QueryException. **Fix:** closure rule เช็ค case-insensitive ทั้ง store/update (update exclude ตัวเอง)
- **Dead code cleanup:** ลบ `recalculateBookingTotal()` (ไม่มี caller แล้วหลังย้ายไป `DiscountService::reprice()`), ลบ `$totalAmount`/`$subtotal` ที่ unused ใน `createBooking` (เก็บ `$addedAmount` ใน addRooms — ยังใช้ใน response)
- **Known behavior (documented แทน fix):** admin ปิด/หมดอายุโค้ดที่ถืออยู่ = hold+ส่วนลดค้างใน draft แต่แก้ห้อง 422 จน user DELETE โค้ด — เขียน frontend contract ไว้ใน `docs/api_guide.md` แล้ว
- **Tests:** ✏️ `tests/Feature/DiscountTest.php` +7 regression cases (missing-code 422, non-owner 403, non-draft 422, duplicate-case 422, rename-blocked/rename-ok, stay-window pair)
- Final: `php artisan test` — **320 passed (837 assertions)** · `vendor/bin/pint --dirty` — ผ่าน

### 🌐 Real-domain Verification (2026-08-27) — Discount v2.1 LIVE ✅

> 🎟️ สร้าง `test_scripts/test_discount_remote.php` (pattern เดียวกับ `test_*_remote.php`: env `KUHOME_BASE_URL`, register throwaway user, admin login) — รันสำเร็จ **19/19 checks** บน `https://ku-home.ku.ac.th/backend/api/v1`

- **ยืนยันว่า v2.1 deploy แล้วจริง:** CRUD `/discounts`, preview quota, apply/remove code + พฤติกรรม fix #42–#45 (422 ทุกกรณี boundary) ตอบถูกต้องบน domain จริงทั้งหมด
- คณิตเงินเป๊ะบน rate จริงของ server: 2000 → 1500 (25%), `room_amount`/`discount_amount` snapshot ครบ, DELETE code คืนยอดเต็ม
- ⚠️ **บทเรียน WAF/throttle:** domain KU throttles ถี่กว่า throttle config ใน app (โดน 429 ง่ายใน burst) → script ต้อง pacing ~1.5s/request + retry-once-หลังพัก 65s; remote scripts ต่อๆ ไปควรใช้ wrapper pattern เดียวกัน
- ⚠️ **PHP gotcha ที่ไม่ควรซ้ำ:** `?? 'x' === null` fail เสมอเมื่อ success case ของ field คือ `null` (JSON `discount_code:null`) — assert field-null ด้วย `array_key_exists()` + `=== null` เท่านั้น
- Cleanup ท้าย run: draft booking hard-delete ✓, โค้ด throwaway toggle inactive ✓ (rows user/code inactive ค้าง 1-2 แถว/run = by design, FK restrict ป้องกัน DELETE)


## ✅ Early/Late Check-in/out คิดรายชั่วโมง (100 ฿/ชม.) + ลบ boolean ทั้งระบบ (2026-08-27)

> **Hourly Early/Late Check-in/out Refactor** — เปลี่ยนการคิดค่า early check-in / late check-out จาก flat ราคาเดียวต่อห้อง เป็นสูตรรายชั่วโมง (`ราคา = จำนวนชั่วโมง (int 0–5) × ราคา/ชม. จาก global_rates`) พร้อมลบ boolean ทั้งระบบตามเอกสาร [`docs/early-late-hourly-plan.md`](./docs/early-late-hourly-plan.md)

### 🎯 การเปลี่ยนแปลงหลัก
1. **สูตรคิดเงินรายชั่วโมง:**
   - `global_rates` code `early_checkin` / `late_checkout` (10000 satang = 100 ฿) ตีความใหม่เป็นราคาต่อชั่วโมง (ไม่ต้องแก้ค่าในตาราง)
   - `Addon` table เพิ่มคอลัมน์ `early_hours` (int, default 0) และ `late_hours` (int, default 0)
2. **ลบ boolean ทั้งระบบ (Breaking Change):**
   - **Input:** `addons.early_checkin` / `addons.late_checkout` เปลี่ยน type จาก `boolean` → `integer` (0–5 ชม.) ส่ง `true`/`false` จะได้ HTTP `422 Unprocessable Content`
   - **Response:** ลบ `$appends = ['early_checkin', 'late_checkout']` และ accessors `getEarlyCheckinAttribute()` / `getLateCheckoutAttribute()` ออกจาก `BookingRoom` — response ไม่มี boolean บน booking_room แล้ว (ดูจาก `addon.early_hours` / `addon.late_hours` แทน)
3. **Helper ศูนย์กลางใน `BookingController`:**
   - เพิ่ม private helper `resolveEarlyLate(?array $addonInput, ?Addon $existing = null): array` จัดการ fallback เมื่อ partial update ไม่ส่ง `addons` key มา
   - รองรับทั้ง 4 code paths: `createBooking`, `addRooms`, `updateRoom`, `updateRooms` (batch)

### 📁 Files Changed
- **Migration:** ✨ `database/migrations/2026_08_27_120000_add_early_late_hours_to_addons_table.php` (เพิ่ม `early_hours`, `late_hours` และ backfill แถวเดิมที่มีราคา > 0 ให้เป็น 1 ชม.)
- **Models:**
  - ✏️ `app/Models/Addon.php` (เพิ่ม `early_hours`, `late_hours` ใน `$fillable` และ `$casts`)
  - ✏️ `app/Models/BookingRoom.php` (ลบ `$appends` และ accessors `getEarlyCheckinAttribute`, `getLateCheckoutAttribute`)
- **Requests:** ✏️ `StoreBookingRequest.php`, `AddBookingRoomsRequest.php`, `UpdateBookingRoomRequest.php`, `UpdateBookingRoomsRequest.php` (กฎ `['nullable', 'integer', 'min:0', 'max:5', ...]` + ข้อความเตือนภาษาไทย)
- **Controllers:** ✏️ `app/Http/Controllers/Api/V1/BookingController.php` (คิดราคาแบบรายชั่วโมง 4 จุด + helper `resolveEarlyLate`)
- **Tests:** ✏️ `tests/Feature/BookingTest.php` (อัปเดต test เดิม + เพิ่ม tests ใหม่: boolean rejection 422, range validation 422, batch update repricing)
- **Docs & Scripts:**
  - ✏️ `docs/api_guide.md` (ปรับ schema tables, validation rules, request/response samples)
  - ✏️ `docs/database-er.md` (เพิ่ม columns ใน entity `ADDONS`)
  - ✏️ `docs/booking-verify-flow.md` (อัปเดต payload)
  - ✏️ `test_scripts/api_guide.php`, `test_scripts/api_test_remote.php`, `test_scripts/test_create_booking_remote.php` (เปลี่ยน payload/assertions เป็น hourly)

### 🗄️ Migration Required
⚠️ **รัน `php artisan migrate`** (additive migration — ปลอดภัยสำหรับ dev/prod)

### 🧪 Test Results
- `php artisan test` — **323 passed (853 assertions)** (100% green full suite)
- `vendor/bin/pint --dirty` — ผ่าน (clean code style)



## ✅ Bed Type Rename: double|twin → twin|king_size (2026-08-27)

> 🏨 เปลี่ยนชุดค่า bed_type ของระบบ + สลับชนิดเตียงต่อชั้น — floor 8 = `king_size` ทุกห้อง, ชั้นอื่น = `twin`

### 🎯 Why
- ผู้ใช้ (owner) สั่งเปลี่ยน vocabulary: เดิม `{double, twin}` → ใหม่ `{twin, king_size}` พร้อมกันกับการสลับชนิดห้องรายชั้น
- Semantic mirror ของของเดิมเป๊ะ: `bed_preference` ขอเฉพาะ "ชนิดพิเศษประจำชั้น 8" ได้ห้องเดียว — เดิมคือ 'twin', ใหม่คือ 'king_size' (null = any คงเดิม)

### 🔁 Value Mapping (Breaking Change ต่อ API consumer)
| | เดิม | ใหม่ |
|---|---|---|
| ห้องชั้น 5,6,7,9 (`bed_type`) | `'double'` | `'twin'` |
| ห้องชั้น 8 (`bed_type`) | `'twin'` | `'king_size'` |
| `booking_rooms.bed_preference` ที่ request ได้ | `'in:twin'` | `'in:king_size'` |

- Algorithm ไม่แตะ logic เลย — `matchesBedPreference()` เป็น generic equality อยู่แล้ว, `CostCalculator` penalty (+100) คงเดิม, `BookingPriority` generalize `$hasTwin` → `$hasBedPref` (`!== null`, sort position เดิม)
- `RoomDto::fromModel` default fallback → `'twin'`
- ⚠️ **Frontend (ku-home) ต้องเปลี่ยน payload จาก `"twin"` → `"king_size"`**

### 📁 Files Changed
- **Migration:** ✨ `database/migrations/2026_08_27_160317_change_bed_types_to_twin_king_size.php` — widen varchar(8)→varchar(16) เฉพาะ pgsql (พร้อม `SET DEFAULT 'twin'`) + backfill data (rooms ทุกห้อง → twin, ชั้น 8 → king_size, bed_preference 'twin' → 'king_size')
- **Legacy migrations edited** (เพื่อให้ `migrate:fresh` ได้ schema ตรง vocabulary ใหม่): `2026_07_13_105530` (width 16 + default 'twin'), `2026_07_13_105531` (width 16)
- **Seeder:** ✏️ `RoomSeeder.php` — ternary ชั้น 8 = king_size, อื่นๆ twin
- **Requests:** ✏️ `UpdateBookingRoomRequest.php`, `UpdateBookingRoomsRequest.php` — `in:king_size` + message
- **Allocator:** ✏️ `Dto/RoomDto.php`, `Dto/BookingRequestDto.php`, `CostCalculator.php` (comments), `BookingPriority.php` (hasBedPref)
- **Tests:** ✏️ `RoomAllocatorIntegrationTest.php` (rename test → `test_king_size_preference_picks_floor_8_rooms`), `CostCalculatorTest.php`, `TopologyTest.php`, `tests/Feature/BookingTest.php`
- **Docs:** ✏️ `docs/api_guide.md` (examples/validation tables), `cline.md` (entry นี้) · Historical R&D docs (`docs/algo_test/*`) ไม่แก้

### 🗄️ Migration Required
⚠️ **รัน `php artisan migrate`** — backfill data ทั้ง rooms และ booking_rooms (DB เดิมโดน update ค่าทันที, dev/prod path เดียวกัน)

### ➕ Follow-up: `bed_preference` บน POST endpoints (2026-08-28)
- **What:** `POST /bookings` (`StoreBookingRequest`) และ `POST /bookings/{id}/rooms` (`AddBookingRoomsRequest`) รับ + persist `booking_rooms.*.bed_preference` แล้ว (`'bed_preference' => $roomRequest['bed_preference'] ?? null` ใน `BookingController@createBooking` + `@addRooms`) — ก่อนหน้านี้ field นี้รับได้เฉพาะทาง PUT endpoints
- **Vocabulary:** `in:king_size` ตรงกับ PUT และ migration (ชุดงานแรกเขียน `in:twin` ซึ่งเป็น vocabulary เก่า — แก้ให้ตรงก่อน commit)
- **Tests:** ✨ 4 เคสใหม่ใน `BookingTest` (persist + reject ทั้ง create/add) — reject case ใช้ค่าเก่า `'twin'`/`'double'` เป็น regression guard ของ rename


## ✅ Early/Late Check-in/out ขยายเพดานจาก 5 → 7 ชั่วโมง (2026-08-28)

> 🕐 เพิ่ม maximum ของ `addons.early_checkin` / `addons.late_checkout` จาก **5 ชม. → 7 ชม.** (owner request) — สูตรราคาคงเดิม (`ราคา = ชม. × rate/ชม. จาก global_rates`) แค่ขยายช่วง input

### 📁 Files Changed
- **Requests:** ✏️ `StoreBookingRequest.php`, `AddBookingRoomsRequest.php`, `UpdateBookingRoomRequest.php`, `UpdateBookingRoomsRequest.php` — rule `max:5` → `max:7` + ข้อความเตือนภาษาไทยเปลี่ยนช่วงเป็น `0-7` ทุกจุด (ทั้ง closure fail message และ `messages()`)
- **Controllers:** ✏️ `app/Http/Controllers/Api/V1/BookingController.php` (comment ของ helper `resolveEarlyLate` 0-5 → 0-7 — logic คิดเงินไม่แตะเลย เพราะคูณตรงจากชั่วโมงที่ validate แล้ว)
- **Tests:** ✏️ `tests/Feature/BookingTest.php::test_create_booking_rejects_early_hours_out_of_range` — reject case เปลี่ยนจาก `6` (เกิน 5) → `8` (เกิน 7) เพื่อให้ยังทดสอบเส้นบนได้จริง
- **Docs:** ✏️ `docs/api_guide.md` — validation tables + pricing notes + `early_hours`/`late_hours` response tables (0–5 → 0–7 ทั้ง 7 จุด) · `docs/early-late-hourly-plan.md` ทิ้งไว้เป็น historical record (ระบุช่วงเก่า 0–5 ตามวันที่เขียน)

### 📝 Notes
- ไม่มี migration — คอลัมน์ `early_hours`/`late_hours` เป็น int ธรรมดา รับค่าใหม่ได้เลย
- จุดคุมเพดานอยู่ที่ **Form Request validation เท่านั้น** (controller ไม่มี clamp ซ้ำ) — ถ้าอนาคตจะปรับเพดานอีก แก้ 4 ไฟล์ Request + test reject case + docs


## ✅ Scrutinize Fixes (2026-08-28) — bug #46, #47 & Nit (Completed)

> 🔧 แก้ไข findings จากการ scrutinize (`docs/scrutinize-2026-08-28-handoff.md`) ครบถ้วน พร้อมเพิ่ม regression tests ครอบคลุมทุกจุด

### 🔴 #46 (RESOLVED): `PUT /discounts/{id}` เปลี่ยน `type` โดยไม่ส่ง `value` → ส่วนลด 100%
- **สาเหตุ:** `value` rule เดิมใช้ `sometimes` ทำให้เมื่อ request ส่ง `type` แต่ไม่ส่ง `value` การตรวจ closure percent 1–100 ถูกข้าม → ค่า satang เดิมถูกใช้เป็น percent
- **Fix:** เปลี่ยน rule `value` ใน `DiscountController::update()` เป็น `'required_with:type'` (ตัด `sometimes` ออกเพื่อให้ `required_with` ทำงานเมื่อส่ง `type`) + เพิ่ม custom validation error message `'value.required_with' => 'เปลี่ยนประเภทส่วนลดต้องส่ง value มาพร้อมกันเสมอค่ะ'`
- **Tests:** ✨ `tests/Feature/DiscountTest.php::test_update_discount_type_swap_without_value_is_rejected` (+ edge cases: percent range clamp, standalone field updates)

### 🟡 #47 (RESOLVED): draft ที่ถือโค้ด — แก้ห้องโดน rollback + error กำกวม
- **สาเหตุ:** การ reconcile ส่วนลดใน `addRooms`, `updateRoom`, `updateRooms` เรียก `applyToDraft()` ซึ่งถ้าทุกห้องหลุด eligibility จะคืน 422 ทั่วไปโดยไม่บอกทางแก้ไข
- **Fix:** สกัด helper `BookingController::reconcileDiscount(Booking $booking)` รวมจุด reconcile ทั้ง 3 endpoints — ดักจับ 422 แล้วแปลงเป็น error message ชี้ทางออกชัดเจน: `'การแก้ไขทำให้การจองไม่เข้าเกณฑ์โค้ด '.$booking->discount_code.' อีกต่อไป — กรุณาลบโค้ดส่วนลดก่อน (DELETE /bookings/'.$booking->id.'/discount-code) แล้วลองแก้ไขอีกครั้งค่ะ'`
- **Tests:** ✨ `tests/Feature/BookingTest.php` (`test_update_room_ineligible_for_discount_returns_actionable_error`, `test_batch_update_rooms_ineligible_for_discount_returns_actionable_error`)

### ⚪ Nit (RESOLVED): `resolveEarlyLate` dead fallback
- **Fix:** เปลี่ยน `$existing?->early_hours ?? 1` และ `$existing?->late_hours ?? 1` เป็น `?? 0` ใน `BookingController::resolveEarlyLate()`

### 🧪 Test Results
- `php artisan test` — **332 passed (900 assertions)** (100% green full suite)
- `vendor/bin/pint --dirty` — ผ่าน (clean code style)



## ✅ Fix: PUT booking room แล้ว addon ไม่อัปเดต — alias `early_hours`/`late_hours` + key-level PATCH (2026-09-01)

### 🐞 อาการ (report จากฝั่ง frontend)
- frontend (`ku-home` `bookings.ts::updateBookingRoomsInBooking`) ส่ง `addons: { early_hours: 1, late_hours: 3, early_checkIn_price: 20000, late_checkOut_price: 10000 }` มาที่ `PUT /bookings/{id}/rooms` (และรายห้อง)
- API ไม่มี rule ของ key `early_hours`/`late_hours` → validation ตัดทิ้ง → canonical keys หายไปทั้งหมด → ชั่วโมงไม่ถูกอัปเดต (response ยังค่าเดิม)

### 🔧 สาเหตุ + แนวทางแก้ (ฝั่ง backend รองรับ payload ของ frontend)
1. **Alias validation:** เพิ่ม `addons.early_hours` / `addons.late_hours` (integer 0-7 + reject boolean เหมือน canonical) ใน 4 Form Requests: `StoreBookingRequest`, `AddBookingRoomsRequest`, `UpdateBookingRoomRequest`, `UpdateBookingRoomsRequest`
2. **`BookingController::resolveEarlyLate()`:** ลำดับ resolve ต่อ key = **canonical (`early_checkin`/`late_checkout`) → alias (`early_hours`/`late_hours`) → คงค่าเดิมจากแถว addon**; เมื่อไม่ส่ง `addons` key มาเลยยังใช้ legacy fallback เดิม (ดู `early_checkIn_price` > 0)
3. **Key-level PATCH semantics:** ส่ง `addons` มาแบบ partial (เช่นมีแต่ hours ไม่มี breakfast) = key ที่ไม่ส่ง **คงค่าเดิม** ไม่ reset เป็น 0 — ตรงกับ comment เดิมในโค้ด "ใช้ค่าใหม่ถ้าส่งมา ไม่งั้นค่าเดิมจาก Addon row"; จะปิด addon ต้องส่ง `0` ชัดๆ (เดิมส่ง partial แล้ว breakfast โดนลบเงียบ ๆ = landmine)
4. **ราคาที่ client ส่งมา (`early_checkIn_price` ฯลฯ) ยังถูก ignore** — reprice จาก `global_rates` ฝั่ง server เสมอ (กัน price manipulation #20)

### 📁 Files Changed
- `app/Http/Requests/{StoreBookingRequest,AddBookingRoomsRequest,UpdateBookingRoomRequest,UpdateBookingRoomsRequest}.php` — alias rules + messages
- `app/Http/Controllers/Api/V1/BookingController.php` — `resolveEarlyLate()` + breakfast key-level fallback (updateRoom + updateRooms)
- `tests/Feature/BookingTest.php` — ✨ 5 tests: alias รายห้อง (คง breakfast), batch ตาม payload จริงจาก report, canonical ชนะ alias, alias เกิน 7 ชม. 422, create ผ่าน alias
- `docs/api_guide.md` — ตาราง validation 3 จุด + หมายเหตุ semantics

### 🧪 Test Results
- `php artisan test` — **337 passed (911 assertions)** (100% green)



## 🗺️ Wayfinder map เปิดใหม่: Booking per-room amount (2026-09-03, charting — ยังไม่มีการแก้โค้ด)

- **โจทย์:** "booking total_amount → add amount to each booking room" — ปัจจุบัน `booking_rooms` มี `room_amount`/`discount_amount` (ยุค discount v2.1) แต่ไม่มี per-room total ที่รวม addon; `bookings.total_amount` (net) เขียนโดย chokepoint เดียว `DiscountService::reprice()` ยกเว้น `FrontDeskController::walkIn` ที่ bypass
- **Map:** `wayfinder/booking-room-amount/map.md` (tracker = local-markdown, ไม่มี gh CLI) + tickets T1–T5 (`tickets/`) — T1 (ความหมายของ `amount`: net/gross/no-column) เป็นประตูบานของทุกตั๋ว, T2 walkIn, T3 backfill, T4 API/docs contract, T5 spec รวมสำหรับ hand-off
- **สถานะ:** ✅ เดิน map จบแล้ว (2026-09-03) — T1–T4, T6 ผู้ใช้ยืนยันครบทุก decision (รายละเอียดอยู่ `## Resolution` ของแต่ละ ticket); T5 spec รวมอยู่**หัวข้อถัดไปด้านล่าง** — ยังไม่มีการแก้โค้ด

## 📐 Implementation Spec: `booking_rooms.amount` (net ต่อห้อง) — wayfinder "Booking per-room amount" (2026-09-03, ✅ implemented — รายงานผลอยู่หัวข้อ "✅ Landed" ด้านล่าง)

> รวบ decision T1–T6 เป็นสเปกที่ implement ได้ทันทีโดยไม่ต้องตัดสินใจใหม่ — ห้ามฝืน invariant ที่ว่าด้านล่าง

### 🎯 ความหมาย + Invariant (T1, T6)

- คอลัมน์ใหม่ `booking_rooms.amount` (integer satang, default 0) = **ยอดสุทธิต่อห้อง**:
  `amount = room_amount − discount_amount + extra_bed_price + breakfast_price + early_checkIn_price + late_checkOut_price`
- **Invariant: Σ booking_rooms.amount == bookings.total_amount** (ทั้งสองฝั่ง net) — บังคับด้วย **test-only** ไม่มี runtime guard และ**ห้าม**ทำ model observer (repo ไม่มี events/listeners โดยตั้งใจ)

### 📁 ลำดับงาน + รายการแฟ้ม

1. **Migration add column** — `booking_rooms.amount` (`integer`, `default 0`, วางหลัง `discount_amount`): รันด้วย `php artisan migrate` ปกติได้ทั้ง SQLite/PostgreSQL (ห้าม SQLite-only SQL, idempotent-friendly) · **ไม่มี backfill** — ยังไม่มีข้อมูลจริง deploy ด้วย `migrate:fresh --seed` ได้ (T3) · ถ้าอนาคต prod มีข้อมูลสะสมก่อน deploy ให้เติม defensive backfill จาก stored data (`room_amount − discount_amount + addon`) ก่อนแล้วจดที่หัวข้อนี้
2. **`app/Models/BookingRoom.php`** — `$fillable` += `'amount'`, `$casts` += `'amount' => 'integer'` (field ride along ทุก response อัตโนมัติ เพราะ repo ไม่มี API Resources — T4)
3. **`app/Services/Discount/DiscountService.php::reprice()`** — ใน loop เดียวกับ `room_amount`/`discount_amount`: คำนวณ `$amount = $roomAmount - $discountAmount + ($br->addon?->extra_bed_price ?? 0) + ($br->addon?->breakfast_price ?? 0) + ($br->addon?->early_checkIn_price ?? 0) + ($br->addon?->late_checkOut_price ?? 0)` → ใส่ `'amount' => $amount` ใน `$br->update([...])` และเปลี่ยน `$total += ...` เป็น `$total += $amount` — **สูตรอยู่จุดเดียว** (T1)
4. **`app/Http/Controllers/Api/V1/FrontDeskController.php::walkIn()`** — หลัง `BookingRoom::create()` **ก่อน transition ทั้งหมด** (booking ยัง `draft`): `app(DiscountService::class)->reprice($booking);` (T2 — พิสูจน์แล้ว `reprice()` ไม่มี guard สถานะ, walk-in ไม่มีโค้ดส่วนลด → `amount = room_amount = rate × nights`) · แนะนำ: ตัดการคำนวณ `$totalAmount` เขียนมือ, create booking ด้วย `total_amount => 0` แล้วให้ `reprice()` เขียนแทน (ทุกอย่างใน transaction เดิม rollback ได้)
5. **`app/Http/Controllers/Api/V1/BookingController.php`** — **ไม่ต้องเขียน `amount` เองที่อื่นเลย**: create/addRooms/updateRoom/updateRooms(batch)/destroyRoom ไหลผ่าน `reconcileDiscount()`/`destroyRoom` → `reprice()` ครบแล้ว · เท่านั้นตรวจ response ที่คำนวณซ้ำ (`added_amount` = gross ของห้องที่เพิ่ม — คง naming เดิมได้ เทียบเคียงตอนเขียน docs)
6. **Tests (T6 test-only invariant)** — ทำ helper เช่น `assertAmountInvariant(Booking $b): void` (query fresh จาก DB: Σ `booking_rooms.amount` vs `bookings.total_amount`) แล้วเรียกหลังทุก mutation:
   - `BookingTest`: create / addRooms / updateRoom / batch update / destroyRoom / early-late addons
   - `DiscountTest`: set โค้ด / remove โค้ด / eligible เฉพาะบางห้อง
   - `FrontDeskTest`: walk-in มี `room_amount`/`amount` ครบ + invariant ผ่าน (T2)
   - `PaymentTest`: regression — flow เดิมไม่กระทบ
7. **Docs (T4)** — `docs/api_guide.md`: booking_room schema + สูตร amount + คำเตือน `Σ(amount) == total_amount` ให้ frontend อ้างอิงได้ · `docs/database-er.md`: คอลัมน์ใหม่ · design decision ชุดนี้ = หัวข้อนี้

### ⚠️ ข้อควรระวัง

- เงินเป็น **integer satang ตลอด** ห้าม float/decimal; ไม่มี boolean column ใหม่จึงไม่แตะเรื่อง `PgBoolean`
- `reprice()` อ่าน rate จาก `GlobalRate` **ปัจจุบัน**ทุกครั้ง (พฤติกรรมเดิม) — walk-in เรียก reprice จึงได้เลขเดียวกับยอดที่เคยคำนวณเอง
- ห้าม bypass `transitionStatus()` ตอนแตะ walkIn (state machine + audit log เดิม)
- **Fog ค้าง (นอก scope implement):** frontend `ku-home` — additive field ประกาศผ่าน release note แล้วภายหลังเช็ค consumer ที่อ่าน `total_amount`/`room_amount`/`added_amount`

## ✅ Landed: `booking_rooms.amount` (net ต่อห้อง) — implement spec ด้านบนเสร็จ (2026-09-03)

> สเปก "📐 Implementation Spec: `booking_rooms.amount`" หัวข้อก่อนหน้า → **implemented ครบตามลำดับงาน 7 ขั้น** ไม่มี deviation จาก decision T1–T6

### 📁 Files Changed

- `database/migrations/2026_09_03_100000_add_amount_to_booking_rooms_table.php` — **ใหม่**: `booking_rooms.amount` integer default 0 (after `discount_amount`) · รัน `php artisan migrate` บน SQLite local ผ่าน (ไม่มี backfill ตาม T3)
- `app/Models/BookingRoom.php` — `$fillable`/`$casts` += `amount` (integer)
- `app/Services/Discount/DiscountService.php::reprice()` — สูตร `amount = room_amount − discount_amount + addon 4 รายการ` อยู่**จุดเดียว** (loop เดียวกับ room_amount/discount_amount) และ `$total += $amount`
- `app/Http/Controllers/Api/V1/FrontDeskController.php::walkIn()` — ตัดการคำนวณ `$totalAmount` เขียนมือ (ไม่ใช้ `GlobalRate` ในไฟล์นี้แล้ว), create booking ด้วย `total_amount => 0` แล้วเรียก `app(DiscountService::class)->reprice($booking)` **หลัง** BR::create **ก่อน** transition ทั้งหมด (T2)
- `app/Http/Controllers/Api/V1/BookingController.php` — **ไม่แตะ** (ทุก mutation path ไหลผ่าน `reconcileDiscount()`/`reprice()` อยู่แล้ว)
- `tests/TestCase.php` — helper ใหม่ `assertAmountInvariant(Booking $b)` (query สดจาก DB: Σ `booking_rooms.amount` vs `bookings.total_amount`) ใช้ได้ทุก test ที่ extends `Tests\TestCase`
- `tests/Feature/BookingTest.php` — invariant + amount ชัดๆ: create / addRooms / updateRoom(reprice addons) / early-late hours / batch update / destroyRoom
- `tests/Feature/DiscountTest.php` — invariant + amount: percent (set โค้ด) / addon ไม่โดนลด (100% + breakfast) / partial eligibility ราย room type / remove โค้ด (amount กลับ gross)
- `tests/Feature/FrontDeskTest.php` — walk-in: `room_amount == amount == 3000` + invariant (T2) · **จุ๊ยเดียวนอกสเปก:** เปลี่ยน `createRoom()` จาก `rand()` → counter ตาม precedent `BookingTest` (full suite เคยพังแบบสุ่มจาก room_number ชนกัน — จดไว้เพราะแก้ระหว่าง implement นี้)
- `tests/Feature/PaymentTest.php` — **ไม่แตะ** — payment flow (`POST /payments`) ไม่ผ่าน booking_rooms จึงไม่มีจุด assert invariant; regression = suite เดิมยังเขียว
- `docs/api_guide.md` — ตัวอย่าง response สองที่ (put/delete discount-code) เพิ่ม `amount` + note สูตร/invariant/read-only ให้ frontend + ตาราง BookingRoom model reference เพิ่ม `room_amount`/`discount_amount`/`amount`
- `docs/database-er.md` — BOOKING_ROOMS entity เพิ่ม 3 คอลัมน์เงิน (room_amount, discount_amount, amount)

### 🧪 Test Results

- `php artisan test` — **337 passed (939 assertions)** 100% เขียว · `vendor/bin/pint --dirty` — PASS 8 ไฟล์
- Invariant `Σ booking_rooms.amount == bookings.total_amount` ถูก assert ครบ 10 mutation จุด (6 ของ BookingTest + 4 ของ DiscountTest + walk-in)

### 🌫️ Fog คงเหลือ (นอก scope)

- frontend `ku-home` — field `amount` เป็น additive (ride along ทุก response ที่มี booking_rooms เพราะ repo ไม่มี API Resources) · ภายหลังต้องเช็ค consumer ที่อ่าน `total_amount`/`room_amount`/`added_amount` (`added_amount` ยังเป็น gross ของห้องที่เพิ่ม — naming คงเดิมตาม T4)

## 📐 Room-Type `rates` Object & Money Policy (2026-09-03, ✅ Landed)

> แผนงานจาก `wayfinder/room-type-rates/` (Tickets 01–06) — implement จบสมบูรณ์ 100%

### 🎯 เป้าหมายและนโยบายการเงิน (Money Policy)
- **ปัญหาเดิม:** Frontend ต้อง mock rate card เอง และการ seed ข้อมูลเดิมใช้เลขหลักบาท (`1000`, `1800`, `3500`) ทำให้เมื่อคำนวณการจองด้วย satang ยอดเงินจะเพี้ยน อีกทั้งไม่มีการแสดงเรท KU member, group rates, และ monthly rates
- **Money Policy (ยืนยันแล้ว):**
  - **Database Storage:** เก็บในหน่วย **integer satang** เสมอ (เช่น `100000` satang = 1,000.00 THB) รวมถึง `extra_bed_price` (0, 50000, 60000)
  - **Wire Format (Room-Type Boundary):** ทุก endpoint ที่ส่งคืน room-type จะ serialize ข้อมูลเงิน (`rates` object และ `extra_bed_price`) เป็น **2-decimal-places decimal baht string** (เช่น `"1000.00"`, `"500.00"`)
  - **Booking/Payment Math:** การคำนวณยอดจอง, addon, discount และ per-room amount ยังคงเป็น integer satang เหมือนเดิม ไม่ได้รับผลกระทบ
- **Breaking Change:** ถอด virtual integer field `daily_rate` ออกจากการ serialize ของ `RoomType` โดยแทนที่ด้วย `rates` object:
  ```json
  "rates": {
    "daily":   { "general": "1000.00", "ku_member": "800.00" },
    "group":   { "min_5_rooms": "750.00", "min_10_rooms": "750.00" },
    "monthly": "15000.00"
  }
  ```

### 📁 สรุปไฟล์ที่มีการเปลี่ยนแปลง
1. **Helper & Model:**
   - `app/Support/Money.php` — **ใหม่**: `Money::satangToBaht(int $satang): string` แปลง satang เป็น baht string ด้วย pure integer math (`intdiv`, `%`, `sprintf`) ปราศจาก float precision artifacts
   - `app/Models/RoomType.php` — `$appends = ['rates']`, ซ่อน `dailyRateRow` และ `rateRows`, เพิ่ม `rates` accessor (พร้อม zero fallback `"0.00"`), accessor/mutator `extra_bed_price` (wire baht string, storage satang), เพิ่ม relation `rateRows(): HasMany`
   - `app/Models/GlobalRate.php` — อัปเดต `getRoomRate()` ให้รองรับ query ด้วย optional parameter `$code` สำหรับ group rates
   - `app/Http/Controllers/Api/V1/GlobalRateController.php` — เพิ่ม `daily_ku` ใน validation allowlist และเก็บรักษา `code` เมื่ออัปเดต group rates
2. **Controller (ทั้ง 7 Endpoints):**
   - `app/Http/Controllers/Api/V1/RoomController.php` — eager-load `rateRows` และรวม `rates` object ใน:
     - `allRoomTypes` (`GET /room-types`)
     - `getRoomTypeById` (`GET /room-types/{id}`)
     - `availability` (`GET /availability` — ทั้ง top-level และ embedded `room_type`)
     - `availabilityPerDay` (`GET /availability-per-day`)
     - `availabilityRanges` (`GET /availability-ranges`)
     - `unavailableDates` (`GET /unavailable-dates`)
     - `unavailableRanges` (`GET /unavailable-ranges`)
3. **Database Migration & Seeder:**
   - `database/migrations/2026_09_03_110000_drop_code_unique_from_global_rates_table.php` — **ใหม่**: ปลดล็อก unique index บน `code` ใน `global_rates` เพื่อให้แต่ละ room type สามารถแชร์ code `min_5_rooms`/`min_10_rooms` ได้
   - `database/seeders/RoomSeeder.php` — authored ด้วยเลขบาททศนิยม และบันทึกเป็น integer satang (5 rows ต่อ room type: daily, daily_ku, group min_5_rooms, group min_10_rooms, month) พร้อม `extra_bed_price` เป็น satang (0, 50000, 60000)
4. **Tests:**
   - `tests/Unit/Support/MoneyTest.php` — **ใหม่**: Unit test สำหรับ `Money::satangToBaht` ครอบคลุม 0, เลขหลักเดียว, เลขมาตรฐาน, ค่าหลักล้าน, และค่าติดลบ
   - `tests/Feature/RoomTypeRatesListTest.php` — **ใหม่**: Feature test สำหรับ `GET /room-types` และ `GET /availability`
   - `tests/Feature/RoomTypeRatesCalendarTest.php` — **ใหม่**: Feature test สำหรับทั้ง 4 calendar endpoints พร้อมทดสอบ N+1 prevention (query log count)
   - `tests/Feature/RoomSeederTest.php` — **ใหม่**: Feature test ทดสอบการ seed และ assert ค่า satang จริงในฐานข้อมูล
   - `tests/Feature/RoomTest.php` — เพิ่มเทสต์ `getRoomTypeById` ทดสอบโครงสร้าง rates, extra_bed_price, และ zero fallback
5. **Documentation:**
   - `docs/api_guide.md` — อัปเดตตัวอย่าง response ทั้ง 7 endpoints และปรับปรุง RoomType DB Model reference พร้อมอธิบายนโยบายการเงิน

### 🚨 Migration Required
- **คำสั่งที่ต้องรันบนเซิร์ฟเวอร์/dev:** `php artisan migrate:fresh --seed` เพื่อปรับโครงสร้าง `global_rates` และ seed ข้อมูลเรทห้องพักชุดใหม่ 5 เรทต่อประเภทห้อง



## ✅ Extra Bed ย้ายเข้า `addons` object — input format = output format (2026-09-04)

**Motivation:** ทุก endpoint ที่ return booking rooms แสดงเตียงเสริมที่ `booking_rooms[].addon.extra_bed` (nested addon object) แต่ฝั่ง **input** กลับรับ `booking_rooms[].extra_beds` ที่หัวห้อง (plural) — addon ตัวเดียวที่หลุดนอก object `addons` ทำให้ input/output format ไม่ตรงกัน (frontend dev สับสน: "ทำไมส่งที่หัวห้องแต่ได้กลับมาใน addon")

**Design decision:**
- **Canonical input:** `booking_rooms[*].addons.extra_bed` (int ≥ 0) — ตรงกับ output `booking_rooms[*].addon.extra_bed` เป๊ะ
- **Legacy alias:** `booking_rooms[*].extra_beds` (หัวห้อง) **ยังรับอยู่** เพื่อ backward-compat กับ frontend เดิม (pattern เดียวกับ alias `early_hours`/`late_hours` ของวันที่ 01/09/26)
- **Precedence:** canonical (`addons.extra_bed`) → alias (`extra_beds`) → คงค่าเดิมจากแถว addon (update paths) — resolve ผ่าน helper ใหม่ `BookingController::resolveExtraBed()` คู่กับ `resolveEarlyLate()`
- ราคา (`extra_bed_price`) ยังคิดฝั่ง server จาก `global_rates` เสมอ — client ส่งราคาไม่ได้ (กัน price manipulation #20 ไม่เปลี่ยน)
- Walk-in (`FrontDeskController@walkIn`) ไม่เกี่ยว — ไม่เคยรับ addon input ตั้งแต่แรก

**ไฟล์ที่เปลี่ยน:**
1. Form Requests (4 ไฟล์) — เพิ่ม rule `addons.extra_bed => nullable|integer|min:0` + comment กำกับ alias:
   `StoreBookingRequest.php`, `AddBookingRoomsRequest.php`, `UpdateBookingRoomRequest.php`, `UpdateBookingRoomsRequest.php`
2. `app/Http/Controllers/Api/V1/BookingController.php` — เพิ่ม `resolveExtraBed()` + เปลี่ยน 4 จุดอ่านค่า (createBooking / addRooms / updateRoom / updateRooms)
3. `tests/Feature/BookingTest.php` — เพิ่ม `test_create_booking_accepts_extra_bed_inside_addons` (canonical + echo กลับใน response) และ `test_update_room_extra_bed_addons_key_wins_over_legacy_alias` (precedence)
4. `docs/api_guide.md` — ตัวอย่าง request ทั้ง 4 endpoints + curl quickstart ย้าย `extra_beds` เข้า `addons` แล้ว, ตาราง validation ใส่ทั้ง canonical + alias พร้อมหมายเหตุ canonical ชนะ

**หมายเหตุ (correct the record):** ตอนแรกรายงานว่า FrontDesk (check-in/check-out/mark-no-show) ไม่ eager-load `addon` เป็น inconsistency — ตรวจซ้ำแล้ว response ของ endpoints เหล่านั้น **ไม่ return `booking_rooms` เลย** (return แค่ `booking_id`/`booking_status`/`room_updates`) จึงไม่มีผลต่อ client → **ไม่แก้** (การจองที่แสดง booking_rooms ทั้งหมดอยู่ใน BookingController และ load addon ครบแล้ว)

**No migration needed** — การเปลี่ยนแปลงเป็น input-layer only โครงสร้าง DB (`addons` table) เหมือนเดิม

## 🗺️ Wayfinder tracker ย้ายบ้าน: `docs/wayfinder/ku-sso/` → `wayfinder/ku-sso/` + convention ใหม่ (2026-09-04, docs-only)

**Root cause:** map SSO (charted 2026-09-01) ถูกวางไว้ใน `docs/wayfinder/ku-sso/` แต่ `.gitignore` ปิด `/docs/*` แบบ whitelist (เก็บเฉพาะ api_guide / database-er / API Bin) → map + tickets + research + `ku-sso-sanctum-flow.json/.html` **ไม่เคยถูก track ใน git** → worktree `feature/sso-ku-all-login` (และ worktree อนาคตทุกตัว) มองไม่เห็นแผนที่ (ยืนยันแล้ว: dir ไม่มีอยู่ใน worktree)

**ทางแก้ (docs-only, ไม่แตะโค้ด):**
1. ย้าย `docs/wayfinder/ku-sso/` ทั้ง dir ไป **`wayfinder/ku-sso/`** ข้าง map เดิม 2 เรื่อง (booking-room-amount, room-type-rates — tracked อยู่แล้ว) + ย้าย `docs/ku-sso-sanctum-flow.json`/`.html` เข้า `wayfinder/ku-sso/` ให้ self-contained
2. แก้ relative links ที่หลุดออกนอก dir: `map.md` (link flow json) + `research/integration-approach.md` (ticket path + flow json ×3)
3. จด convention ไว้ใน **AGENTS.md หัวข้อใหม่ "🗺️ Wayfinder maps"**: map ทุกเรื่องอยู่ที่ `wayfinder/<effort>/` และ track ใน git — ห้ามเก็บใน `docs/` (ignored) และห้ามย้ายเข้า `.worktree/` (checkout ใช้แล้วทิ้ง — map หายตอน cleanup) · ticket fields `status/blocked-by/assignee` · 1 ticket ต่อ 1 session · commit tracker update ไปกับ branch ที่ทำงาน
4. หลัง commit บน `agust-11` แล้ว fast-forward `feature/sso-ku-all-login` ใน worktree ให้เห็น map ทันที (branch ไม่มี unique commits — `--ff-only` ปลอดภัย)

**ไม่แก้ skill (`~/.zcode/skills/wayfinder/SKILL.md`)** — skill เป็น user-global / repo-agnostic; มันอ้างหา "tracker doc" ของ repo อยู่แล้ว ซึ่งตอนนี้คือ AGENTS.md หัวข้อ "Wayfinder maps" นี้

## 🎓 KU Member Rate Calculation (`role === 'ku_member'`) ใน Booking & Booking Rooms (2026-09-07)

- **โจทย์:** "api that caculate amount rate of booking adn booking room defuet check if it ku memer user and use it rate" + ยืนยัน "ku memer now for next phase will use onlu role" และ "no new end point"
- **Design decisions:**
  1. **Source of Truth สำหรับ KU Member:** ตรวจสอบจาก `$user && $user->role === 'ku_member'` เท่านั้น (ไม่ใช้และไม่เขียนเพิ่มใน legacy boolean `is_ku_member` ตามข้อตกลง KU SSO ticket 08)
  2. **Helper `GlobalRate::getEffectiveDailyRate($roomType, ?User $user)`:** ถ้าผู้ใช้มี role `ku_member` และตาราง `global_rates` มีแถว `rate_type = 'daily_ku'` ที่ active และราคา > 0 จะดึงมาคิดเงิน; หากไม่มีจะ fallback ไปใช้ `rate_type = 'daily'` (ราคาบุคคลทั่วไป) เสมอ
  3. **Chokepoint `DiscountService::reprice(Booking $booking)`:** เปลี่ยนจากการดึงเรท `daily` แข็ง เป็นการส่ง `$booking->user` เข้า `GlobalRate::getEffectiveDailyRate()` ทำให้ `room_amount`, `discount_amount`, `amount` รายห้อง และ `total_amount` ทั้งบิลคิดจากเรท KU Member โดยอัตโนมัติ
  4. **`BookingController`:** จุดคำนวณ `$addedAmount` ใน `addRooms()` ส่ง `$booking->user` คำนวณผ่าน `getEffectiveDailyRate()` เพื่อให้ยอดใน response ตรงกับ DB จริง; ใน `createBooking()` และ `updateRoom()` เปลี่ยนให้ตรงกัน
- **ไฟล์ที่เปลี่ยน:**
  1. `app/Models/GlobalRate.php` — เพิ่ม `getEffectiveDailyRate()`
  2. `app/Services/Discount/DiscountService.php` — `reprice()` ส่ง `$booking->user` เข้า `getEffectiveDailyRate()`
  3. `app/Http/Controllers/Api/V1/BookingController.php` — อัปเดต `addRooms`, `createBooking`, `updateRoom` ให้ใช้ `getEffectiveDailyRate()`
  4. `docs/api_guide.md` — ปลดล็อคโน้ต known gap (04/09/26) ว่า `daily_ku` ถูกนำมาใช้งานจริงในระบบ Booking Engine เรียบร้อยแล้ว
  5. `tests/Feature/BookingKuMemberPricingTest.php` — เทสต์ 6 เคส ครอบคลุม general user (`daily`), ku member user (`daily_ku`), fallback to `daily`, `addRooms`, invariant preservation, และ discount percentage
- **No new endpoint & No DB migration needed**

## 🎟️ Discount Lookup & Search Endpoints (2026-09-07)

- **โจทย์:** เพิ่มความสะดวกให้ Admin ในการค้นหาและดึงรายละเอียดของโค้ดส่วนลด (รองรับค้นหาด้วย code name หรือ UUID)
- **Features & Endpoints:**
  1. `GET /api/v1/discounts/{code}`: ดึงรายละเอียดโค้ดส่วนลดรายตัว โดยระบุได้ทั้ง code name (case-insensitive) หรือ UUID (ตอบ `200 OK` พร้อม object `discount` หรือ `404 Not Found` หากไม่พบ)
  2. `GET /api/v1/discounts?code=CODE`: กรองโค้ดส่วนลดแบบ exact match (case-insensitive)
  3. `GET /api/v1/discounts?search=TERM`: ค้นหาโค้ดส่วนลดแบบ partial search (case-insensitive)
- **ไฟล์ที่เปลี่ยน:**
  1. `app/Http/Controllers/Api/V1/DiscountController.php` — เพิ่ม `show()` endpoint และ query filters ใน `index()`
  2. `routes/api.php` — เพิ่ม route `GET /discounts/{code}` ใต้ `role:admin`
  3. `docs/api_guide.md` — บันทึกตาราง endpoint และคำอธิบายการค้นหาโค้ดส่วนลด
  4. `tests/Feature/DiscountTest.php` — เพิ่มเทสต์ครอบคลุม auth protection, query param filter, get by code name, get by UUID, และ 404 not found

## 🎫 KU SSO Login (Keycloak) — Implementation (2026-09-07)

- **โจทย์:** implement flow จาก wayfinder map `wayfinder/ku-sso` (decision-lock ครบทุก ticket 01–09 — ทำงานบน worktree `.worktree/ku-sso-login` branch `feature/ku-sso-login`)
- **Design decisions (ทั้งหมดมาจาก owner sign-off ใน map — ไม่มีอะไรตัดสินใหม่ยกเว้นระดับ code):**
  1. **Lib choice: hand-rolled 0 package** (decision ticket 05) — `KuSsoService` ใช้ `Http` facade ยิง 2 call (token endpoint + userinfo) · ไม่ verify JWT เอง (userinfo บน TLS พอ ตาม OIDC Core §3.1.3.7) · ทดสอบด้วย `Http::fake` ได้โดยตรง · TLS verify คง default ON ห้าม `verify => false`
  2. **Split user model** (ticket 02): เพิ่ม column `users.auth_provider` (`password`|`ku_sso`|`google` อนาคต, default `password`) + เปลี่ยน unique email → **composite unique `(email, auth_provider)`** — migration `2026_09_07_120000` เป็น non-destructive (users เดิมได้ `password` ผ่าน default, `php artisan migrate` ปกติพอ ไม่ต้อง fresh) · password ของ SSO user = `Str::random(64)` ทิ้ง (cast `hashed` เข้ารหัสเอง) · **ไม่เก็บ keycloak `sub`** · re-login ห้าม overwrite `name`
  3. **First login KU SSO → role `ku_member`** (ticket 08) — คู่กับ `auth_provider=ku_sso`
  4. **Fail-closed ถ้าไม่มี email** (ticket 02 + amendment): userinfo ไม่คืน claim `email` = 422 (คู่มือ OCS ชี้ scope `basic` อาจไม่มี `email` ตรงๆ — ยังไม่ทำ fallback chain `mail`/`google-mail`/`office365-mail` จนกว่าจะ live-verify ได้ รอ ticket 06)
  5. **ชื่อจาก claims แบบ fallback chain** (amendment ticket 02 — ชื่อ claim ของ KU ไม่ตาม OIDC standard): full-name ลอง `name` → `thainame` → `cn` ก่อน ไม่มีค่อยประกอบ `givenname`/`given_name`/`first-name` + `surname`/`family_name`/`last-name` · ยังไม่มี test account จริง — จูน chain ตอน live-verify
  6. **Error map ตาม contract ticket 03:** `invalid_grant`→422 (code single-use ~60 วิ ห้าม retry) · ไม่มี email→422 · `invalid_client`→500 (config เราพัง + `Log::error` ไม่ expose) · Keycloak ล่ม/timeout/5xx/ตอบไม่มี access_token→502 · validation→422 · catch-all `Throwable`→500 generic
  7. **Response 200** = `{status, message, access_token, token_type: "Bearer", user, id_token}` — key ตรง login เดิม + `user` + `id_token` (SPA เก็บไว้เป็น `id_token_hint` เผื่อ END_SESSION อนาคต — backend ไม่ parse · END_SESSION ยังไม่ทำใน v1 ตาม ticket 03) · KU tokens ทิ้งหมด ไม่เก็บ DB · ไม่ขอ refresh_token
  8. **จุดแก้บังคับ ticket 09:** `AuthController::login` filter `auth_provider='password'` (ไม่งั้น email ซ้ำข้าม provider อาจชน row ของ SSO แล้ว 401) · `StoreUserRequest` + `UpdateUserRequest` unique email scope **ต่อ provider ของ row นั้น** (`UpdateUserRequest` ต้อง look up provider ของ target user ก่อน) · `UserController::index` โชว์ `auth_provider` + filter `?auth_provider=` · grep audit แล้ว `where('email')` ใน `app/` มี 3 จุด ถูก scope ด้วย auth_provider ครบหมด — login → 'password' (AuthController) · findOrCreateUser ใน KuSsoService 2 จุด → 'ku_sso'
- **Bug ที่เจอระหว่างทำ (จดกันลืม):** `->when($request->filled('x'), fn ($q, $v) => ...)` — callback ของ `when()` รับ **boolean ของเงื่อนไข** เป็น arg ที่สอง ไม่ใช่ค่าจริงของ param → `where('auth_provider', true)` เงียบๆ ได้ 0 แถว ต้อง capture `$provider = $request->query('auth_provider')` ก่อนแล้วค่อยส่งเข้า `when()`
- **Test gotcha (จดกันลืม):** ใน test เดียวกัน Sanctum guard **cache user ไว้ข้าม request** (set ผ่าน web guard singleton ตอน token auth สำเร็จ) — request หลัง logout ด้วย token ที่ revoked แล้วยังได้ 200! ต้อง `$this->app->make('auth')->forgetGuards()` ก่อนยิงซ้ำ (prod ไม่มีปัญหา — process ใหม่ทุก request) · ห้ามใช้ `$this->refreshApplication()` กับ SQLite `:memory:` เพราะตารางหายหมด
- **ไฟล์ที่เปลี่ยน:**
  1. `database/migrations/2026_09_07_120000_add_auth_provider_to_users_table.php` — เพิ่ม `auth_provider` + composite unique (SQLite drop unique ด้วยชื่อ index `users_email_unique` ได้ทั้ง PG)
  2. `config/ku_sso.php` — ผูก `KU_SSO_*` จาก `.env` (BASE_URL/CLIENT_ID/CLIENT_SECRET/SCOPE/REDIRECT_URI/LOGOUT_REDIRECT_URI + timeout 10s/connect 5s)
  3. `app/Services/Sso/KuSsoService.php` — `exchangeCode()` / `fetchUserinfo()` / `findOrCreateUser()` + race-guard ด้วย composite unique (catch unique violation → find แทน ตาม precedent register)
  4. `app/Services/Sso/Exceptions/*` — `KuSsoException` base + `InvalidGrantException` / `InvalidClientException` / `KuSsoUnavailableException` / `MissingEmailException`
  5. `app/Http/Controllers/Api/V1/SsoController.php` — `exchange()` + error map
  6. `routes/api.php` — `POST /auth/sso/exchange` public + `throttle:5,1` เทียบเท่า login
  7. `app/Models/User.php` — fillable `auth_provider`
  8. `app/Http/Controllers/Api/V1/AuthController.php` + `app/Http/Requests/StoreUserRequest.php` + `app/Http/Requests/UpdateUserRequest.php` + `app/Http/Controllers/Api/V1/UserController.php` — ตามข้อ 8
  9. `tests/Feature/SsoExchangeTest.php` — 13 เคสครอบชุด ticket 07 (สร้างใหม่ ku_member / find ของเดิมไม่ overwrite / split user / multi-device / error map ครบ / logout / throttle 429 / admin filter) · `tests/Feature/AuthTest.php` — เพิ่ม regression login scope + register ข้าม provider
- **ยังไม่ทำ (รอ ticket 06 live-verify):** happy path กับ sso-dev จริง · ดู claims จริงของ scope `basic` (จูน name chain + ตัดสิน fallback email) · remote smoke script `test_scripts/test_sso_remote.php` (โฟลเดอร์ gitignore — สร้างบนเครื่องก่อน ถ้าจะใช้) · END_SESSION v1 defer
- **Migration Required:** มีแค่ `php artisan migrate` ปกติ (non-destructive, users เดิมได้ `auth_provider='password'` อัตโนมัติ)

## 🪦 Drop `users.is_ku_member` (2026-09-08)

- **Decision (owner, 2026-09-08): "drop"** ปิดปม fog สุดท้ายของ wayfinder map `ku-sso` — สถานะสมาชิกใช้ **role `ku_member` เป็น source of truth เดียว** (ticket 08); boolean flag เป็น legacy ที่ไม่มีใครเขียนเพิ่มตั้งแต่ 2026-09-07
- **Migration:** `2026_09_08_120000_drop_is_ku_member_from_users_table.php` — `dropColumn` (down คืน `boolean default false` ได้) · `php artisan migrate` ปกติ ไม่ต้อง fresh
- **ขอบเขตที่แก้พร้อม migration:** `User.php` (fillable + cast PgBoolean) · `StoreUserRequest`/`UpdateUserRequest` (rule) · `UserSeeder` (7 keys + pint ตัด unused import `DB`) · tests (`BookingKuMemberPricingTest` 2 จุด — comment ใหม่ยืนยันตัดสินจาก role, `BookingConfirmationTest` 1 จุด) · docs (`database-er.md` ลบ column + เสริม `auth_provider` ที่หายไป, `AGENTS.md` PgBoolean list)
- ⚠️ **อย่าสับสน:** `is_ku_member` ใน **guests JSON ของ `booking_rooms`** เป็นคนละตัว — key นั้นไม่เคยถูกจัดเก็บอยู่แล้ว (`BookingController`/`FrontDeskController` strip ออกตอนรับ input) ไม่เกี่ยวกับ column users — ห้ามโดนลบตาม
- ⚠️ **Breaking ต่อ consumer:** response ของ `/me` + admin user endpoints ไม่มี key `is_ku_member` แล้ว — frontend ที่ยังอ่าน key นี้ต้องเลิกอ่าน (ใช้ `role === 'ku_member'` แทน)

## 🔑 KU SSO — PKCE relay + email fallback chain (2026-09-08, wayfinder ticket 10)

- **บริบท:** live-verify session พิสูจน์กับ sso-dev จริงแล้วว่า (1) KU **enforce PKCE S256 ฝั่ง server** (ขัดคาดเดิมของ ticket 04) — token exchange ไม่ส่ง `code_verifier` โดน `invalid_grant "PKCE verification failed: Code mismatch"` (2) นิสิตไม่มี claim `email` (มีแต่ `google-mail`/`office365-mail`) — โค้ดเดิมที่อ่านแค่ `email` จะ 422 นิสิตทั้งกลุ่ม (รายละเอียด claims จริงใน ticket 02 Amendment 2)
- **Design decisions (สั้น):**
  1. **PKCE = SPA สร้าง verifier/challenge เอง · backend เป็นแค่ relay** (amendment ของ ticket 03): `SsoController::exchange` validate `code_verifier` ตาม RFC 7636 §4.1 (`required` · 43–128 · unreserved `[A-Za-z0-9\-._~]`) แล้วส่งต่อ `KuSsoService::exchangeCode(code, verifier)` ใส่ `code_verifier` ลง form params คู่กับ `redirect_uri` · **error map ไม่เปลี่ยน** — PKCE mismatch จาก Keycloak มาเป็น `invalid_grant` → ใช้ 422 message เดิม
  2. **email fallback chain `email → google-mail → office365-mail`** (ticket 02 Amendment 2, verified-live 2026-09-08): ลำดับสำคัญ — บุคลากรมี claim `email` จริง (ชื่อ claim คือ `email` **ไม่ใช่ `mail`** ตามคู่มือ!) · นิสิตมี `google-mail` (@ku.th) หรือ `office365-mail` (@live.ku.th) · candidate แต่ละตัวต้องผ่าน `FILTER_VALIDATE_EMAIL` + lowercase · chain ไม่เจออะไรเลย = `MissingEmailException` 422 fail-closed เหมือนเดิม · **`nameFromClaims()` ห้ามแตะ** (standard `name` verified ว่ามีให้ทุกบัญชี)
- **Live happy path ผ่านจริงผ่าน backend เรา (2026-09-08):** บัญชีนิสิต → email มาจาก `google-mail` · บัญชีบุคลากร → email มาจาก `email` · user `role=ku_member` + `auth_provider=ku_sso` ถูกช่องทั้งคู่ · `/me` 200 · re-login ได้ user id เดิม (ไม่ duplicate) · replay code เดิม 422 · SSO cookie auto-login ต้อง logout KU ก่อนสลับบัญชี
- **Test gotcha (จดกันลืม):** `Http::fake([...])` เรียกซ้ำใน test เดียว **ไม่ได้ replace stub** — เป็นการ append (`Factory::fake → stubUrl → stubCallbacks->merge`) และตอน consume ใช้ `->first()` → **stub ตัวแรกชนะเสมอ** fake ที่สองเงียบๆ ไม่มีผล · ต้องการ response ต่างกันต่อ request ให้ใช้ `Http::sequence()` หรือแยก test (เคส `test_exchange_second_login_...` เดิมผ่านโดยบังเอิญเพราะ assertion ไม่ได้แยกแยะ stub)
- **ไฟล์ที่เปลี่ยน:** `app/Http/Controllers/Api/V1/SsoController.php` (validate + relay) · `app/Services/Sso/KuSsoService.php` (signature `exchangeCode` + email chain) · `config/ku_sso.php` (comment ตามความจริงใหม่) · `tests/Feature/SsoExchangeTest.php` (13 → 18 เคส)

## 🛏️ King-Size Availability — `GET /availability?bed_type=king_size` (2026-09-09)

- **โจทย์:** frontend โชว์จำนวน "ห้อง king (ชั้น 8) เหลือ" ไม่ได้ เพราะ availability endpoints ทั้ง 5 นับที่ระดับ room_type เท่านั้น — ไม่มีมิติ `bed_type`. ทางออก = **extend** `GET /availability` ด้วย optional param (ไม่สร้าง endpoint ใหม่) ผ่านการ grill-me 5 คำตอบ (shape / นับยังไง / response / ขอบเขต bed_type / นิยาม pool)
- **Decisions ที่ล็อก (ห้าม re-litigate โดยไม่มี evidence ใหม่):**
  1. **Shape:** extend `/availability` เดิม — ไม่แตะ `/availability-per-day`, `/availability-ranges`, `/unavailable-*` (ขยายภายหลังถ้า frontend ต้องการ)
  2. **Hybrid counting ตาม lifecycle** (สำคัญ — `booking_rooms.room_id` ถูก assign เฉพาะหลัง booking `paid`/`confirmed`):
     `king_occupied = (BR bed_preference='king_size' และ room_id IS NULL) + (BR ที่ room.bed_type='king_size')` — เงื่อนไข 2 แขนกันหมด (null ↔ not null) ไม่นับซ้ำ. BR ลอย (no-preference + ไม่ assign) ไม่นับเป็น king
  3. **Response:** ไม่ส่ง `bed_type` = byte-identical กับเดิม; ส่งแล้ว `available_rooms` เป็น king-aware + เพิ่ม `king_total_rooms` / `king_occupied` + `search_criteria.bed_type` echo
  4. **ขอบเขต:** `bed_type` รับ `king_size` เท่านั้น (`nullable|in:king_size` — ส่ง `twin` → 422) ตาม `bed_preference` ฝั่ง booking
  5. **king pool = sellable** (`status NOT IN (maintenance, reserved_closed)`) — ตรงกับ `createBooking`/`withSellableRoomsAndRates` **ไม่ใช่** `status='available'` แบบ `rooms_count` รวมของ endpoint นี้ (สถานะ snapshot วันนี้บอกความว่างวันจองอนาคตไม่ได้)
- **สูตร:** `available_rooms(king) = max(0, king_total_rooms − king_occupied)` · BR states ที่นับ `{draft, confirmed, checked_in}` เหมือนเดิม · overlap half-open เหมือนเดิม
- **ไฟล์ที่เปลี่ยน:**
  1. `app/Http/Controllers/Api/V1/RoomController.php` — `availability()`: validate `bed_type` + 2 withCount conditional (`king_total_rooms`, `king_occupied_count` ด้วย `whereHas('room')`) + เติมฟิลด์ใน map เฉพาะเมื่อ param มา
  2. `tests/Feature/RoomKingAvailabilityTest.php` (ใหม่) — 10 tests: BC (ไม่ส่ง param ไม่มีฟิลด์ king), pool นับเฉพาะ king sellable, king-pref ยังไม่ assign หัก king, assigned-king หัก king, assigned-twin ไม่หัก, floating ไม่หัก, checked_out ปล่อยคืน, non-overlap ไม่หัก, AND กับ max_guests, twin/double → 422
  3. `docs/api_guide.md` — เอกสาร param + semantics + ตัวอย่าง response โหมด king
## 🐘 PostgreSQL Migration & UUID Validation Fix (2026-09-11)

- **โจทย์:** เซิร์ฟเวอร์เปลี่ยนฐานข้อมูลไปใช้ PostgreSQL (`dbc.ku.ac.th`) แล้วรัน `php artisan migrate` ไม่ผ่านที่ `2026_07_22_100100_move_room_rate_to_global_rates` ทำให้ migrations ที่เหลือ (booking confirmations, status change logs, discount system, booking_room amount) ค้าง ไม่ถูกสร้าง
- **Root Cause 1:** ใน migration `2026_07_22_100100_move_room_rate_to_global_rates.php` มีการใช้ `DB::table('global_rates')->insert([... 'is_active' => true ...])` ซึ่ง PDO แปลง PHP boolean `true` เป็น integer `1` ส่งผลให้ PostgreSQL ฟ้อง `SQLSTATE[42804]: Datatype mismatch: ERROR: column "is_active" is of type boolean but expression is of type integer`
- **Root Cause 2:** Route `GET /api/v1/rooms/{id}` และ `/api/v1/room-types/{id}` เมื่อถูกเรียกด้วยค่าที่ไม่ใช่ UUID (เช่น `not-a-uuid`) ส่ง `$id` เข้า `Room::find($id)` ตรงๆ ใน PostgreSQL จะเกิด `SQLSTATE[22P02]: Invalid text representation: ERROR: invalid input syntax for type uuid` และกลายเป็น HTTP 500 แทนที่จะเป็น 404
- **แก้ไข:**
  1. `database/migrations/2026_07_22_100100_move_room_rate_to_global_rates.php`: เปลี่ยน `'is_active' => true` เป็น `'is_active' => DB::raw('TRUE')` ตาม AGENTS.md rule
  2. `app/Http/Controllers/Api/V1/RoomController.php`: เพิ่ม `Str::isUuid($id)` guard ใน `getRoomById` และ `getRoomTypeById` หากไม่ใช่ UUID ให้ตอบ `404 Not Found` ทันที
  3. `tests/Feature/RoomTest.php`: เพิ่มเทสต์สำหรับ `getRoomById` และ invalid UUID checks (404)

## 💰 Money Standard: integer satang → integer บาทล้วน (2026-09-11)

- **โจทย์:** เปลี่ยนมาตรฐานเงินทั้งระบบจาก integer satang (สตางค์) เป็น **integer บาทล้วน non-decimal** — storage = wire format เดียวกัน ไม่มีการแปลงหน่วยที่ขอบ API อีกต่อไป
- **สิ่งที่เปลี่ยน:**
  1. Migration `2026_09_11_090000_convert_money_satang_to_integer_baht` — แปลงข้อมูลเดิม ÷100 ทุกคอลัมน์เงิน (`bookings.total_amount`, `booking_rooms.{room_amount,discount_amount,amount}`, `addons` 4 price cols, `global_rates.default_price`, `payments.amount`, `receipts.amount`) + `discounts.value` **เฉพาะ type `fixed`/`set_room_price`** (type `percent` 1-100 ห้ามหาร) + refresh column comment payments/receipts · driver-agnostic integer division (SQLite/PG ผลตรงกัน)
  2. ลบ `app/Support/Money.php` + `tests/Unit/Support/MoneyTest.php` — ไม่มีจุดไหนต้องแปลง satang↔baht แล้ว
  3. `app/Models/RoomType.php` — ลบ accessor/mutator `extra_bed_price` (เปลี่ยนเป็น cast `integer`), `rates` accessor คืน integer ตรง ๆ → **wire format เปลี่ยนจาก `"1200.00"` (baht string) เป็น `1200` (int)** ที่ `GET /room-types*`, `/availability`, calendar ทั้ง 4
  4. Seeders — `GlobalRateSeeder` (breakfast 200, early/late 100 บาท/ชม., extra_bed 500), `RoomSeeder` (rate cards + extra_bed_price เป็น integer บาท), `DiscountSeeder` (SAVE200 → 200, DELUXE990 → 990, LIMITED50 → 100; WELCOME10 percent คงเดิม)
  5. `StoreReceiptRequest`/`UpdateReceiptRequest` — `amount` จาก `numeric` เข้มเป็น `integer|min:0`
  6. Tests — แปลง fixture/assertion ที่ผูกกับ seeded values (`BookingKuMemberPricingTest`, `DiscountTest`, `DiscountSeederTest`, `RoomSeederTest`, `RoomTest`, `GlobalRateSeederTest`) + wire-format tests (`RoomTypeRatesListTest` regex `/^\d+\.\d{2}$/` → `/^\d+$/`, `RoomTypeRatesCalendarTest`) + comment ใน `TestCase` · **BookingTest/FrontDeskTest/PaymentTest/BookingConfirmationTest ฯลฯ คงเลข fixture เดิม** (inline ทั้งชุด สอดคล้องภายในตัว — อ่านเป็นบาท เช่น rate 1500 บาท/คืน)
  7. Docs — `AGENTS.md` (money convention + wire format), `docs/api_guide.md` (Money Policy + seeded defaults + ตาราง column), `docs/database-er.md` (annotations)
- **ผล:** `php artisan migrate:fresh --seed` ผ่าน · full test suite **386 passed (1335 assertions)** · หน่วยเงินเดียวทั้งระบบ: integer บาท
- **หมายเหตุ deploy:** DB เดิมบน server แค่ `php artisan migrate` — ข้อมูลถูกแปลง ÷100 อัตโนมัติ (ป้องกันการ rerun ด้วย migration marker; เศษสตางค์ < 100 ถูกตัดด้วย integer division)

## 📅 Advance Notice Rule — จองล่วงหน้า ≥ 2 วัน (2026-09-16)

- **โจทย์:** Wayfinder map `booking-create-rules`, Ticket 01 — ผู้ใช้ทั่วไปไม่สามารถจองห้องพักล่วงหน้าน้อยกว่า 2 วันปฏิทิน (Asia/Bangkok) ได้ เพื่อให้ทางโรงแรมมีเวลาจัดเตรียมห้องพัก
- **Decisions ที่ล็อกตาม Spec (Wayfinder Ticket 01):**
  1. **Rule:** `check_in` ต้องเป็นวันปัจจุบัน + อย่างน้อย 2 calendar days (`Carbon::now('Asia/Bangkok')->startOfDay()->addDays(2)`)
  2. **Config-driven:** `config/booking.php` เก็บ `min_advance_days` (default 2, env `BOOKING_MIN_ADVANCE_DAYS`) และ `max_rooms_per_booking` (default 4, env `BOOKING_MAX_ROOMS_PER_BOOKING` สำหรับ Ticket 02)
  3. **Shared Helper Single Source of Truth:** `App\Support\BookingRule` (`isAdmin`, `minAdvanceDays`, `maxRoomsPerBooking`, `earliestCheckInDate`, `earliestCheckInDateString`, `checkInRule`, `checkInMessage`)
  4. **Validation Layer (4 Write Paths):** บังคับใช้ผ่าน FormRequest ทั้ง 4 เส้นทาง:
     - `POST /api/v1/bookings` (`StoreBookingRequest`)
     - `POST /api/v1/bookings/{id}/rooms` (`AddBookingRoomsRequest`)
     - `PUT /api/v1/bookings/{id}/rooms/{roomId}` (`UpdateBookingRoomRequest`)
     - `PUT /api/v1/bookings/{id}/rooms` (`UpdateBookingRoomsRequest`)
  5. **Admin Exemption:** Admin ได้รับการยกเว้นให้สามารถจองวันนี้หรือพรุ่งนี้ได้ (`≥ today` ใน Bangkok time) แต่ห้ามจองย้อนหลังในอดีต (`< today`). ตรวจสอบสิทธิ์จาก Sanctum role (`$user->role === 'admin'`) เท่านั้น **ไม่** ตรวจจาก payload field `source` เด็ดขาดเพื่อป้องกันการปลอมแปลง
  6. **Error Format:** HTTP `422 Unprocessable Content` พร้อมข้อความภาษาไทย:
     - ทั่วไป: `"วันที่เช็คอินต้องจองล่วงหน้าอย่างน้อย 2 วันค่ะ"` (หรือ N วันตาม config)
     - Admin (เมื่อจองในอดีต): `"วันที่เช็คอินต้องไม่เป็นวันในอดีต"`
  7. **Backward Compatibility:** Grandfathered draft bookings ที่สร้างไว้ก่อนหน้าสามารถเปิดดู (GET) ได้ปกติ ไม่กระทบ read endpoints
- **ไฟล์ที่เปลี่ยน/เพิ่ม:**
  1. `config/booking.php` — configuration file ใหม่
  2. `app/Support/BookingRule.php` — helper class ใหม่
  3. `app/Http/Requests/StoreBookingRequest.php` — ปรับ rule และ custom message ของ `booking_rooms.*.check_in`
  4. `app/Http/Requests/AddBookingRoomsRequest.php` — ปรับ rule และ custom message ของ `booking_rooms.*.check_in`
  5. `app/Http/Requests/UpdateBookingRoomRequest.php` — ปรับ rule และ custom message ของ `check_in`
  6. `app/Http/Requests/UpdateBookingRoomsRequest.php` — ปรับ rule และ custom message ของ `booking_rooms.*.check_in`
  7. `docs/api_guide.md` — อัปเดตเอกสารทั้ง 4 endpoint
  8. `tests/Feature/BookingTest.php` — อัปเดต fixture dates จาก `+1` เป็น `+2/+4` ให้สอดคล้องกับกฎใหม่ (73 tests passed)
  9. `tests/Feature/BookingAdvanceNoticeTest.php` — feature tests ใหม่ 15 tests ครอบคลุม boundary, 4 paths, admin exempt, spoof guard, grandfathered drafts, และ config overrides
- **ผลการทดสอบ:** Full test suite **401 passed (1380 assertions)** ใน 62.48s · Pint clean

## 🚪 Room Cap Rule — ลิมิต 4 ห้องต่อ 1 booking (2026-09-16)

- **โจทย์:** Wayfinder map `booking-create-rules`, Ticket 02 — ผู้ใช้ทั่วไป (non-admin) ไม่สามารถจองห้องพักเกิน 4 ห้องใน 1 booking (ทั้งตอนสร้างการจองใหม่ และตอนเพิ่มห้องเข้า draft เดิม) หากต้องการจองเกินต้องติดต่อผู้ดูแลระบบ (admin)
- **Decisions ที่ล็อกตาม Spec (Wayfinder Ticket 02):**
  1. **Rule:** ลิมิตไม่เกิน 4 ห้องต่อ 1 booking สำหรับ non-admin (`<= 4` ห้องผ่าน, `5` ห้องได้ 422)
  2. **Config-driven:** ใช้ knob `max_rooms_per_booking` ใน `config/booking.php` (default 4, ปรับผ่าน env `BOOKING_MAX_ROOMS_PER_BOOKING`) ที่เตรียมไว้ตั้งแต่ใบ 01
  3. **Shared Helper:** ใช้ `App\Support\BookingRule` (`maxRoomsPerBooking`, `roomCapRule`, `roomCapMessage`, `isAdmin`) เป็น single source of truth
  4. **Enforcement Points:**
     - `POST /api/v1/bookings` (Create): บังคับที่ FormRequest layer (`StoreBookingRequest`) โดยตรวจนับ array `booking_rooms` ด้วย rule `max:4` (สำหรับ non-admin)
     - `POST /api/v1/bookings/{id}/rooms` (Add rooms): บังคับที่ Controller guard ใน `BookingController@addRooms` ก่อน `DB::beginTransaction()` โดยนับห้องเดิมจริงใน booking (`$booking->bookingRooms()->count()`) รวมกับห้องใหม่ที่ขอเพิ่ม
     - Batch edit (`PUT /bookings/{id}/rooms`) และ update booking-room รายห้อง ไม่เพิ่มจำนวนห้อง จึงคงพฤติกรรมเดิม ไม่ตรวจ cap
  5. **Admin Exemption:** Admin ได้รับการยกเว้นทุกกรณี สามารถจองหรือเพิ่มห้องเกิน 4 ห้องได้ (เช็คจาก Sanctum login role เท่านั้น ห้ามใช้ field `source` ใน request body)
  6. **Error Format:** HTTP `422 Unprocessable Content` พร้อมข้อความภาษาไทยแนะนำให้ติดต่อผู้ดูแล: `"สามารถจองได้สูงสุด 4 ห้องต่อการจอง หากต้องการจองมากกว่านี้ กรุณาติดต่อผู้ดูแลค่ะ"` (หรือ N ห้องตาม config)
  7. **Backward Compatibility:** Grandfathered draft bookings ที่มีอยู่เดิมไม่ถูกกระทบ
- **ไฟล์ที่เปลี่ยน/เพิ่ม:**
  1. `app/Support/BookingRule.php` — เพิ่ม `roomCapRule` และ `roomCapMessage`
  2. `app/Http/Requests/StoreBookingRequest.php` — เพิ่ม room cap validation rule และ custom message บน `booking_rooms`
  3. `app/Http/Controllers/Api/V1/BookingController.php` — เพิ่ม early guard ใน `addRooms` ก่อน `DB::beginTransaction()`
  4. `docs/api_guide.md` — อัปเดตเอกสาร `POST /bookings` และ `POST /bookings/{id}/rooms`
  5. `tests/Feature/BookingRoomCapTest.php` — feature tests ใหม่ 10 tests ครอบคลุม create cap (4 vs 5), add-rooms cumulative count (3+2 vs 3+1), admin exemptions, spoof guard, batch edit integrity, และ config override
  6. `cline.md` — บันทึกประวัติและ architectural decisions
- **ผลการทดสอบ:** Full test suite **411 passed (1413 assertions)** · Pint clean

## 🧊 WebSocket realtime — ยกเลิกถาวรจาก roadmap (2026-09-23, owner decision)

- สถานะเปลี่ยนจาก **DEFERRED (รอหลักฐาน polling ไม่พอ)** → **CANCELLED (ตัดออกจาก roadmap ทั้งหมด)** — housekeeping dashboard ใช้ **polling เป็นดีไซน์สุดท้าย** (Phase A จบ 2026-07-15)
- เหตุผลเดิมยังยืนเป็น record ห้าม re-litigate: auth gap (private channel คืน 403 บน API-only + Sanctum), YAGNI, cost (Reverb server + queue worker + Echo wiring)
- **ห้ามเสนอ WebSocket/Reverb/Echo ซ้ำ** — จะทำได้ต่อเมื่อ owner สั่งใหม่เท่านั้น
- อัปเดตหัวข้อ "Housekeeping Dashboard" ใน `AGENTS.md` เป็นสถานะ CANCELLED แล้ว (background เดิมอยู่ใน `house_keep_plan.md`)

## 🛡️ TOCTOU createBooking — ปิดปัญหาด้วย draft real-time (2026-09-23, owner decision)

- **สรุปเดิม:** availability count ใน `createBooking()` ทำใน `DB::beginTransaction()` แต่ไม่มี `lockForUpdate` บน room/BR pool → เคยจดว่ามี TOCTOU window (2 request พร้อมกันผ่าน check ทั้งคู่แต่ห้องไม่พอ)
- **มติใหม่: ถือว่าเคลียร์โดย design** เพราะ:
  1. availability count นับ `booking_rooms` ตั้งแต่ status `draft` — `whereIn('status', ['draft','confirmed','checked_in'])` ใน `BookingController::createBooking` (block ห้องตั้งแต่มีคนจองตอนนั้น)
  2. flow ปัจจุบัน **สร้าง draft booking แบบ real-time ทันทีที่ผู้ใช้เริ่มจอง** — draft กิน slot ทันที + `payment_deadline` 24 ชม. → คำขอถัดไปเห็น draft ใน count และถูกตัดจำนวนห้องทันที
  3. draft หมดอายุถูก `CleanupExpiredDrafts` (02:00) กวาดแล้วคืน slot อัตโนมัติ
- หน้าต่าง race คงเหลือเฉพาะจังหวะ create-draft พร้อมกันเป๊ะมิลลิวินาที — **owner ยอมรับ risk นี้แล้ว ปิดเป็นข้อติดตาม · ห้ามเติม `lockForUpdate` เองโดยไม่มีหลักฐาน**
- เปิดใหม่ได้เมื่อเจอ overbooking จริงใน prod — ทางแก้ที่จดไว้: `Room::where('room_type_id',$rtId)->lockForUpdate()->count()` ก่อน count overlap (SQLite no-op — ทำงานจริงบน PostgreSQL) แล้วจดที่นี่อีกครั้ง
- **🔄 มติเปิดใหม่ + implemented แล้ว (2026-12-08, map `booking-burst-hardening` ticket 01 — นับ availability ซ้ำหลังถือ sequence lock):**
  - **หลักฐาน trace ที่ทำให้เปิดมติ:** `Booking::generateUniqueConfirmation()` ใช้ `DB::transaction()` ซ้อนข้างใน transaction ชั้นนอกของ `createBooking()` — Laravel ทำเป็น **savepoint ไม่ใช่ commit** → `lockForUpdate()` บน row ของ `booking_sequences` จึง**ถือต่อจนถึง `DB::commit()` ชั้นนอก** การนับ availability ครั้งเดียวก่อน lock จึงมีหน้าต่าง race กว้างเท่าช่วง "นับ → commit" (request อื่นที่ commit draft ในช่วงนั้นไม่เคยถูกนับ → สร้าง draft เกินจำนวนห้องได้เท่าจำนวน worker ที่รันพร้อมกัน — ไม่ใช่มิลลิวินาที ตามที่มติ 2026-09-23 เข้าใจเดิม)
  - **มติ owner (grill-me 2026-12-08):** นับซ้ำหลังถือ sequence lock เดิม — **ไม่เพิ่ม lock ใหม่ · ไม่แตะ `generateUniqueConfirmation()` · ไม่แตะ write path อื่น** (`addRooms`/`updateRoom(s)`/`shift-dates` เป็น residual race — Out of scope ของ map)
  - **Implementation:** loop availability เดิมของ `createBooking` ย้ายเป็น private `BookingController::assertAvailability(array $requestedByType, Request $request): void` (ย้ายล้วน ไม่เปลี่ยนเงื่อนไข — `sellableCapacity()` + `holdingSlot()` + batch overlap + `assertKingCapacity()` ครบ) เรียก **2 จุด**: ก่อน `generateUniqueConfirmation()` (fast-fail เหมือนพฤติกรรมเดิม — ห้องเต็มตอบ 422 ทันทีโดยไม่เข้าคิว lock) และหลังมันคืนค่า (จุดที่สอง **authoritative** — ขณะนั้นถือ row lock ของ `booking_sequences` อยู่ คู่แข่งที่ commit ระหว่าง "นับจุดแรก → ถือ lock" ถูกนับเห็นเสมอ → 422 ก่อนเขียน row ใด ๆ) · ข้อความ 422 (`ขออภัย ห้องพักประเภทที่เลือกเต็มแล้วในช่วงเวลาดังกล่าว`) + HTTP status คงเดิมทั้งสองจุด · critical section ยาวขึ้น ~3 round-trip — ยอมรับแล้ว ห้าม optimize เพิ่ม
  - Tests: `tests/Feature/BookingAvailabilityRecheckTest.php` (4 tests — จำลอง race ด้วย `DB::listen`: ณ query ครั้งแรกที่แตะ `booking_sequences` ฝัง `booking_room` draft แข่งที่ `holdingSlot()` นับ (ชนิดห้อง/ช่วงวันเดียวกัน) เข้า transaction เดียวกัน) · **บนโค้ดเก่าเคสหลัก fail ตามคาด** (`Expected response status code [422] but received 201` — overbooking จำลองสำเร็จ) · หลังแก้ผ่านหมด 4/4 (21 assertions) · Full suite ตอนปิด ticket: **1166 passed (5117 assertions)**

## ⏱️ REQ-008 — Draft Lock 15 นาที + scope holdingSlot (2026-09-24, owner decision)

- **owner decision:** "draft + payment deadline รวม 15 นาที" (แทน 24 ชม. เดิม — ตรง REQ-008 ของ SRS v2: ผู้กดก่อนล็อกห้อง 15 นาที หมดเวลาแล้วปลดล็อกเป็นห้องว่างคืน)
- **การเปลี่ยนแปลง:**
  1. `config/booking.php` ใหม่: `payment_deadline_minutes` (env `BOOKING_PAYMENT_DEADLINE_MINUTES`, default 15) — ใช้ใน `BookingController::createBooking`
  2. **`BookingRoom::scopeHoldingSlot()`** — scope กลางของ "ชุดสถานะที่กิน slot": draft(ยังไม่หมด deadline) + confirmed + checked_in · **draft ที่ `payment_deadline` ผ่านไปแล้วไม่กิน slot** — ปลดล็อกห้องทันทีตอน query (deadline `null` = กิน slot ตามเดิม — walk-in style) · แทนที่ `whereIn('status', ['draft','confirmed','checked_in'])` เดิมครบ **13 จุด**: BookingController 4 write paths, RoomController calendar/availability 7 จุด, `RoomAllocator`, `BookingPriority`, `BookingRoom::assignAvailableRoom()` — **ห้ามเขียน whereIn ชุดนี้เองนอก scope อีก**
  3. `CleanupExpiredDrafts` schedule จาก daily 02:00 → **ทุก 5 นาที** (`routes/console.php`) — เพราะ deadline สั้นลงมาก sweep วันละครั้งไม่ทัน; command เป็นแค่ garbage-collect (slot ปลดจริงที่ query)
- ผลข้างเคียงที่ออกแบบไว้: `BookingConfirmationController` guard เดิม (ส่งสลิปบน draft ที่หมด deadline = 422) ทำงานร่วมโดยตรง — user ต้องส่งสลิปภายใน 15 นาที; `verify_error` ส่งใหม่ได้แม้หมด deadline (ไม่เปลี่ยน)
- Tests: `tests/Feature/DraftSlotReleaseTest.php` (4 tests — ล็อกภายใน 15 นาที / ปลดทันทีเมื่อหมดเวลา / availability endpoint เห็น slot คืน / sweep ลบจริง) · Full suite 461 passed

## 🗓️ Long stay — จองรายเดือน / จองเหมา (2026-09-24, SRS v2 REQ-014/026/027 — owner สั่งทำจาก gap ตรวจ SRS)

- สถานะเดิม: ไม่มี cap จำนวนคืนอยู่แล้ว (จอง 30 คืนผ่านอยู่แล้วโดยกฎเดิม) — gap จริงคือ "ระบบไม่รู้จัก concept รายเดือน/จองเหมา"
- **การเปลี่ยนแปลง (ไม่มี migration — derived ทั้งหมด):**
  1. `config/booking.php`: `monthly_min_nights` (env `BOOKING_MONTHLY_MIN_NIGHTS`, default **30** — REQ-026) + `block_min_nights` (env `BOOKING_BLOCK_MIN_NIGHTS`, default **21** — REQ-027 จองเหมา ใช้กติกาตามรายเดือน)
  2. `BookingRoom` appends ใหม่: **`nights`** (จำนวนคืน — mirror สูตร controller, ครึ่งวันนับ 1 คืน) + **`stay_type`**: `monthly` | `block` | `daily` — ออกทุก response ที่ serialize BookingRoom
  3. ส่วนลดใช้กับ long stay ได้ตามระบบเดิม (REQ-026 — DiscountService คิดเฉพาะ `room_amount`)
- 🚧 **ยังไม่ครบ REQ-026:** การจ่ายเงินแบบ มัดจำ/ค้างชำระ(ERP) ของรายเดือน รอ design แมป `wayfinder/booking-payment-types` (payment_type) — จะอ้าง stay_type ตอน implement ได้
- Tests: `tests/Feature/BookingLongStayTest.php` (5 tests — 30 คืน monthly / 21 คืน block จองวันเดียวกันโดย admin / 3 คืน daily / 60 คืนไม่โดน cap / ส่วนลด 10% บน 30 คืน = 45,000−4,500)

## ⏱️ REQ-001.4 — Sanctum token หมดอายุ 8 ชั่วโมง (2026-09-24, owner decision)

- `config/sanctum.php`: `expiration` จาก `null` → **480 นาที** (env `SANCTUM_TOKEN_EXPIRATION_MINUTES`) — token เกิน 8 ชม. นับจาก `created_at` ถูก Sanctum guard ปฏิเสธ 401
- ⚠️ **ความหมายเปลี่ยนจากเดิม "token ไม่หมดอายุเองทั้ง life"** — จุดที่เกี่ยว: multi-device semantics ยังเหมือนเดิม (token แต่ละตัวหมดอายุอิสระ, logout ยังลบเฉพาะ current token) แต่ตอนนี้ทุก token มีอายุ 8 ชม. · เป็น **hard expiry ไม่ใช่ sliding inactivity** — SRS เขียนว่า "ไม่มีการเคลื่อนไหว 8 ชม." แต่เลือก hard expiry เพราะเป็นกลไก built-in ของ Sanctum (proven, 0 custom code) และเข้มกว่า (กัน token ค้างข้ามวัน) — ถ้าอนาคตอยากได้ sliding จริง ต้องทำ middleware อ่าน `last_used_at` ก่อน guard (จดไว้ อย่าแก้ expiration ให้กลายเป็น sliding)
- ผลต่อ frontend: ควรจับ 401 แล้ว redirect ไป login (SsoExchange/AuthController ไม่ต้องแก้ — `createToken` เหมือนเดิม)
- Tests: `tests/Feature/SanctumTokenExpirationTest.php` (3 tests — ใช้ได้ / 479 นาทียังอยู่ / 481 นาที 401)

## ⏰ REQ-032/034 — Early/Late ไม่เกิน 7 ชั่วโมง (2026-09-24 — ตรวจแล้ว มีอยู่แล้ว + ปิดช่อง test)

- ตรวจจาก SRS v2 gap list แล้วพบว่า **validation `max:7` มีครบทั้ง 4 write paths อยู่แล้ว** (StoreBookingRequest / AddBookingRoomsRequest / UpdateBookingRoomRequest / UpdateBookingRoomsRequest — ทั้ง canonical `early_checkin`/`late_checkout` และ alias `early_hours`/`late_hours`, ข้อความไทยครบ)
- ช่องที่หายคือ test — เพิ่ม `tests/Feature/BookingAddonHoursCapTest.php` 3 tests ครอบ add-rooms (`early_hours=8` → 422) / แก้รายห้อง (`late_checkout=8`) / แก้ batch (`late_hours=8`) — create path มี BookingTest คุมอยู่แล้ว

## 💸 Additional charges บวกยอดจริง (2026-10-15 — srs-v2-gap-closure ticket 13, REQ-042/044)

- **นิยามยอดใหม่ (มติ owner ticket 12 — ห้าม re-litigate):** `total_amount` = **ค่าห้องล้วนตลอดไป** (invariant Σ `booking_rooms.amount` == `total_amount` ไม่พัง) · booking append **`charges_total`** = Σ `additional_charges.price` · **`outstanding_amount` = max(0, total + charges − paid)** · **`is_paid` = paid ≥ total + charges** · `deposit_amount` 50% **ไม่ขยับ** (มัดจำผูกค่าห้อง) — สูตรอยู่ที่ accessors ใน `Booking` (`getChargesTotalAttribute`/`getOutstandingAmountAttribute`) + **`Booking::syncIsPaid()`** = จุด recompute `is_paid` เดียว เรียกจาก `AdditionalChargeController` ทั้ง create/update/delete (update ย้าย booking → recompute ทั้งสอง booking)
- **จุดเปรียบเทียบ is_paid ที่ต้องรวม charges (แก้ครบ 3 จุดแล้ว):** verify สลิป (`BookingConfirmationController::verify`) · `FrontDeskController::recordPayment` · surcharge guard ใน `BookingController` (downgrade guard + reset false — ยอดรวม = total + charges)
- **การชำระ:** charge หลังจ่าย/เข้าพัก เก็บที่ front desk ผ่าน `recordPayment` **เท่านั้น** (admin+staff — staff คุมความถูกต้อง มติข้อ 4) — **ไม่เปิด**ให้ user ส่งสลิปเพิ่มผ่าน confirm flow · payments ledger ยังเขียน 3 จุดเท่าเดิม · state machine ไม่ถูกแตะ (charge เปลี่ยนแค่ boolean `is_paid` — ไม่ transition)
- **การผูกห้อง:** `booking_room_id` nullable FK→`booking_rooms` (restrict) — ใส่คู่ = จดต่อห้อง (REQ-042) · ใส่เดียว = รวมทั้ง booking · validate ลูก-พ่อ ใน FormRequest (422 ถ้าไม่ใช่ลูกของ `booking_id`)
- **REQ-044 addon:** รวมกลไกเดียวกับ charges — `charge_type` เพิ่มค่า **`addon`** (เท่ากับ damage|rental|addon) · **ไม่แตะ**ตาราง `addons` fixed (เหตุผลปฏิเสธ "ย้ายไป addons": guard checked_in 422 + per-room เท่านั้น + JSON ไร้ FK — จดใน ticket 12)
- **API:** CRUD เดิม (`POST/PATCH/DELETE /additional-charges`, admin+staff) + **`GET /api/v1/bookings/{bookingId}/additional-charges` ใหม่** — 🆕 **ปลดธรรมเนียม "charges ไม่มี GET อ่านผ่าน report อย่างเดียว"** เพราะยอดเงินของ booking ขึ้นกับ charges แล้ว หน้า front desk ต้องอ่านรายการ/ยอดได้ทันที · response ของ create/update/delete/list แนบ **snapshot เงิน booking** (`charges_total`/`outstanding_amount`/`booking_is_paid`/`booking_status`) ให้หน้างานอัปเดตรอบเดียว
- **สถานะยืดหยุ่น (มติ 4a):** บันทึก charge ได้**ทุกสถานะ booking** — ไม่ guard checked_in ขึ้นไป (กันเคสพบความเสียหายทีหลัง checkout · staff คุมเอง)
- **รายงาน:** `AdditionalChargesReportData` เพิ่ม filter หมวด **บริการเสริม (addon)** (template JSON + filterRules) · `DailyFinancialReportData` ไม่แก้ — เงินเก็บ charge ไหลเข้าเป็นแถว payments (เงินสด) เอง · `ManagerReportData` เป็น occupancy ล้วนไม่เกี่ยวเงิน
- Tests: `tests/Feature/AdditionalChargeBookingTotalTest.php` (12 tests — per-room/per-booking + 422 ลูก-พ่อ + recompute is_paid ตอนแก้/ลบ + deposit ไม่ขยับ + recordPayment ของ staff + verify สลิปรวม charge + GET + สิทธิ์ + addon filter + daily-financial + regression ไม่มี charge)

## 📋 SRS v2 Gap Register — ของที่เหลือจาก SRS (srs_room_booking_v2.pdf) (2026-09-24)

> owner ตรวจ PDF SRS v2 เทียบระบบ แล้วสั่ง: ทำข้อ 1/2/5/6 (+ต่อมาย้าย 7 มาจด) · เพิ่ม ticket ในแมปเปิดสำหรับ 8/9/11 · ที่เหลือ "take note" — รายการจด ณ วันที่ 24/09/26:

1. **REQ-042/044 — ค่าเสียหาย/ค่าปรับ/บริการเสริม (addon) ต่อห้อง-ต่อ booking:** ✅ **implemented แล้ว (2026-10-15)** — design ล็อกใน wayfinder `srs-v2-gap-closure` ticket [12](./wayfinder/srs-v2-gap-closure/tickets/12-charges-toward-total-grilling.md) + implement ticket [13](./wayfinder/srs-v2-gap-closure/tickets/13-charges-toward-total-impl.md) — ดูหัวข้อ "💸 Additional charges บวกยอดจริง" ด้านล่าง · REQ-045 (upgrade) = interpretation ใน deviation ledger ข้อ 7 แล้ว
2. **REQ-020/040/009.2 — เอกสาร Quotation / ใบ confirm 2 รูปแบบ (แสดง/ไม่แสดงราคา) / Guest Folio:** PDF documents effort — excel-reports ตัดเป็น out-of-scope ไว้แล้ว ยังไม่มีใคร chart (จับคู่ roadmap "report templates + digital signature")
3. **REQ-033 — ไฟล์หลักฐาน check-in (บัตรประชาชน/Registration/guest register/PDPA) เก็บ 1 ปี:** `images` table + private disk พร้อม (morph ได้กับ BookingRoom) แต่ยังไม่มี endpoint อัปโหลดหลักฐานตอน check-in + ไม่มี retention 1 ปีใน `app:cleanup-images` (ตอนนี้ sweep แค่ orphan + สลิป rejected 30 วัน) — owner สั่ง take note (24/09/26), ยังไม่ทำ
4. **หมวด 3.8 ใบเสร็จรับเงิน (ต่อ booking, แบ่งราคา 1–3 คน / กรอกราคาเอง):** ชนกับ `receipts` FROZEN (2026-07-24) — ต้องตัดสิน unfreeze/ตารางใหม่ ตอน design เงินของแมป `booking-payment-types` จบ (มีจดใน "Not yet specified" ของแมปแล้ว — ตัวนี้ update ด้วย req เลข REQ-00x ของ SRS)
5. **REQ-005 (NFR) — รองรับ 500 concurrent users:** ยังไม่เคย load test (throttle ต่อ route มีอยู่) — รอมีหลักฐานความจำเป็น
6. **REQ-001.3 — password reset (admin ส่งลิงก์):** เพิ่มเป็น ticket ในแมป `google-integration` แล้ว (ticket 08 — blocked-by email use cases) — ดูสถานะที่แมป
7. **REQ-039 — ประวัติสถานะห้องย้อนหลัง 1 ปี + REQ-015/016 ปัดเศษหลักสิบ/แพ็กเกจอาหารเช้า 100/200:** เพิ่ม ticket ในแมป `room-state-periods` (ticket 03) และ `booking-payment-types` (ticket 07) + excel-reports ticket 10 แล้ว — ดูที่แมป
- ส่วนที่ **เคยจดเป็น gap แล้วจบในวันนี้:** REQ-001.4 (8 ชม.) · REQ-008 (15 นาที) · REQ-014/026/027 (long stay) · REQ-032/034 (cap 7 ชม.)

## 🗓️ room_state_periods — ห้องสำรอง/ซ่อมแซม เป็นช่วงเวลาแบบ booking (2026-09-24, wayfinder/room-state-periods)

> Map ปิดครบ 6 tickets (grill HITL 01/02/04/05 + build 03/06) — **spec อยู่ที่ `wayfinder/room-state-periods/spec.md`** (16 touchpoints + non-goals) · commit ก้อนนี้ implement ตาม spec ทุกข้อ · suite **497 เขียว** (เดิม 472 + ใหม่ 25)

- **โมเดล:** ตาราง `room_state_periods` (room_id, kind `reserved|maintenance`, start_date, end_date **nullable เปิดปลายได้ทั้งสอง kind**, created_by) — single source of truth · **derived ตอน query ไม่มี sweep** (philosophy `holdingSlot()`) · `end_date` **exclusive** เหมือน `check_out` · active = `start <= today AND (end IS NULL OR end > today)` · overlap half-open เดียวกับ booking_rooms
- **ถอดออกทั้งคู่ พร้อม release เดียว:** column `rooms.is_reserved` (และ migration `2026_09_24_091500_add_is_reserved_to_rooms` ที่เพิ่งใส่ไปของ map reserved-room-pool — decision ticket 90 ถูก override) **และ** สถานะ `maintenance` (wildcard `maintenance => *` ถูกลบ) — Room machine เหลือ 5 สถานะ · migration ใหม่แปลงข้อมูลเดิม: `is_reserved=true` → reserved period เปิดปลาย (created_by NULL) · `status=maintenance` → maintenance period เปิดปลาย + **flip status → `available`** + audit log (`role system`) — `down()` best-effort คืนค่าจาก period active
- **Shared scope (ห้ามเขียนเงื่อนไข period เอง — เหมือนธรรมเนียม holdingSlot):** `RoomStatePeriod::scopeOverlapping/ActiveOn` + `Room::scopeFreeOfPeriod/scopeBlockedByPeriod` — consumer ทั้งหมด: summary availability (pool รายช่วง + reserved breakdown ใต้ flag), king counters, calendar 4 endpoints (`addPeriodsToOccupied()` — period เข้า occupied matrix รายวัน · `total_rooms_count` กลายเป็นห้องกายภาพเต็ม), allocator `loadRoomPool` (union window), `BookingPriority::hasX09Free`, walk-in, check-in
- **CRUD ใหม่ `GET/POST /rooms/{roomId}/periods` + `PATCH/DELETE .../{periodId}`** (role:admin,staff · **guard แยก kind ใน controller: reserved = admin เท่านั้น, maintenance = admin+staff ครบ verb** · kind immutable → `prohibited`) — logic domain อยู่ **`App\Services\RoomStatePeriod\RoomStatePeriodService`**: same-kind overlap **auto-merge** (row เดิมขยาย union · ซ้อนข้างในไม่เขียน · cascade absorb · ชน row เปิดปลาย = ยังเปิดปลาย) · booking effects **เฉพาะวันที่ครอบใหม่** (POST = ทั้ง window, PATCH = newlyCoveredSegments — **หดวันไม่แตะ booking เดิม**): draft booking ที่ BR ของห้อง overlap → ลบทันที (mechanism เดียวกับ destroyBooking + audit `draft → deleted`) · confirmed/checked_in → รายงาน `affected_bookings` ไม่แตะ · response = `period + merged + deleted_drafts + affected_bookings`
- **Audit:** ทุกเหตุการณ์ period → `status_change_logs` entity_type `'room_state_period'` (from/to = ช่วงวันที่ string `"YYYY-MM-DD..YYYY-MM-DD|NULL"`, create ใช้ `'-'`, delete ใช้ to `'deleted'` — log เขียน**ก่อน** hard delete)
- **⚠️ Breaking change สำหรับ frontend ku-home:** room JSON (`GET /rooms`, `/rooms/status`, `/rooms/{id}`) **ถอด key `is_reserved`** แล้ว — ใช้ **`active_periods`** = array period active วันนี้ `[{id, kind, start_date, end_date}]` (eager-load กัน N+1 · casts `date:Y-m-d` → wire format วันล้วน)
- **Gates:** walk-in — maintenance period → reject เสมอ · reserved period → ผ่านเฉพาะ admin ส่ง `include_reserved` (`IncludeReservedGate` คง helper เดิม แต่ความหมาย = reserved **period** ไม่ใช่ pool membership) · check-in — reject 422 เมื่อห้องปลายทางมี maintenance period ทับ `[check_in, check_out)` ของ BR (reserved ผ่าน — ฟรอนต์ย้ายด้วย assigned_rooms) · ปิดช่องเก่าเช็คอินห้อง maintenance หลุดผ่านเอง (สถานะถูกถอด)
- **DailyRoomMaintenance:** Phase 3 stale→dirty ข้ามห้องติด maintenance period active (กัน churn งาน daily ห้องที่ซ่อมอยู่) — ที่อื่นใน command ไม่แตะ (lifecycle เป็นอิสระจาก period)
- **Non-goals ตาม spec (อย่าเติมเอง):** BookingController capacity denominators คงนับห้องกายภาพ (fail-safe = allocator + check-in gate) · HousekeepingTask ไม่ผูก period เลย · flag ไม่ขยาย surface ใหม่ (calendar/createBooking/allocator — เป็นของ map reserved-room-pool ตอน unfreeze · ตอนนั้น ticket 04 ของแมปนั้นต้องเขียนใหม่บน period scopes)
- Migration gotcha: ผ่าน release เดียว — ถ้า rollback ต้อง rollback ทั้งก้อน (`down()` คืน column + ค่าจาก period active)
- Tests: `tests/Feature/RoomStatePeriodTest.php` (25 ใหม่ — สิทธิ์/validation/merge/effects/audit/availability/flag/JSON/gates) · แก้ 4 ชุดเดิมที่อ้างสถานะที่ถอด (RoomStateTest, RoomKingAvailabilityTest, BookingAutoAssignRoomsTest, RoomTest)

## 🏨 include_reserved — flag ใช้ห้องสำรอง (reserved period) ครบ 5 surfaces + align capacity denominator (2026-09-24, wayfinder/reserved-room-pool — ✅ map ปิด)

> Map ปิดครบ 7 tickets (grill 90 + build 01–05 + docs 06) — งานถูก **re-base บน period model** ของ map `room-state-periods` (build ก้อนเดียวกัน) · spec: `wayfinder/reserved-room-pool/spec.md` · docs: `docs/api_guide.md` หัวข้อกลาง "Flag include_reserved" + runbook ฝั่ง operations · suite **526 เขียว** (501 → 512 → 520 → 526)

- **Grilled decisions (HITL grill-me 2026-09-11, 7 ข้อ — คงผูกพันทั้งหมดหลัง re-base):** (1) ขอบเขต = **ดู + จองได้จริง** ไม่ใช่แค่ display · (2) param **request-scoped ไม่ persist** ลง booking — create ด้วย flag แต่ assign-rooms ภายหลังไม่ส่ง = fail-safe 422 (ระบบไม่ดึงห้องสำรองเอง) · (3) non-admin/anonymous ส่ง flag = **เมยายีเงียบ ๆ ไม่ 403** — payload byte-identical · ค่าไม่ใช่ boolean = ถือว่าไม่ได้ส่ง (จึง**ไม่ validate** ที่ endpoint — กัน 422 ละเมิดสัญญา silent) · (4) ใต้ flag `available_rooms` ถูก **แทนที่** ด้วย extended pool + ฟิลด์โปร่งใส `sellable_rooms`/`reserved_rooms` + `search_criteria.include_reserved: true` · ไม่ส่ง flag = byte-identical ทุก endpoint · (5) **align booking capacity denominator เป็น sellable pool ไปพร้อมกัน** (bug fix — ด้านล่าง) · (6) ไม่มี auto-flip สถานะ (ต่อมา obsolete — period model ไม่ flip อยู่แล้ว) · (7) walk-in รวมใน scope
- **Gate เดียว:** `App\Support\IncludeReservedGate::enabled($request)` = `role admin` + `$request->boolean('include_reserved')` — **single source of truth ทุก surface ห้ามเขียน admin-check เอง** (availability routes เป็น public ไม่มี role middleware ให้ยืม — ตรวจใน controller)
- **5 surfaces:** ① summary `GET /availability` — `available_rooms` = sellable + reserved − booked ใต้ flag + king counters กฎเดียวกัน (ticket 01) · ② calendar 4 endpoints — `addPeriodsToOccupied()` รับ `bool $includeReserved` (flag → matrix นับเฉพาะ maintenance period, reserved ปล่อยวันเป็นว่าง) + `search_criteria` top-level (ticket 02) · ③ booking capacity 4 จุด `createBooking/addRooms/updateRoom/updateRooms` (ticket 03) · ④ assign-rooms → `RoomAllocator::allocate(brs, includeReserved)` → `loadRoomPool` + `BookingPriority::hasX09Free` กฎเดียวกัน (ticket 04) · ⑤ walk-in — reserved period ผ่านใต้ flag, maintenance reject เสมอ (landed กับ build room-state-periods)
- **🐛 Bug fix denominator (grill #5 — owner ยืนยันซ้ำ 2026-09-24 ผ่าน ticket 03):** เดิม booking capacity checks นับ**ห้องกายภาพทั้ง type** → user จองทะลุ pool ที่ assign ได้จริง — helper `BookingController::sellableCapacity($typeId, $checkIn, $checkOut, $request)` = `freeOfPeriod(KIND_MAINTENANCE)` เสมอ + `when(! gate, freeOfPeriod(KIND_RESERVED))` — denominator อยู่**ใน loop ต่อช่วงวันจริงของแต่ละ BR** (แต่ละแถวมี pool ของช่วงตัวเอง — batch update เลิก cache `$totalByType`) · นับ BR ผ่าน `holdingSlot()` (draft หมดเวลาไม่กิน slot) · ⚠️ non-goal "คงนับห้องกายภาพ" ของ map `room-state-periods` **ถูกยกเลิก** — spec ทั้งสอง map sync แล้ว
- **สิ่งที่ flag ไม่ทำ (ตั้งใจ):** ไม่แตะสถานะกายภาพห้อง/period row (assign เขียนแค่ `booking_rooms.room_id`) · ไม่เปลี่ยน pool membership ถาวร (จัดการผ่าน CRUD `/rooms/{roomId}/periods`) · ไม่แตะราคา/ส่วนลด · ห้ามทางลัดแก้สถานะห้องเพื่อหลอก pool
- **Tests (HTTP seam เดียว — allocator ผ่าน assign-rooms แบบ indirect):** `RoomAvailabilityIncludeReservedTest` 4 · `RoomCalendarIncludeReservedTest` 11 · `BookingCapacitySellablePoolTest` 8 · `AssignRoomsIncludeReservedTest` 6 (full-chain E2E: create ด้วย flag → draft→paid → assign ด้วย flag → ได้ห้อง reserved period, period row คงอยู่) — ทุกชุดครอบ silent-ignore byte-identical ของ non-admin/anonymous + maintenance absolute

## 💳 Booking Payment Types — เต็มจำนวน/มัดจำ/ค้างชำระ (2026-09-25, wayfinder/booking-payment-types — ticket 06)

> Design ล็อกในแมป (tickets 01–05 ปิดหมด 2026-09-25) — implement จบใน ticket 06 · suite **540 เขียว** (เดิม 526 + ใหม่ 14) · docs หัวข้อใหม่ "💳 Payment types" ใน `docs/api_guide.md`

- **Schema (migration `2026_09_25_100000`):** `bookings.payment_type` (`full|deposit|deferred` string, NOT NULL DEFAULT 'full') + `bookings.deposit_amount` (integer บาท, nullable — null = คิด 50% จาก config `booking.deposit_percent` ใหม่, ปัดขึ้น) + `booking_confirmations.amount` (integer บาท, nullable — สลิปเก่า null) · **ไม่มี column ยอดจ่ายแล้ว/ค้างบน bookings** — ชั้น B derive จาก ledger ล้วน (ไม่มีทาง drift)
- **`payments` = ledger เดียวของ "เงินที่เข้าจริง"** — 🔒 **เขียนได้ 4 จุดเท่านั้น:** ① `BookingConfirmationController::verify` (สลิปผ่าน — reference_number = confirmation UUID, received_by = admin) ② `FrontDeskController::recordPayment` (เงินสด) ③ `PaymentController::requestPayment` (mock QR) ④ `BookingConfirmationController::confirm` (**เฉพาะ instant-verify: admin ส่งสลิปบิล deferred พร้อมแจ้ง amount — เพิ่ม 2026-11-06** ดู bullet deferred ด้านล่าง) — ห้ามเพิ่มจุดเขียนโดยไม่จดที่นี่ · `is_paid` = `SUM(payments completed) ≥ total_amount` — "จ่ายครบ" เท่านั้น (มัดจำผ่าน ≠ is_paid)
- **สิทธิ์:** ตั้ง/แก้ `payment_type`/`deposit_amount` ได้ **admin/system เท่านั้น** — ช่องทาง 2 ทาง: `POST /bookings` (input มี field เงิน → non-admin 403; `deposit_amount` กับ type ≠ deposit → 422) และ **endpoint ใหม่ `PUT /bookings/{id}`** (`UpdateBookingPaymentRequest` — admin route + re-check ใน controller, **draft only** หลังสลิป frozen, รับ payment_type/deposit_amount (ส่ง null = revert 50%)/discount_code (reuse DiscountService reconcile)/payment_deadline — total_amount ไม่รับจาก input)
- **deposit:** verify สลิปมัดจำ → `paid → confirmed` เหมือนเดิมแต่ `is_paid=false` → เก็บส่วนเหลือผ่าน recordPayment (เรียกซ้ำได้ 1 ครั้ง = 1 row, **overpay ยอมรับ** — outstanding clamp 0, amount min:1 เลิก min:0) → ครบ is_paid=true · สถานะคง confirmed ไม่มี transition ใหม่ · check-in ไม่มี hard guard เรื่องเงิน (org เบิกหลังเข้าพักได้) — check-out มี guard ชำระครบ **ยกเว้นบิล deferred** (2026-11-06 — ดู bullet deferred ด้านล่าง)
- **deferred — มติเดิม 25/09/26 "บล็อกสลิป" ถูกย้อนแล้ว (⚠️ มติ owner ใหม่ 2026-11-06):** FE AdminConfirm แนบสลิปทุกครั้งที่ add/update บิล → **บิล deferred รับสลิปผ่าน `POST /bookings/{id}/confirm` ได้ทุกสถานะหลัก** (draft/verify_error/paid/confirmed — เก็บยอดค้างเป็นงวดด้วยสลิปได้) โดย
  - **admin ส่ง = instant-verify:** confirmation สร้างตรง `verified` (reviewed_by = admin ผู้ส่ง) + เขียน ledger จุดที่ ④ เมื่อแจ้ง amount (deferred ไม่แจ้ง amount ≠ จ่ายครบ — **ไม่มี** fallback ยอดคงค้างแบบ full ใน verify) + บิลเดิน state machine: `draft→confirmed` (walk-in เดิม) · `verify_error→pending→paid→confirmed` · `paid→confirmed` · `confirmed` คงสถานะ
  - **เจ้าของส่ง (โหมด A มี user_id) = flow เดิม:** confirmation `pending` + draft/verify_error→pending รอ admin verify ตามสายเดิม · โหมด B (user_id null) เหลือ admin เท่านั้น (ownership check เดิม)
  - **deadline guard ข้าม deferred** — บิล deferred ไม่มีวันหมดอายุ (CleanupExpiredDrafts ยกเว้นอยู่แล้ว) ไม่งั้นเกิน 15 นาทีส่งสลิปไม่ได้ · existing-pending guard (สลิปค้างสูงสุด 1) ใช้กับ deferred เหมือนเดิม
  - บิล **full/deposit คงเดิมทุกอย่าง** — รับเฉพาะ draft/verify_error, paid/confirmed ยัง 422 (เก็บท้ายบิลผ่าน recordPayment เท่านั้น) · approve แบบไม่แนบสลิปผ่าน `PUT /bookings/{id}/status` (เดิม `/bookings/update/{id}`) ยังทำงานเหมือนเดิม · **ยกเว้น CleanupExpiredDrafts + ยึด slot ต่อ** แม้เลย 15 นาที (เงื่อนไขเพิ่มใน `BookingRoom::scopeHoldingSlot()` — draft deferred ยังกิน slot) · complete ได้ทั้งที่ยอดค้าง · Tests: BookingPaymentTypeTest 8 เคสใหม่ (instant-verify ±amount / owner pending→verify / installment บิล confirmed / เลย deadline / regression full 422 / โหมด B 403 / pending ซ้อน 422) — suite 25 เขียว
  - **💳 Check-out bypass (2026-11-06):** `FrontDeskController::checkOut` ข้าม guard ชำระครบเมื่อ `payment_type='deferred'` — checkout ได้แม้ยอดค้าง (ทั้งค่าห้อง + additional charges) · ห้อง → `checkout_makeup` + บิล → `complete` ตามปกติ · `is_paid` คง `false` จนกว่าจะชำระครบจริง เก็บต่อผ่าน `recordPayment` (บิล `complete` จ่ายครบ → set `is_paid=true` ไม่มี transition — flow เดิม) · บิล `full`/`deposit` คงโดน guard เดิมทุกอย่าง (400 ค้างชำระ) · Tests: FrontDeskTest +2 (unpaid balance มี charge ค้าง / partially paid)
- **Response envelope 4 field ทุก response ของ booking ทุก role** — implement เป็น accessors/appends บน `Booking`: `paid_amount`/`outstanding_amount` (appends), `deposit_amount` (**accessor ทับ column — effective: type≠deposit → null, null column → ceil(total×50%)**), `expected_amount` (สูตรรวม: `paid===0 && deposit ? deposit_amount : outstanding`) · `BookingConfirmation` มี appends `expected_amount` (dashboard เทียบ claimed=amount vs expected ทันที)
- **⚠️ Breaking change:** `POST /bookings/{id}/confirm` **บังคับ `amount` (integer ≥ 1)** ตั้งแต่ deploy นี้ — frontend ku-home ต้องอัปเดต · สลิปเก่า (row amount=null) verify แล้วคง flow เดิม (is_paid=true, ไม่เขียน ledger — 0 บาทไม่ใช่เหตุการณ์เงิน)
- **🛡️ Guards กัน ledger หาย:** `CleanupExpiredDrafts` ข้าม draft `payment_type=deferred` **และ** draft ที่ `whereDoesntHave('payments')` ไม่ผ่าน · `BookingController::destroyBooking` ใส่ guard เดียวกันเพิ่ม (422) — ขยายเหตุผลข้อ 10 ของ contract มาคลุม user-initiated delete ด้วย (ตัดสินใจเองใน implement — ถ้า owner ไม่โอเคถอดได้)
- **Backfill:** booking เดิม `paid|confirmed` → payments row ย้อนหลัง 1 row = total_amount, reference `legacy-backfill:{id}` — อยู่ใน **`App\Support\LegacyPaymentBackfill`** (named class เพราะ migration เป็น anonymous — test เรียกซ้ำจำลองได้, idempotent ด้วย whereNotExists) · Migration gotcha: เพิ่ม column + backfill ใน release เดียว — ไม่ต้อง migrate:fresh (ไม่มี seeder เปลี่ยนรูป)
- **State machine/transition ไม่เปลี่ยนแม้บรรทัดเดียว** (regression contract ข้อ 2) — hook is_paid/ledger อยู่ที่ controller verify/recordPayment ไม่ใช่ใน transitionStatus
- Tests: `tests/Feature/BookingPaymentTypeTest.php` (14 — full regression+ledger / deposit effective+partial / deposit custom / 422 cross-field / 403 non-admin / deferred block+approve / PUT /bookings/{id} 4 เคส / reject-resubmit ledger / backfill+idempotent / cleanup skip 2 เคส / holdingSlot deferred / expected_amount switch) · แก้ BookingConfirmationTest + ImageTest (ใส่ amount)
- **🔍 Filter `payment_type` บน `GET /bookings` (2026-10-26):** ค่าเดียว/comma-separated (`deposit` / `deposit,deferred`) · ใช้ได้ทุก role (non-admin scope ตัวเองอยู่แล้ว) · ค่านอก `full|deposit|deferred` → 422 · combine กับ `status`/`organization_id` แบบ AND · ทำตามแพทเทิร์น status filter (commit `8c6d2b1`) — read-only ไม่แตะ flow · 📌 **มติ owner 2026-10-26: flow การเลือก payment_type คงเดิม** — user self-book = `full` เสมอ (ส่ง field เงิน → 403), admin ตั้งได้เฉพาะ `POST /bookings`/`PUT /bookings/{id}` (draft), **ไม่เปิดให้เลือก type ตอนส่งสลิปหรือตอน verify** — ห้ามเสนอเรื่องนี้ซ้ำ · Tests: BookingTest +4 เคส filter

## 💵 ปัดเศษขึ้นหลักสิบ + normalize คืนเต็ม (2026-09-25, wayfinder/booking-payment-types — ticket 07/09)

> REQ-015/016 — owner decision (ticket 07, 2026-09-25): "ยอดเงินลูกค้าไม่มีทศนิยม มีเศษให้ปัดขึ้นหลักสิบ" — กติกาเดียวทั้งระบบ ไม่แยก stay_type · implement = ticket 09 · suite **544 เขียว** (เดิม 540 + ใหม่ 4)

- **Helper เดียว:** `App\Support\RoundToTen::round()` = `(int) ceil($baht / 10) * 10` — ใช้ 2 จุดเท่านั้น:
  - `DiscountService::reprice()` — ปัดที่ `booking_rooms.amount` **หลัง** `(เรท×คืน) − ส่วนลด + addon` (ลดก่อน ปัดท้ายครั้งเดียว) · `room_amount`/`discount_amount` เก็บค่าดิบ · `total_amount = Σ amount ที่ปัดแล้ว` (invariant Σ คงอยู่ — ห้ามปัดที่ total แยก)
  - `Booking::getDepositAmountAttribute()` — มัดจำ default (`ceil(total×deposit_percent/100)`) ปัดสิบต่อ (เป็นยอดลูกต้องจ่าย) · `deposit_amount` ที่ admin ตั้งเอง + ชั้น A `booking_confirmations.amount` **ไม่ force ปัด** (ชั้น A ยัง soft admin ตัดสินตาม ticket 04)
- **ส่วนลด `percent` ใช้ `intdiv` ตัดทิ้งเหมือนเดิม** (`DiscountService.php:135` เดิม) — ปัดท้ายครอบเศษที่เหลือทั้งหมด ไม่ต้องแตะ
- **🕒 Normalize คืนเต็มเสมอ:** ทุกจุดคำนวณคืน `startOfDay()` ทั้ง check_in/check_out ก่อน `diffInDays()` — 5 จุด: `DiscountService::reprice()` + `BookingController` (createBooking, addRooms, updateRoom, updateRooms batch — เดิม :341/:676/:938/:1248) — Carbon 3 คืน **float** เมื่อ input เป็น datetime (เช่น 1.875 คืน) → คูณเรทแล้วเศษหลุด · จองครึ่งคืนไม่มีในโดเมนนี้ · `BookingRoom::nights()` มี startOfDay อยู่แล้ว
- **เศษเงินเกิดได้จริงแค่ 2 ทาง** (fact จาก Explore 2026-09-25): (1) diffInDays float (2) ส่วนลด percent intdiv — ที่เหลือ int×int หมด · เรทปัจจุบันหลักร้อยตัวงั้น → regression 0%
- Tests: `tests/Feature/BookingRoundingTest.php` (4 — เรท 1,255 ปัดสิบ / ส่วนลด percent 7% เศษ 1,168→1,170 / datetime 14:00→11:00 นับ 2 คืนเต็ม / deposit default 33% 416→420 + admin-set 416 ไม่ force) · docs: `docs/api_guide.md` หัวข้อ "💵 กติกาปัดเศษขึ้นหลักสิบ" ใต้ Payment types

## 💳 Surcharge — แก้ห้องหลังชำระเงินแล้ว (2026-09-25, wayfinder/booking-payment-types — ticket 10)

> graduate จาก ticket 08 (owner: "มีกรณีเปลี่ยน room type แล้วราคาเพิ่ม ที่ทำได้ ปรับราคาให้จ่ายเพิ่มด้วย") — booking `paid|confirmed` เปลี่ยน room type/แก้ห้องได้ ส่วนต่างไหลเข้า `outstanding_amount` เก็บต่อผ่าน `recordPayment` · suite **554 เขียว** (เดิม 544 + ใหม่ 10)

- **Endpoint = ขยายของเดิม** `PUT /bookings/{bookingId}/rooms/{bookingRoomId}` (`BookingController::updateRoom`) เป็น 2 โหมด ไม่สร้าง endpoint ใหม่:
  - `draft` — flow เดิม 100% (เจ้าของหรือ admin) regression 0%
  - `paid|confirmed` — **surcharge หลังจ่าย, admin เท่านั้น** (ตามธรรมเนียม payment fields — user เจ้าของ = `403`)
- **Guard ฝั่ง surcharge:** BR ต้อง `draft|confirmed` (checked_in/checked_out/no_show = `422`) · BR ที่มี `room_id` (auto-assign แล้ว) **เปลี่ยน room_type/วันที่ไม่ได้** `422` (guests/billing/addons แก้ต่อได้) · availability re-check + `holdingSlot()` ใช้โค้ดเดิมทั้งก้อน · lock + re-check รับทั้ง draft/paid/confirmed
- **Downgrade (ตัดสิน AFK — ไม่ re-litigate ticket 08):** ยอดรวมใหม่ **< `paid_amount` = `422` rollback** (ticket 08 ปิดทางคืนเงิน — ส่วนต่างลดจนเกินเงินที่จ่าย = ต้อง refund ซึ่งระบบไม่มี) · ลดได้เฉพาะยอดรวมใหม่ ≥ paid → outstanding ลดตาม (`surcharge_amount` ติดลบได้)
- **`deposit_amount` ไม่ย้อน** — คง column เดิม (เป็นข้อมูลงวดที่ตั้ง/จ่ายไปแล้ว) · effective (null = 50%) ไหลตาม total ใหม่เอง ไม่กระทบ ledger
- **`is_paid` reset:** `is_paid=true` เดิม + surcharge ทำ total > paid → update `false` (นิยาม ticket 04 `SUM(payments) ≥ total`) — recordPayment set คืนเมื่อเก็บส่วนต่างครบ
- **ส่วนลด:** surcharge เรียก `DiscountService::reprice()` ตรง — **ไม่** ผ่าน `reconcileDiscount()` (`applyToDraft` guard draft-only · used redemption ยังถูกนับใน reprice เพราะ holds query ไม่ filter status) · ปัดสิบ (ticket 09) ไหลตามอัตโนมัติ
- **Response เพิ่ม 6 field เสมอ (draft mode ด้วย):** `previous_total_amount` · `surcharge_amount` · envelope `payment_type/deposit_amount/paid_amount/outstanding_amount`
- **Regression ตั้งใจ 1 จุด:** `BookingTest::test_update_room_blocked_when_booking_not_draft` เดิมคาด 422 (user แก้ booking paid) — ใหม่เป็น **403** ตามสิทธิ์ admin-only ที่ชัดเจนขึ้น
- Tests: `tests/Feature/BookingSurchargeAfterPaymentTest.php` (10 — surcharge deposit/full + reset is_paid + downgrade บล็อก/ยอม + 403 + pending 422 + availability 422 + room_id 422 + checked_in 422 + draft regression) · docs: `docs/api_guide.md` หัวข้อ "💳 Surcharge — แก้ห้องหลังชำระเงิน (ticket 10)" + หัวข้อ endpoint PUT rooms

## 💳 Verify สลิปไม่แจ้งยอดของบิล full = จ่ายครบ (2026-10-22 — bug fix "บิล self-book ยังค้างชำระหลัง verify")

> owner รายงาน bug: user self-book (บิล `full`) ส่งสลิปโดยไม่แจ้ง `amount` (nullable ตั้งแต่ 08/10/26) → admin verify ผ่าน → booking `confirmed` แต่ **ไม่มี payments ledger row** → `paid_amount = 0` · `outstanding_amount = เต็ม` · `is_paid = false` ค้าง · owner ตัดสินใหม่ **ทับกติกา 08/10/26 เฉพาะจุด** (revise โดย owner เอง — ไม่ใช่ agent re-litigate)

- **กติกาใหม่ (ใน `BookingConfirmationController::verify`):** สลิปไม่แจ้งยอด + `payment_type = 'full'` → verify = admin ยืนยัน "จ่ายครบ" → เขียน ledger row = **ยอดคงค้าง ณ ตอน verify** (`outstanding_amount` = total + charges − จ่ายมาแล้ว — กันซ้ำเกินเมื่อมีเงินเข้าก่อนหน้า) + recompute `is_paid` ตามสูตร → full จ่ายครบ → `is_paid = true` · `outstanding = 0` อยู่แล้วไม่เขียน ledger (0 บาทไม่ใช่เหตุการณ์เงิน)
- **`deposit` คง soft เดิม 08/10/26 ทุกอย่าง** — สลิปไม่แจ้งยอด → ไม่เขียน ledger + ไม่แตะ `is_paid` (ไม่เดายอดงวด — admin ตัดสินจากภาพสลิป + เก็บส่วนที่เหลือผ่าน `recordPayment`)
- **ไม่แตะ `confirmation.amount`** — column นั้นคือ "ยอดที่ user แจ้ง" (claimed) คง null; ยอดจริงที่บันทึกอยู่ใน payments row (`reference_number` = confirmation UUID เดิม — ยังเขียน payments ที่ 3 จุดเดิมเท่านั้น)
- **ที่มาของ bug (จดไว้กันงง):** `payment_type` ตั้งที่ `POST /bookings` (คุม role — non-admin ได้ `full` เสมอ, ส่ง payment fields = 403) และ admin แก้ผ่าน `PUT /bookings/{id}` — endpoint confirm/verify **อ่านอย่างเดียวไม่ตั้ง** · ช่องโหว่เดิมคือ verify เขียน ledger เฉพาะเมื่อ `confirmation->amount !== null` จึงเกิด "confirmed แต่ค้างชำระเต็ม" เมื่อ frontend ไม่ส่ง amount
- Tests: `BookingPaymentTypeTest` (รื้อ `test_slip_without_amount_verifies_without_ledger_or_is_paid` → `test_full_slip_without_amount_verifies_as_paid_in_full` + เพิ่ม `test_full_slip_without_amount_records_total_plus_charges` (total 1500 + charge 200 → ledger 1700) + `test_deposit_slip_without_amount_still_skips_ledger` (regression deposit)) · `BookingConfirmationTest::test_admin_can_verify_confirmation` (สลิป legacy ไม่มียอดบนบิล full → ตอนนี้ ledger 4500 + is_paid true) · suite **764 เขียว**
- docs: `docs/api_guide.md` (หัวข้อ verify + ชั้น A) · docblock `ConfirmBookingRequest` + `BookingConfirmationController::verify`

## 🏛️ Organizations + Admin จองแทน user — 2 โหมดบน POST /bookings (2026-09-25, wayfinder/organization-bookings — ticket 05)

> implement ตาม resolution ticket 01 (ตาราง organizations) + ticket 02 (admin booking 2 โหมด) · ticket 03/06 (org fields `organization_id` + snapshot บน bookings) **ยังไม่รวมในชุดนี้** — รอ ticket 03 ปิดก่อน

- **ตาราง `organizations`:** `id` UUID · `erp` string **unique nullable** (logical FK ชี้ระบบ ERP ภายนอก — ไม่มี DB FK constraint เพราะไม่มีตาราง erp ในเครื่อง) · `name` string · `is_active` boolean default `true` (**PgBoolean** ตามกฎ) · timestamps · **ไม่มี SoftDeletes ไม่มี hard DELETE** — เลิกใช้ = toggle (precedent discounts)
- **CRUD ใต้ `role:admin` + re-check in-controller (defense-in-depth):** `GET /organizations` (index + `search` ค้น name/erp) · `GET /organizations/{id}` · `POST /organizations` · `PUT /organizations/{id}` · `PATCH /organizations/{id}/toggle` — duplicate `erp` ตรวจ closure (trim แล้วเทียบ, ไม่ force case — รหัสภายนอกอาจ case-sensitive)
- **Admin booking 2 โหมดบน `POST /bookings` เดิม** (endpoint เดิม — ตัดสินจาก `sanctum` role ของคนล็อกอิน, **ห้ามตัดสินจาก `source`** ตามธรรมเนียม BookingRule):
  - **โหมด A — จองแทน + link user:** ส่ง field `user` = **UUID** → `bookings.user_id` = target (ไม่ใช่ admin ผู้สร้าง) · ส่ง `user` ได้เฉพาะ admin (non-admin = `403`) · UUID ไม่เจอ = `422` · **draft-dedup นับที่ target user** (admin มี draft ของตัวเองไม่ขวาง) · **room cap ใช้ role ของ target** (StoreBookingRequest คำนวณ `roomCapRule` จาก target) · **ราคา daily_ku ใช้ role ของ target** — แก้ `BookingController::createBooking` จาก `$request->user('sanctum')` เป็น `$booking->user` (addRooms/updateRoom ใช้ `$booking->user` อยู่แล้วจึงถูกต้องโดยอัตโนมัติ) · advance-notice ยังใช้ sanctum admin (admin exempt = จองวันนี้ได้)
  - **โหมด B — เฮดเปล่า:** admin ไม่ส่ง `user` → `user_id = null` · **ไม่มี draft-dedup** (org/group จองซ้อนหลายบิลได้) · ราคา `daily` เสมอ (ไม่มี role ให้ดู — `getEffectiveDailyRate(?, null)`) · ไม่โดน room cap · ownership เหลือแต่ admin (โค้ด "เจ้าของหรือ admin" รองรับ null อยู่แล้ว)
  - **ไม่เพิ่ม `created_by`** (ticket 02 ตัดสินแล้ว) · `source='admin'` เป็น marker ที่ client ส่งมา — ไม่ force ในโค้ด (validation in:online,admin,line เดิม)
  - **flow เดิม regression 0%:** non-admin = `user_id` ตัวเอง + dedup ตัวเอง + cap ตัวเอง เหมือนเดิมทุกอย่าง
- **การเก็บ payment_deadline ของเฮดเปล่า** ยังใช้กลไกเดิม 15 นาที + admin ต่อได้ผ่าน `PUT /bookings/{id}` (payment_deadline) — flow จ่ายของ userless booking = ticket 04 (ยัง open)
- Tests: `tests/Feature/OrganizationTest.php` (CRUD + toggle + 403 + dup erp + ไม่มี DELETE) · `tests/Feature/AdminBookingForUserTest.php` (โหมด A/B + dedup ที่ target + cap ตาม role target + daily_ku ตาม target + 403 ของ non-admin + 422 UUID มั่ว + เฮดเปล่าจองซ้อนได้)

## 🏛️ Org booking fields — `organize` + snapshot บน bookings (2026-09-25, wayfinder/organization-bookings — ticket 06)

> implement ตาม resolution ticket 03 (org booking shape) + ticket 04 (userless payment/front-desk — บางส่วนตัดสินไปกับแมป `booking-payment-types` แล้ว) — ต่อจากหัวข้อ "🏛️ Organizations + Admin จองแทน user" ด้านบน

- **Migration `2026_09_25_120000_add_org_booking_fields_to_bookings_table`:** บน `bookings` — `organization_id` uuid **nullable + FK restrict** (organizations ไม่มี DELETE by design — ticket 01) + snapshot 3 columns `customer_name` / `customer_phone` / `customer_email` (nullable — บิลโหมดอื่นไม่มี)
- **โหมด org บน `POST /bookings` เดิม** (ตัดสินโหมดจาก sanctum role เท่านั้น — ธรรมเนียมเดิม):
  - ส่ง `organize` = **erp code string** → server lookup `organizations` (`where('erp', $organize)`) เก็บเป็น FK `organization_id` — **ไม่เก็บ erp string บน bookings** (replaceability contract ของ ticket 01: ถ้าเทตารางนี้ทิ้งไปใช้ organization-data API, snapshot 3 columns ยังอ่านความหมายถูกด้วยตัวเอง) · lookup ไม่เจอ **หรือ** `is_active = false` → `422`
  - `user` × `organize` **mutually exclusive** → `422` เสมอ (ไม่มีลำดับชนะ)
  - ส่ง `organize` → **บังคับ `customer_name`** (phone/email nullable) → `422` ถ้าไม่มี
  - `organize` ต้องใช้ `source='admin'` → `422` ถ้า source อื่น (ขยายกฎ marker ของ ticket 02)
  - `organize`/`customer_name`/`customer_phone`/`customer_email` = field โหมด admin — non-admin ส่งอะไรสักอย่าง → `403`
  - `customer_name` โดยไม่มี `organize` = โหมด B เฮดเปล่าระบุผู้ติดต่อ (ticket 02) — เก็บ snapshot ได้เหมือนกัน (ไม่มี FK)
- **กฎผลพวง `user_id = null`** (สืบทอดโหมด B — ถูก implement ไว้แล้วใน ticket 05, ยืนยันอีกชั้น): ไม่มี draft-dedup · ราคา `daily` เสมอ (`getEffectiveDailyRate(?, $booking->user)` กับ null) · ไม่โดน room cap · ownership เหลือแต่ admin
- **ชื่อ default ใช้ `customer_name` (ticket 03 ข้อ 5):** `Booking::getPrimaryGuestNameAttribute` ยืด fallback chain เป็น `user?->name` → `customer_name` → `'Customer'` — ครอบทั้ง booking-level และ booking_rooms ที่ไม่ส่ง guests (BR-level accessor คืน 'Customer' แล้ว Booking-level resolve ต่อ)
- **ส่วน flow หลังจองของ userless booking (ticket 04) ไม่ต้องเขียนโค้ดใหม่:** org booking = `deferred` เสมอ (สลิป block · อนุมัติ `draft → confirmed` · เก็บเงิน `recordPayment` — design ของแมป `booking-payment-types`) · admin ส่งสลิปแทนบิลไร้ user (non-deferred) ได้ผ่าน ownership guard เดิม · เฮดเปล่าโดน cleanup 15 นาทีตามเดิม — ขยายผ่าน `payment_deadline` บน `PUT /bookings/{id}` · front desk ค้นผ่าน term search เดิม (filter ตามองค์กร = ticket 08 ที่เดียว) · `customer_phone`/`email` เก็บติดต่อล้วน ไม่ผูก flow
- **Response ของ `POST /bookings`** เพิ่ม 4 field: `organization_id` + `customer_name`/`customer_phone`/`customer_email` (null เมื่อไม่ใช่ org/โหมด B) — **🔄 superseded 18/11/26 owner-envelope: อ่านผ่าน `owner` object แทน (ดูหัวข้อ "🏛️ Owner envelope")**
- Tests: `tests/Feature/OrgBookingTest.php` (12 เคส — FK+snapshot · erp มั่ว 422 · inactive 422 · user×organize 422 · ไม่มี customer_name 422 · source ผิด 422 · non-admin 403 · ไม่มี dedup · ราคา daily · fallback ชื่อ · โหมด B snapshot · regression บิลปกติ) — **suite เต็ม 588 passed (2190 assertions)** · Pint ผ่าน

## 🏛️ ดู/รายงาน booking ตามองค์กร — filter ใน admin index (2026-09-25, wayfinder/organization-bookings — ticket 08)

> grilled กับ owner ครบ 3 คำถาม (AskUserQuestion) ทุกข้อตามคำแนะนำ — ปิด wayfinder map `organization-bookings` (ticket ครบทุกใบ)

- **Filter = ขยาย `GET /bookings` เดิม ไม่เพิ่ม endpoint:** query param `organization_id` (UUID ตรงตาม FK — ค่าที่ไม่ใช่ UUID → `422`) **เฉพาะ admin** (non-admin ถูก scope `user_id` ตัวเองอยู่แล้ว ไม่รับ param นี้) · และขยาย `term` เดิมให้ค้น snapshot `customer_name` ด้วย (`whereRaw LOWER ... LIKE` — LIKE บน pgsql case-sensitive, ครอบ org booking/เฮดเปล่าที่ไม่มี user ให้ `whereHas` จับ) · `search_criteria` เพิ่ม `organization_id`
- **ขอบเขต "รายงาน" = แค่ filter + response fields ไม่มี aggregation** — ยอดจอง/ยอดเงินต่อองค์กรเป็นของแมป `excel-reports` (เจ้าของเดียว ไม่ซ้อนทับ)
- **Response shape:** admin เห็น object `organization` (id, erp, name, is_active) eager-load คู่ `user` ทั้ง `GET /bookings` และ `GET /bookings/{id}` (showById) เมื่อ booking ผูกองค์กร — `organization_id` + snapshot 3 fields serialize ตาม fillable เดิม · non-admin ไม่กระทบ (org booking ไม่มีเจ้าของ user ดูได้เฉพาะ admin อยู่แล้ว) — **🔄 superseded 18/11/26 owner-envelope: flat 4 fields หายจาก serialization อ่านผ่าน `owner` (object `organization` eager-load ยังอยู่ — ดูหัวข้อ "🏛️ Owner envelope")**
- Tests: `OrgBookingTest` เพิ่ม 4 เคส (filter ตาม org + เห็น object organization · non-UUID 422 · term ค้น customer_name · showById เห็น organization) — suite รวม **602 passed** (2 failed เป็นของงาน implement ticket 07 ที่กำลังทำค้างใน working tree อีก session — ไม่เกี่ยวกับ ticket 08)

## 🏛️ Empty-head booking — attach user/organization ทีหลัง (2026-09-25, wayfinder/organization-bookings — ticket 07)

> grilled กับ owner ครบ 4 คำถาม (endpoint / timing / repricing / ถอด-เปลี่ยน) — implement รวมใน session เดียวกับ grilling · ข้อ "สลิปก่อน attach" ถูกตัดสินไปแล้วใน ticket 04 ข้อ 1

- **Endpoint = ขยาย `PUT /bookings/{id}` (`updateBookingPayment`) เดิม** — ไม่มี endpoint ใหม่ · เพิ่ม field `user` (UUID) / `organize` (erp) / `customer_name` / `customer_phone` / `customer_email` · validation ชุดเดียวกับ `POST /bookings` (ticket 03): user×organize mutually exclusive 422 · organize บังคับ customer_name 422 · erp lookup ไม่เจอ/inactive 422
- **⚠️ Guard ของ endpoint เปลี่ยนจาก "draft-only ทั้ง endpoint" เป็นแยกตาม field-group** (`assertUpdatePaymentGroupGuards` — ตรวจทั้งก่อน lock และหลัง lock):
  - 💳 payment fields (`payment_type`/`deposit_amount`/`discount_code`/`payment_deadline`) = **draft-only เดิม**
  - 🏛️ customer identity fields = **ได้ตั้งแต่ draft จนถึง checked_in** — ⛔ `complete`/`no_show` (422) — รองรับ front desk ที่เจอลูกค้าถึงเคาน์เตอร์แล้วค่อยรู้ว่าเป็นขององค์กรไหน
- **attach/switch/detach กติกาเดียวบน endpoint เดียว:**
  - ส่ง `user` หรือ `organize` ใหม่ = **แทนที่ identity เดิมทั้งชุด** (เคลียร์ org/user/snapshot เดิมก่อน แล้วเขียนด้วย field ที่ส่งมา — ไม่ส่ง phone/email = null)
  - ส่ง `user: null` / `organize: null` ชัด ๆ = **ถอดกลับเฮดเปล่า** (เคลียร์ `user_id`/`organization_id`/`customer_*` ครบ)
  - ส่ง `customer_*` โดยไม่ส่ง `user`/`organize` = แก้ snapshot ผู้ติดต่อเฉพาะ field ที่ส่ง (ไม่แตะ FK)
  - ไม่ re-run draft-dedup ตอน attach user (ผู้ตัดสินคือ admin — ต่างจาก POST โหมด A) · ไม่ผูก `source='admin'` ของ booking ตอน attach (ผู้เรียกคือ admin อยู่แล้ว)
- **Reprice เฉพาะตอน draft** — attach/ถอด `user` บน draft → `DiscountService::reprice()` ทันที (chokepoint อ่าน `$booking->user` — ku_member ได้ `daily_ku` อัตโนมัติ, ถอดกลับเป็น `daily` สมมาตร) · attach หลัง draft ขึ้นไป = เขียน identity เท่านั้น **ราคาคงเดิม** (ไม่ยุ่งยอดที่สลิป/การชำระ lock ไว้)
- **Response ของ `PUT /bookings/{id}`** เพิ่ม 5 field: `user_id` / `organization_id` / `customer_name` / `customer_phone` / `customer_email` — **🔄 superseded 18/11/26 owner-envelope: echo flat ตัดออก อ่านผ่าน `owner` (ดูหัวข้อ "🏛️ Owner envelope")**

## 🏛️ Owner envelope — identity บิลรวมเป็น object เดียว (2026-11-18)

> Breaking wire-format change ตามสั่ง owner ตรง ๆ ("encap field organization_id/customer_* + organization name → owner object") · supersede contract แบบ flat ของ organization-bookings ticket 03 (L2258 เดิม) / ticket 08 (L2267 เดิม) / ticket 07 (L2284 เดิม) — **มติ: object เดี่ยวมี `type` discriminator · unified ครอบ user + organization + เฮดเปล่า · breaking replace (ไม่เก็บ flat คู่กัน)**

- **`Booking::getOwnerAttribute()` (derived — `$appends` เพิ่ม `owner`) — key set เดียวกันทุก type, บิลมีเจ้าของได้คนเดียวเสมอ (user_id XOR organization_id):**
  - `type: "organization"` = โหมด C — `{ id: organization_id, name: org name (live), erp (live), customer_* snapshot }`
  - `type: "user"` = self / โหมด A / walk-in (user_id = staff) — `{ id: user_id, name: user.name (live), erp: null, customer_* snapshot }`
  - `type: "contact"` = โหมด B เฮดเปล่าระบุผู้ติดต่อ — `{ id: null, name: null, erp: null, customer_* }`
  - `owner = null` = draft ลอยไม่ระบุใคร / หลัง detach_identity
- **`Booking::$hidden = ['organization_id', 'customer_name', 'customer_phone', 'customer_email']`** — ซ่อน flat เฉพาะ serialization ทุก endpoint (PHP/reports อ่าน column ตรง ๆ ได้ปกติ — ErpTransfer/Deposit/CheckIn/CheckOut/Breakfast/DailyFinancial/ExtraBed ไม่กระทบ) · `user_id` **ไม่ซ่อน** (FK column ยัง serialize บน booking object เดิม — ตัดเฉพาะ echo ใน envelope) · pattern เดียวกับ `BookingRoom::$hidden = ['roomType','room']`
- **Envelope ที่แก้มือ 2 จุด:** `BookingController::createBooking` ตัด echo `user_id`+org 4 field → `'owner' => $booking->fresh(['user','organization'])->owner` · `BookingManagementController::updateBookingPayment` ตัด echo 5 field → `'owner' => $fresh->owner` (fresh เพิ่ม eager `user`/`organization`) · `getBookings` เลิกทำ `with('user')` admin-only — **eager-load `user` ทุก role** (กัน N+1 จาก accessor ฝั่ง non-admin) · `with('organization')` คง admin-only · `showById`/discount/assign ไม่แก้โค้ด (ไหลผ่าน model)
- **ห้ามแตะ:** input side คงเดิมทั้งหมด (`organize`/`customer_*`/`detach_identity` บน POST/PUT — detach guard 18/11/26 ไม่เปลี่ยน) · `search_criteria.organization_id` echo คงเดิม (query echo ไม่ใช่ identity) · object `organization` eager-load admin-only คงเดิม
- **Tests:** ย้าย assertions เป็น owner paths — `OrgBookingTest` (owner.type/id/name/erp/customer_* ทั้ง create/list/show · บิลปกติ = type "user" · เฮดเปล่า = type "contact") · `BookingAttachCustomerTest` (attach/switch/detach อ่าน owner — detach → `owner = null`) · `AdminBookingForUserTest` (โหมด A owner.type=user · โหมด B ลอย owner null) · `BookingTest` assertJsonStructure `user_id` → `owner` — **suite เต็ม 992 passed (4284 assertions)**
- **Docs:** `docs/api_guide.md` (owner shape table + sample 5 จุด + แก้ detach rule ให้ตรง guard 18/11/26) · `docs/api_patches/2026-11-18-booking-owner-envelope.md` (patch note FE)
- Tests: `tests/Feature/BookingAttachCustomerTest.php` (12 เคส — attach user/org บนเฮดเปล่า · switch org→org→user แทนที่ทั้งชุด · detach null · contact-only patch · mutually exclusive · organize ไม่มี name · erp มั่ว/inactive · non-admin 403 · attach หลัง draft ได้แต่ payment fields 422 · complete/no_show 422 · reprice daily_ku↔daily สมมาตร)

## 🍳 Breakfast reshape — toggle + เรทรายหัว rate × nights × guests (2026-11-19)

> Breaking wire-format change ตามสั่ง owner ตรง ๆ ("make it toggle and make it rate x night x customer number in booking room" + "design if it can have 2 rate or more") — **มติ owner 19/11/26: เรทรองรับ 2 ตัวขึ้นไป (เลือก 1 code ต่อห้อง) · guests ว่างนับ 1 คน (กัน undercharge)**

- **สูตรใหม่ (chokepoint เดียว `DiscountService::reprice()`):** `breakfast_total = rate(breakfast_code) × nights × max(1, count(guests))` — toggle ราคาห้องละชุดเดียว ทุกคนในห้องกิน · แทนสูตรเดิม `(set_100 × 100 + set_200 × 200) × nights`
- **Storage:** addons เพิ่ม `breakfast_enabled` (bool, cast **PgBoolean** — ตามข้อบังคับ PgSQL) + `breakfast_code` (string nullable, null เมื่อปิด) · **drop `breakfast_set_100`/`breakfast_set_200`** · migration `2026_11_19_112051_reshape_breakfast_to_toggle_with_guest_pricing` data-map: set_200>0 → enabled+code 200 · set_100>0 → enabled+code 100 (เขียน bool ผ่าน `DB::raw('TRUE'/'FALSE')` — PgBoolean gotcha) · `breakfast_price` snapshot คงเดิม
- **เรท = global_rates แถว `rate_type='addon'` + `code like 'breakfast%'` + active** (`GlobalRate::breakfastRates()` — ⚠️ ห้าม orderBy ให้พฤติกรรม duplicate-code "row หลังชนะ" ตรงกับ `getPrices` เดิม เพราะ migration ปลูก row ก่อน seed/test) · เดิมมี `breakfast_100` 100฿ / `breakfast_200` 200฿ active อยู่แล้ว — **ไม่แตะ global_rates migration/seeder** · อนาคตเพิ่มเรท = insert row code ขึ้นต้น breakfast ใช้ทันที
- **`AddonPricing`:** `resolveBreakfastSets()` → **`resolveBreakfast(?array, ?Addon, array $availableRates)`** คืน `{enabled, code}` — precedence canonical `breakfast_enabled`/`breakfast_code` → legacy `breakfast_sets` (ชุดไหน > 0 = enabled ตามชุด, ทั้งคู่ > 0 เลือก set_200) → legacy `breakfast` int (> 0 = enabled + code breakfast_200 เรทเดิม) → คงค่าเดิม · **422:** code ไม่อยู่ใน active / เปิด toggle แต่ระบบไม่มีเรท · default code = ถูกสุด (`min()`) · `breakfastTotal(bool, int, int, int)` + **`guestCount(?BookingRoom)`** (max(1) — single source) · ไม่ส่ง breakfast key = คงค่าเดิม (semantics เดิม)
- **Write paths ทั้ง 4 + clone:** BookingController create/updateRoom/batch/addRooms — resolve + dirty-check เทียบตาม type (bool / string nullable / int) · RoomMoveController splitUpgrade copy enabled+code ทั้งคู่ (changeRoom/changeDates ไม่แตะ — reprice จัดการ) · downgrade guard ยัง block การปิด toggle บนบิลจ่ายเต็ม (ยอดลด = amount decrease)
- **Validation ×4 request:** เพิ่ม `breakfast_enabled => nullable|boolean` + `breakfast_code => nullable|string|max:50` · คง legacy rules (`breakfast_sets` array + `breakfast` int) ช่วง transition · **ลบ dead code** `StoreAddonRequest`/`UpdateAddonRequest` (ไม่มี route/controller อ้างถึง — verified)
- **Report อาหารเช้า:** `BreakfastReportData` + template — row ต่อ (ห้อง × วันกิน D ∈ (check_in, check_out]) คงเดิม, query `where('breakfast_enabled', true)`, **qty = guestCount ของห้อง** · คอลัมน์ `qty_set_100/200` → `breakfast_code` + `qty` · filter `breakfast_type` รับ `ทั้งหมด` หรือ code (dynamic จาก `breakfastRates()`) · summary key `qty`
- **Tests:** แก้ 7 ไฟล์ (AddonPerNightPricingTest เขียนชุด toggle ใหม่ 12 เคส + legacy mapping · BookingCheckedInAddonTest · BookingTest · BookingKuMemberPricingTest · DiscountTest · FrontDeskSplitUpgradeTest · ReportExportTest · RoomDatesChangeTest) — **suite เต็ม 997 passed (4,308 assertions)** · บทเรียน: GlobalRateSeeder/migration ปลูกเรทชน test rows — การ lookup ต้องคง insertion-order semantics
- **Docs:** `docs/api_guide.md` (wire format §4 + pricing formula + validation tables ×3 + addon DB schema + GlobalRate seeded codes + request/response samples 11 จุด) · `docs/report_guide.md` §3.6 · `docs/database-er.md` ADDONS entity · patch note FE `docs/api_patches/2026-11-19-breakfast-toggle-guest-pricing.md`

## 🏛️ Room cap amendment — ตัดสินจาก role ผู้ล็อกอิน ไม่ใช่ target user (2026-10-20, owner decision)

> **Re-litigation ที่ owner สั่งเอง** ของมติ organization-bookings ticket 02 ข้อ 3 — เดิม (25/09/26) โหมด A admin จองแทน user นับ room cap จาก role ของ **target user** (ส่ง >4 ห้อง → 422 ตามสิทธิ์ user ปลายทาง)

- **ที่มา:** ตรวจ prod (commit `9cd2050`) ด้วย `test_scripts/test_admin_booking_remote.php` — admin ส่ง 5 ห้องโหมด A โดน 422 `"สามารถจองได้สูงสุด 4 ห้องต่อการจอง"` ขณะที่โหมด B 5 ห้องผ่าน → owner ตัดสินให้ cap ใช้ role ผู้ล็อกอินทุกโหมด (front desk ทำงานแทนลูกค้า ไม่ควรโดนเพดานของลูกค้า)
- **แก้จุดเดียว:** `StoreBookingRequest::rules()` — ลบ `$capUser` (resolve target user) เหลือ `BookingRule::roomCapRule($this->user('sanctum'))` ตรง ๆ · guard ตอน `POST /bookings/{id}/rooms` (`BookingController`) เดิมใช้ `BookingRule::isAdmin($user)` = auth อยู่แล้ว ไม่แตะ
- **คงเดิม:** โหมด A อื่น ๆ — draft-dedup นับที่ target · ราคา daily_ku ใช้ role target · ownership = target · non-admin ทุกกรณียังโดน cap 4 (config `booking.max_rooms_per_booking`)
- **Docs:** `docs/api_guide.md` — เติม amendment ใต้หัว Room Cap Rule (16/09/26) + แก้ bullet โหมด A/กติกา 3 โหมด
- **Wayfinder record:** amendment จดท้าย `wayfinder/organization-bookings/tickets/02-*.md` (map ปิดแล้ว — ไฟล์เฉพาะเครื่อง dev นี้)
- Tests: `AdminBookingForUserTest::test_mode_a_admin_is_not_room_capped` (flip จากเดิม 422 → 201 + assert 5 ห้อง + user_id = target) · suite เต็ม 737 ผ่าน

## 📊 ระบบรายงาน Excel 15 ฉบับ & Additional Charges (05/10/26, wayfinder/excel-reports)

> ระบบรายงาน Excel 15 ฉบับ (`phpoffice/phpspreadsheet` 5.x) แบบ Hybrid Renderer + Ledger ค่าปรับ/ค่ายืมอุปกรณ์ `additional_charges` + Reshape Addons รายคืน/แยกชุด (wayfinder map `excel-reports` — tickets 01–11, IMPL-01–08)

- **สถาปัตยกรรม Hybrid Renderer (Engine / Data แบ่งหน้าที่กันชัดเจน):**
  - **Engine กลาง (`ExcelReportRenderer`):** อ่าน template JSON จาก `resources/report-templates/` เพื่อวางโครงสร้างหน้ามาตรฐาน, styling ขาวดำแบบ Minimal flat (ไม่ merge cells, ไม่ fill สี, header & summary แถวหนา bold, autoFilter), กำหนด PageSetup A4 Landscape, freezePane A4, repeat print title แถวที่ 3, format ค่าตามชนิดคอลัมน์ (`#,##0` สำหรับ `money_baht`/`integer`, วันที่ พ.ศ. ผ่าน `ThaiDate`), และให้บริการ `streamResponse()` สร้างไฟล์ในหน่วยความจำแล้ว stream ออกทันที (0 ไฟล์ค้าง disk) — **⚠️ ข้อห้ามเด็ดขาด: Engine ห้ามมี business query ใดๆ ทั้งสิ้น**
  - **Data Class 15 ฉบับ (`App\Services\ReportExcel\Data\*`):** Implement `ReportData` interface ทำหน้าที่ query ข้อมูลและ normalize เป็นแถว keyed ตามคอลัมน์ — **⚠️ ข้อห้ามเด็ดขาด: Data class ห้ามวาง cell coordinates หรือ styling เอง** (ให้ engine จัดการตาม template)
  - **Template JSON 15 ไฟล์:** จัดเก็บที่ `resources/report-templates/*.json` พร้อม `_index.json` (track ใน git) เป็น runtime source of truth ประจำ repo ไม่พึ่งพา network ภายนอก
- **🔒 ห้าม bypass chokepoint ทางการเงิน:**
  - ยอดเงินของ booking ทุกจุดต้องคำนวณและปรับยอดที่ **`DiscountService::reprice()` จุดเดียวเท่านั้น** (chokepoint เดียวของระบบ)
  - Snapshot ราคา addon ทั้งหมดถูกคำนวณและบันทึกที่นั่น
  - Addon pricing ทั้งหมดถูก normalize ผ่านคลาสกลาง **`App\Services\Addon\AddonPricing`** (รองรับทั้ง canonical format: `breakfast_sets` แยกชุด 100/200, `extra_beds_by_night` map รายคืน และ legacy aliases: `breakfast`, `extra_bed`/`extra_beds` แปลงคืนค่าเดิม)
  - Invariant สัญญาการเงิน Σ booking_rooms.amount == total_amount และการปัดขึ้นหลักสิบ `RoundToTen::round()` ยังคงเดิมทุกประการ
- **💸 ตาราง `additional_charges` (Ledger ค่าใช้จ่ายเพิ่มเติม):**
  - ตารางใหม่: `booking_id`, `transaction_date`, `item_code`, `item_name`, `qty`, `unit`, `price` (integer บาท), `charge_type` (`damage`|`rental`), `recorded_by`
  - **Ledger รายงานล้วน — ยอดไม่เข้า booking**: ไม่ห้ามและไม่ไหลเข้า `payments` (ledger นั้นนิยาม "เงินของ booking") และไม่กระทบ `total_amount` ของ booking แต่อย่างใด
  - Write CRUD: `POST/PATCH/DELETE /api/v1/additional-charges` (สิทธิ์ admin + staff) บันทึกอิสระทุกเมื่อ ไม่ผูกกับ flow checked_out · ไม่มี endpoint `GET` (อ่านรายการผ่าน Excel report `additional-charges` เท่านั้น)
- **💳 Payment Channel Mapping (Daily Financial Report):**
  - คอลัมน์ `payment_channel` ใน `DailyFinancialReportData` ถูก derive จาก `payments.reference_number`:
    - หากเป็น UUID ตรงกับ `booking_confirmations.id` → จัดเป็น **"สลิป (โอน/QR)"**
    - กรณีอื่น (เช่น บันทึกผ่าน `recordPayment` เงินสดหน้าเคาน์เตอร์) → จัดเป็น **"เงินสด"**
- **🐞 บั๊กที่เคยเจอ & ข้อควรระวัง (Gotchas):**
  - ใน `ReportController::exportReport`: ข้อผิดพลาดการ validate ฟิลเตอร์ของรายงานจะโยน `ValidationException` ซึ่งคลาสนี้ extends `\Exception` — **จำเป็นต้อง rethrow `ValidationException` ก่อนบล็อก catch `\Exception` กว้างๆ เสมอ** (`} catch (ValidationException $e) { throw $e; }`) มิฉะนั้นจะหลุดเข้าไปใน catch ล่างแล้วกลายเป็น HTTP 500 ทั้งที่ error contract ของระบบกำหนดไว้ว่าเป็น HTTP 422
- **📋 Endpoints & สิทธิ์:**
  - Explicit routes 15 ฉบับ: `GET /api/v1/reports/{slug}/export` (admin+staff ทุกใบ, housekeeping เพิ่ม 2 ใบแม่บ้าน `housekeeping` และ `housekeeping-v2`), throttle 10,1, filterRules validate เพดานช่วงวันที่ ≤ 366 วัน
  - Attributes ใหม่บน `bookings`: `invoice_requested_at`, `special_request`, `comment`, `is_complimentary` (admin/system เท่านั้น — 403 ถ้า role อื่นส่ง)
  - Checklist แม่บ้าน: `PATCH /dashboard/tasks/{id}/status` รับ `cleaning_check_1/2/3` โดย `status` เป็น optional เมื่อส่ง checklist (tick ล้วน = บันทึกประกอบ ไม่ผูก done)

## 🖨️ Report PDF export — `?format=pdf` (18/11/26, feature/report-pdf-export)

> เพิ่มการ export รายงาน 15 ฉบับเป็น PDF คู่กับ Excel เดิม — **ไม่มี route ใหม่** ใช้ `GET /api/v1/reports/{slug}/export?format=pdf` บน 15 routes เดิมทุกเส้น (สิทธิ์/throttle/filterRules คงเดิมทั้งหมด)

- **สถาปัตยกรรม:** ยังคง Hybrid Renderer — `render()` สร้าง Spreadsheet เดิม 100% แล้วสลับ writer ตอน stream เท่านั้น:
  - `ExcelReportRenderer::renderForPdf()` = `render()` + ตั้ง `rowsToRepeatAtTop 1..3` **เฉพาะเส้นทาง PDF** · `streamPdfResponse()` ห่อด้วย writer PDF แล้ว stream `application/pdf` (0 ไฟล์ค้าง disk เหมือนเดิม)
  - `ThaiMpdfWriter` (`app/Services/ReportExcel/ThaiMpdfWriter.php`) — subclass ของ PhpSpreadsheet `Writer\Pdf\Mpdf` · **ต้อง override `createExternalWriterInstance()` เพราะ vendor wrapper สร้าง mPDF instance เองด้วย config แค่ tempDir — ไม่มีช่องตั้งฟอนต์** จึงฉีด `fontDir/fontdata/default_font = sarabun` ที่นี่ที่เดียว
  - **🔤 ฟอนต์ Sarabun** (SIL OFL — แจกซ้ำใน repo ได้ปลอดภัย): bundle 2 ไฟล์ที่ `resources/fonts/Sarabun-Regular.ttf` + `Sarabun-Bold.ttf` — รองรับสระ/วรรณยุกต์ไทย + Latin · HTML ที่ PhpSpreadsheet generate อ้าง font-family `Calibri` ซึ่ง mPDF ไม่รู้จัก → fallback ไป `default_font` ที่ตั้งไว้ จึงครอบทุก cell
  - **composer:** `mpdf/mpdf` (^8.3) เป็น require ปกติ — ติดตามเข้า main ตอน sync (deploy ใช้ `composer install --no-dev`)
  - **mPDF temp/cache:** `$writer->setTempDir(storage_path('app'))` → cache ฟอนต์อยู่ `storage/app/mpdf/` (mPDF `mkdir -p` สร้างเอง) — ไม่เขียว vendor บน prod
- **🔁 Gotcha: หัวรายงานซ้ำทุกหน้า PDF —** ต่างจาก Excel print ที่ใช้ `rowsToRepeatAtTop 3..3` ได้, HTML/PDF writer สร้าง `<thead>` **เฉพาะเมื่อช่วงเริ่มแถว 1** (`Writer/Html.php generateSheetStarts` — เงื่อนไข `$rowsToRepeatAtTop[0] == 1`) จึงต้องตั้ง `1..3` (title + filter line + header) เพื่อให้ mPDF ซ้ำทุกหน้า · เส้นทาง Excel ยังคง `3..3` ตาม `render()` เดิมเป๊ะ (พฤติกรรม print xlsx ไม่เปลี่ยน)
- **⚪ พฤติกรรมที่ต่างจาก Excel แล้วถือว่าถูกต้อง:** `freezePane`/`AutoFilter` เป็น feature หน้าจอ — ไม่ปรากฏใน PDF · บรรทัด filter (แถว 2) อาจตัดบรรทัดเป็น 2 แถวบน PDF (Excel ล้นขวาเป็นเส้นเดียว) — cosmetic ยอมรับได้ · หัวคอลัมน์/ชื่อรายงานคง template เดิมทุกอย่าง (PDF = หน้า print ของ xlsx เดียวกัน)
- **⚠️ Error contract:** `?format=` นอกเหนือจาก `xlsx|pdf` → **422** `{"status":"error","message":"format รองรับเฉพาะ xlsx หรือ pdf เท่านั้นค่ะ"}` — ไม่ silent fallback เพื่อให้ frontend รู้ทันทีว่าส่งผิด · ไม่ส่ง param = `xlsx` ตามเดิม (backward compatible)
- **🧪 Tests:** `tests/Feature/ReportPdfExportTest.php` (8 เคส — binary `%PDF` + embed ฟอนต์ Sarabun + role matrix + 422 format แปลก + default xlsx) · suite 997 passed
- **📊 ตัวอย่าง:** `report-samples/*-sample.{xlsx,pdf}` (3 รายงาน: room-status · check-in · housekeeping) + script `report-samples/generate-pdf-samples.php` — หลอมข้อมูลจำลองใน transaction แล้ว **ROLLBACK ทิ้ง** (DB ไม่เปลี่ยน) · อยู่ใน EXCLUDED list ของ `scripts/sync-main.sh` อยู่แล้ว


## 📋 SRS v2 deviation ledger (2026-10-14)

> บันทึกรายการข้อกำหนด SRS v2 (`srs_room_booking_v2.pdf`) ที่มีข้อยุติอย่างเป็นทางการกับ Owner แล้วว่า **ไม่ทำ (Deviation)**, **สถานะรอปัจจัยภายนอก (Pending External)**, หรือ **ระบบเดิมรองรับแล้วผ่านการตีความเชิงสถาปัตยกรรม (Interpretation)** โดยล็อกการตัดสินใจ ห้าม Re-litigate โดยไม่มีหลักฐานหรือคำสั่งใหม่จาก Owner (อ้างอิง Wayfinder map [`wayfinder/srs-v2-gap-closure/map.md`](./wayfinder/srs-v2-gap-closure/map.md) ticket [01](./wayfinder/srs-v2-gap-closure/tickets/01-srs-deviation-ledger.md))

### 1. รายการ Deviation (ข้อกำหนดที่ไม่ทำตามเอกสารเดิม)

1. **REQ-009 / REQ-040 / REQ-041 — ส่งอีเมลยืนยันการจองอัตโนมัติ 2 รูปแบบ (Customer & Admin)**
   - **REQ ID:** REQ-009, REQ-040, REQ-041
   - **สถานะ:** `deviation`
   - **วันที่ตัดสิน:** 2026-10-06 (freeze ตามมติเดิมของ wayfinder map `google-integration`)
   - **เหตุผล:** ฝั่ง Frontend (Senior Client) มีโมดูล generate เอกสาร/ใบยืนยันอยู่แล้ว และทีม Admin เป็นผู้ส่งเอกสารยืนยันให้ลูกค้าด้วยตนเองผ่านช่องทางปฏิบัติการจริง (LINE, Facebook Messenger หรือพิมพ์มอบให้หน้าเคาน์เตอร์) การทำระบบส่งอีเมลอัตโนมัติบน Backend ถูกระงับ (frozen) ไว้ที่ tickets 04/07/08 ของ `google-integration` เพื่อป้องกันความซ้ำซ้อนและลดภาระ integration ฝั่ง API
   - **ทางกลับถ้ามี:** ปลด freeze ได้ต่อเมื่อ Owner สั่งการใหม่ โดยสร้าง Mail notification service บน Backend และผูก SMTP หรือ Google Mail API

2. **REQ-020 — การออกเอกสารทางการ (Quotation / ใบยืนยันการจอง / Guest Folio)**
   - **REQ ID:** REQ-020
   - **สถานะ:** `deviation`
   - **วันที่ตัดสิน:** 2026-10-06 (freeze ตามมติเดียวกับ REQ-009/040/041)
   - **เหตุผล:** ระบบ KU HOME API ถูกออกแบบเป็น API-only service (ไม่มี Blade/HTML/PDF render engine) การจัดหน้าและจัดพิมพ์ Quotation, Confirmation Slip และ Guest Folio เป็นหน้าที่ของ Frontend โดยตรง ไม่มีการสร้าง endpoint เอกสาร binary/PDF บน Backend
   - **ทางกลับถ้ามี:** หากในอนาคตมีข้อกำหนดให้ Backend ต้อง serve ไฟล์ PDF เอกสารดังกล่าว ให้เพิ่ม Document Rendering Service (เช่น DomPDF / Snappy) พร้อม template และ routes ใหม่สำหรับ download

3. **REQ-049 — หัวหน้าแม่บ้าน Approve / Reject งานทำความสะอาด**
   - **REQ ID:** REQ-049
   - **สถานะ:** `deviation`
   - **วันที่ตัดสิน:** 2026-10-14
   - **เหตุผล:** 
     1) ชนกับ State Machine ของ `HousekeepingTask` ที่ถูกออกแบบให้สถานะ `done` เป็น **terminal / locked** โดยสมบูรณ์ ไม่เปิดให้ย้อนกลับหรือแตกแขนง
     2) โครงสร้างสิทธิ์ปัจจุบันยังไม่มี Role "หัวหน้าแม่บ้าน" (Head Housekeeper) มีเพียง `housekeeping`, `staff`, `admin` เท่านั้น จึงต้องระงับไว้เพื่อรอโครงสร้างและการแบ่งหน้าที่ของทีมแม่บ้านในทางปฏิบัติที่ชัดเจน
   - **ทางกลับถ้ามี:** เมื่อมีการกำหนด Role หัวหน้าแม่บ้านในระบบ และทำ refactor State Machine ของ `HousekeepingTask` เพิ่มสถานะตรวจสอบ (เช่น `review_pending → approved | rejected`) พร้อม migration และปรับสิทธิ์ใน `DashboardController`

4. **REQ-038 — การเปลี่ยนราคาห้องพักล่วงหน้าในอนาคต (Effective-dated rates)**
   - **REQ ID:** REQ-038
   - **สถานะ:** `deviation`
   - **วันที่ตัดสิน:** 2026-10-14
   - **เหตุผล:** ระบบปัจจุบันใช้การกำหนดราคาปัจจุบัน (Current flat rates) บน `room_types.rates` และ `global_rates` ยังไม่มี schema รองรับตารางเวลาของราคาล่วงหน้า (effective dating) การสร้างฟีเจอร์นี้มีความซับซ้อนเกินจำเป็นสำหรับระยะนี้
   - **⚠️ Risk Note:** การแก้ไขราคาห้องพักในปัจจุบันจะมีผลทันทีต่อ Draft Bookings ที่สร้างค้างไว้ด้วยราคาเดิมตอนถูก recalculate ยอดชำระเงิน
   - **ทางกลับถ้ามี:** เมื่อมีความจำเป็นทางธุรกิจหรือพบความเสียหายจริง ให้เพิ่มคอลัมน์ `effective_from` / `effective_to` บน `global_rates` และปรับ query ใน `GlobalRate::getEffectiveDailyRate()` และ `DiscountService::reprice()` ให้ดึงเรทตามวันเข้าพักของ booking

5. **SRS §3.8 — การออกใบเสร็จรับเงิน (Receipt issuance + แบ่งยอดต่อผู้รับ)**
   - **REQ ID:** SRS §3.8 (หัวข้อใบเสร็จ — ไม่มีเลข REQ-0xx, gap audit 2026-10-14 อ้างเป็นหัวข้อ 3.8)
   - **สถานะ:** `deviation`
   - **วันที่ตัดสิน:** 2026-10-14 (grilling คู่กับ owner — wayfinder ticket [10](./wayfinder/srs-v2-gap-closure/tickets/10-receipt-issuance-grilling.md))
   - **เหตุผล:**
     1) Owner ยืนยันว่า**ใบเสร็จจริงถูกออกโดยส่วนงานอื่นนอกระบบ KU HOME** และไม่ถูกรวมเข้าระบบ — ระบบจึงไม่มีชั้นออกเลขใบเสร็จ/บันทึกแถวแบ่งยอดต่อผู้รับ
     2) **Payment gateway มีปัญหา** → ช่องทางการชำระจริงใช้การ verify สลิปโดย admin ผ่าน `booking_confirmations` ซึ่งใช้งานได้จริงอยู่แล้ว
     3) มติเดิมใน map ("backend ชั้นบันทึก — ออกเลข atomic + split lines") **ถูก supersede** — `receipts` ❄️ คง frozen, `receipt_sequences` + `Receipt::generateUniqueReceiptNo()` คงหลับ (ไม่ reuse), `payments` ledger คงเดิม 3 จุดเขียน
   - **ทางกลับถ้ามี:** เมื่อ Owner สั่งใหม่ ให้เปิด wayfinder ticket ใหม่ โดยใช้ reference design ที่เก็บไว้ใน Resolution ของ ticket 10 (ตารางใหม่ `receipt_issues` header + `receipt_issue_lines` · reuse `receipt_sequences` format `REC-YYYYMM-XXXXX` · roles admin+staff · line อ้าง `payment_id` nullable) — **ห้ามปลด freeze `receipts` เดิม**

### 2. รายการ Pending External (รอความพร้อมจากภายนอก)

6. **REQ-010 — การชำระเงินผ่าน QR Code จริง (PromptPay) พร้อม Webhook HMAC Signature**
   - **REQ ID:** REQ-010
   - **สถานะ:** `pending-external`
   - **วันที่ตัดสิน:** 2026-10-14
   - **เหตุผล:** อยู่ระหว่างรอข้อสรุปและการตัดสินใจเลือก Payment Gateway ภายนอกอย่างเป็นทางการ (Blocker #4 จากยุค webhook) ปัจจุบันระบบใช้ Mock Gateway (`gateway.mockbank.com`) และ Webhook ตอบ `410 GONE` โดยมีระบบตรวจสลิปโอนเงิน (`BookingConfirmation` + private disk images) เป็นช่องทางหลักที่ใช้งานได้จริงในปัจจุบัน สถานะนี้จึงเป็น "รอปัจจัยภายนอก" ไม่ใช่การปิดถาวร
   - **ทางกลับถ้ามี:** เมื่อได้ Gateway จริงและ API specifications ชัดเจน จะเปิด ticket ใหม่เพื่อ implement ตัวสร้าง QR จริง และระบบ Webhook HMAC signature verification พร้อม sync เข้า state machine

### 3. รายการ Interpretation (ระบบเดิมครอบคลุมแล้วตามการตีความทางเทคนิค)

7. **REQ-045 — การอัปเกรดประเภทห้องพัก (Room Upgrade)**
   - **REQ ID:** REQ-045
   - **สถานะ:** `interpretation`
   - **วันที่ตัดสิน:** 2026-10-14
   - **เหตุผล:** สถาปัตยกรรมของระบบปัจจุบันรองรับการอัปเกรดห้องพักผ่านการแก้ไข `room_type_id` บน `BookingRoom` (ผ่าน `PUT /bookings/{bookingId}/rooms/{bookingRoomId}`) ซึ่งระบบจะตรวจสอบความพร้อมของห้องใหม่ (Availability re-check) และคำนวณส่วนต่างราคาห้องพักเข้าสู่ยอดค้างชำระ (surcharge) โดยอัตโนมัติผ่าน `DiscountService::reprice()` จึงถือว่าครอบคลุมการทำงานตามข้อกำหนดแล้ว โดยไม่ต้องมี endpoint อัปเกรดห้องแยกเป็นพิเศษ
   - **ทางกลับถ้ามี:** ไม่ต้องมีทางกลับ เนื่องจากเป็นสถาปัตยกรรมหลักที่ทำงานได้สมบูรณ์แล้ว

8. **REQ-012 — การสร้าง Draft Booking และการออกรหัสการจอง**
   - **REQ ID:** REQ-012
   - **สถานะ:** `interpretation`
   - **วันที่ตัดสิน:** 2026-10-14
   - **เหตุผล:** เมื่อผู้ใช้เริ่มทำการจอง ระบบจะสร้าง Booking ในสถานะ `draft` แบบ Real-time ทันที พร้อมทั้งสร้างรหัสการจอง (`confirmation` เช่น `BK...`) ผ่าน Atomic Sequence (`booking_sequences`) ตั้งแต่ตอนสร้าง เพื่อทำการกันห้อง (holding slot) 15 นาทีตาม payment deadline พฤติกรรมนี้ถือว่าครอบคลุมข้อกำหนด REQ-012 โดยสมบูรณ์และป้องกัน race condition ได้อย่างรัดกุม
   - **ทางกลับถ้ามี:** ไม่ต้องมีทางกลับ ถือเป็น core contract ของระบบการจอง

9. **REQ-042 อนุประโยค "หลักฐานการจ่ายเงินตามห้องพัก" — ตีความเป็นบันทึกการชำระระดับ booking (ไม่มีรูปหลักฐานต่อ charge)**
   - **REQ ID:** REQ-042 (อนุประโยคท้ายข้อกำหนด — มีอยู่ในตัวอักษรจริงของ SRS §3.3.6)
   - **สถานะ:** `interpretation`
   - **วันที่ตัดสิน:** 2026-10-15 (grilling กับ owner — wayfinder ticket [12](./wayfinder/srs-v2-gap-closure/tickets/12-charges-toward-total-grilling.md) ข้อ 5)
   - **เหตุผล:** Owner ยืนยันเงินค่าปรับ/ค่าเสียหายเก็บหน้างานไม่มีรูปหลักฐาน และ REQ ไม่ได้หมายถึงรูปภาพ → "หลักฐานการจ่ายเงินตามห้องพัก" ตีความเป็น **บันทึกการชำระเงินระดับ booking** ที่ระบบมีอยู่แล้ว: `payments` ผ่าน `recordPayment` (amount/received_by/reference_number — ใส่เลขอ้างอิงใบเสร็จกระดาษนอกระบบได้) + สลิปฝั่ง user ที่ `booking_confirmations` · จึง **ไม่สร้างเจ้าที่ที่ 4 ให้ `images` table** (ไม่ morph `AdditionalCharge`) — จดไว้กัน QA ถามย้อนว่าทำไม charge ไม่มีรูปแนบ
   - **ทางกลับถ้ามี:** เมื่อหน้างานมีเคสถ่ายรูปหลักฐานประจำ ให้เปิด ticket ใหม่ morph `AdditionalCharge` ตามแบบแผน tickets 05/06 (ลอกแบบ `images` + endpoint ของเจ้าของได้ตรง ๆ)


### 4. ปิดด้วย Implementation (2026-10-14 — wayfinder tickets 02–07, dispatch ขนานผ่าน agent-hub/antigravity · ต่อ 15/10/26 ticket 12+13)

> REQ กลุ่มนี้ไม่เคยติด ledger เป็น deviation — ปิดด้วยโค้ดจริงตาม decisions ที่ grill ล็อกกับ owner 2026-10-14 (suite 725 เขียว · merge ทั้งหมดบน `agust-11` · ticket 13 เพิ่มภายหลัง suite 737 เขียว)

| REQ | Ticket | สิ่งที่ implement | Decision ที่ล็อกเพิ่มตอนทำ |
|---|---|---|---|
| REQ-007/019 | 02 guest cap | cap `max_guests` ทุก write path + ≥1 คนตอน confirm | batch ตรวจ final state · ห้ามบังคับ guests ตอน create draft |
| REQ-031 | 03 front-desk staff | `role:admin,staff` บน check-in/out + **payment + assign-rooms** | walk-in / mark-no-show คง admin-only · เพิ่ม `staff` ใน validTransitions ของ Booking/BookingRoom เฉพาะเส้นทางบริการ 24 ชม. |
| REQ-023 | 04 auto-assign T-2 | `DailyRoomMaintenance` assign ล่วงหน้า 2 วัน ผ่าน RoomAllocator | fail-safe ต่อ booking (ห้องไม่พอ = log ทิ้งไว้ ไม่ crash) |
| REQ-033 | 05 check-in evidence | `POST/GET /front-desk/{bookingId}/rooms/{bookingRoomId}/evidence` (morph `BookingRoom`) | state guard `confirmed/checked_in/checked_out` · retention 365 วัน ต่อ `app:cleanup-images` · เพิ่ม column `images.metadata` (JSON) · unify addressing 2026-11-11 |
| REQ-042/044 | 12 (grill) + 13 (impl) — 15/10/26 | charges บวกยอดจริง: `charges_total` append + `outstanding/is_paid` รวม charges + `syncIsPaid()` recompute + `booking_room_id` nullable + `charge_type='addon'` + `GET /bookings/{id}/additional-charges` | `total_amount` คงค่าห้องล้วน · เก็บเงินผ่าน `recordPayment` เท่านั้น · ทุกสถานะ · ไม่มีรูปหลักฐาน (interpretation ข้อ 9) · deposit ไม่ขยับ |
| REQ-048 | 06 housekeeping photos | `POST/GET /dashboard/tasks/{id}/photos` (morph `HousekeepingTask`) | drop ตาราง dead scaffold `housekeeping_photos` · เพิ่ม column `images.category` · cap before/after 5+5 · retention 90 วัน |
| REQ-051/052 | 07 stock | CRUD `/stock` + derived status ok/low/out + `stock_movements` + `CleanupStockMovements` (03:00) | soft delete (คง audit trail 1 ปี) · housekeeping อ่านอย่างเดียว · เติม `SuppliesReportData` เต็ม |

## 🌟 Global Rates — เลิกใช้ `code: null` ใช้ `code = rate_type` ทุกแถว (2026-10-22)

- **แรงจูงใจ:** wire format ของ `GET /global-rates` มี `code: null` ในแถว room rate (daily/daily_ku/month) ให้ frontend ต้องเช็ค null · หลังเติม 12 แถว rate บน prod ตามตารางราคาทางการ (22/10/26 — ทำผ่าน API + tinker ฝั่ง server) owner สั่งปรับ convention ให้ทุกแถวมี code (เลือกทาง "backfill เต็มรูปแบบ" จาก 3 ทางเลือก)
- **Convention ใหม่:** ทุกแถวมี `code` เสมอ — `daily`→`'daily'`, `daily_ku`→`'daily_ku'`, `month`→`'month'` (code = ชื่อ rate_type เป๊ะ ๆ) · `group` คง `'min_5_rooms'`/`'min_10_rooms'` · `addon` คง slug เดิม (`breakfast_100`, `extra_bed`, ...)
- **จุดแก้ 6 จุด:**
  - migration `2026_10_22_131500_backfill_global_rates_code_for_room_rates` — backfill `code = rate_type` เฉพาะแถว NULL ของ 3 type (down: คืน null เฉพาะที่ `code = rate_type` พอดี)
  - `GlobalRate::getRoomRate()` — lookup แบบ **tolerant**: `code = rate_type OR NULL` · ตั้งใจคงไว้ถาวร เพื่อ (1) กันช่วง deploy โค้ดใหม่ก่อน migrate — lookup เก่า `whereNull` กับข้อมูลใหม่จะมองไม่เห็น → ราคาคิด 0 (2) รับ fixture เทส/test script ที่ยังสร้างแถว code null
  - `GlobalRateController::update()` — guard force `code = $effectiveRateType` สำหรับ daily/daily_ku/month (เดิม force `null`) — admin ยิง PUT อย่างไร code ก็ถูก normalize
  - `RoomSeeder` — seed 9 แถว room rate ด้วย code ใหม่ (`GlobalRateSeeder` เป็น addon-only ไม่โดน)
  - `docs/api_guide.md` — consistency rule (PUT) + ตาราง Rate Types อัปเดต + หมายเหตุ 22/10/26
  - `RoomSeederTest` §5 — assert `code === rate_type` + ไม่เหลือแถว NULL
- **Test:** suite 737 passed (3,047 assertions) · Pint clean
- **Prod rollout (ยังไม่ทำ — ต้อง deploy ก่อน):** ต้อง **deploy โค้ดใหม่ก่อน แล้วจึง `php artisan migrate --force`** บน server — ลำดับนี้ปลอดภัยทั้งสองช่วงเพราะ lookup ใหม่ tolerant · **ห้าม migrate ก่อน deploy** (lookup เก่าบน prod จะมองไม่เห็นแถวที่เติม code → ราคา 0 ทันที) · local (SQLite) migrate แล้วเรียบร้อย
- ปัจจุบัน prod มี 21 แถว = 20 ตามมาตรฐาน + แถว `breakfast` เก่า inactive (addon — ไม่อยู่ใน scope นี้ ทิ้งไว้ตามธรรมเนียมไม่ลบ)

## 🌙 Pricing Tier v2 — กติกาเลือกเรท 2 เส้นทาง + สูตรรายเดือน intdiv(x × month, 30) (2026-10-22, srs-v2-gap-closure tickets 08/09)

- **มติ owner 2026-10-22 (เอกสารหลักเกณฑ์ราคาของโรงแรม) supersede สูตร hybrid amendment 2026-10-20 ของ ticket 08 ใน 2 จุด:**
  1. **เรทของ "เศษวัน" ในสัญญาเดือน = month÷30** (ราคาต่อวันแบบรายเดือนของตาราง — เช่น Deluxe 18,000÷30 = 600) ไม่ใช่ daily ปกติ → ผลพลอยได้: **กฎ `b = floor(y/20)` (เศษ ≥20 คืน ยกบล็อกเดือน) หมดประโยชน์และถูกถอด** — พอส่วนเศษถูกลง กฎ b ทำราคา non-monotonic (49 คืน = 29,400 แต่ 50 คืน = 36,000) · สูตรใหม่เรียบต่อเนื่องทุกคืน
  2. **month ไม่มี/inactive → fallback daily เส้นตรง** (ระบบไม่สะดุดตอน prod ยังไม่ seed เรทเดือน — ปัจจุบัน prod seed ครบแล้วตามหัวข้อ Global Rates 2026-10-22)
- **สูตรสุดท้าย (chokepoint เดียว `DiscountService::reprice()`):**
  - non-admin (sanctum role): daily เส้นตรงเฉพาะ x < 20 · ห้อง x ≥ 20 → **422** (เขตรายเดือน admin-only) · ≥5 ห้องโดน cap 4 เดิม
  - admin: ห้อง x ≥ 20 → **`intdiv(x × month_rate, 30)`** ≡ เดือนเต็ม + เศษ×(month÷30) ตรงกันเป๊ะ (เช่น Deluxe 45 คืน = 18,000 + 15×600 = 27,000 ตามเอกสาร) · x < 20 → เส้นตรงตามชั้นจำนวนห้อง (≥10 → group min_10 · ≥5 → min_5 · น้อยกว่า → daily/daily_ku ของเจ้าของบิล) · group ใช้กับบิลสั้นเท่านั้น + เป็นเรท fallback ของเขตเดือนเมื่อไม่มี month
  - `set_room_price` ชนะเด็ดขาดข้ามสูตร — net = set_price × x ตรง ๆ · percent/fixed คิดจากยอด prorate แล้ว · ปัด `RoundToTen` ที่ `amount` จุดเดิม · invariant Σ amount = total_amount คงอยู่
- **config:** `booking.block_min_nights` **21 → 20** (มติ ticket 08) — เป็นทั้งป้าย `stay_type='block'` และประตูเขตรายเดือน (pricing) · `monthly_min_nights=30` คงเป็นแค่ป้าย `stay_type='monthly'`
- **guard 422 (ครบ 4 write paths):** `BookingRule::monthlyNightsCap()` (non-admin = block_min_nights, admin = ∞) + `guardMonthlyNights()` ใน `withValidator` ของ `StoreBookingRequest` / `AddBookingRoomsRequest` / `UpdateBookingRoomRequest` / `UpdateBookingRoomsRequest` — edit ตรวจเฉพาะ payload ที่แตะวันที่ (merge กับค่าเดิมของ BR ก่อนคิดคืน) · แก้ addon/guests อย่างเดียวไม่เข้าเขตตรวจ
- **🗓️ เพดานบนของเขตรายเดือน = 90 คืน (2026-11-06, มติ owner "booking monthly set max day 90"):** `booking.monthly_max_nights` (env `BOOKING_MONTHLY_MAX_NIGHTS`, default 90) — ห้อง x **> 90 คืน → 422 reject ทุก role รวม admin** (ยาวสุด 90 วัน เกินให้แบ่งหลาย booking) · implement ใน `BookingRule::monthlyMaxNights()` + ต่อใน `guardMonthlyNights()` จุดเดียวจบทั้ง 4 write paths (elseif หลังเขต non-admin — non-admin >90 ยังได้ข้อความเขต admin ตามเดิม) · บิลสั้น <20 คืนไม่เกี่ยว · change-room ไม่รับวันที่จึงไม่ต้อง guard · tests `MonthlyMaxNightsTest` 8 เคส (boundary 90/91, ครบ 4 paths, non-admin ข้อความเขต, tunable config) — suite **831 passed** (3,342 assertions)
- **🌙 pricing path ยึด "เส้นทางที่บิลเกิด" ไม่ใช่แค่ actor:** `$isAdminPath = BookingRule::isAdmin() || source==='admin' || user_id===null` — กันเจ้าของ non-admin แก้ addon ทีหลังบิล mode-A/org แล้วราคาเด้งขึ้นเงียบ ๆ (month 27,000 → daily 54,000) · spoof `source='admin'` ไม่มีประโยชน์ — guard 422 คืน/จำนวนห้องใช้ sanctum role เสมอ ส่วน daily_ku หายคือโดนแพงขึ้นเอง (อนุญาตให้คง convention "ห้ามใช้ source ตัดสินสิทธิ์" — ที่นี่ใช้เพื่อคง pricing เดิม ไม่ใช่ปลดล็อกสิทธิ์)
- **wire format:** `RoomType::rates` เพิ่ม **`monthly_per_day`** = intdiv(monthly, 30) (0 เมื่อไม่มีเรทเดือน) — กระจายอัตโนมัติทุก endpoint ที่ใช้ rates object (room-types/availability/calendar) · เอกสาร: `docs/api_guide.md` ท้ายไฟล์หัวข้อ Ticket 08/09
- **⚠️ Finding (บั๊กเดิม ไม่ได้แก้ — รอ owner):** บิล admin/userless (`user_id=null`) + `discount_code` ตอน create → **500** (`discount_redemptions.user_id` NOT NULL) — มีมาก่อน ticket นี้ แค่ไม่เคยมีเคสทดสอบ · ทางเลือก: 422 reject หรือ nullable + ข้ามโควตา per-user · tests ใหม่จึงใช้บิล mode A (มี target user) ตอนทดสอบส่วนลด
- **Test:** suite **758 passed** (3,099 assertions · เดิม 737) — ใหม่ `PricingTierMonthlyTest` 18 เคส + `BookingLongStayTest` รื้อเป็น v2 (user 30/60 คืน → 422) + rate-wire tests เติม `monthly_per_day` · Pint clean

## 🚪 In-stay room move + เปลี่ยนประเภทห้อง upgrade-only (2026-11-04) — ⚠️ **ส่วน upgrade-only/pre-checkin releaseRoom ถูก supersede โดย tier-endpoints-v2 2026-11-11** (change-room: gate ขยาย confirmed/draft + เลิก upgrade-only + manual price + downgrade-no-refund — อ่านหัวข้อ "🔀 Tier-change family v2" ประกอบ · PUT โหมด 2 รับเฉพาะ BR ไม่มีห้องแล้ว)

- **มติ owner 2026-11-04:** ปลดล็อก 2 สิทธิ์ที่ state machine เดิมปิดหมด — ① BR `checked_in` **ย้ายห้องจริง (room_id) กลางทางได้** ② **เปลี่ยน `room_type_id` ได้เมื่อ type ใหม่แพงกว่าเท่านั้น (upgrade-only)** ทั้งหลัง check-in และ pre-check-in (surcharge mode) · สิทธิ์ = **admin+staff** (front-desk operation) · ห้องเก่าหลังย้าย = `occupied → checkout_makeup` + สร้าง task แม่บ้าน (mirror checkOut)
- **Endpoint ใหม่ `POST /front-desk/{bookingId}/rooms/{bookingRoomId}/change-room`** (`FrontDeskController::changeRoom` — route ใน group `role:admin,staff`): body `room_id` (ห้องปลายทาง) + `notes` · guards ตามลำดับ: booking `confirmed` + BR `checked_in` + มี room_id + ห้องใหม่ ≠ เดิม + สถานะ `available|prep_checkin` + ไม่ติด maintenance period (reserved ผ่าน — ธรรมเนียม checkIn) + ไม่ overlap BR อื่น `holdingSlot()` + guests ≤ max_guests type ใหม่ + **เทียบ `GlobalRate::getEffectiveDailyRate()` ของเจ้าของบิล (บริบทเดียวกับ reprice)** ใหม่ ≥ เดิม · lock บิล+ห้องเก่า+ห้องใหม่ re-check ภายใต้ lock (pattern checkIn)
- **Pricing = full-stay reprice ผ่าน chokepoint เดิม** `DiscountService::reprice()` — ส่วนต่างไหลเข้า `outstanding_amount` เก็บต่อผ่าน front-desk/check-out · money guards เดียวกับ updateRoom ticket 10 (ยอดใหม่+charges ≥ paid → 422, `is_paid` reset เมื่อเกิดค้าง) + **airtight check ใหม่: upgrade แล้วยอดรวมต้องไม่ต่ำกว่าเดิม** (กัน group/month tier พายอดตก แม้ daily rate แพงขึ้น)
- **ผ่อน guard ใน `updateRoom` (BookingController):** เดิม BR ที่มี room_id เปลี่ยน type/วันที่ → 422 หมด · ใหม่: **เปลี่ยนวันที่ → ยัง 422 เหมือนเดิม** (ห้อง pinned) แต่ **type แพงกว่า → อนุญาต + ปลด `room_id = null`** รอ auto-assign จัด type ใหม่ (ห้องเก่า pre-check-in ไม่ occupied — ไม่แตะ room status/ไม่สร้าง task) + airtight check เดียวกัน · **draft mode ไม่แตะ** — เปลี่ยน type ขึ้น/ลงได้เสรีเหมือนเดิม · เคส room_id = null ใน surcharge mode ไม่ต้องแก้ — เปลี่ยน type ได้อยู่แล้วตามเดิม
- **🔴 Convention extension (ตัดสินใจใหม่ จดไว้ให้ future agents):** การย้ายห้อง/ปลดห้อง **ไม่ใช่ status transition** (BR คง `checked_in`/`confirmed`) จึง **เขียน `StatusChangeLog` ตรงใน controller** — `entity_type='booking_room'`, from=to=สถานะเดิม, **`note` = คำอธิบาย** ("ย้ายห้อง 201 → 305 · type Standard → Deluxe" / "ปลดห้อง 201 · upgrade type → Deluxe รอจัดห้องใหม่") — เป็น writer **แรก**ที่ใช้คอลัมน์ `note` (มีอยู่ใน schema/fillable มาแต่ต้น) · room status transitions ยัง log เองผ่าน `Room::transitionStatusTo` ตามเดิม · ห้ามทำแบบนี้กับ status change จริง — อันนั้นยังต้องผ่าน `transitionStatus()` เสมอ
- **🔍 Discovery — docblock `Room.php` คลาดเคลื่อนมาตลอด (แก้ comment แล้ว ไม่แตะ logic):** docblock เดิมเขียนทรานสิชันแบบ key=source แต่โค้ด `$allowedTransitions` ใช้ **key=target** — ผลจริง: `occupied → available` **ห้าม** (docblock ว่าอนุญาตได้ — ผิด), `available → occupied` **ได้**, `occupied → prep_checkin` ได้, `checkout_makeup → prep_checkin` ได้ · ทรานสิชันที่ทางออกจาก occupied มีแค่ `checkout_makeup`/`prep_checkin` — feature ย้ายห้องจึงใช้ `occupied → checkout_makeup` (ธรรมเนียม checkOut) ไม่ใช่ `occupied → available`
- **Test:** `tests/Feature/ChangeRoomTest.php` ใหม่ 14 เคส (same-type move + audit ครบ · upgrade reprice/outstanding/is_paid · downgrade/ห้องไม่พร้อม/overlap/maintenance/guests เกิน/same-room/non-staff/BR ไม่ checked_in → 422 · surcharge upgrade ปลดห้อง · surcharge downgrade 422 · surcharge วันที่ยัง 422 · draft ลงได้เสรี) · แก้ `BookingSurchargeAfterPaymentTest::test_assigned_room_blocks_shape_change` → `test_assigned_room_upgrade_type_releases_room` (สัญญาใหม่: type แพงกว่าหลังจัดห้อง = 200 + room_id null — เคสถูกกว่าคุมใน ChangeRoomTest) · suite **821 passed** (3,315 assertions)
- **⚠️ Pre-existing flake (ไม่ได้แก้ — นอก scope):** test หลายไฟล์ยังตั้ง `room_number` ด้วย `rand()` (`BookingAdvanceNoticeTest`, `RoomTypeRatesCalendarTest`, `HousekeepingTaskTest`, `HousekeepingPhotoTest`, `RoomTest`, `RoomStatusLogTest`, `Unit/RoomStateTest`) เสี่ยง UNIQUE collision หลุด ๆ — พบ 1 ครั้งจาก 5 runs · ตาม precedent ควรเปลี่ยนเป็น counter (เหมือน `FrontDeskTest`/`ChangeRoomTest`) ว่าจะแก้เมื่อ owner อนุมัติ
- **🚪🧹 Amendment (มติ owner 2026-11-09 — ถาม 3 ข้อ ตอบชัด):** ขยาย change-room + เปิดห้อง dirty ให้แขก โดยระบบเปิดงานแม่บ้านให้เอง — ① **ห้องปลายทางรับ `dirty`** ทุก flow ที่แขกจะอยู่ (change-room in-stay, change-room BR confirmed ก่อนเช็คอิน, check-in ทั้งส่ง `room_id` และใช้ห้องที่ผูกไว้) — **ระบบสร้าง task `task_type='daily'` ให้ห้อง dirty ทันที "ก่อน" transition** ใน transaction เดียวกัน ("call housekeeping task first") + duplicate-guard · ② **in-stay ห้องเก่าเปลี่ยนจาก `checkout_makeup` → `dirty`** (มติ owner) แต่ task คง `task_type='checkout'` · ③ **BR confirmed (มีเลขห้องผูกไว้) ย้ายล่วงหน้าได้** — booking `paid|confirmed` ย้ายได้ ไม่ transition ห้องทั้งสองฝั่ง ไม่มี task เว้นแต่ปลายทาง dirty (ข้อ ①) · ④ **Room state machine เปิด 2 ทิศ** `dirty→occupied` + `occupied→dirty` (flip test ใน `RoomStateTest`/`RoomStatusLogTest` — เคส invalid ใช้ `checkout_makeup→dirty` แทน) · **walk-in ยังเข้ม** (explicit check `available|prep_checkin`) · guard ใหม่ใน changeRoom: BR `confirmed|checked_in` (booking `paid|confirmed` เมื่อ BR confirmed / `confirmed` เมื่อ BR checked_in) · response เพิ่ม `new_room_housekeeping_task_id` (nullable — `housekeeping_task_id` = ของห้องเก่า คงเดิม backward compat) · check-in ห้อง dirty ผ่านอัตโนมัติเพราะ machine — และ `checkInRoom` เปิด task 'daily' เองที่จุดเดียวหลังจับคู่ห้อง · **Test:** ChangeRoomTest 17 เคส (แก้ assertion ห้องเก่า dirty + audit `occupied→dirty` + task 2 ตัวเมื่อปลายทาง dirty) · FrontDeskTest +2 (check-in เข้า dirty สองแบบ สร้าง task 'daily') · RoomStateTest +1 (`occupied→dirty` valid) · focused 89 passed (328 assertions)

## 🛎️ Per-room check-in/check-out — แทนที่ booking-level ทั้งหมด (2026-11-06)

- **มติ owner 2026-11-06 (ถาม 2 ข้อ ตอบชัด):** ① route เดิม `POST /front-desk/{bookingId}/check-in|check-out` (เช็คอิน/เอาท์ **ทุกห้องพร้อมกัน all-or-nothing**) **แทนที่ด้วย per-booking-room endpoints ทั้งหมด — ไม่เก็บของเดิม** (breaking change — frontend ต้องปรับ) ② **payment guard ตั้งแต่ห้องแรกที่ check-out** — เช็คเอาท์ห้องไหนก็ตามต้อง `paid ≥ total_amount + charges_total` ครบทั้งบิล (deferred ยกเว้น) — กติกาการเงินเดิมเป๊ะ **ไม่มีการแบ่งยอดรายห้อง** (owner เคยลังเล "เฉพาะห้องสุดท้าย"/"รายห้อง" แล้วยืนยันตัวเดิม "ตั้งแต่ห้องแรก")
- **Endpoint ใหม่ (2 ตัว — group `role:admin,staff` + uuid `where` เหมือน change-room):** `POST /front-desk/{bookingId}/rooms/{bookingRoomId}/check-in` (`FrontDeskController::checkInRoom`) และ `.../check-out` (`checkOutRoom`) · หา BR แบบ scope ผ่านบิลเสมอ `$booking->bookingRooms()->where('id', $bookingRoomId)->firstOrFail()` → BR ของบิลอื่น = **404** (pattern changeRoom)
- **checkInRoom:** body `room_id` **nullable** (ไม่ส่ง = ใช้ `BR.room_id` · ส่ง = มอบหมาย/เปลี่ยนห้องตอนเช็คอิน — guards ชุดเดิมย้ายมา: room_type match #32, overlap `holdingSlot()` exclude ตัวเอง, maintenance period reject) · guard ลำดับ: BR ต้อง `draft|confirmed` (`checked_in` ซ้ำ → 422 "เช็คอินไปแล้ว" · `checked_out|no_show` → 422) → container: `draft` → 400 ต้องชำระก่อน (ข้อความเดิม), `pending|verify_error` → 422, **`complete` → 422 (ใหม่)**, **`paid` → promote `confirmed` (ห้องแรกที่เข้า)** · BR `draft → confirmed → checked_in` two-step เดิม · response เพิ่ม `booking_room_id` (`room_updates` คงรูป array เดิม)
- **checkOutRoom:** body `verified_by` + `notes` เดิม · guard BR ต้อง `checked_in` (แทน `->every()` เดิม) · **payment guard ย้ายมาทั้งบล็อกเดิม** (รวม deferred-bypass มติ 2026-11-06 เช้า `d7c1403` — ไม่แก้สูตร) · BR `checked_out` + room `checkout_makeup` + สร้าง task แม่บ้าน (duplicate guard + rush heuristic `checkout_then_in`) ต่อห้อง · `syncStatusFromRooms()` คงเดิม — **ห้องสุดท้ายปิดบิล `complete` เอง** · เพิ่ม catch `ModelNotFoundException` → 404 (เดิม checkOut ไม่มี — ดีง changeRoom)
- **State machine ทั้ง 3 ระดับไม่แตะเลย** — Booking/BookingRoom/Room วิ่ง per-room อยู่แล้ว · ผลข้างเคียงที่ดี: บิล multi-room แขกมาถึง/ออกไม่พร้อมกันทำได้แล้ว (เดิมทำไม่ได้เลย) · container ยัง `complete` เมื่อ BR ครบ `checked_out|no_show` เท่านั้น
- **Test:** `FrontDeskTest` รื้อชุด check-in/out ยิง per-room URL (URL helper `checkInEndpoint()`/`checkOutEndpoint()` แบบ ChangeRoomTest) — scenario เดิมครบ (draft/pending/verify_error reject, wrong type, overlap holdingSlot, staff, deferred ค้าง/บางส่วน, integration, housekeeping task, 403 matrix) + **ใหม่ 5 เคส**: multi-room เช็คอินทีละห้อง (ห้องแรก promote `paid → confirmed` อีกห้องยัง confirmed), multi-room ปิดบิลเฉพาะห้องสุดท้าย (เช็คเอาท์ห้องแรกโดน block เมื่อยอดไม่ครบ — มติตั้งแต่ห้องแรก), complete reject check-in, double check-in 422, BR บิลอื่น 404, check-out BR ไม่ checked_in 422 · แก้ `RoomStatePeriodTest` 2 gate tests → per-room URL + `room_id` · suite ยิง 38 (FrontDesk) + 26 (RoomStatePeriod) passed
- **Docs:** `docs/api_guide.md` — หัว Front Desk Operations แทน 2 endpoint sections เป็น per-room (guards table ครบ + breaking-change note) · เพิ่ม note ใน BookingRoom State Machine · curl example ใช้ per-room · ส่วน "Handoff Ticket 03/04" เป็นบันทึกประวัติศาสตร์ **ไม่แก้** (อ้าง route เก่าตามยุค) · AGENTS.md ปรับ bullet Front Desk ใน State Machines
- **⚠️ Breaking change สำหรับ frontend (ku-home):** ต้องย้ายไปเรียก `POST /front-desk/{bookingId}/rooms/{bookingRoomId}/check-in|check-out` — เดิม `assigned_rooms: [uuids]` → ใหม่ `room_id: uuid` ต่อห้อง · route เก่า **404 ทันที** (ไม่มี deprecation window — มติแทนที่ทั้งหมด)

## 🪦 Drop `users.email_verified_at` — legacy Laravel scaffold (2026-11-09)

**Motivation:** คอลัมน์มาจาก base migration ของ Laravel scaffold ล้วน ๆ — **ไม่เคยถูกใช้ใน flow ใดเลย**: ไม่มี email verification flow (ไม่ implement `MustVerifyEmail`), ไม่อยู่ใน `$fillable`, ไม่มี controller/service/test/seeder อ่านหรือเขียน → ค่าเป็น `null` ตลอดชีวิต production. การ verify email ที่แท้จริงเกิดที่ claim ฝั่ง SSO provider (Google `email_verified` claim — fail-closed 422 ใน `GoogleSsoService`) ไม่เกี่ยวกับคอลัมน์นี้ (⚠️ ห้ามสับสนกับ `is_ku_member` ที่ drop ไปแล้ว 2026-09-08 — คนละตัว)

**ไฟล์ที่เปลี่ยน:**
1. `database/migrations/2026_11_09_100000_drop_email_verified_at_from_users_table.php` (ใหม่) — `dropColumn` ตาม pattern `2026_09_08_120000_drop_is_ku_member_from_users_table.php` · `down()` คืน `timestamp()->nullable()`
2. `app/Models/User.php` — ลบ cast `email_verified_at→datetime`
3. `database/factories/UserFactory.php` — ลบ field ใน `definition()` + ลบ state `unverified()` (ยืนยันแล้ว: ไม่มี test ใช้ state นี้)
4. `docs/database-er.md` — ลบบรรทัดออกจาก ER diagram users table
5. cline.md หัว "Key Models > User" — เก็บกวาด casts/fillable ที่ stale ค้างจาก drop `is_ku_member` (2026-09-08) ด้วย

**Wire-format note:** key `email_verified_at: null` หายจาก response ที่ serialize User เต็ม (`POST /auth/sso/exchange`, `POST /auth/sso/exchange-google`, `UserController` ทุก method, `BookingController` attach user) — ค่าเป็น null มาตลอด ไม่มี test assert → ปลอดภัย

**No endpoint breakage** — ไม่มี route/logic พึ่งพาคอลัมน์นี้

## 🏷️ Derived `Booking.booking_type` container attribute (2026-11-09)

- **Owner decisions:**
  1. เพิ่ม derived attribute `booking_type` บน `App\Models\Booking` (`$appends`) — wire format ส่ง string `'daily' | 'group' | 'monthly'`
  2. นิยาม mirror 3 เขตราคา:
     - `monthly`: มี booking_room ใดห้องหนึ่ง nights ≥ `booking.block_min_nights` (20)
     - `group`: ไม่มีห้องเขต monthly แต่จำนวน booking_rooms ≥ `booking.group_min_rooms` (5)
     - `daily`: ที่เหลือ
     - priority: monthly > group > daily (บิล mixed 4 ห้องสั้น + 1 ห้อง 20 คืน → 'monthly')
  3. ไม่มี migration — derived attribute บริหารผ่าน `$appends` + accessor `getBookingTypeAttribute()` อ่าน `$this->bookingRooms`
- **Config & DiscountService:**
  - เพิ่ม config keys ใน `config/booking.php`: `'group_min_rooms' => 5`, `'group_large_min_rooms' => 10`
  - Refactor `DiscountService::reprice()` บรรทัด groupCode ให้อ่านจาก config keys ใหม่ (default เท่าเดิม 100%)
- **N+1 Eager loading chokepoints:**
  - `BookingConfirmationController`: `pending` เพิ่ม `booking.bookingRooms` ใน eager load · `verify`/`reject` เพิ่ม `booking.bookingRooms` ใน `$confirmation->fresh(['slipImage', 'booking.bookingRooms'])`
  - `AdditionalChargeController`: `store`/`update` เพิ่ม `booking.bookingRooms` ใน `$charge->fresh(['booking.bookingRooms', ...])`
- **Tests & Docs:** `tests/Feature/BookingTypeTest.php` 8 เคส ครอบคลุม daily/monthly/group, boundaries 19/20 คืน และ 4/5 ห้อง, mixed priority, nested verify/pending, regression stay_type · อัปเดต `docs/api_guide.md`

## 🏨 Addon แก้กลางพัก (checked_in addon-only mode) — 2026-11-10

- **Context & Motivation:** เดิม `BookingController::updateRoom` (`PUT /bookings/{bookingId}/rooms/{bookingRoomId}`) มี 2 โหมด: draft mode (เจ้าของหรือ admin) และ postPayment surcharge mode (admin เท่านั้น) โดยมี guard สกัด BR สถานะ `checked_in`, `checked_out`, `no_show` เป็น `422` ทั้งหมด ทำให้เมื่อแขกเข้าพักแล้วไม่สามารถเพิ่มหรือแก้ไข structured addons (อาหารเช้า, เตียงเสริมรายคืน, early/late) ผ่านระบบ addon ปกติได้
- **มติ Owner (2026-11-10):**
  1. เพิ่มโหมดที่ 3 ใน `updateRoom`: เมื่อ BR มีสถานะ `checked_in` (container confirmed) อนุญาตให้แก้ไข structured addons กลางพักได้
  2. **Role & Permission:** สิทธิ์เป็นของ **admin หรือ staff เท่านั้น** (ตาม precedent งาน front desk) — เจ้าของบิล (regular user) หรือบทบาทอื่นที่ไม่ใช่ admin/staff จะได้ `403`
  3. **Field allow-list:** รับเฉพาะคีย์ `addons` และ `extra_beds` (legacy alias) เท่านั้น หากมีฟิลด์โครงสร้างห้อง/วันที่ (`room_type_id`, `check_in`, `check_out`, `guests`, `bed_preference`, `billing_address`, `billing_comment`) ปนมาจะโยน `422` ("ห้องเข้าพักแล้วรับเฉพาะการเพิ่ม/แก้ addon เท่านั้นค่ะ 🏨")
  4. **Skip logic ที่ผูกกับประเภทห้อง/วันที่:** ข้าม guests max cap check, shapeChanged/availability re-check, upgrade-only releaseRoom logic และ StatusChangeLog audit note
  5. **Distinct from REQ-044 `additional_charges`:** แตกต่างจาก `additional_charges` ที่เป็น free-text ledger สำหรับค่าเสียหาย/ค่าเช่าสิ่งของ (design คงเดิมไม่แตะ) — โหมดนี้จัดการ structured addons ผ่านตาราง `addons` โดยตรง เพื่อให้รายงานอาหารเช้า (housekeeping/reports) และ snapshot ตัวเลขยังถูกต้องตามระบบ
  6. **Endpoint scope:** อนุญาตเฉพาะ per-room endpoint (`PUT /bookings/{bookingId}/rooms/{bookingRoomId}`) เท่านั้น — batch update (`PUT /bookings/{bookingId}/rooms`) คง draft-only เหมือนเดิม
  7. **Financial & Checkout consequence:** ส่วนต่างคำนวณผ่าน `DiscountService::reprice($locked)` และไหลเข้า `outstanding_amount` ตามปกติ (keep postPayment envelope: previous_total_amount, surcharge_amount, payment_type, deposit_amount, paid_amount, outstanding_amount) · หากมีการเพิ่ม addon จนเกิดยอดค้างชำระ `is_paid` จะถูกรีเซ็ตเป็น `false` และ front-desk check-out จะถูก reject `400` ("ยังมีรายการค้างชำระอยู่...") จนกว่าจะรับชำระผ่าน `POST /front-desk/{bookingId}/payment` (`recordPayment`) ครบถ้วน
  8. **Invariants คงเดิม:** BR `checked_out` / `no_show` ยังคงได้ `422` · downgrade guard ป้องกันยอดใหม่ต่ำกว่าเงินที่เข้า ledger (no refunds) · `lockForUpdate` กัน race conditions
- **Tests:** `tests/Feature/BookingCheckedInAddonTest.php` ใหม่ 10 เคส (staff add breakfast 200, admin extra bed by night tonight 500, owner 403 / unauthenticated 401, shape fields mixed 422, checked_out/no_show 422, fully-paid remove breakfast 422 downgrade guard, deposit reduce addon shrinking outstanding, integration front-desk checkout reject 400 → recordPayment → checkout 200, walk-in no addon row creates row, early_hours > 7 validation 422) + อัปเดต `BookingSurchargeAfterPaymentTest::test_checked_in_room_is_blocked`

## ✂️ Split-upgrade (แบ่งครึ่งช่วงพัก — **pure same-tier**) — 2026-11-11 · refactor วันเดียวกับ ship (wayfinder/mid-stay-split-upgrade → **tier-endpoints-v2**)

- **Context & Motivation:** แขกต้องการ**แบ่งช่วงพักเป็นสองช่วง** — `POST /api/v1/front-desk/{bookingId}/rooms/{bookingRoomId}/split-upgrade` (`FrontDeskController::splitUpgrade`) แบ่ง BR เป็น **BR-1** (ตัด `check_out` ถึง `split_date`) + **BR-2** ครึ่งหลัง · ⚠️ **v2 refactor (2026-11-11, map `tier-endpoints-v2`):** เดิม v1 คือ "split ขึ้น tier" (`room_type_id` + `price_per_night` + upgrade-only + pre-flight) — owner ตัดสิน refactor เป็น **pure same-tier** ในวันเดียวกับ ship (v1 lived ~ชั่วโมง) · **การเปลี่ยน tier ย้ายไป tier-change family** (หัวข้อถัดไป) · สาเหตุ owner: split ควรเป็นเรื่อง "แบ่งช่วง" ล้วน ส่วน tier ใช้ endpoint จัด tier โดยตรง
- **มติล็อก v1 11 ข้อ — 🔄 ข้อ 5/9/11 ถูก supersede ด้วยมติ v2 (ระบุที่ตัว) ที่เหลือยังจริง:**
  1. **Scope:** container `confirmed` หรือ `draft` · ภายใต้บิล `confirmed` → BR `checked_in|confirmed` · ภายใต้บิล `draft` → BR `draft` (BR-2 mirror)
  2. **split_date:** `(check_in, check_out)` เคร่งครัด (ครึ่งละ ≥ 1 คืน) + ≥ วันนี้ tz Asia/Bangkok (`BookingRule::TIMEZONE` — ห้าม `today()` เปล่า)
  3. **พิธี Manual:** BR-2 สร้าง `draft` แล้วบิล confirmed เรียก `transitionStatus('confirmed')` (audit machine row) · ไม่ auto เช็คอิน/เอาท์ ไม่แตะห้องกายภาพ
  4. ~~Money guard airtight~~ → 🔄 **v2 invariant: total คงเดิมเป๊ะ** (ด้านล่าง)
  5. ~~สัญญาสัดส่วน + manual ครึ่งหลัง + upgrade-only + pre-flight~~ → 🔄 **v2: pure same-tier** (ด้านล่าง)
  6. **ส่วนลด:** บิลมี `discount_code`/redemption (held/used) → 422
  7. **Addon carry + re-slice:** breakfast คัดลอก · `extra_beds_by_night` แบ่ง map (validate `max_extra_beds` — tier เดิมตั้งแต่ v2 เพราะ same-tier) · `early_hours` คง BR-1 · `late_hours` ย้าย BR-2
  8. **ห้อง BR-2 จัดทันที** — ✂️ **superseded ด้วย v3 (2026-12-04 — ดู bullet "v3" ด้านล่าง: BR-2 ใช้ห้องเดิมเป็น default)** · ~~v2:~~ BR-1 **มี** room → BR-2 ต้องได้**เลขใหม่ต่างเดิม** type เดียวกัน: pin (ตรวจ ≠ ห้อง BR-1 **ก่อน** type → status → maintenance → holdingSlot ตามลำดับ) หรือ auto-allocate **exclude ห้อง BR-1** (param ใหม่ `RoomAllocator::allocate(..., array $excludeRoomIds = [])` — backward compatible) · BR-1 **ไม่มี** room → pin ปกติ / ไม่ pin → `room_id = null` ไม่ allocate
  9. ~~ราคา one-shot (float)~~ → 🔄 **v2 เลิก apply กับ split** — total คงเดิมจาก invariant จึงไม่มี float เรื่องราคา split อีก (**ยังจริงกับ tier-change family** — reprice จากเรทวันนี้ ดูหัวข้อถัดไป)
  10. **Override map แบบ pin ทุก BR** (BR อื่น freeze) — คงเดิม
  11. ~~guests-cap-vs-tier~~ → 🔄 **เลิกมีใน split** (tier เดียวกัน — แขกชุดเดิมผ่านแน่นอน)
- **v2 contract + ราคา (มติ v2 ข้อ 5):** Request = `split_date` + `room_id` (optional pin) + `notes` · **ส่ง `room_type_id`/`price_per_night` → 422 ชี้ PUT โหมด 2 / change-room** (ตรวจก่อน validate อื่น) · สูตร: `br1 = intdiv(room_amount₀ × n₁, n₀)`, `br2 = a₀ − br1` → **total ทั้งบิลคงเดิมเป๊ะ surcharge = 0** · **guard invariant:** total หลัง split ≠ ก่อน → throw (rollback) กัน drift อนาคต · envelope `surcharge_amount` = 0 เสมอ, `split_summary` ไม่มี room_type_id/price_per_night
- **✂️ v3 — BR-2 ใช้ห้องเดิม + พักต่อเนื่อง (2026-12-04, owner — แทนมติข้อ 8):**
  - **Motivation:** v2 บังคับ BR-2 ได้เลขห้องใหม่ tier เดิม → flow เปลี่ยน tier ครึ่งหลัง (split → change-room) ต้องมีห้อง tier เดิมว่างเพิ่มอีก 1 ห้องเป็น "ที่พักชั่วคราว" · tier เดิมเต็มพอดี = split 422 ทั้งที่ห้องของแขกเองว่างครึ่งหลังอยู่แล้ว (BR-1 ถูกตัด check_out) และ tier ปลายทางว่าง → ตัน
  - **มติ:** BR-1 มีห้อง + ไม่ pin (หรือ pin ห้องเดิม) → **BR-2 = ห้องเดียวกับ BR-1** · ข้ามตรวจสถานะบอร์ดเฉพาะห้องเดิม (occupied จากแขกคนเดิม) · ยังตรวจ maintenance period ทับครึ่งหลัง + overlap (ผ่านเสมอเพราะ half-open) · pin ห้องอื่น = ตรวจ type → status → maintenance → overlap ตามเดิม · BR-1 ไม่มีห้อง = เดิม · **ไม่เรียก `RoomAllocator` แล้ว** → param `excludeRoomIds` ถูกลบออกจาก `allocate()`/`loadRoomPool()` · **breaking:** ไม่ส่ง `room_id` เดิมได้ห้องใหม่ ตอนนี้ได้ห้องเดิม (patch note `docs/api_patches/2026-12-04-split-same-room.md`)
  - **กฎ "พักต่อเนื่อง"** (ปิดจุดตันที่ v3 สร้าง: เช็คเอาท์ BR-1 → ห้อง `checkout_makeup` แล้ว `checkout_makeup → occupied` ไม่มีใน state machine ของ Room → เช็คอิน BR-2 ห้องเดิม 422): เงื่อนไข = บิลเดียวกัน + `room_id` เดียวกัน + `BR-1.check_out == BR-2.check_in` — helper `BookingRoom::continuationSuccessor()` (สถานะ draft|confirmed|checked_in) / `continuationPredecessor()` (checked_in|checked_out) · `checkOutRoom`: มี successor → ห้องคง `occupied` ไม่สร้าง housekeeping task + response `room_updates[0].stay_continues` · `checkInRoom`: ห้อง `occupied` + มี predecessor → ข้าม `transitionStatusTo` (ลำดับสลับ in-ก่อน-out ก็ผ่าน) · **ไม่แก้ state machine ของ Room** (occupied→occupied ยังไม่อนุญาตทั่วไป) · ข้อจำกัดที่ยอมรับ: BR-2 no-show หลังเช็คเอาท์ BR-1 → ห้องค้าง occupied ต้องปรับบอร์ดมือ
  - **Tests:** `FrontDeskSplitUpgradeTest` re-target 4 เคส (pin ห้องเดิม → 200 · default ห้องเดิม · maintenance ห้องเดิม → 422 rollback · rollback ด้วยห้อง pin ไม่พร้อม) + ใหม่ 3 เคส (พักต่อเนื่อง out→in→out ปิดบิล · ลำดับสลับ in ก่อน out · split ห้องเดิม → change-room BR-2 tier ใหม่ → เช็คเอาท์ BR-1 พิธีปกติ) = 33 เคส · suite เต็ม **1159 passed (5,074 assertions)**
- **Deviation (v2 ลบ 2 จุดเดิม):** ~~money guard เทียบส่วนค่าห้อง~~ และ ~~ledger guard overpay-safe~~ ถูกแทนด้วย invariant (total คงที่ = ไม่มีทางลด/เกิน ledger) · คงอยู่: override pin ทุก BR, catch `\Throwable` rollback, `allocate()` ต้อง `new \Illuminate\Database\Eloquent\Collection` (ห้าม `collect()`/`hydrate()`)
- **Pre-merge bug fixes v1 (test-driven — คงจดไว้เป็นบทเรียน):** (1) `collect()` → TypeError หลุด `catch (\Exception)` ทิ้ง transaction เปิด → แก้ Eloquent Collection + `catch (\Throwable)` (2) `late_hours` capture ก่อน `update(['late_hours' => 0])` (3) ledger guard overpay-safe (ถอดไปแล้วใน v2 แต่ pattern ยังใช้ในโหมด 3 checked_in)
- **Tests:** `FrontDeskSplitUpgradeTest` 30 เคส (re-target pure: field ตัด → 422, invariant total + surcharge 0, pin ซ้ำ 422 / pin ผิด type 422 **ก่อนเช็คอื่น**, BR-2 null เมื่อ BR-1 ไม่มีห้อง, composition split → change-room บน BR-1, สถานะ gate/ส่วนลด/rollback/audit/repeat/deferred/multi-room freeze/addon re-slice) · part of **917 tests / 3,861 assertions เขียวหมด** (2026-11-11)

## 🔀 Tier-change family v2 (เปลี่ยน tier + ย้ายห้อง — PUT โหมด 2 + change-room) — 2026-11-11 (wayfinder/tier-endpoints-v2)

- **Context & Motivation:** owner redesign หลัง ship split v1 — แยกความสามารถชัดตามกายภาพ (เลขห้องผูก room_type ตายตัว → เปลี่ยน tier บน BR ที่มีห้อง = ต้องย้ายห้องเสมอ): **เปลี่ยน tier โดยไม่มีเลขห้อง → PUT BR โหมด 2** · **BR มีเลขห้อง (ย้าย/tier ควบ) → change-room** · split คงไว้เฉพาะแบ่งช่วง same-tier · รองรับ 3 scope ที่ owner ขอ: ทำได้ทั้งบน BR `confirmed` และ `checked_in` · **มติ v2 7 ข้อ ห้าม re-litigate** (รายละเอียด map `tier-endpoints-v2` — tracked)
- **มติ v2 ที่แก้พฤติกรรมระบบ (supersede มติ #5/#11 เดิมของ split):**
  1. **Downgrade อนุญาต + ไม่คืนเงิน:** total ลดได้ · `outstanding = max(0, total + charges − paid)` · **`Booking::syncIsPaid()` recompute** (paid ≥ total+charges → true — กลับ true ได้หลังลดยอด) · **ledger-guard 422 "ลดยอดต่ำกว่า paid" ถอดออกจาก tier-change ทั้งสอง endpoint** (โหมด 3 checked_in addon-only ยังคง guard เดิม) · `surcharge_amount` ติดลบได้ · ไม่มี refund จริงยังยืน
  2. **Manual `price_per_night` admin + staff กรอกได้** บน mode 2 และ change-room (เดิม admin-only) — ไม่กรอก = computed `GlobalRate::getEffectiveDailyRate` ของเจ้าของบิล
  3. **PUT BR โหมด 2 (บิล paid|confirmed + BR confirmed):** เปิด role **admin + staff** (เดิม admin-only — โหมด 3 ไม่แตะ) · **scope เฉพาะ BR `room_id = null`** — มี room_id → 422 ชี้ change-room (**breaking**: capability releaseRoom เดิมหายจาก mode 2) · param `room_id` → 422 · `room_type_id` ขึ้น/ลงได้ · guests cap reword (บอกทางแก้ — แก้ guests ใน payload เดียวกันได้) · `extra_beds_by_night` รายคืน ≤ `max_extra_beds` tier ใหม่ · audit note direction + ราคาเดิม→ใหม่
  4. **change-room gate ขยาย + ceremony แยก:** BR ที่มี `room_id` — `checked_in` (บิล confirmed) หรือ `confirmed`/`draft` (บิล paid|confirmed) · **housekeeping ceremony เฉพาะ `checked_in`** (ห้องเก่า dirty + task, ห้องใหม่ occupied) · **confirmed/draft = re-point `room_id`/`room_type_id` ล้วน** ไม่แตะห้องกายภาพ ไม่สร้าง task · manual price + เงินมติ ข้อ 1 · audit "ย้ายห้องก่อนเช็คอิน (pre-checkin move)"
  5. **Split pure same-tier** — ดูหัวข้อ ✂️
  6. **Coverage matrix:** split = BR confirmed|checked_in · เปลี่ยน tier: BR ไม่มีห้อง → mode 2 / BR มีห้อง → change-room · ย้ายห้อง → change-room · บิล draft คง PUT โหมด 1 · ✂️ (v3 04/12/26) เปลี่ยน tier **ครึ่งหลัง** = split (BR-2 ห้องเดิม) → change-room บน BR-2
  7. **Amendment (หลัง review):** change-room gate รวม BR **`draft` ที่มี room_id** (T-2 auto-assign จัดห้องแล้ว BR ยัง draft — โครงสร้างจริง: BR ก่อนเช็คอิน = draft เสมอ, draft→confirmed เป็น transient ตอน check-in/mark-no-show เท่านั้น) — ปิด dead-end: ไม่งั้น BR draft+room ตี 422 ทั้ง mode 2 และ change-room · พฤติกรรมเหมือน confirmed ทุกอย่าง (re-point ล้วน)
- **⚠️ ราคา tier-change เป็น reprice-ทั้งบิลจากเรทวันนี้ (float มติ #9 เดิมยังจริงที่นี่):** manual price pin เฉพาะ BR ที่แก้ — BR อื่น reprice จาก global_rates วันนี้ → ยอดรวมเปลี่ยนได้แม้แตะเฉพาะห้องเดียว (บิล split เดิม: ราคาสัญญาตอน split ไม่รอด reprice ครั้งถัด) — front desk ต้องตรวจ surcharge envelope หลัง tier-change ทุกครั้ง
- **Tests:** `TierChangeFamilyTest` ใหม่ 12 เคส (mode 2: staff role, manual price, downgrade+clamp+is_paid true, 422 ชี้ change-room ทั้ง BR/param, guests/extra_beds cap, group reprice · change-room: manual price, downgrade, confirmed ย้ายไม่แตะห้อง, checked_in ceremony, maintenance+overlap) + `ChangeRoomTest` re-target gate (draft+room → 200 / draft ไม่มีห้อง → 422 / no_show, checked_out → 422) + `BookingSurchargeAfterPaymentTest` re-target (downgrade allowed + is_paid true, upgrade ชี้ change-room) + split suite 30 — **รวม 917 tests / 3,861 assertions เขียวหมด** · commits: implement `bd898af` + split `1cae64a` + amendment `b8bf90d` + tests `de2e878`
- **🍳 Amendment — addon-only carve-out บนห้อง assign แล้ว (2026-11-19, owner-approved):** มติ v2 ข้อ 3 ("mode 2 scope เฉพาะ BR `room_id = null`") **คงอยู่ไม่เปลี่ยน** สำหรับ shape/tier fields — แต่เพิ่มข้อยกเว้นใน guard ของ `BookingController::updateRoom`: payload ที่ **validated keys ⊆ `['addons', 'extra_beds']`** ผ่าน guard ห้อง assign แล้วได้ แม้ `room_id ≠ null` · **Motivation:** เดิมบิล paid/confirmed + BR confirmed มีเลขห้องแล้วก่อนเช็คอิน ยิง PUT ด้วย payload ใด ๆ → 422 ทั้งหมด แล้ว `change-room` ก็ไม่รับ `addons` (บังคับ `room_id` ใหม่) → addon (early check-in / late check-out / breakfast / เตียงเสริม) แก้ไม่ได้ทุกทางบน row นี้ — เทียบเคียงโหมด 3 (checked_in addon-only) ที่เปิดไว้แล้ว · **เงื่อนไขคงเดิมทั้งหมด:** admin/staff เท่านั้น (owner 403) · param `room_id` แถมใน request addon-only ยัง 422 · ปน shape field เข้ามา (room_type_id/วันที่/guests/bed_preference/billing_*/price_per_night/apply_new_rate) = ไม่นับ addon-only → 422 เดิม (ข้อความเติม "(รับเฉพาะ addon เท่านั้น)") · cap เตียงรายคืน ≤ `max_extra_beds` tier ปัจจุบัน · **pricing:** keep-price override ครอบทั้งบิล → surcharge = ส่วน addon ล้วน + `syncIsPaid()` recompute (surcharge ทำ paid ไม่ครอบ → is_paid false ได้) · **audit note** แยกป้าย `addon-only (surcharge) · price X → X บาท` จาก `change-tier (...)` (ตรวจ `$isAddonOnly && ! $typeChanged`) · batch `PUT /bookings/{id}/rooms` ไม่แตะ (draft-only อยู่แล้ว) · **Tests:** `TierChangeFamilyTest` +5 (addon-only ผ่าน + surcharge 600 + note ป้าย addon-only + room_id/tier/room_amount ไม่แตะ, ปน room_type_id → 422, แถม param room_id → 422, owner → 403, extra_beds เกิน cap → 422) · suite เต็ม **1002 passed (4,324 assertions)** · patch note `docs/api_patches/2026-11-19-addon-only-carveout-assigned-room.md`
- **🗓️ Fix — pre-checkin change-room ไม่ดูสถานะบอร์ดห้องปลายทาง (2026-11-26):** guard `ห้องใหม่ ∈ available|prep_checkin|dirty` ใน `RoomMoveController::changeRoom` เดิมตรวจ**ทุก**กรณี → ย้ายล่วงหน้า (BR `confirmed`/`draft`) เข้าห้องที่ "วันนี้" `occupied`/`checkout_makeup` โดน 422 แม้ช่วงพักในอนาคตไม่ทับกัน (frontend timeline `isOverlapping` ผ่าน แต่ server ปัด) · **แก้:** gate guard นี้เฉพาะ `$isInStay` (BR `checked_in` — ต้อง transition ห้องใหม่ → occupied ทันที) · pre-checkin = re-point ล้วนตามมติ v2 ข้อ 4 สถานะบอร์ดปัจจุบันไม่เกี่ยวกับช่วงพักอนาคต — กันซ้อนด้วย overlap guard (`holdingSlot`) + maintenance period เดิม · ความพร้อมห้องจริงตรวจซ้ำตอนเช็คอิน (`transitionStatusTo('occupied')`) · **Tests:** `ChangeRoomTest` +2 (BR confirmed/draft × ห้อง occupied/checkout_makeup ที่แขกปัจจุบันออกก่อนวันเข้าพัก → 200 ห้องไม่ถูกแตะ · ห้อง occupied ที่แขกพักทับช่วง → 422 ทับช่วงเข้าพัก) · in-stay reject เดิม (`test_change_room_rejects_room_not_ready_for_checkin`) ยังเขียว

## ✅ Scrutinize: API Route Hygiene (2026-11-11 — wayfinder/api-route-hygiene)

- **Context & Motivation:** owner สั่ง scrutinize `routes/api.php` — "ระเบียบเส้น api ค่อนข้างเละ และหน้าที่ทับซ้อนกันเยอะ" · trace ครบทุก overlap สรุป: **route matching ถูกต้องทุกเส้น ไม่มี privilege hole** — ความเละที่แท้คือ (1) zombie endpoint ยัง mount พร้อมคอมเมนต์หลอก (2) module เดียวกระจายหลายกลุ่ม (3) doc drift ทำให้ "ดูทับซ้อน" — แก้แบบ zero-URL-change ตามมติ owner (grill 5 ข้อ) · map เปิดใหม่ tracked: `wayfinder/api-route-hygiene/` (tickets ค้าง 4 ใบ)
- **มติที่ล็อกแล้ว (ห้าม re-litigate):**
  1. **ลบ `POST /payments` + `PaymentController::requestPayment()`** — 410 tombstone (FROZEN 2026-11-03) ที่คอมเมนต์ route "สร้างรายการชำระ" หลอกผู้อ่าน · tests ไม่มีใครอ้าง (ยิงแต่ webhook)
  2. **คง `POST /payment/webhook` (410) ไว้** เป็น contract รอ payment gateway — blocker #4 (HMAC) ยังค้าง · 404 สื่อสารแย่กว่า 410
  3. **ยุบ front-desk 3 กลุ่ม → 1 กลุ่ม `role:admin,staff`** zero-URL-change — walk-in/mark-no-show (admin-only เดิมอยู่กลุ่ม role:admin) ใช้ `->middleware('role:admin')` รายเส้น · CheckRole ตรวจต่อ layer → staff โดน 403 ที่ชั้นสอง พฤติกรรมเดิมเป๊ะ · evidence ย้ายเข้ากลุ่มเดียวกัน (route:list ยืนยัน 9 เส้นครบ)
  4. **ปิด 500 leak 2 จุด** — `BookingController::updateStatus` + `RoomController::updateRoomStatus` (เดิม catch-all คืน `$e->getMessage()` ดิบ ขัดคอนเวนชัน AGENTS.md) → relay เฉพาะ 4xx domain error (transitionStatus โยน 422) · 5xx → generic message + `Log::error()` เดิม
  5. **แก้ doc drift ใน AGENTS.md:** Room states 7→5 (maintenance/reserved_closed ถูกถอดตั้งแต่ 24/09/26 — ⚠️ `PUT /rooms/{id}/status` เป็นสถานะ board ล้วน **ไม่มีผลต่อการขาย** availability/allocator มอง `room_state_periods` + `holdingSlot()` อย่างเดียว พิสูจน์จาก `RoomAllocator::loadRoomPool` ไม่กรอง `rooms.status`) + แก้ bullet discounts (`GET /discounts/{code}` = any-authenticated dual behavior ตั้งใจ ไม่ใช่ role:admin — ปิดข้อสงสัย privilege ไม่มีการแก้ route)
  6. **เลื่อน breaking 2 ชิ้นเป็น tickets 03/04:** unify `PUT /bookings/update/{id}` (verb-in-path/ไม่มี where-uuid/throttle) + unify evidence addressing (`booking-rooms/{id}` ต่างแบบ nested พี่น้อง) — ต้อง api_patches + ประสาน frontend
- **แก้คอมเมนต์เท็จ (จดเป็นบทเรียน):** คอมเมนต์เดิมบอก "วาง route PUT /bookings/{id} ก่อน /bookings/update/{id} ไม่ให้ชน" — ไม่จริง literal segment `update` กับ `{id}`+where-uuid ไม่มีทางจับคู่ชนกัน ลำดับไม่มีผล
- **Nit ค้าง (ยังไม่แก้ — พฤติกรรม-visible ต้องมติ):** `UpdateRoomRequest` รับ field ที่ controller ไม่ใช้ (room_type_id/room_number/builtin_extra_beds) + enum ปน case (`prep_checkIn`, `Occupied` พึ่ง strtolower) · throttle parity บน admin group ไม่สม่ำเสมอ (precedent เดิม)
- **Cross-check กับฝั่ง frontend (2026-11-11 · api_pages README reverse index, snapshot 2026-11-06):** ยืนยันมติทั้ง 6 ข้อ — frontend **ไม่เคยเรียก `POST /payments` เลย** (ลบแล้วปลอดภัยสุด) · `PUT /bookings/update/{id}` caller จุดเดียว (`admin-confirm-bookings`) · **evidence endpoint ไม่ปรากฏ caller** → ticket 04 อาจไม่ต้องประสาน frontend (รอ grep frontend ยืนยันก่อนลงมือ) · `POST /front-desk/{id}/payment` เลิกเรียกตั้งแต่ 06/11 (Collect ย้ายไป `POST /bookings/{id}/confirm` deferred admin instant-verify) — คงเส้นไว้เป็น contract เงินสด/charges · 🚧 frontend 5 หน้ายังยิง `/mock/availability-ranges` (prod-gated OFF — เส้นจริง `/availability-ranges` รออยู่ ตาม DELETION PLAN ของ MockController) · ⚠️ `housekeeping.ts` เตรียม `GET /dashboard/cleaning-tasks` ที่ backend ไม่มีจริง (backend = `/dashboard/tasks`) — จะ 404 เมื่อหน้า Housekeeping เลิกใช้ mock (แจ้ง frontend แก้ function ก่อน wire)

## ✅ Controller split — tickets 01–02 (2026-11-11 — api-route-hygiene, move-only)

- **Context:** debt 2 ใบแรกของ map `wayfinder/api-route-hygiene` — BookingController 2,393 บรรทัด (14 public + 7 helpers, กระจาย 4 middleware blocks) และ FrontDeskController 1,500 บรรทัด (9 methods ครอบ 3 domain) — split **move-only ล้วน** URL/verb/middleware/response คงเดิมทุกเส้น · dispatch **antigravity (gemini-3.8-flash) ×2 คู่ขนาน** ผ่าน hub ใน worktree แยก (`.worktree/split-booking-controller` / `.worktree/split-front-desk-controller`) — orchestrator lock decision กับ owner → สั่งงาน → monitor → review → merge
- **มติ owner lock (2026-11-11 — ห้าม re-litigate):** ตั๋ว 01 = Option A 3-way ตาม audience + `autoAssignRooms` **แยก** `BookingAssignmentController` (สะท้อน admin+staff ต่างจาก admin) · ตั๋ว 02 = Option A 3-way ตาม domain (FrontDesk/RoomMove/CheckinEvidence) + `handleCatch` **duplicate ตาม precedent `stripGuestFields`** (ไม่สร้าง trait) + evidence แยกคลาสใน branch เดียวกัน (ticket 04 ค่อยแตะ URL) · `updateStatus` move-only URL คงเดิม (unify = ticket 03 แยก branch) · nit `UpdateRoomRequest` คงเลื่อน ticket 03
- **Controller inventory ใหม่ (6 ตัวเกี่ยวข้อง):**
  1. `BookingController` (owner — คงชื่อ): 10 methods lifecycle/read/discount-code + helpers `applyUserFilter`/`applyDateFilter`/`applyRoomTypeFilter`/`sellableCapacity`/`stripGuestFields`/`reconcileDiscount` — **chokepoint cluster คงอยู่คลาสเดียว** ไม่มี trait
  2. `BookingManagementController` (admin — ใหม่): `updateStatus` · `updateBookingPayment` · `statusLogs` + `assertUpdatePaymentGroupGuards`
  3. `BookingAssignmentController` (admin+staff — ใหม่): `autoAssignRooms` (จับคู่ RoomAllocator + AssignRooms tests)
  4. `FrontDeskController` (admin+staff — คงชื่อ): `walkIn` · `checkInRoom` · `checkOutRoom` · `markNoShow` · `recordPayment` + `stripGuestFields` + `handleCatch` (5 callers)
  5. `RoomMoveController` (🚪 tier-change family — ใหม่): `changeRoom` · `splitUpgrade` (ย้ายทั้ง method ~423 บรรทัดตรง ๆ) + **handleCatch copy** (changeRoom เรียกใช้)
  6. `CheckinEvidenceController` (🪪 — ใหม่): `uploadEvidence` · `getEvidences` (ไม่ใช้ handleCatch — จัด error เอง) · URL `booking-rooms/{id}/evidence` ยังคงเดิม รอ ticket 04
- **routes/api.php:** เปลี่ยนแค่ `use` (2 บรรทัด/branch) + FQCN swap 4 เส้น/branch — รวม 8 action swap จาก `BookingController`/`FrontDeskController` เดิม
- **การพิสูจน์ของ orchestrator review (ไม่เชื่อ report agent — วัดเองทุกชั้น):** baseline ก่อน dispatch = **916 tests / 3,860 assertions** เขียวทั้ง 2 worktree (⚠️ suite จริงคือ **916** ไม่ใช่ 917 เพราะ PaymentTest รวม 2 test 410-tombstone เป็น 1 pin ใหม่ตอน zero-risk commit `d51e9be`) · หลังงาน agent: suite 916/3,860 เท่าเดิมทั้ง 2 branch + `pint --dirty` PASS · **route-parity:** `route:list --json` เทียบ baseline = 113→113 เส้น, URL+verb **IDENTICAL**, action swap เป๊ะ 4/branch · **line-multiset fidelity** (เทียบทุกบรรทัด old vs union ใหม่): ตั๋ว 01 ต่างแค่ boilerplate (php/namespace/use สำเนา×3/class braces) — ตรวจเจอ tombstone comment 2 บรรทัด (`lookupBooking ถูกลบแล้ว` + `showById`) หลุดตอนย้าย autoAssignRooms → orchestrator restore + commit `1ec1cf9` · ตั๋ว 02 ต่างแค่ handleCatch duplicate (byte-identical ทุกบรรทัด) + boilerplate — สะอาด 100% · acceptance gate บน dev หลัง merge: pint PASS + suite 916/3,860 + route-parity 113 identical / swaps 8
- **Commits:** agent ตั๋ว 01 = `346433e` (+ review fix `1ec1cf9`) บน `feature/split-booking-controller` · agent ตั๋ว 02 = `310646e` บน `feature/split-front-desk-controller` · merge dev = `d45bc65` + `ec04fb4` (conflict เดียว: import block เก็บทั้ง 2 use เรียงตัวอักษร) · **0 test edits** ตาม acceptance · ไม่ต้องมี api_patches — move-only ไม่แตะ URL (patch note เกิดตอน tickets 03/04 เท่านั้น)

## 📅 Unify booking update route — ticket 03 (2026-11-11 — api-route-hygiene, breaking URL-level)

- **Context & Motivation:** แก้หนี้ verb-in-path `PUT /bookings/update/{id}` (routes/api.php:200 → `BookingManagementController::updateStatus`) — รวมเส้นเข้า REST subresource convention เดียวกับ `GET /bookings/{id}/status-logs` เป็น `PUT /bookings/{id}/status`
- **มติ LOCK แล้ว (owner-approved):**
  1. ทางเลือก (a): ย้ายเป็น `PUT /bookings/{id}/status` + ถอดเส้นเก่าทิ้งทันที (ไม่ทิ้ง tombstone — ยิงเส้นเก่าได้ 404)
  2. ใส่ `where('id', '[0-9a-f\-]{36}')` ให้ `{id}` ของเส้นใหม่ วางคู่กับ `status-logs`
  3. ไม่เพิ่ม throttle (คงพฤติกรรมเดิม)
  4. `updateStatus` รับ `Request` มือเปล่าคงเดิม (move-pure ไม่ formalize เป็น FormRequest)
  5. 🪶 Rider: เพิ่ม where-uuid `[0-9a-f\-]{36}` ให้ `PUT /bookings/{bookingId}/assign-rooms` ด้วย (non-uuid → router 404, uuid behavior คงเดิม)
- **Patch note:** ออก `docs/api_patches/2026-11-11-unify-booking-update-route.md` ครอบคลุม error matrix + migration guide สำหรับ frontend หน้า `admin-confirm-bookings` (caller จุดเดียวตาม snapshot 2026-11-06 — frontend repo ไม่อยู่บนเครื่อง grep สดไม่ได้ จด limitation ใน patch note)
- **Tests & Verification:**
  - อัปเดต tests 4 ไฟล์ (`BookingTest`, `BookingPaymentTypeTest`, `AssignRoomsIncludeReservedTest`, `RouteProtectionTest`)
  - เพิ่ม probe test เช็ค router 404 สำหรับ non-uuid และตรวจสอบ error matrix (`BookingTest`, `RouteProtectionTest`, `BookingAutoAssignRoomsTest`)
  - Suite baseline 916 → **921 passed (3,866 assertions)** + `vendor/bin/pint --dirty` PASS (orchestrator วัดเองบน worktree)
- อัปเดต doc refs ครบ: `docs/api_guide.md` + Postman collection + cline.md + AGENTS.md

## 🪪 Unify Evidence Addressing — ticket 04 (2026-11-11 — api-route-hygiene, breaking URL)

- **Context:** ย้าย `POST /front-desk/booking-rooms/{id}/evidence` และ `GET /front-desk/booking-rooms/{id}/evidence` ให้เป็น nested addressing รูปแบบเดียวกับพี่น้องใน prefix `front-desk` (`check-in`, `check-out`, `change-room`, `split-upgrade`) ได้แก่ `/front-desk/{bookingId}/rooms/{bookingRoomId}/evidence`
- **มติ owner lock (2026-11-11 — ห้าม re-litigate):**
  1. ทางเลือก (a): ย้าย address เป็น nested + ถอดเส้นเดิมทิ้งทันที (ไม่ทิ้ง tombstone)
  2. Constraint router: ใช้ `whereUuid(['bookingId', 'bookingRoomId'])` คุมคู่
  3. Controller signature: `uploadEvidence(UploadCheckinEvidenceRequest $request, string $bookingId, string $bookingRoomId)` และ `getEvidences(Request $request, string $bookingId, string $bookingRoomId)`
  4. Lookup & Guard: `BookingRoom::where('id', $bookingRoomId)->where('booking_id', $bookingId)->firstOrFail()` → คืน **404 (ไม่ใช่ 403)** เมื่อ BR ไม่อยู่ใต้ booking นี้ เพื่อป้องกันการ enumerate และ tampering ข้ามบิล ตาม precedent ownership
  5. พฤติกรรมเดิมคงเป๊ะ 100%: 365-day retention ต่อ `app:cleanup-images` · RBAC `admin,staff` · signed URL 15 นาที + ownership check ต่อ `images.file` · `RequireJsonAccept` คุมตามปกติ (ไม่ exempt)
- **Frontend caller verification:** Reverse index snapshot 2026-11-06 (`api_pages README`): **zero caller** ของเส้น evidence ทั้ง POST/GET → ไม่ต้องประสาน frontend ล่วงหน้า (บันทึก limitation snapshot ไว้ใน patch note `docs/api_patches/2026-11-11-unify-evidence-addressing.md`)
- **Suite:** baseline 916 → **920 passed (3,868 assertions)** (เพิ่ม 4 tests: BR mismatch 404 ทั้ง POST/GET, non-uuid router 404, legacy flat route removal 404) + `vendor/bin/pint --dirty` PASS (orchestrator วัดเองบน worktree)

## 🖼️ Avatar (รูปโปรไฟล์) + 🔒 SSO email lock — Profile v2 (2026-11-11)

- **Context:** `PUT /profile` ล้าสมัย — (1) ไม่มี avatar (2) frontend ไม่รู้ว่าแก้ field ไหนได้ (docs เขียนแค่ name+password) และ owner ยืนยันกติกาใหม่: **email แก้ได้เฉพาะ password user — SSO (ku_sso/google) ห้ามแก้**
- **มติ LOCK แล้ว (owner-approved — ห้าม re-litigate):**
  1. **Avatar ใช้ images system เดิม ไม่ migration** — polymorphic `imageable_type = User::class` + `avatar(): MorphOne` บน User model · 1 user = 1 avatar เสมอ (อัปโหลดใหม่ = ลบ row/ไฟล์เก่าผ่าน hook `deleting` ของ Image)
  2. **Endpoints:** `POST /profile/avatar` (multipart field `file` — jpeg/png/jpg/webp ≤2MB, throttle `10,1`) + `DELETE /profile/avatar` (ไม่มี → 404) — any-authenticated ทุก role อยู่ใต้ group `auth:sanctum` คู่กับ `/me` + `/profile` · avatar เป็น multipart แยกจาก PUT /profile ที่เป็น JSON (แพทเทิร์นเดียวกับ evidence ticket 04)
  3. **Ownership ใน `ImageController::show`:** เพิ่ม case `User => $imageable->id` — **เจ้าของโปรไฟล์ + admin เท่านั้น** คนอื่น 403 (fail-closed คงเดิม) · ⚠️ test fail-closed เดิม (`ImageTest::test_signed_url_denies_unknown_imageable_type_for_non_admin`) เคยใช้ `User::class` เป็น unknown type — สลับเป็น `Room::class` แล้ว
  4. **Cleanup:** `app:cleanup-images` เพิ่ม folder `avatars` ใน disk sweep + orphan-row sweep 2e (User::class ที่ user หายไปแล้ว — defense-in-depth นอกเหนือจาก `User::deleting` hook ที่ลบ avatar ติดตาม user เสมอ)
  5. **🔒 SSO email lock:** `UpdateUserRequest` route-aware — profile route (ไม่มี route param `user`/`id`) + `auth_provider ≠ password` → rule `email = prohibited` → **422** พร้อมข้อความอธิบาย · เหตุผล: email เป็น identity anchor ที่ `KuSsoService`/`GoogleSsoService` ใช้ค้นหา account ตอน login (แก้แล้ว login ถัดไปหาไม่เจอ → สร้าง user ใหม่ซ้ำเป็นบัญชีแฝด) · **defense-in-depth ชั้น 2:** `updateProfile` unset `email` เมื่อ `auth_provider ≠ password` · **admin `PUT /users/{id}` แก้ได้เหมือนเดิม** (lock เฉพาะ /profile)
  6. **ไม่มี retention sweep สำหรับ avatar** — เป็นทรัพย์สินของ user จนกว่า user จะลบ/ถูกลบเอง
- **Gotcha ที่จับได้ตอนทดสอบ:** morphOne relation cache บน instance — `$user->avatar` ที่เคย lazy-load ได้ `null` จะถูก cache ค้าง (เจอเวลา actingAs ใช้ instance ซ้ำ) → controller/hook ใช้ **`$user->avatar()->first()`** (query ตรง) ไม่อ่าน property · ส่วน `/me` ใช้ `load('avatar')` (force re-fetch) จึงปลอดภัย
- **`GET /me`** เพิ่ม `->load('avatar')` → คืน `user.avatar` (Image JSON ซ่อน field ภายใน มี `url` signed สด) หรือ `null` · `PUT /profile` return `$user->fresh(['avatar'])` แทน model stale
- **Tests:** เพิ่ม `tests/Feature/AvatarTest.php` 11 เคส (upload/replace/validation 422/401/delete 404/me + hidden fields/ownership เจ้าของ-คนอื่น-admin/hook ลบติด user) + UserTest เพิ่ม 4 เคส SSO email lock (ku_sso+google ส่ง email เดิมตัวเองก็ 422 / แก้ field อื่นได้ / password user แก้ email ได้ / admin path ไม่โดน lock) — test เดิม `test_sso_user_profile_update_accepts_own_email_even_with_password_twin` ถูกแทนด้วยกฎใหม่ (SSO ส่ง email ไม่ได้เลยแล้ว)
- **Suite:** baseline 920 → **939 passed (3,935 assertions)** + `vendor/bin/pint --dirty` PASS · docs: `api_guide.md` อัปเดต /me + PUT /profile (field ครบ 6 + SSO lock) + section avatar 2 endpoint + images ownership rules

## 📅 Change dates (ย้ายชุดวันเข้าพัก — shift-only) — RoomMove family (2026-11-16)

- **Context:** บิล `paid|confirmed` ที่ผ่าน draft ไปแล้วไม่มีทางแก้วันเช็คอิน/เช็คเอาท์ — `PUT /bookings/{id}/rooms/{brId}` โหมด post-payment ปิด BR ที่มีเลขห้อง (422 ชี้ change-room) · `change-room` เปลี่ยนเลขห้องไม่ขยับวันที่ · `split-upgrade` แบ่งช่วง · `assign-rooms` จัดเฉพาะ BR ไร้ห้อง ไม่ปลดห้อง → owner สั่ง endpoint ใหม่ในตระกูล RoomMove
- **มติ owner LOCK (2026-11-16 — ห้าม re-litigate):**
  1. **Endpoint เฉพาะ "ย้ายชุดวันเข้าพัก" (shift-only):** `PUT /api/v1/front-desk/{bookingId}/rooms/{bookingRoomId}/dates` — จำนวนคืนชุดใหม่ต้องเท่าเดิมเป๊ะ (ไม่เท่า → 422 ชี้ PUT BR · เปลี่ยนจำนวนคืนหลังจ่าย = out-of-scope จนกว่า owner สั่งใหม่)
  2. **Gate:** container `paid|confirmed` · BR `confirmed` · **`room_id` nullable — ไม่บังคับมีห้อง** (มติรอบสองของ owner — เดิมวางไว้ "ต้องมีห้อง") · BR `draft` → 422 ชี้ PUT BR เดิม · BR `checked_in` → 422 (กลางพัก out-of-scope)
  3. **Body `check_in`+`check_out` required คู่ + `notes`** · param `room_id`/`room_type_id`/`price_per_night` → **422 param-cut** (single-intent ตาม precedent split v2) — เปลี่ยนห้องใช้ change-room · เปลี่ยน tier/ราคาใช้ PUT โหมด 2
  4. **Strict same-room เมื่อมีห้อง, ไม่ auto-allocate:** overlap ผ่าน `$room->bookingRooms()->where('booking_rooms.id','!=',$br->id)->holdingSlot()->where('check_in','<',$newOut)->where('check_out','>',$newIn)->exists()` (pattern changeRoom) + maintenance `RoomStatePeriod::overlapping(..., KIND_MAINTENANCE)` — **reserved ไม่บล็อก** (ธรรมเนียม change-room/split ฝั่ง admin+staff) · BR ไม่มีห้อง → ข้ามตรวจ (ไปจัดตอน assign-rooms)
  5. **วันที่:** `check_in ≥ วันนี้` (Asia/Bangkok — precedent split ไม่ใช้ min_advance_days) · ชุดใหม่ซ้ำชุดเดิม → 422 "ไม่มีอะไรให้ย้าย" · เพดานคืน inline ผ่าน `BookingRule::monthlyNightsCap()/monthlyMaxNights()` — staff ≥20 คืน 422 / ทุก role >90 คืน 422 (คงเขตแม้คืนไม่เปลี่ยน)
  6. **Addon `extra_beds_by_night` เลื่อน key ตาม delta = newIn − oldIn วัน คง qty เดิม** (คืนคงเดิมทั้งหมด จึงไม่มี key หลุดช่วง — ต่างจาก slice ของ split) · breakfast ×จำนวนคืนเดิม กับ early/late hours คงมูลค่าหลัง reprice
  7. **เงิน:** `DiscountService::reprice($locked)` ไม่มี override (caveat ตระกูล — reprice ทั้งบิลจากเรทวันนี้ ตรวจ envelope ทุกครั้ง) + `syncIsPaid()` (มติ v2 ข้อ 1 — ไม่มี ledger-guard 422, ระบบไม่คืนเงิน) · ส่วนต่างไหลเข้า `outstanding_amount` เก็บต่อผ่าน recordPayment
  8. **ไม่ transition สถานะใด** (มติตระกูล) — audit ผ่าน `StatusChangeLog` note row (entity_type `booking_room`, from=to=confirmed, note วันเดิม→ใหม่ + delta + ราคาเดิม→ใหม่) · lock `Booking` + `Room` (เมื่อมีห้อง) ด้วย `lockForUpdate()` กัน race
  9. Response 200: `booking_id, booking_room_id, room_number|null, old_check_in, old_check_out, check_in, check_out, nights, previous_total_amount, total_amount, surcharge_amount, paid_amount, outstanding_amount` · role 403 กระโดนที่ `CheckRole` middleware → body `{"error": ...}` ไม่มี key `status` (ต่างจาก 422 ของ controller)
- **Tests:** เพิ่ม `tests/Feature/RoomDatesChangeTest.php` 19 เคส (401 · 403 loop 5 roles · 404 ข้ามบิล · container draft/pending/verify_error · BR draft/checked_in · param-cut 3 แบบ · check_out ≤ check_in · คืนไม่เท่า · check_in อดีต · ชุดซ้ำเดิม · staff 20 คืน 422 🌙 · admin 91 คืน 422 🗓️ · overlap 422 + BR ไม่ถูกแตะ · maintenance 422 · happy admin มีห้องคงห้อง+audit+is_paid · happy ไม่มีห้อง · happy ย้ายย้อนเมื่อว่าง · happy admin 20 คืนเขต monthly intdiv(20×9000,30)=6000 · addon keys เลื่อน +7 คง qty + total 5900)
- **Suite:** baseline 939 → **958 passed (4,030 assertions)** + `vendor/bin/pint --dirty` PASS · docs: `api_guide.md` section ใหม่ใต้ Front Desk Operations + patch note `docs/api_patches/2026-11-16-room-dates-endpoint.md` (additive ไม่ breaking)

## 🎚️ Tier-change & Change-room default keep-price + `apply_new_rate` toggle (2026-11-16)

- **Context & Motivation:** เดิมหลังเปลี่ยน tier (`PUT /bookings/{id}/rooms/{brId}` โหมด 2) หรือย้ายห้อง (`POST /front-desk/{id}/rooms/{brId}/change-room`) ระบบจะ reprice ตามเรทห้องใหม่จาก `global_rates` ทันทีโดยอัตโนมัติ ทำให้อัปเกรดห้องให้แขกฟรีหน้าเคาน์เตอร์ต้องคอยกรอก `price_per_night` เดิมทุกครั้ง
- **มติ owner LOCK (2026-11-16):**
  1. **Scope:** มีผลเฉพาะโหมดหลังจ่ายเงิน (`booking.status` ไม่ใช่ `draft` — คือ `paid|confirmed`) ของ `admin + staff` เท่านั้น:
     - `PUT /api/v1/bookings/{bookingId}/rooms/{bookingRoomId}` โหมด 2 (รวม BR `draft|confirmed` ที่ `room_id = null`)
     - `POST /api/v1/front-desk/{bookingId}/rooms/{bookingRoomId}/change-room`
     - บิล **`draft`** (โหมด 1) ยังคง reprice ตามเรทห้องใหม่ปกติ (ไม่รับ toggle นี้) · โหมด **`checked_in`** (โหมด 3 addon-only) คง allow-list เฉพาะ `addons`/`extra_beds` (ส่ง `apply_new_rate` → `422`)
  2. **Toggle `apply_new_rate` (`nullable|boolean`, default `false`):**
     - `false` หรือไม่ส่ง (**default**): คง `room_amount` เดิมของห้อง **ทั้งขาขึ้น (upgrade) และขาลง (downgrade)** (และ freeze `room_amount` ของ BR อื่นในบิลด้วยเพื่อกันราคาขยับจากเรทวันนี้) · ยกเว้นใน `PUT` โหมด 2 หากเปลี่ยนจำนวนคืน (`$newNights !== $oldNights`) หรือแก้ `addons` ระบบยังคำนวณส่วนต่างส่วนนั้นตามปกติ
     - `true`: คำนวณตามเรทห้องใหม่จาก `global_rates` (ทั้ง upgrade และ downgrade)
     - `price_per_night` (manual int baht): ชนะเสมอทั้งเมื่อ `apply_new_rate` เป็น `false` และ `true`
  3. **Audit & Message:** `StatusChangeLog` note row เพิ่ม direction `'keep-price'` และ tag `'คงราคาเดิม (apply_new_rate=false)'` เมื่อเปลี่ยน tier โดยคงราคาเดิม · success message แยกกรณี `surcharge_amount === 0` ในโหมด 2 และ `change-room` ชัดเจน
- **Docs:** `docs/api_guide.md` + patch note `docs/api_patches/2026-11-16-tier-change-default-keep-price.md`
- **Tests:** `TierChangeFamilyTest`, `ChangeRoomTest`, `BookingSurchargeAfterPaymentTest`, `FrontDeskSplitUpgradeTest` (ปรับ test ที่คาดหวัง auto-reprice ให้ส่ง `apply_new_rate: true` + fix fixture `room_amount` ใน `ChangeRoomTest`/`TierChangeFamilyTest` + เพิ่ม 13 เคสใหม่ครอบคลุม default keep-price ทั้ง upgrade/downgrade, multi-room preserve, addon-on-upgrade, changing nights, BR draft under paid, draft mode unchanged, checked_in 422, invalid boolean 422, manual price priority)

## 💳 P0-2 Collect — ขยาย `POST /bookings/{id}/confirm` รับ `full`/`deposit` สถานะ `paid`/`confirmed` (2026-11-16)

- **Context & Motivation:** มติ "ชำระเงินทุกครั้งต้องมีสลิป ยกเว้นเลือกค้างชำระ" แต่เดิม `POST /bookings/{id}/confirm` รับเฉพาะ `draft`/`verify_error` สำหรับ `full`/`deposit` (รับ `paid`/`confirmed` เฉพาะ `deferred`) ทำให้บิล `deposit` งวดที่เหลือ หรือ `full` ที่มียอดส่วนต่างทีหลัง (change-room / tier-change / addon กลางพัก / additional_charges) เก็บเงินพร้อมแนบสลิปไม่ได้และโดน `checkOutRoom` บล็อก 400
- **Implementation (`BookingConfirmationController::confirm` — ทาง A):**
  - `admin` + `staff` (หน้าเคาน์เตอร์ 24 ชม.) ส่งสลิปบนสถานะ `paid`/`confirmed` (ทุก `payment_type`: `full`/`deposit`/`deferred`) → **instant-verify** (`confirmation_status = 'verified'`, สร้าง `Image`, เขียน `Payment` ledger ด้วย `reference_number = confirmation->id` → `DailyFinancialReportData` จำแนกเป็น `"สลิป (โอน/QR)"` อัตโนมัติ, `$booking->syncIsPaid()`, และ `paid → confirmed` / `confirmed` คงสถานะ)
  - กรณีไม่แจ้ง `amount` ใน instant-verify: `deferred`/`deposit` ไม่เดายอดงวด (ไม่เขียน ledger), ส่วน `full` เติม `outstanding_amount` อัตโนมัติเหมือน `verify()`
  - `draft`/`verify_error` ของ `full`/`deposit` (แม้ `admin` หรือ `staff` เจ้าของบิลส่ง) ยังคง flow `pending` รอ verify เดิม · `staff` ที่ไม่ใช่เจ้าของบิลส่งใน `draft`/`verify_error` ได้ **403** · เจ้าของบิลทั่วไปส่งบน `paid`/`confirmed` ยังคง **422** · `pending` และ `complete` ยังคง **422** ทุกกรณี
  - Response ของ `confirm` เพิ่ม `booking_is_paid` คู่กับ `booking_status`
- **Docs & Tests:** อัปเดต `routes/api.php` + `docs/api_guide.md` · เพิ่ม 12 เคสใน `BookingPaymentTypeTest` (deposit collect + report channel / full charge collect → checkout pass / paid→confirmed / full without amount / deposit without amount / non-admin 422 / deposit draft admin still pending / complete 422 / staff collect deposit / staff collect paid→confirmed / staff non-owner draft 403 / staff complete 422) · full suite **989 passed (4,248 assertions)** + `pint --dirty` PASS


## 🛡️ Identity-detach guard — `PUT /bookings/{id}` ถอด identity ต้องส่ง `detach_identity: true` (2026-11-18)

- **Bug ที่ FE รายงาน:** บิล self-booking (user จองเอง `POST /bookings` ด้วย token ตัวเอง) `user_id` กลายเป็น `null` ในหน้า report ฝั่ง FE — ตรวจแล้วทางสร้างบิลปลอดภัย (`createBooking` set `user_id` ตัวเองเสมอสำหรับ non-admin · admin โหมด B null ตาม ticket 02 · walk-in = staff)
- **Root cause:** contract เดิมของ organization-bookings ticket 07 "ส่ง `user`/`organize` = null ชัด ๆ = ถอดกลับเฮดเปล่า" เช็คด้วย `$request->has()` — ซึ่งคืน **true แม้ค่าที่ส่งเป็น `null`/`""`** (พิสูจน์แล้ว: `Arr::has` ใช้ `array_key_exists`) → FE generic form ที่แถม identity key ครบทุกตัว (`user: null`) ตอน admin แก้ payment fields ผ่าน `PUT /bookings/{id}` เลยเข้า branch detach แล้วล้าง `user_id` + `organization_id` + customer snapshot ของบิล self-booking ทิ้ง — เป็น **writer เดียว**ในโค้ดที่ null `user_id` ได้หลังสร้าง (grep ครบทุก call site)
- **Fix (มติ owner 18/11/26 — เลือก "ต้อง flag" จาก 3 ทาง):** ถอด identity ต้องส่ง `detach_identity: true` เท่านั้น · `user`/`organize` เป็น `null`/`""` แต่ไม่มี flag = **no-op** (identity คงเดิม) · `detach_identity` คู่กับ `user`/`organize`/`customer_*` ค่าใหม่ → **422** (กันความหมายคลุมเครือ) · `detach_identity` อยู่กลุ่ม identity (`$touchesCustomer` — guard complete/no_show ทำงานเหมือนเดิม) · attach/switch user/org คงเดิมทุกอย่าง
- **Files:** `BookingManagementController::updateBookingPayment` (flag read + contradiction guard + branch เปลี่ยนจาก `has()` เป็น flag) · `UpdateBookingPaymentRequest` (rule `'detach_identity' => 'nullable|boolean'` + message)
- **Docs & Tests:** patch note `docs/api_patches/2026-11-18-identity-detach-guard.md` · `BookingAttachCustomerTest` ปรับ 2 เคส detach เดิมเป็น flag + เพิ่ม 3 เคส (null keys no-op บน self-booking / `organize: ""` คง org / detach ขัด attach → 422) + เพิ่ม detach-on-complete 422 · full suite **992 passed (4,268 assertions)** + `pint --dirty` PASS


## 🧹 #49 Daily room maintenance พังทุกคืน — `checkout_makeup → dirty` ไม่อยู่ใน state machine (2026-11-26)

- **อาการที่ FE รายงาน:** สถานะห้องบน board ดูไม่ขยับ — ตรวจ `GET /rooms/status` บน domain จริง (26/11/26) พบห้อง `available`/`checkout_makeup` ค้าง > 2 วัน (ไม่ติด maintenance period) **74 ห้อง** ที่ควรถูก flag `dirty` + งาน `daily` แต่ไม่ถูก · ห้อง 512 ค้าง `checkout_makeup` ตั้งแต่ 18/11
- **Root cause:** `DailyRoomMaintenance` Phase 3 query ห้อง stale ทั้ง `available` และ `checkout_makeup` แล้วเรียก `transitionStatusTo('dirty')` — แต่ `Room::$allowedTransitions['dirty']` ไม่เคยมี `checkout_makeup` เป็น source (ตั้งแต่ Phase A 15/07/26) → throw `Invalid status transition from 'checkout_makeup' to 'dirty'` (422) · ลูปไม่มี try/catch → **ห้องที่เหลือใน Phase 3 + `Log::info` ท้าย job ไม่ถูกทำเลย** (Phase 1 auto-assign T-2 / Phase 2 prep_checkin รันก่อนจึงไม่โดน) · reproduce ได้ใน test env ด้วยห้อง checkout_makeup ค้าง 1 ห้อง + available ค้าง 1 ห้อง
- **Fix:** ① `dirty` รับ `checkout_makeup` เป็น source (ห้องที่แขกออกแล้วไม่มีใครเก็บเกิน 2 วัน = สกปรกจริง) ② Phase 3 ครอบ try/catch รายห้อง (`warn` + `Log::warning` แล้ว `continue`) เหมือน Phase 2 — ห้องเดียวพังต้องไม่ลากทั้ง job
- **Tests:** `RoomStateTest` เคส `checkout_makeup → dirty` เปลี่ยนจาก invalid → valid · `RoomStatusLogTest::test_invalid_transition_writes_no_log` เปลี่ยนตัวแทน invalid เป็น `available → checkout_makeup` · regression ใหม่ `DailyRoomMaintenanceAutoAssignTest::test_stale_checkout_makeup_room_is_flagged_dirty_without_aborting_run` · full suite **1012 passed (4,351 assertions)** + `pint --dirty` PASS
- **ข้อสังเกตจาก prod ที่ยังไม่แก้ (ข้อมูล ไม่ใช่โค้ด):** ห้อง 805 `occupied` ทับ maintenance period active ตั้งแต่ 17/11 · ห้อง `available` + maintenance period 13 ห้อง (by design — FE ต้องอ่าน `active_periods` ไม่ใช่แค่ `status`) · หลัง deploy รอบแรก job จะ flag dirty ~74 ห้องพร้อมสร้างงาน `daily` ทีเดียว

## 🔐 User status `active` / `inactive` — แทน legacy `users.ver` (2026-11-27, feature/user-status)

- **ที่มา:** `ver` (boolean) ไม่เคยมี flow ใดอ่านไปตัดสินอะไร — มีแค่ `PUT /users/{id}/verify` toggle เก็บไว้ → owner สั่ง drop แล้วแทนด้วยสถานะบัญชีที่**มีผลจริง**
- **Schema:** migration `2026_11_27_100000_replace_ver_with_status_on_users_table` — `status` string default `'active'` + index · drop `ver` · user เดิมทุกคน `active` (**ห้าม** map `ver=false → inactive` — จะล็อกทุกคนออก) · เลือก string ไม่ใช่ boolean → ไม่พึ่ง `PgBoolean` + ขยายสถานะได้
- **Model:** `User::STATUS_ACTIVE|STATUS_INACTIVE|STATUSES` + `isActive()` + `$attributes` default `active` (instance ที่เพิ่ง `create()` เช่น SSO first login มี `status` ใน JSON ทันที) · **`status` จงใจไม่อยู่ใน `$fillable`/request rules** → ส่งมาทาง `/register`, `PUT /profile`, `POST|PUT /users` ถูกเมิน
- **ช่องทางเดียวที่เปลี่ยน status:** `PATCH /users/{id}/status` (admin, `UserController::updateStatus`) — `inactive` ลบ `tokens()` ทั้งหมดใน transaction เดียวกัน · admin ปิดตัวเอง → 422
- **กัน 2 ชั้น:** ① login ทั้ง 3 ทาง (`AuthController::login` หลังเช็ครหัสผ่าน · `SsoController` KU + Google หลัง findOrCreate) → 403 ผ่าน `AuthController::inactiveAccountResponse()` ② `Sanctum::authenticateAccessTokensUsing` ใน `AppServiceProvider::boot` ปฏิเสธ token ของ user inactive → 401 ทุก route `auth:sanctum` (กันกรณีปิดผ่าน tinker/SQL แล้ว token ค้าง) — callback ต้อง AND กับ `$isValid` เสมอ ไม่งั้น expiry 8 ชม. หาย
- **เลือก Sanctum callback แทน middleware ใหม่:** ครอบทุก route ที่ใช้ `auth:sanctum` อัตโนมัติ (รวม `images.file`) ไม่ต้องแตะ route group · ⚠️ `actingAs()` ใน test ข้าม guard → test พฤติกรรม token ต้องใช้ Bearer จริง (ดู `UserStatusTest`)
- **Breaking (FE):** `PUT /users/{id}/verify` → 404 · `ver` หายจาก user object · patch note `docs/api_patches/2026-11-27-user-status.md`
- **Tests:** `UserStatusTest` 13 เคส + KU/Google SSO inactive 403 + `AuthTest` register ignore status · full suite **1029 passed (4,430 assertions)**

## 🎟️ ส่วนลดบนบิล userless (walk-in / หน่วยงาน) + fixed ≥ 1 บาท (2026-11-30)

- **ที่มา:** ทดสอบ API บน domain จริง (booking `202611-00224` walk-in, `00225` บิลหน่วยงาน) → ใส่โค้ดแล้ว **HTTP 500** ทั้ง `PUT /bookings/{id}/discount-code`, `PUT /bookings/{id}`, `POST /bookings` + `discount_code` · ตรงกับ finding ที่จดไว้ใน `docs/api_guide.md` (ticket 08/09) ว่า "รอ owner ตัดสิน"
- **Root cause:** `DiscountService::applyToDraft()` insert `discount_redemptions.user_id = $booking->user_id` แต่ column เป็น `uuid NOT NULL` (migration discount v2.1) — บิลโหมด B/org มี `user_id = null` → QueryException
- **มติ owner (30/11/26): ให้ใช้โค้ดได้** (ไม่ใช่ 422 reject) — migration `2026_11_30_100000_make_discount_redemptions_user_id_nullable` (FK users คงเดิม · down จะล้มถ้ามีแถว null ค้าง — ตั้งใจไม่ลบ slot ทิ้งเงียบ ๆ)
- **กติกาโควตา:** บิล userless นับ `max_uses` (โควตารวม) ตามปกติ · **ข้าม `max_uses_per_user`** — ห้ามนับด้วย `where('user_id', null)` (Eloquent แปลงเป็น `whereNull` → บิล userless ทุกใบจะแชร์โควตาต่อคนก้อนเดียว)
- **ข้อสังเกตที่ยังไม่แก้:** attach/switch user ภายหลัง (`PUT /bookings/{id}` ticket 07) **ไม่ย้าย** `user_id` ของ redemption ตาม — slot ที่ถืออยู่ยังเป็นของเจ้าของเดิม (หรือ null) จึงไม่ถูกนับเข้าโควตาต่อคนของ user ใหม่ · พฤติกรรมนี้มีอยู่ก่อนแล้วตอน switch A→B
- **Fixed ≥ 1 (มติเดียวกัน):** `DiscountController` store/update — type `fixed` ต้อง `value ≥ 1` (เดิม `min:0` สร้างโค้ดที่ไม่ลดอะไรเลยได้ เช่น `RGT1127BAD4` บน prod) · `set_room_price` ยังรับ 0 ได้ (ราคาห้อง 0 บาท/คืนมีความหมาย)
- **Tests:** `DiscountTest` +6 (userless apply / โหมด B create / `PUT /bookings/{id}` / โควตารวม vs ต่อคนของ userless / fixed 0 store+update) — 4 เคส userless ยืนยันว่าได้ 500 เมื่อไม่มี migration

## 🛏️ Extra bed cap — `max_extra_beds` ค่าเดียว + drop `extra_bed_enabled` (2026-12-01)

- **ที่มา:** owner ขอ "extra bed limit ใน room type" — ตรวจแล้วมี `max_extra_beds` อยู่แล้วแต่มีช่องโหว่ 3 จุด · ⚠️ ก่อนหน้านี้วันเดียวกันได้ลอง "เตียงเสริม auto = guests − 2" แล้ว **rollback ทั้งหมด** (owner: frontend คำนวณเตียงเสริมจาก guests เองแล้ว — backend คงรับค่าจาก client) — ห้ามเสนอ auto-derive ซ้ำ
- **มติ owner (01/12/26) — ห้าม re-litigate:**
  1. `max_extra_beds` = **NOT NULL DEFAULT 0** · `0` = ไม่รองรับเตียงเสริม — schema เป็นแบบนี้อยู่แล้วตั้งแต่ `create_room_types` (DB ไม่มี null จริง) แต่โค้ด/doc ยังถือ "null = ไม่จำกัด" → ล้างออกหมด (`AddonPricing` param `int`, ถอด `!== null` ใน BookingController/RoomMoveController, Form Request ไม่รับ null)
  2. **drop column `extra_bed_enabled`** (migration `2026_12_01_100000`) — flag ไม่เคยถูกตรวจที่ write path ใดและขัดกับ max ได้ · JSON คง key ไว้เป็น computed `max_extra_beds > 0` (`RoomType::extraBedEnabled()` Attribute — get คำนวณ · set = no-op ให้ seeder/test/payload เก่าที่ยังส่ง key ไม่พัง เพราะ `$guarded = []`) · `$attributes = ['max_extra_beds' => 0]` ให้ model ที่เพิ่ง create เห็น 0 ทันที
- **ช่องโหว่ที่ปิด:**
  - legacy int (`addons.extra_bed: N` / `extra_beds: N` หัวห้อง) **ไม่เคยถูกตรวจ cap** — ส่ง `extra_bed: 3` บน type max 0 ผ่านได้ · ตอนนี้ผ่าน cap เดียวกับ canonical map
  - เปลี่ยน `room_type_id` บน draft PUT / batch แล้ว map เตียงเสริมเดิมถูกคงไว้โดยไม่ตรวจเพดาน type ใหม่ (เดิมตรวจเฉพาะ PUT โหมด 2 หลังจ่าย) → helper `AddonPricing::assertWithinExtraBedCap()` ใช้ทุกโหมดยกเว้น `checked_in` (เปลี่ยน type ไม่ได้ + ไม่ block การแก้ addon กลางพักของบิลเก่าที่ admin ลดเพดานทีหลัง)
- **ข้อความ:** max 0 → "ห้องประเภทนี้ไม่รองรับเตียงเสริม" · เกิน → "จำนวนเตียงเสริมคืน {date} เกินขีดสุดของประเภทห้อง (สูงสุด N ต่อคืน)" (ข้อความเดียวกันทุก path ผ่าน helper เดียว)
- **ไม่เกี่ยว:** `rooms.builtin_extra_beds` (เตียงที่ตั้งในห้องจริง) ไม่ใช่เพดาน — ใช้เรียงลำดับตอน assign (`BookingRoom` / `BookingPriority`) เท่านั้น · ไม่มี endpoint เขียน room type (`Store/UpdateRoomTypeRequest` ไม่ถูกใช้ — แก้ rule ให้ตรงไว้ก่อน)
- **Tests:** `ExtraBedCapTest` ใหม่ 7 เคส (column dropped + default 0 / JSON computed / legacy int บน max 0 / canonical บน max 0 / legacy เกิน cap / draft PUT เปลี่ยน type / batch เปลี่ยน type) · fixture 8 เคสเดิม (`BookingTest` ×7, `BookingKuMemberPricingTest` ×1) ที่ส่ง legacy int บน type max 0 แล้วผ่านเพราะช่องโหว่ → เติม `max_extra_beds` · migration up/down ทดสอบบนสำเนา sqlite · full suite **1042 passed (4,484 assertions)** · patch note `docs/api_patches/2026-12-01-extra-bed-cap.md`

## 🛏️ Extra-bed pool guard — เพดานเตียงเสริมทั้งโรงแรมต่อคืน (2026-12-03)

- **ที่มา:** owner ถาม "pool extra bed อยู่ไหน / ตอนจองไม่ track เหรอ" → เดิม pool มีแค่ config `reporting.extra_bed_fleet_size` (35) ที่รายงาน `extra-bed` ใช้ทำ Total Inventory/Balance — ตอนจองตรวจแค่ `max_extra_beds` รายห้อง ทุกบิลรวมกันจองเกินเตียงที่มีจริงได้ (Balance ติดลบในรายงานทีหลัง) · owner สั่ง "limit แล้ว return error ตอนจอง"
- **การออกแบบ (`App\Services\Addon\ExtraBedPool`):**
  - pool size = `ExtraBedPool::size()` อ่าน `reporting.extra_bed_fleet_size` (env `REPORTING_EXTRA_BED_FLEET_SIZE`) — **source of truth เดียว** กับรายงาน (`ExtraBedReportData` เปลี่ยนมาอ่านผ่าน `size()`) ห้ามแยก key ใหม่
  - usage ต่อคืน = Σ `addons.extra_beds_by_night[คืน]` ของ BR ใน `holdingSlot()` — draft หมดอายุ / บิล complete / ห้อง checked_out ไม่กินเตียง (ธรรมเนียมเดียวกับ availability)
  - **post-write:** เขียน addon ลง DB ก่อนแล้วนับรวมใน transaction เดิม → batch/ตัวเองถูกนับครบโดยไม่ต้องทำบัญชี exclude (ต่างจาก `assertKingCapacity` ที่เป็น pre-write) · เกิน → 422 → rollBack ทั้งคำขอ
  - ตรวจเฉพาะ **คืนที่คำขอเพิ่มเตียง** (`increasedNights(old, new)`) — ลดเตียง/แก้ field อื่นบนคืนที่เกิน pool อยู่ก่อน (ข้อมูลก่อนมี guard) ไม่ถูก block
  - **ทุก role รวม admin** — เตียงเป็นของกายภาพ จองเกินก็ไม่มีให้จริง
  - ไม่ lock — race จังหวะเดียวกันเป๊ะ ยอมรับตามมติ TOCTOU ของ availability (AGENTS.md)
- **Write paths ที่ต่อ guard (5):** `createBooking` · `addRooms` · `updateBookingRoom` (ทุกโหมดที่แตะ addon/shape) · `updateBookingRooms` (batch) · `RoomMoveController::changeDates` (shift key ไปคืนใหม่) — split-upgrade ไม่ต่อเพราะแบ่ง map เดิมไม่เพิ่มคืน
- **ข้อความ:** "ขออภัย เตียงเสริมคืนวันที่ {date} ไม่เพียงพอ (รองรับรวมสูงสุด N เตียงต่อคืน) — กรุณาลดจำนวนเตียงเสริมหรือเปลี่ยนวันเข้าพัก"
- **ยังไม่ทำ:** `GET /availability` ยังไม่แสดงเตียงเสริมคงเหลือต่อคืน (frontend รู้ว่าเต็มจาก 422 เท่านั้น)
- **Tests:** `ExtraBedPoolTest` ใหม่ 11 เคส (create เกิน+rollback / ภายใน pool / แยกรายคืน / multi-room batch ตัวเอง / draft หมดอายุ+complete ไม่นับ / admin โดน / add-rooms / PUT เพิ่มเกิน / PUT ลดบนคืนที่เกินอยู่แล้ว / batch all-or-nothing / shift-dates) · full suite **1156 passed (5,038 assertions)** · patch note `docs/api_patches/2026-12-03-extra-bed-pool.md`

## 👑 King-size capacity guard ตอนจอง/แก้ห้อง (2026-12-01)

- **ที่มา:** owner ถาม "king size limit ถูกตรวจตอนจองไหม" — ตรวจแล้ว **ไม่** · availability ทั้ง 4 write paths นับแค่ราย `room_type_id` → ขอ `bed_preference=king_size` เกินจำนวนห้อง king ได้ 201 แล้วไปพังตอน auto-assign (allocator ถือ king เป็น hard constraint) หลังลูกค้าจ่ายเงินแล้ว · owner สั่งเพิ่ม
- **Helper เดียว:** `BookingController::assertKingCapacity($typeId, $in, $out, $request, $batchKingOverlapping, $excludeIds)` — **semantics เดียวกับ `GET /availability?bed_type=king_size` ทุกประการ** (หัวข้อ "🛏️ King-Size Availability"): denominator = ห้อง `bed_type=king_size` ตัด maintenance เสมอ + reserved เว้น `IncludeReservedGate` · occupied = `holdingSlot()` overlap และ (pref king + `room_id` null) หรือ (`room.bed_type` = king) · 422 ข้อความเดียวทุก path
- **ใช้คู่กับ check ราย room_type เดิม ไม่แทนที่** — ผ่านทั้งคู่ = จัดห้องได้ (BR ไม่ระบุเตียงลงห้องไหนก็ได้) · BR ที่ไม่ขอ king ไม่ถูกตรวจ king
- **Trigger:** create / add rooms = ทุกแถวที่ขอ king (นับ king ใน batch ที่ overlap) · PUT ห้องเดียว = BR ยังไม่ assign + final = king + (shape เปลี่ยน หรือ `bed_preference` dirty) · batch = เหมือนกันแต่คิดจาก final state ทั้งชุด (exclude ทุก BR ใน batch, king final ของแถวที่ assign แล้ว = `room.bed_type`) → สลับ king ข้ามแถวในคำขอเดียวผ่าน
- **ไม่แตะ:** walk-in (`FrontDeskController` ไม่รับ `bed_preference`), split/change-room (assign ห้องจริงทันที), TOCTOU — ใช้ข้อตกลงเดิม (draft real-time, ห้ามเติม `lockForUpdate` เอง)
- **Tests:** `BookingKingCapacityTest` ใหม่ 16 เคส (create เกิน/พอ/type ไม่มี king/king-pref ของบิลอื่น/no-pref assign ลง king/assign ลง twin ไม่หัก/ไม่ทับวัน/maintenance · add rooms นับ king ในบิลเดียวกัน · PUT เปลี่ยนมาขอ king เต็ม/ว่าง · ขยับวันทับ · แก้ comment ไม่ตรวจ · batch 2 ห้องแย่ง king 1 ห้อง · batch สลับ king) · fixture เดิม 3 เคสใน `BookingTest` ที่ขอ king บนห้อง twin ล้วน → เติมห้อง king · full suite **1057 passed** + pint PASS · patch note `docs/api_patches/2026-12-01-king-capacity-guard.md`

## 🪪 Housekeeping verification + role หัวหน้าแม่บ้าน (2026-12-02, branch `housekeeping-head-verify`)

- **ที่มา:** owner ขอ 2 อย่าง — (1) role ใหม่ "housekeeping head" (2) งานแม่บ้านกดเสร็จต้อง "รอหัวหน้าตรวจ" ก่อนปิดจริง · เดิม `done` terminal ทันทีที่แม่บ้านกดเอง + hook ห้อง `→ available` ยิงใน `updateStatus` — ไม่มีคนคุมคุณภาพก่อนห้องกลับไปขาย
- **มติ owner ล็อกแล้ว (ถาม-ตอบก่อน implement — ห้าม re-litigate):**
  1. แม่บ้านกดเสร็จ → สถานะใหม่ **`pending_verification`** (ไม่ใช่ `done`)
  2. ตรวจรับได้: **`housekeeping_head` + `admin` + `staff`** (แม่บ้านทั่วไป 403 — แม้งานตัวเอง)
  3. ตีกลับ → สถานะใหม่ **`rejected`** + `verification_note` **บังคับ** (required ≤1000)
  4. งาน `rejected` → **แม่บ้านรับงานกลับเอง** (`rejected → accepted` ผ่าน endpoint accept เดิม / `rejected → in_progress` ผ่าน PATCH) ไม่ต้องรอใคร · head/admin re-assign งานโดนตีกลับให้คนอื่นได้ (assignTask → rejected→accepted)
  5. สิทธิ์ head = ตรวจงาน + **assign** + ทำงานแม่บ้านได้ทุกอย่าง (unassigned/accept/status/photos + stock read + รายงานแม่บ้าน 2 ใบ) · **ไม่มี**: create task (admin ล้วน), stock write, checkin evidence, `PUT /rooms/{id}/status`
- **State machine ใหม่** (`HousekeepingTask::transitionStatus()` — chokepoint เดิม): `unassigned → accepted → in_progress → pending_verification → done` + `pending_verification → rejected` + `rejected → accepted|in_progress` · `done` ยัง terminal/locked แต่ source เดียวคือ `pending_verification` (เดิม `accepted→done` skip ถูกแทนด้วย `accepted→pending_verification` — skip คงอยู่) · **`completed_at` ย้ายมาจับตอนเข้า `pending_verification`** (เวลาแม่บ้านทำเสร็จจริง) + เคลียร์ `verified_by/verified_at/verification_note` ทุกครั้งที่ส่งตรวจใหม่ (resubmit)
- **API:** `PATCH /dashboard/tasks/{id}/status` validation เหลือ `in:in_progress,pending_verification` — **`done` ถูกถอดทุก role (breaking — ปิด bypass)** · 🆕 `POST /dashboard/tasks/{id}/verify` (pending_verification → done + `verified_by/at` + **hook ห้อง `checkout_makeup|dirty|prep_checkin → available` ย้ายมาจาก updateStatus เดิม** — ห้อง occupied ไม่แตะ) · 🆕 `POST /dashboard/tasks/{id}/reject` (→ rejected + note บังคับ ห้องคงเดิม) · `GET /dashboard/tasks` + `PUT .../assign` ย้ายออกจาก group role:admin → group ใหม่ `role:admin,housekeeping_head` (URL คงเดิม) · group shared เดิมเติม head · message strings ภาษาทางการ ตาม convention locked 01/12/26
- **🌟 `HousekeepingTask::ACTIVE_STATUSES`** = `['unassigned','accepted','in_progress','pending_verification','rejected']` — งานรอตรวจ/โดนตีกลับ **ยังกิน slot ห้อง** — ใช้แทน list มือทั้ง 6 จุด duplicate/create-guard (createTask, FrontDesk checkIn-dirty + checkOut, RoomMove old+new, DailyRoomMaintenance pre_checkin + stale)
- **Migration `2026_12_02_120000`:** `housekeeping_tasks` += `verified_by` (foreignUuid→users, nullable), `verified_at`, `verification_note` (text, nullable) — nullable ล้วน **ไม่ต้อง migrate:fresh** ข้อมูล `done` เดิมอยู่รอด (verified_* = null ถือว่า legacy done)
- **Image exemption (จดตามธรรมเนียม RequireJsonAccept/image):** `ImageController::show` เพิ่มข้อยกเว้นเดียว — รูป `HousekeepingTask` ผู้มาใหม่ `housekeeping_head` ดูได้ (ตรวจงานต้องเห็น before/after) — รูปอื่น (สลิป/evidence/avatar) ยังเข้มเดิม
- **Role plumbing:** `StoreUserRequest`/`UpdateUserRequest` in: += `housekeeping_head` (admin assign ได้) · `UserSeeder` += `housekeeping_head@kuhome.com` / password123 · `CheckRole` comment · `ReportController::REPORTS` 2 ใบแม่บ้าน extra-roles += head · `HousekeepingReportV2Data` whereIn เพิ่ม `pending_verification,rejected` (v1 ไม่มี task-status list) · `UpdateHousekeepingTaskRequest` sync list (unused แต่คง sync) · `StockController::authorizeRead` += head
- **Tests:** `HousekeepingTaskTest` ขยาย 22 → **35 เคส** (lifecycle, done-ต้องผ่าน pending_verification, PATCH done → 422, verify/reject matrix, reject-note required, rework loop เต็ม, resubmit เคลียร์ผลตรวจ, head list/assign/re-assign-rejected/create-403, duplicate-guard pending_verification+rejected, audit log role ผู้ตรวจ) · `RouteProtectionTest` +7 เคส head · `UserTest` assignable loop += head · `TestCase` += `actingAsHousekeepingHead`/`createHousekeepingHead` (**ห้ามเพิ่ม `createStaff` กลาง — ChangeRoomTest/FrontDeskTest มี createStaff private ของตัวเอง override ไม่ได้ → fatal**) · full suite **1079 passed** + pint 20 files PASS
- **Frontend ku-home breaking note:** `PATCH status=done` หมดไป → ยิง verify/reject · JSON task += `pending_verification`/`rejected` + `verified_by/verified_at/verification_note` · สร้าง UI queue งานรอตรวจสำหรับ head

### 🪪 แก้มติ (02/12/26 — วันเดียวกับ implement): head = **ตรวจอย่างเดียว**

- owner ชี้แจงเพิ่มหลัง commit `9cd01be`: "head house keeper **only verify**" — ถอดมติข้อ 5 เดิม (assign + สิทธิ์แม่บ้าน) ทั้งชุด
- **สิทธิ์ head ฉบับสุดท้าย:** `GET /dashboard/tasks` (list — เพื่อหางานรอตรวจ) + `POST .../verify` + `POST .../reject` + `GET /dashboard/tasks/{id}/photos` + ไฟล์รูปผ่าน `GET /images/{id}/file` — **จบเท่านี้**
- **ถอดแล้ว (กลับเป็นเดิมทั้งหมด):** `PUT .../assign` (admin ล้วน — route กลับกลุ่ม role:admin), unassigned/accept/PATCH status/uploadPhoto (กลุ่ม role:admin,housekeeping เดิม), stock read (`role:admin,staff,housekeeping` + `StockController::authorizeRead`), รายงานแม่บ้าน 2 ใบ (`ReportController::REPORTS`)
- **GET photos แยก route group ใหม่** `role:admin,housekeeping,housekeeping_head` (กลุ่มเดียวกับ upload คงไม่ได้ — head ต้องดูแต่ห้ามอัปโหลด) · own-task check ใน `listPhotos` ยังผูกเฉพาะ `housekeeping` · ImageController exemption (head ดูรูปงานแม่บ้าน) **คงอยู่**
- **Tests:** `test_head_cannot_assign_task` + `test_head_cannot_access_unassigned_tasks` (403), re-assign งาน rejected เปลี่ยนเป็นเคส admin (`test_admin_can_reassign_rejected_task` — transition `rejected → accepted` ยังทำงานผ่าน assignTask เดิม)

## 🎟️ ค่าส่วนลดแยกตามประเภทห้องในโค้ดเดียว — `room_type_values` (2026-12-02)

- **ที่มา:** owner ถาม "set_room_price ตั้งราคาแยกตาม room type ในโค้ดเดียวได้ไหม" → ตรวจแล้ว **ไม่ได้ทุก type** (`value` ค่าเดียว · `room_type_ids` แค่คัดว่าใช้ได้ไหม) และทางเลี่ยง "1 โค้ดต่อ 1 ประเภท" ใช้ไม่ได้กับบิลปนประเภท เพราะบิลถือโค้ดได้ตัวเดียว (`bookings.discount_code`) · owner สั่งทำให้ครบทุก type
- **มติ (ห้าม re-litigate):** โค้ด 1 ตัว = **แบบ A** (`value` + `room_type_ids` เดิม) **หรือ แบบ B** (`room_type_values = [{room_type_id, value}]`) อย่างใดอย่างหนึ่ง · แบบ B: `value = null`, **`room_type_ids` server derive จาก key ของ map** (isEligible/โควตาไม่ต้องแก้ — 1 ห้องในประเภทที่อยู่ใน map = 1 slot) · ประเภทห้องนอก map **ไม่ eligible** (ไม่มี "ค่า default") · value รายแถวใช้ช่วงตาม type เดิม (percent 1–100 · fixed ≥ 1 · set_room_price ≥ 0) · non-admin `GET /discounts/{code}` เห็น `room_type_ids` + `room_type_values`
- **Code:** migration `2026_12_02_130000_add_room_type_values_to_discounts_table` (json nullable + `value` nullable — **ไม่ต้อง fresh** · down ล้มถ้ามีโค้ดแบบ B ค้าง ตั้งใจไม่เดาค่า) · `Discount::valueFor($roomTypeId)` (case-insensitive) · `DiscountService::computeForRoom(..., ?string $roomTypeId)` param ท้าย (caller เดียวใน `reprice()` ส่ง `$br->room_type_id`; caller เก่าที่ไม่ส่ง = แบบ A เดิม) · `isEligible()` แบบ B ตรวจจาก map ตรง ๆ · `DiscountController::valueRules()`/`resolveValueMode()` ใช้ร่วม store/update
- **PUT semantics:** ส่ง `room_type_values` = แทนที่ทั้งชุด → แบบ B · ส่ง `value` = แบบ A (`room_type_values → null`, `room_type_ids` คงเดิม) · ไม่ส่งทั้งคู่ = คงแบบเดิม · ส่ง `type` ต้องมี `value` หรือ `room_type_values` (ต่อยอด #46 — ข้อความเปลี่ยนเป็น "เปลี่ยนประเภทส่วนลดต้องส่ง value หรือ room_type_values มาพร้อมกันเสมอ") · แบบ B ห้ามส่ง `room_type_ids` ลอย ๆ (422)
- **Tests:** `DiscountRoomTypeValuesTest` ใหม่ 22 เคส (ราคา 3 type × บิล 3 ประเภทรวมห้องนอก map + โควตา 2 slot · บิลไม่มีประเภทใน map 422 · แก้ค่าแล้ว reprice · create/validation ทุกกรณี · สลับ A↔B · type change · show non-admin) · `DiscountTest` อัปเดตข้อความ #46 · full suite **1079 passed** (base `dev`) + pint PASS · patch note `docs/api_patches/2026-12-02-discount-room-type-values.md`

## 🏷️ หมวดหมู่สต๊อก — master table `stock_categories` (2026-12-03)

- **ที่มา:** owner ถามว่ามี API เพิ่มหมวดไหม → เดิม `stock_inventories.category` เป็น free-text (`Linen` ≠ `linen`, FE ต้อง derive รายการหมวดเอง, สร้างหมวดล่วงหน้าไม่ได้) · owner สั่งทำเป็น master table + CRUD · แผน `wayfinder/stock-categories/plan.md`
- **มติ owner 4 ข้อ (03/12/26 — ห้าม re-litigate):** 1) **FK `stock_category_id` (restrict)** + JSON ยังมี `category` = ชื่อหมวด (accessor) · filter รับทั้งชื่อและ id 2) จัดการหมวด = **admin + staff** (housekeeping อ่าน · head ไม่มีสิทธิ์ stock) 3) ลบ = **toggle `is_active` + DELETE เฉพาะหมวดที่ไม่มี stock อ้างอิง (นับรวม soft-deleted)** 4) migration **backfill อัตโนมัติ** จากค่าเดิม (trim + รวม case-insensitive · ชื่อ = spelling ที่พบบ่อยสุด เสมอ → ตามตัวอักษร)
- **⚠️ Breaking:** `POST/PUT /stock` ส่งชื่อหมวดที่ยังไม่มี → 422 (เดิมพิมพ์อะไรก็ได้) · หมวดปิดใช้งาน → 422 เฉพาะตอน "เลือกใหม่" (รายการเดิมคงหมวดไว้ + แก้ช่องอื่นได้) · ส่ง `stock_category_id` + `category` ไม่ตรงกัน → 422 · `null` = ล้างหมวด
- **Code:** migration `2026_12_03_120000_create_stock_categories_table` (unique index `LOWER(name)` ผ่าน `DB::statement` · backfill ด้วย `DB::table` + boolean literal · **drop column `category`** · down คืน column จาก join — `migrate` ธรรมดา ไม่ต้อง fresh) · `StockCategory` model (`PgBoolean`, `scopeActive`/`scopeNamed`, `findByName`, `isReservedName`, `isInUse`) · `StockInventory`: `$with`+`$hidden` `stockCategory`, accessor `category`, `scopeInCategory($id, $name)` (ใช้ร่วม `/stock`, `/stock/movements`, `SuppliesReportData`) · `Requests\Concerns\ResolvesStockCategory` (FormRequest `after()` — resolve id/ชื่อ จุดเดียว) · `StockCategoryController` + `Store/UpdateStockCategoryRequest` · ชื่อสงวน `all`/`ทั้งหมด` (filter เดิมตีความเป็น "ไม่กรอง")
- **Tests:** `StockCategoryTest` ใหม่ 11 เคส (CRUD + role matrix · unique/สงวน · ลบหมวดที่ใช้อยู่/soft-deleted 422 · rename · stock write id/ชื่อ/ไม่พบ/ไม่ตรง/ปิด/ล้าง · filter · **backfill migration down→insert legacy→up**) · fixtures `StockTest`/`StockMovementFilterTest`/`SuppliesReportDataTest` เปลี่ยนเป็น FK · full suite **1145 passed** + pint PASS · patch note `docs/api_patches/2026-12-03-stock-categories.md`
- **ก่อน deploy:** ดูค่า `category` บน prod ก่อน (จะถูกรวมเป็นกี่หมวด) + ลอง migration up/down บน PostgreSQL 1 ครั้ง (suite รันบน SQLite เท่านั้น)

## 🧺 สต๊อกผ้าหมุนเวียน — `kind = rotating` (2026-12-03)

- **ที่มา:** ticket REQ-051/052 (owner flow 2026-11-20): 1 Stock ผ้าสะอาด → 2 ใช้งาน → 3 ส่งซัก → 4 รับกลับ → 5 ใช้งาน · ผ้าเสียตัดออกทันที · มีซื้อเพิ่ม — `stock_inventories` เดิมมีแค่ `quantity` บอกไม่ได้ว่าผ้าอยู่ไหน
- **โมเดล:** ยังเป็น **1 row = 1 ชนิด** (ไม่ตามรายผืน/บาร์โค้ด — นอกขอบเขต) · `kind` consumable|rotating (string ไม่ใช่ DB enum) · rotating มี `qty_clean`/`qty_in_room`/`qty_laundry` · `quantity` = ผลรวม (read-only) · `reorder_point` = par ผ้าสะอาด · `status` คิดจาก `qty_clean`
- **🧭 หลักการ delta (สำคัญ):** movement ทุกแบบ `delta`/`quantity_before`/`quantity_after` = การเปลี่ยนของ **ยอดรวม** · transfer ภายใน = 0 · receive = −damaged · report_damaged = −qty · purchase = +qty → `movementSummary` (in/out), `SuppliesReportData`, `app:cleanup-stock-movements` **ใช้ได้โดยไม่ต้องแยก kind** · จำนวนที่ย้ายจริงเก็บใน column `qty` (ส่วนเพิ่มจาก ticket — จำเป็นเพราะ delta ของ transfer ภายใน = 0)
- **ตัวนับยังต้องเก็บ ห้ามคิดยอดคงเหลือจาก log:** log ถูก cleanup ที่ 365 วัน → ยอดซื้อเก่าหายจาก log · ยอดไหลใน summary คิดจาก log ได้เพราะ `days` ≤ 365
- **มติ owner 6 ข้อ (03/12/26 — ห้าม re-litigate):** 1) rotating: `adjust` + `PUT quantity` → 422 (ยอดเปลี่ยนผ่าน transfer เท่านั้น · PUT ชื่อ/par ได้) 2) `POST /stock` rotating: `quantity` ลง `qty_clean` 3) `receive_laundry {qty, damaged_qty}`: laundry −(qty+damaged) · clean +qty · **movement เดียว** 4) ผ้าเดิมแปลงด้วย `app:stock-convert-rotating {items*} --dry-run` (API ห้ามเปลี่ยน kind — `prohibited`) 5) `?status=` แยก SQL ตาม kind 6) summary ยอดไหลคิดจาก **log ล้วน** (ไม่ join คลัง → นับ movement ของรายการที่ soft delete) ส่วนยอด 3 ช่องนับเฉพาะรายการที่ยังอยู่
- **Endpoints:** `POST /stock/{id}/transfer` (กลุ่ม `role:admin,staff,housekeeping` — `purchase` จำกัด admin/staff ตรวจใน controller) · `GET /stock/rotating/summary?days=` (1–365, default 30) · `GET /stock?kind=`
- **สิทธิ์ housekeeping เปลี่ยน:** จากอ่านอย่างเดียว → transfer 4 action (CRUD/adjust/purchase ยัง 403) · `housekeeping_head` ยังไม่มีสิทธิ์ stock
- **Code:** migration `2026_12_03_100000_add_rotating_buckets_to_stock` (additive — `migrate` ธรรมดา ไม่ต้อง fresh) · `StockInventory::transfer()` / `convertToRotating()` + constants · `TransferStockInventoryRequest` · `RotatingStockSummaryRequest` · `StockController::transfer()` / `rotatingSummary()` / `applyStatusCondition()` · `ConvertStockToRotating` command
- **Tests:** `StockRotatingTest` ใหม่ 24 เคส · stock suites + `SuppliesReportDataTest` เดิมผ่านครบ · patch note `docs/api_patches/2026-12-03-stock-linen-rotation.md`

## 📊 Stock movement log filter สำหรับ dashboard (2026-12-02)

- **ที่มา:** owner ถามว่า stock มี log + GET/filter ไหม → log มีแล้ว (`stock_movements`) แต่ `GET /stock/{id}/movements` ไม่มี filter และไม่มี endpoint ดู log รวมทุกสินค้า · owner สั่งเพิ่ม filter ฝั่ง GET เพื่อแสดงบน dashboard
- **ใหม่:** `GET /stock/movements` (admin+staff+housekeeping — กลุ่ม read เดิม) · filter `date_from`/`date_to` (ทั้งวัน ตาม `created_at`) · `type=in|out` (ตามเครื่องหมาย delta) · `reason` (exact) · `user_id` · `housekeeping_task_id` · `stock_inventory_id` · `category` (`all`/`ทั้งหมด` = ไม่กรอง) · `search` (ชื่อ/รหัสสินค้า/reason/notes) · `sort=asc|desc` · paginate `per_page` default 20 max 100 · `summary {count, received, issued, net}` คิดจาก**ทั้งชุดที่ผ่าน filter** (aggregate ใน DB) · รวม movement ของสินค้าที่ soft delete
- **ของเดิม `GET /stock/{id}/movements`:** รับ filter ชุดเดียวกัน (ยกเว้น item/category/search) · **คงไม่ paginate** (shape เดิม — backward compatible) + เพิ่ม key `summary`
- **Code:** `ListStockMovementsRequest` (validation ร่วม 2 endpoint) · `StockController::allMovements()` + helpers `applyMovementFilters`/`applyMovementSort`/`movementSummary` · ไม่มี migration
- **Tests:** `StockMovementFilterTest` ใหม่ 9 เคส · stock suites เดิมผ่านครบ

## 🌐 TrustProxies — throttle นับ IP client จริง ระบุ proxy IP เดียว (2026-12-08, map `booking-burst-hardening` ticket 04)

- **ที่มา + หลักฐาน:** access.log ของ Apache บน VPS (ยืนยันจาก ticket 05, 2026-12-08) เห็น **IP เดียว `158.108.224.12` ทุกบรรทัด** ทั้งที่ UA จริงของ client หลากหลาย (iPhone/Facebook browser) → มี **reverse proxy ของ KU** คั่นอยู่ (ตอบ `HTTP/1.0` เข้า Apache) → `Request::ip()` คืน IP ของ proxy ตลอด ทำให้ `throttle:5,1` ของ login/SSO นับผู้ใช้ทั้งเว็บรวมเป็น bucket เดียว (5 request/นาที แชร์กันทุกคน — 429 พรึก) · LogFormat ของ Apache ใช้ `%h` ล้วน (log ไม่จด XFF จึงต้องพึ่ง default headers ของ framework)
- **การตัดสิน (grill-me 2026-12-08 — มติล็อก ห้าม re-litigate):** แก้ในโค้ดด้วย `$middleware->trustProxies(at: '158.108.224.12')` ใน `bootstrap/app.php` ระบุ **เฉพาะ IP ของ proxy ตัวเดียว** — **ตัดแนว `mod_remoteip` บน Apache ทิ้ง** (จะย้ายการแก้ไปคนละชั้น config ที่ ops คุม ไม่ติด repo) · เงื่อนไขยกเลิก (เจอว่าเป็น transparent proxy) ไม่เกิด — ทำต่อตามปกติ
- **⚠️ ต้องเป็น literal IP — ห้าม `env()`:** closure `withMiddleware` ใน `bootstrap/app.php` รันตอน `afterResolving(HttpKernel)` ซึ่งเกิด **ก่อน** bootstrappers (`LoadEnvironmentVariables`/Dotenv โหลด `.env` รันใน `Kernel::handle()`) → `env()` ที่นี่คืน `null` เสมอบน HTTP · สอดคล้อง ticket 02 (retention → config) แต่กลไกต่างมุม: อันนี้รันก่อน Dotenv จึง config() ก็ยังไม่ได้ด้วย — literal เท่านั้น
- **headers = default ของ framework:** ยืนยันจาก `Illuminate\Http\Middleware\TrustProxies` (Laravel 13) — bitfield default = `HEADER_X_FORWARDED_FOR | HOST | PORT | PROTO | PREFIX | AWS_ELB` **ครอบ X-Forwarded-For แล้ว** ไม่ต้องส่ง `headers:` · `TrustProxies` middleware อยู่ใน global stack ตั้งแต่ default (ไม่ต้อง prepend)
- **🛑 ขอบเขต trust (fail-closed):** ห้าม trust `*` หรือ CIDR กว้าง — REMOTE_ADDR ที่ไม่ใช่ IP ที่ trust ส่ง `X-Forwarded-For` ปลอมจะ**ถูกเมิน** (ip() คืน REMOTE_ADDR เดิม) · เจอ IP proxy เพิ่มใน access.log อนาคต ค่อยเติมทีหลัง
- **Side-effect ที่ตรวจแล้ว:** `URL::temporarySignedRoute` ใน `app/Models/Image.php` จะได้ scheme `https` เมื่อ request มาผ่าน proxy ที่ส่ง `X-Forwarded-Proto: https` (ถูกต้องตามธรรมชาติของ trusted proxy) — ใน test/local (REMOTE_ADDR 127.0.0.1 ไม่ใช่ proxy ที่ trust) ไม่กระทบ · full suite ผ่านครบ
- **Tests:** `tests/Feature/TrustProxiesTest.php` ใหม่ 3 เคส — (a) REMOTE_ADDR = proxy ที่ trust + XFF client → `ip()` = client IP จริง (b) REMOTE_ADDR อื่น (127.0.0.1) ปลอม XFF → header ถูกเมิน (c) regression request ปกติไร้ header = REMOTE_ADDR เดิม · ผ่าน global middleware stack จริง (`$this->get('/up')` health route ของ framework — ไม่เพิ่ม route ใหม่) · tearDown ล้าง static trustedProxies ของ Symfony กันค่าค้างข้าม test
- **✅ Verify หลัง deploy (เป็นขั้นของ owner — ยังไม่ได้ทำ):** login จาก client 2 เครื่อง IP ต่างกัน (เช่น มือถือ + เครื่องอื่น) ต้อง**ไม่ติด 429 ร่วมกัน** — ถ้ายังติดแปลว่า proxy ส่ง XFF ไม่ครบ/ไม่ตรง IP ที่ trust ให้กลับไปดู access.log (เปลี่ยน LogFormat จด `%{X-Forwarded-For}i` ชั่วคราวเพื่อวินิจฉัย)
- **Out of scope (ตาม ticket):** รูปแบบ throttle ใต้ NAT (ticket 06) · `mod_remoteip` บน Apache · การ deploy ขึ้น server


## 🔎 Available rooms for manual move — `GET /front-desk/available-rooms` (2026-12-17)

- **ที่มา:** owner ขอ endpoint ส่งวันเข้า–ออก แล้วได้ **เลขห้องทุกห้องที่ว่างตลอดทั้งช่วง ไม่ผูกประเภทห้อง** สำหรับ admin ตัดสินใจย้ายห้องเอง · availability เดิมทั้ง 5 ตัว (`/availability`, `/availability-per-day`, …) นับเป็น **จำนวนต่อประเภท** ไม่บอกเลขห้อง จึงเลือกห้องปลายทางของ `change-room` จากมันไม่ได้
- **สัญญา:** query `check_in` + `check_out` (บังคับทั้งคู่ · `check_out` > `check_in` · ≤ 366 คืน) · **check_in ย้อนอดีตได้** (ย้ายกลางพัก — guard ของ change-room ตรวจทั้งช่วงพักของ BR รวมคืนที่ผ่านไปแล้ว) · สิทธิ์ `role:admin,staff` + re-check ใน controller (เท่ากับ change-room) · ไม่มี throttle (precedent กลุ่ม front-desk)
- **นิยาม "ว่าง" = ชุดเดียวกับ guard ของ `changeRoom` เป๊ะ (ตั้งใจ — ห้องที่ endpoint นี้แนะนำต้องผ่าน change-room):** ① ไม่มี BR ใน `holdingSlot()` ผูก `room_id` ทับช่วง ② ไม่ติด maintenance period (`freeOfPeriod(..., KIND_MAINTENANCE)`) · reserved period **ไม่บล็อก** แต่ติดธง `is_reserved` + `reserved_periods` · ใช้ shared scopes ทั้งหมด ไม่เขียนเงื่อนไขสถานะ/period เอง · ถ้าวันหน้าแก้ guard ของ change-room ต้องแก้ที่นี่คู่กัน (test สัญญาคู่ `test_listed_room_is_accepted_by_change_room_and_unlisted_room_is_rejected`)
- **ไม่ตรวจโดยตั้งใจ:** สถานะบอร์ด (คืน `status` ให้ — change-room กลางพักรับแค่ available|prep_checkin|dirty) · `max_guests` (คืนค่าให้เทียบ) · **capacity ระดับประเภทห้อง** (endpoint ไม่รู้ประเภทต้นทาง) — change-room ข้ามประเภทตรวจเองแล้ว (หัวข้อถัดไป) ห้องในรายการจึงอาจโดน 422 ตอนย้ายข้ามประเภท
- **วางที่:** `RoomMoveController::availableRooms()` (ข้างเคียง guard ที่มัน mirror — ไม่ใช่ `RoomController` ที่เป็น availability สาธารณะระดับประเภท) · route `GET /front-desk/available-rooms` ในกลุ่ม front-desk — **ไม่ใช้ `/rooms/available`** เพราะ public `/rooms/{id}` (ไม่มี where-uuid) ลงทะเบียนก่อนจะกลืน path
- **Code:** ไม่มี migration · read-only · `RoomMoveController::availableRooms()` + 1 route
- **Tests:** `AvailableRoomsForMoveTest` ใหม่ 14 เคส (ข้ามประเภท/เรียง · overlap บางคืน · half-open · BR ไม่ยึด slot 4 แบบ · BR ไม่มีห้อง · maintenance/reserved · สัญญาคู่ change-room · validation · สิทธิ์) · patch note `docs/api_patches/2026-12-17-available-rooms-for-move.md`

## 🛡️ RoomMove type-capacity guard — แก้ overbooking ใน change-room ข้ามประเภท + shift-dates (2026-12-17)

- **Bug:** `RoomMoveController::changeRoom()` ตรวจแค่ห้องกายภาพ (overlap `holdingSlot()` + maintenance period) แล้วเปลี่ยน `room_type_id` ของ BR ตามห้องใหม่ — **ไม่ตรวจความจุระดับประเภท** · ย้ายแขกข้ามประเภทเข้าห้องที่ว่างจริงได้แม้ประเภทปลายทางถูก BR ที่ยังไม่มีเลขห้อง (`room_id = null`) จองเต็มแล้ว → จำนวน BR ของประเภทนั้นเกินห้อง → `assign-rooms`/T-2 auto-assign จัดห้องไม่ลง = overbooking · write path ฝั่ง booking ทุกตัว (createBooking/addRooms/PUT BR ทั้งโหมด draft และโหมด 2) ตรวจผ่าน `sellableCapacity()` อยู่แล้ว เหลือ change-room ตัวเดียวในตระกูล tier-change ที่หลุด · พบระหว่างทำ `GET /front-desk/available-rooms` (owner ยืนยันว่าเป็น bug ให้แก้ 17/12/26)
- **Fix:** helper กลาง private `assertTypeCapacity($roomTypeId, $nights, $excludeBrId, $poolRoomId, $hint)` ใน `RoomMoveController` (call site เลือกคืนที่ต้องตรวจ) · change-room เรียกผ่าน `assertTypeCapacityForMove()` เฉพาะเมื่อ `$typeChanged` (หลัง guests cap ก่อน commit) · ไม่ผ่าน = 422 บอกวันที่ + จำนวนการจอง/ห้อง · ไม่มี write ใด ๆ เกิดขึ้น (rollback ตาม handleCatch)
- **สูตร (รายคืน n ใน `[max(check_in, วันนี้), check_out)`):** `demand(n) + 1 ≤ pool(n)`
  - `pool(n)` = ห้องประเภทปลายทางที่ไม่ติด period ใด ๆ คืนนั้น (sellable pool เดียวกับ availability) **+ ห้องปลายทางเสมอแม้ติด reserved** (admin เลือกใช้ห้องสำรองเอง ไม่แย่งห้องขาย — ธรรมเนียม change-room ที่ reserved ไม่บล็อก)
  - `demand(n)` = BR `holdingSlot()` ของประเภทปลายทางที่ค้างคืนนั้น ตัด BR ที่กำลังย้าย · **ตัด BR ที่ผูกห้องนอก pool คืนนั้น** (เช่น assign ลงห้องสำรองด้วย `include_reserved`) เพราะไม่ได้ใช้ห้องใน pool
- **ตัดสินใจที่ต่างจาก write path ฝั่ง booking (ตั้งใจ):**
  1. **รายคืน ไม่ใช่นับ BR ที่ทับทั้งช่วง** — สูตรฝั่ง booking (`existing overlapping + 1 > sellableCapacity`) นับ BR สั้น ๆ ที่หมุนเวียนในช่วงยาวรวมกัน → แขกรายเดือนกลางพักจะย้ายข้ามประเภทไม่ได้เกือบตลอด (false 422) · change-room เป็นงานหน้างานของ admin/staff จึงใช้สูตรแม่น
  2. **ไม่ตรวจคืนในอดีต** (ย้ายกลางพัก) — คืนที่ผ่านไปไม่กระทบการจัดห้องในอนาคต และกัน period/BR ค้างข้อมูลเก่าทำ false 422
  3. **ย้ายในประเภทเดิมไม่ตรวจ** — จำนวน BR ต่อประเภทไม่เปลี่ยน · กันประเภทที่ล้นอยู่แล้ว (ข้อมูลเก่า) บล็อกการย้ายหนีห้องเสีย · edge ที่ยอมรับ: ย้ายจากห้องสำรอง → ห้องขายในประเภทเดิมไม่ถูกตรวจ
  4. **ไม่รับ `include_reserved`** — pool ขยายเฉพาะห้องปลายทางตัวเดียว (ห้องที่ admin ชี้ชัด) ไม่ใช่ทั้ง pool สำรอง
- **Residual race:** ไม่ถือ lock `booking_sequences` → createBooking พร้อมกันยังแทรกได้ (ระดับเดียวกับ addRooms/updateRoom(s)/shift-dates ที่ Out of scope ของ `booking-burst-hardening`)
- **Shift-dates (`changeDates`) — bug คู่กัน (owner สั่งแก้ 17/12/26):** เดิมไม่ตรวจ type capacity ของชุดวันใหม่เลย (BR ไม่มีห้อง = ข้ามตรวจทั้งหมด · BR มีห้อง = ตรวจแค่ห้องตัวเอง) → เลื่อนเข้าคืนที่ประเภทเต็มได้ · fix: เรียก `assertTypeCapacity()` หลัง room checks ก่อน commit **เฉพาะคืนที่เพิ่งได้มา** (`nightsBetween(new) − nightsBetween(old)`) — คืนที่ซ้อนชุดเดิม BR ถือ slot อยู่แล้ว จำนวนต่อประเภทไม่เปลี่ยน (กันประเภทที่ล้นอยู่แล้วบล็อกการเลื่อนที่ไม่ได้ทำให้แย่ลง — ตรรกะเดียวกับ change-room ประเภทเดิมไม่ตรวจ) · pool room = ห้องของ BR เอง (null ถ้าไม่มีห้อง) · fixture `RoomDatesChangeTest::test_shift_confirmed_container_without_room_skips_room_check` เพิ่มห้องว่าง 1 ห้อง (ประเภท 0 ห้องจัดห้องไม่ได้ = 422 ถูกต้องตามกติกาใหม่ · intent ของ test คือข้ามตรวจห้องกายภาพ ยังคงเดิม)
- **Tests:** `RoomMoveTypeCapacityTest` ใหม่ 12 เคส — change-room 8 (bug เดิม 422 + ไม่มี write · มีที่ว่างผ่าน · รายคืนไม่ใช่ทั้งช่วง · ไม่ตรวจคืนอดีต · ห้องปลายทาง reserved เข้า pool · reserved ห้องอื่นไม่นับ · BR ในห้องสำรองไม่กิน pool · ย้ายประเภทเดิมไม่ตรวจ) + shift-dates 4 (BR ไม่มีห้อง 422 · BR มีห้อง 422 · ตรวจเฉพาะคืนใหม่ · ห้องสำรองของตัวเองเข้า pool) — ปิด guard แล้วเคส reject fail ตามคาดทั้งสอง endpoint · `ChangeRoomTest`/`RoomDatesChangeTest`/`TierChangeFamilyTest`/`FrontDeskSplitUpgradeTest` เดิมผ่านครบ · patch note อยู่ใน `docs/api_patches/2026-12-17-available-rooms-for-move.md`
