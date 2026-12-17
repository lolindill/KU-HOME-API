# 🏨 KU HOME API Guide

> **Complete API Reference for Frontend Developers**
> Base URL: `/api/v1/`
> Auth: Laravel Sanctum (Bearer Token)

---

## 📑 Table of Contents

1. [Quick Start](#quick-start)
2. [Authentication](#authentication)
3. [User Management](#user-management)
4. [Rooms & Room Types](#rooms--room-types)
5. [Bookings](#bookings-core)
6. [Front Desk Operations](#front-desk-operations)
7. [💳 Payment types (เต็มจำนวน/มัดจำ/ค้างชำระ)](#-payment-types-เต็มจำนวน--มัดจำ--ค้างชำระ--250926)
8. [Payments & Webhooks](#payments--webhooks)
9. [Global Rates](#global-rates)
10. [Dashboard / Housekeeping](#dashboard--housekeeping)
11. [DB Models Reference](#db-models-reference)
12. [State Machines](#state-machines)
13. [Appendix](#appendix)
14. [📊 Reports & Additional Charges (ระบบรายงาน Excel 15 ฉบับ)](#-reports--additional-charges-ระบบรายงาน-excel-15-ฉบับ--051026)
15. [🧩 SRS v2 Gap Closure (REQ-007/019/023/031/033/048/051/052)](#-srs-v2-gap-closure-tickets-0107--141026)

---

## Quick Start

### Base URL

```
https://ku-home.ku.ac.th/backend/api/v1
```

### Authentication

All protected routes require a Bearer token in the `Authorization` header:

```
Authorization: Bearer <access_token>
```

Tokens are issued by `POST /api/v1/login` or `POST /api/v1/register` via Laravel Sanctum.

> ⏱️ **Token lifetime = 8 ชั่วโมง** (SRS v2 REQ-001.4, 2026-09-24): token ที่ออกไปแล้วนานเกิน 8 ชม. (config: `sanctum.expiration`, env `SANCTUM_TOKEN_EXPIRATION_MINUTES`) จะถูกปฏิเสธด้วย `401` — client ต้องพาผู้ใช้ล็อกอินใหม่. เป็น hard expiry นับจากเวลาที่ออก token (ไม่ใช่ sliding inactivity) · token แต่ละ device หมดอายุอิสระจากกัน (multi-device semantics เดิม)

### Standard Response Format

**Success** — always includes `status: "success"`:

```json
{
  "status": "success",
  "message": "Human-readable message",
  ...data fields
}
```

**Error** — always includes `status: "error"`:

```json
{
  "status": "error",
  "message": "Error description (often Thai)"
}
```

**Info** — special case for non-error informational responses:

```json
{
  "status": "info",
  "message": "..."
}
```

### Common HTTP Status Codes

| Code | Meaning                  | When                              |
|------|--------------------------|-----------------------------------|
| 200  | OK                       | Successful GET/PUT                |
| 201  | Created                  | Resource created                  |
| 400  | Bad Request              | Business rule violation           |
| 401  | Unauthorized             | Missing/invalid token             |
| 403  | Forbidden                | Wrong role or ownership           |
| 404  | Not Found                | Resource doesn't exist            |
| 422  | Unprocessable Entity     | Validation failed / rule conflict |
| 500  | Internal Server Error    | Unexpected server error           |

### Pagination Format

Used by `GET /bookings` and `GET /users`:

```json
{
  "status": "success",
  "bookings": [ ...array of items... ],
  "pagination": {
    "current_page": 1,
    "last_page": 5,
    "per_page": 15,
    "total": 73
  }
}
```

### Roles

| Role          | Description                                                |
|---------------|------------------------------------------------------------|
| `admin`       | Full access — manage users, bookings, rooms, housekeeping  |
| `user`        | Member — book & manage own bookings                        |
| `guest`       | Guest — limited access (legacy/transient)                  |
| `ku_member`   | KU member — eligible for member rates                      |
| `staff`       | Staff — operational access                                 |
| `housekeeping`| Housekeeping team — cleaning task access                   |
| `housekeeping_head` | 🪪 (02/12/26) หัวหน้าแม่บ้าน — **ตรวจรับ/ตีกลับงานอย่างเดียว** (`verify`/`reject`) · ดูรายการงานทั้งหมด + รูปหลักฐานได้ (ไม่มีสิทธิ์ assign/รับงาน/สร้าง task/รายงาน/stock) |
| `system`      | System role — automated transitions (e.g. webhook, cron)   |

> ⚠️ **Note**: Guests/non-members can **no longer** use the booking system. All users must login.

---

## Authentication

### POST `/register` — Register new member

🔒 **Public** (no auth)

**Request Body:**
```json
{
  "name": "Somchai Jaidee",
  "email": "somchai@example.com",
  "password": "SecurePass123!",
  "password_confirmation": "SecurePass123!"
}
```

**Response `201`:**
```json
{
  "status": "success",
  "message": "Registration successful",
  "access_token": "1|abcdef1234567890...",
  "token_type": "Bearer"
}
```

**Validation Rules:**
| Field                   | Rule                                    |
|-------------------------|-----------------------------------------|
| `name`                  | required, string, max 255               |
| `email`                 | required, email, unique ต่อ provider (scope `auth_provider=password` — email เดียวกันมี account แยกต่อ provider ได้ ตาม split-user model ของ KU SSO) |
| `password`              | required, string, min 8                    |

---

### POST `/login` — Login

🔒 **Public** · ⏱ Rate-limited: 5 requests/minute

**Request Body:**
```json
{
  "email": "somchai@example.com",
  "password": "SecurePass123!"
}
```

**Response `200`:**
```json
{
  "status": "success",
  "message": "Login successful",
  "access_token": "1|abcdef1234567890...",
  "token_type": "Bearer"
}
```

**Response `401`:**
```json
{
  "status": "error",
  "message": "อีเมลหรือรหัสผ่านไม่ถูกต้อง"
}
```

**Response `403`** — 🔐 บัญชีถูกปิด (`status = inactive`, 2026-11-27) · ตรวจหลังรหัสผ่านถูกเท่านั้น (รหัสผิดยังได้ `401`) · KU SSO / Google exchange ตอบ `403` แบบเดียวกัน:
```json
{
  "status": "error",
  "message": "บัญชีนี้ถูกปิดการใช้งาน กรุณาติดต่อผู้ดูแลระบบ"
}
```

---

### POST `/auth/sso/exchange` — KU SSO login (Keycloak)

🔒 **Public** · ⏱ Rate-limited: 5 requests/minute · 🎫 Design: `wayfinder/ku-sso` (decision-lock ครบ) · 📘 คู่มือฝั่ง frontend (React/TypeScript + PKCE ตัวอย่างโค้ดครบ): [`docs/sso-frontend-guide.md`](./sso-frontend-guide.md)

> Flow: SPA เปิด KU authorization endpoint รับ `code` (state ฝั่ง SPA · PKCE: SPA สร้าง code_verifier/code_challenge เอง — backend เป็นแค่ relay code_verifier ตอน exchange; live-verify 2026-09-08: KU enforce S256) → ส่ง `code` + `code_verifier` มาที่นี่ → backend แลก code + client_secret (server-to-server) → ดึง userinfo → find-or-create User (`auth_provider=ku_sso`, role `ku_member` ตอนสร้างใหม่) → ออก Sanctum token
> KU tokens **ทิ้งหมดไม่เก็บ** · Sanctum token นโยบายเดียวกับ login เดิม (ไม่ revoke ของเดิม — multi-device) · v1 ไม่มี END_SESSION

**Request Body:**
```json
{
  "code": "authorization-code-from-ku-redirect",
  "code_verifier": "dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk"
}
```

**Validation Rules:**

| Field | Rule |
|-------|------|
| `code` | required, string |
| `code_verifier` | required, string, 43–128 ตัวอักษร charset `[A-Za-z0-9-._~]` ตาม RFC 7636 §4.1 |

**Response `200`:**
```json
{
  "status": "success",
  "message": "KU SSO login successful",
  "access_token": "12|abcdef1234567890...",
  "token_type": "Bearer",
  "user": { ...user object (role: ku_member)... },
  "id_token": "eyJhbGciOi..."
}
```

**Error Map:**
| HTTP | สถานการณ์ |
|------|-----------|
| `422` | validation ของ `code` หรือ `code_verifier` (หาย / สั้น-ยาวเกิน / ตัวอักษรนอก charset) |
| `422` | `invalid_grant` — code หมดอายุ (~60 วิ)/ใช้แล้ว → SPA ต้องเริ่ม login flow ใหม่ (ห้าม retry) |
| `422` | userinfo ไม่คืน `email` (fail-closed — ไม่เดา identity จาก claim อื่น) |
| `500` | `invalid_client` — `KU_SSO_CLIENT_ID/SECRET` ใน `.env` พัง (log ไว้ ไม่ expose) |
| `502` | Keycloak ล่ม / timeout / ตอบผิดปกติ |

---

### POST `/auth/sso/google/exchange` — Google login (Google Identity / OIDC)

🔒 **Public** · ⏱ Rate-limited: 5 requests/minute · 🎫 Design: `wayfinder/google-integration` (contract sign-off 2026-10-06, ticket 06) · sibling ของ KU SSO — mirror ทุกอย่างยกเว้น role

> Flow: SPA เปิด `https://accounts.google.com/o/oauth2/v2/auth` รับ `code` (scope `openid email profile` · state ฝั่ง SPA · PKCE S256 ฝั่ง SPA สร้างเอง — Google ไม่ enforce สำหรับ web client แต่ SPA ส่ง S256 เป็น hardening) → ส่ง `code` + `code_verifier` มาที่นี่ → backend แลก code + client_secret (`client_secret_post`, `redirect_uri` จาก `GOOGLE_SSO_REDIRECT_URI` — ต้องตรง Authorized redirect URI ใน Cloud Console ทุก byte) → ดึง userinfo → find-or-create User (`auth_provider=google`, **role `user` เสมอ** — Google ไม่พิสูจน์สถานะ มก. ป้องกันส่วนลด `daily_ku` หลุด; ต่างจาก KU SSO ที่ได้ `ku_member`) → ออก Sanctum token
> Google access token ใช้ยิง userinfo รอบเดียวแล้วทิ้ง (ไม่ขอ `access_type=offline` — ไม่มี refresh token) · logout เป็น purely local (Google ไม่มี END_SESSION endpoint)

**Request Body:** เหมือน KU SSO — `{ "code": "...", "code_verifier": "..." }` (rule 43–128 ตัวอักษร charset `[A-Za-z0-9-._~]`)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Google login successful",
  "access_token": "13|abcdef1234567890...",
  "token_type": "Bearer",
  "user": { ...user object (role: user)... },
  "id_token": "eyJhbGciOi..."
}
```

**Error Map:**
| HTTP | สถานการณ์ |
|------|-----------|
| `422` | validation ของ `code` หรือ `code_verifier` (หาย / สั้น-ยาวเกิน / ตัวอักษรนอก charset) |
| `422` | `invalid_grant` — code หมดอายุ/ใช้แล้ว (single-use) → SPA เริ่ม login flow ใหม่ (ห้าม retry) |
| `422` | ไม่มี claim `email` หรือ `email_verified !== true` (fail-closed — Google ยืนยันอีเมลได้จริง ต่างจาก KU SSO) |
| `500` | `invalid_client` — `GOOGLE_SSO_CLIENT_ID/SECRET` ใน `.env` พัง (log ไว้ ไม่ expose) |
| `500` | `redirect_uri_mismatch` ที่ token endpoint — config ไม่ตรงกันระหว่าง SPA/API (ไม่ใช่ความผิด user) |
| `502` | Google ล่ม / timeout / ตอบผิดปกติ |

---

### POST `/logout` — Logout

🔒 **Auth required**

Revokes the current access token.

**Response `200`:**
```json
{
  "status": "success",
  "message": "Logout successful"
}
```

---

## User Management

### GET `/me` — Get current user profile

🔒 **Auth required**

**Response `200`:**
```json
{
  "status": "success",
  "message": "User profile fetched successfully",
  "user": {
    "id": "uuid-string",
    "name": "Somchai Jaidee",
    "email": "somchai@example.com",
    "auth_provider": "password",
    "role": "user",
    "title": "นิสิต",
    "phone": "0812345678",
    "nationality": "Thai",
    "status": "active",
    "avatar": null,
    "created_at": "2026-06-19T10:00:00.000000Z",
    "updated_at": "2026-06-19T10:00:00.000000Z"
  }
}
```

> `status` = `active` | `inactive` (2026-11-27 แทน legacy `ver`) · `auth_provider` = `password` | `ku_sso` | `google` (split-user model — email ซ้ำข้าม provider ได้) · `avatar` = Image object พร้อม signed `url` (อายุ 15 นาที) หรือ `null` ถ้ายังไม่ได้ตั้ง · `password`/`remember_token` ไม่ถูก expose เสมอ

---

### PUT `/profile` — Update own profile

🔒 **Auth required**

> 🛡️ Users **cannot** change their own `role` or `status` — ต้องผ่าน admin endpoints (`PUT /users/{id}`, `PATCH /users/{id}/status`) · ส่ง `status` มาจะถูกเมิน
>
> 🔒 **SSO email lock (2026-11-11):** account `auth_provider = ku_sso` | `google` ส่ง field `email` → **422** — email เป็น identity anchor ที่ผูกกับผู้ให้บริการต้นทาง (ระบบใช้ email ค้นหา account ตอน SSO login ถ้าแก้แล้วจะกลายเป็น account ใหม่ซ้ำ) · password account (`auth_provider = password`) เปลี่ยนเองได้ตามปกติ · admin ยังแก้ email ของ SSO user ได้ผ่าน `PUT /users/{id}`

**Request Body (all fields optional, JSON):**
```json
{
  "name": "Somchai Newname",
  "email": "somchai.new@example.com",
  "password": "NewPassword123!",
  "title": "ดร.",
  "phone": "0812345678",
  "nationality": "Thai"
}
```

**Validation:**
- `name` — ถ้าส่งมาต้องไม่ว่าง (max 255)
- `email` — ถ้าส่งมาต้องเป็น format email (unique ต่อ `auth_provider`) · **ห้ามสำหรับ SSO account (422)**
- `password` — ถ้าส่งมา min 8 ตัวอักษร
- `title` / `phone` / `nationality` — string สูงสุด 255 (nullable)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Profile updated successfully",
  "user": { ...updated user object (รวม avatar)... }
}
```

---

### POST `/profile/avatar` — Upload / replace own avatar 🖼️

🔒 **Auth required** (ทุก role) · Throttle: `10,1` · **(2026-11-11)**

Multipart form — field `file`: รูปภาพ `jpeg` / `png` / `jpg` / `webp` ขนาดไม่เกิน **2MB**

อัปโหลดซ้ำ = **แทนที่** — avatar เก่าถูกลบ (row + ไฟล์) อัตโนมัติ · 1 user มี avatar เดียวเสมอ

**Response `201`:**
```json
{
  "status": "success",
  "message": "อัปเดตรูปโปรไฟล์เรียบร้อยแล้ว",
  "data": {
    "id": "image-uuid",
    "file_name": "avatar.png",
    "mime_type": "image/png",
    "size": 12345,
    "url": "http://localhost/api/v1/images/<image-uuid>/file?expires=...&signature=...",
    "created_at": "2026-11-11T00:00:00.000000Z"
  }
}
```

> ดูไฟล์จริงผ่าน `GET /images/{id}/file` (signed URL อายุ 15 นาที + Bearer token) — **เจ้าของโปรไฟล์ + admin เท่านั้น** คนอื่น 403 · URL หมดอายุแล้วดึงใหม่ผ่าน `GET /me` จะได้ `user.avatar.url` สดทุกครั้ง

**Errors:** `401` ไม่ login · `422` ไม่ใช่รูป / ไม่รองรับ mimes / เกิน 2MB · `500` อัปโหลดล้มเหลว (ไฟล์ถูก rollback)

---

### DELETE `/profile/avatar` — Remove own avatar 🖼️

🔒 **Auth required**

ลบ avatar (row + ไฟล์บน private disk)

**Response `200`:**
```json
{
  "status": "success",
  "message": "ลบรูปโปรไฟล์เรียบร้อยแล้ว"
}
```

**Errors:** `404` ยังไม่มี avatar ให้ลบ

---

### GET `/users` — List all users (Admin)

🔒 **Admin only**

**Query Params:**
- Pagination automatic (15 per page)
- `auth_provider` (optional) — กรองเฉพาะ provider (`password` | `ku_sso` | `google`) · 🎫 split-user model: email เดียวมีได้หลาย account ข้าม provider (2026-09-07)
- `status` (optional) — กรองสถานะบัญชี (`active` | `inactive`) · 🔐 2026-11-27

> ทุก user object serialize รวม field `auth_provider` (`password` เริ่มต้นสำหรับ user เก่า · `ku_sso` สำหรับ account ที่เกิดจาก KU SSO login · `google` สำหรับ account ที่เกิดจาก Google login)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Users fetched successfully",
  "users": {
    "data": [ ...array of user objects... ],
    "current_page": 1,
    "last_page": 3,
    "per_page": 15,
    "total": 42
  }
}
```

---

### POST `/users` — Create user (Admin)

🔒 **Admin only**

**Request Body:**
```json
{
  "name": "New User",
  "email": "new@example.com",
  "password": "Password123!",
  "role": "user"
}
```

> user ที่สร้างเป็น `status: "active"` เสมอ — ส่ง `status` มาจะถูกเมิน (ปิดบัญชีผ่าน `PATCH /users/{id}/status`)

**Response `201`:**
```json
{
  "status": "success",
  "message": "สร้างผู้ใช้เรียบร้อยแล้ว",
  "user": { ...user object... }
}
```

---

### GET `/users/{id}` — Get user by ID (Admin)

🔒 **Admin only**

**Path Params:** `id` (UUID)

**Response `200`:**
```json
{
  "status": "success",
  "message": "User fetched successfully",
  "user": { ...user object... }
}
```

**Response `404`:** User not found

---

### PUT `/users/{id}` — Update user (Admin)

🔒 **Admin only**

**Request Body (all optional):**
```json
{
  "name": "Updated Name",
  "email": "updated@example.com",
  "password": "NewPassword!",
  "role": "admin"
}
```

> `status` แก้ทาง endpoint นี้ไม่ได้ (ถูกเมิน) — ใช้ `PATCH /users/{id}/status` ซึ่ง revoke token ให้ด้วย

**Response `200`:**
```json
{
  "status": "success",
  "message": "อัปเดตข้อมูลสำเร็จเรียบร้อยแล้ว",
  "user": { ...updated user... }
}
```

---

### DELETE `/users/{id}` — Delete user (Admin)

🔒 **Admin only**

**Response `200`:**
```json
{
  "status": "success",
  "message": "ลบผู้ใช้เรียบร้อยแล้ว"
}
```

---

### PATCH `/users/{id}/status` — Activate / deactivate user (Admin)

🔒 **Admin only** · 🔐 2026-11-27 — แทน `PUT /users/{id}/verify` เดิม (legacy `ver` ถูก drop · route เดิมตอบ `404`)

**Request Body:**
```json
{
  "status": "inactive"
}
```

| Field    | Rule |
|----------|------|
| `status` | required, `active` \| `inactive` |

ผลของ `inactive`:
- ลบ token ทุกตัวของ user ทันที (kick ออกทุก device) · token ที่ค้างจากทางอื่นถูกปฏิเสธ `401` ทุก route ที่ต้อง login
- login ทุกช่องทาง (`/login`, `/auth/sso/exchange`, `/auth/sso/google/exchange`) ตอบ `403`
- ข้อมูลอื่น (booking ฯลฯ) ไม่ถูกแตะ — ตั้งกลับเป็น `active` แล้ว login ใหม่ได้ตามปกติ

**Response `200`:**
```json
{
  "status": "success",
  "message": "ปิดการใช้งานบัญชีผู้ใช้เรียบร้อยแล้ว",
  "user": { ...user with updated status... }
}
```

**Response `422`:** `status` ไม่ถูกต้อง · หรือ admin พยายามปิดบัญชีตัวเอง

---

## Rooms & Room Types

### GET `/rooms` — List all rooms

🔒 **Public**

**Response `200`:**
```json
{
  "status": "success",
  "message": "All rooms fetched successfully",
  "total_rooms": 50,
  "rooms": [
    {
      "id": "uuid",
      "room_number": "101",
      "room_type_id": "uuid",
      "room_type_name": "Standard",
      "status": "available",
      "active_periods": [
        { "id": "uuid", "kind": "maintenance", "start_date": "2026-09-24", "end_date": null }
      ],
      "status_updated_at": "2026-06-19T08:00:00.000000Z"
    }
  ]
}
```

> 🗓️ **(2026-09-24 — room-state-periods):** ⚠️ key `is_reserved` ถูกถอดพร้อม column — badge "ห้องสำรอง/ซ่อมแซม" ใช้ **`active_periods`** (period active **วันนี้** เท่านั้น · อ่านรายทั้งหมดได้ที่ `GET /rooms/{id}/periods`)

---

### GET `/rooms/status` — Room status overview

🔒 **Public**

**Query Params:**
- `status` (optional) — Filter by status: `available`, `occupied`, `checkout_makeup`, `prep_checkin`, `dirty` *(🗓️ 2026-09-24: `maintenance`/`reserved_closed` ถูกถอดออกจาก state machine — จัดการผ่าน periods)*

**Response `200`:**
```json
{
  "status": "success",
  "message": "Room status list fetched successfully",
  "total_rooms": 12,
  "rooms": [
    {
      "room_number": "101",
      "room_type": "Standard",
      "status": "available",
      "last_updated": "2 hours ago"
    }
  ]
}
```

---

### GET `/rooms/{id}` — Get room by ID

🔒 **Public**

**Response `200`:**
```json
{
  "status": "success",
  "message": "Room fetched successfully",
  "room": {
    "id": "uuid",
    "room_number": "101",
    "room_type_id": "uuid",
    "room_type_name": "Standard",
    "status": "available",
    "active_periods": [],
    "status_updated_at": "2026-06-19T08:00:00.000000Z"
  }
}
```

**Response `404`:** Room not found

---

### 🗓️ Room state periods — ห้องสำรอง/ซ่อมแซม เป็นช่วงเวลา (2026-09-24)

"ห้องสำรอง" (kind=`reserved`) และ "ซ่อมแซม" (kind=`maintenance`) เป็น **ช่วงวันที่** บนตาราง `room_state_periods` — ไม่ใช่สถานะ (สถานะ `maintenance`/`reserved_closed` ถูกถอดจาก machine แล้ว) · derived ตอน query ไม่มี sweep · `end_date` **nullable** (เปิดปลาย) และ **exclusive** เหมือน `check_out` · กฎเหล็ก: maintenance period ตัดเด็ดขาดทุก path · reserved period override ได้ด้วย flag `include_reserved` (admin) · spec ครบที่ `wayfinder/room-state-periods/spec.md`

| Endpoint | สิทธิ์ |
|---|---|
| `GET /rooms/{roomId}/periods` | admin + staff (เห็นทุก kind) |
| `POST /rooms/{roomId}/periods` | kind=`maintenance`: admin+staff · kind=`reserved`: **admin เท่านั้น** (staff → 403) |
| `PATCH /rooms/{roomId}/periods/{periodId}` | เช่นเดียวกัน (แก้ได้เฉพาะ `start_date`/`end_date` — **kind immutable**) |
| `DELETE /rooms/{roomId}/periods/{periodId}` | เช่นเดียวกัน — hard delete + audit log |

**Body (POST):** `{ "kind": "reserved|maintenance", "start_date": "YYYY-MM-DD", "end_date": "YYYY-MM-DD|null" }` — `start_date` ย้อนอดีตได้ · เมื่อใส่ `end_date` ต้อง `>= วันนี้` และ `> start_date` (ห้าม period หมดทั้งช่วง)

**กฎหลัก:**
- **same-kind overlap → auto-merge:** row เดิมถูกขยายครอบ union (id/created_by คงเดิม) · ซ้อนข้างในไม่ขยาย = ตอบ row เดิมตามสภาพ · ชน row เปิดปลาย = ยังเปิดปลาย · PATCH ใช้กฎเดียวกัน
- **ต่าง kind ร่วมอยู่ได้** — ช่วงทับ maintenance ชนะทุก semantics (availability/check-in/include_reserved)
- **ผลต่อ booking (POST และ PATCH — เฉพาะวันที่ครอบใหม่):** draft booking ที่ BR ของห้องนี้ overlap → **ลบทันที** + audit `draft → deleted` · confirmed/checked_in → ไม่แตะ แค่รายงาน · PATCH หดวัน = ไม่แตะ booking ในช่วงเดิม
- **Audit:** ทุกเหตุการณ์เขียน `status_change_logs` entity_type `room_state_period` (from/to = ช่วงวันที่ `YYYY-MM-DD..YYYY-MM-DD|NULL`, note = created/merged/extended/shortened/deleted)
- **ผลต่อ availability:** summary ตัดห้องที่ period ทับช่วงที่ขอ · per-day calendar ยัด period เข้า occupied matrix รายวัน · allocator ไม่ assign ห้องติด period ในช่วง · check-in reject ห้องติด **maintenance** period ทับช่วงพัก (reserved ผ่าน) · walk-in: maintenance → reject เสมอ, reserved → ผ่านเมื่อ admin ส่ง `include_reserved`

**Response `201` (POST) / `200` (PATCH):**
```json
{
  "status": "success",
  "message": "Room state period created successfully",
  "period": { "id": "uuid", "room_id": "uuid", "kind": "maintenance", "start_date": "2026-09-24", "end_date": null, "created_by": "uuid", "created_at": "...", "updated_at": "..." },
  "merged": false,
  "deleted_drafts": ["booking-uuid"],
  "affected_bookings": [
    { "booking_id": "uuid", "confirmation_number": "KU-2026-000123", "status": "confirmed", "check_in": "2026-09-25", "check_out": "2026-09-27" }
  ]
}
```

---

### 🏨 Flag `include_reserved` — ใช้ห้องสำรอง (reserved period) ครบ 5 surfaces (2026-09-24)

Admin ส่ง flag `include_reserved=true` เพื่อให้ pool ต่าง ๆ รวม **ห้องติด reserved period** (นิยามดูหัวข้อ Room state periods ด้านบน) — กฎหัวใจ: **maintenance period ถูกตัดเสมอทุกกรณี** flag ขยาย pool เฉพาะกลุ่ม reserved · spec ครบที่ `wayfinder/reserved-room-pool/spec.md`

**สัญญาของ param (ทุก surface กฎเดียวกัน — single source of truth ที่ `App\Support\IncludeReservedGate`):**
- boolean, **request-scoped** — query param บน GET / body field บน POST/PUT · **ไม่ persist ลง booking ใด ๆ** (flag มีชีวิตเท่า request เดียว)
- มีผล **เฉพาะ role `admin`** (ตรวจใน controller — routes availability เป็น public ไม่มี role middleware ให้ยืม)
- **Non-admin / anonymous ส่งมา → เมยายีเงียบ ๆ ไม่ 403** — response เหมือนไม่ส่ง flag ทุกไบต์ · ค่าที่ไม่ใช่ boolean ถือว่าไม่ได้ส่ง (จึงไม่เคยได้ 422 จาก flag นี้)
- ไม่มีใครส่ง flag → ทุก response **byte-identical** กับเดิม (backward compatible)

**5 surfaces:**

| # | Surface | พฤติกรรมใต้ flag (admin) |
|---|---|---|
| 1 | `GET /availability` (summary + king) | `available_rooms` **ถูกแทนที่** ด้วย extended pool (sellable + reserved − booked) + ฟิลด์โปร่งใส `sellable_rooms` / `reserved_rooms` + `search_criteria.include_reserved: true` · king counters กฎเดียวกัน |
| 2 | Calendar 4 endpoints (`/availability-per-day`, `/availability-ranges`, `/unavailable-dates`, `/unavailable-ranges`) | occupied matrix รายวันนับ **เฉพาะ maintenance period** — วันที่ reserved period ครอบ ห้องกลับมาขายได้ · response เพิ่ม `search_criteria.include_reserved: true` (top-level คู่ `start_date`/`end_date`) |
| 3 | Booking capacity checks 4 จุด (`POST /bookings`, `POST /bookings/{id}/rooms`, `PUT /bookings/{id}/rooms/{roomId}`, `PUT /bookings/{id}/rooms`) | denominator = **sellable pool ต่อช่วงเข้าพักของแต่ละ BR** — flag ขยายเป็น sellable + reserved (และคือ bug fix ด้านล่าง) |
| 4 | `PUT /bookings/{bookingId}/assign-rooms` (auto-assign → allocator) | allocator โหลด pool ตัดเฉพาะ maintenance — ห้องติด reserved period ถูก assign เข้า booking ได้ |
| 5 | `POST /front-desk/walk-in` | ห้องที่มี reserved period ทับช่วงเข้าพัก → ผ่านได้ (route admin-only อยู่แล้ว — maintenance period ยัง reject เสมอ) |

**🐛 Bug fix denominator (มาพร้อมกัน — ไม่ต้องส่ง flag ก็ได้ผล):** เดิม booking capacity checks นับ **ห้องกายภาพทั้ง type** เป็น denominator — รวมห้องที่ติด period ซึ่งจองแล้วจะ assign ห้องไม่ได้ → user จองทะลุ capacity ที่ขายได้จริงแล้วไปตันตอน assign วันนี้ทั้ง 4 จุดนับจาก **sellable pool ต่อช่วงเข้าพักจริงของแต่ละ BR** (ตัด maintenance เสมอ + ตัด reserved เว้นแต่ admin ส่ง flag · draft ที่หมดเวลาไม่ถูกนับ — `holdingSlot()`) — ปิดช่อง overbooking-past-sellable ตั้งแต่หน้าจอง

**พฤติกรรมที่ตั้งใจไว้:**
- assign / walk-in แตะแค่ `booking_rooms.room_id` — สถานะกายภาพของห้อง + period row **ไม่ถูกแตะ** (ห้องสำรองวิ่ง lifecycle ปกติ ไม่มี auto-flip)
- ไม่ persist: create ด้วย flag แต่ assign-rooms ภายหลังไม่ส่ง flag → อาจ 422 เมื่อเหลือแต่ห้องสำรอง (**fail-safe** — ระบบไม่ดึงห้องสำรองเอง)
- การเพิ่ม/ถอดห้องเข้า pool สำรองทำผ่าน CRUD `/rooms/{roomId}/periods` เท่านั้น — flag ไม่เปลี่ยน pool membership ถาวร

**🎟️ Runbook ห้องสำรอง (Operations — front desk / admin):**
- **ทางเลือก 1 — กันห้องไว้เป็นช่วง (pool membership):** สร้าง reserved period ด้วย `POST /rooms/{roomId}/periods` (`kind: "reserved"` — admin เท่านั้น) แล้วถอดด้วย `PATCH` / `DELETE .../periods/{periodId}` เมื่อจะปล่อยขาย — auto-merge ถ้าช่วงทับกันเอง ดูรายละเอียดหัวข้อ Room state periods ด้านบน
- **ทางเลือก 2 — ใช้ห้องสำรองทันที (ภายใต้ period ที่มีอยู่):** ส่ง `include_reserved=true` บน walk-in หรือ assign-rooms (ดูเลข mobilizable ก่อนได้จาก `GET /availability` ใต้ flag)
- อย่าแก้สถานะกายภาพห้องเพื่อ "หลอก" pool — period เป็น single source of truth ของห้องสำรอง (โมเดลเต็ม: `wayfinder/room-state-periods/`)

---

### PUT `/rooms/{id}/status` — Update room status

🔒 **Admin only**

Uses **state machine** — invalid transitions are rejected (see [Room State Machine](#room-state-machine)).

**Request Body:**
```json
{
  "status": "prep_checkin"
}
```

**Allowed `status` values:** `available`, `occupied`, `checkout_makeup`, `prep_checkin`, `dirty` *(🗓️ 2026-09-24: `maintenance`/`reserved_closed` ถูกถอด — "ซ่อมแซม/ห้องสำรอง" จัดการผ่าน `/rooms/{id}/periods` แทน)*

**Response `200`:**
```json
{
  "status": "success",
  "message": "Room status updated to 'prep_checkin' successfully!",
  "room_id": "uuid",
  "room_number": "101",
  "old_status": "available",
  "new_status": "prep_checkin",
  "status_updated_at": "2026-06-19T10:30:00.000000Z",
  "status_updated_by": "admin-uuid"
}
```

---

### GET `/room-types` — List all room types

🔒 **Public**

**Response `200`:**
```json
{
  "status": "success",
  "message": "All room types fetched successfully",
  "total_types": 3,
  "room_types": [
    {
      "id": "uuid",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "description": "ห้องซูพีเรียร์ขนาด 28 ตร.ม.",
      "max_guests": 2,
      "extra_bed_enabled": false,
      "max_extra_beds": 0,
      "extra_bed_price": "0.00",
      "rates": {
        "daily": {
          "general": "1000.00",
          "ku_member": "800.00"
        },
        "group": {
          "min_5_rooms": "750.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "15000.00"
      },
      "created_at": "...",
      "updated_at": "..."
    }
  ]
}
```

---

### GET `/room-types/{id}` — Get room type by ID

🔒 **Public**

**Response `200`:**
```json
{
  "status": "success",
  "message": "Room type fetched successfully",
  "room_type": {
    "id": "uuid",
    "name_en": "Deluxe",
    "name_th": "ห้องดีลักซ์",
    "description": "ห้องดีลักซ์",
    "max_guests": 2,
    "extra_bed_enabled": true,
    "max_extra_beds": 1,
    "extra_bed_price": "500.00",
    "rates": {
      "daily": {
        "general": "1200.00",
        "ku_member": "1000.00"
      },
      "group": {
        "min_5_rooms": "900.00",
        "min_10_rooms": "750.00"
      },
      "monthly": "18000.00"
    },
    "created_at": "...",
    "updated_at": "..."
  }
}
```

---

### GET `/availability` — Check room availability

🔒 **Public**

**Query Params:**
- `check_in` (optional, date, ≥ today) — default: today
- `check_out` (optional, date, > check_in) — default: tomorrow
- `max_guests` (optional, integer, ≥ 1) — กรองเอาเฉพาะ room type ที่รองรับจำนวนแขก >= ค่าที่ส่ง (เทียบกับคอลัมน์ `max_guests` ของ room type)
- `bed_type` (optional, in: `king_size`) — 🌟 (09/09/26) ส่ง `bed_type=king_size` เพื่อนับ availability เฉพาะ**ห้องเตียง king** (ชั้น 8 ทุกห้อง + Suite ทุกชั้น 🛏️ 02/12/26) — ส่งค่าอื่น → `422`. ไม่ส่ง → พฤติกรรมเดิมทุกอย่าง
- 🏨 `include_reserved` (optional, boolean) — (24/09/26) admin เท่านั้น — pool รวมห้องติด reserved period ของช่วง (ดูสัญญาเต็มหัวข้อ "Flag `include_reserved`" ด้านบน): `available_rooms` ถูกแทนด้วย extended pool + ฟิลด์ `sellable_rooms`/`reserved_rooms` + `search_criteria.include_reserved: true` · non-admin/anonymous ส่ง = เมยายีเงียบ ๆ (ไม่ 422) · maintenance period ถูกตัดเสมอ

**Semantics:**
- `available_rooms` = `max(0, rooms_count − booked_rooms_count)`
  - `rooms_count` = ห้องที่ `status='available'` ของ room type นั้น (snapshot ณ ตอนนี้)
  - `booked_rooms_count` = booking_rooms ที่ status ∈ (draft, confirmed, checked_in) และ overlap `[check_in, check_out)` — half-open `check_in < checkOut AND check_out > checkIn`
- 🌟 **`bed_type=king_size` mode (09/09/26):** `available_rooms` เปลี่ยนความหมายเป็น `max(0, king_total_rooms − king_occupied)` และ response เพิ่ม 2 ฟิลด์โปร่งใส:
  - `king_total_rooms` = ห้อง `bed_type='king_size'` ที่ **ไม่ติด period** (maintenance period ตัดเสมอ · reserved period ตัดเว้นแต่ admin ส่ง `include_reserved` — 🗓️ 2026-09-24 room-state-periods; เดิมกรอง `status NOT IN (maintenance, reserved_closed)`) — lifecycle status ไม่ถูกกรอง (คง semantics เดิม)
  - `king_occupied` = booking_rooms ที่ status ∈ (draft, confirmed, checked_in) + overlap ช่วงค้น โดย **hybrid ตาม lifecycle** (เพราะ `room_id` ถูก assign เฉพาะหลัง booking `paid`/`confirmed`):
    - ก่อน assign: BR `bed_preference='king_size'` และ `room_id` ยัง null → นับ (allocator บังคับห้อง king — hard constraint)
    - หลัง assign: BR ที่ห้องที่ assign จริงมี `bed_type='king_size'` → นับ (BR no-preference อาจลง king ได้)
    - BR ลอย (ไม่มี preference และยังไม่ assign) ไม่นับเป็น king — allocator อาจจัด twin ก็ได้
  - `search_criteria` เพิ่ม `bed_type: "king_size"` echo กลับ
- `room_type` object embed ฟิลด์เต็ม (`max_guests`, `extra_bed_*`, `rates`) เพื่อให้ frontend มีข้อมูลครบโดยไม่ต้องเรียก `/room-types` แยก (ทั้ง top-level และ embedded `room_type` มี `rates` object ในรูป baht string ทศนิยม 2 ตำแหน่ง)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Room availability fetched successfully",
  "room_types": [
    {
      "room_type_id": "uuid",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "available_rooms": 8,
      "rates": {
        "daily": {
          "general": "1000.00",
          "ku_member": "800.00"
        },
        "group": {
          "min_5_rooms": "750.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "15000.00"
      },
      "room_type": {
        "id": "uuid",
        "name_en": "Superior",
        "name_th": "ห้องซูพีเรียร์",
        "max_guests": 2,
        "extra_bed_enabled": false,
        "max_extra_beds": 0,
        "extra_bed_price": "0.00",
        "rates": {
          "daily": {
            "general": "1000.00",
            "ku_member": "800.00"
          },
          "group": {
            "min_5_rooms": "750.00",
            "min_10_rooms": "750.00"
          },
          "monthly": "15000.00"
        }
      },
      "search_criteria": {
        "check_in": "2026-06-19",
        "check_out": "2026-06-20",
        "max_guests": 2
      }
    }
  ]
}
```
> 💡 `max_guests` ใน `search_criteria` เป็น `null` ถ้าไม่ได้ส่งมา
> 🗓️ **(2026-09-24 room-state-periods):** `rooms_count` = ห้อง `status='available'` **ที่ไม่ติด period** (maintenance/reserved) ทับช่วง `[check_in, check_out)` ที่ขอ — pool เป็นช่วงวันที่แล้ว ไม่ใช่ snapshot ถาวรอีกต่อไป

**Response `200` (โหมด `bed_type=king_size` — ฟิลด์ที่ต่างจากปกติ):**
```json
{
  "room_type_id": "uuid",
  "name_en": "Superior",
  "available_rooms": 4,
  "king_total_rooms": 5,
  "king_occupied": 1,
  "search_criteria": {
    "check_in": "2026-09-10",
    "check_out": "2026-09-12",
    "max_guests": null,
    "bed_type": "king_size"
  }
}
```
> 💡 ไม่ส่ง `bed_type` → ไม่มี `king_total_rooms`/`king_occupied` และ `search_criteria` ไม่มี `bed_type` (payload เหมือนเดิมทุกไบต์). Endpoints availability อื่นๆ (`/availability-per-day`, `/availability-ranges`, `/unavailable-*`) ยัง**ไม่รองรับ** `bed_type` — ขยายภายหลังถ้า frontend ต้องการ

**Response `200` (admin ส่ง `include_reserved=true` — ฟิลด์ที่ต่างจากปกติ, 🏨 24/09/26):**
```json
{
  "room_type_id": "uuid",
  "name_en": "Superior",
  "available_rooms": 9,
  "sellable_rooms": 8,
  "reserved_rooms": 2,
  "search_criteria": {
    "check_in": "2026-09-24",
    "check_out": "2026-09-26",
    "max_guests": null,
    "include_reserved": true
  }
}
```
> 💡 `available_rooms` = `sellable_rooms + reserved_rooms − booked` (extended pool) — ไม่ใช่ `max(0, sellable − booked)` แบบปกติ · `reserved_rooms` = ห้อง `status='available'` ที่มี reserved period ทับช่วง (ห้องที่ทับ maintenance period ด้วย **ไม่ถูกนับ** — กฎเหล็ก) · ไม่ส่ง flag → ไม่มี `sellable_rooms`/`reserved_rooms` และ `search_criteria` ไม่มี `include_reserved` (byte-identical) · non-admin ส่ง flag → payload เท่าไม่ส่ง · ใช้คู่ `bed_type=king_size` ได้ (king_total สะท้อน extended pool ให้)

---

### GET `/availability-per-day` — Per-day availability calendar

🔒 **Public**

คืนจำนวนห้องว่างรายวัน × ทุก room type สำหรับทำ calendar view (แต่ละค่า = จำนวนห้องที่ขายได้ "คืนนั้น"). ทำงานคู่กับ `/availability` ที่คืนเลขเดียวต่อ range.

**Query Params:**
- `start_date` (optional, date, ≥ today) — default: `today`
- `end_date` (optional, date, ≥ start_date) — default: `start_date + 6 เดือน` (~183 วัน)
- 🛡️ Cap: `(end_date − start_date) ≤ 365 คืน` (สูงสุด 366 วัน) — เกินปฏิเสธด้วย `422`
- 🏨 `include_reserved` (optional, boolean) — (24/09/26) admin เท่านั้น (ดูสัญญาเต็มหัวข้อ "Flag `include_reserved`" ด้านบน) — occupied matrix รายวันนับเฉพาะ **maintenance period** (ห้องติด reserved period กลับมาขายในวันที่ period ครอบ) · response เพิ่ม `search_criteria: { "include_reserved": true }` top-level · non-admin ส่ง = เมยายีเงียบ ๆ · ไม่ส่ง flag → byte-identical

**Semantics:**
- แต่ละค่า = `max(0, total_rooms − occupied)` ของคืนนั้น
- `total_rooms` = **ห้องกายภาพทั้งหมดของ type** (🗓️ 2026-09-24: เดิมกรอง `status NOT IN (maintenance, reserved_closed)` — วันนี้ห้องที่ติด period ถูกตัดที่ `occupied` รายวันแทน)
- `occupied` = booking_rooms ที่ status ∈ (draft, confirmed, checked_in) และ overlap คืนนั้น — half-open `check_in ≤ D < check_out` (วัน check-out ว่างเสมอ) **+ room_state_periods ที่ครอบคืนนั้น (ทุก kind)** — วันไหน period ครอบ วันนั้นห้องหาย วันอื่นขายปกติ

**Response `200`:**
```json
{
  "status": "success",
  "message": "Per-day availability fetched successfully",
  "start_date": "2026-08-10",
  "end_date": "2026-08-12",
  "room_types": [
    {
      "room_type_id": "uuid",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "rates": {
        "daily": {
          "general": "1000.00",
          "ku_member": "800.00"
        },
        "group": {
          "min_5_rooms": "750.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "15000.00"
      },
      "2026-08-10": 39,
      "2026-08-11": 39,
      "2026-08-12": 40
    },
    {
      "room_type_id": "uuid",
      "name_en": "Deluxe",
      "name_th": "ห้องดีลักซ์",
      "rates": {
        "daily": {
          "general": "1200.00",
          "ku_member": "1000.00"
        },
        "group": {
          "min_5_rooms": "900.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "18000.00"
      },
      "2026-08-10": 50,
      "2026-08-11": 50,
      "2026-08-12": 50
    }
  ]
}
```
> 💡 Key รายวัน (`YYYY-MM-DD`) เป็น dynamic ตามช่วงที่ส่งมา

**Response `422`:**
```json
// start_date ก่อนวันนี้ หรือ format วันที่ไม่ถูกต้อง
{
  "status": "error",
  "message": "The start date field must be a date after or equal to today.",
  "errors": { "start_date": ["The start date field must be a date after or equal to today."] }
}

// ช่วงเกิน 365 คืน
{
  "status": "error",
  "message": "Date range cannot exceed 366 days"
}
```

**ตัวอย่าง curl:**
```bash
curl -s -H "Accept: application/json" \
  "http://localhost:8000/api/v1/availability-per-day?start_date=2026-08-10&end_date=2026-08-12"
```

> 🌟 **อัปเดต 2026-09-24 (room-state-periods):** ข้อจำกัดเดิมเรื่อง maintenance schedule หายไปแล้ว — วันนี้ calendar **future-aware จริง** เพราะ period (reserved/maintenance) เข้า occupied matrix รายวัน: วันไหน period ครอบ วันนั้นห้องหาย วันที่หลัง period จบขายปกติ → ตรงกับการกดจองจริง ป้องกัน over-promise

---

### GET `/availability-ranges` — Sold-out intervals per room type

🔒 **Public**

คืน intervals (ช่วงติดกัน) ของวันที่ห้องเต็ม (sold-out) **แยกราย room_type** ในรูป `{start_date, end_date}`. เบากว่า `/availability-per-day` เพราะไม่คืนจำนวนห้องว่างรายวัน — ใช้สำหรับปฏิทิน frontend disable วันที่จองไม่ได้เฉพาะประเภทนั้น.

**Query Params:** เหมือน `/availability-per-day` (`start_date`/`end_date` optional — default `today` → `+6 เดือน`, cap 365 คืน · 🏨 รวม `include_reserved` — admin เท่านั้น: interval sold-out คำนวณจาก matrix ที่นับเฉพาะ maintenance period ห้องสำรองจึงไม่ทำวันเป็น sold-out · response เพิ่ม `search_criteria: { "include_reserved": true }` top-level)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Availability ranges fetched successfully",
  "start_date": "2026-08-10",
  "end_date": "2026-08-20",
  "room_types": [
    {
      "room_type_id": "uuid",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "rates": {
        "daily": {
          "general": "1000.00",
          "ku_member": "800.00"
        },
        "group": {
          "min_5_rooms": "750.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "15000.00"
      },
      "intervals": [
        { "start_date": "2026-08-12", "end_date": "2026-08-13" }
      ]
    }
  ]
}
```
> 💡 `total_rooms = 0` (type ที่ไม่มีห้องขาย) ไม่ถือว่า sold-out ที่นี่ → คืน `intervals: []` (frontend มัก disable เฉพาะวันที่เคยมีห้องแต่หมดแล้ว)

---

### GET `/unavailable-dates` — Flat list วันที่ sold-out ราย room type

🔒 **Public**

คืน flat list วันที่ **sold-out** **แยกราย room_type**. เหมือน `/availability-ranges` ทุกอย่าง ยกเว้น (1) คืนวันราบไม่กลุ่มติดกันเป็น interval. ใช้สำหรับปฏิทิน frontend disable วันที่จองไม่ได้เฉพาะประเภทนั้น.

> ⚠️ **BREAKING (2026-08-23):** เดิมคืน flat list `unavailable_dates` วันที่ **ทุก room type เต็มพร้อมกัน** (รวมทุกประเภทเป็น list เดียว) — ตอนนี้แยกราย room type ผ่าน `room_types[]` แทน ถ้า frontend อยากได้พฤติกรรมเดิม (วันที่จองไม่ได้เลย) ให้ intersect `unavailable_dates` ของทุก type ที่มีห้องขายฝั่ง client เอง

**Query Params:** เหมือน `/availability-per-day` (`start_date`/`end_date` optional — default `today` → `+6 เดือน`, cap 365 คืน · 🏨 รวม `include_reserved` — admin เท่านั้น: วัน sold-out คำนวณจาก matrix ที่นับเฉพาะ maintenance period ห้องสำรองจึงไม่ถูกนับเป็นวันจองไม่ได้ · response เพิ่ม `search_criteria: { "include_reserved": true }` top-level)

**Semantics:**
- วัน "จองไม่ได้" ของ type = `total_rooms > 0 && occupied >= total_rooms` (sold-out logic เหมือน `/availability-ranges` เป๊ะ)
- `total_rooms` / `occupied` semantics เหมือน `/availability-per-day` ทุกอย่าง
- `total_rooms = 0` (type ที่ไม่มีห้องขาย) ไม่ถือว่า sold-out → คืน `unavailable_dates: []` (เหมือน `intervals: []` ของ `/availability-ranges`)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Unavailable dates fetched successfully",
  "start_date": "2026-08-10",
  "end_date": "2026-08-20",
  "room_types": [
    {
      "room_type_id": "uuid",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "rates": {
        "daily": {
          "general": "1000.00",
          "ku_member": "800.00"
        },
        "group": {
          "min_5_rooms": "750.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "15000.00"
      },
      "unavailable_dates": ["2026-08-12", "2026-08-13"]
    }
  ]
}
```

**Response `422`:** validation errors — เหมือน `/availability-per-day`

**ตัวอย่าง curl:**
```bash
curl -s -H "Accept: application/json" \
  "http://localhost:8000/api/v1/unavailable-dates?start_date=2026-08-10&end_date=2026-08-20"
```

---

### GET `/unavailable-ranges` — Sold-out intervals ราย room type (auto window)

🔒 **Public**

คืน intervals (ช่วงติดกัน) ของวันที่ห้องเต็ม (sold-out) **แยกราย room_type** ในรูป `{start, end}` — เหมือน `/availability-ranges` แต่ **ไม่รับ query param**: endpoint คำนวณช่วงสแกนเอง ใช้สำหรับ frontend โหลด "วันที่จองไม่ได้" ทั้งระบบโดยไม่ต้องรู้ช่วงล่วงหน้า.

**Query Params:** ❌ ไม่รับ param ช่วงวัน — ช่วงสแกนคำนวณอัตโนมัติ · 🏨 (24/09/26) รับได้เพียง `include_reserved` (boolean, admin เท่านั้น — วัน sold-out คำนวณจาก matrix ที่นับเฉพาะ maintenance period · response เพิ่ม `search_criteria: { "include_reserved": true }` top-level ทั้ง branch มีผลและ early-return ว่าง · non-admin = เมยายีเงียบ ๆ)
- `start` = `today + 3 วัน`
- `end` = `max(check_out)` จาก `booking_rooms` ที่ `status IN (draft, confirmed, checked_in)` (booking ที่ยัง active — ชุดเดียวกับที่นับลด availability)
- **DoS guard:** ถ้า `end` ไกลเกินไป จะถูก clamp ที่ `start + 365 วัน` (กัน booking ปีหน้าทำให้ลูปสแกนยาว)

**Semantics:**
- ต่างจาก `/availability-ranges` ตรงที่ (1) ไม่รับ input, (2) key ของ interval เป็น **`{start, end}`** (ไม่ใช่ `{start_date, end_date}`)
- sold-out logic เหมือน `/availability-ranges` เป๊ะ: `total_rooms > 0 && occupied >= total_rooms`
- `total_rooms` / `occupied` semantics เหมือน `/availability-per-day` ทุกอย่าง
- **Edge case — ไม่มี booking เลย:** ไม่สามารถ lock `end` ของ window ได้ → คืน `start: null`, `end: null`, และ `intervals: []` ทุก room type
- **Edge case — ทุก booking checkout ก่อน today+3:** window กลายเป็น `end < start` → `CarbonPeriod` ว่าง → `intervals: []` โดยธรรมชาติ (คืน `start`/`end` ตามจริง)

**Response `200` (มี booking):**
```json
{
  "status": "success",
  "message": "Unavailable ranges fetched successfully",
  "start": "2026-08-17",
  "end": "2026-09-05",
  "room_types": [
    {
      "room_type_id": "uuid",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "rates": {
        "daily": {
          "general": "1000.00",
          "ku_member": "800.00"
        },
        "group": {
          "min_5_rooms": "750.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "15000.00"
      },
      "intervals": [
        { "start": "2026-08-20", "end": "2026-08-22" },
        { "start": "2026-08-25", "end": "2026-08-27" }
      ]
    }
  ]
}
```

**Response `200` (ไม่มี booking เลย):**
```json
{
  "status": "success",
  "message": "Unavailable ranges fetched successfully",
  "start": null,
  "end": null,
  "room_types": [
    {
      "room_type_id": "uuid",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "rates": {
        "daily": {
          "general": "1000.00",
          "ku_member": "800.00"
        },
        "group": {
          "min_5_rooms": "750.00",
          "min_10_rooms": "750.00"
        },
        "monthly": "15000.00"
      },
      "intervals": []
    }
  ]
}
```
> 💡 `total_rooms = 0` (type ที่ไม่มีห้องขาย) ไม่ถือว่า sold-out → คืน `intervals: []` เสมอ (เหมือน `/availability-ranges`)
> ⚠️ ไม่มี response `422` เพราะไม่มี input ให้ validate

**ตัวอย่าง curl:**
```bash
curl -s -H "Accept: application/json" \
  "http://localhost:8000/api/v1/unavailable-ranges"
```

---

### GET `/mock/availability-ranges` — Mock sold-out intervals (Frontend testing)

🚧 **DRAFT / TESTING** · 🔒 **Public**

> 🗑️ **Deletion plan:** ลบ endpoint นี้ (route + `MockController` + tests + section นี้) เมื่อ frontend ย้ายไปใช้ `/availability-ranges` จริงแล้ว — **อย่าปล่อยขึ้น production**

Mock data ของ sold-out intervals ราย room type สำหรับ frontend นำไปใช้พัฒนา/ทดสอบ UI ปฏิทินโดยไม่ต้องเซ็ตอัป DB หรือสร้าง booking ล่วงหน้า. วันที่คำนวณสัมพันธ์กับ `today` เสมอ (ไม่มีวันหมดอายุ).

**Query Params:** ❌ ไม่รับ — ข้อมูลถูกจำลองคงที่

**Mock Data Scenario:**
- Window: `start_date` = `today`, `end_date` = `today + 30 วัน`
- **Superior** (`00000000-0000-4000-8000-000000000001`): 2 intervals → `[today+5, today+8]`, `[today+15, today+18]`
- **Deluxe** (`00000000-0000-4000-8000-000000000002`): 1 interval → `[today+10, today+12]`
- **Suite** (`00000000-0000-4000-8000-000000000003`): 0 intervals → `[]` (จำลองกรณีห้องว่างตลอดทั้งเดือน)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Availability ranges fetched successfully",
  "start_date": "2026-08-24",
  "end_date": "2026-09-23",
  "room_types": [
    {
      "room_type_id": "00000000-0000-4000-8000-000000000001",
      "name_en": "Superior",
      "name_th": "ห้องซูพีเรียร์",
      "intervals": [
        { "start_date": "2026-08-29", "end_date": "2026-09-01" },
        { "start_date": "2026-09-08", "end_date": "2026-09-11" }
      ]
    },
    {
      "room_type_id": "00000000-0000-4000-8000-000000000002",
      "name_en": "Deluxe",
      "name_th": "ห้องดีลักซ์",
      "intervals": [
        { "start_date": "2026-09-03", "end_date": "2026-09-05" }
      ]
    },
    {
      "room_type_id": "00000000-0000-4000-8000-000000000003",
      "name_en": "Suite",
      "name_th": "ห้องสวีท",
      "intervals": []
    }
  ]
}
```

**ตัวอย่าง curl:**
```bash
curl -s -H "Accept: application/json" \
  "http://localhost:8000/api/v1/mock/availability-ranges"
```

---

## Bookings (Core)

### GET `/bookings` — List bookings

🔒 **Auth required**

- **Admin**: sees all bookings
- **User**: sees only own bookings

**Query Params:**

| Param             | Type   | Description                                          |
|-------------------|--------|------------------------------------------------------|
| `term`            | string | Search by user name, UUID, guest name, or `customer_name` (org booking / เฮดเปล่า — 2026-09-25) · 🔍 ค้น**เลข confirmation** ได้ด้วย — format `YYYYMM-XXXXX` (เช่น `term=202611-00042` หรือ partial `term=00042`) (06/11/26) · non-admin เห็นเฉพาะบิลตัวเองตาม scope เดิม |
| `check_in`        | date   | Filter start date                                    |
| `check_out`       | date   | Filter end date                                      |
| `room_type`       | uuid   | Filter by room type (or `all` for no filter — default)|
| `organization_id` | uuid   | 🏛️ Filter ตามองค์กร (admin เท่านั้น — ไม่ใช่ UUID → 422; org booking จาก ticket 03) |
| `status`          | string | 📋 Filter ตาม container state — ค่าเดียวหรือ comma-separated เช่น `pending` หรือ `pending,verify_error` · ใช้ได้: `draft, pending, verify_error, paid, confirmed, complete` · ค่าอื่น → 422 · ไม่ใส่ = ทุกสถานะ (22/10/26) |
| `payment_type`    | string | 💳 Filter ตามประเภทการชำระ — ค่าเดียวหรือ comma-separated เช่น `deposit` หรือ `deposit,deferred` · ใช้ได้: `full, deposit, deferred` · ค่าอื่น → 422 · ไม่ใส่ = ทุกประเภท · ใช้ได้ทุก role (user เห็นเฉพาะบิลตัวเอง) · combine กับ `status` ได้ (AND) (26/10/26) |
| `per_page`        | int    | Items per page (default: 15)                         |

> 🏛️ **Org booking response (2026-09-25, ticket 08 · 🔄 owner-envelope 18/11/26):** admin ที่ `GET /bookings` หรือ `GET /bookings/{id}` จะเห็น object `organization` (id, erp, name, is_active) eager-load คู่กับ `user` เมื่อ booking ผูกองค์กรไว้ — **identity แบบ flat (`organization_id` + snapshot `customer_name`/`customer_phone`/`customer_email`) ถูกซ่อนออกจาก serialization แล้ว อ่านผ่าน `owner` object แทน (breaking — ดูตาราง shape ในหัวข้อ `POST /bookings`)** · non-admin ไม่กระทบ (org booking ไม่มีเจ้าของ user จึงดูได้เฉพาะ admin อยู่แล้ว) · การรายงานรวมยอดต่อองค์กร (aggregation) เป็นของแมป `excel-reports` — endpoint นี้ทำแค่ filter

> 💳 **(22/10/26):** booking ทุกตัวใน `bookings[]` แนบ `confirmations` (array ประวัติส่งสลิป 1:N + `slip_image` signed URL) — รูปแบบเต็มดูหัวข้อ `GET /bookings/{id}`

**Response `200`:**
```json
{
  "status": "success",
  "message": "ดึงข้อมูลสำเร็จแล้ว",
  "user": "requester-uuid",
  "search_criteria": {
    "term": null,
    "check_in": null,
    "check_out": null,
    "room_type": "all",
    "organization_id": null,
    "status": null
  },
  "bookings": [
    {
      "id": "booking-uuid",
      "user_id": "user-uuid",
      "owner": { "type": "user", "id": "user-uuid", "name": "Somchai Jaidee", "erp": null, "customer_name": null, "customer_phone": null, "customer_email": null },
      "confirmation": "202606-00001",
      "source": "online",
      "status": "draft",
      "total_amount": 2400,
      "is_paid": false,
      "payment_deadline": "2026-06-19T11:00:00.000000Z",
      "created_at": "...",
      "updated_at": "...",
      "booking_rooms": [
        {
          "id": "br-uuid",
          "booking_id": "booking-uuid",
          "room_type_id": "rt-uuid",
          "room_id": null,
          "check_in": "2026-06-20",
          "check_out": "2026-06-22",
          "guests": [
            { "title": "Mr.", "name": "Somchai", "nationality": "Thai" }
          ],
          "billing_address": null,
          "billing_comment": null,
          "addon": { ...addon... }
        }
      ],
      "user": { ...user object (admin only)... }
    }
  ],
  "pagination": {
    "current_page": 1,
    "last_page": 3,
    "per_page": 15,
    "total": 42
  }
}
```

---

### POST `/bookings` — Create booking

🔒 **Auth required** · ⏱ Rate-limited: 5 requests/minute

> ⚠️ **Key constraint**: User cannot have another active `draft` booking (with unexpired payment deadline).

**Request Body:**
```json
{
  "source": "online",
  "booking_rooms": [
    {
      "room_type_id": "rt-uuid",
      "check_in": "2026-06-20",
      "check_out": "2026-06-22",
      "guests": [
        {
          "title": "Mr.",
          "firstName": "Somchai",
          "lastName": "Jaidee",
          "email": "somchai.j@ku.th",
          "phone": "0812345678",
          "nationality": "Thai"
        }
      ],
      "billing_address": null,
      "billing_comment": null,
      "bed_preference": "king_size",
      "addons": {
        "breakfast_enabled": true,
        "breakfast_code": "breakfast_200",
        "early_checkin": 2,
        "late_checkout": 0
      }
    },
    {
      "room_type_id": "rt-uuid",
      "check_in": "2026-06-21",
      "check_out": "2026-06-23"
    }
  ]
}
```

> 🌟 **Refactor (02/07/26)**: `check_in`/`check_out` moved from booking-level to **per-room** (`booking_rooms.*`). Each room can now have its own dates. To book multiple rooms with identical dates, set the same dates on each entry.  
> 🌟 **Refactor (20/08/26)**: Guest names support `firstName` and `lastName` (or `first_name`/`last_name`), alongside optional `email` and `phone`.  
> 🏨 **Phase 1**: `bed_preference` รองรับ `king_size` หรือ `null` (default: any) — เป็น hard constraint สำหรับ allocation algorithm (`king_size` = ชั้น 8 ทุกห้อง + Suite ทุกชั้น 🛏️ 02/12/26; 🌟 rename 27/08/26 เดิม `twin`)  
> 👑 **(01/12/26)**: ขอ `king_size` เกินจำนวนห้อง king ที่ว่างของ room type ในช่วงนั้น → `422` (ทั้ง `POST /bookings`, `POST /bookings/{id}/rooms`, `PUT /bookings/{id}/rooms/{brId}`, `PUT /bookings/{id}/rooms`) — สูตรเดียวกับ `GET /availability?bed_type=king_size`  
> 🕐 **(27/08/26)**: `early_checkin` และ `late_checkout` เปลี่ยนเป็น **integer (0–7 ชม.)** คิดราคาแบบรายชั่วโมง (ราคา = ชม. × rate/ชม., สูงสุด 7 ชม.).  
> ⚠️ **Breaking Change**: การส่ง boolean `true`/`false` จะได้ `422 Unprocessable Content`. ค่า boolean บน booking_room response ถูกยกเลิก — ดูจาก `addon.early_hours` / `addon.late_hours` แทน  
> 🔧 **(01/09/26)**: รับ alias `addons.early_hours` / `addons.late_hours` (ชื่อ column ใน DB — frontend ส่งมาแบบนี้) แล้ว `early_checkin`/`late_checkout` ชนะเสมอถ้าส่งทั้งคู่. ส่ง `addons` มาแบบ partial (ไม่ส่ง key ไหน) = key นั้น **คงค่าเดิม** จากแถว addon ไม่ reset เป็น 0. ราคาที่ client ส่งมา (`early_checkIn_price` ฯลฯ) ถูก ignore และคิดใหม่ฝั่ง server เสมอ
> 🛏️ **(04/09/26) Input format = Output format**: เตียงเสริมย้ายเข้า `addons` object — canonical คือ `booking_rooms.*.addons.extra_bed` (ตรงกับ `addon.extra_bed` ตอน response). `booking_rooms.*.extra_beds` (หัวห้อง) ยังส่งได้ในฐานะ **legacy alias** (backward-compat) แต่ถ้าส่งมาทั้งคู่ **canonical ชนะเสมอ**. ราคา (`extra_bed_price`) server คิดจาก `global_rates` เสมอ — client ส่งราคาไม่ได้  
> 📅 **(16/09/26) Advance Notice Rule**: การจองห้องต้องจองล่วงหน้าอย่างน้อย **2 วัน** (calendar days ใน timezone `Asia/Bangkok`, config: `booking.min_advance_days`) สำหรับผู้ใช้ทุก role ยกเว้น `admin` (admin exempt — สามารถจองสำหรับวันนี้ได้แต่ห้ามเป็นวันในอดีต). กฎนี้บังคับใช้กับทั้ง 4 write paths (`POST /bookings`, `POST /bookings/{id}/rooms`, `PUT /bookings/{id}/rooms/{roomId}`, `PUT /bookings/{id}/rooms`). หากเช็คอินก่อนกำหนดจะได้ HTTP `422 Unprocessable Content` พร้อมข้อความ `"วันที่เช็คอินต้องจองล่วงหน้าอย่างน้อย 2 วัน"` (สำหรับ admin หากเลือกวันในอดีตจะได้ `"วันที่เช็คอินต้องไม่เป็นวันในอดีต"`)  
> 🚪 **(16/09/26) Room Cap Rule**: การจองห้องจำกัดสูงสุด **4 ห้องต่อ 1 booking** (config: `booking.max_rooms_per_booking`) สำหรับผู้ใช้ non-admin (admin exempt — สามารถจองได้มากกว่า 4 ห้อง ตัดสินจาก Sanctum login role เท่านั้น). กฎนี้บังคับใช้ใน (a) การสร้างการจอง (`POST /bookings`) โดยนับจำนวนห้องในอาร์เรย์ `booking_rooms` (ตรวจที่ FormRequest layer) และ (b) การเพิ่มห้องเข้า draft (`POST /bookings/{id}/rooms`) โดยนับห้องเดิมจริงใน booking รวมกับห้องใหม่ที่ขอเพิ่ม (ตรวจที่ controller guard ก่อน `DB::beginTransaction()`). หากเกินเพดานจะได้ HTTP `422 Unprocessable Content` พร้อมข้อความ `"สามารถจองได้สูงสุด 4 ห้องต่อการจอง หากต้องการจองมากกว่านี้ กรุณาติดต่อผู้ดูแล"`
> 🔄 **(20/10/26) Room Cap amendment — ตัดสินจาก role ผู้ล็อกอินเสมอ**: เดิม (25/09/26, organization-bookings ticket 02) โหมด A admin จองแทน user จะนับ cap จาก role ของ **target user** (user ปลายทางโดน cap 4) — owner ตัดสินใหม่ให้ **cap ใช้ role ของผู้ล็อกอินทุกโหมด** → admin จองแทน user >4 ห้องได้ (draft-dedup/ราคา daily_ku ยังใช้ target ตามเดิม) · non-admin ทุกกรณียังโดน cap 4 เหมือนเดิม
> ⏱️ **(24/09/26) Draft Lock 15 นาที (REQ-008 — เดิม 24 ชม.)**: สร้าง booking แล้วระบบล็อกห้องไว้ให้ **15 นาที** (config: `booking.payment_deadline_minutes`) เพื่อกรอกข้อมูลและชำระเงิน — เลยกำหนด draft จะ **ไม่กิน slot อีก** (ห้องกลับเป็น "ว่าง" ทันทีใน availability ทุก endpoint ผ่าน `BookingRoom::scopeHoldingSlot()`) และ row จะถูกลบโดย `CleanupExpiredDrafts` (schedule ทุก 5 นาที). การส่งสลิปบน draft ที่หมดเวลา = 422 (`verify_error` ส่งใหม่ได้แม้หมด deadline). **(2026-10-27 fix slot leak / overbooking):** สำหรับบิลที่ container เลย draft แล้ว (`pending`, `verify_error`, `paid`, `confirmed`) ห้อง `draft` จะ**ยึด slot เสมอโดยไม่สน deadline** (เพราะ flow ออนไลน์ verify สลิป / updateStatus ไม่ได้ย้ายสถานะห้อง ห้องจึงค้าง draft ตลอดชีวิตบิล · `complete` ไม่ยึด slot คืนห้องเข้า pool)
> 🗓️ **(24/09/26) จองรายเดือน / จองเหมา (Long stay — REQ-026/027)**: จองยาวได้ **ไม่จำกัดจำนวนคืน** (ราคา = daily rate × จำนวนคืน) — response `booking_rooms.*` มี field derived ใหม่: `nights` (จำนวนคืน) และ `stay_type`: **`monthly`** (≥ 30 คืน — จองรายเดือน, config `booking.monthly_min_nights`), **`block`** (≥ 21 คืน — จองเหมา ใช้กติกาเดียวกับรายเดือน, config `booking.block_min_nights`), **`daily`** (อื่น ๆ). ใช้โค้ดส่วนลดกับค่าห้องได้ตามปกติ (REQ-026 — ส่วนลดคิดเฉพาะ `room_amount`). 🚧 การชำระแบบมัดจำ/ค้างชำระของ long stay อยู่ระหว่าง design ในแมป `wayfinder/booking-payment-types`
>   - 🔄 **supersede บางส่วน — (22/10/26) Pricing tier v2 + (06/11/26) เพดาน 90 คืน**: ห้อง x ≥ 20 คืนเป็น**เขตของ admin** (non-admin → 422 · ราคาคิดแบบรายเดือน `intdiv(x × month, 30)`) และห้อง x **> 90 คืน → 422 reject ทุก role รวม admin** (`booking.monthly_max_nights`) — กติกาเต็มอยู่หัวข้อท้ายไฟล์ "🌙 Pricing tier v2"
>   - 🏷️ **(09/11/26) Booking-level `booking_type`**: response ระดับ booking container เพิ่ม field derived `booking_type` (`daily` | `group` | `monthly`) mirror 3 เขตราคา: `monthly` (มีห้องใดห้องหนึ่ง nights ≥ 20 คืน), `group` (ไม่มีห้องเขต monthly แต่จำนวนห้อง ≥ 5 ห้อง, config `booking.group_min_rooms`), และ `daily` (อื่น ๆ) โดยมี priority: monthly > group > daily
> 🏨 **(24/09/26) Capacity denominator = sellable pool + flag `include_reserved`**: availability check ของ endpoint นี้นับ denominator จาก **ห้องขายได้จริงต่อช่วงเข้าพักของแต่ละ BR** — ตัดห้องติด maintenance period เสมอ และห้องติด reserved period ด้วย (🐛 bug fix เดิมนับห้องกายภาพทั้ง type ทำให้จองทะลุ pool ที่ assign ได้) · admin ส่ง `include_reserved=true` (top-level body field) เพื่อขยาย pool เป็น sellable + reserved ได้ — สัญญาเต็มหัวข้อ "Flag `include_reserved`" ในหมวด Rooms · flag **ไม่ถูก persist** ลง booking
> 💳 **(25/09/26) Payment types (เต็มจำนวน / มัดจำ / ค้างชำระ)**: รับ optional `payment_type` (`full|deposit|deferred`) และ `deposit_amount` (บาท ≥ 1) — **ตั้งได้ admin/system เท่านั้น** (input มี field ใด field หนึ่ง → non-admin 403) · ไม่ส่ง = `full` เสมอ (flow เดิม regression 0%) · `deposit_amount` มีความหมายเฉพาะ `deposit` (422 ถ้าส่งกับ type อื่น) · `payment_type=deposit` ที่ไม่ส่ง `deposit_amount` = ระบบคิด **50%** ของ `total_amount` (config `booking.deposit_percent`, ปัดขึ้นหลักสิบ) · `payment_type=deferred` = ค้างชำระ รอ admin อนุมัติ (สลิปถูกบล็อก) · response เพิ่ม envelope: `payment_type` + `deposit_amount` (effective) + `paid_amount` + `outstanding_amount` — ส่งทุก response ของ booking ทุก role (รายละเอียดหัวข้อ "💳 Payment types")

> 🏛️ **(25/09/26) Admin booking 3 โหมด (organization-bookings)**: admin ใช้ `POST /bookings` เดิมจองได้ 3 แบบ —
> **(A) จองแทน user**: ส่ง `user` = UUID ปลายทาง → `user_id` = target (**draft-dedup / ราคา daily_ku ใช้ role ของ target — UUID ไม่เจอ 422** · 🔄 room cap ย้ายมาใช้ role ผู้ล็อกอินแล้ว — ดู Room Cap Rule amendment 20/10/26) ·
> **(B) เฮดเปล่า**: ไม่ส่ง `user`/`organize` → `user_id = null` (ส่ง `customer_name` เพิ่มได้ = ระบุผู้ติดต่อ/ผู้เข้าพัก) ·
> **(C) จองให้องค์กร**: ส่ง `organize` = **erp code** → server lookup ตาราง `organizations` เป็น FK `organization_id` (ไม่เจอ/inactive → 422) + **บังคับ `customer_name`** (phone/email nullable) → `user_id = null` + snapshot `customer_name`/`customer_phone`/`customer_email` บน bookings ·
> กติกา: ทั้ง 3 โหมด **เฉพาะ `role:admin`** (non-admin ส่ง `user`/`organize`/`customer_name` → 403) · `user` × `organize` **mutually exclusive** (422) · `organize` ต้องใช้ `source='admin'` (422) · โหมด B/C `user_id=null` → **ไม่มี draft-dedup** (จองซ้อนหลายบิลได้) · ราคา `daily` เสมอ (ไม่มี role ให้คิด daily_ku) · admin ไม่โดน room cap (ทุกโหมด — 🔄 amendment 20/10/26: cap ตัดสินจาก Sanctum login role แม้โหมด A) · ทุกโหมดส่ง `payment_type=deferred` ได้ (org booking ใช้ค้างชำระ — ดูหัวข้อ 💳) · 🔄 **(18/11/26, owner-envelope)** response ตอบ identity ผ่าน **`owner` object** — flat `user_id` + `organization_id` + `customer_*` ถูกตัดออกจาก envelope แล้ว (breaking)

> 🏛️ **owner object (18/11/26 — derived, มีทุก endpoint ที่ serialize Booking ทั้ง `POST /bookings` 201 / `GET /bookings` / `GET /bookings/{id}` / `PUT /bookings/{id}` 200):** เจ้าของบิลแบบ polymorphic — key set เดียวกันทุก type · บิลหนึ่งมีเจ้าของได้คนเดียวเสมอ
>
> | `owner.type` | ความหมาย | `id` | `name` | `erp` | `customer_*` |
> |---|---|---|---|---|---|
> | `organization` | โหมด C จองให้องค์กร | organization_id | ชื่อองค์กร (live จาก organizations table) | erp code (live) | snapshot ผู้ติดต่อ |
> | `user` | จองเอง / โหมด A จองแทน / walk-in (user_id = staff) | user_id | ชื่อ user (live) | `null` | snapshot (มีได้เมื่อ attach ระบุ) |
> | `contact` | โหมด B เฮดเปล่าระบุผู้ติดต่อ | `null` | `null` | `null` | snapshot ผู้ติดต่อ |
> | `owner = null` | draft ลอย ไม่ระบุเจ้าของ/ผู้ติดต่อ | — | — | — | — |
>
> ```json
> "owner": {
>   "type": "organization",
>   "id": "3f9c1a2e-8b47-4c6d-9e21-7a55f0d1c309",
>   "name": "คณะเกษตร มหาวิทยาลัยเกษตรศาสตร์",
>   "erp": "KU-AGR-001",
>   "customer_name": "ดร.วิภา ราชกรี",
>   "customer_phone": null,
>   "customer_email": "wipa@ku.ac.th"
> }
> ```
>
> หมายเหตุ: DB columns (`organization_id`, `customer_*`) คงอยู่ครบ — ซ่อนเฉพาะ serialization ($hidden) · server-side/reports อ่าน column ตรง ๆ ตามเดิม · `user_id` (FK column) ยัง serialize บน booking object ของ `GET /bookings` / `GET /bookings/{id}` ตามเดิม (ตัดเฉพาะ echo ใน envelope)

**Validation Rules:**

| Field                                       | Rule                                          |
|---------------------------------------------|-----------------------------------------------|
| `source`                                    | required, in: `online`, `admin`, `line`       |
| `user` 🏛️                                   | nullable, uuid, exists in users — จองแทน user (โหมด A) — admin เท่านั้น (non-admin 403) |
| `organize` 🏛️                               | nullable, string, max 100 — erp code ขององค์กร (โหมด C) — admin + `source='admin'` เท่านั้น · lookup ไม่เจอ/inactive 422 · ห้ามส่งคู่กับ `user` |
| `customer_name` 🏛️                          | nullable, string, max 255 — บังคับเมื่อส่ง `organize` · โดยลำพัง = เฮดเปล่าระบุผู้ติดต่อ (โหมด B) |
| `customer_phone` 🏛️                         | nullable, string, max 50                      |
| `customer_email` 🏛️                         | nullable, string, email, max 255              |
| `payment_type` 💳                           | nullable, in: `full`, `deposit`, `deferred` — admin/system เท่านั้น (non-admin 403) |
| `deposit_amount` 💳                         | nullable, integer, min 1 — คู่กับ `payment_type=deposit` เท่านั้น (422 ถ้า type อื่น) |
| `booking_rooms`                             | required, array, สูงสุด 4 ห้องสำหรับทั่วไป (admin exempt: ไม่จำกัด) |
| `booking_rooms.*.room_type_id`              | required, uuid, exists in room_types          |
| `booking_rooms.*.check_in`                  | required, date, ≥ today + 2 วัน (Bangkok time) สำหรับทั่วไป (admin exempt: ≥ today) |
| `booking_rooms.*.check_out`                 | required, date, > booking_rooms.*.check_in    |
| `booking_rooms.*.addons.extra_bed`          | nullable, integer, min 0 (canonical 🛏️)       |
| `booking_rooms.*.extra_beds`                | nullable, integer, min 0 (⚠️ legacy alias — canonical ชนะ) |
| `booking_rooms.*.guests`                    | nullable, array                               |
| `booking_rooms.*.guests.*.title`            | nullable, string, max 50                      |
| `booking_rooms.*.guests.*.firstName`        | nullable, string, max 255 (or `first_name`)   |
| `booking_rooms.*.guests.*.lastName`         | nullable, string, max 255 (or `last_name`)    |
| `booking_rooms.*.guests.*.name`             | nullable, string, max 255 (legacy fallback)   |
| `booking_rooms.*.guests.*.email`            | nullable, string, email, max 255              |
| `booking_rooms.*.guests.*.phone`            | nullable, string, max 50                      |
| `booking_rooms.*.guests.*.nationality`      | nullable, string, max 100                     |
| `booking_rooms.*.bed_preference`            | nullable, in: `king_size` (ห้อง king)         |
| `booking_rooms.*.billing_address`           | nullable, string, max 255                     |
| `booking_rooms.*.billing_comment`           | nullable, string, max 255                     |
| `booking_rooms.*.addons.breakfast_enabled`  | nullable, boolean — 🍳 canonical (19/11/26)   |
| `booking_rooms.*.addons.breakfast_code`     | nullable, string, max 50 — เรทจาก global_rates (code ขึ้นต้น breakfast) |
| `booking_rooms.*.addons.breakfast`          | nullable, integer, min 0 (⚠️ legacy alias → toggle) |
| `booking_rooms.*.addons.early_checkin`      | nullable, integer (0–7)                       |
| `booking_rooms.*.addons.late_checkout`      | nullable, integer (0–7)                       |
| `booking_rooms.*.addons.early_hours`        | nullable, integer (0–7) — alias ของ `early_checkin` |
| `booking_rooms.*.addons.late_hours`         | nullable, integer (0–7) — alias ของ `late_checkout` |

> 💡 **Pricing**: Server calculates all prices from `global_rates` and `global_rates.default_price` for addons. Client **cannot** send prices (prevents manipulation). Each entry in `booking_rooms` = exactly 1 room (no `quantity` multiplier — to book N identical rooms, send N entries).
>
> 🌟 **KU Member Pricing (07/09/26)**: สำหรับผู้ใช้ที่มี role `ku_member` ระบบจะใช้เรท `rate_type='daily_ku'` จาก `global_rates` คิดเงินโดยอัตโนมัติ (หากไม่มีหรือ inactive จะ fallback ไป `daily`) ส่วนผู้ใช้ทั่วไปจะใช้เรท `rate_type='daily'`. (`group` / `monthly` ยังคงเป็น display-only)

**Response `201`:**
```json
{
  "status": "success",
  "message": "Booking and Add-ons created successfully",
  "booking_id": "booking-uuid",
  "confirmation": "202608-00001",
  "total_amount": 2600,
  "payment_type": "full",
  "deposit_amount": null,
  "paid_amount": 0,
  "outstanding_amount": 2600,
  "payment_deadline": "2026-06-20T11:00:00.000000Z",
  "owner": { "type": "user", "id": "user-uuid", "name": "Somchai Jaidee", "erp": null, "customer_name": null, "customer_phone": null, "customer_email": null },
  "booking_rooms": [
    {
      "id": "br-uuid",
      "booking_id": "booking-uuid",
      "room_type_id": "rt-uuid",
      "room_id": null,
      "check_in": "2026-06-20",
      "check_out": "2026-06-22",
      "status": "draft",
      "bed_preference": "king_size",
      "guests": [
        {
          "title": "Mr.",
          "firstName": "Somchai",
          "lastName": "Jaidee",
          "email": "somchai.j@ku.th",
          "phone": "0812345678",
          "nationality": "Thai"
        }
      ],
      "billing_address": null,
      "billing_comment": null,
      "room_amount": 2000,
      "discount_amount": 0,
      "amount": 2600,
      "created_at": "2026-06-19T11:00:00.000000Z",
      "updated_at": "2026-06-19T11:00:00.000000Z",
      "addon": {
        "id": "addon-uuid",
        "booking_room_id": "br-uuid",
        "breakfast_enabled": true,
        "breakfast_code": "breakfast_200",
        "extra_beds_by_night": null,
        "early_checkIn_price": 200,
        "early_hours": 2,
        "late_checkOut_price": 0,
        "late_hours": 0,
        "extra_bed_price": 0,
        "breakfast_price": 400,
        "created_at": "2026-06-19T11:00:00.000000Z",
        "updated_at": "2026-06-19T11:00:00.000000Z"
      }
    }
  ]
}
```

**Response `422` (business rule failures):**
```json
{
  "status": "error",
  "message": "มีรายการจองที่รอชำระเงินอยู่ กรุณาทำรายการเดิมให้เสร็จสิ้นก่อน"
}
```

```json
{
  "status": "error",
  "message": "ขออภัย ห้องพักประเภทที่เลือกเต็มแล้วในช่วงเวลาดังกล่าว"
}
```

---

### POST `/bookings/{bookingId}/rooms` — Add rooms to an existing booking

🌟 **(10/08/26)**: เพิ่มห้องเข้า booking ที่สร้างไว้แล้ว (**เฉพาะ `draft` state**) — reuse logic จาก `POST /bookings` (availability check + pricing + create BookingRoom/Addons) แต่ไม่สร้าง Booking ใหม่

🔒 **Auth required** · Ownership: **booking owner** or **admin** · ⏱ Rate-limited: 5 requests/minute

**Constraints:**
- Booking `status` ต้องเป็น `draft` เท่านั้น (จ่ายเงิน/confirm ไปแล้วเพิ่มไม่ได้) → `422`
- Availability check นับที่ BR-level (`draft`/`confirmed`/`checked_in` ที่ overlap) — **รวมห้องที่อยู่ใน booking นี้แล้วด้วย** กันจองเกิน capacity ตอนเพิ่มซ้ำ · 🏨 (24/09/26) denominator = **sellable pool ต่อช่วงเข้าพัก** (ตัดห้องติด period — maintenance เสมอ, reserved เว้นแต่ admin ส่ง `include_reserved=true` — ดูหัวข้อ "Flag `include_reserved`" หมวด Rooms)
- ไม่เรียก `RoomAllocator` — ห้องใหม่ถูกสร้างด้วย `room_id = null`, `status = 'draft'` (initial state รอจ่ายห้องตอน assign/check-in)
- `payment_deadline` **ไม่เปลี่ยน** (คง deadline เดิมของ booking) · `total_amount` **accumulate** (ยอดเดิม + ราคาห้องใหม่)

**Request Body** — โครงสร้างเหมือน `POST /bookings` เป๊ะ ยกเว้น**ไม่มี field `source`** (booking สร้างไปแล้ว):
```json
{
  "booking_rooms": [
    {
      "room_type_id": "rt-uuid",
      "check_in": "2026-08-20",
      "check_out": "2026-08-22",
      "bed_preference": "king_size",
      "guests": [
        {
          "title": "Mr.",
          "name": "Somchai Jaidee",
          "nationality": "Thai"
        }
      ],
      "billing_address": null,
      "billing_comment": null,
      "addons": {
        "breakfast_enabled": true,
        "breakfast_code": "breakfast_200",
        "early_checkin": 0,
        "late_checkout": 0
      }
    }
  ]
}
```

**Validation Rules:** เหมือน `POST /bookings` ทุก field ของ `booking_rooms.*` (ดูตารางด้านบน) — 1 array entry = 1 ห้อง (ไม่มี `quantity`) · `check_in` ≥ today + 2 วัน (Bangkok time) สำหรับทั่วไป (admin exempt: ≥ today) · `check_out > check_in` (รายห้อง)

> 🚪 **(16/09/26) Room Cap**: เมื่อเพิ่มห้องใหม่ ระบบจะนับจำนวนห้องเดิมใน booking รวมกับห้องใหม่ที่ขอเพิ่ม ต้องไม่เกิน **4 ห้อง** สำหรับ non-admin (admin ไม่จำกัด). หากรวมแล้วเกินเพดาน จะได้ HTTP `422 Unprocessable Content` พร้อม message `"สามารถจองได้สูงสุด 4 ห้องต่อการจอง หากต้องการจองมากกว่านี้ กรุณาติดต่อผู้ดูแล"`

> 💡 **Pricing**: Server คำนวณราคาจาก `global_rates` ทั้งหมด — client ส่งราคาเองไม่ได้ (เหมือน createBooking)

**Response `200`:**
```json
{
  "status": "success",
  "message": "เพิ่มห้องเข้าการจองเรียบร้อยแล้ว",
  "booking_id": "booking-uuid",
  "booking_rooms": [
    {
      "id": "new-br-uuid",
      "booking_id": "booking-uuid",
      "room_type_id": "rt-uuid",
      "room_id": null,
      "check_in": "2026-08-20",
      "check_out": "2026-08-22",
      "status": "draft",
      "guests": [
        {
          "title": "Mr.",
          "firstName": "Somchai",
          "lastName": "Jaidee",
          "email": "somchai.j@ku.th",
          "phone": "0812345678",
          "nationality": "Thai"
        }
      ],
      "room_amount": 2000,
      "discount_amount": 0,
      "amount": 2400,
      "addon": {
        "id": "addon-uuid",
        "booking_room_id": "new-br-uuid",
        "breakfast_enabled": true,
        "breakfast_code": "breakfast_200",
        "extra_beds_by_night": null,
        "early_checkIn_price": 0,
        "early_hours": 0,
        "late_checkOut_price": 0,
        "late_hours": 0,
        "breakfast_price": 400
      }
    }
  ],
  "added_amount": 2400,
  "total_amount": 4800,
  "payment_deadline": "2026-08-17 18:00:00"
}
```

**Errors:**

| Code | Cause                                              |
|------|----------------------------------------------------|
| 401  | ไม่ได้ล็อกอิน                                       |
| 403  | ไม่ใช่เจ้าของ booking และไม่ใช่ admin (`คุณไม่มีสิทธิ์แก้ไขการจองนี้`) |
| 404  | ไม่พบ booking ที่ระบุ                                |
| 422  | Booking ไม่ได้อยู่ในสถานะ draft / ห้องเต็มในช่วงวันนั้น   |
| 500  | Unexpected (ซ่อน message จริง + `Log::error`)          |

---

### PUT `/bookings/{bookingId}/rooms/{bookingRoomId}` — Update a booking room

🌟 **(17/08/26, 10/11/26)**: แก้ไข booking room **รายห้อง** — สามโหมดตาม parent booking & booking room:

1. **แก้ไขปกติ (draft)** — ใช้ได้เมื่อ BR เป็น `draft` **และ** parent booking เป็น `draft` (เจ้าของหรือ admin)
2. 💳 **Change-tier หลังจ่ายก่อนเข้าพัก (25/09/26 ticket 10 · 🔄 **tier-endpoints-v2 2026-11-11**)** — parent booking เป็น `paid|confirmed` และ BR เป็น `confirmed` → **admin หรือ staff** (user เจ้าของ = `403`) · **เปลี่ยนประเภทห้องขึ้น/ลงได้ + ราคา manual** (ดู Constraints) · ส่วนต่างไหลเข้า `outstanding_amount` เก็บต่อผ่าน `POST /front-desk/{id}/payment` (กลไกเดิม — ไม่มี endpoint เงินใหม่) · 🍳 **(19/11/26) addon-only carve-out:** บน BR ที่มีเลขห้องแล้ว (room_id ≠ null) ยังส่ง **`addons`/`extra_beds` ล้วน** เข้ามาได้ (early check-in / late check-out / breakfast / เตียงเสริม — เช่น ตกลงเรื่อง early check-in หลัง assign ห้องแล้ว) — server คิด surcharge เฉพาะส่วน addon คงราคาห้องเดิม ส่วน tier/shape fields (`room_type_id`, วันที่, `guests`, ราคา) ยัง `422` ชี้ `change-room` เต็มรูปแบบ
3. 🏨 **Addon แก้กลางพัก (checked_in addon-only, 10/11/26)** — parent booking เป็น `confirmed` และ BR เป็น `checked_in` → **admin หรือ staff เท่านั้น** (owner/non-admin/non-staff = `403`) · **Field allow-list**: รับเฉพาะ `addons` และ `extra_beds` (หากส่ง `room_type_id`, `check_in`, `check_out`, `guests`, `bed_preference`, `billing_address`, `billing_comment` จะได้ `422` "ห้องเข้าพักแล้วรับเฉพาะการเพิ่ม/แก้ addon เท่านั้น") · ข้ามการตรวจ guests cap, availability, room release · ราคา reprice recalculate และส่วนต่างเข้า `outstanding_amount` (keep surcharge envelope) · เก็บต่อผ่าน `POST /front-desk/{id}/payment` ก่อน check-out (หากมียอดค้างชำระ check-out จะถูก reject `400`)

🔒 **Auth required** · Ownership/Role: **booking owner** or **admin** (โหมด change-tier: **admin หรือ staff**, โหมด checked_in: **admin หรือ staff เท่านั้น**) · ⏱ Rate-limited: 5 requests/minute

**Constraints:**
- โหมด draft: Booking `status = 'draft'` + BookingRoom `status = 'draft'` เท่านั้น → `422`
- โหมด change-tier 💳 (🔄 **tier-endpoints-v2 2026-11-11** · 🎚️ **default keep-price 2026-11-16**): Booking `paid|confirmed` + BR `draft|confirmed` (`checked_out/no_show` = `422`) · **scope: BR `room_id = null` เท่านั้น** — BR ที่มีเลขห้องแล้ว → `422` ชี้ไปใช้ `change-room` (**breaking** กับกติกาเดิม 2026-11-04) · 🍳 **ยกเว้น addon-only (19/11/26):** payload ที่มีแค่ `addons`/`extra_beds` ล้วน **ผ่าน guard ได้** แม้ room_id ≠ null (ตรวจจาก validated keys ⊆ `['addons', 'extra_beds']` — ปน shape field อย่างอื่นเข้ามา = โดน 422 ตามเดิม) · surcharge = ส่วน addon ล้วน (คงราคาห้องเดิมทั้งบิลผ่าน keep-price override) + `extra_beds_by_night` ยังตรวจ cap ≤ `max_extra_beds` · audit note ติดป้าย `addon-only (surcharge)` แทน `change-tier` · ส่ง param `room_id` → `422` (การจัดเลขห้องผ่าน assign-rooms/RoomAllocator เท่านั้น — แม้ใน request addon-only) · `room_type_id` **ขึ้น/ลงได้** (เลิก upgrade-only) · **ราคา (🎚️ 16/11/26):** **default คงราคาห้องเดิม (`apply_new_rate=false`) ทั้งขาขึ้นและขาลง** (`surcharge_amount = 0`, รวมห้องอื่นในบิลก็คงราคาเดิม) — ต้องส่ง `apply_new_rate: true` เพื่อคำนวณตามเรทใหม่จาก `global_rates` หรือระบุ `price_per_night` (int baht, ชนะเสมอ) · ยกเว้นเมื่อเปลี่ยนจำนวนคืน (`check_in`/`check_out` จำนวนคืนเปลี่ยน) หรือแก้ `addons`/`extra_beds` ระบบยังคำนวณส่วนต่างส่วนนั้นตามปกติ · guests cap เทียบ `max_guests` tier ใหม่ (`422` พร้อมแนะแก้ guests ในคำขอเดียวกัน) · `extra_beds_by_night` รายคืน ≤ `max_extra_beds` tier ใหม่ (`422`) · dates แก้ได้ตามเดิม (availability re-check) · **downgrade อนุญาต (เมื่อเปิด `apply_new_rate=true` หรือระบุ `price_per_night`) — ไม่คืนเงิน:** `outstanding = max(0, total + charges − paid)`, `is_paid` recompute ผ่าน `Booking::syncIsPaid()` (ลดยอดแล้ว paid ครอบ → true คืนได้) · `surcharge_amount` ติดลบได้ · audit `status_change_logs` note row บอก direction (`upgrade`/`downgrade`/`keep-price`/`same-tier`) + tier + ราคาเดิม→ใหม่
- โหมด checked_in 🏨: Booking `confirmed` + BR `checked_in` · รับเฉพาะ `addons` / `extra_beds` · `checked_out/no_show` = `422` เหมือนเดิม ("ไม่สามารถแก้ไขห้องได้ เนื่องจากห้องเข้าพักหรือปิดสถานะไปแล้ว") · downgrade ต่ำกว่าเงินที่เข้า ledger = `422` · ส่วนต่าง surcharge เข้า `outstanding_amount` · ต้องชำระเงินครบก่อน check-out เสมอ (front desk reject `400` เมื่อมียอดค้าง)
- แก้ได้ทุก field ของห้องในโหมด draft/surcharge (วันที่ / ประเภทห้อง / guests / addons) — **ยกเว้น** `room_id` (ต้องผ่าน RoomAllocator) และ `status` (ต้องผ่าน transitionStatus) · สำหรับโหมด checked_in แก้ได้เฉพาะ `addons` และ `extra_beds`
- ถ้าแก้ `room_type_id`/`check_in`/`check_out` → **เช็ค availability ใหม่** (นับ existing overlap โดยตัดห้องตัวเองออกจาก count) → เต็ม = `422` · 🏨 (24/09/26) denominator = **sellable pool ต่อช่วงเข้าพัก** — admin ส่ง `include_reserved=true` (body field) ขยายเป็น sellable + reserved (ดูหัวข้อ "Flag `include_reserved`" หมวด Rooms)
- **ราคาคิดใหม่ทั้งหมดที่ server** จาก `global_rates` (room rate × nights + extra_bed + addons) แล้ว update กลับลง `addons` row + คำนวณ `total_amount` ของ booking ใหม่ทั้งใบ · 🧾 **(16/11/26)** หากเป็นการแก้ไขเฉพาะ `billing_comment` หรือ `billing_address` (หรือฟิลด์ที่ไม่กระทบราคา โดยไม่มีการเปลี่ยน `room_type_id`/`check_in`/`check_out`/`price_per_night`/`addons`/`extra_beds`) ระบบจะ **ไม่คำนวณราคาใหม่** (`total_amount`, `room_amount`, `amount`, `outstanding_amount`, `is_paid` คงเดิม และไม่เขียน log `change-tier`)
- ⚡ **Smart Diffing**: ตรวจสอบ field ที่เปลี่ยนจริง (รวมถึง date casts/boolean casts) — ถ้าวันที่และประเภทห้องเหมือนเดิมในฐานข้อมูล จะข้ามการเช็ค availability อันหนักหน่วง และจะสั่ง Execute SQL เฉพาะเมื่อมีข้อมูลเปลี่ยนแปลงจริง (ลดภาระ DB)
- `payment_deadline` **ไม่เปลี่ยน** (เหมือน addRooms)
- BR ต้องอยู่ใต้ booking ที่ระบุจริง — ใส่ BR id ของ booking อื่น = `404`

**Request Body** (flat — แก้ทีละห้อง, ส่งเฉพาะ field ที่จะแก้):
```json
{
  "check_in": "2026-08-22",
  "check_out": "2026-08-25",
  "room_type_id": "uuid (โหมด change-tier — ขึ้น/ลงได้)",
  "apply_new_rate": false,
  "price_per_night": 1200,
  "guests": [
    { "title": "Mr.", "name": "Somchai Jaidee", "nationality": "Thai" }
  ],
  "bed_preference": "king_size",
  "billing_address": null,
  "billing_comment": null,
  "addons": { "breakfast_enabled": true, "breakfast_code": "breakfast_200", "early_checkin": 0, "late_checkout": 0 }
}
```
> 🎚️ `apply_new_rate` (nullable boolean, **default `false`**) และ `price_per_night` (nullable int baht) มีผลเฉพาะโหมด change-tier (บิล `paid|confirmed`, `admin+staff`): ไม่ส่งหรือ `false` = คงราคาห้องเดิมทั้งขาขึ้น/ลง · ส่ง `true` = คำนวณตามเรทใหม่จาก `global_rates` · ส่ง `price_per_night` = ใช้ราคาที่กรอกเสมอ (ชนะ `apply_new_rate`) · โหมด `draft` ไม่ใช้ toggle นี้ (reprice ตามเรทปกติเสมอ) · โหมด `checked_in` ห้ามส่งทั้งคู่ (`422`)

**Validation Rules:**

| Field | Rule |
|-------|------|
| `room_type_id` | `sometimes` uuid exists:room_types,id |
| `apply_new_rate` | nullable boolean (`true`/`false`) — ใช้เฉพาะโหมด change-tier (default `false`) |
| `price_per_night` | nullable integer ≥ 0 — ใช้เฉพาะโหมด change-tier (ชนะ `apply_new_rate`) |
| `check_in` | `sometimes` date, ≥ today + 2 วัน (Bangkok time) สำหรับทั่วไป (admin exempt: ≥ today) |
| `check_out` | `sometimes` date `after:check_in` |
| `addons.extra_bed` | nullable integer ≥ 0 (canonical 🛏️) |
| `extra_beds` | nullable integer ≥ 0 (⚠️ legacy alias — canonical ชนะ) |
| `guests.*` | เหมือน `POST /bookings` |
| `bed_preference` | nullable `in:king_size` (ห้อง king) |
| `billing_address` / `billing_comment` | nullable string ≤ 255 |
| `addons.breakfast_enabled` | nullable boolean — 🍳 canonical (19/11/26) |
| `addons.breakfast_code` | nullable string max 50 — เรทจาก global_rates |
| `addons.breakfast` | nullable integer ≥ 0 (⚠️ legacy alias → toggle) |
| `addons.early_checkin` / `addons.late_checkout` | nullable integer (0–7) |
| `addons.early_hours` / `addons.late_hours` | nullable integer (0–7) — alias (canonical ชนะถ้าส่งทั้งคู่) |

> 🔧 **(01/09/26)** Update semantics เป็น key-level PATCH: ส่ง `addons` มาเฉพาะบาง key = key ที่ไม่ส่ง **คงค่าเดิม** จากแถว addon (ไม่ reset เป็น 0) — จะปิด addon ต้องส่ง `0` ชัดๆ

**Response `200`:**
```json
{
  "status": "success",
  "message": "แก้ไขห้องเรียบร้อยแล้ว",
  "booking_id": "booking-uuid",
  "booking_room": {
    "id": "br-uuid-1",
    "booking_id": "booking-uuid",
    "room_type_id": "rt-uuid-1",
    "room_id": null,
    "check_in": "2026-08-22T00:00:00.000000Z",
    "check_out": "2026-08-25T00:00:00.000000Z",
    "guests": [
      {
        "title": "Mr.",
        "name": "Somchai Jaidee",
        "nationality": "Thai"
      }
    ],
    "billing_address": null,
    "billing_comment": null,
    "status": "draft",
    "bed_preference": "king_size",
    "created_at": "2026-08-19T02:23:13.000000Z",
    "updated_at": "2026-08-19T02:23:13.000000Z",
    "addon": {
      "id": "addon-uuid-1",
      "booking_room_id": "br-uuid-1",
      "breakfast_enabled": true,
      "breakfast_code": "breakfast_200",
      "extra_beds_by_night": null,
      "early_checkIn_price": 0,
      "early_hours": 0,
      "late_checkOut_price": 0,
      "late_hours": 0,
      "extra_bed_price": 300,
      "breakfast_price": 300,
      "created_at": "...",
      "updated_at": "..."
    }
  },
  "total_amount": 4900,
  "previous_total_amount": 4400,
  "surcharge_amount": 500,
  "payment_type": "deposit",
  "deposit_amount": 2200,
  "paid_amount": 2200,
  "outstanding_amount": 2700
}
```

> 💳 **(25/09/26, ticket 10)** — response เพิ่ม 6 field เสมอ (draft mode ด้วย): `previous_total_amount` (ยอดก่อนแก้), `surcharge_amount` (ส่วนต่าง — ติดลบได้เมื่อลดแต่ยัง ≥ paid), `payment_type`, `deposit_amount` (effective), `paid_amount`, `outstanding_amount` — โดย surcharge ยอด `total_amount` ใหม่ไหลเข้า `outstanding_amount` เก็บต่อผ่าน recordPayment

**Errors:**

| Code | Cause |
|------|-------|
| 401  | ไม่ได้ล็อกอิน |
| 403  | ไม่ใช่เจ้าของ booking และไม่ใช่ admin · 💳 โหมด change-tier (booking `paid|confirmed`) โดยไม่ใช่ admin/staff |
| 404  | ไม่พบ booking / ไม่พบ BR / BR ไม่ได้อยู่ใต้ booking นี้ |
| 422  | Booking หรือ BR ไม่ใช่ draft / ห้องเต็มในช่วงวันใหม่ / 💳 BR checked_in ไปแล้ว / 💳 เปลี่ยน shape ทั้งที่มี room_id / 💳 ยอดรวมใหม่ต่ำกว่าเงินที่ชำระแล้ว / validation |
| 500  | Unexpected (ซ่อน message จริง + `Log::error`) |

---

### PUT `/bookings/{bookingId}/rooms` — Batch update booking rooms

🌟 **(19/08/26)**: แก้ไข booking room **หลายห้องพร้อมกัน** — payload ต่างกันได้รายห้อง (1 array entry = การแก้ 1 ห้อง ระบุ `booking_room_id` ของตัวเอง) · **all-or-nothing**: ห้องใดห้องหนึ่ง fail = rollback ทั้งชุด

🔒 **Auth required** · Ownership: **booking owner** or **admin** · ⏱ Rate-limited: 5 requests/minute

> 🌟 Route นี้ (path ลงท้าย `/rooms` ไม่มี id) อยู่คู่กับ `PUT .../rooms/{bookingRoomId}` แบบรายห้อง ซึ่งยังใช้งานเหมือนเดิม

**Constraints:**
- Booking `status = 'draft'` + **ทุก** BookingRoom ใน batch เป็น `draft` เท่านั้น → `422`
- แก้ได้ทุก field เหมือนรายห้อง (วันที่ / ประเภทห้อง / guests / addons) — **ยกเว้น** `room_id` / `status`
- `booking_room_id` ซ้ำใน batch เดียวกันไม่ได้ (validation `distinct`) → `422`
- ถ้าห้องใดแก้ `room_type_id`/`check_in`/`check_out` → **เช็ค availability ใหม่จาก final state ของทั้ง batch**: existing count ตัดทุกห้องใน batch ออก + นับ batch overlaps รวมห้องที่ไม่ได้เปลี่ยน shape → เต็ม = `422` ทั้งชุด · 🏨 (24/09/26) denominator = **sellable pool ต่อช่วงเข้าพัก** — admin ส่ง `include_reserved=true` (top-level body field) ขยายเป็น sellable + reserved (ดูหัวข้อ "Flag `include_reserved`" หมวด Rooms)
- วันที่ตรวจจาก **effective values** (ค่าใหม่ถ้าส่งมา ไม่งั้นค่าเดิม) — ส่งแต่ `check_in` ทับ `check_out` เดิม (หรือกลับกัน) ก็ถูกจับ → `422`
- **ราคาคิดใหม่ทั้งหมดที่ server** รายห้อง + คำนวณ `total_amount` ของ booking ใหม่ทั้งใบ (ครั้งเดียว) · 🧾 **(16/11/26)** หากทั้งชุดแก้ไขเฉพาะ `billing_comment` หรือ `billing_address` (หรือฟิลด์ที่ไม่กระทบราคา) ระบบจะ **ไม่คำนวณราคาใหม่**
- ⚡ **Smart Diffing**: เทียบข้อมูลใหม่กับ DB จริง (รวม cast วันที่/boolean) — ห้องที่ข้อมูลไม่ต่างจากเดิมจะไม่เรียก SQL Update เลย, และถ้าไม่มีการเปลี่ยน shape (วันที่/ห้อง) ในทั้งชุด ก็จะข้ามการเช็ค availability
- `payment_deadline` **ไม่เปลี่ยน** (เหมือน addRooms)
- ทุก BR ต้องอยู่ใต้ booking ที่ระบุจริง — ใส่ BR id ของ booking อื่นสักอันเดียว = `404` ทั้ง batch (ไม่มีอะไรถูกแก้)

**Request Body** (ส่งเฉพาะ field ที่จะแก้รายห้อง):
```json
{
  "booking_rooms": [
    {
      "booking_room_id": "br-uuid-1",
      "check_in": "2026-08-22",
      "check_out": "2026-08-25"
    },
    {
      "booking_room_id": "br-uuid-2",
      "guests": [
        { "title": "Mr.", "name": "Somchai Jaidee", "nationality": "Thai" }
      ],
      "addons": { "breakfast_enabled": true, "breakfast_code": "breakfast_200" }
    }
  ]
}
```

**Validation Rules:**

| Field | Rule |
|-------|------|
| `booking_rooms` | required, array, ≥ 1 entry |
| `booking_rooms.*.booking_room_id` | required, uuid, **distinct** (ห้ามซ้ำใน batch) |
| `booking_rooms.*.room_type_id` | `sometimes` uuid exists:room_types,id |
| `booking_rooms.*.check_in` | `sometimes` date, ≥ today + 2 วัน (Bangkok time) สำหรับทั่วไป (admin exempt: ≥ today) |
| `booking_rooms.*.check_out` | `sometimes` date `after:booking_rooms.*.check_in` (+ effective-dates guard ใน controller ครอบเคส partial update) |
| `booking_rooms.*.addons.extra_bed` | nullable integer ≥ 0 (canonical 🛏️) |
| `booking_rooms.*.extra_beds` | nullable integer ≥ 0 (⚠️ legacy alias — canonical ชนะ) |
| `booking_rooms.*.guests.*` | เหมือน `POST /bookings` |
| `booking_rooms.*.bed_preference` | nullable `in:king_size` (ห้องชั้น 8) |
| `booking_rooms.*.billing_address` / `booking_rooms.*.billing_comment` | nullable string ≤ 255 |
| `booking_rooms.*.addons.breakfast_enabled` | nullable boolean — 🍳 canonical (19/11/26) |
| `booking_rooms.*.addons.breakfast_code` | nullable string max 50 — เรทจาก global_rates |
| `booking_rooms.*.addons.breakfast` | nullable integer ≥ 0 (⚠️ legacy alias → toggle) |
| `booking_rooms.*.addons.early_checkin` / `booking_rooms.*.addons.late_checkout` | nullable integer (0–7) |
| `booking_rooms.*.addons.early_hours` / `booking_rooms.*.addons.late_hours` | nullable integer (0–7) — alias (canonical ชนะถ้าส่งทั้งคู่) |

> 🔧 **(01/09/26)** เหมือนรายห้อง: รับ alias hours + key-level PATCH (key ที่ไม่ส่งใน `addons` = คงค่าเดิม)

**Response `200`:**
```json
{
  "status": "success",
  "message": "แก้ไขห้องเรียบร้อยแล้ว",
  "booking_id": "booking-uuid",
  "booking_rooms": [
    {
      "id": "br-uuid-1",
      "booking_id": "booking-uuid",
      "room_type_id": "rt-uuid-1",
      "room_id": null,
      "check_in": "2026-08-22T00:00:00.000000Z",
      "check_out": "2026-08-25T00:00:00.000000Z",
      "guests": [ ... ],
      "billing_address": null,
      "billing_comment": null,
      "status": "draft",
      "bed_preference": "king_size",
      "created_at": "...",
      "updated_at": "...",
      "addon": {
        "id": "addon-uuid-1",
        "booking_room_id": "br-uuid-1",
        "breakfast_enabled": false,
        "breakfast_code": null,
        "extra_beds_by_night": null,
        "early_checkIn_price": 0,
        "early_hours": 0,
        "late_checkOut_price": 0,
        "late_hours": 0,
        "extra_bed_price": 300,
        "breakfast_price": 0,
        "created_at": "...",
        "updated_at": "..."
      }
    },
    {
      "id": "br-uuid-2",
      "booking_id": "booking-uuid",
      "room_type_id": "rt-uuid-2",
      "room_id": null,
      "check_in": "2026-08-22T00:00:00.000000Z",
      "check_out": "2026-08-23T00:00:00.000000Z",
      "guests": [ ... ],
      "billing_address": null,
      "billing_comment": null,
      "status": "draft",
      "bed_preference": null,
      "created_at": "...",
      "updated_at": "...",
      "addon": {
        "id": "addon-uuid-2",
        "booking_room_id": "br-uuid-2",
        "breakfast_enabled": true,
        "breakfast_code": "breakfast_200",
        "extra_beds_by_night": null,
        "early_checkIn_price": 0,
        "early_hours": 0,
        "late_checkOut_price": 0,
        "late_hours": 0,
        "extra_bed_price": 0,
        "breakfast_price": 300,
        "created_at": "...",
        "updated_at": "..."
      }
    }
  ],
  "total_amount": 7600
}
```

**Errors:**

| Code | Cause |
|------|-------|
| 401  | ไม่ได้ล็อกอิน |
| 403  | ไม่ใช่เจ้าของ booking และไม่ใช่ admin |
| 404  | ไม่พบ booking / มี BR อย่างน้อย 1 อันที่ไม่ได้อยู่ใต้ booking นี้ |
| 422  | Booking หรือ BR บางห้องไม่ใช่ draft / ห้องเต็มในช่วงวันใหม่ (final state ทั้ง batch) / `booking_room_id` ซ้ำ / validation |
| 500  | Unexpected (ซ่อน message จริง + `Log::error`) |

---

### DELETE `/bookings/{bookingId}/rooms/{bookingRoomId}` — Remove a booking room

🌟 **(17/08/26)**: ลบห้องออกจาก draft booking — hard delete BR + Addon แล้วคำนวณ `total_amount` ใหม่

🔒 **Auth required** · Ownership: **booking owner** or **admin** · ⏱ Rate-limited: 5 requests/minute

**Constraints:**
- Booking `status = 'draft'` + BookingRoom `status = 'draft'` เท่านั้น → `422`
- **ห้องสุดท้ายของ booking ลบไม่ได้** → `422` (ให้ใช้ `DELETE /bookings/{bookingId}` ลบทั้ง booking แทน — กันเกิด draft เปล่าที่ไปล็อกโควตา "มี draft ค้าง" ของผู้ใช้)
- เขียน audit log `booking_room: draft → deleted` ใน `status_change_logs` ก่อนลบ
- BR ต้องอยู่ใต้ booking ที่ระบุจริง — ใส่ BR id ของ booking อื่น = `404`

**Response `200`:**
```json
{
  "status": "success",
  "message": "ลบห้องออกจากการจองเรียบร้อยแล้ว",
  "booking_id": "booking-uuid",
  "remaining_rooms": 1,
  "total_amount": 3000
}
```

**Errors:**

| Code | Cause |
|------|-------|
| 401  | ไม่ได้ล็อกอิน |
| 403  | ไม่ใช่เจ้าของ booking และไม่ใช่ admin |
| 404  | ไม่พบ booking / ไม่พบ BR / BR ไม่ได้อยู่ใต้ booking นี้ |
| 422  | Booking หรือ BR ไม่ใช่ draft / เป็นห้องสุดท้ายของ booking |
| 500  | Unexpected (ซ่อน message จริง + `Log::error`) |

---

### DELETE `/bookings/{bookingId}` — Delete a draft booking

🌟 **(17/08/26)**: เจ้าของ (หรือ admin) ลบ draft booking ของตัวเองได้ — hard delete cascade แบบเดียวกับ `CleanupExpiredDrafts` (Addon ทุกห้อง → BookingRoom ทุกห้อง → payments → confirmations → Booking)

🔒 **Auth required** · Ownership: **booking owner** or **admin** · ⏱ Rate-limited: 5 requests/minute

**Constraints:**
- Booking `status = 'draft'` เท่านั้น (จ่ายเงิน/ยืนยันแล้วลบไม่ได้) → `422`
- เป็น **hard delete** ไม่ใช่ transition ใหม่ใน state machine (ไม่มี `cancelled` เหมือนเดิม) — แต่เขียน audit log `booking: draft → deleted` เก็บไว้ใน `status_change_logs` ก่อนลบ
- ทำใน `DB::transaction` + `lockForUpdate` + re-check status — กัน race กับ confirm/verify ที่กำลังเปลี่ยน status พร้อมกัน

**Response `200`:**
```json
{
  "status": "success",
  "message": "ลบรายการจองเรียบร้อยแล้ว",
  "booking_id": "booking-uuid"
}
```

**Errors:**

| Code | Cause |
|------|-------|
| 401  | ไม่ได้ล็อกอิน |
| 403  | ไม่ใช่เจ้าของ booking และไม่ใช่ admin |
| 404  | ไม่พบ booking ที่ระบุ |
| 422  | Booking ไม่ได้อยู่ในสถานะ draft |
| 500  | Unexpected (ซ่อน message จริง + `Log::error`) |

---

### POST `/bookings/{id}/confirm` — Submit payment confirmation

🌟 **Refactor (24/07/26)**: User ส่งหลักฐานการชำระ (slip + time) → สร้าง `booking_confirmations` row + booking `draft → paid`. Replaces deprecated webhook flow.
🌟 **Refactor (25/08/26)**: booking `draft → pending` แทน (mirror กับ confirmation) — `paid` + `is_paid=true` จะเกิดตอน admin **verify** เท่านั้น
🌟 **Refactor (19/08/26)**: ลบ `payment_method` ออก — flow เหลือ "ส่งสลิป → รอแอดมินตรวจ" อย่างเดียว (`slip_image` บังคับเสมอ, `transfer_time` optional)
🌟 **Refactor (19/08/26 #2)**: สลิปย้ายไปเก็บบน **private disk** (`storage/app/private/slips/` — เว็บเปิดตรงๆ ไม่ได้) + metadata ลง `images` table (polymorphic) · ดูรูปผ่าน **signed URL อายุ 15 นาที** เท่านั้น (ดู [`GET /images/{id}/file`](#get-imagesidfile--serve-image-via-signed-url))
💳 **Payment types (25/09/26)**: เพิ่ม **`amount` (บาท, ≥ 1)** — ยอดที่ user แจ้งตามสลิป · 💳 **(08/10/26)** `amount` **กลับเป็น optional (nullable)** — user ไม่แจ้งยอดก็ส่งสลิปได้ (ยัง 422 ถ้าส่งมาเป็น 0 หรือไม่ใช่จำนวนเต็ม) · 💳 **(06/11/26, ย้อนมติ 25/09/26)** booking `deferred` **รับสลิปผ่าน endpoint นี้แล้วทุกสถานะหลัก** (draft/verify_error/paid/confirmed — เก็บยอดค้างเป็นงวดได้) — **admin ส่ง = ยืนยันทันที** (instant-verify: confirmation `verified` + เขียน ledger เมื่อแจ้ง amount + บิล confirmed), **เจ้าของส่ง = flow เดิม** (`pending` รอ verify) · 💳 **(16/11/26, P0-2 Collect)** ขยายให้ **`admin` + `staff`** ส่งสลิป Collect บนบิล `full`/`deposit`/`deferred` สถานะ **`paid` / `confirmed`** ได้แบบ **instant-verify** เช่นเดียวกัน (เก็บมัดจำงวดที่เหลือ / `change-room` / tier-change / add-on กลางพัก / `additional_charges`) · บิล `full`/`deposit` ในสถานะ `draft`/`verify_error` และสิทธิ์เจ้าของบิลทั่วไปยังคง flow เดิม (`staff` ที่ไม่ใช่เจ้าของบิลส่งใน `draft`/`verify_error` ได้ **403**, เจ้าของบิลทั่วไปใน `paid`/`confirmed` ได้ **422**) · การเก็บเงินสดหน้าเคาน์เตอร์ยังคงใช้ `POST /front-desk/{bookingId}/payment` ได้ตามเดิม

🔒 **Auth required** · Ownership: User (owner), admin, or staff (Collect `paid`/`confirmed` only) · **Throttle**: `5,1`

**Content-Type**: `multipart/form-data` (เพราะมีไฟล์ slip)

**Request Body**:

| Field             | Type      | Required | Description                                   |
|-------------------|-----------|----------|-----------------------------------------------|
| `slip_image`      | file      | ✅       | ไฟล์สลิป (jpeg/png/jpg, max 4MB) — บังคับเสมอ |
| `transfer_time`   | datetime  | ❌       | เวลาที่ลูกค้าแจ้งโอน (จากสลิป), ไม่ใช่อนาคต |
| `amount`          | integer   | ❌       | 💳 ยอดที่ชำระตามสลิป (บาท, ≥ 1 ถ้าส่ง) — เก็บเป็น `booking_confirmations.amount` (ชั้น A) · ไม่ส่ง = null (verify ไม่แตะ ledger/is_paid) |

**Example**:
```bash
curl -X POST /api/v1/bookings/{id}/confirm \
  -H "Authorization: Bearer <token>" \
  -F "slip_image=@slip.jpg" \
  -F "transfer_time=2026-07-24T10:30:00Z" \
  -F "amount=750"
```

**Response 201**:
```json
{
  "status": "success",
  "message": "ส่งหลักฐานการชำระเรียบร้อย — รอแอดมินตรวจสอบ",
  "confirmation_id": "confirmation-uuid",
  "confirmation_status": "pending",
  "amount": 750,
  "expected_amount": 750,
  "booking_status": "pending",
  "booking_is_paid": false,
  "payment_recorded": null,
  "payment_type": "deposit",
  "deposit_amount": 750,
  "paid_amount": 0,
  "outstanding_amount": 1500,
  "slip_image_url": "http://localhost/api/v1/images/<image-uuid>/file?expires=...&signature=..."
}
```

> 🖼️ `slip_image_url` เป็น **signed URL อายุ 15 นาที** — 🔐 (26/10/26) การเปิดไฟล์ต้องส่ง `Authorization: Bearer <token>` ด้วย (เจ้าของ booking / admin เท่านั้น — ดู `GET /images/{id}/file`) · frontend ใช้ `fetch` + header แล้วแปลงเป็น blob URL (`URL.createObjectURL`) แทน `<img src>` ตรงๆ · หมดอายุ/พ้น response ต้องขอ response ใหม่ (ไม่มี URL ถาวรสำหรับสลิปอีกต่อไป)
> 💳 `expected_amount` = ยอดที่ระบบคาดว่าต้องชำระ ณ ตอนนี้ (deposit งวดแรก = ยอดมัดจำ, กรณีอื่น = `outstanding_amount`) · 4 field `payment_type/deposit_amount/paid_amount/outstanding_amount` ส่งทุก response ของ booking ทุก role

**Guards** (422 on failure):
- ❌ Booking ไม่อยู่ในสถานะที่รับ — เจ้าของบิลทั่วไป (non-admin/non-staff): รับเฉพาะ `draft` หรือ `verify_error` (หลัง reject booking จะเป็น `verify_error` เพื่อส่งใหม่) · `admin`: รับ `draft`, `verify_error`, `paid`, `confirmed` ทุก `payment_type` · `staff`: รับ `paid`, `confirmed` ทุก `payment_type` (Collect) + `draft`/`verify_error` เฉพาะบิลที่ตัวเองเป็นเจ้าของ (`pending` และ `complete` ยังไม่รับทุกกรณี)
- ❌ หมดเวลา (`payment_deadline` ผ่านแล้ว — ตรวจเฉพาะ `draft` ของบิล full/deposit, `verify_error` ส่งใหม่ได้แม้หมด deadline · 💳 **deferred ไม่มีวันหมดอายุ** — ข้าม guard นี้)
- ❌ มี confirmation `pending` อยู่แล้ว (1 pending max — กัน spam, ใช้กับ deferred ด้วย)
- ❌ ไม่ส่ง `slip_image` (บังคับเสมอ)
- ❌ ส่ง `amount` < 1 หรือไม่ใช่จำนวนเต็ม (ไม่ส่ง = `null`)
- ❌ Ownership — ผู้ที่ไม่ใช่ `admin`/`staff` ส่งแทนคนอื่นไม่ได้ → **403** · `staff` ที่ไม่ใช่เจ้าของบิลส่งในสถานะ `draft`/`verify_error` ไม่ได้ → **403**

💳 **Instant-verify (`admin` ส่งสลิปบน `deferred` ทุกสถานะหลัก หรือ `admin`+`staff` ส่งสลิป Collect บนสถานะ `paid`/`confirmed` ทุก `payment_type` — 06/11/26 + 16/11/26)**: response เป็น `confirmation_status: "verified"` + `booking_status: "confirmed"` ทันที (ไม่รอ verify) + field `payment_recorded` = payments row ที่เขียน (`booking_is_paid` อัปเดตตาม `paid ≥ total + charges`) · กรณีไม่ส่ง `amount`: `deferred`/`deposit` ไม่เขียน ledger (`payment_recorded = null`), ส่วน `full` เติมยอดคงค้าง `outstanding_amount` ให้อัตโนมัติเหมือน `verify()` · เส้นทางสถานะ: `draft→confirmed` · `verify_error→pending→paid→confirmed` · `paid→confirmed` · `confirmed` คงสถานะ (`draft`/`verify_error` ของ `full`/`deposit` แม้ `admin` ส่งยังคงเป็น `pending` รอ verify ตามเดิม)

---

### PUT `/booking-confirmations/{id}/verify` — Admin verify slip

🔒 **Admin only** · Pending → verified + booking `pending → paid → confirmed`

💳 **(25/09/26)**: verify ผ่าน = **เงินเข้าจริง** → เขียน **payments ledger row** ใหม่ (`amount` = ยอดที่ user แจ้ง, `reference_number` = confirmation UUID, `received_by` = admin) · `is_paid` = `SUM(payments) ≥ total_amount + charges_total` (💸 15/10/26 — charges ค่าปรับ/ค่ายืม/addon บวกยอดจริง · full จ่ายเต็ม → true เหมือนเดิม · deposit งวดแรก → false จนจ่ายครบ) · 💳 **(08/10/26)** สลิปที่ **ไม่แจ้งยอด (amount = null)** → เดิมไม่เขียน ledger · 💳 **(22/10/26 — bug fix "บิล full ยังค้างชำระหลัง verify")**: ถ้า `payment_type = full` → verify = ยืนยัน "จ่ายครบ" → **เขียน ledger = ยอดคงค้าง ณ ตอน verify** (`total + charges − จ่ายมาแล้ว`; outstanding = 0 อยู่แล้วไม่เขียน) + `is_paid` ตามสูตร · **`deposit` คงพฤติกรรม 08/10/26 เดิม** — ไม่เดายอดงวด (admin ตัดสินจากภาพสลิป + เก็บส่วนที่เหลือผ่าน `recordPayment` ภายหลังได้)

**Request Body**: `{ "review_note": "optional reason" }`

**Response 200**: `{ "status": "success", "confirmation": { ..., "slip_image": { "id": "...", "url": "<signed URL 15 นาที>", "mime_type": "image/jpeg", "size": 184320, "original_name": "slip.jpg", "category": "slip" }, "booking": { ..., "booking_type": "daily" } }, "expected_amount": 0, "claimed_amount": 1500, "payment_recorded": { ...payments row }, "booking_status": "confirmed", "booking_is_paid": true, "payment_type": "full", "deposit_amount": null, "paid_amount": 1500, "outstanding_amount": 0 }`

> 🖼️ **(26/10/26)** `slip_image` JSON ซ่อน field ภายในแล้ว (`path`, `disk`, `imageable_id`, `imageable_type`, `uploaded_by`, `metadata` ไม่ serialize) — เหลือ `id`, `mime_type`, `size`, `original_name`, `category`, timestamps, `url`

> 💳 `expected_amount` (ระบบคำนวณ) vs `claimed_amount` (ยอด user แจ้ง) = คู่เทียบแบบ **soft** — ระบบไม่ hard-reject ยอดไม่ตรง (เผื่อค่าโอน) admin ตัดสินเอง

---

### PUT `/booking-confirmations/{id}/reject` — Admin reject slip

🔒 **Admin only** · Pending → rejected, **booking `pending → verify_error`** (รอ user ส่ง slip ใหม่ = row ใหม่)

**Request Body**: `{ "review_note": "slip ไม่ชัด" }`

**Response 200**: `{ "status": "success", "confirmation": { ..., "slip_image": {...}, "booking": { ..., "booking_type": "daily" } }, "booking_status": "verify_error", "payment_type": ..., "deposit_amount": ..., "paid_amount": ..., "outstanding_amount": ... }`

> 💳 reject **ไม่เขียน payments row** (ยังไม่รับเงิน) — ยอด 4 field ส่งกลับเพื่อ consistency (ค่าไม่เปลี่ยน)

---

### GET `/booking-confirmations/pending` — Admin dashboard list

🔒 **Admin only** · Paginated (15/page, FIFO oldest-first) · eager-loads `booking.user`, `booking.bookingRooms`, `reviewer`, `slipImage`

💳 **(25/09/26)**: แต่ละ row มี `amount` (ยอด user แจ้ง — claimed) + `expected_amount` (ระบบคำนวณจาก booking: deposit งวดแรก = ยอดมัดจำ / กรณีอื่น = outstanding) — admin เห็นคู่เทียบตั้งแต่หน้า list

**Response 200**: `{ "status": "success", "confirmations": { "data": [ { ..., "booking": { ..., "booking_type": "daily" } } ] } }`

---

### GET `/images/{id}/file` — Serve image via signed URL

🖼️ **(19/08/26)** — ให้บริการไฟล์รูป (สลิป / check-in evidence / รูป housekeeping / 🖼️ avatar รูปโปรไฟล์) จาก private disk ผ่าน **signed URL อายุ 15 นาที**

🔐 **(26/10/26) ต้องส่ง `Authorization: Bearer <token>`** — token + signature คุมคู่กัน (2 ชั้น) · ผู้ขอต้องเป็น:
- **admin** — เห็นได้ทุกรูป
- **เจ้าของรูปตาม imageable** — สลิป (`BookingConfirmation`) / check-in evidence (`BookingRoom`) → เจ้าของ booking (org booking `user_id = null` → admin เท่านั้น) · รูป housekeeping (`HousekeepingTask`) → แม่บ้านที่ถูก `assigned_to` 🪪 **(02/12/26)** + หัวหน้าแม่บ้าน (`housekeeping_head` — ตรวจรับงานต้องเห็นหลักฐาน before/after) · 🖼️ **(11/11/26)** avatar (`User`) → เจ้าของโปรไฟล์เอง
- type แปลกปลอม → admin เท่านั้น (fail-closed)

**Throttle**: `10,1`

- URL ถูกออกให้เฉพาะใน response ของผู้มีสิทธิ์ เท่านั้น เช่น `slip_image_url` จาก `POST /bookings/{id}/confirm` หรือ `confirmation.slip_image.url` จาก verify/reject/pending หรือ 🖼️ `user.avatar.url` จาก `GET /me` / `data.url` จาก `POST /profile/avatar`
- ⚠️ Route นี้ **exempt `RequireJsonAccept`** เฉพาะจุดเดียวในระบบ — เพื่อให้ fetch รูปที่ส่ง `Accept: image/*` โหลดได้ (มิฉะนั้นโดน 406) — เหตุผลถูกบันทึกใน `cline.md`
- ไฟล์จริงอยู่ที่ `storage/app/private/slips/...` — ไม่มี symlink สาธารณะ

**Example**:
```bash
curl -H "Authorization: Bearer <TOKEN>" \
  "http://localhost/api/v1/images/<image-uuid>/file?expires=1755600000&signature=abc123..."
```

**Response 200**: ไฟล์ภาพ stream inline (`Content-Type: image/jpeg` ฯลฯ)

**Errors**:
- `401` — ไม่ส่ง token / token หมดอายุ (ตรวจก่อน signature)
- `403` — ล็อกอินแล้วแต่ไม่ใช่เจ้าของรูป/admin · หรือลายเซ็นไม่ถูกต้อง / ถูกแกะ / หมดอายุ (เกิน 15 นาที)
- `404` — Image row มีแต่ไฟล์ถูกลบไปแล้ว (เช่น ผ่านรอบ cleanup)

> 💡 **Frontend pattern**: `<img src>` ใส่ header ไม่ได้ — ให้ `fetch(url, { headers: { Authorization: Bearer } })` → `response.blob()` → `URL.createObjectURL(blob)` แล้วค่อยใส่ใน `<img src>`

**Retention (cleanup รอบ 02:30 ทุกวัน — `app:cleanup-images`)**:
- สลิปของ confirmation `rejected` เก่ากว่า `SLIP_RETENTION_DAYS` (default 30) วัน → ลบรูป (คง confirmation row ตาม audit trail)
- สลิป `verified` เก็บไว้ทั้งหมด (หลักฐานการเงิน — ห้ามลบอัตโนมัติ)
- ไฟล์/row กำพร้า (ไม่มี row คุม / confirmation หายไปแล้ว) → เก็บกวาดทิ้ง

---

### GET `/bookings/{id}` — Get booking by ID

🔒 **Auth required** · Ownership: User can only view own bookings (admin sees all)

**Path Params:** `id` (UUID, format: 36 chars)

> 💳 **(22/10/26) `confirmations` — ประวัติส่งสลิป 1:N:** ทุก endpoint ที่ return **booking object เต็ม** จะแนบ `confirmations` เป็น **array** ครบทั้ง 6 จุด — `GET /bookings`, `GET /bookings/{id}`, `PUT`/`DELETE /bookings/{bookingId}/discount-code`, `PUT /bookings/{id}` (admin payment), `PUT /bookings/{bookingId}/assign-rooms` · แต่ละแถวคือหนึ่งครั้งที่ user ส่งสลิป (`pending`/`verified`/`rejected` — reject แล้วส่งใหม่ = แถวใหม่) พร้อม `slip_image` (morph `Image` — มี `url` signed URL อายุ 15 นาที; ยังไม่เคยส่งสลิป = `[]`, สลิป rejected เกิน retention = `slip_image: null`) · endpoint ที่ return แค่ `booking_id`/`booking_status` (create/confirm/check-in ฯลฯ) **ไม่แนบ** · ตัวตน reviewer ดูรายละเอียดได้ผ่าน `/booking-confirmations/*` (admin)

**Response `200`:**
```json
{
  "status": "success",
  "message": "ดึงข้อมูลการจองเรียบร้อยแล้ว",
  "booking": {
    "id": "booking-uuid",
    "user_id": "user-uuid",
    "owner": { "type": "user", "id": "user-uuid", "name": "Somchai Jaidee", "erp": null, "customer_name": null, "customer_phone": null, "customer_email": null },
    "confirmation": "202606-00001",
    "source": "online",
    "status": "paid",
    "total_amount": 2400,
    "is_paid": true,
    "payment_deadline": "...",
    "user": { ...user... },
    "booking_rooms": [
      {
        "id": "br-uuid",
        "booking_id": "booking-uuid",
        "room_type_id": "rt-uuid",
        "room_id": "room-uuid-or-null",
        "check_in": "2026-06-20",
        "check_out": "2026-06-22",
        "guests": [...],
        "billing_address": null,
        "billing_comment": null,
        "addon": {...}
      }
    ],
    "confirmations": [
      {
        "id": "confirmation-uuid",
        "booking_id": "booking-uuid",
        "transfer_time": "2026-06-20T10:00:00+07:00",
        "amount": 2400,
        "status": "verified",
        "reviewed_by": "admin-uuid",
        "reviewed_at": "2026-06-20T11:00:00+07:00",
        "review_note": null,
        "expected_amount": 2400,
        "slip_image": { "id": "image-uuid", "url": "http://localhost/api/v1/images/image-uuid/file?expires=...&signature=...", "...": "..." }
      }
    ]
  }
}
```

**Response `403`:** Trying to view another user's booking
**Response `404`:** Booking not found

---

### PUT `/bookings/{id}/status` — Update booking status (Admin)

🔒 **Admin only** · `{id}` บังคับรูปแบบ UUID `[0-9a-f\-]{36}` (2026-11-11, ticket 03: unify จาก `PUT /bookings/update/{id}` เดิมที่ถอดออกแล้ว)

Uses **state machine** — see [Booking State Machine](#booking-state-machine).

**Request Body:**
```json
{
  "status": "confirmed"
}
```

**Allowed `status` values:** *(container-level)*
`draft`, `paid`, `confirmed`, `complete`

> 🌟 **Refactor (25/06/26)**: `checked_in`/`checked_out`/`no_show` moved to **BookingRoom-level**. The booking container only tracks `draft` → `paid` → `confirmed` → `complete`.
> 💳 **(25/09/26) deferred approval**: booking `deferred` อนุมัติผ่าน endpoint นี้ (ตั้ง `status=confirmed` — transition `draft → confirmed` walk-in path เดิม) — ไม่มี endpoint/state ใหม่ · response เพิ่ม `payment_type`, `deposit_amount`, `paid_amount`, `outstanding_amount` · 💳 **(06/11/26)** ไม่ใช่ช่องทางเดียวอีกแล้ว — admin แนบสลิปอนุมัติได้ผ่าน `POST /bookings/{id}/confirm` โดยตรง (instant-verify ดูหัวข้อ confirm) · endpoint นี้ยังใช้ได้สำหรับอนุมัติแบบไม่แนบสลิป

**Response `200`:**
```json
{
  "status": "success",
  "message": "อัปเดตสถานะเป็น confirmed โดยคุณ admin เรียบร้อยแล้ว",
  "booking_id": "booking-uuid",
  "booking_status": "confirmed",
  "payment_type": "deferred",
  "deposit_amount": null,
  "paid_amount": 0,
  "outstanding_amount": 1500
}
```

**Response `422`:** Invalid state transition
```json
{
  "status": "error",
  "message": "ไม่อนุญาตให้เปลี่ยนสถานะจาก 'draft' ไปเป็น 'checked_out' ตาม Flow ระบบ"
}
```

---

### PUT `/bookings/{bookingId}/assign-rooms` — Auto-assign rooms (Admin)

🔒 **Admin only** (or booking owner)

Assigns actual room numbers to booking_rooms that don't have one yet. Booking must be `paid` or `confirmed`.

**Request Body (optional):**
```json
{
  "include_reserved": true
}
```

> 🏨 **(24/09/26) `include_reserved`** — admin เท่านั้น: allocator โหลด pool ตัดเฉพาะห้องติด **maintenance period** — ห้องติด **reserved period** ทับช่วงเข้าพักถูก assign ได้ (ดูสัญญาเต็มหัวข้อ "Flag `include_reserved`" หมวด Rooms) · **ไม่ persist** — booking ที่สร้างด้วย flag แต่ assign ไม่ส่ง flag อาจ 422 เมื่อเหลือแต่ห้องสำรอง (fail-safe — ระบบไม่ดึงห้องสำรองเอง) · assignment แตะแค่ `booking_rooms.room_id` — สถานะกายภาพห้อง + period row ไม่ถูกแตะ · non-admin (booking owner ทั่วไป) ส่ง flag = เมยายีเงียบ ๆ

**Response `200`:**
```json
{
  "status": "success",
  "message": "จัดการระบุเลขห้องอัตโนมัติให้จำนวน 2 ห้องเรียบร้อยแล้ว",
  "booking": {
    "id": "booking-uuid",
    "booking_rooms": [
      {
        "id": "br-uuid",
        "room_type_id": "rt-uuid",
        "room_id": "room-uuid",
        "addon": { ... }
      }
    ]
  }
}
```

> 🌟 **(26/08/26, 27/08/26)**: `booking_rooms` ใน response นี้คืน format เดียวกันกับ endpoint อื่นๆ ทุกตัว (`addon` relation — ซ่อน `room_type`/`room` object)

> 💳 **(22/10/26):** `booking` ใน response แนบ `confirmations` (array ประวัติส่งสลิป + `slip_image` signed URL) — รูปแบบเต็มดูหัวข้อ `GET /bookings/{id}`

**Response `422`:**
- Booking not in `paid`/`confirmed` status
- No rooms available for the requested type — รวมกรณี admin **ไม่**ส่ง flag แล้วเหลือแต่ห้องติด reserved period (ส่ง `include_reserved=true` ใหม่เพื่อใช้ห้องสำรอง)

---

### GET `/bookings/{id}/status-logs` — Booking state-change audit log (Admin)

🔒 **Admin only**

Returns the audit trail of status transitions for a booking — both the **booking container** and every **booking_room** under it, ordered oldest → newest.

Each log row captures **who** changed **what** **when**:
| Field | Type | Description |
|---|---|---|
| `entity_type` | string | `booking` \| `booking_room` |
| `entity_id` | uuid | the id of the booking or booking_room that changed |
| `from_status` | string | previous status |
| `to_status` | string | new status |
| `role` | string | role that authorized the transition (`user`/`guest`/`admin`/`system`/...) |
| `causer_id` | uuid\|null | `Auth::id()` of the user who triggered it — **null for system/queue transitions** (e.g. auto `confirmed → complete` via `syncStatusFromRooms`) |
| `note` | string\|null | reserved for future context |
| `created_at` | timestamp | when the transition occurred |

> 📝 Logs are written inside `transitionStatus()` (the single chokepoint). A transition that fails validation (throws 422/403) writes **no** log. Log rows participate in the caller's DB transaction and roll back together on failure.

**Response `200`:**
```json
{
  "status": "success",
  "message": "Status change logs retrieved",
  "booking_id": "booking-uuid",
  "logs": [
    {
      "id": "log-uuid",
      "entity_type": "booking",
      "entity_id": "booking-uuid",
      "from_status": "draft",
      "to_status": "paid",
      "role": "user",
      "causer_id": "user-uuid",
      "note": null,
      "created_at": "2026-08-04T10:00:00.000000Z"
    },
    {
      "id": "log-uuid-2",
      "entity_type": "booking_room",
      "entity_id": "br-uuid",
      "from_status": "confirmed",
      "to_status": "checked_in",
      "role": "admin",
      "causer_id": "admin-uuid",
      "note": null,
      "created_at": "2026-08-04T11:30:00.000000Z"
    }
  ]
}
```

**Response `404`:** booking id not found.

---

### GET `/rooms/{id}/status-logs` — Room state-change audit log (Admin)

🔒 **Admin only** 📝 (24/09/26, REQ-039 — wayfinder `room-state-periods` ticket 03)

Returns the audit trail of **room** status transitions (`entity_type='room'` on `status_change_logs`), ordered oldest → newest. Precedent: `GET /bookings/{id}/status-logs`.

- Written inside `Room::transitionStatusTo()` (single chokepoint) — every transition via `PUT /rooms/{id}/status`, front-desk check-in/out, housekeeping task completion, walk-in, and `app:daily-room-maintenance` is captured automatically.
- `role` = role of the acting user (looked up from `causer_id`); cron/system transitions log `role='system'` with **null** `causer_id`.
- **Retention 1 ปีย้อนหลัง (REQ-039):** `app:cleanup-status-logs` (schedule รายวัน 02:45) ตัดเฉพาะ row `entity_type='room'` ที่เก่ากว่า `config/room_status_log.php` `retention_days` (env `ROOM_STATUS_LOG_RETENTION_DAYS`, default `365`) — **log ของ booking/booking_room ไม่ถูกแตะ** มี `--dry-run` ให้นับก่อน
- 🏨 เมื่อ map `room-state-periods` ตรง spec: ห้องที่อยู่ใน period สำรอง/ซ่อม ไม่มี transition ให้ log — ประวัติของ reserved/maintenance อ่านจากตาราง `room_state_periods` โดยตรง (audit ชั้นเอง)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Room status logs retrieved",
  "room_id": "room-uuid",
  "room_number": "101",
  "logs": [
    {
      "id": "log-uuid",
      "entity_type": "room",
      "entity_id": "room-uuid",
      "from_status": "available",
      "to_status": "dirty",
      "role": "housekeeping",
      "causer_id": "user-uuid",
      "note": null,
      "created_at": "2026-09-24T02:45:00.000000Z"
    }
  ]
}
```

**Response `404`:** room id not found.

---

### POST `/discounts/validate` — Validate discount code & preview quota 🎟️

🔒 **Auth required** · Rate limit: `10,1`

Preview a discount code and check live quota remaining without side effects (does NOT hold or reserve a slot).

**Request Body:**
```json
{
  "code": "SUPER50",
  "check_in": "2026-09-10",
  "check_out": "2026-09-12"
}
```
> `check_in` and `check_out` are optional. If provided, the code's `stay_from` / `stay_until` window is validated.
>
> 🎯 `discount.room_type_ids` ใน response = **room-type targeting** ของโค้ด: `null` = ใช้ได้กับ**ทุก** room type · array ของ UUID = จำกัดเฉพาะ room type ที่ระบุ — การเช็ค eligibility รายห้องเกิดตอน apply จริง (endpoint นี้ preview เฉพาะ quota + stay window ไม่รับ room context)

**Response `200`:**
```json
{
  "status": "success",
  "message": "โค้ดใช้งานได้",
  "discount": {
    "id": "9d1f3c2e-4b6a-7d8e-9f0a-1b2c3d4e5f6a",
    "code": "SUPER50",
    "type": "percent",
    "value": 50,
    "room_type_ids": null,
    "room_type_values": null,
    "usable_from": "2026-09-01T00:00:00.000000Z",
    "usable_until": "2026-09-30T23:59:59.000000Z",
    "stay_from": "2026-09-01",
    "stay_until": "2026-12-20",
    "max_uses": 10,
    "max_uses_per_user": 3,
    "is_active": true,
    "created_at": "2026-08-27T11:00:00.000000Z",
    "updated_at": "2026-08-27T11:00:00.000000Z"
  },
  "quota": {
    "global_used": 3,
    "global_max": 10,
    "global_remaining": 7,
    "per_user_used": 1,
    "per_user_max": 3,
    "per_user_remaining": 2
  }
}
```
> `*_max` / `*_remaining` = `null` เมื่อโค้ดไม่จำกัดโควตานั้น · `per_user_*` นับของ**ผู้ล็อกอินที่เรียก** (ถ้า admin preview ให้บิลของคนอื่น ตัวเลขนี้ไม่ใช่ของเจ้าของบิล — ตัวจริงตรวจตอน apply)

**Error responses (อัปเดต doc 01/12/26):** `401` ยังไม่ล็อกอิน · `429` เกิน throttle · `422` validation (`code` ขาด / `check_out` ไม่หลัง `check_in`) แบบ Laravel `errors` · `422` business rule — body `{"status":"error","message":"..."}`:

| สาเหตุ | `message` |
|---|---|
| ไม่พบโค้ด | `ไม่พบโค้ดส่วนลด {CODE} ในระบบ` |
| โค้ดถูกปิดใช้งาน | `โค้ด {CODE} ถูกปิดใช้งานแล้ว` |
| ยังไม่ถึง `usable_from` | `โค้ด {CODE} ยังไม่ถึงช่วงเวลาใช้งาน (ใช้ได้ตั้งแต่ Y-m-d H:i)` |
| เลย `usable_until` | `โค้ด {CODE} หมดเขตใช้งานแล้ว (ใช้ได้ถึง Y-m-d H:i)` |
| ช่วงเข้าพักไม่อยู่ใน `stay_from`–`stay_until` | `ช่วงเข้าพักไม่อยู่ในเขตของโค้ด (พักได้ Y-m-d ถึง Y-m-d)` |
| โควตารวมหมด | `โค้ด {CODE} ถูกใช้ครบโควตาแล้ว` |
| โควตาต่อคนหมด | `คุณใช้โค้ด {CODE} ครบโควตาต่อคนแล้ว ({max} ห้อง)` |

> 📅 ช่วงเข้าพักถูกตรวจ**เฉพาะเมื่อ**ส่งทั้ง `check_in` และ `check_out` มา และโค้ดตั้ง `stay_from`/`stay_until` ไว้ — ส่งมาไม่ครบคู่ = ข้ามการตรวจนี้ · preview ผ่าน ≠ apply ผ่านแน่นอน (apply ยังตรวจ room type รายห้อง + โควตา K ห้อง)

---

### GET `/discounts/{code}` — Get discount details by code or UUID 🎟️

🔒 **Auth required** (All user roles: `user`, `ku_member`, `guest`, `staff`, `admin`, etc.) · Rate limit: `10,1`

Lookup discount information by code name (case-insensitive) or UUID without requiring an active booking.

> ⚠️ **Response shape ขึ้นกับ role (อัปเดต doc 01/12/26 — โค้ดเป็นแบบนี้ตั้งแต่ 07/09/26):**
> - **`admin`** → `discount` = Discount object **เต็ม** (เหมือน `POST /discounts/validate`) และเห็นโค้ดที่ปิดใช้งานแล้วด้วย
> - **role อื่นทุก role** → `discount` = **safe subset** 12 field เท่านั้น (ตัวอย่างด้านล่าง) — **ไม่มี** `max_uses`, `max_uses_per_user`, `is_active`, `created_at`, `updated_at` · โค้ดที่ปิดใช้งาน (`is_active = false`) → **`404`** เหมือนไม่มีโค้ดนี้
> - 🎟️ **(02/12/26)** safe subset เพิ่ม `room_type_ids` + `room_type_values` — หน้าจองโชว์ได้ว่าประเภทห้องไหนใช้โค้ดได้และได้ส่วนลดเท่าไร
> - ถ้า FE ต้องรู้โควตาคงเหลือหรือดูว่าโค้ดใช้ได้จริงไหม ให้ใช้ `POST /discounts/validate` แทน

**Response `200` (non-admin — safe subset):**
```json
{
  "status": "success",
  "message": "ดึงข้อมูลโค้ดส่วนลดเรียบร้อยแล้ว",
  "discount": {
    "id": "9d1f3c2e-4b6a-7d8e-9f0a-1b2c3d4e5f6a",
    "code": "SUPER50",
    "type": "percent",
    "value": 50,
    "room_type_ids": null,
    "room_type_values": null,
    "start_date": "2026-09-01T00:00:00.000000Z",
    "end_date": "2026-09-30T23:59:59.000000Z",
    "usable_from": "2026-09-01T00:00:00.000000Z",
    "usable_until": "2026-09-30T23:59:59.000000Z",
    "stay_from": "2026-09-01",
    "stay_until": "2026-12-20"
  }
}
```
> `start_date` / `end_date` = alias ของ `usable_from` / `usable_until` (ISO string, `null` ถ้าไม่ได้ตั้ง) — ค่าเดียวกัน ใช้คู่ไหนก็ได้

**Response `200` (admin — full object):**
```json
{
  "status": "success",
  "message": "ดึงข้อมูลโค้ดส่วนลดเรียบร้อยแล้ว",
  "discount": {
    "id": "9d1f3c2e-4b6a-7d8e-9f0a-1b2c3d4e5f6a",
    "code": "SUPER50",
    "type": "percent",
    "value": 50,
    "room_type_ids": null,
    "room_type_values": null,
    "usable_from": "2026-09-01T00:00:00.000000Z",
    "usable_until": "2026-09-30T23:59:59.000000Z",
    "stay_from": "2026-09-01",
    "stay_until": "2026-12-20",
    "max_uses": 10,
    "max_uses_per_user": 3,
    "is_active": true,
    "created_at": "2026-08-27T11:00:00.000000Z",
    "updated_at": "2026-08-27T11:00:00.000000Z"
  }
}
```

**Error responses:** `401` (Unauthenticated) · `404` (ไม่พบโค้ด — หรือโค้ดถูกปิดใช้งาน กรณีผู้เรียกไม่ใช่ admin): `{"status":"error","message":"ไม่พบโค้ดส่วนลด {code}"}`

> 🎯 **`room_type_ids`** — `null` = ใช้ได้ทุก room type · array ของ UUID = จำกัดเฉพาะ room type นั้น (eligibility ตรวจราย `booking_room` ตอน apply — รายละเอียดดูหัวข้อ Discount Management Endpoints) · **`room_type_values`** (02/12/26) — `null` = โค้ดค่าเดียว (ใช้ `value`) · array = ค่าส่วนลดแยกตามประเภทห้อง (ดูหัวข้อ "ค่าส่วนลดแยกตามประเภทห้อง")

---

### PUT `/bookings/{bookingId}/discount-code` — Apply / Change discount code 🎟️

🔒 **Auth required** (Owner or Admin) · Rate limit: `5,1`

Applies or swaps a discount code on an existing `draft` booking. Holds quota slots for eligible rooms and reprices the booking.

**Request Body:**
```json
{
  "code": "SUPER50"
}
```

> 🛡️ **Validation (2026-08-27):** missing/empty `code` → **`422`** standard Laravel validation errors (`{"message":..., "errors": {"code": [...]}}`) — ไม่ใช่ 500. Non-owner → `403`, non-draft booking → `422`.

> 🏛️ **บิลไม่มีเจ้าของ (walk-in โหมด B / บิลหน่วยงาน — 30/11/26):** ใส่โค้ดได้แล้ว (เดิม `500`) — รวมถึงใส่ผ่าน `discount_code` ของ `POST /bookings` และ `PUT /bookings/{id}` · บิลแบบนี้ไม่มีเจ้าของ จึงมีแค่ **admin** ที่เรียก endpoint นี้ได้ · นับเฉพาะโควตารวม `max_uses` **ไม่นับ `max_uses_per_user`** · บิลที่มีเจ้าของ: โควตาต่อคนนับที่**เจ้าของบิล** แม้ admin เป็นคนกดใส่โค้ดให้

> 🎯 **All-or-nothing:** ห้อง eligible K ห้อง = ต้องการ K slot — โควตาเหลือไม่พอทั้งชุด → `422` ทั้งคำขอ (ไม่ลดให้บางห้อง) · การ swap โค้ดจะคืน slot ของโค้ดเดิมก่อนนับใหม่

**Error responses:** `401` (ยังไม่ล็อกอิน) · `403` (ไม่ใช่เจ้าของ/admin) · `404` (ไม่พบ booking) · `422` — body `{"status":"error","message":"..."}`:

| สาเหตุ | `message` |
|---|---|
| บิลไม่ใช่ `draft` | `ใส่หรือลบโค้ดได้เฉพาะการจองสถานะ draft เท่านั้น` |
| ไม่พบโค้ด | `ไม่พบโค้ดส่วนลด {CODE} ในระบบ` |
| โค้ดถูกปิดใช้งาน | `โค้ด {CODE} ถูกปิดใช้งานแล้ว` |
| ยังไม่ถึง `usable_from` | `โค้ด {CODE} ยังไม่ถึงช่วงเวลาใช้งาน (ใช้ได้ตั้งแต่ Y-m-d H:i)` |
| เลย `usable_until` | `โค้ด {CODE} หมดเขตใช้งานแล้ว (ใช้ได้ถึง Y-m-d H:i)` |
| ไม่มีห้องเข้าเกณฑ์ (room type / ช่วงเข้าพัก) | `ไม่มีห้องในการจองนี้ที่ใช้โค้ด {CODE} ได้` |
| โควตารวมหมด | `โค้ด {CODE} ถูกใช้ครบโควตาแล้ว` |
| โควตารวมเหลือไม่พอ K ห้อง | `โค้ด {CODE} เหลืออีก {n} slot เท่านั้น (ต้องการ {K} slot)` |
| โควตาต่อคนไม่พอ | `คุณใช้โค้ด {CODE} ครบโควตาต่อคนแล้ว ({max} ห้อง)` |

> ⚠️ **Frontend contract (2026-08-27):** ถ้า admin **ปิดใช้งานหรือหมดอายุ** (`usable_until`) โค้ดที่ booking ถืออยู่ภายหลัง — hold + ส่วนลดเดิม**ยังค้างอยู่ใน draft** (reprice ไม่ re-validate) แต่การ `PUT .../rooms/*` จะโดน `422` ("โค้ดหมดเขต/ปิดใช้งาน") เพราะ re-apply ใหม่ไม่ผ่าน → ทางออกของ user คือ `DELETE /bookings/{bookingId}/discount-code` ก่อนแก้ไขห้อง

> 💳 **(22/10/26):** `booking` ใน response แนบ `confirmations` (array ประวัติส่งสลิป — บน draft ยังไม่ส่งสลิป = `[]`) — รูปแบบเต็มดูหัวข้อ `GET /bookings/{id}`

**Response `200`:**
```json
{
  "status": "success",
  "message": "ใส่โค้ดส่วนลดเรียบร้อยแล้ว",
  "booking": {
    "id": "9d1f3c2e-...",
    "confirmation": "202608-00001",
    "status": "draft",
    "discount_code": "SUPER50",
    "total_amount": 1600,
    "booking_rooms": [
      {
        "id": "...",
        "room_type_id": "...",
        "check_in": "2026-09-10",
        "check_out": "2026-09-12",
        "room_amount": 2400,
        "discount_amount": 1200,
        "amount": 1600,
        "addon": {
          "breakfast_enabled": true,
          "breakfast_code": "breakfast_200",
          "breakfast_price": 400,
          "extra_bed_price": 0,
          "early_checkIn_price": 0,
          "late_checkOut_price": 0,
          "...": "addon object เต็มดูหัวข้อ POST /bookings"
        }
      }
    ]
  }
}
```
> 💰 ตัวอย่าง (แก้หน่วย 01/12/26 — เดิมเป็นตัวเลขยุคสตางค์): ห้อง 1,200 บาท × 2 คืน = `room_amount` 2,400 · `SUPER50` (percent 50) ลด 1,200 · อาหารเช้า 200 × 2 คืน × 1 คน = 400 → `amount` = 2,400 − 1,200 + 400 = **1,600** (integer บาท)

---

### DELETE `/bookings/{bookingId}/discount-code` — Remove discount code 🎟️

🔒 **Auth required** (Owner or Admin) · Rate limit: `5,1`

Removes the discount code from a `draft` booking, releases held redemption slots, and reprices the booking to full rate.

> 💳 **(22/10/26):** `booking` ใน response แนบ `confirmations` (array ประวัติส่งสลิป — บน draft ยังไม่ส่งสลิป = `[]`) — รูปแบบเต็มดูหัวข้อ `GET /bookings/{id}`

**Response `200`:**
```json
{
  "status": "success",
  "message": "ลบโค้ดส่วนลดออกจากการจองเรียบร้อยแล้ว",
  "booking": {
    "id": "...",
    "discount_code": null,
    "total_amount": 2800,
    "booking_rooms": [
      {
        "id": "...",
        "room_amount": 2400,
        "discount_amount": 0,
        "amount": 2800
      }
    ]
  }
}
```

> 🧾 **Per-room `amount` (2026-09-03):** ทุก `booking_room` มี field `amount` (integer baht) = **ยอดสุทธิต่อห้อง**:
> `amount = room_amount − discount_amount + extra_bed_price + breakfast_price + early_checkIn_price + late_checkOut_price`
> Server คำนวณที่จุดเดียว (`DiscountService::reprice()`) ครบทุก flow รวมถึง walk-in — **invariant: Σ `booking_rooms.amount` == `bookings.total_amount`** (ทั้งสองฝั่ง net) frontend จึงไม่ต้องบวกเอง และห้ามส่ง `amount` เข้ามาเอง (read-only, server-computed)

---

### Discount Management Endpoints (Admin only) 🎟️

🔒 **Admin only**

| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/discounts` | List all discounts (Admin only, optional `?is_active=true/false`, `?code=CODE`, `?search=TERM`) |
| `GET` | `/discounts/{code}` | Get discount by code name or UUID (**All authenticated roles**, `200 OK` / `404 Not Found`) |
| `POST` | `/discounts` | Create a new discount (`201 Created`) |
| `PUT` | `/discounts/{id}` | Update discount attributes |
| `PATCH` | `/discounts/{id}/toggle` | Toggle `is_active` status |

> ❄️ **Note:** Discounts cannot be deleted (`DELETE` endpoint does not exist) to protect financial audit history. Soft toggle is used instead.

#### Request body — `POST /discounts` / `PUT /discounts/{id}` (อัปเดต doc 01/12/26)

| Field | Type | POST | PUT | กฎ |
|---|---|---|---|---|
| `code` | string | ✅ required | optional | max 50 · ระบบแปลงเป็น **UPPERCASE** + trim ให้ · ซ้ำแบบไม่สนตัวพิมพ์ → `422` · PUT: rename ไม่ได้ถ้ามี redemption ผูกอยู่ (ดู Update rules ด้านล่าง) |
| `type` | string | ✅ required | optional | `percent` \| `fixed` \| `set_room_price` |
| `value` | integer (บาท / %) \| null | ✅ required **ถ้าไม่ส่ง `room_type_values`** | ต้องส่ง `value` **หรือ** `room_type_values` เมื่อส่ง `type` | `percent`: **1–100** · `fixed`: **≥ 1** (🎟️ 30/11/26) · `set_room_price`: **≥ 0** · PUT ที่ส่งแต่ `value` จะตรวจตาม type เดิมของโค้ด · ห้ามส่งพร้อม `room_type_values` |
| `room_type_ids` | array of uuid \| null | optional | optional | `null`/ไม่ส่ง = ทุก room type · ห้ามซ้ำ · ต้องมีอยู่จริง · **ห้ามส่งพร้อม `room_type_values`** (server derive ให้) |
| `room_type_values` 🆕 | array of `{room_type_id, value}` \| null | optional | optional | (02/12/26) ค่าส่วนลด**แยกตามประเภทห้อง** — ≥ 1 แถว · `room_type_id` ต้องมีอยู่จริง ห้ามซ้ำ · `value` ใช้ช่วงเดียวกับ `value` ตาม `type` · ดูหัวข้อ "ค่าส่วนลดแยกตามประเภทห้อง" ด้านล่าง |
| `usable_from` | datetime \| null | optional | optional | ช่วงเวลาที่**กดใช้โค้ด**ได้ |
| `usable_until` | datetime \| null | optional | optional | ต้อง **หลัง** `usable_from` |
| `stay_from` | date \| null | optional | optional | ช่วง**วันเข้าพัก** — ต้องส่งคู่กับ `stay_until` |
| `stay_until` | date \| null | optional | optional | `≥ stay_from` — ต้องส่งคู่กับ `stay_from` |
| `max_uses` | integer \| null | optional | optional | ≥ 1 · `null` = ไม่จำกัด · โควตารวม (นับ slot `held` + `used`) |
| `max_uses_per_user` | integer \| null | optional | optional | ≥ 1 · `null` = ไม่จำกัด · นับต่อ**เจ้าของบิล** (ไม่ใช่คนกดปุ่ม) · บิลไม่มีเจ้าของไม่นับโควตานี้ |

> `is_active` ไม่รับผ่าน POST/PUT — โค้ดใหม่ active เสมอ เปลี่ยนสถานะได้ทาง `PATCH /discounts/{id}/toggle` เท่านั้น

**Response:** `POST` → `201` · `PUT`/`PATCH toggle` → `200` — ทั้งหมดเป็น `{ "status": "success", "message": "...", "discount": { Discount object เต็ม } }` · validation ไม่ผ่าน → `422` (Laravel `errors`) · `PUT`/`PATCH` ไม่พบ id → `404`

ตัวอย่าง `422` ของ `fixed` ที่ value = 0:
```json
{
  "message": "สำหรับประเภท fixed ค่าส่วนลดต้องอย่างน้อย 1 บาท",
  "errors": { "value": ["สำหรับประเภท fixed ค่าส่วนลดต้องอย่างน้อย 1 บาท"] }
}
```

#### วิธีคิดส่วนลดแต่ละ type (`DiscountService::computeForRoom()`)

คิดราย `booking_room` ที่ eligible จาก**ค่าห้องล้วน** (`room_amount`) เท่านั้น — addon (อาหารเช้า, เตียงเสริม, early/late) ไม่ถูกลด · ส่วนลดไม่มีทางเกินค่าห้อง

| type | `discount_amount` ต่อห้อง | ตัวอย่าง (ห้อง 1,200 บาท × 2 คืน = 2,400) |
|---|---|---|
| `percent` | `intdiv(room_amount × value, 100)` (ปัดเศษลง) | value 15 → ลด **360** |
| `fixed` | `min(value, room_amount)` — **ต่อห้อง** (บิล 3 ห้อง eligible = ลด 3 ครั้ง) | value 500 → ลด **500** |
| `set_room_price` | `room_amount − min(value × คืน, room_amount)` = ตั้งราคาห้องต่อคืนเป็น `value` (ไม่ขยับราคาขึ้น) | value 800 → ค่าห้องเหลือ 1,600 ลด **800** |

> 🌙 ห้องเขตรายเดือน (admin, ≥ 20 คืน): `percent`/`fixed` คิดจากค่าห้องที่ prorate แล้ว · `set_room_price` ชนะสูตรรายเดือน (net = `value × คืน`) — ดูหัวข้อ Pricing tier v2

#### 🎟️ ค่าส่วนลดแยกตามประเภทห้อง — `room_type_values` (02/12/26)

โค้ด 1 ตัวเลือกได้ **2 แบบ (เลือกได้แบบเดียว)** — ใช้ได้กับ**ทุก type**:

| แบบ | ส่ง field | ผลที่ได้ |
|---|---|---|
| **A. ค่าเดียว** (เดิม) | `value` + `room_type_ids` (optional) | ทุกประเภทห้องที่ใช้โค้ดได้ ได้ค่าเท่ากัน |
| **B. แยกตามประเภทห้อง** | `room_type_values` | แต่ละประเภทห้องได้ค่าของตัวเอง · `value` = `null` · `room_type_ids` = server derive จาก map |

- `value` ในแต่ละแถวมีความหมายตาม `type` ของโค้ด: `percent` = % (1–100) · `fixed` = บาทที่ลดต่อห้อง (≥ 1) · `set_room_price` = ราคาต่อคืน (≥ 0)
- แบบ B ใช้โค้ดได้**เฉพาะประเภทห้องที่อยู่ใน map** — ห้องประเภทอื่นในบิลเดียวกันไม่ได้ส่วนลดและไม่กินโควตา · บิลที่ไม่มีห้องประเภทใน map เลย → `422` เดิม
- สูตรคิดส่วนลดรายห้องเหมือนตารางข้างบนทุกอย่าง แค่ใช้ค่าของประเภทห้องนั้นแทน `value`

**Request — `POST /discounts`:**
```json
{
  "code": "CORP2027",
  "type": "percent",
  "room_type_values": [
    { "room_type_id": "<deluxe-uuid>", "value": 10 },
    { "room_type_id": "<suite-uuid>",  "value": 20 }
  ],
  "stay_from": "2027-01-01",
  "stay_until": "2027-03-31",
  "max_uses": 50
}
```

**Response `201`** (Discount object เต็ม):
```json
{
  "status": "success",
  "message": "สร้างโค้ดส่วนลดเรียบร้อยแล้ว",
  "discount": {
    "code": "CORP2027",
    "type": "percent",
    "value": null,
    "room_type_ids": ["<deluxe-uuid>", "<suite-uuid>"],
    "room_type_values": [
      { "room_type_id": "<deluxe-uuid>", "value": 10 },
      { "room_type_id": "<suite-uuid>",  "value": 20 }
    ],
    "...": "field อื่นเหมือนเดิม"
  }
}
```

**ตัวอย่างผลบนบิล** (ห้องละ 2 คืน · Deluxe 1,200 · Suite 2,000 · Standard 900 ไม่อยู่ใน map):

| type ของโค้ด | Deluxe (2,400) | Suite (4,000) | Standard (1,800) |
|---|---|---|---|
| `percent` 10 / 20 | ลด 240 | ลด 800 | 0 |
| `fixed` 300 / 500 | ลด 300 | ลด 500 | 0 |
| `set_room_price` 800 / 1500 | ลด 800 | ลด 1,000 | 0 |

→ โควตาใช้ **2 slot** (Deluxe + Suite)

**`422` ที่เพิ่มขึ้น:**

| กรณี | key ใน `errors` | ข้อความ |
|---|---|---|
| ไม่ส่งทั้ง `value` และ `room_type_values` (หรือ PUT ล้างทั้งคู่เป็น `null`) | `value` | ต้องระบุ value หรือ room_type_values อย่างใดอย่างหนึ่ง |
| ส่ง `value` พร้อม `room_type_values` | `room_type_values` | ไม่สามารถส่ง value พร้อมกับ room_type_values ได้ |
| ส่ง `room_type_ids` พร้อม `room_type_values` | `room_type_ids` | ไม่สามารถส่ง room_type_ids พร้อมกับ room_type_values ได้ |
| PUT ส่ง `room_type_ids` อย่างเดียวให้โค้ดแบบ B | `room_type_ids` | โค้ดที่กำหนดค่าแยกตามประเภทห้อง ให้แก้ประเภทห้องผ่าน room_type_values |
| PUT ส่ง `type` โดยไม่ส่ง `value`/`room_type_values` | `value` | เปลี่ยนประเภทส่วนลดต้องส่ง value หรือ room_type_values มาพร้อมกันเสมอ |
| `room_type_values: []` | `room_type_values` | ต้องระบุอย่างน้อย 1 ประเภทห้อง |
| ค่ารายแถวผิดช่วง เช่น percent 101 | `room_type_values.{i}.value` | ข้อความเดียวกับ `value` |
| `room_type_id` ซ้ำ / ไม่มีอยู่จริง | `room_type_values.{i}.room_type_id` | validation มาตรฐาน |

**PUT — สลับแบบ:**
- ส่ง `room_type_values` → แทนที่ทั้งชุด (ไม่ merge) + เป็นแบบ B (`value` → `null`, `room_type_ids` derive ใหม่)
- ส่ง `value` → เป็นแบบ A (`room_type_values` → `null`) · `room_type_ids` **คงเดิม** เว้นแต่ส่งมาใหม่
- ไม่ส่งทั้งคู่ → คงแบบเดิม
- ⚠️ แก้ค่าตอนมีบิล draft ถือโค้ดอยู่ → ยอดบิลนั้นเปลี่ยนตามตอน reprice ครั้งถัดไป (เหมือนแก้ `value`)

> 🔍 **Lookup & Search:**
> - `GET /discounts?code=SUMMER50` — กรองรายการตามชื่อโค้ดแบบ exact match (Admin only, case-insensitive)
> - `GET /discounts?search=SUMMER` — ค้นหาโค้ดที่มีคำว่า SUMMER (Admin only, partial match)
> - `GET /discounts/SUMMER50` หรือ `GET /discounts/{uuid}` — ดึงข้อมูลโค้ดรายตัวโดยตรงสำหรับทุก role (คืน object `discount`)

> 🛡️ **Update rules (2026-08-27):**
> - `code` **rename ได้เฉพาะโค้ดที่ยังไม่มี redemption ผูกอยู่** (ไม่มี hold/used) — `bookings.discount_code` เป็น string snapshot การ rename ขณะมี hold จะทำให้ draft ใช้งานไม่ได้ → ตอบ `422`. ถ้าต้องการหยุดใช้โค้ด ใช้ `PATCH /discounts/{id}/toggle` แทน
> - `stay_from` / `stay_until` ต้องส่ง**มาเป็นคู่เสมอ** (`required_with` กันไว้ทั้ง store/update) — half-set window ถูกปฏิเสธ `422`
> - ความซ้ำของ `code` เช็คแบบ **case-insensitive** (`welcome10` ≡ `WELCOME10`) — ส่งซ้ำต่าง case → `422` validation error

> 🎯 **Room-type targeting (`room_type_ids`, 2026-08-27):**
> - `POST /discounts` / `PUT /discounts/{id}` รับ `room_type_ids` เป็น **nullable array ของ room-type UUID** — validate `uuid|exists:room_types,id|distinct` (ห้ามซ้ำใน array เดียว, UUID ต้องมีอยู่จริงในตาราง `room_types` ไม่งั้น `422`)
> - **`null` (ไม่ส่ง field) = ใช้ได้กับทุก room type** · ส่ง array = จำกัดเฉพาะ room type ที่ระบุเท่านั้น
> - Eligibility ตรวจ**รายห้อง** (`booking_room.room_type_id` อยู่ในลิสต์ — `DiscountService::isEligible()`) ควบคู่กับช่วงวันเข้าพัก `stay_from`/`stay_until` — ห้อง tier ตรงเท่านั้นที่ได้ส่วนลดและกินโควตา (1 ห้อง eligible = 1 slot)
> - บิลที่**ไม่มีห้องไหนเข้าเกณฑ์เลย** → apply โดน `422` (`"ไม่มีห้องในการจองนี้ที่ใช้โค้ดได้"`) — บิลหลายห้องที่บางส่วนตรง = ส่วนลดเข้าเฉพาะห้องที่ตรง (all-or-nothing อยู่ที่**โควตา** ไม่ใช่ targeting)

---

### Organization Management Endpoints (Admin only) 🏛️

> 🏛️ **ที่มา (25/09/26, wayfinder/organization-bookings ticket 01/05):** ตาราง `organizations` = master data หน่วยงาน/องค์กรที่ admin ใช้จองแทน (โหมด C — ส่ง `organize` = erp code บน `POST /bookings` ดูหัวข้อ Bookings) · `erp` คือ key กลางสำหรับ map ไปยัง organization-data API ภายนอกในอนาคต (replaceability contract)

🔒 **Admin only** · ไม่มี throttle เพิ่ม (precedent กลุ่ม admin `/discounts`) · controller มี re-check `role:admin` อีกชั้น (defense-in-depth)

| Method | Endpoint | Description |
|---|---|---|
| `GET` | `/organizations` | List all organizations (optional `?is_active=true/false`, `?search=TERM` — ค้น `name` หรือ `erp` แบบ partial match) |
| `GET` | `/organizations/{id}` | Get organization by UUID (`404` ถ้าไม่พบ — route รับ UUID เท่านั้น) |
| `POST` | `/organizations` | Create a new organization (`201 Created`) |
| `PUT` | `/organizations/{id}` | Update organization attributes (partial — `sometimes`) |
| `PATCH` | `/organizations/{id}/toggle` | Toggle `is_active` status |

> ❄️ **Note:** ไม่มี `DELETE /organizations/{id}` ตาม precedent discounts — เลิกใช้องค์กร = `PATCH .../toggle` (ปิดแล้ว booking ใหม่ที่อ้างผ่าน `organize` โดน `422` แต่ booking เก่าไม่กระทบ เพราะอ่าน snapshot `customer_*` + FK `organization_id` ของตัวเอง; `bookings.organization_id` เป็น FK `restrictOnDelete` กันลบทิ้งอีกชั้น)

**Organization object:**
```json
{
  "id": "9d1f3c2e-4b6a-7d8e-9f0a-1b2c3d4e5f6a",
  "erp": "ORG-KU-001",
  "name": "คณะวิศวกรรมศาสตร์ ม.เกษตรศาสตร์",
  "is_active": true,
  "created_at": "2026-09-25T11:00:00.000000Z",
  "updated_at": "2026-09-25T11:00:00.000000Z"
}
```

---

#### POST `/organizations` — Create organization 🏛️

**Request Body:**
```json
{
  "name": "คณะวิศวกรรมศาสตร์ ม.เกษตรศาสตร์",
  "erp": "ORG-KU-001"
}
```

| Field | Rules |
|---|---|
| `name` | **required**, string, max 255 |
| `erp` | nullable, string, max 100, **unique** — เช็คซ้ำแบบ trim ก่อนเทียบ (ส่งซ้ำ → `422`) · เว้นได้สำหรับองค์กรที่ยังไม่มีรหัส ERP |

**Response `201`:** `{ "status": "success", "message": ..., "organization": { ... } }`

---

#### PUT `/organizations/{id}` — Update organization 🏛️

Partial update — ส่งเฉพาะ field ที่ต้องการแก้ (`name` ใช้กฎ `sometimes|required`; `erp` ใช้กฎ `sometimes|nullable`):

> 🛡️ **`erp` update rules:** ส่งค่าเดิมกลับมา หรือส่งค่าว่าง/ช่องว่างล้วน = **no-op อนุญาต** (ไม่ error) · ส่งค่าใหม่ที่ชนองค์กรอื่น → `422` · ค่าที่ validate ผ่านจะถูก trim ก่อนบันทึกเสมอ

**Response `200`:** `{ "status": "success", "message": ..., "organization": { ... } }`

---

#### PATCH `/organizations/{id}/toggle` — Toggle active 🏛️

สลับ `is_active` (true ↔ false) — ไม่ต้องส่ง body:

**Response `200`:**
```json
{
  "status": "success",
  "message": "เปลี่ยนสถานะองค์กรเรียบร้อยแล้ว",
  "organization": {
    "id": "9d1f3c2e-4b6a-7d8e-9f0a-1b2c3d4e5f6a",
    "erp": "ORG-KU-001",
    "name": "คณะวิศวกรรมศาสตร์ ม.เกษตรศาสตร์",
    "is_active": false,
    "created_at": "2026-09-25T11:00:00.000000Z",
    "updated_at": "2026-09-25T11:05:00.000000Z"
  }
}
```

> 🔗 **ผลของ `is_active = false`:** `POST /bookings` โหมด C ที่ส่ง `organize` = erp ขององค์กรนี้ → `422` (ไม่เจอ/inactive) · `PUT /bookings/{id}` attach org ก็โดน `422` เช่นกัน — ดูรายละเอียด flow ในหัวข้อ Bookings (3 โหมด admin) และ 💳 Payment types

**Error responses (ทุก endpoint ในหมวดนี้):** `401` (ยังไม่ล็อกอิน) · `403` (ไม่ใช่ admin) · `404` (ไม่พบองค์กร หรือ `{id}` ไม่ใช่รูปแบบ UUID — route constraint) · `422` (validation: `name` หาย/`erp` ซ้ำ)

---

## Front Desk Operations

> All endpoints in this section are **Admin only**.

### POST `/front-desk/walk-in` — Walk-in booking

🔒 **Admin only**

Creates a booking + immediately checks in. Used when a guest arrives at the hotel without a prior booking.

**Request Body:**
```json
{
  "verified_by": "admin-uuid",
  "nights": 2,
  "room_id": "room-uuid",
  "include_reserved": false,
  "guests": [
    {
      "title": "Mr.",
      "name": "Walk-in Guest",
      "nationality": "Thai"
    }
  ],
  "billing_address": null,
  "billing_comment": null
}
```

**Validation Rules:**

| Field                    | Rule                                |
|--------------------------|-------------------------------------|
| `verified_by`            | required, uuid, exists in users     |
| `nights`                 | required, integer, min 1            |
| `room_id`                | required, uuid, exists in rooms     |
| `guests`                 | nullable, array                     |
| `guests.*.title`         | nullable, string, max 50            |
| `guests.*.name`          | nullable, string, max 255           |
| `guests.*.nationality`   | nullable, string, max 100           |
| `billing_address`        | nullable, string, max 255           |
| `billing_comment`        | nullable, string, max 255           |

> Room must be in `available` or `prep_checkin` status.
> 🏨 **(24/09/26) Period guard + `include_reserved`**: ห้องที่มี **maintenance period** ทับช่วง `[now, now+nights)` → reject เสมอ (`400` — กฎเหล็ก ส่ง flag ก็ไม่ผ่าน) · ห้องที่มี **reserved period** ทับช่วง → ผ่านได้เมื่อ admin ส่ง `include_reserved=true` (body field — ดูสัญญาเต็มหัวข้อ "Flag `include_reserved`" หมวด Rooms) ไม่งั้น reject `400`: `"Room number X is a reserved (สำรอง) room for those dates — admin ต้องส่ง include_reserved เพื่อใช้ห้องสำรอง"`

**Response `201`:**
```json
{
  "status": "success",
  "message": "Walk-in booking and Check-in completed!",
  "booking_id": "booking-uuid",
  "room_number": "101"
}
```

**Response `400`:**
```json
{
  "status": "error",
  "message": "Room number 101 is not ready for walk-in. Current status: dirty"
}
```

```json
// 🗓️ ห้องติด maintenance period ทับช่วง — reject เสมอ (ส่ง include_reserved ก็ไม่ผ่าน)
{
  "status": "error",
  "message": "Room number 101 is under a maintenance period for those dates and cannot be used for walk-in."
}
```

```json
// 🏨 ห้องติด reserved period ทับช่วง แต่ไม่ได้ส่ง include_reserved
{
  "status": "error",
  "message": "Room number 101 is a reserved (สำรอง) room for those dates — admin ต้องส่ง include_reserved เพื่อใช้ห้องสำรอง"
}
```

---

### POST `/front-desk/{bookingId}/rooms/{bookingRoomId}/check-in` — Check-in (per-room)

🔒 **Admin + Staff**

> ⚠️ **(2026-11-06) Breaking change** — แทนที่ `POST /front-desk/{bookingId}/check-in` (booking-level) ทั้งหมด เช็คอิน "**รายห้อง**" (booking_room) — บิล multi-room แขกมาถึงไม่พร้อมกันเช็คอินย่อยได้ เรียกซ้ำทีละห้องจนครบ

Assigns the room (if not yet assigned) and transitions the booking_room to `checked_in`.

**Request Body:**
```json
{
  "room_id": "room-uuid"
}
```

> - `room_id` is **optional** — ไม่ส่ง = ใช้ห้องที่ผูกไว้แล้ว (`booking_rooms.room_id`), ส่งมา = มอบหมาย/เปลี่ยนห้องตอนเช็คอิน
> - ห้องต้องตรง `room_type_id` กับที่จองไว้ + ไม่มี booking อื่น (holdingSlot) ทับช่วงพัก + ไม่ติด **maintenance period** ทับช่วงพัก
> - ✂️ **พักต่อเนื่อง (2026-12-04):** ห้อง `occupied` จาก BR ช่วงก่อนหน้าของบิลเดียวกัน (`check_out == check_in` ของ BR นี้ — เช่น BR-1 ของ split-upgrade) → เช็คอินได้ ระบบข้ามการเปลี่ยนสถานะห้อง

**Guards (state machine):**

| เงื่อนไข | ผลลัพธ์ |
|---|---|
| BR ยังเป็น `draft` | promote เป็น `confirmed` แล้ว `checked_in` ต่อให้ (two-step) |
| BR `checked_in` อยู่แล้ว | `422` — เช็คอินซ้ำไม่ได้ |
| BR `checked_out` / `no_show` | `422` |
| Booking `draft` | `400` — ต้องบันทึกการชำระเงินก่อน (draft → paid) |
| Booking `pending` / `verify_error` | `422` — ต้องเป็น paid หรือ confirmed |
| Booking `paid` | ผ่าน — **ห้องแรกที่เช็คอิน promote บิล → `confirmed`** |
| Booking `complete` | `422` — บิลปิดแล้ว |
| `bookingRoomId` ไม่ใช่ลูกของบิลนี้ | `404` |

**Response `200`:**
```json
{
  "status": "success",
  "message": "Check-in completed successfully! 🎉",
  "booking_id": "booking-uuid",
  "booking_status": "confirmed",
  "booking_room_id": "booking-room-uuid",
  "room_updates": [
    {
      "room_number": "101",
      "new_status": "occupied"
    }
  ]
}
```

---

### POST `/front-desk/{bookingId}/rooms/{bookingRoomId}/check-out` — Check-out (per-room)

🔒 **Admin + Staff**

> ⚠️ **(2026-11-06) Breaking change** — แทนที่ `POST /front-desk/{bookingId}/check-out` (booking-level) ทั้งหมด เช็คเอาท์ "**รายห้อง**" — บิล multi-room แขกออกไม่พร้อมกันได้
>
> 💰 **มติ "ตั้งแต่ห้องแรก" (2026-11-06):** เช็คเอาท์ห้องไหนก็ตาม **ต้องชำระครบทั้งบิลก่อน** (`paid ≥ total_amount + charges_total`) — กติกาการเงินเดิมเป๊ะ ไม่มีการแบ่งยอดรายห้อง
>
> 💳 **ยกเว้นบิล `payment_type=deferred` (ค้างชำระ):** checkout ได้แม้ยอดค้าง (ทั้งค่าห้องและ additional charges) — ห้องเข้า `checkout_makeup` ตามปกติ โดย `is_paid` คง `false` จนกว่าจะชำระครบ เก็บยอดค้างต่อภายหลังผ่าน `POST /front-desk/{bookingId}/payment` (บิล `complete` จ่ายครบแล้วระบบจะ set `is_paid=true` ให้เอง ไม่มีการ transition สถานะ)

ห้องเข้า `checkout_makeup` + auto-create housekeeping task (✂️ **ยกเว้นพักต่อเนื่อง** — มี BR ช่วงถัดไปของบิลเดียวกันในห้องเดียวกัน เช่น BR-2 ของ split-upgrade: ห้องคง `occupied` ไม่สร้าง task · `stay_continues: true`) · เมื่อทุกห้องในบิลจบ (`checked_out` หรือ `no_show` หมด) ระบบปิดบิล `complete` ให้อัตโนมัติ

**Request Body:**
```json
{
  "verified_by": "admin-uuid",
  "notes": "Guest requested late checkout cleanup"
}
```

**Guards (state machine):**

| เงื่อนไข | ผลลัพธ์ |
|---|---|
| BR ต้องเป็น `checked_in` | อื่น ๆ → `422` |
| ยอดค้าง (non-deferred) | `400` — `ยังมีรายการค้างชำระอยู่ X บาท...` |
| `bookingRoomId` ไม่ใช่ลูกของบิลนี้ | `404` |

**Response `200`:**
```json
{
  "status": "success",
  "message": "Check-out completed successfully. สร้างงานให้ทีมแม่บ้านเรียบร้อย",
  "booking_id": "booking-uuid",
  "booking_status": "complete",
  "booking_room_id": "booking-room-uuid",
  "room_updates": [
    {
      "room_number": "101",
      "room_status": "checkout_makeup",
      "housekeeping_task_id": "task-uuid",
      "stay_continues": false
    }
  ]
}
```

**Response `400` (unpaid balance):**
```json
{
  "status": "error",
  "message": "ยังมีรายการค้างชำระอยู่ 1200 บาท กรุณารับชำระเงินก่อน"
}
```

---

### GET `/front-desk/available-rooms` — Free room numbers for manual move (ห้องว่างตลอดช่วง ทุกประเภท)

🔎 **(2026-12-17)** — คืน **เลขห้องจริงทุกห้องที่ว่างตลอดทั้งช่วง** `[check_in, check_out)` **ไม่กรองประเภทห้อง** — ใช้เลือกห้องปลายทางก่อนยิง `change-room` (admin ตัดสินใจย้ายเอง) · read-only ไม่ lock ไม่ถือ slot

🔒 **Admin + Staff only** (`role:admin,staff` + re-check ใน controller — สิทธิ์เดียวกับ `change-room`)

**Query params:**

| Param | Type | Required | หมายเหตุ |
|---|---|---|---|
| `check_in` | date `YYYY-MM-DD` | ✅ | **ย้อนอดีตได้** — การย้ายกลางพัก (BR `checked_in`) ให้ส่งวันที่ของ BR ตรง ๆ เพราะ guard ของ `change-room` ตรวจทั้งช่วงพักรวมคืนที่ผ่านไปแล้ว |
| `check_out` | date `YYYY-MM-DD` | ✅ | ต้องหลัง `check_in` · ช่วงไม่เกิน **366 คืน** (`422`) |

**นิยาม "ว่าง" = ชุดเดียวกับ guard ของ `change-room` (ห้องที่อยู่ในรายการ = ผ่าน overlap + maintenance check ของ change-room สำหรับช่วงเดียวกัน):**
- ไม่มี `booking_room` ที่ยึด slot (`holdingSlot()`) ผูกห้องนี้ทับคืนใดคืนหนึ่งในช่วง (half-open — BR ที่ `check_out` = `check_in` ของช่วง หรือ `check_in` = `check_out` ของช่วง ไม่ทับ)
- ไม่ติด **maintenance period** ทับช่วง
- **reserved period ไม่บล็อก** (ธรรมเนียม check-in/change-room ของ admin/staff) — ห้องยังโผล่แต่ `is_reserved: true` + แนบ `reserved_periods`
- BR ที่ยังไม่มีเลขห้อง (`room_id = null`) **ไม่ตัดห้องใด**
- BR ของการย้ายเองก็ยึดห้องปัจจุบันอยู่ → ห้องเดิมของ BR จะไม่อยู่ในรายการ (change-room ห้ามย้ายเข้าห้องเดิมอยู่แล้ว)

**ไม่ได้ตรวจ (frontend/admin ต้องพิจารณาเอง):**
- **สถานะบอร์ด** — คืน `status` ให้ดู: การย้ายกลางพัก (BR `checked_in`) `change-room` รับเฉพาะห้อง `available|prep_checkin|dirty` · ย้ายก่อนเช็คอินไม่ตรวจสถานะบอร์ด
- **จำนวนแขก** — เทียบ `max_guests` เอง (`change-room` ตอบ `422` ถ้าแขกเกิน)
- **capacity ระดับประเภทห้อง** — endpoint นี้ไม่รู้ประเภทต้นทางของ BR จึงไม่ตรวจ · 🛡️ **(17/12/26) `change-room` ข้ามประเภทตรวจเองแล้ว** — ห้องในรายการที่เป็นคนละประเภทกับ BR อาจได้ `422` ถ้าประเภทปลายทางถูกรายการที่ยังรอจัดห้องจองเต็มในคืนใดคืนหนึ่ง (ดูเงื่อนไขใน change-room ด้านล่าง)

**Response `200`:**
```json
{
  "status": "success",
  "message": "ดึงรายการห้องที่ว่างตลอดช่วงวันที่เรียบร้อยแล้ว",
  "check_in": "2026-12-20",
  "check_out": "2026-12-23",
  "nights": 3,
  "total_rooms": 2,
  "rooms": [
    {
      "id": "room-uuid",
      "room_number": "502",
      "floor": 5,
      "bed_type": "twin",
      "room_type_id": "room-type-uuid",
      "room_type_name_en": "Standard",
      "room_type_name_th": "สแตนดาร์ด",
      "max_guests": 2,
      "status": "dirty",
      "is_reserved": false,
      "reserved_periods": []
    },
    {
      "id": "room-uuid-2",
      "room_number": "801",
      "floor": 8,
      "bed_type": "king_size",
      "room_type_id": "room-type-uuid-2",
      "room_type_name_en": "Deluxe",
      "room_type_name_th": "ดีลักซ์",
      "max_guests": 2,
      "status": "available",
      "is_reserved": true,
      "reserved_periods": [
        { "id": "period-uuid", "start_date": "2026-12-21", "end_date": null }
      ]
    }
  ]
}
```
> `rooms` เรียงตาม `room_number` · `status` = สถานะบอร์ด **วันนี้** ไม่ใช่ความว่างของช่วง · `reserved_periods[].end_date` = exclusive (`null` = เปิดปลาย)

| Code | เมื่อ |
|---|---|
| `401` | ไม่ได้ login |
| `403` | ไม่ใช่ admin/staff |
| `422` | ไม่ส่ง `check_in`/`check_out` · `check_out` ไม่หลัง `check_in` · ช่วงเกิน 366 คืน |

---

### POST `/front-desk/{bookingId}/rooms/{bookingRoomId}/change-room` — In-stay room move (ย้ายห้องหลัง check-in)

🚪 **(2026-11-04 · 🔄 **ขยาย gate + downgrade + manual price ตาม tier-endpoints-v2 2026-11-11**)** — ย้ายแขกไปห้องจริง (room_id) ใหม่ พร้อมเปลี่ยนประเภทห้องได้ในคราวเดียว — ได้ทั้ง **กลางทางหลังเช็คอิน** และ **ก่อนเช็คอิน** (BR มีเลขห้องแล้วหลัง T-2 auto-assign)

🔒 **Admin + Staff only** (`role:admin,staff` + re-check ใน controller)

**เงื่อนไข (ทุกข้อผ่านก่อน — ผิดข้อใดข้อหนึ่ง = `422`):**
- BR ต้องเป็น `checked_in` หรือ `confirmed` หรือ `draft` **ที่มี `room_id` แล้ว** (🔄 v2 ข้อ 7: รับ BR `draft` หลัง T-2 จัดห้อง — โครงสร้างจริง: BR ก่อนเช็คอิน = `draft` เสมอ)
- Booking container: BR `checked_in` → ต้อง `confirmed` · BR `confirmed`/`draft` → `paid|confirmed`
- ห้องใหม่ ≠ ห้องปัจจุบัน · **เฉพาะ BR `checked_in`:** ห้องใหม่สถานะ `available|prep_checkin|dirty` · 🗓️ **(2026-11-26) BR `confirmed`/`draft` (ก่อนเช็คอิน) ไม่ตรวจสถานะบอร์ดของห้องใหม่** — ย้ายล่วงหน้าเข้าห้องที่วันนี้ `occupied`/`checkout_makeup` ได้ ถ้าช่วงพักไม่ทับ (กันซ้อนด้วย overlap + maintenance ข้อถัดไป · ความพร้อมห้องตรวจอีกทีตอนเช็คอิน)
- ห้องใหม่ไม่ติด **maintenance period** ทับช่วงพัก (reserved ผ่าน — ธรรมเนียมเดียวกับ check-in) · ไม่มี BR อื่น `holdingSlot()` ทับช่วงเข้าพักของ BR นี้
- จำนวนแขกเดิม ≤ `max_guests` ของ type ใหม่
- 🛡️ **(2026-12-17) ย้ายข้ามประเภท — ประเภทปลายทางต้องเหลือที่ว่างทุกคืน** (แก้ bug overbooking: เดิมตรวจแค่ห้องกายภาพ ย้ายเข้าห้องที่ว่างจริงได้แม้ประเภทนั้นถูกรายการที่ยังไม่มีเลขห้องจองเต็ม → `assign-rooms` จัดห้องไม่ลงภายหลัง) · ตรวจ**รายคืน**ในช่วง `[max(check_in, วันนี้), check_out)` ว่า `จำนวน BR ประเภทปลายทางที่ยึด slot คืนนั้น (ไม่นับ BR นี้) + 1 ≤ ห้องประเภทปลายทางที่ไม่ติด period คืนนั้น` · ห้องปลายทางนับเข้า pool เสมอแม้ติด reserved period (ใช้ห้องสำรองไม่แย่งห้องขาย) · BR ที่ถูกจัดลงห้องนอก pool (เช่นห้องสำรอง) ไม่นับ · คืนที่ผ่านไปแล้วของการย้ายกลางพักไม่ตรวจ · **ย้ายในประเภทเดิมไม่ตรวจ** · ไม่ผ่าน = `422` ระบุวันที่ + จำนวนการจอง/ห้อง
- 🔄 **เลิก upgrade-only (v2)** · 🎚️ **default คงราคาเดิม (2026-11-16):** type ใหม่แพง/ถูกกว่าได้ — **ไม่ส่ง `apply_new_rate` หรือส่ง `false` = คงราคาห้องเดิมทั้งขาขึ้น/ลง** (`surcharge_amount = 0`, รวมห้องอื่นในบิลด้วย) · ส่ง `apply_new_rate: true` = คำนวณตาม effective rate ของ type ใหม่ · ส่ง `price_per_night` = ใช้ราคาที่กรอกเสมอ

**ผลลัพธ์ (ใน transaction เดียว):** BR คงสถานะเดิม (สถานะไม่เปลี่ยน) แต่ชี้ `room_id`/`room_type_id` ใหม่
- **BR `checked_in`** 🏨 — housekeeping ceremony ครบ: ห้องเก่า → `dirty` + สร้างงานแม่บ้าน `checkout` (duplicate-guard) · ห้องใหม่ → `occupied` (dirty ผ่าน)
- **BR `confirmed`/`draft`** — **re-point ล้วน**: ไม่แตะสถานะห้องกายภาพเก่า/ใหม่ ไม่สร้าง task ใด ๆ (slot คุมด้วย `holdingSlot()` อยู่แล้ว)
- 💰 **ราคา & เงิน:** default คง `room_amount` เดิมทุกห้อง (`surcharge_amount = 0`) · เมื่อเปิด `apply_new_rate: true` (reprice จากเรทวันนี้) หรือส่ง `price_per_night` → **downgrade อนุญาต ไม่คืนเงิน (🔄 v2):** `outstanding = max(0, total + charges − paid)` + `is_paid` recompute ผ่าน `syncIsPaid()` (ลดยอดแล้ว paid ครอบ → true คืนได้) · upgrade → ส่วนต่างเข้า `outstanding_amount` เก็บต่อผ่าน front-desk / ดักที่ check-out · audit: room transitions เฉพาะ checked_in + **note row ของ BR** (from=to, note "ย้ายห้อง X → Y" — ก่อนเช็คอิน prefix "ย้ายห้องก่อนเช็คอิน (pre-checkin move)" + direction (`upgrade`/`downgrade`/`keep-price`) + ราคา)

**Request Body:**
```json
{
  "room_id": "new-room-uuid",
  "apply_new_rate": false,
  "price_per_night": 1500,
  "notes": "Guest asked for higher floor (optional)"
}
```
> `apply_new_rate` (nullable boolean, **default `false`**): ไม่ส่งหรือ `false` = คงราคาห้องเดิมทั้งขาขึ้นและขาลง (`surcharge_amount = 0`) · ส่ง `true` = คำนวณตาม effective rate ของ type ใหม่ · `price_per_night` (nullable int baht, admin+staff) — ถ้าระบุจะใช้ราคาที่กรอกเป็นหลักเสมอ (ชนะ `apply_new_rate`)

**Response `200` (upgrade example):**
```json
{
  "status": "success",
  "message": "ย้ายห้องเรียบร้อยแล้ว (201 → 305) อัปเกรดประเภทห้องเป็น Deluxe — ส่วนต่างเข้ายอดค้างชำระ เก็บต่อผ่าน front-desk ได้",
  "booking_id": "booking-uuid",
  "booking_room_id": "br-uuid",
  "old_room_number": "201",
  "new_room_number": "305",
  "room_type_changed": true,
  "old_room_type": "Standard Double",
  "new_room_type": "Deluxe",
  "previous_total_amount": 3000,
  "total_amount": 5000,
  "surcharge_amount": 2000,
  "paid_amount": 3000,
  "outstanding_amount": 2000,
  "housekeeping_task_id": "task-uuid"
}
```

| Code | เมื่อ |
|---|---|
| `403` | ไม่ใช่ admin/staff |
| `404` | ไม่พบ booking / BR ไม่ได้อยู่ใต้ booking นี้ / ไม่พบห้อง |
| `422` | ผิดเงื่อนไขใด ๆ ด้านบน (BR ไม่มีห้อง/สถานะไม่ผ่าน gate, ห้องไม่พร้อม, overlap, maintenance, guests เกิน, ประเภทปลายทางเต็มในคืนใดคืนหนึ่ง) |

---

### POST `/front-desk/{bookingId}/rooms/{bookingRoomId}/split-upgrade` — Mid-stay split (แบ่งครึ่งช่วงพัก — **pure same-tier**)

✂️ **(2026-11-11 · 🔄 **v2 refactor ตาม tier-endpoints-v2 — วันเดียวกับ ship**)** — แบ่ง `booking_room` หนึ่งห้องออกเป็น **สองช่วง**: **BR-1** ถูกตัด `check_out` สั้นลงถึง `split_date` + **BR-2** ใหม่ช่วงครึ่งหลัง — **tier เดิมเท่านั้น (same-tier)** และ **total ทั้งบิลคงเดิมเป๊ะ (surcharge = 0)** · การเปลี่ยน tier ย้ายไปที่ `PUT /bookings/{id}/rooms/{brId}` โหมด change-tier (BR ไม่มีเลขห้อง) หรือ `change-room` (BR มีเลขห้อง) แล้ว

> ✂️ **(2026-12-04) v3 — BR-2 ใช้ห้องเดิมได้ (breaking):** BR-1 มีเลขห้อง + **ไม่ส่ง `room_id`** → BR-2 ได้**ห้องเดียวกับ BR-1** (เดิม v2 = auto-allocate ห้องอื่น) · pin `room_id` = ห้อง BR-1 ก็ผ่าน (เดิม `422`) · ต้องการให้ครึ่งหลังย้ายห้อง → pin ห้องอื่นเอง · **เปลี่ยน tier ครึ่งหลัง** = split (ห้องเดิม) → `change-room` บน BR-2 — ไม่ต้องมีห้อง tier เดิมว่างเพิ่มอีก · check-in/out ห้องเดิมใช้กฎ **"พักต่อเนื่อง"** (ดูท้ายหัวข้อ)

🔒 **Admin + Staff only** (`role:admin,staff` + re-check ใน controller) · ไม่มี throttle

**เงื่อนไข (ทุกข้อผ่านก่อน — ผิดข้อใดข้อหนึ่ง = `422`):**
- Booking container ต้องเป็น `confirmed` **หรือ `draft`** · BR ภายใต้บิล `confirmed` = `checked_in|confirmed` · ภายใต้บิล `draft` = `draft` (`paid`/`pending`/`verify_error`/`complete` → 422)
- **ส่ง `room_type_id` หรือ `price_per_night` → `422` ทันที** (ตรวจก่อน validate อื่น — field เดิมถูกตัดจาก contract v2) — ข้อความชี้ไปใช้ PUT โหมด 2 / change-room
- บิลมีส่วนลด (`discount_code` หรือ redemption held/used) → **422** (v1 ยังไม่รองรับ)
- `split_date`: ต้องอยู่ใน `(check_in, check_out)` เคร่งครัด (ครึ่งละ ≥ 1 คืน) **และห้ามย้อนหลัง** (ต้อง ≥ วันนี้ตาม tz Asia/Bangkok)

**เรื่องราคา (v2 — สัญญาสัดส่วนล้วน ไม่มี manual/computed):**
- **BR-1:** `room_amount ใหม่ = intdiv(room_amount₀ × n₁, n₀)` — คงเรทสัญญาเดิม
- **BR-2:** `room_amount = room_amount₀ − intdiv(room_amount₀ × n₁, n₀)` (remainder ไป BR-2)
- ไหลผ่าน `DiscountService::reprice()` ด้วย **override map ครบทุก BR ของบิล** — BR อื่น freeze → **total คงเดิมเป๊ะ** · **guard invariant:** ถ้า total หลัง split เพี้ยนจากเดิม (bug ข้างใน) → rollback ทั้ง transaction · `surcharge_amount` = 0 เสมอ

**ผลลัพธ์ (ใน transaction เดียว):** BR-1 ถูกตัด `check_out` = `split_date` (สถานะคงเดิม — ไม่ auto เช็คเอาท์) · BR-2 สร้างใหม่ (guests/bed_preference คัดลอก; สถานะ `draft` แล้ว promote `confirmed` ผ่าน `transitionStatus` ภายใต้บิล confirmed / คง `draft` ภายใต้บิล draft) · **จัดห้อง BR-2 (v3):** BR-1 มีห้อง + ไม่ pin (หรือ pin ห้องเดิม) → **BR-2 ใช้ห้องเดียวกับ BR-1** (ข้ามตรวจสถานะบอร์ด — `occupied` มาจากแขกคนเดิม · ยังตรวจ maintenance period ทับครึ่งหลัง) · pin ห้องอื่น → ตรวจ type ตรง **ก่อน** แล้ว status/maintenance/overlap · BR-1 ไม่มีห้อง → pin ปกติ / ไม่ pin → `room_id = null` · ไม่มีการเรียก `RoomAllocator` แล้ว · addon ถูกแยก 2 row (early คง BR-1, late ย้าย BR-2, breakfast คัดลอก, extra_beds แบ่งคืน — validate `max_extra_beds` tier เดิม) · **สถานะห้องกายภาพไม่ถูกแตะ** — front desk เช็คเอาท์ BR-1 / เช็คอิน BR-2 เองวันจริง (ห้อง BR-2 ถูกยึด slot ผ่าน `holdingSlot()` ทันที) · audit: machine row `draft→confirmed` ของ BR-2 + note rows ของ BR-1/BR-2 (เล่าการแบ่งช่วง + เลขห้องเก่า→ใหม่ถ้ามี)

> 🧾 **BR-2 อยู่ในบิลเดิม ไม่ใช่บิลใหม่:** BR-2 ถูกสร้างด้วย `booking_id` เดียวกับ BR-1 — เลขยืนยัน (`confirmation`), เจ้าของบิล, ยอดชำระ และสถานะ container ใช้ร่วมกันทั้งหมด · `GET /bookings/{id}` จะเห็นสองแถวใน `booking_rooms` ที่ช่วงวันต่อกันพอดี (`BR-1.check_out == BR-2.check_in`)
>
> 🔗 **ไม่มี field เชื่อม BR-2 → BR-1:** ตาราง `booking_rooms` ไม่มีคอลัมน์ parent/split-from — ความสัมพันธ์มีบันทึกไว้เฉพาะใน audit note ของ BR-2 (`"split: spawned from {br1_id} ..."`) ซึ่งอ่านได้ผ่าน `GET /bookings/{id}/status-logs` (admin เท่านั้น) · frontend ที่ต้องการจับคู่สองแถวทันทีหลัง split ให้เก็บ `split_summary.br1_id` / `br2_id` จาก response ไว้เอง

**Request Body:**
```json
{
  "split_date": "2026-11-15",
  "room_id": "room-uuid (optional — ไม่ส่ง = ห้องเดียวกับ BR-1 · pin ห้องอื่นต้อง type เดียวกับ BR-1)",
  "notes": "Guest wants to split the stay (optional)"
}
```

| Field | Rule |
|---|---|
| `split_date` | required, date — ใน `(check_in, check_out)` + ≥ วันนี้ |
| `room_id` | nullable, uuid, exists — pin ห้อง BR-2 (type ต้องตรง tier เดิม) · ไม่ส่ง / ส่งห้อง BR-1 = BR-2 ใช้ห้องเดิม (v3) |
| `notes` | nullable, string, max:255 — ต่อท้าย audit note ของ BR-2 |
| ~~`room_type_id` / `price_per_night`~~ | ❌ **ถูกตัด** — ส่งมา → `422` |

**Response `200` (ตัวอย่าง: Standard 4 คืน 4,000 · split วันที่ 3):**
```json
{
  "status": "success",
  "message": "แบ่งช่วงพักเรียบร้อยแล้ว ยอดรวมคงเดิมไม่มีส่วนต่างราคา",
  "split_summary": {
    "br1_id": "br-uuid-1",
    "br2_id": "br-uuid-2",
    "br1_new": {
      "check_out": "2026-11-15",
      "room_amount": 2000
    },
    "br2": {
      "check_in": "2026-11-15",
      "check_out": "2026-11-17",
      "room_id": "room-uuid",
      "nights": 2
    }
  },
  "previous_total_amount": 4000,
  "total_amount": 4000,
  "surcharge_amount": 0,
  "paid_amount": 4000,
  "outstanding_amount": 0,
  "payment_type": "full",
  "deposit_amount": 0
}
```

**Response `422` (ตัวอย่าง: ส่ง field ที่ตัดแล้ว):**
```json
{
  "status": "error",
  "message": "การแบ่งช่วงพักเป็นแบบประเภทห้องเดิม (same-tier) เท่านั้น ไม่รองรับ room_type_id หรือ price_per_night แล้ว — หากต้องการเปลี่ยนประเภทห้อง กรุณาใช้ PUT โหมด 2 หรือ change-room แทน"
}
```

| Code | เมื่อ |
|---|---|
| `403` | ไม่ใช่ admin/staff |
| `404` | ไม่พบ booking / BR ไม่ได้อยู่ใต้ booking นี้ / ไม่พบ room |
| `422` | ส่ง `room_type_id`/`price_per_night` · container/BR สถานะผิด · บิลมีส่วนลด · split_date อดีต/นอกช่วง · pin ผิด type · ห้องที่ pin ไม่พร้อม/overlap · ห้อง BR-2 (รวมห้องเดิม) ติด maintenance ทับครึ่งหลัง |

> 💳 **บิล deferred:** split ผ่านปกติ (ยอดไม่เปลี่ยน) · **บิล draft:** BR-2 ได้สถานะ `draft` และ BR-1 ยังแก้ผ่าน `PUT /bookings/{id}/rooms/{brId}` ได้หลัง split · **⚠️ หมายเหตุ reprice:** reprice ครั้งถัดไปที่แตะบิล (addon/change-room/tier-change) คิด BR-1/BR-2 ใหม่จาก global_rates วันนี้ — ราคาสัญญาสัดส่วนตอน split ไม่รอด (รายละเอียดหัวข้อ tier-change family ใน `cline.md`)

**🔁 พักต่อเนื่อง — check-in/out ห้องเดิม (v3, 2026-12-04):** เมื่อ BR สองแถว **บิลเดียวกัน + `room_id` เดียวกัน + `BR-1.check_out == BR-2.check_in`**
- `check-out` BR-1 → ห้อง**คง `occupied`** ไม่เข้า `checkout_makeup` และ**ไม่สร้างงานแม่บ้าน** · response `room_updates[0].stay_continues = true`, `housekeeping_task_id = null`
- `check-in` BR-2 → ห้อง `occupied` อยู่แล้ว ระบบข้ามการเปลี่ยนสถานะห้อง (ลำดับสลับ — เช็คอิน BR-2 ก่อนเช็คเอาท์ BR-1 — ก็ผ่าน)
- เช็คเอาท์ช่วงสุดท้าย → พิธีปกติ (`checkout_makeup` + งานแม่บ้าน + ปิดบิล `complete`)
- ถ้า `change-room` BR-2 ไปห้องอื่นก่อนวัน split → ไม่เข้าเงื่อนไข เช็คเอาท์ BR-1 เป็นพิธีปกติ
- ⚠️ BR-2 ถูก mark no-show หลังเช็คเอาท์ BR-1 แล้ว → ห้องค้าง `occupied` (ไม่มีแขก) ต้องปรับสถานะบอร์ดด้วย `PUT /rooms/{id}/status` เอง

**ตัวอย่าง flow เปลี่ยน tier ครึ่งหลัง:** `split-upgrade` (ไม่ส่ง `room_id` → BR-2 ห้องเดิม) → `change-room` บน BR-2 (`room_id` = ห้อง tier ใหม่ — BR ก่อนเช็คอินเป็น re-point ล้วน ไม่แตะห้องกายภาพ) → ชำระส่วนต่าง → วัน split เช็คเอาท์ BR-1 / เช็คอิน BR-2 ตามปกติ

---

### PUT `/front-desk/{bookingId}/rooms/{bookingRoomId}/dates` — Shift dates (ย้ายชุดวันเข้าพัก — **shift-only**)

📅 **(2026-11-16)** — ย้าย `check_in` + `check_out` ของ `booking_room` ไปชุดวันใหม่ **โดยจำนวนคืนต้องเท่าเดิมเป๊ะ** (มติ owner) — ปิดช่องว่างเดิม: บิล `paid|confirmed` ที่ผ่าน draft ไปแล้วไม่มีทางขยับวันเข้าพัก (`PUT /bookings/{id}/rooms/{brId}` โหมด post-payment ปิด BR ที่มีเลขห้อง, `change-room` เปลี่ยนเลขห้องไม่ขยับวันที่, `split-upgrade` แบ่งช่วง) · เหมาะกับกรณีแขกเลื่อนวันมาถึง/ขยับกลุ่มวันพักทั้งชุด

🔒 **Admin + Staff only** (`role:admin,staff` + re-check ใน controller) · ไม่มี throttle

**เงื่อนไข (ทุกข้อผ่านก่อน — ผิดข้อใดข้อหนึ่ง = `422`):**
- Booking container ต้องเป็น `paid` **หรือ `confirmed`** · BR ต้องเป็น `confirmed` (pre-checkin) — **`room_id` มีหรือไม่มีก็ได้** (BR `draft` → ใช้ `PUT /bookings/{id}/rooms/{brId}` เดิม · BR `checked_in` → ยังไม่รองรับ)
- **Shift-only:** จำนวนคืนชุดใหม่ (`check_out − check_in`) **ต้องเท่าชุดเดิม** — ไม่เท่า = `422` ชี้ไปใช้ `PUT /bookings/{id}/rooms/{brId}` (BR ไม่มีเลขห้องเท่านั้น)
- ส่ง `room_id` / `room_type_id` / `price_per_night` → **`422` ทันที** (single-intent — เปลี่ยนห้องใช้ `change-room`, เปลี่ยน tier/ราคาใช้ PUT โหมด 2)
- `check_in` ใหม่ต้อง **ไม่ย้อนหลัง** (≥ วันนี้ tz Asia/Bangkok) · ชุดใหม่ซ้ำชุดเดิม = `422` (ไม่มีอะไรให้ย้าย)
- เพดานคืนคงเขตเดิม: **staff** ≥ 20 คืน → `422` (เขตรายเดือนเป็นของ admin) · **ทุก role รวม admin** > 90 คืน → `422`

**เรื่องห้อง (เฉพาะ BR ที่มีเลขห้อง — strict same-room, ไม่ auto-allocate ตามมติ owner):**
- ห้องเดิมต้อง**ว่างช่วงวันใหม่** — overlap ผ่าน `holdingSlot()` ตัดตัวเองออก (half-open: วันเช็คเอาท์ไม่นับครอบห้อง) · ไม่ว่าง = `422` ชี้ให้ใช้ `change-room` คู่กัน
- ห้องอยู่ในช่วง **maintenance period** ทับวันใหม่ → `422` · **reserved period ไม่บล็อก** (ตามธรรมเนียม change-room/split-upgrade ฝั่ง admin+staff)
- BR **ไม่มีห้อง → ข้ามตรวจห้องกายภาพ** (ไปจัดตอน `PUT /bookings/{id}/assign-rooms` ตามปกติ)

**🛡️ ห้องว่างระดับประเภท (2026-12-17 — bugfix overbooking · ทั้ง BR มีและไม่มีเลขห้อง):** เดิมไม่ตรวจเลย → เลื่อนวันเข้าคืนที่ประเภทห้องถูกรายการรอจัดห้องจองเต็มได้ แล้วไปพังตอน `assign-rooms` · ตอนนี้ตรวจ**รายคืนเฉพาะคืนที่เพิ่งได้มา** (ชุดใหม่ − ชุดเดิม — คืนที่ซ้อนชุดเดิม BR ถือ slot อยู่แล้ว ไม่ตรวจซ้ำ) ว่า `จำนวน BR ประเภทเดียวกันที่ยึด slot คืนนั้น (ไม่นับ BR นี้) + 1 ≤ ห้องของประเภทที่ไม่ติด period คืนนั้น` · BR มีห้อง → ห้องตัวเองนับเข้า pool เสมอแม้ติด reserved · BR ที่อยู่ห้องนอก pool (ห้องสำรอง) ไม่นับ · ไม่ผ่าน = `422` ระบุวันที่ + จำนวนการจอง/ห้อง (กติกาเดียวกับ `change-room` ข้ามประเภท)

**ผลลัพธ์ (ใน transaction เดียว):** BR อัปเดต `check_in`/`check_out` ใหม่ (สถานะคงเดิม — **ไม่ transition สถานะใด**) · addon `extra_beds_by_night` **เลื่อน key ตาม delta วัน คง qty เดิม** (breakfast toggle/code คงเดิม — ยอดคิดใหม่ × คืน × หัว ตอน reprice กับ early/late hours คงมูลค่า) · reprice ทั้งบิลจากเรทวันนี้ผ่าน `DiscountService::reprice()` (⚠️ caveat ตระกูล — ราคาบิลอื่นบนใบเดียวกันอาจไหลตามเรทปัจจุบัน) + `syncIsPaid()` (ส่วนต่างไหลเข้า `outstanding_amount` — เก็บต่อผ่าน front-desk payment) · audit: `StatusChangeLog` note row ของ BR (from=to=สถานะเดิม, เล่าวันเดิม→ใหม่ + delta + ราคาเดิม→ใหม่)

**Request Body:**
```json
{
  "check_in": "2026-11-20",
  "check_out": "2026-11-24",
  "notes": "Guest postponed arrival (optional)"
}
```

| Field | Rule |
|---|---|
| `check_in` | required, date — ≥ วันนี้ (Asia/Bangkok) |
| `check_out` | required, date — หลัง `check_in` และคืนรวมต้องเท่าชุดเดิม |
| `notes` | nullable, string, max:255 — ต่อท้าย audit note |
| ~~`room_id` / `room_type_id` / `price_per_night`~~ | ❌ **ถูกตัด** — ส่งมา → `422` |

**Response `200` (ตัวอย่าง: Standard 4 คืน 4,000 ย้ายจาก 16–20 → 20–24 พ.ย.):**
```json
{
  "status": "success",
  "message": "ย้ายชุดวันเข้าพักเรียบร้อยแล้ว (2026-11-16–2026-11-20 → 2026-11-20–2026-11-24) คงห้อง 401 เดิม",
  "booking_id": "booking-uuid",
  "booking_room_id": "br-uuid",
  "room_number": "401",
  "old_check_in": "2026-11-16",
  "old_check_out": "2026-11-20",
  "check_in": "2026-11-20",
  "check_out": "2026-11-24",
  "nights": 4,
  "previous_total_amount": 4000,
  "total_amount": 4000,
  "surcharge_amount": 0,
  "paid_amount": 4000,
  "outstanding_amount": 0
}
```
> `room_number` เป็น `null` เมื่อ BR ยังไม่มีเลขห้อง (ข้ามตรวจห้อง — ไปจัดตอน assign-rooms)

**Response `422` (ตัวอย่าง: จำนวนคืนไม่เท่าเดิม):**
```json
{
  "status": "error",
  "message": "ย้ายชุดวันเข้าพักต้องคงจำนวนคืนเดิมไว้ (เดิม 4 คืน · ชุดใหม่ 5 คืน) — หากต้องการเปลี่ยนจำนวนคืน กรุณาใช้ PUT /bookings/{id}/rooms/{brId} แทน"
}
```

| Code | เมื่อ |
|---|---|
| `403` | ไม่ใช่ admin/staff |
| `404` | ไม่พบ booking / BR ไม่ได้อยู่ใต้ booking นี้ / ไม่พบ room |
| `422` | ส่ง field ที่ตัดแล้ว · container/BR สถานะผิด · จำนวนคืนไม่เท่าเดิม · ชุดใหม่ซ้ำเดิม · check_in ย้อนหลัง / check_out ≤ check_in · เพดานคืน (staff ≥20 · ทุก role >90) · ห้องเดิม overlap/maintenance ช่วงใหม่ |

> 💳 **บิล paid/confirmed ผ่านหมด** — ส่วนต่างราคาหลัง reprice ไหลเข้า `outstanding_amount` (ไม่มีการคืนเงินในระบบ) · **⚠️ หมายเหตุ reprice:** คิดทั้งบิลจาก global_rates วันนี้เช่นเดียวกับ change-room/PUT โหมด 2 — ตรวจ envelope `surcharge_amount` ทุกครั้ง (รายละเอียดหัวข้อ tier-change family ใน `cline.md`)

---

### POST `/front-desk/{bookingId}/mark-no-show` — Mark guest as no-show

🔒 **Admin only**

Marks one or more rooms as `no_show` (BookingRoom-level). Supports **partial no-show** — omit `booking_room_ids` to mark *all* rooms, or specify individual rooms to mark only those. The booking container auto-syncs to `complete` when every room has reached a terminal state (`checked_out` or `no_show`).

**Request Body:**
```json
{
  "verified_by": "admin-uuid",
  "booking_room_ids": ["br-uuid-1"]
}
```

**Validation Rules:**

| Field                  | Rule                                |
|------------------------|-------------------------------------|
| `verified_by`          | required, uuid, exists in users     |
| `booking_room_ids`     | nullable, array                     |
| `booking_room_ids.*`   | required, uuid, exists in booking_rooms |

> 🛡️ **Guards:**
> - Booking must **not** already be `complete`
> - Every targeted room must be in `draft` or `confirmed` status (checked_in/checked_out/no_show rooms are rejected — ⏱️ 2026-10-27: ยอมรับ draft เพราะ verify ไม่ได้ย้ายสถานะห้อง โดยระบบจะ promote `draft → confirmed → no_show` ให้ตาม state machine)
> - If the booking container is still `paid`, it is transitioned to `confirmed` first so a paid-but-absent booking can still be closed

**Response `200` (partial — some rooms still active):**
```json
{
  "status": "success",
  "message": "Mark No-Show สำเร็จแล้ว",
  "booking_id": "booking-uuid",
  "booking_status": "confirmed"
}
```

**Response `200` (all rooms terminal — container auto-completes):**
```json
{
  "status": "success",
  "message": "Mark No-Show สำเร็จแล้ว",
  "booking_id": "booking-uuid",
  "booking_status": "complete"
}
```

**Response `422`:**
```json
{
  "status": "error",
  "message": "ไม่สามารถ mark No-Show ได้ เนื่องจากห้องมีสถานะ 'checked_in' (ต้องเป็น 'confirmed' เท่านั้น) กรุณาตรวจสอบอีกครั้ง"
}
```

---

### POST `/front-desk/{bookingId}/payment` — Record payment

🔒 **Admin + Staff** (`role:admin,staff` — REQ-031 24hr front desk · controller re-check อีกชั้น)

Records a completed payment (เงินสดหน้าเคาน์เตอร์ / เก็บยอดค้างของมัดจำ·ค้างชำระ). Auto-marks booking `is_paid=true` เมื่อยอดรวม (SUM ทุก row) ≥ `total_amount + charges_total` (💸 15/10/26 — charges ค่าปรับ/ค่ายืม/addon บวกยอดจริง) และ transitions `draft → paid` ถ้า booking ยัง draft.

💳 **(25/09/26)**: `amount` **min 1** (เดิม 0 — 0 ไม่ใช่เหตุการณ์เงิน) · **overpay ยอมรับ** (เขียน row ตามจริง — `outstanding_amount` clamp 0, ไม่มี reject) · **เรียกซ้ำได้** (1 ครั้ง = 1 ledger row — มัดจำ/ค้างชำระเก็บหลายงวดได้) · เก็บยอดค้างหลัง `confirmed` → **สถานะคง `confirmed`** ไม่มี transition ใหม่ · ⚠️ draft ที่มี payments row ไม่ถูก `CleanupExpiredDrafts` ลบ และลบด้วย `DELETE /bookings/{id}` ไม่ได้ (422 — กัน ledger หาย)

**Request Body:**
```json
{
  "amount": 2400,
  "reference_number": "CASH-2026-001",
  "received_by": "admin-uuid"
}
```

**Validation Rules (StorePaymentRequest):**

| Field              | Rule                                                |
|--------------------|-----------------------------------------------------|
| `booking_id`       | required, uuid, exists in bookings                  |
| `amount`           | required, integer, **min 1** 💳                     |
| `reference_number` | nullable, string                                    |
| `received_by`      | nullable, uuid, exists in users                     |

**Response `201`:**
```json
{
  "status": "success",
  "message": "Payment recorded successfully!",
  "payment": {
    "id": "payment-uuid",
    "booking_id": "booking-uuid",
    "amount": 2400,
    "status": "completed",
    "reference_number": "CASH-2026-001",
    "received_by": "admin-uuid"
  },
  "booking_is_paid": true,
  "booking_status": "confirmed",
  "payment_type": "deposit",
  "deposit_amount": 1200,
  "paid_amount": 2400,
  "outstanding_amount": 0
}
```

---

## 💳 Payment types (เต็มจำนวน / มัดจำ / ค้างชำระ) — 25/09/26

> wayfinder map `booking-payment-types` (tickets 01–05) — booking มีประเภทการชำระ 3 แบบบน column `bookings.payment_type`

### สัญญา (contract) รวม

| ประเภท | ค่า | สรุป |
|---|---|---|
| เต็มจำนวน | `full` (**default**) | flow เดิมทุกอย่าง — สลิปเต็ม → verify → `is_paid=true` |
| มัดจำ | `deposit` | จ่ายงวดแรก = ยอดมัดจำ (`deposit_amount` ตายตัว, null = **50%** ของ `total_amount` — config `booking.deposit_percent`) → verify → confirmed + `is_paid=false` → เก็บส่วนเหลือที่เคาน์เตอร์ (`recordPayment`) จน `is_paid=true` |
| ค้างชำระ | `deferred` | ไม่รับสลิป — admin อนุมัติ `draft → confirmed` (ผ่าน `PUT /bookings/{id}/status`) → เก็บเงินปลายทางผ่าน `recordPayment` จนครบ |

**กติกาสิทธิ์:** ตั้ง/แก้ `payment_type` / `deposit_amount` ได้ **admin/system เท่านั้น** — ช่องทาง 2 ทาง: `POST /bookings` (ครั้งเดียวตอนสร้าง) และ `PUT /bookings/{id}` (draft only) · non-admin ส่ง field เงินมา = **403**

**Response envelope (4 field — ทุก response ของ booking ทุก role):**

```json
{
  "payment_type": "deposit",
  "deposit_amount": 750,          // effective — type=deposit: column ?? ceil(total × 50%); type อื่น = null
  "paid_amount": 750,             // SUM(payments.amount) เฉพาะ completed — ledger เดียว
  "outstanding_amount": 750       // max(0, total_amount + charges_total − paid_amount) — clamp 0 รองรับ overpay
}
```

- **ชั้น A** — `booking_confirmations.amount` (บาท, **nullable** — 08/10/26, ≥ 1 ถ้าส่ง): ยอดที่ user แจ้งต่อครั้งส่งสลิป · ไม่แจ้ง = null → verify บิล **`full`** ถือเป็น "จ่ายครบ" (**เขียน ledger ยอดคงค้าง + `is_paid` ตามสูตร — 22/10/26**) · บิล **`deposit`** ยังไม่เขียน ledger + ไม่แตะ `is_paid` (ไม่เดายอดงวด)
- **ชั้น B** — ภาพรวมจ่ายแล้ว/ค้าง **derive จาก ledger ล้วน ไม่มี column** — `payments` = ledger เดียวของ "เงินที่เข้าจริง" · **เขียนได้ 3 จุดเท่านั้น (อัปเดต 01/12/26):** ① `PUT /booking-confirmations/{id}/verify` (สลิปผ่าน) ② `POST /front-desk/{id}/payment` (เงินสด/เคาน์เตอร์) ③ `POST /bookings/{id}/confirm` แบบ **instant-verify** — admin ส่งสลิปบิล `deferred` (06/11/26) หรือ admin/staff ส่งสลิปบนบิล `paid`/`confirmed` (16/11/26) และแจ้ง `amount` · ~~`POST /payments` (mock QR)~~ **ถูกลบแล้ว (11/11/26)** — เรียกจะได้ `404`
- **`is_paid`** = `SUM(payments) ≥ total_amount + charges_total` — "จ่ายครบ" เท่านั้น (💸 15/10/26 — `charges_total` (Σ `additional_charges`) append มากับ booking ทุก response เสมอ · deposit งวดแรกผ่าน ≠ is_paid) · ตั้งจริงตอน verify / recordPayment / confirm แบบ instant-verify · สร้าง/แก้/ลบ charge → recompute อัตโนมัติ (`Booking::syncIsPaid()`)
- **`expected_amount`** (ยอดต้องชำระ ณ ตอนนี้ — ใช้ใน confirm/verify/pending list) = `paid_amount === 0 && payment_type === 'deposit' ? deposit_amount : outstanding_amount`
- **Check-in ไม่มี hard guard เรื่องเงิน** — เข้าพักได้แม้ยอดค้าง (การตามเก็บเป็นกระบวนการ ไม่ใช่ระบบบล็อก) · **Check-out มี guard ชำระครบ** (`paid ≥ total_amount + charges_total` ไม่ครบ → 400) — **ยกเว้นบิล `deferred`** (2026-11-06 — checkout ทั้งที่ยอดค้างได้ ดูหัว check-out endpoint)
- **deadline / cleanup:** ทุก type ใช้ `payment_deadline` 15 นาทีเหมือนกัน — แต่ draft `deferred` **ยกเว้น `CleanupExpiredDrafts`** และ **ยึด slot ต่อ** จน admin อนุมัติหรือลบ (จุดประสงค์ของ deferred = การันตีห้องให้องค์กรก่อนชำระ)

### 💵 กติกาปัดเศษขึ้นหลักสิบ (REQ-015/016) — 25/09/26

> wayfinder `booking-payment-types` ticket 07/09 — "ยอดเงินลูกค้าไม่มีทศนิยม มีเศษให้ปัดขึ้นหลักสิบ" (`ceil($amount / 10) * 10`) — **กติกาเดียวทั้งระบบ ไม่แยก stay_type**

- **ปัดที่ไหน:** `booking_rooms.amount` ใน `DiscountService::reprice()` (chokepoint เดียวของเงิน booking) — ลำดับ `(เรท×คืน) − ส่วนลด + addon → ปัดขึ้นสิบท้ายสุดครั้งเดียว` · `room_amount`/`discount_amount` เก็บค่าดิบ · `total_amount = Σ amount ที่ปัดแล้ว` (invariant `Σ booking_rooms.amount == total_amount` คงอยู่)
- **มัดจำ default** (`deposit_amount` effective จาก config `booking.deposit_percent`) **ปัดสิบต่อ** — เป็นยอดที่ลูกต้องจ่าย · ส่วน `deposit_amount` ที่ admin ตั้งเอง **ไม่ force ปัด** (admin รับผิดชอบตัวเลขเอง)
- **ชั้น A `booking_confirmations.amount` (ยอดแจ้งต่อครั้งส่งสลิป) ไม่บังคับปัด** — soft check ให้ admin ตัดสินตอน verify เหมือนเดิม
- **ส่วนลด `percent` ใช้ `intdiv` ตัดทิ้งเหมือนเดิม** — การปัดท้ายครอบเศษที่เหลือทั้งหมด
- **จองครึ่งคืนไม่มีในโดเมน** — ทุกจุดคำนวณคืน (`reprice()` + `BookingController` 4 จุด: create/confirm rooms/update rooms/record-walk-in) `startOfDay()` ทั้ง check_in/check_out ก่อน `diffInDays()` เสมอ (กัน Carbon 3 คืน float เมื่อ input เป็น datetime เช่น `2026-10-01 14:00`)
- **Regression:** เรทหลักร้อยตัวงั้น (เช่น 1,500) ยอดเดิมไม่เปลี่ยน — ปัดสิบโดนเฉพาะเมื่อเกิดเศษ

### 💳 Change-tier / Surcharge — แก้ห้องหลังชำระเงิน (ticket 10 — 🔄 tier-endpoints-v2 2026-11-11) — 25/09/26

> กรณี booking `paid|confirmed` (มัดจำ/ค้างชำระ verify ผ่าน หรือจ่ายเต็มแล้ว) ต้องการ**เปลี่ยน room type หรือแก้รายละเอียดห้อง** ให้แขก — ราคารวมเปลี่ยน → ส่วนต่างไหลเข้า `outstanding_amount` เก็บต่อผ่าน `recordPayment` (กลไกเดิม — **ไม่มี endpoint เงินใหม่**)

- **ช่องทาง:** `PUT /bookings/{bookingId}/rooms/{bookingRoomId}` เดิม (3 โหมด — draft = แก้ปกติ, `paid|confirmed` + BR `confirmed` = **change-tier**, `checked_in` = addon-only กลางพัก) — โหมด change-tier: **admin หรือ staff** (🔄 v2 — เดิม admin-only) · โหมด checked_in: **admin หรือ staff เท่านั้น** (user เจ้าของ = `403`)
- **Guard (🔄 v2):** BR `confirmed` ที่ **`room_id = null` เท่านั้น** — BR ที่มีเลขห้อง → `422` ชี้ไป `change-room` (**breaking**: capability "ปลดห้องเพื่อ upgrade" เดิมถูกย้ายไป change-room) · ส่ง param `room_id` → `422` · `checked_out/no_show` = `422` เสมอ · `room_type_id` **ขึ้น/ลงได้** (เลิก upgrade-only) · guests/extra_beds cap ตาม tier ใหม่ · availability re-check + `holdingSlot()` เหมือนโหมด draft (โหมด checked_in ข้าม availability)
- **เงิน (🔄 v2 มติ downgrade-no-refund · 🎚️ 2026-11-16 default keep-price):** **default คงราคาเดิม (`apply_new_rate=false`) ทั้งขาขึ้นและขาลง** · เมื่อเปิด `apply_new_rate=true` หรือระบุ `price_per_night` (admin+staff): **downgrade อนุญาต — ไม่คืนเงิน** — `outstanding = max(0, total + charges − paid)` · `is_paid` recompute ผ่าน `Booking::syncIsPaid()` (paid ครอบยอดใหม่ → true คืนได้) · `surcharge_amount` ติดลบได้ · ⚠️ เมื่อเปิด `apply_new_rate=true` จะ reprice จากเรทวันนี้ทั้งบิล (ยกเว้น BR ที่ระบุ `price_per_night`) · การเปลี่ยนจำนวนคืนหรือแก้ addon ยังคิดส่วนต่างปกติ
- **deposit_amount ไม่ย้อน** — คงยอดเดิม (เป็นข้อมูลงวดที่ตั้งไปแล้ว)
- **Response เพิ่ม 6 field เสมอ:** `previous_total_amount` · `surcharge_amount` (ติดลบได้) · envelope `payment_type/deposit_amount/paid_amount/outstanding_amount`

### PUT `/bookings/{id}` — Update booking payment + customer identity fields (Admin) 🆕

🔒 **Admin only (role:admin) · Throttle `5,1`** · guard state **แยกตาม field-group**:
- 💳 **payment group** — booking ต้อง **draft** เท่านั้น — หลังส่งสลิป/verify แล้ว frozen (422)
- 🏛️ **customer identity group** (25/09/26, organization-bookings ticket 07) — ได้ตั้งแต่ draft จนถึง **checked_in** (จนก่อน `complete`/`no_show` — รองรับ front desk ที่รู้ภายหลังว่าเป็นขององค์กรไหน)

**Request Body:**

| Field | Rule | หมายเหตุ |
|---|---|---|
| `payment_type` | nullable in: `full,deposit,deferred` | ไม่ส่ง = ไม่แตะค่าเดิม |
| `deposit_amount` | nullable integer ≥ 1 | ส่ง `null` ชัด ๆ = revert ไป effective 50% · 422 ถ้า type ปัจจุบัน/ใหม่ ≠ deposit |
| `discount_code` | nullable string max 50 | reuse กลไก `DiscountService` — reconcile `total_amount` ให้ครบ · ค่าว่าง = ลบโค้ด |
| `payment_deadline` | nullable date after:now | ต่อ/ลดเวลาชำระ · ไม่ส่ง = คงเดิม |
| `user` 🏛️ | nullable uuid exists:users | **attach จองแทน** — link target user · 🛡️ ส่ง `null`/`""` **ไม่มีผล** (no-op คง identity เดิม — 18/11/26) · ถอดใช้ `detach_identity: true` |
| `organize` 🏛️ | nullable string max 100 | **attach org** — erp code → lookup เป็น FK `organization_id` (ไม่เจอ/inactive → 422) · mutually exclusive กับ `user` (422) · 🛡️ ส่ง `null`/`""` **ไม่มีผล** (no-op) · ถอดใช้ `detach_identity: true` |
| `detach_identity` 🛡️ | boolean (18/11/26) | ถอด identity กลับเฮดเปล่า (เคลียร์ user/organization/snapshot ครบ) · ส่งคู่กับ `user`/`organize`/`customer_*` ค่าใหม่ → 422 |
| `customer_name` 🏛️ | nullable string max 255 | **บังคับ** เมื่อส่ง `organize` · snapshot ผู้ติดต่อ/ผู้เข้าพัก |
| `customer_phone` 🏛️ | nullable string max 50 | snapshot ติดต่อล้วน (ไม่ผูก flow) |
| `customer_email` 🏛️ | nullable string email max 255 | snapshot ติดต่อล้วน (ไม่ผูก flow) |

> `total_amount` **ไม่รับ**จาก input — reprice โดยระบบเสมอ
>
> 🏛️ **กติกา attach/switch/detach (ticket 07 · 🛡️ supersedes 18/11/26 identity-detach-guard):** ส่ง `user` หรือ `organize` ใหม่ = **แทนที่ identity เดิมทั้งชุด** (เคลียร์ org/user/snapshot เดิม แล้วเขียนด้วย field ที่ส่งมา — ไม่ส่ง phone/email = null) · **ถอด identity ต้องส่ง `detach_identity: true` ชัด ๆ** — `user`/`organize` เป็น `null`/`""` โดยไม่มี flag = **no-op คง identity เดิม** (กัน FE generic form ที่แถม key ครบจนล้าง identity) · ส่ง `detach_identity` คู่กับ `user`/`organize`/`customer_*` ค่าใหม่ → 422 · ส่ง `customer_*` โดยไม่ส่ง `user`/`organize`/flag = แก้ snapshot ผู้ติดต่อเฉพาะ field ที่ส่ง · **reprice เฉพาะตอน draft** — attach/ถอด `user` บน draft → `DiscountService::reprice()` (ku_member ได้ `daily_ku` อัตโนมัติผ่าน chokepoint `$booking->user`) · attach หลัง draft ขึ้นไป = เขียน identity เท่านั้น **ราคาคงเดิม** · ไม่ re-run draft-dedup ตอน attach (ผู้ตัดสินคือ admin)

> 💳 **(22/10/26):** `booking` ใน response แนบ `confirmations` (array ประวัติส่งสลิป + `slip_image` signed URL) — รูปแบบเต็มดูหัวข้อ `GET /bookings/{id}`

**Response 200**: `{ "status": "success", "booking": { ... }, "total_amount": ..., "payment_type": ..., "deposit_amount": ..., "paid_amount": ..., "outstanding_amount": ..., "payment_deadline": ..., "owner": { type, id, name, erp, customer_* } | null }` · 🔄 **(18/11/26, owner-envelope)** identity หลัง attach/switch/detach อ่านผ่าน `owner` object (ดูตาราง shape ในหัวข้อ `POST /bookings`) — flat `user_id`/`organization_id`/`customer_*` ถูกตัดออกจาก envelope แล้ว (breaking)

**Errors**: `403` non-admin · `404` booking ไม่พบ · `422` payment fields บน non-draft / identity fields บน `complete`/`no_show` / `user`+`organize` พร้อมกัน / `organize` ไม่มี `customer_name` / erp ไม่เจอหรือ inactive / deposit_amount กับ type ที่ไม่ใช่ deposit

---

## Payments & Webhooks

> ⚠️ **DEMO / Not Production-Ready:** Payment & Webhook endpoints below are functional demos. Schema/enum values (`status`) may change when the real payment gateway is integrated.
> 🌟 **Refactor (19/08/26)**: `payment_method` ถูกลบออกจากทุก flow แล้ว — การชำระเงินเหลือ "ส่งสลิป → รอแอดมินตรวจ" ผ่าน `POST /bookings/{id}/confirm`

### ~~POST `/payments`~~ — ❌ ถูกลบแล้ว (11/11/26)

> 🗑️ **REMOVED (2026-11-11, api-route-hygiene zero-risk package)** — route mock payment gateway นี้ถูกถอดออกแล้ว เรียกจะได้ `404` · เงินเข้าระบบได้ผ่าน `POST /bookings/{id}/confirm` (ส่งสลิป) → `PUT /booking-confirmations/{id}/verify` หรือ `POST /front-desk/{bookingId}/payment` (เคาน์เตอร์) เท่านั้น

---

### POST `/payment/webhook` — Payment gateway callback

> ❄️ **FROZEN (24/07/26)** — Deprecated. Returns `410 GONE`.
> ใช้ `POST /bookings/{id}/confirm` (user submit slip) + `PUT /booking-confirmations/{id}/verify` (admin verify) แทน
> ผ่าน `booking_confirmations` table (1:N history + state machine pending→verified|rejected)

🔒 **Public** (called by payment gateway, signature verification TBD)

**Request Body:**
```json
{
  "payment_id": "payment-uuid",
  "status": "success",
  "reference_number": "BANK-REF-001"
}
```

**Response `200` (success):**
```json
{
  "status": "success",
  "message": "Payment processed successfully. Booking is now paid — waiting for admin to confirm."
}
```

**Response `422` (expired):**
```json
{
  "status": "error",
  "message": "หมดเวลาชำระเงินแล้ว ไม่สามารถดำเนินการได้"
}
```

> On `status: "success"`, the system:
> 1. Updates payment → `completed`
> 2. Sets booking `is_paid = true`
> 3. Transitions booking `draft → paid` (system role)
> 4. ~~Generates a receipt~~ ❄️ FROZEN — receipts table deprecated (24/07/26)

---

## Global Rates

> 🌟 **(22/07/26 renamed from "Addon Rates" / `/addon-rates`)** — ตารางเดียว (`global_rates`) เก็บทั้ง **room rate** (`rate_type` = `daily` / `daily_ku` / `group` / `month` — ผูก `room_type_id`) และ **addon rate** (`rate_type` = `addon` — ใช้ `code` เป็น key). ทุก row มี `rate_type` + `room_type_id` (null สำหรับ addon) เสมอ.

### GET `/global-rates` — List all rates (room + addon)

🔒 **Public**

**Query params (optional):** `?rate_type=daily|daily_ku|group|month|addon` · `?room_type_id={uuid}` — filter ได้ทั้งคู่

> 🌟 **(26/08/26, 27/08/26)** Seeded addon defaults (integer baht, 11/09/26): `breakfast_100` 100 (100 THB), `breakfast_200` 200 (200 THB — 🍳 19/11/26 breakfast เป็น toggle เลือก 1 code · เพิ่ม code ขึ้นต้น `breakfast` ใช้ได้ทันที), `early_checkin` 100 (100 THB **ต่อชั่วโมง**), `late_checkout` 100 (100 THB **ต่อชั่วโมง**), `extra_bed` 500 (500 THB) — early/late คิดราคาตามสูตรรายชั่วโมง (int 0–7). Room rates ต่อ room type seed ผ่าน `RoomSeeder` (ดู `rates` object ใน [Rooms & Room Types](#rooms--room-types))

**Response `200`:**
```json
{
  "status": "success",
  "message": "ดึงรายการ Global Rates เรียบร้อยแล้ว",
  "rates": [
    {
      "id": "rate-uuid",
      "rate_type": "addon",
      "room_type_id": null,
      "code": "breakfast",
      "name_en": "Breakfast",
      "name_th": "อาหารเช้า",
      "default_price": 20000,
      "is_active": true
    },
    {
      "id": "rate-uuid",
      "rate_type": "daily",
      "room_type_id": "room-type-uuid",
      "code": null,
      "name_en": "Superior Daily General",
      "name_th": "ห้องซูพีเรียร์ (ราคารายวัน)",
      "default_price": 100000,
      "is_active": true
    },
    {
      "id": "rate-uuid",
      "rate_type": "group",
      "room_type_id": "room-type-uuid",
      "code": "min_5_rooms",
      "name_en": "Superior Group (5+ Rooms)",
      "name_th": "ห้องซูพีเรียร์ (ราคาหมู่คณะ 5 ห้องขึ้นไป)",
      "default_price": 75000,
      "is_active": true
    }
  ]
}
```

---

### GET `/global-rates/{id}` — Get rate by ID

🔒 **Public**

**Response `200`:**
```json
{
  "status": "success",
  "message": "ดึงข้อมูล Global Rate เรียบร้อยแล้ว",
  "rate": { ...rate object... }
}
```

---

### PUT `/global-rates/{id}` — Update rate (Admin)

🔒 **Admin only**

**Request Body (all optional):**
```json
{
  "rate_type": "addon",
  "room_type_id": null,
  "code": "breakfast",
  "name_en": "Breakfast Buffet",
  "name_th": "บุฟเฟ่ต์อาหารเช้า",
  "default_price": 18000,
  "is_active": true
}
```

> ⚠️ **Consistency rule (บังคับที่ server):** `rate_type` กับ `code`/`room_type_id` ต้องสอดคล้องกัน —
> `addon` → ต้องมี `code`, server force `room_type_id = null` · `group` → ต้องมี `room_type_id` + `code` (`min_5_rooms` / `min_10_rooms`) · `daily` / `daily_ku` / `month` → ต้องมี `room_type_id`, server force `code` = ชื่อ rate_type (22/10/26 — เลิกใช้ `null`, backfill ด้วย migration 2026_10_22_131500)

**Response `200`:**
```json
{
  "status": "success",
  "message": "อัปเดต Global Rate เรียบร้อยแล้ว",
  "rate": { ...updated rate... }
}
```

---

### PATCH `/global-rates/{id}/toggle` — Toggle rate active state (Admin)

🔒 **Admin only**

**Response `200`:**
```json
{
  "status": "success",
  "message": "ปิดใช้งาน Global Rate เรียบร้อยแล้ว",
  "rate": { ...rate with is_active toggled... }
}
```

---

## Dashboard / Housekeeping

> 🧹 **(อัปเดต 01/12/26 — แก้ doc drift)** หมวดนี้เดิมอธิบาย `GET /dashboard/cleaning-tasks` + `PUT /dashboard/cleaning-tasks/{roomId}` ซึ่ง**ไม่มีในระบบแล้ว** (ถูกแทนด้วยชุด `/dashboard/tasks*` ตั้งแต่ Phase A refactor 15/07/26) — เรียก URL เดิมจะได้ `404`
>
> - งานแม่บ้านอ้างอิงด้วย **`task_id` เสมอ** (ไม่ใช่ `room_id`) · `{id}` บังคับรูปแบบ UUID
> - **ไม่มี WebSocket** — dashboard ใช้ polling (มติ owner 2026-09-23 — ถาวร)
> - งานที่ระบบสร้างอัตโนมัติ: `checkout` / `checkout_then_in` ตอน check-out รายห้อง และตอน change-room ห้องเก่า · `daily` ตอนเช็คอิน/ย้ายเข้าห้อง `dirty` · `pre_checkin` + `daily` จาก daily room maintenance — นอกนั้น admin สร้างเองผ่าน `POST /dashboard/tasks`

| Endpoint | Method | สิทธิ์ | หน้าที่ |
|---|---|---|---|
| `/dashboard/tasks` | `GET` | `admin`, `housekeeping_head` 🪪 | รายการงานทั้งหมด (+ filter) |
| `/dashboard/tasks` | `POST` | `admin` | สร้างงานเอง (manual) |
| `/dashboard/tasks/{id}/assign` | `PUT` | `admin` | มอบหมายงานให้แม่บ้าน (→ `accepted` · re-assign งานโดนตีกลับได้) |
| `/dashboard/tasks/unassigned` | `GET` | `admin`, `housekeeping` | งานที่ยังไม่มีคนรับ |
| `/dashboard/tasks/{id}/accept` | `POST` | `admin`, `housekeeping` | แม่บ้านรับงานเอง (→ `accepted` · 🪪 งาน `rejected` รับกลับเองได้) |
| `/dashboard/tasks/{id}/status` | `PATCH` | `admin`, `housekeeping` | เริ่มงาน/ส่งตรวจ + tick checklist — 🪪 รับเฉพาะ `in_progress` \| `pending_verification` (`done` ถูกถอด — ปิด bypass) |
| `/dashboard/tasks/{id}/verify` 🪪 | `POST` | `admin`, `staff`, `housekeeping_head` | ตรวจรับงาน: `pending_verification → done` + hook ห้อง → `available` |
| `/dashboard/tasks/{id}/reject` 🪪 | `POST` | `admin`, `staff`, `housekeeping_head` | ตีกลับงาน: `pending_verification → rejected` — body `verification_note` (required) |
| `/dashboard/tasks/{id}/photos` | `POST` | `admin`, `housekeeping` | อัปโหลดรูป — ดูหัวข้อ "🧹 Housekeeping Task Photos API (REQ-048)" |
| `/dashboard/tasks/{id}/photos` | `GET` | `admin`, `housekeeping`, `housekeeping_head` 🪪 | ดูรูป (head ดูหลักฐานเพื่อตรวจ) — ดูหัวข้อเดียวกัน |

**State machine (`HousekeepingTask::transitionStatus()` — 🪪 verification 02/12/26):** `unassigned → accepted → in_progress → pending_verification → done` — `done` = terminal (ล็อก แก้ต่อไม่ได้) และ**เข้าได้เฉพาะจาก `pending_verification`** (ตรวจรับผ่าน verify endpoint เท่านั้น) · `pending_verification → rejected` (ตีกลับ + `verification_note`) · `rejected → accepted` / `rejected → in_progress` (แม่บ้านรับงานกลับเอง — ไม่ต้องรอใคร) · ข้ามได้: `unassigned → in_progress` และ `accepted → pending_verification` · transition ผิดลำดับ → `422` (`Invalid task status transition from 'x' to 'y'.`) · ทุก transition เขียน audit log (`status_change_logs`, `entity_type = housekeeping_task`)

**🪪 Verification flow (2026-12-02, housekeeping-head-verify):**
1. แม่บ้านกดเสร็จ → `PATCH .../status` `status=pending_verification` — `completed_at` จับที่จุดนี้ · **ห้องยังไม่กลับ `available`**
2. หัวหน้าแม่บ้าน / admin / staff ตรวจ:
   - ผ่าน → `POST .../verify` — set `verified_by`/`verified_at` + งาน `done` + hook ห้อง (`checkout_makeup|dirty|prep_checkin → available` — ห้อง `occupied` ไม่แตะ)
   - ไม่ผ่าน → `POST .../reject` (`verification_note` บังคับ ≤ 1000 ตัวอักษร) — งาน `rejected` ห้องคงสถานะเดิม
3. งาน `rejected` → แม่บ้านรับกลับเอง (accept/PATCH) → แก้ → ส่งตรวจซ้ำ (ผลตรวจเก่าเคลียร์อัตโนมัติ)
- งาน `pending_verification`/`rejected` ยังนับเป็นงาน active (`HousekeepingTask::ACTIVE_STATUSES`) — กันสร้าง task ทับในห้องเดียวกันทุกจุด duplicate-guard
- ⚠️ **Breaking (frontend ku-home):** `PATCH status=done` ใช้ไม่ได้อีกต่อไป (422) — ยิง `POST .../verify` แทน

**Task object (shape เดียวกันทุก endpoint):**
```json
{
  "task_id": "task-uuid",
  "room_id": "room-uuid",
  "room_number": "101",
  "room_type": "Deluxe",
  "task_type": "checkout",
  "task_status": "accepted",
  "assigned_to": "user-uuid",
  "assignee_name": "Maid A",
  "notes": null,
  "scheduled_for": "2026-12-01",
  "requested_at": "2026-12-01 10:30",
  "accepted_at": "2026-12-01 10:45",
  "completed_at": null,
  "verified_by": null,
  "verified_at": null,
  "verification_note": null
}
```
> `task_type` = `pre_checkin` | `checkout` | `checkout_then_in` | `daily` | `monthly` | `group` · `task_status` = `unassigned` | `accepted` | `in_progress` | `pending_verification` | `rejected` | `done` · `room_type` = `name_en` ของประเภทห้อง (`"N/A"` ถ้าไม่มี) · `scheduled_for`/`accepted_at`/`completed_at` เป็น `null` ได้ · 🪪 `verified_by`/`verified_at` เต็มเมื่อตรวจรับผ่าน · `verification_note` = เหตุผลตอนโดนตีกลับ (เคลียร์ทุกครั้งที่ส่งตรวจใหม่)

---

### GET `/dashboard/tasks` — List all tasks

🔒 **Admin + housekeeping_head** 🪪

**Query Params (optional):** `status` (เช่น `unassigned`, `done`) · `type` (= `task_type`) — เรียงเก่า → ใหม่ (`created_at asc`)

**Response `200`:**
```json
{
  "status": "success",
  "message": "Housekeeping tasks fetched successfully",
  "total_tasks": 3,
  "tasks": [ { "task_id": "task-uuid", "...": "Task object" } ]
}
```

---

### POST `/dashboard/tasks` — Create task (manual)

🔒 **Admin only**

**Request Body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `room_id` | uuid | ✅ | ต้องมีอยู่ใน `rooms` |
| `task_type` | string | ❌ | `pre_checkin` \| `checkout` \| `checkout_then_in` \| `daily` \| `monthly` \| `group` (default `daily`) |
| `notes` | string | ❌ | |
| `scheduled_for` | date | ❌ | `YYYY-MM-DD` |

**Response `201`:** `{ "status": "success", "message": "...", "task": { Task object, "task_status": "unassigned" } }`

**Errors:** `422` ห้องนี้มีงานที่ยังไม่ปิด (`unassigned`/`accepted`/`in_progress`) อยู่แล้ว — ต้องปิดงานเดิมก่อน · `422` validation

---

### PUT `/dashboard/tasks/{id}/assign` — Assign task to housekeeper

🔒 **Admin only**

**Request Body:** `{ "assigned_to": "user-uuid" }` (required, ต้องมีอยู่ใน `users`)

ตั้ง `assigned_to` + `accepted_at` แล้วพางาน `unassigned → accepted` ตรง ๆ (แม่บ้านไม่ต้องกด accept ซ้ำ)

**Response `200`:** `{ "status": "success", "message": "...", "task": { Task object } }`

**Errors:** `404` ไม่พบงาน · `422` งานไม่ได้อยู่สถานะ `unassigned` (assign ซ้ำ / งานเริ่มไปแล้ว)

---

### GET `/dashboard/tasks/unassigned` — List unassigned tasks

🔒 **Admin, Housekeeping**

**Response `200`:**
```json
{
  "status": "success",
  "message": "Unassigned tasks fetched successfully",
  "total_unassigned": 2,
  "tasks": [ { "task_id": "task-uuid", "...": "Task object" } ]
}
```

---

### POST `/dashboard/tasks/{id}/accept` — Accept task

🔒 **Admin, Housekeeping**

ไม่มี body — ตั้ง `assigned_to` = ผู้เรียก แล้วพางาน `unassigned → accepted`

**Response `200`:** `{ "status": "success", "message": "...", "task": { Task object } }`

🪪 **(02/12/26)** งาน `rejected` (โดนตีกลับ) รับกลับได้ด้วย endpoint นี้ (`rejected → accepted`) — แม่บ้านรับกลับได้เฉพาะงานที่ `assigned_to` = ตัวเอง

**Errors:** `403` แม่บ้านรับงานที่ถูกมอบให้คนอื่นแล้ว · `404` ไม่พบงาน · `422` งานไม่ได้อยู่สถานะ `unassigned` หรือ `rejected`

---

### PATCH `/dashboard/tasks/{id}/status` — Update task status / checklist

🔒 **Admin, Housekeeping** (แม่บ้านแก้ได้เฉพาะงานที่ `assigned_to` = ตัวเอง — คนอื่น `403`)

**Request Body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `status` | string | เมื่อไม่ส่ง checklist | `in_progress` \| `pending_verification` — 🪪 (02/12/26) **`done` ถูกถอด** (ส่งมา → `422`) งานจะ `done` ได้ผ่าน `POST .../verify` เท่านั้น |
| `cleaning_check_1` | boolean | ❌ | checklist ข้อ 1 (ห้องน้ำ) |
| `cleaning_check_2` | boolean | ❌ | checklist ข้อ 2 (เครื่องนอน/ผ้า) |
| `cleaning_check_3` | boolean | ❌ | checklist ข้อ 3 (พื้น + ขยะ) |

> ส่ง checklist ล้วน (ไม่มี `status`) = บันทึกประกอบเท่านั้น ไม่เปลี่ยนสถานะงาน — รายละเอียดดูหัวข้อ "5. Housekeeping Task Checklist Tick"

เมื่อ `status: "pending_verification"` (แม่บ้านส่งตรวจ) → บันทึก `completed_at` · **ห้องยังไม่เปลี่ยนสถานะ** — ห้องกลับ `available` ตอนตรวจรับผ่าน (`POST .../verify`) · งาน `rejected` ส่ง `in_progress` เพื่อรับกลับมาแก้ได้

**Response `200`:**
```json
{
  "status": "success",
  "message": "ส่งงานเข้าสู่การตรวจรับเรียบร้อยแล้ว รอหัวหน้าแม่บ้านตรวจสอบ",
  "task": { "task_id": "task-uuid", "task_status": "pending_verification", "...": "Task object" },
  "new_room_status": "checkout_makeup"
}
```
> `message` ตาม `status`: `in_progress` → `"เริ่มทำงานแล้ว"` · ไม่ส่ง `status` → `"บันทึก checklist เรียบร้อย"`

**Errors:** `403` ไม่ใช่งานของแม่บ้านคนนี้ · `404` ไม่พบงาน · `422` transition ไม่ถูกต้อง (เช่นแก้งาน `done`) หรือ validation (รวมส่ง `status: "done"`)

---

### POST `/dashboard/tasks/{id}/verify` — ตรวจรับงาน 🪪 (02/12/26)

🔒 **Admin, Staff, Housekeeping Head** (`housekeeping` → `403`)

ไม่มี body — งานต้องอยู่สถานะ `pending_verification` → `done` + set `verified_by` (ผู้เรียก) / `verified_at` · ห้องที่อยู่สถานะ `checkout_makeup` / `dirty` / `prep_checkin` เปลี่ยนเป็น `available` อัตโนมัติ (ห้อง `occupied` คงเดิม)

**Response `200`:**
```json
{
  "status": "success",
  "message": "ตรวจรับงานเรียบร้อยแล้ว ห้องพร้อมให้บริการ",
  "task": { "task_id": "task-uuid", "task_status": "done", "verified_by": "user-uuid", "verified_at": "2026-12-02 14:10", "...": "Task object" },
  "new_room_status": "available"
}
```
> ห้องไม่ได้เปลี่ยนเป็น `available` (เช่น `occupied`) → `message` = `"ตรวจรับงานเรียบร้อยแล้ว"`

**Errors:** `403` role ไม่มีสิทธิ์ · `404` ไม่พบงาน · `422` งานไม่ได้อยู่สถานะ `pending_verification`

---

### POST `/dashboard/tasks/{id}/reject` — ตีกลับงาน 🪪 (02/12/26)

🔒 **Admin, Staff, Housekeeping Head** (`housekeeping` → `403`)

**Request Body:**
| Field | Type | Required | Notes |
|---|---|---|---|
| `verification_note` | string | ✅ | เหตุผลที่ตีกลับ ≤ 1000 ตัวอักษร |

งานต้องอยู่สถานะ `pending_verification` → `rejected` · ห้องคงสถานะเดิม · แม่บ้านรับงานกลับผ่าน `POST .../accept` หรือ `PATCH .../status` (`in_progress`) แล้วส่งตรวจใหม่ — `verified_by` / `verified_at` / `verification_note` ถูกล้างอัตโนมัติตอนส่งตรวจใหม่

**Response `200`:**
```json
{
  "status": "success",
  "message": "ตีกลับงานเรียบร้อยแล้ว รอแม่บ้านแก้ไขและส่งตรวจใหม่",
  "task": { "task_id": "task-uuid", "task_status": "rejected", "verification_note": "ห้องน้ำยังไม่สะอาด", "...": "Task object" },
  "new_room_status": "checkout_makeup"
}
```

**Errors:** `403` role ไม่มีสิทธิ์ · `404` ไม่พบงาน · `422` งานไม่ได้อยู่สถานะ `pending_verification` หรือไม่ส่ง `verification_note`

---

## DB Models Reference

### User

| Field         | Type      | Description                            |
|---------------|-----------|----------------------------------------|
| `id`          | UUID      | Primary key                            |
| `name`        | string    | Full name                              |
| `email`       | string    | Unique email                           |
| `password`    | string    | Hashed (bcrypt)                        |
| `role`        | string    | `user`, `guest`, `ku_member`, `staff`, `admin`, `housekeeping`, `housekeeping_head`, `system` (default: `user`) |
| `status`      | string    | `active` \| `inactive` (default: `active`) — inactive = login ไม่ได้ (2026-11-27 แทน `ver`) |
| `created_at`  | timestamp |                                        |
| `updated_at`  | timestamp |                                        |

---

### Booking

| Field              | Type      | Description                                              |
|--------------------|-----------|---------------------------------------------------------|
| `id`               | UUID      | Primary key                                             |
| `user_id`          | UUID      | FK → users (booking owner — staff for walk-in)          |
| `confirmation`     | string    | Format: `YYYYMM-XXXXX` (auto-generated, unique)         |
| `source`           | enum      | `online` / `admin` / `line`                             |
| `status`           | enum      | Container-level: `draft`, `paid`, `confirmed`, `complete` |
| `total_amount`     | integer   | In baht (no decimals — integer since 2026-06-05)        |
| `is_paid`          | boolean   | Default: false                                          |
| `payment_deadline` | datetime  | For draft bookings (15 min from creation — REQ-008, 2026-09-24) |
| `booking_type`     | string    | Derived ($appends): `daily` \| `group` \| `monthly` (mirror 3 เขตราคากลุ่ม/รายเดือน — 2026-11-09) |
| `created_at`       | timestamp |                                                         |
| `updated_at`       | timestamp |                                                         |

**Relationships:**
- `belongsTo User` — owner
- `hasMany BookingRoom` — the rooms in this booking
- `hasMany BookingConfirmation` — payment proof history (1:N, replaces payments/receipts)

> 🌟 **Refactor (18/06/26)**: Guest name/title/nationality moved from `bookings` to `booking_rooms.guests` JSON. `bookings` no longer stores guest info.

---

### BookingRoom

| Field          | Type      | Description                                              |
|----------------|-----------|---------------------------------------------------------|
| `id`           | UUID      | Primary key                                             |
| `booking_id`   | UUID      | FK → bookings                                           |
| `room_type_id` | UUID      | FK → room_types (what was booked)                       |
| `room_id`      | UUID      | FK → rooms (nullable — assigned at check-in)            |
| `check_in`     | date      | 🌟 Per-room check-in date (Refactor 02/07/26)            |
| `check_out`    | date      | 🌟 Per-room check-out date (Refactor 02/07/26)           |
| `status`       | enum      | BR-level: `draft`, `confirmed`, `checked_in`, `checked_out`, `no_show` |
| `guests`       | JSON      | Array of `{title, name, firstName, lastName, email, phone, nationality}` |
| `billing_address` | string | Billing address (nullable)                          |
| `billing_comment` | string | Billing note/comment (nullable)                     |
| `room_amount`  | integer   | Gross room price = rate × nights (integer baht, server-computed 27/08/26) |
| `discount_amount` | integer | Discount applied to this room (integer baht, server-computed) |
| `amount`       | integer   | 🧾 Net total per room (integer baht, server-computed 03/09/26): `room_amount − discount_amount + addon รวมทุกอย่าง` — invariant `Σ booking_rooms.amount == bookings.total_amount` |
| `created_at`   | timestamp |                                                         |
| `updated_at`   | timestamp |                                                         |

**Guests JSON Structure:**
```json
[
  {
    "title": "Mr.",
    "firstName": "Somchai",
    "lastName": "Jaidee",
    "nationality": "Thai"
  },
  {
    "title": "Ms.",
    "firstName": "Suda",
    "lastName": "Jaidee",
    "nationality": "Thai"
  }
]
```

**Relationships:**
- `belongsTo Booking`
- `belongsTo RoomType`
- `belongsTo Room` (nullable)
- `hasOne Addon`

---

### Room

| Field               | Type      | Description                                              |
|---------------------|-----------|---------------------------------------------------------|
| `id`                | UUID      | Primary key                                             |
| `room_number`       | string    | Human-readable room number (e.g. "101")                 |
| `room_type_id`      | UUID      | FK → room_types                                         |
| `status`            | enum      | See [Room State Machine](#room-state-machine)           |
| `status_updated_at` | timestamp | When status last changed                                |
| `status_updated_by` | UUID      | Who changed status (user_id)                            |
| `builtin_extra_beds`| integer   | Bed capacity of the room                                |
| `created_at`        | timestamp |                                                         |
| `updated_at`        | timestamp |                                                         |

**Relationships:**
- `belongsTo RoomType`
- `hasMany BookingRoom`

---

### RoomType

| Field                | Type      | Description                              |
|----------------------|-----------|------------------------------------------|
| `id`                 | UUID      | Primary key                              |
| `name_en`            | string    | English name                             |
| `name_th`            | string    | Thai name                                |
| `description`        | string    | Description (nullable)                   |
| `max_guests`         | integer   | Max guests per room                      |
| `extra_bed_enabled`  | boolean   | **Virtual (01/12/26)** — computed `max_extra_beds > 0` (DB column dropped · read-only, ค่าที่ส่งมาถูกทิ้ง) |
| `max_extra_beds`     | integer   | เพดานเตียงเสริมต่อคืน — **NOT NULL, default 0** · `0` = ไม่รองรับเตียงเสริม (ไม่มี "null = ไม่จำกัด") |
| `extra_bed_price`    | string    | Price per extra bed — integer baht, non-decimal (e.g. `500` = 500 THB; storage = wire, 11/09/26) |
| `rates`              | object    | **Virtual** — canonical rates object `{daily: {general, ku_member}, group: {min_5_rooms, min_10_rooms}, monthly}` in 2-dp decimal baht strings resolved from `global_rates`. Fallback `"0.00"` if missing/inactive. |
| `created_at`         | timestamp |                                          |
| `updated_at`         | timestamp |                                          |

> 💡 **Room Rates & Money Policy (03/09/26):**
> - **Money Policy:** Database storage and API wire use **integer baht, non-decimal** (e.g. `1200` = 1,200 THB) — มาตรฐานใหม่ 11/09/26 (เดิม integer satang + baht string ที่ขอบ API). ทุก rate value, `extra_bed_price`, `total_amount`, `booking_rooms.amount`, addons, discounts อยู่หน่วยเดียวกันทั้งระบบ
> - **Rate Types in `global_rates`:**
>   - `daily` (code `daily`): Daily rate for general guests (`rates.daily.general`)
>   - `daily_ku` (code `daily_ku`): Daily rate for KU members / university personnel (`rates.daily.ku_member`)
>   - `group` (code `min_5_rooms`): Group rate for 5+ rooms (`rates.group.min_5_rooms`)
>   - `group` (code `min_10_rooms`): Group rate for 10+ rooms (`rates.group.min_10_rooms`)
>   - `month` (code `month`): Long-stay monthly rate (`rates.monthly`)
>   - 🌟 **(22/10/26):** room rate rows เก็บ `code` = ชื่อ `rate_type` เสมอ (เลิก `code: null`) — แถว `group` คง `min_5_rooms`/`min_10_rooms` ตามเดิม · `GET /global-rates` จึงไม่มี `code: null` ให้ frontend ต้องเช็คอีกต่อไป
> - The legacy virtual field `daily_rate` is deprecated and dropped from JSON serialization in favor of `rates`.

**Relationships:**
- `hasMany Room`
- `hasMany BookingRoom`
- `hasMany GlobalRate` (via `rateRows()`)
- `hasOne GlobalRate` (daily rate, via `dailyRateRow()`)

---

### Addon

| Field                  | Type    | Description                              |
|------------------------|---------|------------------------------------------|
| `id`                   | UUID    | Primary key                              |
| `booking_room_id`      | UUID    | FK → booking_rooms (one-to-one)          |
| `breakfast_enabled`    | boolean | 🍳 (19/11/26) Breakfast toggle (แทน `breakfast_set_100/200` int เดิม — drop แล้ว) |
| `breakfast_code`       | string\|null | 🍳 (19/11/26) เรทที่เลือกจาก global_rates (code ขึ้นต้น `breakfast`) — null เมื่อปิด |
| `breakfast_price`      | integer | Total breakfast price (baht) = rate × nights × guests |
| `extra_beds_by_night`  | JSON    | (05/10/26) map รายคืน `{YYYY-MM-DD: qty}` ของช่วง `[check_in, check_out)` (แทน `extra_bed` int เดิม) |
| `extra_bed_price`      | integer | Total price for extra beds (baht)        |
| `early_checkIn_price`  | integer | Early check-in total price (integer baht)|
| `early_hours`          | integer | Early check-in hours (0–7, default: 0)   |
| `late_checkOut_price`  | integer | Late check-out total price (integer baht)|
| `late_hours`           | integer | Late check-out hours (0–7, default: 0)   |
| `created_at`           | timestamp |                                        |
| `updated_at`           | timestamp |                                        |

**Relationships:**
- `belongsTo BookingRoom`

---

### AddonRate

| Field            | Type    | Description                                       |
|------------------|---------|---------------------------------------------------|
| `id`             | UUID    | Primary key                                       |
| `code`           | string  | Unique code: `breakfast_100`, `breakfast_200`, `early_checkin`, etc. |
| `name_en`        | string  | English name                                      |
| `name_th`        | string  | Thai name (nullable)                              |
| `default_price`  | integer | Unit price (baht) — used in server-side pricing   |
| `is_active`      | boolean | Whether this addon can be selected                |
| `created_at`     | timestamp |                                                 |
| `updated_at`     | timestamp |                                                 |

**Seeded codes:** `breakfast_100`, `breakfast_200`, `early_checkin`, `late_checkout`, `extra_bed` (🍳 19/11/26 — เรทอาหารเช้า = code ขึ้นต้น `breakfast` ที่ active ทั้งหมด เลือกได้ 1 code ต่อห้อง)

---

### Payment

> ⚠️ **DEMO** — Payment schema is provisional. Fields may change when real gateway integration lands.
> 🌟 **(19/08/26)** — `payment_method` dropped: flow เหลือสลิปอย่างเดียว

| Field              | Type      | Description                                              |
|--------------------|-----------|---------------------------------------------------------|
| `id`               | UUID      | Primary key                                             |
| `booking_id`       | UUID      | FK → bookings                                           |
| `amount`           | integer   | In baht (integer since 2026-06-05)                      |
| `status`           | enum      | `pending` / `completed` / `failed`                      |
| `reference_number` | string    | Bank/gateway reference (nullable)                       |
| `received_by`      | UUID      | FK → users (admin who received cash, nullable)          |
| `created_at`       | timestamp |                                                         |
| `updated_at`       | timestamp |                                                         |

**Relationships:**
- `belongsTo Booking`

---

### Receipt

> ❄️ **FROZEN (24/07/26)** — Deprecated read-only table. ไม่สร้าง receipt row ใหม่อีกต่อไป
> ใช้ `booking_confirmations` table แทน (POST /bookings/{id}/confirm + admin verify)
> ⚠️ **DEMO** — Receipt generation is tied to the demo payment flow. Fields may change with production gateway integration.

| Field          | Type      | Description                                       |
|----------------|-----------|---------------------------------------------------|
| `receipt_no`   | string    | Format: `REC-YYYYMM-XXXXX` (auto-generated)       |
| `booking_id`   | UUID      | FK → bookings                                     |
| `payment_id`   | UUID      | FK → payments                                     |
| `amount`       | integer   | In baht                                           |
| `billing_name` | string    | From `primary_guest_name` or user.name            |
| `created_at`   | timestamp |                                                   |
| `updated_at`   | timestamp |                                                   |

**Relationships:**
- `belongsTo Booking`
- `belongsTo Payment`

---

### BookingConfirmation

🌟 **(24/07/26)** — Replaces payments/receipts. 1:N with bookings (history of every payment proof submitted, even rejected ones).
🌟 **(19/08/26)** — `payment_method` dropped: flow เหลือ "ส่งสลิป → รอแอดมินตรวจ" (`slip_image` บังคับ, `transfer_time` optional)
🌟 **(19/08/26 #2)** — `slip_image` column **ถูกลบแล้ว** — รูปสลิปอยู่ใน `images` table ผ่าน morph (`slipImage()`)

| Field              | Type      | Description                                              |
|--------------------|-----------|---------------------------------------------------------|
| `id`               | UUID      | Primary key                                              |
| `booking_id`       | UUID      | FK → bookings (1:N, not unique)                          |
| `transfer_time`    | timestamp | Time customer reported transfer (from slip)              |
| `status`           | string    | `pending`, `verified`, `rejected` (default: pending)     |
| `reviewed_by`      | UUID      | FK → users (admin who reviewed)                          |
| `reviewed_at`      | timestamp | When admin reviewed                                     |
| `review_note`      | string    | Reason (optional, mostly for reject)                     |
| `created_at`       | timestamp |                                                          |
| `updated_at`       | timestamp |                                                          |

**Relationships:**
- `belongsTo Booking`
- `belongsTo User` (reviewer)
- `morphOne Image` (`slipImage`) — รูปสลิปบน private disk + signed URL (ดู `images` table ด้านล่าง)

---

### Image

🖼️ **(19/08/26)** — ระบบรูปจริงจัง (แทน draft เดิม) · polymorphic: ใช้กับสลิปวันนี้, housekeeping ฯลฯ ต่อได้

| Field           | Type      | Description                                            |
|-----------------|-----------|--------------------------------------------------------|
| `id`            | UUID      | Primary key                                            |
| `path`          | string    | ตำแหน่งไฟล์บน disk เช่น `slips/abc123.jpg`             |
| `disk`          | string    | filesystem disk (default `local` = `storage/app/private`) |
| `mime_type`     | string    | เช่น `image/jpeg` (nullable)                           |
| `size`          | bigint    | ขนาดไฟล์ bytes (nullable)                              |
| `original_name` | string    | ชื่อไฟล์ที่ผู้ใช้อัปโหลด (nullable)                    |
| `uploaded_by`   | UUID      | FK → users (nullOnDelete)                              |
| `imageable_id`  | UUID      | morph target id (เช่น booking_confirmation id)         |
| `imageable_type`| string    | morph target class (เช่น `App\Models\BookingConfirmation`) |

**Relationships:** `morphTo imageable` · `belongsTo User` (uploader)

**พฤติกรรมพิเศษ:** serialize แล้วมี appended `url` (signed URL อายุ 15 นาที) · ลบ row = ลบไฟล์บน disk อัตโนมัติ (hook `deleting`)
🖼️ **(26/10/26)** — field ภายใน `path`, `disk`, `imageable_id`, `imageable_type`, `uploaded_by`, `metadata` ถูก `$hidden` ออกจาก JSON output ทั้งหมด (ยังใช้ได้ปกติฝั่ง server) — JSON เหลือ `id`, `mime_type`, `size`, `original_name`, `category`, timestamps, `url` · การเปิดไฟล์ต้องส่ง Bearer token + เป็นเจ้าของรูป/admin (ดู `GET /images/{id}/file`)

---

### HousekeepingTask

| Field           | Type      | Description                                       |
|-----------------|-----------|---------------------------------------------------|
| `id`            | UUID      | Primary key                                       |
| `room_id`       | UUID      | FK → rooms                                        |
| `status`        | enum      | `pending` / `in_progress` / `done`                |
| `notes`         | text      | Cleaning notes (nullable)                         |
| `checked_out_at`| datetime  | When guest checked out (trigger)                  |
| `completed_at`  | datetime  | When task finished (nullable)                     |
| `created_at`    | timestamp |                                                   |
| `updated_at`    | timestamp |                                                   |

**Relationships:**
- `belongsTo Room`

---

## State Machines

### Booking State Machine (Container)

> 🌟 **Refactor (03/07/26):** Booking = container เก็บสถานะ payment/admin flow เท่านั้น
> `checked_in`/`checked_out`/`no_show` ย้ายไปอยู่ที่ **BookingRoom** (BR-level) แล้ว
> 🌟 **Refactor (25/08/26):** เพิ่ม `pending` ก่อน `paid` — mirror กับ BookingConfirmation (user ส่งสลิป = รอ admin ตรวจ, `paid` = ตรวจแล้วเท่านั้น)
> 🌟 **Refactor (25/08/26):** เพิ่ม `verify_error` เมื่อ admin reject สลิป (แทนการกลับ `draft`) — user ส่งสลิปใหม่จะกลับ `pending`

```
   ┌─────────┐ user/guest/admin ┌─────────┐  admin   ┌─────────┐   admin    ┌────────────┐  admin/system  ┌─────────────┐
   │  draft  │ ───────────────► │ pending │ ───────► │   paid  │ ─────────► │ confirmed  │ ─────────────► │  complete   │
   └─────────┘                  └─────────┘          └─────────┘            └────────────┘                └─────────────┘
       │                            │
       │ admin/system               │ admin (reject)
       │ (เงินสดหน้าเคาน์เตอร์)         ▼
       │                      ┌──────────────┐ user/guest/admin (ส่งสลิปใหม่)
       │                      │ verify_error │ ───────────────────────────────┘
       │                      └──────────────┘
       │ admin (walk-in skip จนถึง confirmed)
       └──────────────────────────────────────────────────► confirmed
```

**Valid Transitions (Container):**

| From          | To             | Allowed Roles              |
|---------------|----------------|----------------------------|
| `draft`       | `pending`      | user, guest, admin (ส่งสลิป รอตรวจ) |
| `draft`       | `paid`         | admin, system (เงินสดหน้าเคาน์เตอร์ / webhook อนาคต) |
| `draft`       | `confirmed`    | admin (walk-in only)       |
| `pending`     | `paid`         | admin (verify สลิปผ่าน)     |
| `pending`     | `verify_error` | admin (reject สลิป — ให้ user ส่งใหม่) |
| `verify_error`| `pending`      | user, guest, admin (ส่งสลิปใหม่ รอตรวจ) |
| `paid`        | `confirmed`    | admin                      |
| `confirmed`   | `complete`     | admin, system (auto-sync)  |

> ❌ **ไม่มี `cancelled`** — draft ที่หมดอายุจะถูก hard delete (CleanupExpiredDrafts)
> 🧹 `pending` และ `verify_error` ที่หมด deadline **ไม่ถูกลบ** (ห้องยังถูก hold ไว้ตาม availability และรอ user ส่งสลิปใหม่)
> 🗑️ **(17/08/26)** เจ้าของ/admin ลบ draft เองได้ผ่าน `DELETE /bookings/{bookingId}` (hard delete cascade + audit log `draft → deleted` ใน status_change_logs)
> ❌ ไม่มี `deleted` เป็น state — เป็นการลบจริง (cascade BR + Addon + Payment)
> 💳 **(25/09/26) หมายเหตุ payment types:** `paid` ของ booking `deposit` = "งวดปัจจุบันผ่านแล้ว" — `is_paid` ยัง false จนจ่ายครบ (is_paid = SUM(payments) ≥ total + charges_total) · `deferred` อนุมัติด้วย transition `draft → confirmed` (walk-in path เดิม — ไม่เพิ่ม state) · draft `deferred` **ยกเว้น CleanupExpiredDrafts + ยึด slot ต่อ** จน admin อนุมัติหรือลบ · draft ที่มี payments row ไม่ถูก cleanup ลบ (กัน ledger หาย)

---

### BookingConfirmation State Machine (24/07/26)

🌟 **Replaces payments/receipts flow.** 1:N with bookings — เก็บ history ทุกครั้งที่ user ส่งหลักฐานการชำระ (แม้ reject)

```
   ┌─────────┐  admin   ┌──────────┐
   │ pending │ ───────► │ verified │ (terminal — booking pending → paid → confirmed)
   └─────────┘          └──────────┘
       │
       │ admin
       ▼
   ┌──────────┐
   │ rejected │ (terminal — booking เปลี่ยนเป็น verify_error, user ส่งสลิปใหม่เพื่อลองอีก)
   └──────────┘
```

**Valid Transitions:**

| From       | To         | Allowed Roles | Side effect on booking          |
|------------|------------|---------------|---------------------------------|
| `pending`  | `verified` | admin         | booking `pending → paid → confirmed` + `is_paid=true` |
| `pending`  | `rejected` | admin         | booking `pending → verify_error` (ส่งใหม่ได้) |

> ✅ `verified` + `rejected` = terminal (ไม่ย้อนกลับ — จะแก้ทำ row ใหม่แทน เพื่อรักษา audit trail)
> ✅ **1 pending max guard** — ถ้ามี pending อยู่แล้ว → POST confirm จะ 422 (กัน spam)
> ✅ User re-submit หลัง reject → สร้าง row ใหม่ status=pending (row rejected เก่ายังอยู่ใน history)

---

### BookingRoom State Machine (BR-level)

> 🌟 **New (25/06/26):** แต่ละห้องมี state machine ของตัวเอง (รองรับหลายห้อง/หลายวันต่อ booking)

```
   ┌─────────┐  admin/system  ┌────────────┐   admin    ┌─────────────┐   admin   ┌──────────────┐
   │  draft  │ ─────────────► │ confirmed  │ ─────────► │ checked_in  │ ────────► │ checked_out  │
   └─────────┘                 └────────────┘            └─────────────┘           └──────────────┘
                                    │
                                    │ admin
                                    └────────────────► no_show
```

**Valid Transitions (BR-level):**

| From          | To            | Allowed Roles |
|---------------|---------------|---------------|
| `draft`       | `confirmed`   | admin, system |
| `confirmed`   | `checked_in`  | admin         |
| `confirmed`   | `no_show`     | admin         |
| `checked_in`  | `checked_out` | admin         |

> **Container auto-sync:** เมื่อ BR ทุกห้องเป็น `checked_out`/`no_show` → booking container → `complete`
>
> 🌟 **(17/08/26) Draft-editable window:** ถ้า parent booking เป็น `draft` และ BR เป็น `draft` —
> แก้ไขห้องได้ทุก field ผ่าน `PUT /bookings/{bookingId}/rooms/{bookingRoomId}` (เช็ค availability + คิดราคาใหม่ที่ server)
> และลบห้องออกได้ผ่าน `DELETE /bookings/{bookingId}/rooms/{bookingRoomId}` (ห้องสุดท้ายลบไม่ได้ — ให้ลบทั้ง booking)
>
> 🚪 **(2026-11-04 · 🔄 tier-endpoints-v2 2026-11-11) Move window:** BR ที่มี `room_id` ย้ายห้องจริงผ่าน
> `POST /front-desk/{bookingId}/rooms/{bookingRoomId}/change-room` (admin+staff) — ได้ทั้ง
> `checked_in` (กลางทาง) และ `confirmed`/`draft` (ก่อนเช็คอิน — re-point ล้วนไม่แตะห้องกายภาพ) ·
> เปลี่ยน `room_type_id` **ขึ้น/ลงได้** (เลิก upgrade-only) + toggle `apply_new_rate` (default `false` = คงราคาเดิมทั้งขาขึ้น/ลง · `true` = คิดเรทใหม่) + manual `price_per_night` (ชนะเสมอ) ·
> **downgrade อนุญาตไม่คืนเงิน** + `syncIsPaid()` · การย้ายไม่ใช่ transition — จด audit ผ่าน
> note row · ห้องเก่า/ใหม่ ceremony เฉพาะ checked_in (ห้องเก่า dirty + task, ห้องใหม่ occupied) ·
> สำหรับ BR ไม่มีเลขห้อง ใช้ `PUT /bookings/{id}/rooms/{brId}` โหมด change-tier แทน ·
> รายละเอียด endpoint ดูหัว Front Desk Operations
>
> 🛎️ **(2026-11-06) Per-room check-in/check-out:** `confirmed → checked_in` (`check-in`) และ
> `checked_in → checked_out` (`check-out`) ทำผ่าน `POST /front-desk/{bookingId}/rooms/{bookingRoomId}/check-in|check-out`
> (admin+staff) — **แทนที่ booking-level `POST /front-desk/{bookingId}/check-in|check-out` ทั้งหมด** บิล multi-room
> เช็คอิน/เอาท์รายห้องได้ · ห้องแรกเช็คอิน promote container `paid → confirmed` · เช็คเอาท์ทุกครั้งต้องชำระครบทั้งบิล
> (deferred ยกเว้น — มติ "ตั้งแต่ห้องแรก") · ห้องสุดท้ายที่จบ container ปิด `complete` เอง (auto-sync เดิม)

---

### Room State Machine

**Allowed statuses:** `available`, `occupied`, `checkout_makeup`, `prep_checkin`, `dirty`

> 🗓️ **(2026-09-24 — room-state-periods):** `maintenance` และ `reserved_closed` **ถูกถอดออกจาก machine แล้ว** — "ซ่อมแซม/ห้องสำรอง" เป็นช่วงวันที่บน `room_state_periods` (ดู [Room state periods](#️-room-state-periods--ห้องสำรองซ่อมแซม-เป็นช่วงเวลา-2026-09-24)) ไม่ใช่สถานะ · lifecycle ของห้องวิ่งแค่ 5 สถานะนี้

**Common transitions (driven by `Room::transitionStatusTo()`):**

| Trigger                    | From              | To                  |
|----------------------------|-------------------|---------------------|
| Walk-in / Check-in         | available/prep    | `occupied`          |
| Check-out                  | occupied          | `checkout_makeup`   |
| Housekeeping done          | checkout_makeup   | `available`         |
| Admin manual update        | validated pairs   | (see `Room::transitionStatusTo()`) |

> The `transitionStatusTo()` method enforces valid transitions and logs who changed the status.

---

## Appendix

### Role Permission Matrix

| Endpoint Group        | Public | User  | Admin |
|-----------------------|--------|-------|-------|
| Auth (login/register) | ✅     | ✅    | ✅    |
| Rooms (read)          | ✅     | ✅    | ✅    |
| Availability          | ✅     | ✅    | ✅    |
| Global Rates (read)   | ✅     | ✅    | ✅    |
| Profile (`/me`)       | ❌     | ✅    | ✅    |
| Create Booking        | ❌     | ✅    | ✅    |
| View Own Bookings     | ❌     | ✅    | ✅    |
| View All Bookings     | ❌     | ❌    | ✅    |
| User Management       | ❌     | ❌    | ✅    |
| Booking Status Change | ❌     | ❌    | ✅    |
| Assign Rooms          | ❌     | owner | ✅    |
| Add Rooms to Booking  | ❌     | owner | ✅    |
| Front Desk Ops        | ❌     | ❌    | ✅    |
| Room Status Update    | ❌     | ❌    | ✅    |
| Global Rate Update    | ❌     | ❌    | ✅    |
| Validate Discount (preview) 🎟️ | ❌ | ✅ | ✅ |
| Apply/Remove Discount Code (draft) 🎟️ | ❌ | owner | ✅ |
| Discounts Admin CRUD / Toggle 🎟️ | ❌ | ❌ | ✅ |
| Dashboard/Housekeeping (list/create/assign) | ❌ | ❌ | ✅ |
| Dashboard/Housekeeping (unassigned/accept/status/photos-upload) | ❌ | ❌ | ✅ + role `housekeeping` (งานของตัวเอง) 🪪 head ตรวจอย่างเดียว — ไม่อยู่กลุ่มนี้ |
| Dashboard photos GET / verify/reject งานแม่บ้าน 🪪 | ❌ | ❌ | ✅ + role `staff`, `housekeeping_head` (housekeeping ยังดูรูปงานตัวเองได้ / ยิง verify ไม่ได้) |
| Payment Webhook       | ✅     | ✅    | ✅    |

---

### Draft / Incomplete Endpoints 🚧

These endpoints exist but are **not production-ready**:

| Endpoint / Module                   | Status                          |
|-------------------------------------|---------------------------------|
| `POST /payment/webhook`             | ❄️ ตอบ `410 Gone` เสมอ (signature verify TBD) |
| `POST /front-desk/{id}/payment`     | ⚠️ Demo record-payment (admin)  |
| Receipt model / auto-generation     | ⚠️ Demo (tied to payment flow)  |

> 🖼️ **(19/08/26)** — `POST /upload-image` (draft, unauthenticated) ถูก**ถอดออกแล้ว** — ระบบรูปใช้งานจริงผ่าน flow ของเจ้าของ (เช่น `POST /bookings/{id}/confirm`) + ดูผ่าน `GET /images/{id}/file` (signed URL)

---

### Pricing Notes

- All prices stored as **integer baht (non-decimal)** since 2026-09-11 — ก่อนหน้านั้นเป็น integer satang (2026-06-05) และ `rates`/`extra_bed_price` ของ RoomType เป็น baht string 2 ตำแหน่ง (03/09/26, ยกเลิกแล้ว)
- Room rates come from `global_rates` (rows where `rate_type='daily'` หรือ `rate_type='daily_ku'` สำหรับผู้ใช้ role `ku_member`).
- 🌟 **KU Member Pricing (07/09/26)**: การคิดเงินรองรับ `daily_ku` สำหรับผู้ใช้ role `ku_member` อัตโนมัติ (fallback ไป `daily` หากไม่มีเรท KU) — ส่วน `group` / `month` rows ยังคงเป็น display-only ผ่าน `rates` object
- Addon rates come from `global_rates.default_price` — **server-side only** (clients cannot send prices).
- Pricing formula per room (🍳 breakfast toggle — 19/11/26):
  ```
  subtotal = (global_rates[rate_type='daily'].default_price × nights)
           + (extra_bed_qty × extra_bed_rate × nights)
           + (breakfast_rate(breakfast_code) × nights × guests)   # guests ว่าง นับ 1 — เปิด toggle เท่านั้น
           + (early_hours × early_checkin_rate)
           + (late_hours × late_checkout_rate)
  ```

---

### Confirmation & Receipt Number Formats

| Type           | Format                  | Example            |
|----------------|-------------------------|--------------------|
| Confirmation # | `YYYYMM-XXXXX`          | `202606-00001`     |
| Receipt #      | `REC-YYYYMM-XXXXX`      | `REC-202606-00001` |

Both use atomic counters (`booking_sequences` / `receipt_sequences` tables) with `SELECT FOR UPDATE` to prevent collisions.

---

### cURL Examples

**Login:**
```bash
curl -X POST https://ku-home.ku.ac.th/backend/api/v1/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@example.com","password":"password"}'
```

**Create Booking:**
```bash
curl -X POST https://ku-home.ku.ac.th/backend/api/v1/bookings \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer 1|your_token_here" \
  -d '{
    "source": "online",
    "booking_rooms": [{
      "room_type_id": "rt-uuid",
      "check_in": "2026-07-01",
      "check_out": "2026-07-03",
      "guests": [{"title":"Mr.","name":"Test","nationality":"Thai"}],
      "billing_address": null,
      "billing_comment": null,
      "addons": {"breakfast_enabled": true, "breakfast_code": "breakfast_200", "early_checkin": 0, "late_checkout": 0}
    }]
  }'
```

**Check-in (Front Desk, per-room — 2026-11-06):**
```bash
curl -X POST https://ku-home.ku.ac.th/backend/api/v1/front-desk/booking-uuid/rooms/booking-room-uuid/check-in \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer 1|admin_token_here" \
  -d '{"room_id":"room-uuid-1"}'
```

---

## 📊 Reports & Additional Charges (ระบบรายงาน Excel 15 ฉบับ) — 05/10/26

> ระบบรายงาน Excel 15 ฉบับ (phpoffice/phpspreadsheet 5.x) + ระบบจัดการค่าใช้จ่ายเพิ่มเติม (Additional Charges ledger) ตามข้อกำหนด `wayfinder/excel-reports` (spec §2, §2.3, §2.6, §4)

### 1. ระบบรายงาน Excel (Excel Export 15 ฉบับ)

- **สถาปัตยกรรม & การส่งไฟล์:** 
  - สตรีมไฟล์ `.xlsx` สดออกจากหน่วยความจำทันที (Synchronous streaming — ไม่มีไฟล์ค้างบน disk)
  - รูปแบบการจัดหน้า: Minimal flat table ขาวดำ, ไม่ merge cells, header & summary แถวหนา (Bold), freezePane แถวข้อมูล, repeat print title แถวหัวตาราง, หน้ากระดาษ A4 แนวนอน (Landscape), เปิด autoFilter ให้กรองใน Excel ได้
  - วันที่จัดรูปแบบเป็น พ.ศ. (`d/m/YYYY`) และยอดเงิน (`money_baht`) จัดรูปแบบเป็นตัวเลขจำนวนเต็มบาท `#,##0` ไม่มีทศนิยม
- **HTTP Headers ที่ตอบกลับ (StreamedResponse):**
  ```http
  Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet
  Content-Disposition: attachment; filename=report.xlsx; filename*=UTF-8''<url_encoded_filename>
  Cache-Control: max-age=0
  ```
- **🖨️ PDF export (18/11/26):** ทุก route เดิมรับ `?format=pdf` (default `xlsx` — ไม่มี route ใหม่) → `Content-Type: application/pdf` + ชื่อไฟล์ `.pdf` · PDF = หน้า print ของ xlsx เดียวกัน (A4 landscape, ฟอนต์ไทย Sarabun, ทุกหน้าซ้ำแถว title/filter/header) · `format` ค่าอื่น → `422` `{"status":"error","message":"format รองรับเฉพาะ xlsx หรือ pdf เท่านั้น"}` · ⚠️ ห้ามส่ง `Accept: application/pdf` (โดน `RequireJsonAccept` → `406`) — ส่ง `Accept: application/json` หรือ `*/*` แล้วรับ body เป็น blob · รายละเอียดเต็มดู [`report_guide.md`](./report_guide.md) หัวข้อ 1
- **สิทธิ์การเข้าถึง (Authorization):**
  - ทุกรายงานเข้าถึงได้โดยผู้ใช้สิทธิ์ `admin` และ `staff`
  - มี **2 ฉบับแม่บ้าน** ที่อนุญาตให้ผู้ใช้สิทธิ์ `housekeeping` เข้าถึงเพิ่มเติมได้ ได้แก่ `housekeeping` และ `housekeeping-v2` (🪪 02/12/26: head ตรวจอย่างเดียว — **ไม่**ได้สิทธิ์รายงาน)
- **อัตราจำกัดการเรียก (Rate Limit / Throttle):** `10,1` (10 ครั้ง/นาที ต่อ IP/ผู้ใช้ ในกลุ่ม lookups)
- **รหัสข้อผิดพลาด (Error Contract):**
  - `401 Unauthorized` — ไม่ได้ส่ง Sanctum Bearer Token หรือ Token หมดอายุ (เกิน 8 ชั่วโมง)
  - `403 Forbidden` — ผู้ใช้ไม่มีสิทธิ์เข้าถึงรายงาน (`{"status":"error","message":"คุณไม่มีสิทธิ์เข้าถึงรายงานนี้"}`)
  - `404 Not Found` — ไม่พบ slug รายงานที่ระบุในระบบ (`{"status":"error","message":"ไม่พบรายงานที่ระบุ"}`)
  - `422 Unprocessable Content` — พารามิเตอร์ไม่ผ่านเงื่อนไขการตรวจสอบตาม `filterRules()` ของรายงานนั้นๆ (เช่น ไม่ได้ระบุวันที่, รูปแบบวันที่ผิด, หรือช่วงวันที่เกินเพดาน 366 วัน)
  - `422` 🖨️ — `?format=` ไม่ใช่ `xlsx`/`pdf`
  - `500 Internal Server Error` — เกิดข้อผิดพลาดฝั่งเซิร์ฟเวอร์ โดยจะตอบกลับ generic message และบันทึกรายละเอียดลงใน error log (🩺 25/11/26: error ตอนสร้าง PDF ตอบเป็น JSON นี้เสมอ — FE ที่รับเป็น blob ต้องเช็ค status/`Content-Type` ก่อนบันทึกไฟล์)

#### ตารางรายละเอียดรายงานทั้ง 15 ฉบับ (`GET /api/v1/reports/{slug}/export`)

| Slug | ชื่อรายงาน (ภาษาไทย) | สิทธิ์ (Role) | Query Parameters & กฎการตรวจสอบ (จาก `filterRules()` จริง) |
|---|---|---|---|
| `check-in` | รายงานห้องเข้าพัก | `admin`, `staff` | • `checkin_date` *(required, date)*: วันที่เช็คอิน<br>• `room_type` *(nullable, string, max:100)*: กรองตามประเภทห้อง (เช่น Deluxe, Standard หรือ 'ทุกประเภท') |
| `check-out` | รายงานห้องออก | `admin`, `staff` | • `checkout_date` *(required, date)*: วันที่เช็คเอาท์<br>• `room_type` *(nullable, string, max:100)*: กรองตามประเภทห้อง |
| `daily-financial` | รายงานการเงินประจำวัน | `admin`, `staff` | • `date` *(required, date)*: วันที่ทำรายการการเงิน<br>• `payment_channel` *(nullable, in:ทั้งหมด,สลิป (โอน/QR),เงินสด)*: ค่าเริ่มต้นคือ 'ทั้งหมด' (ที่มาเงิน derive จาก reference_number โดย confirmation UUID = สลิป ไม่งั้นคือเงินสด) |
| `deposit` | รายงานยอดมัดจำ / ยอดค้างชำระ | `admin`, `staff` | • `date` *(required, date)*: วันที่สร้างการจอง<br>• `guest_type` *(nullable, in:หน่วยงาน/ทั่วไป,หน่วยงาน,ทั่วไป)*: ค่าเริ่มต้นคือ 'หน่วยงาน/ทั่วไป' |
| `occupancy` | รายงานการเข้าพัก 7 วันถัดไป | `admin`, `staff` | • `date` *(required, date)*: วันที่เริ่มต้นช่วง 7 คืน |
| `breakfast` | รายงานอาหารเช้า | `admin`, `staff` | • `date` *(required, date)*: วันที่รับประทานอาหารเช้า (เช้าวันถัดจากคืนนอน D ∈ (check_in, check_out])<br>• `breakfast_type` *(nullable, in:ทั้งหมด + code เรท active เช่น breakfast_100, breakfast_200)*: ค่าเริ่มต้นคือ 'ทั้งหมด' — 🍳 19/11/26 กรองด้วย code (แทน ชุด 100/ชุด 200 เดิม) · qty ในชีต = จำนวนผู้เข้าพักของห้อง |
| `erp-transfer` | รายงานการโอนระหว่างหน่วยงาน | `admin`, `staff` | • `date_from` *(required, date)*: วันที่เริ่มต้นสร้างการจอง<br>• `date_to` *(required, date, after_or_equal:date_from)*: วันสิ้นสุด (ช่วงห่าง date_from ถึง date_to ต้อง ≤ 366 วัน)<br>• `agency_code` *(nullable, string, max:100)*: รหัส ERP ของหน่วยงาน |
| `housekeeping` | รายงานแม่บ้าน (v1) | `admin`, `staff`, **`housekeeping`** | • `date` *(required, date)*: วันที่ต้องการดูงานแม่บ้านและสถานะห้องพัก |
| `housekeeping-v2` | รายงานแม่บ้าน v2 | `admin`, `staff`, **`housekeeping`** | • `date` *(required, date)*: วันที่ต้องการดูงานแม่บ้าน (หัวคอลัมน์ checklist 3 ช่องอ่านจาก config `reporting.cleaning_checks`) |
| `room-status` | รายงานสถานะห้องพัก real-time | `admin`, `staff` | • `status` *(nullable, in:ทุกสถานะ,OCC,OOO,EA,VD,VC)*: กรองสถานะห้อง (รายงาน snapshot ณ เวลาที่ export ปัจจุบัน — **ไม่รับพารามิเตอร์วันที่**) |
| `extra-bed` | รายงานเตียงเสริม | `admin`, `staff` | • `date_from` *(required, date)*: วันที่เริ่มต้น<br>• `date_to` *(required, date, after_or_equal:date_from)*: วันสิ้นสุด (ช่วงห่าง ≤ 366 วัน — **คอลัมน์ขยาย dynamic ตามคืนในช่วงวันที่**, ยอด inventory อิง config `reporting.extra_bed_fleet_size`) |
| `supplies` | รายงานวัสดุสิ้นเปลือง | `admin`, `staff` | • `date_from` *(required, date)*: วันที่เริ่มต้น<br>• `date_to` *(required, date, after_or_equal:date_from)*: วันสิ้นสุด (ช่วงห่าง ≤ 366 วัน)<br>• `category` *(nullable, string, max:100)*: ชื่อหมวดหมู่พัสดุ (ไม่สนตัวพิมพ์)<br>• `category_id` *(nullable, uuid)*: 🏷️ id หมวดหมู่ (03/12/26) (แสดง minimal จาก `stock_inventories` ฟิลด์ที่ไม่มีตารางรองจะเว้นว่าง) |
| `out-of-service-room` | รายงานห้องชำรุด/บำรุงรักษา | `admin`, `staff` | • `date_from` *(required, date)*: วันที่แจ้งซ่อมเริ่มต้น<br>• `date_to` *(required, date, after_or_equal:date_from)*: วันสิ้นสุด (ช่วงห่าง ≤ 366 วัน)<br>• `work_type` *(nullable, in:ทุกประเภท,ไฟฟ้า,ประปา,งานระบบ)*: ประเภทงานซ่อม |
| `additional-charges` | รายการค่าปรับ/ขออุปกรณ์เพิ่มเติม | `admin`, `staff` | • `date_from` *(required, date)*: วันที่ทำรายการเริ่มต้น<br>• `date_to` *(required, date, after_or_equal:date_from)*: วันสิ้นสุด (ช่วงห่าง ≤ 366 วัน)<br>• `item_type` *(nullable, in:ทุกประเภท,ค่าเสียหาย,ค่ายืม,บริการเสริม)*: ประเภทรายการ |
| `manager` | รายงานผู้จัดการ (Manager Report) | `admin`, `staff` | • `date` *(required, date)*: วันที่ประจำรายงาน<br>• `mode` *(nullable, in:Complete,Week,Month)*: โหมดรายงาน (ค่าเริ่มต้นคือ 'Complete')<br>• `date_from` *(required_if:mode,Month, date)*: วันที่เริ่มต้นช่วงเดือนที่เลือก (เฉพาะเมื่อ `mode=Month`)<br>• `date_to` *(required_if:mode,Month, date, after_or_equal:date_from)*: วันสิ้นสุด (เฉพาะเมื่อ `mode=Month`, ช่วงห่าง ≤ 366 วัน) |

---

### 2. Additional Charges CRUD (ค่าปรับ / ค่าเสียหาย / บริการเสริม — REQ-042/044)

ตาราง `additional_charges` เป็น ledger ค่าปรับ/ค่าเสียหาย (damage), ค่ายืมอุปกรณ์ (rental) และบริการเสริมกรอกเอง (addon — REQ-044)

> 💳 **อัปเดต 15/10/26 (srs-v2-gap-closure ticket 13) — ยอดบวกยอดจริงที่ booking แล้ว** (เดิมเป็น report-only ledger):
> - `total_amount` ของ booking **คงค่าห้องล้วน** (invariant Σ `booking_rooms.amount` == `total_amount` ไม่เปลี่ยน) — booking ทุก response เพิ่ม append **`charges_total`** (Σ additional_charges)
> - **`outstanding_amount` = total + charges_total − paid** · **`is_paid` = paid ≥ total + charges_total** — สร้าง/แก้/ลบ charge ระบบ recompute `is_paid` ให้อัตโนมัติ (เช่น ลบ charge แล้วเงินพอ → กลับมา `true`)
> - `deposit_amount` (มัดจำ 50%) **ไม่ขยับ** — มัดจำผูกค่าห้อง ไม่รวมค่าเสียหายที่ยังไม่เกิด
> - บันทึก charge ได้**ทุกสถานะ booking** — ยอดบวกจริงทันที · เก็บเงินหลังเข้าพักผ่าน **`POST /front-desk/{bookingId}/payment` (recordPayment) เท่านั้น** (admin+staff) — ไม่เปิดให้ user ส่งสลิปเพิ่มผ่าน confirm flow
> - **สิทธิ์:** `admin` และ `staff` เท่านั้น (ทั้ง GET/POST/PATCH/DELETE)

#### `POST /api/v1/additional-charges` (สร้างรายการ)
สร้างรายการบันทึกค่าเสียหาย ค่ายืม หรือบริการเสริมเพิ่มเติม

**Request Headers:**
```http
Authorization: Bearer <token>
Content-Type: application/json
Accept: application/json
```

**Request Body (`StoreAdditionalChargeRequest`):**
| Field | Type | Required | Description |
|---|---|---|---|
| `booking_id` | UUID | Yes | รหัสการจองที่ผูกรายการ (`exists:bookings,id`) |
| `booking_room_id` | UUID | No | ห้องพักที่ผูก (nullable) — **ต้องเป็น booking_room ลูกของ `booking_id` เดียวกัน (422 ถ้าไม่ใช่)** · ใส่ = จดต่อห้อง (REQ-042) · เว้น = รวมทั้ง booking |
| `transaction_date` | Date string | Yes | วันที่ทำรายการ รูปแบบ `YYYY-MM-DD` |
| `item_code` | String | No | รหัสรายการ/สินค้า (nullable, สูงสุด 100 ตัวอักษร) |
| `item_name` | String | Yes | ชื่อรายการ เช่น "ค่าเสียหาย ปลอกหมอน", "บริการเสริม ตกแต่งห้อง" (สูงสุด 255 ตัวอักษร) |
| `qty` | Integer | No | จำนวน (ขั้นต่ำ 1, ค่าเริ่มต้นคือ 1) |
| `unit` | String | No | หน่วยนับ เช่น "ชิ้น", "อัน", "ครั้ง" (nullable, สูงสุด 50 ตัวอักษร) |
| `price` | Integer | Yes | ราคารวมของรายการ หน่วยเป็น **จำนวนเต็มบาท (integer baht)** ขั้นต่ำ 0 |
| `charge_type` | String | Yes | ประเภทรายการ: `damage` (ค่าเสียหาย), `rental` (ค่ายืม) หรือ `addon` (บริการเสริมกรอกเอง — REQ-044) |

**Response (201 Created)** — แนบ snapshot เงินของ booking กลับมาให้หน้างานอัปเดตรอบเดียว:
```json
{
  "status": "success",
  "message": "บันทึกรายการค่าใช้จ่ายเรียบร้อยแล้ว",
  "additional_charge": {
    "id": "ac-uuid-here",
    "booking_id": "booking-uuid-here",
    "booking_room_id": "booking-room-uuid-here",
    "transaction_date": "2026-10-15T00:00:00.000000Z",
    "item_code": null,
    "item_name": "ค่าเสียหาย แก้วน้ำแตก",
    "qty": 1,
    "unit": "ใบ",
    "price": 250,
    "charge_type": "damage",
    "recorded_by": "user-uuid-here",
    "created_at": "2026-10-15T14:00:00.000000Z",
    "updated_at": "2026-10-15T14:00:00.000000Z"
  },
  "booking_id": "booking-uuid-here",
  "total_amount": 1500,
  "charges_total": 250,
  "paid_amount": 1500,
  "outstanding_amount": 250,
  "booking_is_paid": false,
  "booking_status": "confirmed"
}
```

#### `GET /api/v1/bookings/{bookingId}/additional-charges` (รายการต่อ booking — ใหม่ 15/10/26)
ดึงรายการค่าใช้จ่ายทั้งหมดของ booking (เรียงตาม `transaction_date`) พร้อม snapshot เงิน — ใช้หน้า front desk · 🆕 endpoint นี้ปลดธรรมเนียมเดิม "ไม่มี GET อ่านผ่าน report อย่างเดียว" เพราะยอดเงินของ booking ตอนนี้ขึ้นกับ charges แล้ว

- URL Parameter: `bookingId` (UUID ของ booking) · **สิทธิ์:** `admin`, `staff`
- แต่ละแถวมี relation `booking_room` (+ `room`) และ `recorder` ถ้ามี

**Response (200 OK):**
```json
{
  "status": "success",
  "message": "ดึงรายการค่าใช้จ่ายเรียบร้อยแล้ว",
  "additional_charges": [ ... ],
  "booking_id": "booking-uuid-here",
  "total_amount": 1500,
  "charges_total": 350,
  "paid_amount": 1500,
  "outstanding_amount": 350,
  "booking_is_paid": false,
  "booking_status": "confirmed"
}
```

#### `PATCH /api/v1/additional-charges/{id}` (แก้ไขรายการ)
แก้ไขข้อมูลรายการตาม UUID (`UpdateAdditionalChargeRequest`) — validation เดียวกับ POST (รวม `booking_room_id` ต้องเป็นลูกของ `booking_id` — ถ้าไม่ส่ง `booking_id` มาด้วย ระบบเทียบกับ booking ปัจจุบันของรายการ) · แก้แล้ว recompute `is_paid` ให้อัตโนมัติ (ย้าย charge ข้าม booking จะ recompute ทั้งสองฝั่ง)

- URL Parameter: `id` (UUID ของรายการ)
- Request Body: ฟิลด์เหมือนกับ `POST` ทุกตัว แต่เป็น optional ทั้งหมด (`sometimes`)
- **Response (200 OK):** รูปแบบเดียวกับ POST (รายการ + snapshot เงิน booking)

#### `DELETE /api/v1/additional-charges/{id}` (ลบรายการ)
ลบรายการออกจาก ledger — ถ้าการลบทำให้ `paid ≥ total + charges` อีกครั้ง ระบบตั้ง `is_paid` กลับเป็น `true` ให้เอง (โดยไม่เปลี่ยนสถานะ booking)

- URL Parameter: `id` (UUID ของรายการ)
- **Response (200 OK):** `{"status":"success","message":"ลบรายการเรียบร้อยแล้ว","additional_charge_id":"...","booking_id":"...","total_amount":1500,"charges_total":0,"paid_amount":1500,"outstanding_amount":0,"booking_is_paid":true,"booking_status":"confirmed"}`

---

### 3. Booking Attributes 4 ฟิลด์ใหม่ (ระดับ Booking Container)

ระบบเพิ่ม 4 ฟิลด์ใหม่บนตาราง `bookings` เพื่อรองรับรายงานและการทำงานของฝ่ายจัดการ (spec §2.1):

| Field | Type | คำอธิบาย |
|---|---|---|
| `invoice_requested_at` | nullable timestamp / date | เวลาที่เจ้าหน้าที่กดทำเรื่องขอใบแจ้งหนี้ ERP (null = ยังไม่ได้ทำเรื่อง) |
| `special_request` | nullable string (max: 2000) | คำขอพิเศษของผู้เข้าพัก (แสดงซ้ำในทุกห้องของ booking เดียวกันในรายงาน) |
| `comment` | nullable string (max: 2000) | หมายเหตุฝั่งแอดมินหรือฝ่ายบัญชีงาน ERP (**แยกออกจาก special_request**) |
| `is_complimentary` | nullable boolean (default: false) | ป้ายกำกับห้องพักอภินันทนาการ (**Tag-only — ไม่แตะ invariant การเงินหรือลดราคายอดจองใดๆ**) |

🔒 **กติกาสิทธิ์การแก้ไข (Authorization):**
- ฟิลด์ทั้ง 4 ตัวนี้ **ตั้งได้เฉพาะผู้ใช้สิทธิ์ `admin` หรือ `system` เท่านั้น**
- สามารถส่งได้ผ่าน 2 ช่องทาง:
  1. `POST /api/v1/bookings` (ตอนสร้างการจอง)
  2. `PUT /api/v1/bookings/{id}` (ตอนแก้ไขข้อมูลการจอง)
- หากผู้ใช้ role อื่น (เช่น `user`, `guest`, `staff`) ส่งฟิลด์ใดฟิลด์หนึ่งใน 4 ตัวนี้มา ระบบจะปฏิเสธด้วย HTTP **`403 Forbidden`** ทันที

---

### 4. หมายเหตุ Wire Format สำหรับ Addons & Room Types

- **`room_types.extra_bed_price` (Display-only):**
  - ฟิลด์ `extra_bed_price` บนโมเดล `RoomType` (ที่ส่งกลับใน availability / calendar endpoints) ทำหน้าที่เป็น **display-only สำหรับการแสดงผลหน้า UI เท่านั้น**
  - การคำนวณเงินจริงของระบบอ้างอิงจาก `global_rates` (code: `extra_bed`) ผ่าน `AddonPricing` เสมอ
- **Addon Canonical Wire Format (🍳 breaking — 19/11/26, ดู patch note ฉบับเต็มที่ `docs/api_patches/2026-11-19-breakfast-toggle-guest-pricing.md`):**
  - **อาหารเช้า (Breakfast):** เป็น **toggle (bool) ราคาห้องละชุดเดียว** + เลือกเรท 1 แบบจาก `global_rates` (code ขึ้นต้น `breakfast` — ปัจจุบัน `breakfast_100`/`breakfast_200`, เพิ่มเรทใหม่ใช้ได้ทันที):
    ```json
    "addons": {
      "breakfast_enabled": true,
      "breakfast_code": "breakfast_200"
    }
    ```
    ยอดเงิน = `rate(breakfast_code) × nights × จำนวนผู้เข้าพักของห้อง` (**guests ว่าง นับ 1 คน**) · ส่ง `breakfast_code` ที่ไม่ active → **422** · response คืน `breakfast_enabled` / `breakfast_code` / `breakfast_price` (แทน `breakfast_set_100/200` ที่ถูกถอด)
  - **เตียงเสริม (Extra Bed):** ส่งเป็น `extra_beds_by_night` object ในรูปแบบ Map รายคืนของช่วงที่พัก `[check_in, check_out)`:
    ```json
    "addons": {
      "extra_beds_by_night": {
        "2026-10-10": 1,
        "2026-10-11": 2
      }
    }
    ```
    🛏️ **เพดาน (01/12/26):** qty ทุกคืน ≤ `room_types.max_extra_beds` — เกิน → `422` "จำนวนเตียงเสริมคืน … เกินขีดสุดของประเภทห้อง (สูงสุด N ต่อคืน)" · type ที่ `max_extra_beds = 0` ส่งเตียงเสริม > 0 → `422` "ห้องประเภทนี้ไม่รองรับเตียงเสริม" · ใช้กับทั้ง canonical map และ legacy int ด้านล่าง · แก้ห้องที่เปลี่ยน `room_type_id` (draft PUT / batch / โหมด 2): map เดิมที่ไม่ได้ส่งมาใหม่ต้องไม่เกินเพดาน type ใหม่ด้วย (ส่ง `addons.extra_beds_by_night: {}` ล้างในคำขอเดียวกันได้) · ห้อง `checked_in` ไม่ตรวจ map เดิมซ้ำ
    🛏️ **Pool ทั้งโรงแรม (03/12/26):** นอกจากเพดานรายห้อง ยอดเตียงเสริมรวมของทุกการจองที่ยังยึดห้อง (`holdingSlot` — draft ยังไม่หมดอายุ / confirmed / checked_in · บิล `complete` และ draft หมดอายุไม่นับ) ต่อคืนต้อง ≤ pool (`REPORTING_EXTRA_BED_FLEET_SIZE`, default 35 — ค่าเดียวกับ Total Inventory ในรายงาน `extra-bed`) — เกิน → `422` "ขออภัย เตียงเสริมคืนวันที่ {date} ไม่เพียงพอ (รองรับรวมสูงสุด N เตียงต่อคืน) — กรุณาลดจำนวนเตียงเสริมหรือเปลี่ยนวันเข้าพัก" · ใช้กับ**ทุก role รวม admin** และทุก write path: `POST /bookings` · `POST /bookings/{id}/rooms` · `PUT /bookings/{id}/rooms/{brId}` · `PUT /bookings/{id}/rooms` (all-or-nothing) · `PUT /front-desk/{id}/rooms/{brId}/dates` · ตรวจเฉพาะคืนที่คำขอ**เพิ่ม**จำนวนเตียง — การลด/แก้ field อื่นผ่านเสมอ
- **การรองรับ Legacy Alias (ย้อนหลัง):**
  - ระบบยังคงรับและแปลงค่าผ่านคลาส `App\Services\Addon\AddonPricing` อัตโนมัติ:
    - ส่ง `breakfast_sets: {set_100, set_200}` (จำนวนชุดเดิม 05/10/26) → ชุดไหน > 0 = เปิด toggle + code ตามชุดนั้น (ทั้งคู่ > 0 เลือก set_200) · ทั้งคู่ 0 = ปิด
    - ส่ง `breakfast: N` (integer เด่า ๆ) → N > 0 = เปิด toggle + code `breakfast_200` (เรทเดิม), N = 0 = ปิด
    - ส่ง `extra_bed: N` หรือ `extra_beds: N` (integer เดิม) → ถูก normalize เป็น flat map ทุกคืนเท่ากับ $N$ เตียงตลอดช่วงเวลาเข้าพัก · 🛏️ (01/12/26) ตรวจเพดาน `max_extra_beds` เหมือน canonical (เดิมข้ามการตรวจ)

---

### 5. Housekeeping Task Checklist Tick (บันทึก Checklist แม่บ้าน)

`PATCH /api/v1/dashboard/tasks/{id}/status` รองรับการบันทึกรายการตรวจสอบความสะอาด 3 ข้อ (spec §2.4):
- **สิทธิ์:** `admin` หรือ `housekeeping`
- **ฟิลด์ Request Body:**
  - `cleaning_check_1`: nullable boolean — ตรวจความสะอาดข้อ 1 (ค่าเริ่มต้น: ทำความสะอาดห้องน้ำ)
  - `cleaning_check_2`: nullable boolean — ตรวจความสะอาดข้อ 2 (ค่าเริ่มต้น: เครื่องนอน/ผ้า)
  - `cleaning_check_3`: nullable boolean — ตรวจความสะอาดข้อ 3 (ค่าเริ่มต้น: พื้น + ขยะ)
  - `status`: nullable string (`in_progress`, `pending_verification` — 🪪 02/12/26 `done` ถูกถอด ใช้ `POST .../verify` แทน) — **เป็น optional เมื่อมีการส่ง checklist ข้อใดข้อหนึ่งมาด้วย** (`required_without_all:cleaning_check_1,cleaning_check_2,cleaning_check_3`)
- **พฤติกรรม:** การส่งเฉพาะ checklist (tick ล้วน) ถือเป็น **การบันทึกข้อมูลประกอบการทำงาน ไม่จำเป็นต้องเปลี่ยนสถานะงาน** (ไม่บังคับผูกกับ state machine)

---

---

## 🧩 SRS v2 Gap Closure (Tickets 01–07) — 14/10/26

> ผนวกจาก handoff ของ wayfinder map `srs-v2-gap-closure` (dispatch ขนานผ่าน agent-hub/antigravity · gemini-3.8-flash) · ticket 01 (SRS deviation ledger) เป็นเอกสารล้วน อยู่ใน `cline.md` ไม่มี endpoint ใหม่


---

## API Doc Handoff — Ticket 02: Guest Cap Validation (REQ-007, REQ-019)

เอกสารส่งมอบสำหรับผู้จัดการเพื่อนำไปผนวกเข้าใน `docs/api_guide.md`

---

## สรุปภาพรวมการเปลี่ยนแปลง (Summary of Changes)

เพิ่มระบบตรวจสอบจำนวนผู้เข้าพัก (Guest Cap Validation) 2 ชั้น ตามข้อกำหนด SRS REQ-007 และ REQ-019:
1. **ชั้นที่ 1 (Cap Validation):** ตรวจสอบจำนวนผู้เข้าพักใน `guests` array ของแต่ละห้อง ต้องไม่เกิน `max_guests` ของประเภทห้องนั้นๆ
2. **ชั้นที่ 2 (Confirmation Guest Requirement):** ตรวจสอบก่อนส่งหลักฐานการชำระเงิน (Confirm) ว่าทุกห้องในรายการจองจะต้องมีผู้เข้าพักอย่างน้อย 1 คน (`guests >= 1`)

> **หมายเหตุสำคัญเกี่ยวกับการจอง:**
> - การสร้างรายการจองในขั้นตอน Draft (`POST /api/v1/bookings`) **ไม่บังคับ** ฟิลด์ `guests` เพื่อรองรับ Real-time Draft Creation Flow ผู้ใช้สามารถสร้างห้องจองก่อนแล้วค่อยกรอกรายชื่อผู้เข้าพักภายหลังได้
> - รองรับชื่อผู้เข้าพักซ้ำกันในห้องเดียวกันหรือข้ามห้องได้ตาม REQ-019 โดยไม่มีการ reject ด้วย unique validation

---

## Endpoints ที่ได้รับผลกระทบ

### 1. `POST /api/v1/bookings` (สร้างการจองใหม่)
- **พฤติกรรม:** หากมีการระบุ `guests` ในแต่ละ `booking_rooms` จำนวนสมาชิกใน `guests` ต้องไม่เกิน `room_types.max_guests`
- **Error Response (422 Unprocessable Content):**
  ```json
  {
    "status": "error",
    "message": "ผู้เข้าพักเกินจำนวนสูงสุด 2 คนของห้องประเภทนี้"
  }
  ```

### 2. `POST /api/v1/bookings/{id}/rooms` (เพิ่มห้องในรายการจอง)
- **พฤติกรรม:** หากมีการระบุ `guests` ในห้องที่เพิ่ม จำนวนสมาชิกใน `guests` ต้องไม่เกิน `room_types.max_guests` ของห้องนั้น
- **Error Response (422 Unprocessable Content):**
  ```json
  {
    "status": "error",
    "message": "ผู้เข้าพักเกินจำนวนสูงสุด 2 คนของห้องประเภทนี้"
  }
  ```

### 3. `PUT /api/v1/bookings/{id}/rooms/{roomId}` (แก้ไขห้องเดี่ยว)
- **พฤติกรรม:** 
  - หากระบุ `guests` ใหม่: จำนวนคนต้องไม่เกิน `max_guests` ของประเภทห้องที่มีผล (effective room type)
  - หากระบุเฉพาะ `room_type_id` ใหม่โดยไม่เปลี่ยน `guests`: จำนวน `guests` เดิมของห้องนั้นต้องไม่เกิน `max_guests` ของประเภทห้องใหม่
- **Error Response (422 Unprocessable Content):**
  ```json
  {
    "status": "error",
    "message": "ผู้เข้าพักเกินจำนวนสูงสุด 1 คนของห้องประเภทนี้"
  }
  ```

### 4. `PUT /api/v1/bookings/{id}/rooms` (แก้ไขห้องแบบกลุ่ม / Batch)
- **พฤติกรรม:** ตรวจสอบ Final State ของทุกห้องใน Batch หากมีห้องใดห้องหนึ่งมีจำนวน `effectiveGuests` เกิน `effectiveTypeId.max_guests` จะถูก reject ทันที
- **Error Response (422 Unprocessable Content):**
  ```json
  {
    "status": "error",
    "message": "ผู้เข้าพักเกินจำนวนสูงสุด 1 คนของห้องประเภทนี้"
  }
  ```

### 5. `POST /api/v1/bookings/{id}/confirm` (ส่งหลักฐานการชำระเงิน)
- **พฤติกรรม:** ตรวจสอบทุก `booking_rooms` ของ booking นั้น หากพบห้องใดที่ `guests` ว่างเปล่า (`empty`, `null` หรือ `count < 1`) จะถูกปฏิเสธทันที
- **Error Response (422 Unprocessable Content):**
  ```json
  {
    "status": "error",
    "message": "กรุณาระบุข้อมูลผู้เข้าพักอย่างน้อย 1 คนต่อห้องก่อนส่งหลักฐานการชำระเงิน"
  }
  ```

---

## Request Model / FormRequest

- `App\Http\Requests\StoreBookingRoomRequest`: เพิ่ม `withValidator()` ตรวจสอบกรณี `count(guests) > roomType->max_guests` ส่งคืน validation error key `guests`


---

## API Documentation Handoff — Ticket 03 (Front Desk Staff Role / REQ-031)

> 🗄️ **บันทึกประวัติ (14/10/26) — ห้ามใช้เป็น reference ของ URL:** route `POST /front-desk/{bookingId}/check-in` และ `POST /front-desk/{bookingId}/check-out` (ระดับบิล) ในส่วนนี้**ถูกถอดออกแล้วตั้งแต่ 06/11/26** (เรียกจะได้ `404`) — ใช้ `POST /front-desk/{bookingId}/rooms/{bookingRoomId}/check-in|check-out` (รายห้อง, `admin`+`staff`) แทน ดูหมวด [Front Desk Operations](#front-desk-operations) · สิทธิ์ของ `assign-rooms` / `payment` / `walk-in` / `mark-no-show` ในตารางด้านล่างยังตรงกับปัจจุบัน

เอกสารส่งมอบสำหรับผู้จัดการเพื่อนำไปผนวกเข้ากับ `docs/api_guide.md` หลังปิด Ticket 03

---

## สรุปการเปลี่ยนแปลงสิทธิ์ (Permissions Changes)

ตามข้อกำหนด SRS REQ-031 (เปิดให้แผนกต้อนรับ/รปภ. ให้บริการเช็คอิน-เช็คเอาต์ได้ตลอด 24 ชั่วโมง โดยใช้บัญชี role `staff`) ได้มีการปรับเปลี่ยนสิทธิ์การเข้าถึง endpoint ที่เกี่ยวข้องดังนี้:

| Endpoint | Method | สิทธิ์เดิม (Before) | สิทธิ์ใหม่ (After) | เหตุผล |
|---|---|---|---|---|
| `/bookings/{bookingId}/assign-rooms` | `PUT` | `admin` (or owner) | `admin`, `staff` (or owner) | เพื่อให้เจ้าหน้าที่หน้าฟร้อนสามารถจัดสรรห้องอัตโนมัติตาม cluster allocator ได้ทันทีเมื่อผู้เข้าพักมาถึง |
| ~~`/front-desk/{bookingId}/check-in`~~ → `/front-desk/{bookingId}/rooms/{bookingRoomId}/check-in` (06/11/26) | `POST` | `admin` | `admin`, `staff` | REQ-031 รับเช็คอินผู้เข้าพักได้ตลอด 24 ชม. |
| ~~`/front-desk/{bookingId}/check-out`~~ → `/front-desk/{bookingId}/rooms/{bookingRoomId}/check-out` (06/11/26) | `POST` | `admin` | `admin`, `staff` | REQ-031 รับเช็คเอาต์ผู้เข้าพักและ trigger งานแม่บ้าน (housekeeping task) อัตโนมัติ |
| `/front-desk/{bookingId}/payment` | `POST` | `admin` | `admin`, `staff` | จำเป็นอย่างยิ่งในการเคลียร์ยอดค้างชำระหน้าเคาน์เตอร์ก่อนเช็คอิน หรือค่าใช้จ่ายเพิ่มเติมก่อนเช็คเอาต์ |
| `/front-desk/walk-in` | `POST` | `admin` | `admin` (คงเดิม) | การเปิดห้อง walk-in นอกระบบยังคงสงวนไว้สำหรับระดับบริหาร/Admin |
| `/front-desk/{bookingId}/mark-no-show` | `POST` | `admin` | `admin` (คงเดิม) | การตัด no-show และริบมัดจำยังคงเป็นอำนาจของ Admin |

---

## ส่วนที่ต้องอัปเดตใน `docs/api_guide.md`

### 1. หมวด `PUT /bookings/{bookingId}/assign-rooms`

**แก้ไขหัวข้อและป้ายกำกับสิทธิ์:**
```markdown
### PUT `/bookings/{bookingId}/assign-rooms` — Auto-assign rooms (Admin / Staff)

🔒 **Admin, Staff** (or booking owner)
```

### 2. หมวด Front Desk Endpoints

**แก้ไขคำนำหน้าหมวดหมู่:**
```markdown
> Endpoints in this section are restricted to **Admin** and **Staff** (front-desk operations), except `/walk-in` and `/mark-no-show` which remain strictly **Admin only**.
```

**แก้ไขป้ายกำกับสิทธิ์ของแต่ละ Endpoint:**

#### `POST /front-desk/{bookingId}/check-in`
```markdown
### POST `/front-desk/{bookingId}/check-in` — Check-in guest

🔒 **Admin, Staff**
```

#### `POST /front-desk/{bookingId}/check-out`
```markdown
### POST `/front-desk/{bookingId}/check-out` — Check-out guest

🔒 **Admin, Staff**
```

#### `POST /front-desk/{bookingId}/payment`
```markdown
### POST `/front-desk/{bookingId}/payment` — Record payment

🔒 **Admin, Staff**
```

*(หมายเหตุ: `POST /front-desk/walk-in` และ `POST /front-desk/{bookingId}/mark-no-show` ยังคงระบุ `🔒 Admin only` ตามเดิม)*


---

## API Guide Handoff - Ticket 04: Auto-assign เลขห้องล่วงหน้า 2 วันก่อน check-in (REQ-023)

## ส่วนที่เกี่ยวข้องกับเอกสาร `docs/api_guide.md`

### การเปลี่ยนแปลงในคำสั่ง Daily Room Maintenance (`app:daily-room-maintenance`)

คำสั่ง `php artisan app:daily-room-maintenance` ซึ่งทำงานตามรอบเวลาทุกวัน (Daily Schedule) ได้รับการปรับปรุงเพื่อรองรับข้อกำหนด **REQ-023** โดยมีรายละเอียดดังนี้:

#### 1. การทำงานและลำดับการจัดสรรห้องพักอัตโนมัติ (Auto-assign Pipeline)
- **ลำดับที่ 1 (Today Check-ins):** ระบบจะค้นหาและจัดสรรหมายเลขห้องพักให้กับบุ๊กกิ้งที่ยืนยันแล้ว (`paid`, `confirmed`) ซึ่งมีกำหนดการเข้าพัก **ในวันนี้ (Today)** ก่อนเสมอ
- **ลำดับที่ 2 (T-2 Check-ins):** หลังจากจัดสรรห้องพักสำหรับวันนี้เสร็จสิ้น ระบบจะดำเนินการค้นหาและจัดสรรหมายเลขห้องพักให้กับบุ๊กกิ้งที่มีกำหนดการเข้าพัก **ล่วงหน้า 2 วัน (T-2 หรือ Today + 2 วัน)**
- **การจัดสรรตามอัลกอริทึม:** ใช้ `RoomAllocator` (Hybrid+ v3 cluster algorithm) ร่วมกับการเรียงลำดับความสำคัญของบุ๊กกิ้งด้วย `BookingPriority` (Suite → X09-free → Twin → Most-rooms → Least-checkout)
- **พฤติกรรม Fail-Safe:** หากห้องพักประเภทที่ต้องการไม่เพียงพอสำหรับการจัดสรรในวัน T-2 ระบบจะไม่หยุดการทำงาน (No Crash/Throw Exception) แต่จะบันทึก Warning Log และคงสถานะ `room_id` ของห้องนั้นเป็น `null` เพื่อให้ผู้ดูแลระบบ (Admin) ตรวจสอบและจัดสรรห้องพักด้วยตนเอง

#### 2. ความสัมพันธ์กับระบบเตรียมห้องพัก (Housekeeping - `prep_checkin`)
- ห้องพักที่ได้รับการจัดสรรล่วงหน้าสำหรับวัน T-2 จะยังคงสถานะเดิม (`available` หรือ `dirty`) จนกระทั่งถึงวัน T-1 (1 วันก่อนเข้าพัก / Tomorrow)
- เมื่อถึงวัน T-1 กระบวนการ Sweep ใน `DailyRoomMaintenance` จะดึงห้องพักที่มี `room_id` แล้วและมีกำหนดเข้าพักในวันพรุ่งนี้ เพื่อปรับสถานะเป็น `prep_checkin` และสร้างงานทำความสะอาด `pre_checkin` โดยอัตโนมัติ โดยไม่เกิดงานซ้ำซ้อน

#### 3. การปรับเปลี่ยนและจัดห้องพักด้วยตนเองโดยผู้ดูแลระบบ (Manual Override)
- การทำงานอัตโนมัตินี้ไม่กระทบต่อฟังก์ชันการจัดห้องและย้ายห้องของผู้ดูแลระบบ:
  - `PUT /api/v1/bookings/{bookingId}/assign-rooms` ยังคงสามารถเรียกใช้งานเพื่อจัดห้องพักใหม่ได้
  - ~~`PUT /api/v1/bookings/{bookingId}/rooms/{bookingRoomId}` แก้ `room_id`~~ (อัปเดต 01/12/26: PUT BR **ไม่ใช่ช่องทางเปลี่ยน `room_id`** — โหมด 2 ส่ง `room_id` มาได้ `422` ชี้ไป change-room) → เปลี่ยนเลขห้องที่จัดไว้ใช้ `POST /api/v1/front-desk/{bookingId}/rooms/{bookingRoomId}/change-room` (รองรับ BR `draft`/`confirmed` ที่มีห้อง + `checked_in`)
  - ~~`POST /api/v1/frontdesk/bookings/{id}/check-in` + `assigned_rooms`~~ (อัปเดต 01/12/26: route นี้ไม่มีแล้ว) → `POST /api/v1/front-desk/{bookingId}/rooms/{bookingRoomId}/check-in` ส่ง `room_id` (nullable — ไม่ส่ง = ใช้ห้องที่ผูกไว้) เพื่อระบุ/สลับห้องตอนเช็คอินรายห้อง


---

## API Documentation Handoff — Ticket 05 (REQ-033: Check-in Evidence Upload)

> เอกสารส่วนต่อขยายสำหรับนำไปผสานเข้าสู่ `docs/api_guide.md` (เขียนแยกตามกติกาห้ามแก้ไข `docs/api_guide.md` โดยตรงใน ticket worktree)

---

## 🛎️ Front Desk Check-in Evidence Operations (REQ-033)

ระบบจัดเก็บและจัดการไฟล์หลักฐานการเข้าพักตอน check-in เช่น บัตรประชาชน (ID Card / Passport), ใบลงทะเบียนเข้าพัก (Registration Form), Guest Register (กระดาษ/ดิจิทัล), เอกสารยินยอม PDPA และเอกสารอื่นๆ โดยใช้โครงสร้าง `images` table ร่วมกับ private disk (`local` = `storage/app/private/checkin_evidences/`) และเข้าถึงไฟล์ผ่าน Signed URL อายุ 15 นาทีตามมาตรฐานความปลอดภัยของ KU HOME API

- **Model ที่ผูก:** `BookingRoom` (Polymorphic `imageable_*` ผ่าน relation `evidences()`)
- **สิทธิ์การใช้งาน (RBAC):** `admin` และ `staff` เท่านั้น (user / housekeeping ได้ 403 Forbidden)
- **สถานะห้องพักที่อนุญาต (State Guard):** `confirmed`, `checked_in`, `checked_out` (หากเป็น `draft` หรือ `no_show` จะตอบกลับ `422 Unprocessable Entity`)
- **ระยะเวลาจัดเก็บ (Retention):** 365 วัน (1 ปี) ตัดตามอายุตรง ๆ ผ่านคำสั่ง `php artisan app:cleanup-images` (รันอัตโนมัติรอบ 02:30 ทุกวัน)

---

### 1. Upload Check-in Evidence

อัปโหลดไฟล์หลักฐานการเข้าพักสำหรับห้องพักที่ระบุ (`booking_rooms.id`) ภายใต้บิลการจอง (`bookings.id`)

- **Method:** `POST`
- **URL:** `/api/v1/front-desk/{bookingId}/rooms/{bookingRoomId}/evidence`
- **Headers:**
  - `Authorization: Bearer <TOKEN>`
  - `Content-Type: multipart/form-data`
  - `Accept: application/json`
- **Roles:** `admin`, `staff`
- **Path Parameters:**
  - `bookingId` *(string, required)*: UUID ของ `bookings`
  - `bookingRoomId` *(string, required)*: UUID ของ `booking_rooms`
- **Body (Multipart Form-Data):**
  - `file` *(file, required)*: ไฟล์ภาพหรือเอกสาร (mimes: `jpeg, png, jpg, webp, pdf`, ขนาดสูงสุด 10MB = 10,240 KB)
  - `type` *(string, required)*: ประเภทของหลักฐาน ค่าที่รองรับได้แก่:
    - `id_card`: บัตรประจำตัวประชาชน หรือ Passport
    - `registration`: ใบลงทะเบียนการเข้าพัก (Registration Form)
    - `guest_register`: Guest Register
    - `pdpa`: เอกสารยินยอม PDPA
    - `other`: เอกสารอื่นๆ
  - `note` *(string, optional)*: หมายเหตุเพิ่มเติม (ความยาวไม่เกิน 1,000 ตัวอักษร)

#### Success Response (201 Created)

```json
{
  "status": "success",
  "message": "อัปโหลดหลักฐานการเข้าพักเรียบร้อยแล้ว",
  "data": {
    "id": "01a1386c-ec31-7203-8e78-dcf3bbd84a0d",
    "booking_room_id": "01a1386c-eb99-7032-9cb1-8de20df98a12",
    "type": "id_card",
    "metadata": {
      "type": "id_card",
      "note": "บัตรประชาชนนายสมชาย"
    },
    "file_name": "id_card.jpg",
    "mime_type": "image/jpeg",
    "size": 102400,
    "url": "https://ku-home.ku.ac.th/backend/api/v1/images/01a1386c-ec31-7203-8e78-dcf3bbd84a0d/file?expires=1770956400&signature=abcdef123456...",
    "created_at": "2026-10-14T03:20:00.000000Z"
  }
}
```

#### Error Responses

- **401 Unauthorized:** ไม่ได้ส่ง Token หรือ Token หมดอายุ
- **403 Forbidden:** ผู้ใช้ไม่ใช่ role `admin` หรือ `staff`
- **404 Not Found:** ไม่พบ `booking_room` ตาม UUID ที่ส่งมา หรือ `booking_room` ไม่อยู่ภายใต้ `bookingId` ที่ระบุ (หรือ UUID format ไม่ถูกต้อง)
- **422 Unprocessable Entity:** 
  - ส่งประเภทหลักฐานผิด / ไม่ได้แนบไฟล์ / ไฟล์เกิน 10MB / นามสกุลไฟล์ไม่รองรับ
  - สถานะห้องไม่อยู่ในกลุ่มที่อนุญาต (เช่น ยังเป็น `draft` หรือถูกมาร์ก `no_show`)

---

### 2. Get Check-in Evidences

ดึงรายการหลักฐานทั้งหมดของห้องพักที่ระบุ พร้อม Signed URL สดใหม่ (อายุ 15 นาที) สำหรับเปิดดูไฟล์

- **Method:** `GET`
- **URL:** `/api/v1/front-desk/{bookingId}/rooms/{bookingRoomId}/evidence`
- **Headers:**
  - `Authorization: Bearer <TOKEN>`
  - `Accept: application/json`
- **Roles:** `admin`, `staff`
- **Path Parameters:**
  - `bookingId` *(string, required)*: UUID ของ `bookings`
  - `bookingRoomId` *(string, required)*: UUID ของ `booking_rooms`

#### Success Response (200 OK)

```json
{
  "status": "success",
  "booking_room_id": "01a1386c-eb99-7032-9cb1-8de20df98a12",
  "evidences": [
    {
      "id": "01a1386c-ec31-7203-8e78-dcf3bbd84a0d",
      "type": "id_card",
      "metadata": {
        "type": "id_card",
        "note": "บัตรประชาชนนายสมชาย"
      },
      "file_name": "id_card.jpg",
      "mime_type": "image/jpeg",
      "size": 102400,
      "url": "https://ku-home.ku.ac.th/backend/api/v1/images/01a1386c-ec31-7203-8e78-dcf3bbd84a0d/file?expires=1770956400&signature=abcdef123456...",
      "created_at": "2026-10-14T03:20:00.000000Z"
    }
  ]
}
```

---

### 3. File Streaming Route

- **Method:** `GET`
- **URL:** `/api/v1/images/{image}/file?expires=...&signature=...`
- **Auth:** 🔐 (26/10/26) ต้องส่ง Sanctum Token — เฉพาะเจ้าของ booking หรือ admin (staff ไม่มีสิทธิ์เปิดไฟล์โดยตรง) + Laravel Temporary Signed URL ยืนยันอีกชั้น (มีอายุ 15 นาที) — รายละเอียดกติกาสิทธิ์ดูหัวข้อ `GET /images/{id}/file`
- **Exempt:** ยกเว้น `RequireJsonAccept` เพื่อให้ fetch รูปที่ส่ง `Accept: image/*` โหลดได้ (frontend: `fetch` + Authorization header + blob URL)


---

## 📝 API Documentation Handoff — Ticket 06 (REQ-048: Housekeeping Photos)

เอกสารส่งมอบสำหรับนำไปรวมใน `docs/api_guide.md` (ตามกติกาห้ามแตะ `docs/api_guide.md` โดยตรงใน branch ticket)

---

## 🧹 Housekeeping Task Photos API (REQ-048)

ระบบอัปโหลดและดูรูปภาพงานแม่บ้าน 4 หมวด (ก่อน/หลัง, ของที่ลืม, ความเสียหาย) พร้อมบันทึกหมายเหตุงาน จัดเก็บด้วยตาราง `images` (polymorphic morph กับ `HousekeepingTask`) บน private disk (`local`) และเปิดดูผ่าน Temporary Signed URL อายุ 15 นาที โดยมีระบบ Retention เก็บรักษา 90 วันผ่านคำสั่ง `app:cleanup-images`

---

### 1. อัปโหลดรูปภาพงานทำความสะอาด

- **Endpoint:** `POST /api/v1/dashboard/tasks/{id}/photos`
- **Auth:** `auth:sanctum`
- **Role:** `admin`, `housekeeping`
  - `housekeeping`: อัปโหลดได้เฉพาะ task ที่ตนเองได้รับมอบหมาย (`assigned_to === auth.id`) หากเป็นงานของคนอื่นหรือยังไม่มีผู้รับ จะได้ `403 Forbidden`
  - `admin`: อัปโหลดได้กับทุก task
- **Content-Type:** `multipart/form-data`
- **Headers:** `Accept: application/json`

#### Request Parameters (Form-Data)

| Field | Type | Required | Description |
|---|---|---|---|
| `category` | String | Yes | หมวดหมู่รูปภาพ: `before`, `after`, `forgotten_item`, `damage` |
| `photo` | File | Yes* | ไฟล์รูปภาพ (`image/*`, ขนาดสูงสุด 10MB) (*จำเป็นเมื่อไม่ส่ง `photos`) |
| `photos` | File[] | Yes* | อาร์เรย์ของไฟล์รูปภาพ (*จำเป็นเมื่อไม่ส่ง `photo`) |
| `notes` | String | No | ข้อความหมายเหตุงานทำความสะอาด (บันทึกลงฟิลด์ `notes` ของ task) |

#### Validation & Cap Rules

1. **Cap 5+5 ภาพ:**
   - หมวด `before` สามารถอัปโหลดได้สูงสุด **5 ภาพ** ต่อ 1 task
   - หมวด `after` สามารถอัปโหลดได้สูงสุด **5 ภาพ** ต่อ 1 task
   - หากจำนวนรูปเดิม + รูปใหม่เกิน 5 ระบบจะปฏิเสธด้วย `422 Unprocessable Entity` พร้อมข้อความแจ้งเตือน
2. **หมวด forgotten_item / damage:** ไม่ติด cap 5 ภาพ
3. **⚠️ Damage Photo Disclaimer:** รูปภาพความเสียหายเป็นหลักฐานสภาพห้องเท่านั้น **ไม่มีผลทางบัญชี** ไม่มีการสร้างรายการชำระเงินหรือบันทึกค่าเสียหายลงในระบบการเงินโดยอัตโนมัติ

#### Response `201 Created`

```json
{
  "status": "success",
  "message": "อัปโหลดรูปภาพงานทำความสะอาดเรียบร้อย",
  "photo": {
    "id": "01a1386b-dbd1-7002-8d82-631ef9f41e35",
    "task_id": "01a1386a-72ef-70aa-9a74-d2c610bca3f1",
    "category": "before",
    "original_name": "before_cleaning.jpg",
    "size": 245120,
    "mime_type": "image/jpeg",
    "url": "http://localhost:8000/api/v1/images/01a1386b-dbd1-7002-8d82-631ef9f41e35/file?expires=1791948900&signature=abc123...",
    "uploaded_by": "01a13869-7c85-7075-8eb6-a367469a924b",
    "created_at": "2026-10-14T03:20:00.000000Z"
  },
  "photos": [
    {
      "id": "01a1386b-dbd1-7002-8d82-631ef9f41e35",
      "task_id": "01a1386a-72ef-70aa-9a74-d2c610bca3f1",
      "category": "before",
      "original_name": "before_cleaning.jpg",
      "size": 245120,
      "mime_type": "image/jpeg",
      "url": "http://localhost:8000/api/v1/images/01a1386b-dbd1-7002-8d82-631ef9f41e35/file?expires=1791948900&signature=abc123...",
      "uploaded_by": "01a13869-7c85-7075-8eb6-a367469a924b",
      "created_at": "2026-10-14T03:20:00.000000Z"
    }
  ],
  "task_id": "01a1386a-72ef-70aa-9a74-d2c610bca3f1",
  "notes": "พบรอยเปื้อนบนพรม"
}
```

---

### 2. ดูรายการรูปภาพของงานทำความสะอาด

- **Endpoint:** `GET /api/v1/dashboard/tasks/{id}/photos`
- **Auth:** `auth:sanctum`
- **Role:** `admin`, `housekeeping` 🪪 + `housekeeping_head` (02/12/26 — ดูอย่างเดียวเพื่อตรวจ)
  - `housekeeping`: ดูได้เฉพาะงานที่ได้รับมอบหมาย (`assigned_to === auth.id`) หากเป็นงานของแม่บ้านคนอื่น จะได้ `403 Forbidden`
  - `housekeeping_head`: ดูได้ทุกงาน (ตรวจรับงานต้องเห็นหลักฐาน before/after — รวมถึงไฟล์รูปผ่าน `GET /images/{id}/file` · **อัปโหลดไม่ได้**)
  - `admin`: ดูได้ทุกงาน
- **Headers:** `Accept: application/json`

#### Query Parameters

| Parameter | Type | Required | Description |
|---|---|---|---|
| `category` | String | No | กรองดูเฉพาะหมวด: `before`, `after`, `forgotten_item`, `damage` |

#### Response `200 OK`

```json
{
  "status": "success",
  "task_id": "01a1386a-72ef-70aa-9a74-d2c610bca3f1",
  "notes": "พบรอยเปื้อนบนพรม",
  "total_photos": 2,
  "counts": {
    "before": 1,
    "after": 1,
    "forgotten_item": 0,
    "damage": 0
  },
  "photos": [
    {
      "id": "01a1386b-dbd1-7002-8d82-631ef9f41e35",
      "task_id": "01a1386a-72ef-70aa-9a74-d2c610bca3f1",
      "category": "before",
      "original_name": "before_cleaning.jpg",
      "size": 245120,
      "mime_type": "image/jpeg",
      "url": "http://localhost:8000/api/v1/images/01a1386b-dbd1-7002-8d82-631ef9f41e35/file?expires=1791948900&signature=abc123...",
      "uploaded_by": "01a13869-7c85-7075-8eb6-a367469a924b",
      "created_at": "2026-10-14T03:20:00.000000Z"
    },
    {
      "id": "01a1386c-7f12-7003-9112-a1b2c3d4e5f6",
      "task_id": "01a1386a-72ef-70aa-9a74-d2c610bca3f1",
      "category": "after",
      "original_name": "after_cleaning.jpg",
      "size": 268400,
      "mime_type": "image/jpeg",
      "url": "http://localhost:8000/api/v1/images/01a1386c-7f12-7003-9112-a1b2c3d4e5f6/file?expires=1791948900&signature=def456...",
      "uploaded_by": "01a13869-7c85-7075-8eb6-a367469a924b",
      "created_at": "2026-10-14T03:35:00.000000Z"
    }
  ]
}
```

---

### 3. การแสดงผลรูปภาพและความปลอดภัย (Signed URL)

- URL ของรูปภาพ (`url`) เป็น Temporary Signed Route ของ `GET /api/v1/images/{id}/file` อายุ **15 นาที**
- 🔐 (26/10/26) การเปิดไฟล์ต้องแนบ Sanctum Token ด้วย — เฉพาะแม่บ้านที่ถูก assign task (`assigned_to`) หรือ admin · frontend ใช้ `fetch` + Authorization header แล้วแปลงเป็น blob URL (`<img src>` ใส่ header ไม่ได้)
- หากลายเซ็นหมดอายุหรือถูกแก้ไข ระบบจะปฏิเสธด้วย `403 Invalid signature` · ไม่ส่ง token = `401` · ไม่ใช่เจ้าของ/admin = `403`
- การลบงานทำความสะอาด (`HousekeepingTask::delete()`) จะลบแถวรูปภาพในตาราง `images` และลบไฟล์จริงออกจาก Storage โดยอัตโนมัติ

---

### 4. นโยบายการจัดเก็บและล้างข้อมูล (Retention Policy 90 วัน)

- คำสั่ง `php artisan app:cleanup-images` (ตั้งเวลาไว้ใน `routes/console.php` ทำงานทุกวันเวลา 02:30 น.) จะทำการ:
  1. ลบไฟล์กำพร้าในโฟลเดอร์ `housekeeping` บน local disk
  2. ลบแถว `images` ที่ผูกกับ `HousekeepingTask` ที่ถูกลบไปแล้ว
  3. ลบรูปภาพงานแม่บ้านที่มีอายุเกิน **90 วัน** (ปรับแต่งได้ผ่าน ENV: `HOUSEKEEPING_PHOTO_RETENTION_DAYS`)


---

## API Documentation Handoff — Ticket 07 (REQ-051/052)
## ระบบจัดการสต็อกสินค้าและวัสดุสิ้นเปลือง (Stock Inventory & Movement Logs)

สำหรับนำไปผนวกเข้ากับ `docs/api_guide.md` โดยผู้จัดการ

---

### ภาพรวม (Overview)
- **Base URL Prefix:** `/api/v1/stock`
- **Authentication:** Bearer Token (Sanctum) ทุก endpoint
- **Role Permissions:**
  - `admin`, `staff`: สิทธิ์อ่านและเขียนเต็มรูปแบบ (CRUD + Adjust Stock)
  - `housekeeping`: สิทธิ์อ่าน (`GET /stock`, `GET /stock/movements`, `GET /stock/{id}`, `GET /stock/{id}/movements`, `GET /stock/rotating/summary`, 🏷️ `GET /stock/categories`) + 🧺 (03/12/26) `POST /stock/{id}/transfer` ได้ 4 action (`issue_to_room`, `send_laundry`, `receive_laundry`, `report_damaged` — `purchase` → 403) · CRUD/adjust ยังได้ HTTP 403 (🪪 02/12/26: head ตรวจอย่างเดียว — ไม่มีสิทธิ์ stock)
  - `user`, `guest`: ไม่มีสิทธิ์ (HTTP 403)
- **🧺 ประเภทสินค้า `kind` (03/12/26):**
  - `consumable` (default): ของสิ้นเปลือง ยอดเดียว `quantity` ปรับผ่าน adjust/update
  - `rotating`: ผ้า/ลินินหมุนเวียน มี 3 ช่อง `qty_clean` (ผ้าสะอาด) · `qty_in_room` (ใช้งานในห้อง) · `qty_laundry` (ส่งซัก) — `quantity` = ผลรวม 3 ช่อง (read-only) · `reorder_point` = par ผ้าสะอาดขั้นต่ำ · **เปลี่ยนยอดผ่าน `POST /stock/{id}/transfer` เท่านั้น** (adjust / `PUT` ที่ส่ง `quantity` → 422)
  - `kind` ตั้งได้ตอนสร้างเท่านั้น (`PUT` ส่ง `kind` → 422) · แปลงรายการเดิมใช้ `php artisan app:stock-convert-rotating`
  - ทุก stock object มี `kind`, `qty_clean`, `qty_in_room`, `qty_laundry` (consumable = 0 ทั้งสามช่อง)
- **🏷️ หมวดหมู่สินค้า (03/12/26):** หมวดเป็น master table `stock_categories` (จัดการผ่าน `/stock/categories` — ข้อ 11) · stock ผูกด้วย `stock_category_id` · ทุก stock object มี `stock_category_id` (uuid|null) และ `category` (ชื่อหมวด|null — read-only)
  - ตอนสร้าง/แก้ไข ส่ง `stock_category_id` **หรือ** `category` (ชื่อ ไม่สนตัวพิมพ์) · หมวดที่ไม่มีในระบบ / ส่งทั้งคู่แต่ไม่ตรงกัน / หมวดที่ปิดใช้งาน → `422` · ส่ง `null` = ล้างหมวด
  - ⚠️ **ชื่อหมวดใหม่ไม่ถูกสร้างอัตโนมัติแล้ว** — ต้อง `POST /stock/categories` ก่อน
- **Derived Status:** (ยอดฐาน = `quantity` สำหรับ consumable · `qty_clean` สำหรับ rotating)
  - `out`: เมื่อยอดฐาน `<= 0`
  - `low`: เมื่อยอดฐาน `<= reorder_point` (และ `> 0`)
  - `ok`: สต็อกปกติ (ยอดฐาน `> reorder_point`)
  - *หมายเหตุ:* Backend ส่ง enum สถานะ (`ok`, `low`, `out`) ให้ frontend จัดการแสดงสีแถบสถานะตาม UI Design
- **Deletion Strategy:** Soft Delete (`deleted_at`) เพื่อรักษาประวัติการเคลื่อนไหวสต๊อก (Movement Logs) ย้อนหลัง 1 ปี (365 วัน)
- **Audit & Movement Log:** ทุกครั้งที่มีการเพิ่ม/ลด `quantity` (ไม่ว่าจะผ่าน Create, Update, หรือ Adjust) ระบบจะบันทึก `stock_movements` โดยอัตโนมัติ

---

### Endpoint Reference

#### 1. รายการสต็อกสินค้า (List Stock Items)
`GET /api/v1/stock`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`
- **Query Parameters:**
  - `search` (string, optional): ค้นหาชื่อสินค้า, รหัสสินค้า, หรือหมายเหตุ
  - `category` (string, optional): กรองด้วยชื่อหมวด (ไม่สนตัวพิมพ์) เช่น `Guest Amenities` · `all`/`ทั้งหมด` = ไม่กรอง · ชื่อที่ไม่มี = ผลว่าง
  - `category_id` (uuid, optional): 🏷️ กรองด้วย id หมวด (ไม่ใช่ uuid → 422)
  - `status` (string, optional): กรองตามสถานะ derived (`ok`, `low`, `out`) — rotating เทียบจาก `qty_clean`
  - `kind` (string, optional): 🧺 `consumable` | `rotating`
- **Response (200 OK):**
```json
{
  "status": "success",
  "data": [
    {
      "id": "019266e7-...",
      "item_code": "SKU-WATER-01",
      "item_name": "น้ำดื่ม 500ml",
      "stock_category_id": "01936f1a-...",
      "category": "Guest Amenities",
      "kind": "consumable",
      "quantity": 150,
      "qty_clean": 0,
      "qty_in_room": 0,
      "qty_laundry": 0,
      "unit": "ขวด",
      "reorder_point": 50,
      "status": "ok",
      "notes": "สต็อกชั้น 1",
      "created_at": "2026-10-14T03:00:00.000000Z",
      "updated_at": "2026-10-14T03:00:00.000000Z"
    }
  ]
}
```

#### 2. ดูรายละเอียดสต็อกสินค้า (Show Stock Item)
`GET /api/v1/stock/{id}`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`
- **Response (200 OK):**
```json
{
  "status": "success",
  "data": {
    "id": "019266e7-...",
    "item_code": "SKU-WATER-01",
    "item_name": "น้ำดื่ม 500ml",
    "category": "Guest Amenities",
    "quantity": 150,
    "unit": "ขวด",
    "reorder_point": 50,
    "status": "ok",
    "notes": null,
    "created_at": "2026-10-14T03:00:00.000000Z",
    "updated_at": "2026-10-14T03:00:00.000000Z"
  }
}
```

#### 3. เพิ่มรายการสินค้าในคลัง (Create Stock Item)
`POST /api/v1/stock`
- **Role:** `admin`, `staff`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`, `Content-Type: application/json`
- **Request Body:**
```json
{
  "item_code": "SKU-SOAP-01",
  "item_name": "สบู่เหลวอาบน้ำ",
  "stock_category_id": "01936f1a-...",
  "quantity": 100,
  "unit": "ขวด",
  "reorder_point": 30,
  "notes": "ยี่ห้อ KU Fresh",
  "reason": "เปิดคลังรอบใหม่"
}
```
- 🏷️ **หมวด:** ส่ง `stock_category_id` หรือ `"category": "Guest Amenities"` (ชื่อหมวดที่มีอยู่แล้ว) อย่างใดอย่างหนึ่ง · ไม่ส่ง = ไม่มีหมวด
- 🧺 **ผ้าหมุนเวียน:** ส่ง `"kind": "rotating"` → `quantity` เริ่มต้นทั้งหมดลง `qty_clean` (movement เริ่มต้นมี `to_bucket: "clean"`) · ไม่ส่ง `kind` = `consumable`
- **Response (201 Created):**
```json
{
  "status": "success",
  "message": "เพิ่มรายการสินค้าในคลังเรียบร้อยแล้ว",
  "data": {
    "id": "019266e8-...",
    "item_code": "SKU-SOAP-01",
    "item_name": "สบู่เหลวอาบน้ำ",
    "category": "Guest Amenities",
    "quantity": 100,
    "unit": "ขวด",
    "reorder_point": 30,
    "status": "ok",
    "notes": "ยี่ห้อ KU Fresh",
    "created_at": "2026-10-14T03:10:00.000000Z",
    "updated_at": "2026-10-14T03:10:00.000000Z"
  }
}
```

#### 4. แก้ไขข้อมูลสินค้า (Update Stock Item)
`PUT /api/v1/stock/{id}`
- **Role:** `admin`, `staff`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`, `Content-Type: application/json`
- **Request Body:**
```json
{
  "item_name": "สบู่เหลวอาบน้ำ (สูตรอ่อนโยน)",
  "reorder_point": 40,
  "quantity": 120,
  "reason": "นับสต็อกประจำสัปดาห์พบส่วนเกิน"
}
```
- **Response (200 OK):**
```json
{
  "status": "success",
  "message": "อัปเดตข้อมูลสินค้าในคลังเรียบร้อยแล้ว",
  "data": { ... }
}
```

#### 5. ปรับปรุงจำนวนสต็อก / เบิก-จ่าย / รับเข้า (Adjust Stock Quantity)
`POST /api/v1/stock/{id}/adjust`
- **Role:** `admin`, `staff`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`, `Content-Type: application/json`
- **Request Body (ระบุ delta หรือ quantity อย่างใดอย่างหนึ่ง):**
```json
{
  "delta": -5,
  "reason": "เบิกใส่ห้องพัก",
  "housekeeping_task_id": "019266e9-...",
  "notes": "ห้อง 204"
}
```
- **Response (200 OK):**
```json
{
  "status": "success",
  "message": "ปรับปรุงจำนวนสต็อกสินค้าเรียบร้อยแล้ว",
  "data": {
    "id": "...",
    "quantity": 95,
    "status": "ok",
    ...
  },
  "movement": {
    "id": "019266ea-...",
    "stock_inventory_id": "...",
    "delta": -5,
    "quantity_before": 100,
    "quantity_after": 95,
    "reason": "เบิกใส่ห้องพัก",
    "housekeeping_task_id": "019266e9-...",
    "user_id": "...",
    "notes": "ห้อง 204",
    "created_at": "2026-10-14T03:15:00.000000Z"
  }
}
```

#### 6. ลบรายการสินค้า (Delete Stock Item)
`DELETE /api/v1/stock/{id}`
- **Role:** `admin`, `staff`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`
- **Response (200 OK):**
```json
{
  "status": "success",
  "message": "ลบรายการสินค้าในคลังเรียบร้อยแล้ว"
}
```

#### 7. ดูประวัติการเคลื่อนไหวสต๊อก (List Stock Movements)
`GET /api/v1/stock/{id}/movements`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`
- **Query Parameters (02/12/26 — optional ทั้งหมด):** `date_from`, `date_to`, `type`, `reason`, `user_id`, `housekeeping_task_id`, `sort` — ความหมายเดียวกับข้อ 8
- ไม่ paginate (คืนทุก movement ที่ผ่าน filter) · แนบ `summary` เหมือนข้อ 8
- **Response (200 OK):**
```json
{
  "status": "success",
  "data": [
    {
      "id": "019266ea-...",
      "stock_inventory_id": "...",
      "delta": -5,
      "quantity_before": 100,
      "quantity_after": 95,
      "reason": "เบิกใส่ห้องพัก",
      "housekeeping_task_id": "019266e9-...",
      "user_id": "...",
      "notes": "ห้อง 204",
      "created_at": "2026-10-14T03:15:00.000000Z",
      "user": { ... },
      "housekeeping_task": { ... }
    }
  ],
  "summary": { "count": 1, "received": 0, "issued": 5, "net": -5 }
}
```

#### 8. ประวัติการเคลื่อนไหวสต๊อกทุกรายการ — สำหรับ Dashboard (02/12/26)
`GET /api/v1/stock/movements`
- **Role:** `admin`, `staff`, `housekeeping`
- **Headers:** `Accept: application/json`, `Authorization: Bearer <token>`
- **Query Parameters (optional ทั้งหมด):**

| Param | ชนิด | ความหมาย |
|---|---|---|
| `date_from` | date | ตั้งแต่ต้นวัน (ตาม `created_at`) |
| `date_to` | date, ≥ `date_from` | ถึงสิ้นวัน |
| `type` | `in` \| `out` | `in` = รับเข้า (delta > 0) · `out` = เบิกออก (delta < 0) |
| `reason` | string | เหตุผลแบบตรงตัว (exact) |
| `user_id` | uuid | ผู้ทำรายการ |
| `housekeeping_task_id` | uuid | งานแม่บ้านที่ผูก |
| `stock_inventory_id` | uuid | สินค้ารายการเดียว |
| `category` | string | ชื่อหมวดสินค้า ไม่สนตัวพิมพ์ (`all`/`ทั้งหมด` = ไม่กรอง) |
| `category_id` | uuid | 🏷️ id หมวดสินค้า (03/12/26) |
| `search` | string | ค้นบางส่วนใน ชื่อสินค้า · รหัสสินค้า · reason · notes |
| `sort` | `asc` \| `desc` | ตามเวลา (default `desc` ใหม่ → เก่า) |
| `per_page` | 1–100 | default 20 |
| `page` | ≥ 1 | |

- รวม movement ของสินค้าที่ถูก soft delete ด้วย (audit trail)
- `summary` คำนวณจาก**ทั้งชุดที่ผ่าน filter** ไม่ใช่เฉพาะหน้าปัจจุบัน · `issued` เป็นค่าบวก · `net = received − issued`
- filter ไม่ถูกต้อง → `422`
- **Response (200 OK):**
```json
{
  "status": "success",
  "data": [
    {
      "id": "019266ea-...",
      "stock_inventory_id": "...",
      "delta": -5,
      "quantity_before": 100,
      "quantity_after": 95,
      "reason": "used",
      "housekeeping_task_id": null,
      "user_id": "...",
      "notes": "ห้อง 204",
      "created_at": "2026-11-20T04:00:00.000000Z",
      "stock_inventory": { "id": "...", "item_code": "SKU-SOAP", "item_name": "สบู่เหลว", "category": "Guest Amenities", ... },
      "user": { ... },
      "housekeeping_task": null
    }
  ],
  "summary": { "count": 5, "received": 150, "issued": 35, "net": 115 },
  "pagination": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 5 }
}
```

---

#### 9. 🧺 ย้ายผ้าระหว่างช่อง (Transfer Rotating Stock) — 03/12/26
`POST /api/v1/stock/{id}/transfer`
- **Role:** `admin`, `staff` (ทุก action) · `housekeeping` (ยกเว้น `purchase` → 403)
- **ใช้ได้เฉพาะ `kind = rotating`** — consumable → 422
- **Request Body:**
```json
{ "action": "receive_laundry", "qty": 40, "damaged_qty": 2, "notes": "ร้านซักรอบเช้า" }
```

| `action` | ผลต่อช่อง | `delta` ใน movement |
|---|---|---|
| `issue_to_room` | `qty_clean` −qty → `qty_in_room` +qty | `0` |
| `send_laundry` | `qty_in_room` −qty → `qty_laundry` +qty | `0` |
| `receive_laundry` | `qty_laundry` −(qty + damaged_qty) · `qty_clean` +qty · ผ้าเสียตัดออก | `−damaged_qty` |
| `report_damaged` | ช่อง `from` (`clean`\|`in_room`\|`laundry` — **required**) −qty → ตัดออกทันที | `−qty` |
| `purchase` | `qty_clean` +qty | `+qty` |

- `qty` integer ≥ 1 (required) · `damaged_qty` integer ≥ 0 ใช้ได้เฉพาะ `receive_laundry` (action อื่นส่งค่า > 0 → 422) · `notes` optional
- ยอดในช่องต้นทางไม่พอ → **422** (ไม่มีการเปลี่ยนแปลงใด) · ทำใน transaction + lock row
- **Movement:** 1 request = 1 row · `action`, `from_bucket`, `to_bucket` (`null` = นอกระบบ), `qty` (จำนวนที่ action ย้าย — สำหรับ receive คือจำนวนที่กลับเข้า clean) · `reason` = ชื่อ action · `delta`/`quantity_before`/`quantity_after` = การเปลี่ยนของ**ยอดรวม** (transfer ภายในจึง `delta = 0` และไม่ถูกนับใน `summary.received/issued` ของ movements)
- **Response (200 OK):**
```json
{
  "status": "success",
  "message": "ย้ายสต๊อกเรียบร้อยแล้ว",
  "data": { "id": "...", "kind": "rotating", "quantity": 58, "qty_clean": 50, "qty_in_room": 0, "qty_laundry": 8, "reorder_point": 20, "status": "ok", "...": "..." },
  "stock": { "...": "เหมือน data" },
  "movement": {
    "id": "...", "stock_inventory_id": "...", "action": "receive_laundry",
    "from_bucket": "laundry", "to_bucket": "clean", "qty": 40,
    "delta": -2, "quantity_before": 60, "quantity_after": 58,
    "reason": "receive_laundry", "notes": "ร้านซักรอบเช้า", "user_id": "...", "created_at": "..."
  }
}
```

#### 10. 🧺 สรุปยอด flow ผ้าหมุนเวียน (Rotating Summary) — 03/12/26
`GET /api/v1/stock/rotating/summary?days=30`
- **Role:** `admin`, `staff`, `housekeeping`
- **Query:** `days` integer 1–365 (default 30) — นอกช่วง → 422
- **Response (200 OK):**
```json
{
  "status": "success",
  "data": { "clean": 380, "in_room": 360, "laundry": 205, "days": 30, "received": 1240, "purchased": 50, "cut_out": 18 }
}
```
- `clean` / `in_room` / `laundry` = ผลรวมของรายการ rotating **ที่ยังไม่ถูกลบ** (ยอด ณ ตอนนี้)
- `received` = Σ`qty` ของ `receive_laundry` · `purchased` = Σ`qty` ของ `purchase` · `cut_out` = ผ้าที่ตัดออกจาก `report_damaged` + `damaged_qty` ของ `receive_laundry` — ในช่วง `days` วันล่าสุด
- ยอดไหล (`received`/`purchased`/`cut_out`) **คิดจาก movement log ล้วน** → นับ movement ของรายการที่ถูก soft delete ไปแล้วด้วย (เหตุการณ์ที่เกิดขึ้นจริงในช่วงนั้น)

---

#### 11. 🏷️ หมวดหมู่สินค้า (Stock Categories) — 03/12/26

| Method | Path | Role | หมายเหตุ |
|---|---|---|---|
| GET | `/api/v1/stock/categories` | `admin`, `staff`, `housekeeping` | เรียง `sort_order` แล้ว `name` · `?active=1` เฉพาะที่เปิด / `?active=0` เฉพาะที่ปิด · `items_count` = จำนวน stock ที่ยังไม่ถูกลบ |
| POST | `/api/v1/stock/categories` | `admin`, `staff` | body `{ "name": "Linen and Bedding", "sort_order": 1 }` → `201` |
| PUT | `/api/v1/stock/categories/{id}` | `admin`, `staff` | แก้ `name` / `sort_order` — ชื่อใหม่มีผลกับทุกรายการทันที · ส่ง `is_active` → `422` (ใช้ toggle) |
| PATCH | `/api/v1/stock/categories/{id}/toggle` | `admin`, `staff` | สลับ `is_active` — รายการที่อยู่ในหมวดอยู่แล้วคงหมวดไว้ แต่เลือกหมวดที่ปิดให้รายการอื่นไม่ได้ |
| DELETE | `/api/v1/stock/categories/{id}` | `admin`, `staff` | ลบได้เฉพาะหมวดที่**ไม่มี stock อ้างอิง (รวมรายการที่ถูกลบแล้ว)** ไม่งั้น `422` → ให้ปิดใช้งานแทน |

- **Validation `name`:** required (POST) · string ≤ 100 · **ห้ามซ้ำแบบไม่สนตัวพิมพ์** (`Linen` = `linen`) · ห้ามใช้ `all` / `ทั้งหมด` (คำสงวนของ filter) · `sort_order` integer ≥ 0 (default 0)
- **Response (201 / 200):**
```json
{
  "status": "success",
  "message": "เพิ่มหมวดหมู่สินค้าเรียบร้อยแล้ว",
  "data": {
    "id": "01936f1a-...",
    "name": "Linen and Bedding",
    "sort_order": 1,
    "is_active": true,
    "items_count": 0,
    "created_at": "2026-12-03T03:00:00.000000Z",
    "updated_at": "2026-12-03T03:00:00.000000Z"
  }
}
```
- `GET` คืน `data` (และ `categories`) เป็น array ของ object ด้านบน

### Command: แปลงรายการเดิมเป็นผ้าหมุนเวียน (03/12/26)
`php artisan app:stock-convert-rotating {items*} {--dry-run}`
- `items` = `item_code` หรือ UUID (หลายรายการได้) · แปลง `consumable → rotating` โดยยอด `quantity` เดิมทั้งหมดลง `qty_clean`
- บันทึก movement `action = convert` (`delta = 0`, `qty` = ยอดที่ย้าย) · รายการที่เป็น rotating อยู่แล้ว / หาไม่เจอ / ถูกลบแล้ว → ข้าม
- รันมือครั้งเดียวโดย admin บน server (ไม่ได้ schedule) — API ห้ามเปลี่ยน `kind`

### Scheduled Command: Cleanup Stock Movements
`php artisan app:cleanup-stock-movements {--dry-run}`
- รันอัตโนมัติทุกวันเวลา 03:00 น. (`dailyAt('03:00')`)
- ลบประวัติ `stock_movements` ที่มีอายุเกิน `STOCK_MOVEMENT_RETENTION_DAYS` (default 365 วัน)
- ตัวเลือก `--dry-run` สำหรับการนับจำนวนโดยไม่ลบจริง


---

## API Documentation Handoff — Ticket 08/09: 🌙 Pricing Tier v2 — กติกาเลือกเรท 2 เส้นทาง + สูตรรายเดือน (REQ-004/015/016) — 22/10/26

> implement ตาม Resolution ของ [ticket 08](../wayfinder/srs-v2-gap-closure/tickets/08-pricing-tier-grilling.md) + มติ owner 2026-10-22 (เอกสารหลักเกณฑ์ราคาของโรงแรม) · chokepoint เดียว = `DiscountService::reprice()` · chokepoint guard = `BookingRule::guardMonthlyNights()` ใน Form Requests ทั้ง 4

### 🌙 กติกาเลือกเรท (สรุปสำหรับ frontend)

ตัวแปร: **x** = จำนวนคืนของแต่ละ booking_room (คืนเต็ม) · ประตูเขตรายเดือน = `booking.block_min_nights` = **20 คืน** (เดิม 21)

**เส้นทาง user จองเอง (role ผู้ล็อกอิน ≠ admin):**
- x < 20 คืน → ราคาเส้นตรง `x × daily` (ku_member → `daily_ku` อัตโนมัติ)
- ห้องไหน **x ≥ 20 คืน → 422 reject ทั้งบิล** — การจองรายเดือน/จองเหมาเป็นเขตบริการของ admin · guard ครอบทุก write path: create (`POST /bookings`), เพิ่มห้อง (`POST /bookings/{id}/rooms`), แก้รายห้อง (`PUT .../rooms/{bookingRoomId}`), batch edit (`PUT .../rooms`) · guard ตรวจเฉพาะ payload ที่แตะวันที่ (แก้ addon/guests อย่างเดียวไม่โดน)
- ≥ 5 ห้อง → 422 ผ่าน cap เดิม (`max_rooms_per_booking` = 4)

**เส้นทาง admin (จองแทน/เฮดเปล่า/org booking):**
- **ห้อง x ≥ 20 คืน → สูตรรายเดือน** `room_amount = intdiv(x × month_rate ÷ 30, 1)` หรือ `intdiv(x × month_rate, 30)` — เดือนเต็ม (30 วัน) + เศษคิดรายวันแบบเดือน (`month ÷ 30`) ตามเอกสารโรงแรม · สูตร monotonic ทุกคืน (ไม่มี cliff)
- 🗓️ **(06/11/26) เพดานบนของเขตรายเดือน: ห้อง x > 90 คืน → 422 reject ทุก role รวม admin** — จองรายเดือน/จองเหมายาวสุด 90 วัน (`booking.monthly_max_nights` / env `BOOKING_MONTHLY_MAX_NIGHTS`, default 90) เกินให้แบ่งเป็นหลาย booking · บิลสั้น < 20 คืนไม่เกี่ยว · guard ครอบ 4 write paths เดียวกับเขต non-admin (สร้าง/เพิ่มห้อง/แก้รายห้อง/batch edit)
- ห้อง x < 20 คืน → เส้นตรงตาม**ชั้นจำนวนห้องของบิล**: ≥10 ห้อง → `group min_10_rooms` · ≥5 → `min_5_rooms` · ต่ำกว่า → เรทรายวัน effective ของเจ้าของบิล (`daily_ku` ถ้าเป้าเป็น ku_member, org booking userless → `daily`)
- **ไม่มีแถว `month` (หรือ inactive)** → fallback ราคาเส้นตรงรายวัน (ชั้นจำนวนห้องยังทำงาน) — มติ owner 2026-10-22
- `set_room_price` (โค้ดราคาสัญญา) ชนะเด็ดขาดข้ามสูตรรายเดือน: net = `set_price × x` ตรง ๆ (ไม่ขยับราคาขึ้น)
- ส่วนลด `percent`/`fixed` คิดจาก**ยอด prorate แล้ว** (ฐานส่วนลด = room_amount ใหม่)

**บิลที่เกิดจากเส้นทาง admin (`source='admin'` หรือ userless/org) คง pricing ของ admin ตลอดอายุบิล** แม้เจ้าของ (non-admin) จะมาแก้ addon/guests ทีหลัง — กันราคาเด้งขึ้นเงียบ ๆ (การ spoof `source='admin'` ไม่มีประโยชน์ — guard 422 คืน/จำนวนห้องตัดสินจาก sanctum role เสมอ)

### ตารางตัวอย่าง (Deluxe: daily 1,200 · daily_ku 1,000 · group 900/750 · month 18,000 → 600/วัน)

| เคส | คำนวณ | ยอดค่าห้อง |
|---|---|---|
| user จองเอง 19 คืน | daily เส้นตรง | 19 × 1,200 = **22,800** |
| user จองเอง 25 / 45 คืน | ห้อง x ≥ 20 → **422** | — |
| admin 1 ห้อง 45 คืน | intdiv(45 × 18,000, 30) = 18,000 + 15×600 | **27,000** |
| admin 1 ห้อง 25 คืน | intdiv(25 × 18,000, 30) | **15,000** |
| admin 1 ห้อง 50 คืน | intdiv(50 × 18,000, 30) | **30,000** (เรียบ ไม่มี cliff) |
| admin 1 ห้อง 19 คืน | ต่ำกว่าประตู → daily | 19 × 1,200 = **22,800** |
| admin 6 ห้อง 3 คืน | group min_5 | ห้องละ 900 × 3 = **2,700** |
| admin 11 ห้อง 3 คืน | group min_10 | ห้องละ 750 × 3 = **2,250** |
| admin 45 คืน + set_room_price 500 | ชนะข้ามสูตร | 500 × 45 = **22,500** |
| admin 45 คืน (เรท month ยังไม่ตั้ง) | fallback daily | 45 × 1,200 = **54,000** |

### การเปลี่ยนแปลง wire format

- `RoomType::rates` object (room-types, availability, calendar ทุก endpoint) เพิ่ม key ใหม่: **`monthly_per_day`** = `intdiv(monthly, 30)` (0 เมื่อไม่มีเรทเดือน) — frontend ใช้คำนวณยอดก่อนส่งจากแหล่งเดียวกับ server
- 422 message ตัวอย่าง: `"การจองตั้งแต่ 20 คืนขึ้นไป (จองรายเดือน/จองเหมา — ห้องนี้ 45 คืน) เป็นเขตบริการของผู้ดูแลระบบ กรุณาติดต่อผู้ดูแล"`
- 422 message ตัวอย่าง (เพดาน 90 คืน — 06/11/26): `"การจองรายเดือน/จองเหมา สามารถจองได้สูงสุด 90 คืน (ห้องนี้ 91 คืน) หากต้องการพักนานกว่านี้ กรุณาแบ่งการจองหรือติดต่อผู้ดูแล"`
- `stay_type` derived: `block` เริ่มที่ 20 คืน (เดิม 21) — `monthly` คง 30 คืน

### ⚠️ Finding (บั๊กเดิม พบตอน implement — รอ owner ตัดสิน)

บิล admin/userless (`user_id = null`) ที่ใส่ `discount_code` ตอน create จะโดน **500** — `discount_redemptions.user_id` เป็น NOT NULL แต่บิลไม่มีเจ้าของ (โค้ดเดิมก่อน ticket 09 ก็เป็นแบบนี้ แค่ไม่เคยมีเคสทดสอบ) · ทางเลือก: 422 reject "โค้ดส่วนลดต้องมี user เจ้าของบิล" หรือทำ column nullable + ข้ามโควตา per-user — **ยังไม่แก้ใน ticket นี้** (out of scope)

> ✅ **RESOLVED (30/11/26 — owner เลือก "ให้ใช้โค้ดได้"):** migration `2026_11_30_100000_make_discount_redemptions_user_id_nullable` → บิล userless (walk-in โหมด B / บิลหน่วยงาน) ใส่โค้ดได้ทั้ง 3 ทาง (`PUT /bookings/{id}/discount-code`, `PUT /bookings/{id}`, `POST /bookings` + `discount_code`) · slot เก็บ `user_id = null` · **นับโควตารวม `max_uses` ตามปกติ · ข้าม `max_uses_per_user`** (ไม่มีเจ้าของให้นับ — บิล userless แต่ละใบไม่แชร์โควตาต่อคนกัน) · patch note `docs/api_patches/2026-11-30-discount-userless-fixed-min.md`

---

*Last updated: 2026-12-01 · KU HOME API v1*