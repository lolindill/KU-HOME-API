---
label: wayfinder:task
type: AFK
title: "ย้าย env() ของ retention ใน CleanupImages เข้า config/ — ปลดกับดัก config:cache"
summary: ย้าย env() 3 จุดใน CleanupImages ไปอ่านผ่านไฟล์ config แบบเดียวกับ room_status_log พร้อม test ค่า default
status: closed *(2026-12-08 — retention อ่านผ่าน config/image_retention.php)*
assignee: subagent-02
blocked-by: []
---

# 02: ย้าย retention env() เข้า config/

## Question

`app/Console/Commands/CleanupImages.php:108, 126, 139` เรียก `env()` ตรง ๆ — เมื่อไหร่ก็ตามที่มีคนเปิด `config:cache` (บน server หรือใน CI) `env()` จะคืน `null` และ retention กลายเป็น default 30 / 365 / 90 วันเงียบ ๆ → `app:cleanup-images` (schedule 02:30, `routes/console.php:17`) จะลบรูปตาม default แทนค่าที่ตั้งไว้ และการลบเป็นการลบไฟล์จริง (`Image.php:93-97`) จะทำให้ path นี้ปลอดภัยโดยไม่เปลี่ยนพฤติกรรมของวันนี้ได้อย่างไร?

**มติที่ล็อก (grill-me 2026-12-08):** ย้ายเข้า `config/` แต่ **งดเปิด `config:cache` / `route:cache` บน server** — server ยังอ่าน `.env` ตรง ๆ เหมือนเดิม · ticket นี้ทำเพื่อกันกับดักอนาคต ไม่ใช่เพื่อเปิด cache

## ข้อเท็จจริง (2026-12-08, HEAD `03e84a3`)

- `grep env(` นอก `config/` ทั้ง `app/ routes/ bootstrap/ database/ resources/` เจอแค่ 3 บรรทัดนี้เท่านั้น
- ไม่มี key `*_RETENTION_DAYS` ใน `.env.example` — ยังไม่รู้ว่า `.env` บน server ตั้งไว้หรือไม่ (ticket 05 เช็ก)
- server ปัจจุบัน Config / Routes NOT CACHED (`php artisan about`)

## Spec

- รูปแบบตาม precedent `config/room_status_log.php` (ไฟล์เล็กเฉพาะ retention + comment อ้างอิง REQ) → ไฟล์ใหม่ `config/image_retention.php` (ชื่อเสนอ ตัดสินตอน implement) มี 3 key ผูก env key **ชื่อเดิม** เพื่อให้ `.env` บน server ใช้ได้ทันที: `SLIP_RETENTION_DAYS` (30) · `CHECKIN_EVIDENCE_RETENTION_DAYS` (365) · `HOUSEKEEPING_PHOTO_RETENTION_DAYS` (90)
- `CleanupImages` อ่านผ่าน `config()` แล้ว cast `(int)` + `max(1, …)` เหมือนเดิม · ค่า default และข้อความ log คงเดิมทุกตัว
- `.env.example` เพิ่ม 3 key เป็น comment ถ้ายังไม่มี
- Test: ตั้งค่า config ให้ต่างจาก default แล้วยืนยันว่าอายุที่ใช้ตัดรูปเปลี่ยนตาม (ตรวจก่อนว่า suite เดิมมี test ของ `app:cleanup-images` อยู่แค่ไหน) · `php artisan test` เต็ม suite
- Docs: AGENTS.md bullet Image system ที่อ้าง `SLIP_RETENTION_DAYS` ยังถูกต้อง (ชื่อ env คงเดิม) — เพิ่ม note สั้น ๆ ว่าอ่านผ่าน config แล้ว + บันทึก 1 บรรทัดใน `cline.md`

## ห้ามใน ticket นี้

- เปิด `config:cache` บน server · เปลี่ยนค่า default · แตะการ retention ของสลิป `verified` (ห้ามลบอัตโนมัติตามธรรมเนียม)

## Out of scope

- `route:cache` และการที่ mock flag จะถูกตรึงตอน cache (ดู ticket 03 — และ map งด cache บน server อยู่แล้ว)
- Redis เป็น cache store (อยู่ใน Not yet specified ของ map)

## Resolution

**ปิดงาน 2026-12-08 (subagent-02, orchestrator review ผ่าน):** สร้าง `config/image_retention.php` ตาม precedent `room_status_log.php` — 3 key ผูก env key ชื่อเดิม (`slip_days` ← `SLIP_RETENTION_DAYS` 30 · `checkin_evidence_days` ← `CHECKIN_EVIDENCE_RETENTION_DAYS` 365 · `housekeeping_photo_days` ← `HOUSEKEEPING_PHOTO_RETENTION_DAYS` 90) · `CleanupImages` เปลี่ยน `env()` → `config('image_retention.*', default)` ครบ 3 จุด คง `(int)` + `max(1, …)` — default และข้อความ log คงเดิมทุกตัว สลิป verified ไม่ถูกแตะ · `.env.example` เพิ่มกลุ่ม 🖼️ Image retention 3 key

**ข้อพบจากการทำงาน:** spec เขียนว่า "เพิ่ม 3 key เป็น comment" — ตีความเป็นใส่ key พร้อมค่า default จริง (พฤติกรรมเหมือนกันเป๊ะ เพราะค่า = default ใน config file อยู่แล้ว แต่อ่าน/ตั้งค่าง่ายกว่า) · test เพิ่ม 2 เคสใน `CleanupImagesTest` (config override 10/100/50 เปลี่ยนอายุตัดจริง + ไม่ override = default 30/365/90 · verified อายุ 400 วันไม่ถูกแตะ) · docs: AGENTS.md bullet `app:cleanup-images` + cline.md Amendment block · **ยังงดเปิด `config:cache`/`route:cache` บน server ตามมติ owner 2026-12-08** — การตั้งค่า server เป็นของ ticket 05
