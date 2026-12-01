# 📢 API Patch Notes (Frontend) — 👑 ตรวจจำนวนห้องเตียงคิงไซส์ตอนจอง (2026-12-01)

> **สำหรับ:** ทีม Frontend (`ku-home`)
> **ประเด็น:** ขอ `bed_preference: "king_size"` เกินจำนวนห้อง king ที่ว่างในช่วงนั้น → `422` ตั้งแต่ตอนจอง (เดิมผ่าน 201 แล้วไปพังตอนจัดห้องหลังจ่ายเงิน)

---

## ⚡ TL;DR — FE ต้องทำอะไร

| # | หัวข้อ | ประเภท | ผลกระทบ / สิ่งที่ FE ต้องทำ |
|---|---|---|---|
| 1 | 🟡 **king เต็ม → `422`** | Validation (`422`) | `POST /bookings`, `POST /bookings/{id}/rooms`, `PUT /bookings/{id}/rooms/{brId}`, `PUT /bookings/{id}/rooms` (batch) — ห้องที่ขอ `king_size` เกิน pool king ของ room type ในช่วงวันนั้น → `422` `"ขออภัย ห้องเตียงคิงไซส์ (king_size) ของประเภทที่เลือกเต็มแล้วในช่วงเวลาดังกล่าว — ..."` · ทั้ง request ถูก rollback |
| 2 | 🟢 **ใช้ตัวเลขจาก `GET /availability?bed_type=king_size`** | Wire คงเดิม | ตัวตรวจใหม่ใช้สูตรเดียวกับ `available_rooms` โหมด king ทุกประการ — ปิดตัวเลือก king เมื่อ `available_rooms === 0` (หรือห้อง king ไม่พอกับจำนวนห้องที่เลือก) แล้วผู้ใช้จะไม่เจอ 422 |
| 3 | 🟢 **ไม่ระบุเตียงจองได้ตามปกติ** | — | ห้องที่ไม่ส่ง `bed_preference` ยังตรวจเฉพาะ capacity ราย room type เหมือนเดิม |

---

## 🧮 นับยังไง

- **pool king** = ห้อง `bed_type = king_size` ของ room type นั้น · ตัดห้องติด maintenance period เสมอ · ตัดห้องติด reserved period (เว้น admin ส่ง `include_reserved=true`)
- **ใช้ไปแล้ว** = booking room ที่ยึด slot ในช่วงทับ และ (ขอ king + ยังไม่ assign ห้อง) หรือ (assign ลงห้อง king แล้ว — รวมห้องที่ไม่ได้ขอ king แต่ถูกจัดลงห้อง king)
- **PUT ห้องเดียว / batch:** ตรวจเฉพาะเมื่อห้อง final เป็น king และ (เปลี่ยนวัน/ประเภท หรือเพิ่งเปลี่ยนมาขอ king) — แก้ฟิลด์อื่นเช่น `billing_comment` ไม่โดนตรวจ · batch ดู final state ทั้งชุด (สลับ king จากห้อง A ไปห้อง B ในคำขอเดียวผ่านได้)
- ไม่มี migration · ไม่มี field ใหม่
