---
label: wayfinder:grilling
type: HITL
title: "Login/SSO throttle ใต้ NAT — คีย์ bucket ด้วยอะไรเมื่อผู้ใช้จำนวนมากออก IP สาธารณะเดียวกัน"
summary: ตัดสินรูปแบบ throttle ของ login และ SSO exchange เมื่อ client จำนวนมากแชร์ IP สาธารณะเดียวกันหลัง trustProxies ทำงานแล้ว
status: open
blocked-by: ["04-trust-proxies"]
---

# 06: Login/SSO throttle ใต้ NAT

## Question

หลัง ticket 04 throttle นับ IP จริงแล้ว แต่ถ้าผู้ใช้จำนวนมากอยู่หลัง NAT เดียวกัน (เครือข่ายมหาลัย / อาคารเดียวกัน) `throttle:5,1` ของ `POST /auth/login` และ SSO exchange จะยังนับรวมกันเป็น 5 ครั้ง/นาทีต่อ IP สาธารณะ — ในเหตุการณ์ 1,000 คนเข้าพร้อมกันคนส่วนใหญ่จะได้ 429 — bucket ควรคีย์ด้วยอะไร และค่าที่เหมาะคือเท่าไหร่?

ใช้ skill `grill-me` — ถามทีละข้อพร้อมคำตอบที่แนะนำ

## สิ่งที่รู้แล้ว (2026-12-08, HEAD `03e84a3`)

- route login / SSO exchange ไม่มี limiter เพิ่มใน controller (grep `RateLimiter|tooManyAttempts|ip()` ใน `AuthController`, `SsoController` ไม่พบ) → พึ่ง `throttle:5,1` ระดับ route อย่างเดียว (`routes/api.php:50, 54, 58`)
- Laravel คีย์ด้วย `route domain|IP` เมื่อไม่มี user authenticated (`ThrottleRequests.php:224-229`)
- ไม่มี global api limiter: `apiLimiter` เป็น `null` จนกว่าจะเรียก `throttleApi()` (`vendor/…/Configuration/Middleware.php:119, 497`) และ `bootstrap/app.php` ไม่ได้เรียก
- `POST /auth/register` ไม่มี throttle (`routes/api.php:49`) — ประเด็นแยก แต่เกี่ยวกับรูปแบบของชุด auth

## ทางเลือกตั้งต้น (รอ grill — ยังไม่มีมติ)

- **A.** นิยาม `RateLimiter::for('login', …)` คู่ email+IP (กัน brute-force รายบัญชี แบบ default ของ Breeze) แล้วอีกชั้นราย IP ที่สูงกว่า 5 เพื่อกัน spray — แก้ทั้งสองเป้าหมายแต่เพิ่ม code path ใหม่ใน `AppServiceProvider`
- **B.** คงคีย์ตาม IP เพียงแต่ขยับ `5,1` ให้สูงขึ้น — ง่ายสุด แต่ต้องเลือกตัวเลขจากสมมติฐานเรื่อง NAT
- **C.** คงเดิม — ยอมรับว่าผู้ใช้ใต้ NAT เดียวกันติดกัน

ข้อควรคิดตอน grill: SSO exchange (Keycloak / Google) ไม่มี email ใน request — คีย์ด้วยอะไร · ค่าที่เลือกต้องไม่ขัด SRS v2 เรื่อง throttle และ 429 contract ของ frontend · `throttle:5,1` ถูกประกาศเป็นกติกาไว้ใน AGENTS.md "Throttle: `5,1` on login/booking/confirm" → ถ้าเปลี่ยนต้องปรับเอกสารด้วย

## ต้องมีก่อน grill

- ผล ticket 05 / 04 ว่า client จริงกระจาย IP แค่ไหน (จาก access log หลัง trust) หรือความรู้ของ owner เรื่องเครือข่ายมหาลัย
- ถ้าปรากฏว่า client ไม่ได้อยู่หลัง NAT ร่วม → ปิด ticket นี้ว่า "ไม่จำเป็น"

## Out of scope

- throttle ของ route ที่ authenticate แล้ว (คีย์ตาม user อยู่แล้ว)
- `images.file` `throttle:10,1` ต่อ user

## Resolution

*(รอ ticket 04 + claim — ตัดสินแล้วเขียนที่นี่ → `status: closed` → append 1 บรรทัดใน "Decisions so far" ของ map)*
