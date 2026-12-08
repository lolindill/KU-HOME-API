---
label: wayfinder:task
type: AFK
title: "นับ availability ซ้ำหลังถือ sequence lock ใน createBooking — ปิด race ระหว่าง create กับ create"
summary: สั่งนับห้องซ้ำหลังถือ lock เดิมใน createBooking พร้อม regression test และปรับเอกสาร concurrency ที่เคยระบุว่ายอมรับ risk
status: closed *(2026-12-08 — assertAvailability นับ 2 จุด ปิด race create-vs-create)*
assignee: subagent-01
blocked-by: []
---

# 01: นับ availability ซ้ำหลังถือ sequence lock

## Question

`createBooking` นับห้องที่ `BookingController.php:1737-1741` (คืน 422 ที่ `:1753-1755`) **ก่อน** `Booking::generateUniqueConfirmation()` ที่ `:1767` จะถือ row lock ของ `booking_sequences` และไม่มีการนับซ้ำ — request ทุกตัวที่นับก่อน commit ตัวแรกจึงผ่านหมดและสร้าง draft เกินจำนวนห้องได้เท่าจำนวน worker ที่รันพร้อมกัน จะปิดหน้าต่างนี้ของ race ระหว่าง create กับ create ได้อย่างไรโดยไม่เพิ่ม lock ใหม่?

**มติที่ล็อก (grill-me 2026-12-08 — owner เปิดมติ 2026-09-23 ใหม่):** นับซ้ำหลังถือ lock เดิม · ทางเลือก "คงมติเดิม" และ "lock รายประเภทห้องครบทุก write path" ถูกตัดไปแล้ว ห้าม re-litigate

## หลักฐานที่ทำให้มติเดิมไม่ยืน (trace 2026-12-08, HEAD `03e84a3`)

- `DB::beginTransaction()` ชั้นนอกที่ `:1709` · `generateUniqueConfirmation()` ใช้ `DB::transaction()` ซ้อน (`Booking.php:450`) ซึ่งเป็น savepoint ไม่ใช่ commit → lock จึงถือถึง `DB::commit()` ที่ `:1866`
- AGENTS.md เดิมอธิบายว่า race เกิดได้ "จังหวะสร้าง draft พร้อมกันเป๊ะมิลลิวินาที" แต่ของจริงคือทุก request ที่อยู่ระหว่าง "นับ" ถึง "commit" (~25 round-trip ของ DB) ของ request อื่น
- suite รันบน SQLite จึงไม่มี test ไหนเคยเห็นอาการนี้

## Spec

1. ย้าย availability loop จาก `:1714-1765` ไปเป็น private method (ชื่อเสนอ `assertAvailability(array $requestedByType, Request $request): void`) — โค้ดเดิมย้ายล้วน ไม่เปลี่ยนเงื่อนไข: `sellableCapacity()` + `BookingRoom::holdingSlot()` count + batch overlap + `assertKingCapacity()`
2. เรียก 2 จุด: **ก่อน lock** (fast-fail เหมือนพฤติกรรมเดิม — ห้องเต็มตอบ 422 ทันทีโดยไม่เข้าคิว lock) และ **หลัง** `generateUniqueConfirmation()` คืนค่าแล้ว (จุดที่สองเป็น authoritative)
3. ไม่เพิ่ม lock ใหม่ · ไม่แตะ `generateUniqueConfirmation()` · ไม่แตะ write path อื่น
4. ข้อความ 422 และ HTTP status คงเดิมทั้งสองจุด (API message เป็นภาษาทางการ)
5. ราคาที่ยอมรับแล้ว: critical section ยาวขึ้น ~3 round-trip (~25 → ~28)

**ทำไมจึงได้ผลบน PostgreSQL:** request ถัดไปได้ lock ก็ต่อเมื่อ request ก่อน commit แล้ว → การนับครั้งที่สอง (READ COMMITTED) เห็น draft ที่ commit แล้วของกันและกัน · เมื่อจุดที่สองคืน 422 → `DB::rollBack()` (`:1894-1896`) คืน counter ของ sequence ไปด้วย จึงไม่มีเลข confirmation ขาด

**ขอบเขต:** ปิดเฉพาะ race ระหว่าง create กับ create · `addRooms` / `updateRoom(s)` / `shift-dates` ไม่ถือ lock นี้ (residual — อยู่ใน Out of scope ของ map)

