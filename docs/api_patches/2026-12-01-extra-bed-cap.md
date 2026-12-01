# 📢 API Patch Notes (Frontend) — 🛏️ เพดานเตียงเสริมใช้ `max_extra_beds` ค่าเดียว (2026-12-01)

> **สำหรับ:** ทีม Frontend (`ku-home`)
> **ประเด็น:** "ห้องนี้เสริมเตียงได้ไหม / ได้กี่เตียง" ดูจาก `room_types.max_extra_beds` อย่างเดียว · ปิดช่องโหว่ legacy int ข้าม cap

---

## ⚡ TL;DR — FE ต้องทำอะไร

| # | หัวข้อ | ประเภท | ผลกระทบ / สิ่งที่ FE ต้องทำ |
|---|---|---|---|
| 1 | 🟢 **`extra_bed_enabled` ยังอยู่ใน JSON แต่เป็นค่าคำนวณ** | Wire คงเดิม | `GET /room-types`, `/room-types/{id}`, `/availability` ยังคืน `extra_bed_enabled` เหมือนเดิม — ตอนนี้ = `max_extra_beds > 0` เสมอ (ไม่มีกรณีขัดกันแล้ว) · ไม่ต้องแก้โค้ด |
| 2 | 🟡 **`max_extra_beds = 0` = ไม่รองรับเตียงเสริม** | Validation (`422`) | ส่งเตียงเสริม > 0 บน type นั้น → `422` `"ห้องประเภทนี้ไม่รองรับเตียงเสริม"` · ซ่อน/ปิด input เตียงเสริมเมื่อ `max_extra_beds === 0` และจำกัด input ไม่ให้เกิน `max_extra_beds` |
| 3 | 🟡 **legacy `extra_bed: N` / `extra_beds: N` ตรวจเพดานแล้ว** | Bugfix → `422` | เดิมส่งเลขเดียวแบบ legacy ข้ามการตรวจเพดานได้ · ตอนนี้เกิน → `422` เหมือน `extra_beds_by_night` |
| 4 | 🟡 **เปลี่ยนประเภทห้องโดยยังถือเตียงเสริมเกินเพดาน type ใหม่** | Validation (`422`) | `PUT /bookings/{id}/rooms/{brId}` และ `PUT /bookings/{id}/rooms` (batch) บนบิล draft: ถ้าเปลี่ยน `room_type_id` แล้วเตียงเสริมเดิมเกินเพดาน type ใหม่ → `422` (เดิมตรวจเฉพาะบิลที่จ่ายแล้ว) · ส่ง `"addons": {"extra_beds_by_night": {}}` (หรือจำนวนใหม่) มาในคำขอเดียวกันเพื่อปรับ |

---

## 🗄️ Migration

`2026_12_01_100000_drop_extra_bed_enabled_from_room_types_table` — drop column `room_types.extra_bed_enabled` (rollback คืน column จาก `max_extra_beds > 0`) · รัน `php artisan migrate` ได้เลย ไม่ต้อง fresh · `max_extra_beds` เป็น `NOT NULL DEFAULT 0` อยู่แล้วตั้งแต่แรก (ไม่มี schema change)
