# 📢 API Patch Notes (Frontend) — 🎟️ ส่วนลดบนบิล walk-in / หน่วยงาน + fixed ≥ 1 บาท (2026-11-30)

> **สำหรับ:** ทีม Frontend (`ku-home`)
> **ประเด็น:** แก้ HTTP 500 ตอนใส่โค้ดส่วนลดบนบิลที่ไม่มีเจ้าของ (user_id = null) + เพิ่ม validation โค้ดประเภท fixed

---

## ⚡ TL;DR — FE ต้องทำอะไร

| # | หัวข้อ | ประเภท | ผลกระทบ / สิ่งที่ FE ต้องทำ |
|---|---|---|---|
| 1 | 🟢 **บิล walk-in (โหมด B) และบิลหน่วยงานใส่โค้ดได้แล้ว** | Bugfix (500 → 200/201) | `PUT /bookings/{id}/discount-code`, `PUT /bookings/{id}` (`discount_code`), `POST /bookings` (`discount_code`) ใช้ได้ตามปกติ · ถ้า UI เคยซ่อนช่องโค้ดสำหรับบิลเหล่านี้ เปิดได้เลย |
| 2 | 🟡 **โควตาของบิลไม่มีเจ้าของ** | Behavior | นับเฉพาะโควตารวม (`max_uses`) · **ไม่นับ `max_uses_per_user`** เพราะไม่มีเจ้าของให้นับ |
| 3 | 🟡 **สร้าง/แก้โค้ด `fixed` ต้อง `value ≥ 1`** | Validation ใหม่ (`422`) | `POST /discounts` และ `PUT /discounts/{id}` · ส่ง `value: 0` กับ type `fixed` → `422` `errors.value` = "สำหรับประเภท fixed ค่าส่วนลดต้องอย่างน้อย 1 บาทค่ะ" · ฟอร์ม admin ควรตั้ง min = 1 สำหรับ fixed (`set_room_price` ยังรับ 0 ได้) |

---

## 🗄️ Migration

`2026_11_30_100000_make_discount_redemptions_user_id_nullable`: ทำให้ `discount_redemptions.user_id` เป็น nullable · รัน `php artisan migrate` ได้เลย ไม่ต้อง fresh
