---
label: wayfinder:task
type: AFK
title: "ค่า default ของ MOCK_ROUTES_ENABLED ใน .env.example เป็น false — prod ยังเปิด mock route อยู่"
summary: ปิดช่องที่ mock route ตามขึ้น prod โดยเปลี่ยนค่า default ใน .env.example เป็น false และให้เครื่อง dev ตั้ง true เอง
status: closed *(2026-12-08 — .env.example mock flag = false + MockRoutesGateTest)*
assignee: subagent-03
blocked-by: []
---

# 03: ค่า default ของ mock flag เป็น false

## Question

`GET /api/v1/mock/availability-ranges` ตอบ **HTTP 200 บน production** (ยืนยัน 2026-12-08 ด้วย GET ไม่มี auth 1 ครั้ง) ทั้งที่ `routes/api.php:72-78` ระบุว่าเป็น 🚧 DRAFT / TESTING "อย่าปล่อยขึ้น prod" — route ถูก gate ด้วย `config('booking.mock_routes_enabled')` (default false, `config/booking.php:85`) แต่ `.env.example:69` ส่ง `MOCK_ROUTES_ENABLED=true` ทำให้ `.env` ที่สร้างจาก example (เช่น `composer run setup` ที่ copy ไฟล์) ยกค่านี้ตามขึ้น server จะปิดช่องนี้ถาวรโดยไม่เสียเครื่องมือของเครื่อง dev ได้อย่างไร?

**มติที่ล็อก (chart 2026-12-08):** ค่า default ใน `.env.example` = false · เครื่อง dev ที่ต้องใช้ mock ตั้ง `true` ใน `.env` ของตัวเอง · tests ใช้ค่าจาก `phpunit.xml:30` (true) อยู่แล้วจึงไม่กระทบ

## ข้อเท็จจริง

- สัญญาณที่เข้ากัน: `php artisan about` บน server แสดง Environment `local` / URL `localhost` / Cache `database` ตรงกับค่าใน `.env.example` ทั้งหมด → `.env` ของ server น่าจะมาจาก example (เป็นข้ออนุมาน — ticket 05 ยืนยันด้วย `grep`)
- ที่มา: M9 ของ map `scrutinize-2026-11` ปิดไว้ด้วยการ gate ด้วย config flag — ticket นี้ปิดส่วนที่ example ยังส่งค่า true

## Spec (ฝั่ง repo)

- `.env.example:69` → `MOCK_ROUTES_ENABLED=false` + comment สั้น ๆ วิธีเปิดบนเครื่อง dev
- Test ยืนยัน gate: เมื่อ config เป็น false route ต้อง 404 (ตรวจก่อนว่ามี test ของ `MockController` อยู่แล้วหรือไม่) · `php artisan test` เต็ม suite
- Docs: AGENTS.md บรรทัด 🚧 Mock route เพิ่ม clause ว่าค่า default ใน `.env.example` เป็น false (2026-12-08)

## ส่วนที่อยู่นอก repo (ทำใน ticket 05)

- ตั้ง `MOCK_ROUTES_ENABLED=false` ใน `.env` ของ server แล้วยืนยันว่า route ตอบ 404 · ก่อนปิดให้แน่ใจกับทีม frontend ว่าไม่มีหน้าบน prod ที่ยังเรียก route นี้

## Out of scope

- ลบ `MockController` + route ทั้งหมด (เป็น DELETION PLAN เดิมที่จดไว้ใน comment ของ route — รอ frontend ย้ายไปใช้ `/availability-ranges` จริง)

## Resolution

**ฝั่ง server เสร็จ 2026-12-08 ผ่าน ticket 05 section D:** `.env` บน VPS เปลี่ยน `MOCK_ROUTES_ENABLED=false` — ยืนยัน `/mock/availability-ranges` = 404 (room-types = 200) แล้ว ✓

**ปิดงาน 2026-12-08 (subagent-03, orchestrator review ผ่าน):** `.env.example` ส่ง `MOCK_ROUTES_ENABLED=false` พร้อม comment ชี้ว่าเครื่อง dev ตั้ง `true` ใน `.env` ของตัวเอง · tests ยังใช้ค่า `true` จาก `phpunit.xml` เหมือนเดิม · เพิ่ม `tests/Feature/MockRoutesGateTest.php` ยืนยันว่าเมื่อ flag ปิด route `/api/v1/mock/*` ไม่ถูก register เลย request โดน 404 · AGENTS.md บรรทัด 🚧 Mock route เติม clause ตามมติ

**ข้อพบจากการทำงาน:** flag ถูกประเมินตอน route registration (app boot) — การ `config([...])` override ใน test body **ไม่มีผล** (ทดสอบจริงได้ 200 ไม่ใช่ 404) จึงต้อง override env var ผ่าน `$_ENV`/`putenv` ก่อน `parent::setUp()` แล้ว restore ใน `tearDown()` · ปิดท้าย full suite 1,162 tests / 5,096 assertions ผ่านทั้งหมด ไม่มี regression · การตั้งค่าบน server ยังเป็นของ ticket 05 (section D)
