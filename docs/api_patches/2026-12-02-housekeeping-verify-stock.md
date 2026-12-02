# 📢 API Patch Notes (Frontend) — 🪪 ตรวจรับงานแม่บ้าน + 📦 Stock movements (2026-12-02)

> **สำหรับ:** ทีม Frontend (`ku-home`)
> **ครอบคลุม commits:** `2df47f5` (drop `max_stock`) · `9cd01be` + `78c0a83` (housekeeping verification + role `housekeeping_head`) · `6caf256` (`GET /stock/movements`)
> **รายละเอียดเต็ม:** `docs/api_guide.md` หัวข้อ "Dashboard / Housekeeping" และ "Stock Inventories"

---

## ⚡ TL;DR — FE ต้องทำอะไร

| # | หัวข้อ | ประเภท | ผลกระทบ / สิ่งที่ FE ต้องทำ |
|---|---|---|---|
| 1 | 🔴 **`PATCH /dashboard/tasks/{id}/status` ไม่รับ `done` แล้ว** | **Breaking** | ปุ่ม "เสร็จงาน" ของแม่บ้านต้องส่ง `status: "pending_verification"` แทน `done` · ส่ง `done` → `422` |
| 2 | 🔴 **ห้องกลับเป็น `available` ตอนตรวจรับผ่านเท่านั้น** | **Breaking (behavior)** | แม่บ้านส่งตรวจแล้วห้องยังไม่ว่าง · ถ้าหน้า board/รายการงานเคยคาดว่าห้องว่างทันทีหลังแม่บ้านกดเสร็จ ต้องแก้ |
| 3 | 🟡 **`task_status` มีค่าใหม่ 2 ค่า** | Enum | `pending_verification` (รอตรวจ) · `rejected` (ถูกตีกลับ) — badge/filter/ตัวกรองสถานะต้องรองรับ |
| 4 | 🟢 **endpoint ใหม่ `POST /dashboard/tasks/{id}/verify` และ `.../reject`** | Feature | หน้าหัวหน้าแม่บ้าน / admin / staff ใช้ตรวจรับหรือตีกลับงาน |
| 5 | 🟢 **Task object มี field เพิ่ม** | Additive | `verified_by`, `verified_at`, `verification_note` (nullable ทั้งหมด) |
| 6 | 🟢 **role ใหม่ `housekeeping_head`** | Feature | ทำได้แค่ดูรายการงาน, ตรวจรับ/ตีกลับ และดูรูปหลักฐาน — เมนูอื่นต้องซ่อน (ดูตารางสิทธิ์) |
| 7 | 🟡 **Stock: ตัด field `max_stock`** | Response shape | `max_stock` หายจาก stock object ทุก endpoint · ฟอร์ม create/update เอาช่องนี้ออก (ถ้าส่งมาจะถูกเพิกเฉย ไม่ error) |
| 8 | 🟢 **endpoint ใหม่ `GET /stock/movements`** | Feature | ประวัติเข้า-ออกสต๊อกทุกรายการ + filter + pagination + `summary` สำหรับหน้า dashboard |
| 9 | 🟢 **`GET /stock/{id}/movements` รับ filter + มี `summary`** | Additive | backward compatible — ไม่ paginate เหมือนเดิม |

---

## 🪪 1. Housekeeping verification flow

### State machine ใหม่

```
unassigned → accepted → in_progress → pending_verification ─┬─ verify → done (terminal)
                                                            └─ reject → rejected → accepted / in_progress (แม่บ้านรับกลับเอง)
```

- ข้ามขั้นได้: `unassigned → in_progress` และ `accepted → pending_verification`
- `done` เข้าได้**จาก `pending_verification` ผ่าน `POST .../verify` เท่านั้น**
- `completed_at` ถูกบันทึกตอนแม่บ้านส่งตรวจ (`pending_verification`)
- ส่งตรวจซ้ำหลังโดนตีกลับ → `verified_by` / `verified_at` / `verification_note` ถูกล้างอัตโนมัติ
- งาน `pending_verification` / `rejected` ยังนับเป็นงาน active ของห้อง (สร้างงานซ้ำในห้องเดียวกันไม่ได้)

### Flow ฝั่ง UI

