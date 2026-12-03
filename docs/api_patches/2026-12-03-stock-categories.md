# 📢 API Patch Notes (Frontend) — 🏷️ หมวดหมู่สต๊อก (2026-12-03)

> **สำหรับ:** ทีม Frontend (`ku-home`) — หน้า `/admin/stock`
> **ครอบคลุม:** branch `stock-categories`
> **รายละเอียดเต็ม:** `docs/api_guide.md` หัวข้อ "ระบบจัดการสต็อกสินค้า" (ภาพรวม + ข้อ 1, 3, 8, 11)

---

## ⚡ TL;DR — FE ต้องทำอะไร

| # | หัวข้อ | ประเภท | ผลกระทบ / สิ่งที่ FE ต้องทำ |
|---|---|---|---|
| 1 | 🔴 **ชื่อหมวดต้องมีอยู่ในระบบก่อน** | Breaking (`422`) | `POST/PUT /stock` ที่ส่ง `category` ชื่อที่ยังไม่มี → `422` (เดิมพิมพ์อะไรก็ได้) · เปลี่ยนช่องกรอกหมวดเป็น **dropdown** จาก `GET /stock/categories?active=1` |
| 2 | 🟢 **CRUD หมวด `/stock/categories`** | Feature | GET (admin/staff/housekeeping) · POST / PUT / PATCH toggle / DELETE (admin/staff) — ทำหน้าจัดการหมวด |
| 3 | 🟢 **stock object มี `stock_category_id`** | Additive | `category` (ชื่อ) ยังอยู่เหมือนเดิม — อ่านได้ตามเดิม |
| 4 | 🟢 **ส่งหมวดด้วย `stock_category_id`** | Additive | แนะนำส่ง id จาก dropdown · ส่ง `category` (ชื่อ) ยังได้ (ไม่สนตัวพิมพ์) · `null` = ล้างหมวด |
| 5 | 🟢 **filter `category_id`** | Additive | `GET /stock`, `GET /stock/movements`, `GET /reports/supplies/export` · `category` (ชื่อ) ยังใช้ได้และไม่สนตัวพิมพ์แล้ว |
| 6 | 🔴 **หมวดที่ปิดใช้งาน** | Guard ใหม่ (`422`) | เลือกให้รายการใหม่/เปลี่ยนไปใช้ไม่ได้ · รายการที่อยู่ในหมวดนั้นแล้วแก้ช่องอื่นได้ปกติ |
| 7 | 🔴 **ลบหมวดที่มีสินค้าใช้อยู่** | Guard (`422`) | นับรวมสินค้าที่ถูกลบไปแล้ว → แสดงข้อความแล้วเสนอปุ่ม "ปิดใช้งาน" แทน |

---

## 🏷️ Endpoints ใหม่

| Method | Path | Role | หมายเหตุ |
|---|---|---|---|
| GET | `/api/v1/stock/categories` | admin, staff, housekeeping | `?active=1` / `?active=0` · เรียง `sort_order` → `name` · มี `items_count` |
| POST | `/api/v1/stock/categories` | admin, staff | `{ "name": "...", "sort_order": 0 }` → `201` |
| PUT | `/api/v1/stock/categories/{id}` | admin, staff | rename / `sort_order` — ชื่อใหม่แสดงในทุกรายการทันที |
| PATCH | `/api/v1/stock/categories/{id}/toggle` | admin, staff | สลับ `is_active` |
| DELETE | `/api/v1/stock/categories/{id}` | admin, staff | `422` ถ้ามีสินค้าอ้างอิง |

```json
{
  "id": "01936f1a-...",
  "name": "Linen and Bedding",
  "sort_order": 1,
  "is_active": true,
  "items_count": 12,
  "created_at": "2026-12-03T03:00:00.000000Z",
  "updated_at": "2026-12-03T03:00:00.000000Z"
}
```

**Validation ชื่อหมวด:** ≤ 100 ตัวอักษร · ห้ามซ้ำแบบไม่สนตัวพิมพ์ (`Linen` = `linen`) · ห้ามใช้ `all` / `ทั้งหมด`

---

## 🧾 stock object (เพิ่ม 1 field)

```json
{
  "id": "019266e7-...",
  "item_name": "น้ำดื่ม 500ml",
  "stock_category_id": "01936f1a-...",
  "category": "Guest Amenities",
  "...": "field อื่นเหมือนเดิม"
}
```

---

## ❌ Error ที่ FE ควรรองรับ (`422`, key ใน `errors`)

| สถานการณ์ | key | ข้อความ |
|---|---|---|
| ชื่อหมวดไม่มีในระบบ | `category` | ไม่พบหมวดหมู่สินค้าชื่อนี้ กรุณาสร้างหมวดหมู่ก่อนใช้งาน |
| id หมวดไม่มีในระบบ | `stock_category_id` | ไม่พบหมวดหมู่สินค้าที่ระบุ |
| ส่งทั้ง id และชื่อแต่คนละหมวด | `category` | stock_category_id และ category ระบุหมวดหมู่ไม่ตรงกัน |
| เลือกหมวดที่ปิดใช้งาน | `stock_category_id` / `category` | หมวดหมู่สินค้านี้ถูกปิดใช้งานแล้ว |
| ชื่อหมวดซ้ำ | `name` | ชื่อหมวดหมู่นี้ถูกใช้แล้ว |
| ลบหมวดที่ถูกใช้ | — (`message`) | ไม่สามารถลบหมวดหมู่ที่มีรายการสินค้าอ้างอิงอยู่ได้ ... |

---

## 🔁 ข้อมูลเดิม

ตอน deploy migration จะสร้างหมวดจากค่า `category` เดิมของทุกรายการให้อัตโนมัติ (ตัดช่องว่างหัวท้าย · ชื่อที่ต่างกันแค่ตัวพิมพ์ใหญ่/เล็กรวมเป็นหมวดเดียว) — สินค้าเดิมจะมีหมวดครบโดย FE ไม่ต้องทำอะไร