## Test (บังคับ)

- Regression ที่ **fail บนโค้ดเดิม** และผ่านหลังแก้ — แนวทางเสนอ (ยืนยันตอน implement): ใน feature test ใช้ `DB::listen` ให้ยิงครั้งแรกที่ query อ่าน `booking_sequences` แล้วสร้าง draft แข่ง (booking room ที่ถูก `holdingSlot()` นับ ชนิดห้องและช่วงวันเดียวกัน) ภายใน transaction เดียวกัน → คาด 422 + ไม่มี booking ค้าง · บนโค้ดเดิมเคสนี้ได้ 201 และจำนวน booking room ที่ถูกนับเกิน capacity
- เคสควบคุม: ห้องเหลือพอ → ยัง 201 · ห้องเต็มตั้งแต่จุดแรก → 422 โดยไม่ถึง lock
- `php artisan test` เต็ม suite ไม่มี regression

## Docs (บังคับ)

- `AGENTS.md` bullet "`createBooking()` availability check — TOCTOU … owner decision 2026-09-23" → เปลี่ยนให้ตรงมติใหม่ (นับซ้ำหลัง lock · เหลือ residual race ของ path อื่น)
- `cline.md` หัวข้อ "🛡️ TOCTOU createBooking" → append มติ 2026-12-08 + หลักฐาน trace (lock ถือถึง commit ชั้นนอก)

## ก่อนเริ่ม

- อ่าน `cline.md` หัวข้อข้างบน + AGENTS.md "Multi-Client & Concurrency"
- ทำบน feature branch จาก `dev` · scrutinize งานตัวเองก่อนปิด ticket · ไม่ commit/merge จนกว่า owner จะสั่ง

## Out of scope

- lock รายประเภทห้องครบทุก write path / residual race ของ path อื่น
- ลด round-trip ภายใน lock (รอผลวัด RTT — อยู่ใน Not yet specified ของ map)
- เปลี่ยนธรรมเนียมการออกเลข confirmation ให้เกิดก่อน transaction

## Resolution

**ปิดงาน 2026-12-08 (subagent-01, orchestrator review ผ่าน):** availability loop เดิมของ `createBooking` **ย้ายล้วน**เป็น private `BookingController::assertAvailability(array $requestedByType, Request $request): void` — เงื่อนไขทุกตัวเหมือนเดิม (`sellableCapacity()` + `holdingSlot()` count + batch overlap + `assertKingCapacity()` + throw ข้อความ 422 ตัวเดิมเป๊ะ) เรียก **2 จุด**: ก่อน `Booking::generateUniqueConfirmation()` (fast-fail เหมือนพฤติกรรมเดิม) และหลังมันคืนค่า (**authoritative** — ขณะนั้นถือ row lock ของ `booking_sequences` ต่อจนถึง `DB::commit()` ชั้นนอก เพราะ `DB::transaction` ซ้อนเป็น savepoint) → คู่แข่งที่ commit draft ระหว่าง "นับแรก → ถือ lock" ถูกนับเห็นเสมอ → 422 ก่อนเขียน row ใด ๆ และ `DB::rollBack()` คืน counter ของ sequence ด้วย

**พิสูจน์:** regression test `tests/Feature/BookingAvailabilityRecheckTest.php` (4 เคส — จำลอง race ด้วย `DB::listen` ฝัง `booking_room` draft แข่ง ณ query ครั้งแรกที่แตะ `booking_sequences`) — **บนโค้ดเก่า fail ตามคาด** (`Expected response status code [422] but received 201`) · เคสควบคุม: happy path 201 / full capacity fast-fail 422 โดยไม่แตะ `booking_sequences` (นับ query = 0) / rival เข้ามาแต่ห้องพอ → 201 ไม่ over-block · หลังแก้ 4/4 ผ่าน (21 assertions) · **full suite รอบปิดโดย orchestrator จาก tree สุดท้าย: 1,166 passed (5,117 assertions)** · Pint PASS · ไม่เพิ่ม lock ใหม่ · ไม่แตะ `generateUniqueConfirmation()` · residual race ของ `addRooms`/`updateRoom(s)`/`shift-dates` คงสถานะ Out of scope ของ map