1. **แม่บ้าน** กดเสร็จงาน → `PATCH /dashboard/tasks/{id}/status` body `{ "status": "pending_verification", "cleaning_check_1": true, ... }`
2. **หัวหน้าแม่บ้าน / admin / staff** ตรวจ:
   - ผ่าน → `POST /dashboard/tasks/{id}/verify` (ไม่มี body) → งาน `done` + ห้อง `checkout_makeup` | `dirty` | `prep_checkin` → `available` (ห้อง `occupied` ไม่เปลี่ยน)
   - ไม่ผ่าน → `POST /dashboard/tasks/{id}/reject` body `{ "verification_note": "ห้องน้ำยังไม่สะอาด" }` → งาน `rejected` ห้องคงสถานะเดิม
3. งาน `rejected` → แม่บ้านคนเดิมรับกลับเองผ่าน `POST .../accept` หรือ `PATCH .../status` `in_progress` → แก้ → ส่งตรวจใหม่ · admin re-assign ได้ผ่าน `PUT .../assign`

### `POST /dashboard/tasks/{id}/verify`

- **Role:** `admin`, `staff`, `housekeeping_head` (`housekeeping` → `403`)
- **Response 200:**
```json
{
  "status": "success",
  "message": "ตรวจรับงานเรียบร้อยแล้ว ห้องพร้อมให้บริการ",
  "task": { "...": "task object", "task_status": "done", "verified_by": "<uuid>", "verified_at": "2026-12-02 14:10" },
  "new_room_status": "available"
}
```
> ถ้าห้องไม่ได้เปลี่ยนเป็น `available` (เช่น `occupied`) ข้อความจะเป็น `"ตรวจรับงานเรียบร้อยแล้ว"`

### `POST /dashboard/tasks/{id}/reject`

- **Role:** `admin`, `staff`, `housekeeping_head`
- **Body:** `verification_note` — **required**, string, ≤ 1000 ตัวอักษร
- **Response 200:** `message: "ตีกลับงานเรียบร้อยแล้ว รอแม่บ้านแก้ไขและส่งตรวจใหม่"` + `task` (`task_status: "rejected"`) + `new_room_status`

### Error ของทั้งสอง endpoint

| Code | เมื่อไร |
|---|---|
| `403` | role ไม่มีสิทธิ์ |
| `404` | ไม่พบงาน — `"ไม่พบงานที่ระบุในระบบ"` |
| `422` | งานไม่ได้อยู่ใน `pending_verification` — `"Invalid task status transition from 'x' to 'y'."` · หรือ reject โดยไม่ส่ง `verification_note` |

### Task object — field ใหม่

```json
{
  "task_status": "pending_verification",
  "completed_at": "2026-12-02 13:55",
  "verified_by": null,
  "verified_at": null,
  "verification_note": null
}
```

`task_status` = `unassigned` | `accepted` | `in_progress` | `pending_verification` | `rejected` | `done`

---

## 👤 2. Role ใหม่ `housekeeping_head` (หัวหน้าแม่บ้าน)

หัวหน้าแม่บ้าน**ตรวจรับงานได้อย่างเดียว** — ไม่รับงาน ไม่ assign ไม่ดูรายงาน ไม่เข้า stock

| Endpoint | `admin` | `staff` | `housekeeping` | `housekeeping_head` |
|---|:-:|:-:|:-:|:-:|
| `GET /dashboard/tasks` | ✅ | ❌ | ❌ | ✅ 🆕 |
| `POST /dashboard/tasks` · `PUT .../assign` | ✅ | ❌ | ❌ | ❌ |
| `GET .../unassigned` · `POST .../accept` · `PATCH .../status` · `POST .../photos` | ✅ | ❌ | ✅ (งานตัวเอง) | ❌ |
| `GET /dashboard/tasks/{id}/photos` + `GET /images/{id}/file` (รูปงานแม่บ้าน) | ✅ | ❌ | ✅ (งานตัวเอง) | ✅ 🆕 ทุกงาน |
| `POST .../verify` · `POST .../reject` 🆕 | ✅ | ✅ | ❌ | ✅ |
| รายงาน `housekeeping` / `housekeeping-v2` | ✅ | ✅ | ✅ | ❌ |
| `GET /stock*` | ✅ | ✅ | ✅ | ❌ |

