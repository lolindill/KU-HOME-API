---
label: wayfinder:map
title: "booking burst hardening — จองพร้อมกันจำนวนมากไม่ overbook, login/SSO นับ IP จริง, VPS ไม่ OOM"
status: open
---

# Wayfinder Map — Booking burst hardening (จาก scrutinize 2026-12-08)

## Destination

API รับ request จอง ~1,000 รายการที่มาถึงพร้อมกันโดย (1) ไม่สร้าง draft เกินจำนวนห้องจาก race ระหว่าง create กับ create (2) login/SSO รับ 1,000 client พร้อมกันได้ — throttle นับ IP ของ client จริงและไม่ติดกันเพราะ NAT (3) VPS ไม่ OOM ตอน burst — จบเมื่อมีตัวเลขวัดจาก server (RTT ต่อ query, `MaxRequestWorkers`, IP ที่ Apache เห็น) ให้คุยเรื่อง capacity ด้วยหลักฐานแทนการประมาณ

## Notes

- **Domain:** KU HOME API (Laravel 13) · prod = PostgreSQL + Apache 2.4 **mod_php prefork** บน VPS `vps-kuhome-booking` (RAM 3.8GB / 4 vCPU / ไม่มี swap) · tests = SQLite in-memory (มองไม่เห็น row lock และ race) · prod ตอบ `Server: nginx` ทั้งที่ VPS ไม่มี nginx → มี proxy คั่นอยู่ที่อื่น (ยืนยัน 2026-12-08)
- **ต้นทาง:** scrutinize 2026-12-08 ของแผน tuning server — verdict *rework*: แผนเดิมแก้ชั้น Apache/PHP แต่จุดที่ผูกกำลังรับจริงคือ sequence lock ของ `createBooking`, throttle login ตาม IP และ RAM ของ prefork · หลักฐาน trace ถูกย่อไว้ในแต่ละ ticket
- **Line refs ทั้ง map อยู่ที่ HEAD `03e84a3` (dev)** — ตรวจซ้ำก่อนแก้โค้ด
- **Skills:** `scrutinize` (ก่อนปิด ticket ที่แก้โค้ด) · `grill-me` (ticket ประเภท grilling)
- **Execution อยู่ใน map นี้** (override ของ skill wayfinder ตาม precedent `api-route-hygiene`, `tier-endpoints-v2`): ticket `task` = implement + tests + docs แล้ว merge `dev` → sync main ด้วย `bash scripts/sync-main.sh` เท่านั้น · commit/push เฉพาะเมื่อ owner สั่ง
- **ข้อห้ามฝั่ง server (มติ grill 2026-12-08):** แก้เฉพาะตัวเลขใน `mpm_prefork.conf` + เพิ่ม swap · ทุกครั้ง backup → `apachectl configtest` ผ่าน → ค่อย restart · comment ใน config Apache ขึ้นต้นบรรทัดด้วย `#` เท่านั้น (`;` ท้าย directive ทำให้ start ไม่ขึ้น) · ห้ามยิง load test ผ่าน domain `ku-home.ku.ac.th` (มี edge/WAF ของมหาลัยตัด 429) · ไม่เปิด `config:cache` / `route:cache` บน server
- **ก่อนแตะโค้ด concurrency:** อ่าน `cline.md` หัวข้อ "🛡️ TOCTOU createBooking" + AGENTS.md "Multi-Client & Concurrency" · API message เป็นภาษาทางการ (locked 2026-12-01)
- **มติที่ล็อกแล้วห้าม re-litigate ใน ticket:** ดู Decisions so far · 1 ticket ต่อ 1 session · claim ด้วย `assignee:` ก่อนลงมือ

## Decisions so far

*(มติ 5 ข้อนี้เกิดระหว่าง chart จาก grill-me 2026-12-08 — รายละเอียดและ spec อยู่ใน ticket ที่ลิงก์ · ✅ 01–03 implemented แล้ว 2026-12-08 ด้วย subagent คู่ขนาน + orchestrator review + full suite ผ่าน · ✅ 04 implemented แล้ว 2026-12-08 (suite 1,169 ผ่าน) · ✅ 05 ปิดแล้ว — owner รัน A–D บน VPS ครบ · เหลือ 06 (grilling — HITL) เป็นใบสุดท้าย)*

