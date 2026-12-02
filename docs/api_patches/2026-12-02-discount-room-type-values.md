# 📢 API Patch Notes (Frontend) — 🎟️ ค่าส่วนลดแยกตามประเภทห้องในโค้ดเดียว (2026-12-02)

> **สำหรับ:** ทีม Frontend (`ku-home`)
> **ประเด็น:** โค้ดส่วนลด 1 ตัวตั้งค่าแยกตามประเภทห้องได้แล้ว ทุก type (`percent` / `fixed` / `set_room_price`) ผ่าน field ใหม่ `room_type_values`

---

## ⚡ TL;DR — FE ต้องทำอะไร

| # | หัวข้อ | ประเภท | ผลกระทบ / สิ่งที่ FE ต้องทำ |
|---|---|---|---|
| 1 | 🟢 **field ใหม่ `room_type_values`** บน `POST /discounts`, `PUT /discounts/{id}` | Feature (additive) | ฟอร์ม admin เพิ่มโหมด "กำหนดค่าแยกตามประเภทห้อง" → ส่ง `room_type_values: [{room_type_id, value}, ...]` **แทน** `value` + `room_type_ids` · ห้ามส่งปนกัน (`422`) |
| 2 | 🟡 **`discount.value` เป็น `null` ได้** | Response shape | โค้ดแบบแยกตามประเภทห้องมี `value: null` — จุดที่แสดง `value` ต้องรองรับ null แล้วอ่าน `room_type_values` แทน (ทุก endpoint ที่คืน Discount object) |
| 3 | 🟢 **`GET /discounts/{code}` (non-admin) เพิ่ม `room_type_ids` + `room_type_values`** | Additive | หน้าจองโชว์ได้ว่าประเภทห้องไหนใช้โค้ดได้และได้ส่วนลดเท่าไร |
| 4 | 🟡 **`PUT /discounts/{id}` ที่ส่ง `type`** | ข้อความ validation เปลี่ยน | ต้องส่ง `value` **หรือ** `room_type_values` มาด้วย · ข้อความ `errors.value` เปลี่ยนเป็น "เปลี่ยนประเภทส่วนลดต้องส่ง value หรือ room_type_values มาพร้อมกันเสมอ" |

โค้ดเดิมทุกตัวทำงานเหมือนเดิม (`room_type_values: null`) · ไม่มีการเปลี่ยนแปลงที่ `PUT /bookings/{id}/discount-code` — ยอด `discount_amount` รายห้องเปลี่ยนตามประเภทห้องอัตโนมัติ

---

## 📥 ตัวอย่าง request

```json
{
  "code": "CORP2027",
  "type": "set_room_price",
  "room_type_values": [
    { "room_type_id": "<deluxe-uuid>", "value": 800 },
    { "room_type_id": "<suite-uuid>",  "value": 1500 }
  ]
}
```

→ `201` · `discount.value = null` · `discount.room_type_ids = ["<deluxe-uuid>", "<suite-uuid>"]` (server derive จาก map)

## 📏 กติกา

- `value` รายแถวใช้ช่วงตาม `type`: `percent` 1–100 · `fixed` ≥ 1 · `set_room_price` ≥ 0
- ใช้โค้ดได้เฉพาะประเภทห้องที่อยู่ใน map — ห้องประเภทอื่นในบิลไม่ได้ส่วนลดและไม่กินโควตา
- PUT ส่ง `room_type_values` = แทนที่ทั้งชุด · ส่ง `value` = กลับเป็นค่าเดียว (`room_type_ids` คงเดิม)
- `422` ทั้งหมดดูตารางใน `docs/api_guide.md` หัวข้อ "ค่าส่วนลดแยกตามประเภทห้อง"

---

## 🗄️ Migration

`2026_12_02_130000_add_room_type_values_to_discounts_table`: เพิ่ม `discounts.room_type_values` (json, nullable) + `discounts.value` เป็น nullable · รัน `php artisan migrate` ได้เลย ไม่ต้อง fresh
