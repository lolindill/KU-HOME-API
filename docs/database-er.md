# KU HOME API — Database ER Diagram

> 📊 Entity Relationship Diagram สำหรับ KU HOME API
> อัปเดตล่าสุด: 2026-06-23 | สอดคล้องกับ commit `f657e49`

---

## 🏨 Core Business Domain

```mermaid
erDiagram
    USERS ||--o{ BOOKINGS : "user_id (who booked)"
    ORGANIZATIONS ||--o{ BOOKINGS : "organization_id (org booking, 25/09/26)"
    USERS ||--o{ HOUSEKEEPING_TASKS : "assigned_to"
    USERS ||--o{ PAYMENTS : "received_by"
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : "tokenable_id"

    ROOM_TYPES ||--o{ ROOMS : "room_type_id"
    ROOM_TYPES ||--o{ BOOKING_ROOMS : "room_type_id"

    ROOMS ||--o{ HOUSEKEEPING_TASKS : "room_id"
    ROOMS ||--o{ BOOKING_ROOMS : "room_id (nullable, assign at check-in)"

    BOOKINGS ||--|{ BOOKING_ROOMS : "booking_id"
    BOOKINGS ||--o{ PAYMENTS : "booking_id"
    BOOKINGS ||--o{ RECEIPTS : "booking_id"
    BOOKINGS ||--o{ BOOKING_CONFIRMATIONS : "booking_id"

    BOOKING_ROOMS ||--o| ADDONS : "booking_room_id"

    PAYMENTS ||--o{ RECEIPTS : "payment_id"

    HOUSEKEEPING_TASKS ||--o{ HOUSEKEEPING_PHOTOS : "task_id"
    HOUSEKEEPING_TASKS ||--o{ HOUSEKEEPING_INVENTORIES : "task_id"

    USERS {
        uuid id PK
        string name
        string email UK "composite unique (email, auth_provider)"
        string password "hashed"
        string role "default: user"
        string auth_provider "default: password — password | ku_sso | google (อนาคต)"
        string title "nullable"
        string phone "nullable"
        string nationality "default: Thai"
        string status "default: active — active | inactive (2026-11-27 แทน ver)"
        remember_token remember_token
        timestamp created_at
        timestamp updated_at
    }

    ROOM_TYPES {
        uuid id PK
        string name_en
        string name_th
        string description "nullable"
        integer max_guests
        integer max_extra_beds "NOT NULL default 0 (0 = no extra beds; extra_bed_enabled dropped 2026-12-01 - computed max>0)"
        integer extra_bed_price "default: 0"
        timestamp created_at
        timestamp updated_at
    }

    ROOMS {
        uuid id PK
        uuid room_type_id FK
        string room_number UK "unique"
        string status "default: available (lowercase)"
        integer builtin_extra_beds "default: 0"
        timestamp status_updated_at "nullable"
        uuid status_updated_by "nullable, no FK"
        timestamp created_at
        timestamp updated_at
    }

    BOOKINGS {
        uuid id PK
        string confirmation UK "unique, nullable, format: YYYYMM-XXXXX"
        uuid user_id FK "nullable, who booked — null = เฮดเปล่า/องค์กร (organization-bookings 25/09/26)"
        uuid organization_id FK "nullable, restrict — org booking ผ่าน erp lookup (25/09/26)"
        string customer_name "nullable — snapshot ผู้ติดต่อ/ผู้เข้าพัก (บังคับเมื่อ organize, 25/09/26)"
        string customer_phone "nullable — snapshot เก็บติดต่อล้วน (25/09/26)"
        string customer_email "nullable — snapshot เก็บติดต่อล้วน (25/09/26)"
        string source "default: online"
        date check_in
        date check_out
        integer total_amount "integer baht (was satang, changed 2026-09-11)"
        string discount_code "nullable — โค้ดส่วนลดที่ใช้ (27/08/26)"
        string payment_type "default: full — full | deposit | deferred (25/09/26)"
        integer deposit_amount "nullable — ยอดมัดจำตั้งเอง, null = effective 50% เฉพาะ deposit (25/09/26)"
        boolean is_paid "default: false — true เมื่อ SUM(payments) >= total_amount (25/09/26)"
        timestamp payment_deadline "nullable"
        string status "default: draft"
        timestamp created_at
        timestamp updated_at
    }

    ORGANIZATIONS {
        uuid id PK
        string erp "unique, nullable — logical FK ไป ERP ภายนอก (ไม่มี DB constraint)"
        string name
        boolean is_active "default: true — toggle แทน DELETE (PgBoolean)"
        timestamp created_at
        timestamp updated_at
    }

    BOOKING_ROOMS {
        uuid id PK
        uuid booking_id FK
        uuid room_type_id FK
        uuid room_id FK "nullable, assigned at check-in"
        date check_in
        date check_out
        string status "default: draft (state machine lives here)"
        string bed_preference "nullable, e.g. king_size (hard constraint for RoomAllocator)"
        json guests "nullable, array of {title,name,firstName,lastName,nationality}"
        string billing_address "nullable"
        string billing_comment "nullable"
        integer room_amount "default: 0, gross room price (integer baht, 27/08/26)"
        integer discount_amount "default: 0, discount of this room (integer baht, 27/08/26)"
        integer amount "default: 0, net total per room (integer baht, 03/09/26) — Σ amount == bookings.total_amount"
        timestamp created_at
        timestamp updated_at
    }

    ADDONS {
        uuid id PK
        uuid booking_room_id FK
        boolean breakfast_enabled "default: false — 🍳 19/11/26 toggle (แทน breakfast_set_100/200 int เดิม)"
        string breakfast_code "nullable — เรทจาก global_rates (code ขึ้นต้น breakfast), null เมื่อปิด"
        json extra_beds_by_night "map รายคืน {YYYY-MM-DD: qty} (แทน extra_bed int เดิม)"
        integer early_checkIn_price "default: 0"
        integer early_hours "default: 0"
        integer late_checkOut_price "default: 0"
        integer late_hours "default: 0"
        integer extra_bed_price "default: 0"
        integer breakfast_price "default: 0 — rate × nights × guests"
        timestamp created_at
        timestamp updated_at
    }

    GLOBAL_RATES {
        uuid id PK
        string rate_type "daily | daily_ku | group | month | addon (added 22/07/26, default: addon)"
        uuid room_type_id FK "nullable — null = addon rate (global), set = room rate per room type (cascade delete)"
        string code "nullable — addon: e.g. extra_bed · group: min_5_rooms/min_10_rooms · daily/daily_ku/month: null (unique constraint dropped 03/09/26)"
        string name_en
        string name_th "nullable"
        integer default_price "default: 0, integer baht"
        boolean is_active "default: true"
        timestamp created_at
        timestamp updated_at
    }

    PAYMENTS {
        uuid id PK
        uuid booking_id FK
        integer amount "integer baht (was satang until 2026-09-11)"
        string status "default: completed"
        string reference_number "nullable"
        uuid received_by FK "nullable, staff who received"
        timestamp created_at
        timestamp updated_at
    }
    🔓 UNFROZEN (19/08/26): ลบ payment_method แล้ว (flow เหลือสลิปอย่างเดียว) — receipts ยัง frozen

    RECEIPTS {
        uuid id PK
        string receipt_no UK "unique, format: YYYYMM-XXXXX"
        uuid booking_id FK
        uuid payment_id FK
        integer amount "integer baht (was satang until 2026-09-11)"
        string billing_name "nullable"
        text billing_address "nullable"
        timestamp issued_at "default: current"
        timestamp created_at
        timestamp updated_at
    }
    ❄️ FROZEN (24/07/26): legacy table — read-only. ใช้ booking_confirmations แทน

    BOOKING_CONFIRMATIONS {
        uuid id PK
        uuid booking_id FK "1:N with bookings (history)"
        string slip_image "nullable, path ของไฟล์สลิป"
        timestamp transfer_time "nullable, เวลาที่ลูกค้าแจ้งโอน"
        string status "default: pending (pending|verified|rejected)"
        uuid reviewed_by FK "nullable, admin ที่ review"
        timestamp reviewed_at "nullable"
        string review_note "nullable, เหตุผล reject"
        timestamp created_at
        timestamp updated_at
    }

    HOUSEKEEPING_TASKS {
        uuid id PK
        uuid room_id FK
        uuid assigned_to FK "nullable, housekeeping staff"
        string status "default: pending"
        text notes "nullable"
        timestamp checked_out_at "nullable"
        timestamp completed_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    HOUSEKEEPING_PHOTOS {
        uuid id PK
        uuid task_id FK
        string photo_path "storage path"
        timestamp created_at
        timestamp updated_at
    }

    HOUSEKEEPING_INVENTORIES {
        uuid id PK
        uuid task_id FK
        string item_name "e.g. towel, minibar water"
        integer actual_quantity
        string condition "default: good"
        string notes "nullable"
        timestamp created_at
        timestamp updated_at
    }

    IMAGES {
        uuid id PK
        string url "appended attribute — signed URL 15 นาที (ไม่ใช่ column)"
        uuid imageable_id "nullable, polymorphic — $hidden จาก JSON (26/10/26)"
        string imageable_type "nullable, polymorphic — $hidden จาก JSON (26/10/26)"
        timestamp created_at
        timestamp updated_at
    }

    BOOKING_SEQUENCES {
        string key PK "YYYYMM format"
        integer last_number "default: 0"
        timestamp created_at
        timestamp updated_at
    }

    RECEIPT_SEQUENCES {
        string key PK "YYYYMM format"
        bigint last_number "default: 0"
        timestamp created_at
        timestamp updated_at
    }

    PERSONAL_ACCESS_TOKENS {
        bigint id PK
        uuid tokenable_id "polymorphic"
        string tokenable_type "polymorphic"
        text name
        string token UK "unique, 64 chars"
        text abilities "nullable"
        timestamp last_used_at "nullable"
        timestamp expires_at "nullable, indexed"
        timestamp created_at
        timestamp updated_at
    }
```