- [01 นับ availability ซ้ำหลังถือ sequence lock](tickets/01-availability-recheck-under-lock.md): `createBooking` นับห้องอีกรอบหลังถือ lock เดิม — ไม่เพิ่ม lock ใหม่ ปิดเฉพาะ race ระหว่าง create กับ create (owner เปิดมติ 2026-09-23 ใหม่เพราะพบว่าหน้าต่างกว้างเท่าช่วง "นับ → commit") · ✅ implemented 2026-12-08 (subagent-01 · `assertAvailability()` นับ 2 จุด · regression พิสูจน์ fail-บนโค้ดเก่า · suite 1,166 ผ่าน)
- [02 ย้าย retention env() เข้า config](tickets/02-retention-env-to-config.md): ย้าย `env()` 3 จุดใน `CleanupImages` ไปอ่านผ่าน `config/` และ **งดเปิด `config:cache` / `route:cache` บน server** · ✅ implemented 2026-12-08 (subagent-02 · `config/image_retention.php` + test override/default/verified)
- [03 ค่า default ของ mock flag เป็น false](tickets/03-mock-flag-default-off.md): `.env.example` ส่ง `MOCK_ROUTES_ENABLED=false` — เครื่อง dev ที่ต้องใช้ตั้ง `true` เอง · ✅ implemented 2026-12-08 (subagent-03 · gate ปิด = route ไม่ถูก register → 404 · suite 1,162 ผ่าน)
- [04 trustProxies ระบุเฉพาะ IP ของ proxy](tickets/04-trust-proxies.md): ถ้า access log ยืนยันว่าทุก request มาจาก IP เดียว → แก้ใน `bootstrap/app.php` (ไม่ใช้ `mod_remoteip` บน Apache) · ✅ implemented 2026-12-08 (subagent-04 · literal `158.108.224.12` + TrustProxiesTest 3 เคส · suite 1,169 ผ่าน · verify หลัง deploy = ของ owner)
- [05 ข้อเท็จจริงจาก server + จำกัด prefork](tickets/05-server-facts-and-prefork-cap.md): ฝั่ง server รอบนี้จูน prefork เท่านั้น — ไม่สลับ php-fpm / mpm_event · ✅ ปิดแล้ว 2026-12-08 (owner รัน A–D ครบ: IP เดียว `158.108.224.12` = proxy · RTT 1 ms · prefork 40 + swap 1GB · mock ปิดบน server = 404)

## Not yet specified

- **Redis สำหรับ cache store ของ throttle:** คุ้มติดตั้งที่ RTT เท่าไหร่ — บน `CACHE_STORE=database` ทุก throttled request มี ~11 round-trip เพิ่ม (`RateLimiter.php:160-181` + `DatabaseStore.php:214-225, 273-301`) และ app ไม่มีโค้ดที่เรียก `Cache::` เองเลย จึงย้าย store ได้โดยไม่กระทบอะไรอื่น · รอตัวเลข RTT จาก ticket 05 แล้วจึงตัดสินเป็น ticket
- **ลด round-trip ภายใน sequence lock (ปัจจุบัน ~25 → ~28 หลัง ticket 01):** `reprice()` มี rate lookup รายห้อง (`DiscountService.php:232, 241, 250`) และ `GlobalRate::breakfastRates()` ถูกเรียกซ้ำ 2 ครั้งต่อบิล (`BookingController.php:1816` + `DiscountService.php:205`) — คุ้มทำเมื่อ (RTT × จำนวน round-trip ใน lock) ทำให้ throughput ของการจองต่ำกว่าที่ธุรกิจต้องการ · รอตัวเลข RTT
- **Burst profile จริงยังไม่เคยนิยาม:** สัดส่วน login / อ่าน availability / สร้าง booking ในวินาทีเดียวกันตอนเปิดจอง และเกณฑ์ผ่านคืออะไร (p95, จำนวน 429/504 ที่ยอมรับได้) — กำหนดว่าต้องวัด endpoint ไหน
- **วิธีวัด throughput ของการจองอย่างปลอดภัย:** ไม่ยิงผ่าน domain, ไม่ทิ้ง draft ค้างบน prod (draft ยึด slot 15 นาที), ไม่ต้องมี token 50 ตัว
- **การยืนยัน race บน PostgreSQL จริง:** suite รันบน SQLite จึงพิสูจน์ lock ไม่ได้ — ต้องมี staging หรือ PG integration test หรือไม่ และถ้ามีควรอยู่ตรงไหนของ CI

## Out of scope

- สลับ php-fpm + mpm_event (มติ grill 2026-12-08: จูน prefork เท่านั้น) — กลับมาได้เมื่อ RAM เป็นคอขวดจริงและมีคนดูแล server อยู่ตอนสลับ
- `config:cache` / `route:cache` บน server (มติ grill 2026-12-08: งด — `.env` แก้แล้วมีผลทันทีเหมือนที่ทีมคุ้นเคย)
- lock ร่วมรายประเภทห้องครบทุก write path — ทางเลือกที่ owner ตัดไปใน grill: residual race ระหว่าง create กับ `addRooms` / `updateRoom(s)` / `shift-dates` ยังอยู่หลัง ticket 01 และจะกลับมาเป็น effort ใหม่เมื่อมีหลักฐาน overbooking จาก path อื่นบน prod
- เปลี่ยนธรรมเนียมการออกเลข confirmation ให้เกิดก่อน transaction (ทำให้ lock สั้นลงแต่ race กลับมา)
- OPcache JIT · เปลี่ยน pooler mode ของ DB · ค่า `APP_ENV` / `APP_URL` บน server — ไม่กระทบ capacity (`UrlGenerator.php:642` ใช้ host จาก request ไม่ได้ใช้ `APP_URL` ใน HTTP)
- `images.file` เป็น `throttle:10,1` ต่อ user (`routes/api.php:176`) — พฤติกรรมเดิม อยู่นอก destination
