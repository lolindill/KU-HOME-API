---
label: wayfinder:task
type: HITL
title: "trustProxies ระบุเฉพาะ IP ของ proxy — ให้ throttle ของ login/SSO นับ IP ของ client จริง"
summary: เพิ่ม trustProxies ใน bootstrap/app.php ด้วย IP ของ proxy ตัวเดียว เมื่อ access log ยืนยันว่าทุก request มาจาก IP เดียวกัน
status: closed *(2026-12-08 — trustProxies literal 158.108.224.12 + TrustProxiesTest)*
assignee: subagent-04
blocked-by: ["05-server-facts-and-prefork-cap"]
---

# 04: trustProxies ระบุเฉพาะ IP ของ proxy

## Question

Production ตอบ `Server: nginx` (ยืนยัน 2026-12-08) แต่ VPS ไม่มี nginx — มีแต่ Apache + mod_php (`ps aux`, `dpkg -l`) → มี proxy คั่นอยู่ที่อื่น · แอปไม่มี `trustProxies` (`bootstrap/app.php:46-62`; grep `TrustProxies|X-Forwarded|forceScheme` ทั้ง `app/ bootstrap/ config/` ไม่พบ) → `Request::ip()` เป็น IP ของ proxy · `POST /auth/login`, `POST /auth/sso/exchange`, `POST /auth/sso/google/exchange` เป็น `throttle:5,1` (`routes/api.php:50, 54, 58`) และไม่มี limiter อื่นใน controller · request ที่ยังไม่ authenticate ถูกคีย์ด้วย IP (`ThrottleRequests.php:224-229`) → ถ้าทุก request มาจาก IP เดียว login จะติด 5 ครั้ง/นาที **รวมทั้งเว็บ** จะแก้ที่ชั้นไหน?

**มติที่ล็อก (grill-me 2026-12-08):** แก้ในโค้ดด้วย `$middleware->trustProxies(at: …)` ระบุ **เฉพาะ** IP ของ proxy ตัวเดียว (ตัด `mod_remoteip` บน Apache ไปแล้ว) — ทำเมื่อ ticket 05 ยืนยันหลักฐานแล้วเท่านั้น

**เงื่อนไขยกเลิก:** ถ้า ticket 05 พบว่า Apache เห็น IP จริงของ client อยู่แล้ว (proxy แบบ transparent) → ปิด ticket นี้ว่า "ไม่จำเป็น" แล้วย้ายไป Out of scope ของ map

## Spec

- `bootstrap/app.php`: `$middleware->trustProxies(at: '<IP ของ proxy จาก resolution ของ ticket 05>')` — API ตาม `vendor/…/Configuration/Middleware.php:694-705` · headers ใช้ default ของ framework (ยืนยันตอน implement)
- ⚠️ `bootstrap/app.php` ถูก require ก่อน Dotenv จึงไม่ควรอ่านค่านี้ผ่าน `env()` ตรง ๆ (ยืนยันตอน implement — ถ้าใช้จริงจะได้ `null` บน HTTP) → ใส่ literal IP
- ห้ามกว้างกว่า IP ของ proxy: ถ้า trust เกินขอบ client ปลอม `X-Forwarded-For` ข้าม throttle ได้
- ห้ามแตะ `RequireJsonAccept` (global middleware locked)
- Test: ส่ง `REMOTE_ADDR` = proxy + `X-Forwarded-For` = client → `$request->ip()` ต้องเป็น client · และเมื่อ `REMOTE_ADDR` ไม่ใช่ proxy ที่ trust → header ต้องถูกเมิน
- ผลพลอยได้ที่ต้องตรวจ: `URL::temporarySignedRoute` (`Image.php:82`) จะได้ scheme `https` แทน `http` — ยืนยันว่าหน้ารูปบน frontend ยังโหลดได้ (ต่อจาก nit "TrustProxies ไม่ได้ตั้ง" ใน map `scrutinize-2026-11`)
- Verify หลัง deploy: login จาก client 2 เครื่องที่ IP ต่างกันไม่ติด 429 ร่วมกัน

## Out of scope

- รูปแบบ throttle ใต้ NAT (ticket 06 — รอ ticket นี้ก่อน)
- `mod_remoteip` บน Apache

## Resolution

**ปิดงาน 2026-12-08 (subagent-04, orchestrator review ผ่าน):** `bootstrap/app.php` เพิ่ม `$middleware->trustProxies(at: '158.108.224.12')` — **literal IP** เพราะ closure `withMiddleware` รันที่ `afterResolving(HttpKernel)` **ก่อน** bootstrappers (Dotenv/`LoadConfiguration`) → `env()` และ `config()` ใช้ไม่ได้ ณ จุดนี้บน HTTP · headers ใช้ default ของ framework (bitfield รวม `X-Forwarded-For` ชุดเต็ม — ยืนยันจาก `Illuminate\Http\Middleware\TrustProxies`) · 🛑 fail-closed — REMOTE_ADDR อื่นส่ง XFF ปลอมถูกเมิน · ห้าม trust `*`/CIDR กว้าง · ไม่แตะ `RequireJsonAccept` · ไม่ต้อง prepend (TrustProxies อยู่ใน global stack default แล้ว)

**พิสูจน์:** `tests/Feature/TrustProxiesTest.php` 3 เคสผ่าน global middleware stack จริง (`/up` health route — ไม่เพิ่ม route): (a) `REMOTE_ADDR` = proxy + `X-Forwarded-For` → `ip()` = client จริง (b) `REMOTE_ADDR` อื่นปลอม XFF → header ถูกเมิน (c) request ปกติคงพฤติกรรมเดิม · full suite **1,169 passed (5,124 assertions)** — signed URL ของ `Image` ไม่กระทบ · Pint PASS · docs: AGENTS.md bullet 🌐 ใน "Multi-Client & Concurrency" + cline.md section "🌐 TrustProxies"

**ค้างหลัง deploy (ของ owner — จดใน cline.md แล้ว):** login จาก client 2 เครื่อง IP ต่างกันต้อง**ไม่ติด 429 ร่วมกัน** — ถ้ายังติดแปลว่า proxy ส่ง XFF ไม่ครบ ให้เปลี่ยน LogFormat จด `%{X-Forwarded-For}i` ชั่วคราวเพื่อวินิจฉัย