---

## 🔧 Laravel System Tables

```mermaid
erDiagram
    SESSIONS }o--o| USERS : "user_id (nullable)"

    USERS {
        uuid id PK
    }

    PASSWORD_RESET_TOKENS {
        string email PK
        string token
        timestamp created_at "nullable"
    }

    SESSIONS {
        string id PK
        uuid user_id FK "nullable, indexed"
        string ip_address "nullable, max 45"
        text user_agent "nullable"
        longtext payload
        integer last_activity "indexed"
    }

    CACHE {
        string key PK
        mediumtext value
        integer expiration "indexed"
    }

    CACHE_LOCKS {
        string key PK
        string owner
        bigint expiration "indexed"
    }

    JOBS {
        bigint id PK
        string queue "indexed"
        longtext payload
        tinyint attempts "unsigned"
        integer reserved_at "nullable, unsigned"
        integer available_at "unsigned"
        integer created_at "unsigned"
    }

    JOB_BATCHES {
        string id PK
        string name
        integer total_jobs
        integer pending_jobs
        integer failed_jobs
        longtext failed_job_ids
        mediumtext options "nullable"
        integer cancelled_at "nullable"
        integer created_at
        integer finished_at "nullable"
    }

    FAILED_JOBS {
        bigint id PK
        string uuid UK "unique"
        text connection
        text exception
        timestamp failed_at "default: current"
    }
```