- ใช้ `role` ใน `GET /me` เพื่อแสดง/ซ่อนเมนู · admin สร้าง user role นี้ได้ผ่าน `POST /users` / `PUT /users/{id}` (`role: "housekeeping_head"`)
- Seed account (dev): `housekeeping_head@kuhome.com`

---

## 📦 3. Stock

### 3.1 ตัด `max_stock` (`2df47f5`)

- `max_stock` หายจาก response ของ `GET /stock`, `GET /stock/{id}`, `POST /stock`, `PUT /stock/{id}`
- request ที่ยังส่ง `max_stock` มา → ไม่ error แต่ไม่ถูกบันทึก — ควรเอาช่องนี้ออกจากฟอร์ม
- `reorder_point` และ `status` (derived) คงเดิม

### 3.2 `GET /stock/movements` — ประวัติทุกรายการ (ใหม่)

- **Role:** `admin`, `staff`, `housekeeping`
- **Query (optional ทั้งหมด):**

| Param | ชนิด | ความหมาย |
|---|---|---|
| `date_from` / `date_to` | date (`date_to` ≥ `date_from`) | ช่วงวันตาม `created_at` (ต้นวัน → สิ้นวัน) |
| `type` | `in` \| `out` | รับเข้า (delta > 0) / เบิกออก (delta < 0) |
| `reason` | string | ตรงตัว (exact) |
| `user_id` | uuid | ผู้ทำรายการ |
| `housekeeping_task_id` | uuid | งานแม่บ้านที่ผูก |
| `stock_inventory_id` | uuid | สินค้ารายการเดียว |
| `category` | string | หมวดสินค้า (`all` / `ทั้งหมด` = ไม่กรอง) |
| `search` | string | ค้นบางส่วนใน ชื่อสินค้า · รหัสสินค้า · reason · notes |
| `sort` | `asc` \| `desc` | default `desc` (ใหม่ → เก่า) |
| `per_page` | 1–100 | default 20 |
| `page` | ≥ 1 | |

- **Response 200:**
```json
{
  "status": "success",
  "data": [
    {
      "id": "...", "stock_inventory_id": "...", "delta": -5,
      "quantity_before": 100, "quantity_after": 95,
      "reason": "used", "housekeeping_task_id": null, "user_id": "...",
      "notes": "ห้อง 204", "created_at": "2026-11-20T04:00:00.000000Z",
      "stock_inventory": { "id": "...", "item_code": "SKU-SOAP", "item_name": "สบู่เหลว", "category": "Guest Amenities" },
      "user": { "...": "..." },
      "housekeeping_task": null
    }
  ],
  "summary": { "count": 5, "received": 150, "issued": 35, "net": 115 },
  "pagination": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 5 }
}
```
- `summary` คิดจาก**ทั้งชุดที่ผ่าน filter** ไม่ใช่เฉพาะหน้าปัจจุบัน · `issued` เป็นค่าบวก · `net = received − issued`
- รวม movement ของสินค้าที่ถูกลบ (soft delete) ด้วย
- filter ไม่ถูกต้อง → `422`

### 3.3 `GET /stock/{id}/movements` — รับ filter แล้ว

- รับ `date_from`, `date_to`, `type`, `reason`, `user_id`, `housekeeping_task_id`, `sort` (ความหมายเดียวกับ 3.2)
- **ไม่ paginate** เหมือนเดิม · response เพิ่ม `summary` — โค้ดเดิมที่อ่าน `data` ใช้ต่อได้ทันที

---

## 🗄️ Migration

- `2026_12_02_110319_drop_max_stock_from_stock_inventories` — drop `stock_inventories.max_stock`
- `2026_12_02_120000_add_verification_fields_to_housekeeping_tasks_table` — เพิ่ม `verified_by`, `verified_at`, `verification_note` (nullable)

รัน `php artisan migrate` ได้เลย ไม่ต้อง fresh · บัญชี `housekeeping_head@kuhome.com` มีเฉพาะ DB ที่ `migrate:fresh --seed` ใหม่ (`UserSeeder` ใช้ `User::create` — รันซ้ำบน DB เดิมจะชน email ที่มีอยู่) · DB เดิมให้ admin สร้าง user role `housekeeping_head` ผ่าน `POST /users` แทน