---

## 📌 Notes

### 🌟 Key Design Decisions

1. **Guests as JSON** (`booking_rooms.guests`)
   - รองรับผู้เข้าพักหลายคนต่อห้อง
   - Format: `[{ "title": "Mr.", "name": "สมชาย", "nationality": "Thai" }]`
   - Refactored: 2026-06-18 (ย้ายจาก `bookings` table)

2. **Amount as Integer Baht (non-decimal)**
   - `payments.amount`, `receipts.amount`, `bookings.total_amount` ใช้ `integer` หน่วย **บาทล้วน** (เช่น `1200` = 1,200 บาท)
   - Changed: 2026-06-05 (จาก `decimal` เดิม → integer satang) · 2026-09-11 (satang → integer baht ทั้งระบบ)

3. **Global Rates — Server-side Lookup** (renamed from `addon_rates`, 22/07/26)
   - `global_rates` table เก็บ default prices ทั้ง room rate (`daily` / `daily_ku` / `group` / `month` — ผูก `room_type_id`) และ addon rate (`addon` — ใช้ `code`)
   - ไม่ trust client — server lookup rates ก่อนคำนวณ

4. **Sequence Counters**
   - `booking_sequences` / `receipt_sequences` — atomic counters สำหรับ generate confirmation/receipt numbers
   - Format: `YYYYMM-XXXXX`

5. **Polymorphic Images** 🚧
   - `images.imageable_id` + `images.imageable_type`
   - Status: DRAFT (ยังไม่สมบูรณ์)

### 🏷️ Status Enums

| Field | Valid Values |
|---|---|
| `bookings.status` | `draft`, `paid`, `confirmed`, `complete` |
| `rooms.status` | `available`, `occupied`, `checkout_makeup`, `dirty`, `prep_checkin`, `maintenance`, `reserved_closed` |
| `payments.status` | `pending`, `completed`, `failed` (❄️ frozen) |
| `booking_confirmations.status` | `pending`, `verified`, `rejected` |
| `housekeeping_tasks.status` | `unassigned`, `accepted`, `in_progress`, `pending_verification`, `rejected`, `done` 🪪 (02/12/26 — เดิม doc เคยจด `pending,in_progress,done` ซึ่ง stale มานาน; machine จริงดู `HousekeepingTask::transitionStatus()`) |
| `housekeeping_inventories.condition` | `good`, `damaged`, `missing` |
| `bookings.source` | `online`, `admin`, `line` |
| `users.role` | `user`, `guest`, `ku_member`, `staff`, `admin`, `housekeeping`, `housekeeping_head` 🪪 (02/12/26), `system` |