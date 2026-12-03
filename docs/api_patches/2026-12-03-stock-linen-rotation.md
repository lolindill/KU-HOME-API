# 📢 API Patch Notes (Frontend) — 🧺 สต๊อกผ้าหมุนเวียน (2026-12-03)

> **สำหรับ:** ทีม Frontend (`ku-home`) — หน้า `/admin/stock` แท็บหมุนเวียน (ตอนนี้ใช้ mock)
> **ครอบคลุม:** branch `stock-linen-rotation` · REQ-051/052
> **รายละเอียดเต็ม:** `docs/api_guide.md` หัวข้อ "ระบบจัดการสต็อกสินค้า" ข้อ 9–10

---

## ⚡ TL;DR — FE ต้องทำอะไร

| # | หัวข้อ | ประเภท | ผลกระทบ / สิ่งที่ FE ต้องทำ |
|---|---|---|---|
| 1 | 🟢 **stock object มี field เพิ่ม** | Additive | `kind` (`consumable`\|`rotating`), `qty_clean`, `qty_in_room`, `qty_laundry` (consumable = 0) |
| 2 | 🟢 **`POST /stock/{id}/transfer`** | Feature | ย้ายผ้า 5 action — แทน logic ใน mock |
| 3 | 🟢 **`GET /stock/rotating/summary?days=30`** | Feature | แถบ flow 1→5 — **เลิกคำนวณเองจาก movement log** |
| 4 | 🟢 **`GET /stock?kind=rotating`** | Additive | กรองเฉพาะผ้าหมุนเวียนสำหรับแท็บ |
| 5 | 🟡 **`status` ของผ้าคิดจาก `qty_clean`** | Behavior | ผ้าที่ยอดรวมเยอะแต่ผ้าสะอาดหมด = `out` · `?status=` กรองตามกติกาเดียวกัน |
| 6 | 🔴 **rotating: `adjust` และ `PUT` ที่ส่ง `quantity` → 422** | Guard ใหม่ | ฟอร์มแก้ไขผ้าต้องซ่อนช่องจำนวน · แก้ชื่อ/หมวด/par ได้ตามเดิม |
| 7 | 🔴 **`PUT` ที่ส่ง `kind` → 422** | Guard ใหม่ | เลือก `kind` ได้ตอนสร้างเท่านั้น |
| 8 | 🟡 **housekeeping เรียก transfer ได้ 4 action** | สิทธิ์ | แสดงปุ่ม เบิกเข้าห้อง / ส่งซัก / รับกลับ / แจ้งผ้าเสีย ให้แม่บ้าน · ซ่อนปุ่ม "ซื้อเพิ่ม" (`purchase` → 403) |

---

## 🧺 Flow

```
           purchase (+)
               │
               ▼
        ┌─────────────┐  issue_to_room   ┌─────────────┐
        │  qty_clean  │ ───────────────▶ │ qty_in_room │
        └─────────────┘                   └─────────────┘
               ▲                                 │ send_laundry
               │ receive_laundry                 ▼
               │                          ┌─────────────┐
               └───────────────────────── │ qty_laundry │
                                          └─────────────┘
   report_damaged (from: clean|in_room|laundry) / damaged_qty → ตัดออกทันที
```

## สร้างรายการผ้า

```json
POST /api/v1/stock
{ "item_name": "ผ้าเช็ดตัว", "kind": "rotating", "quantity": 120, "unit": "ผืน", "reorder_point": 40 }
```
→ `qty_clean = 120` · `reorder_point` = par ผ้าสะอาดขั้นต่ำ

## Transfer

```json
POST /api/v1/stock/{id}/transfer
{ "action": "receive_laundry", "qty": 40, "damaged_qty": 2, "notes": "ร้านซักรอบเช้า" }
```

| action | body | ผล |
|---|---|---|
| `issue_to_room` | `qty` | clean → in_room |
| `send_laundry` | `qty` | in_room → laundry |
| `receive_laundry` | `qty`, `damaged_qty?` | laundry −(qty+damaged) · clean +qty |
| `report_damaged` | `qty`, `from` (required) | ตัดออกจากช่อง `from` |
| `purchase` | `qty` | clean +qty (admin/staff) |

- Response: `{ status, message, data: <item>, stock: <item>, movement }` — รูปแบบเดียวกับ `adjust`
- 422 เมื่อ: รายการเป็น consumable · ยอดต้นทางไม่พอ · ส่ง `damaged_qty` > 0 กับ action อื่น · `report_damaged` ไม่มี `from`
- movement มี field ใหม่ `action`, `from_bucket`, `to_bucket`, `qty` (consumable = `null`) · ใช้แสดงประวัติในแท็บได้

## Summary

```json
GET /api/v1/stock/rotating/summary?days=30
{ "status": "success", "data": { "clean": 380, "in_room": 360, "laundry": 205, "days": 30, "received": 1240, "purchased": 50, "cut_out": 18 } }
```

- `days` 1–365 (default 30) · นอกช่วง → 422
- ยอด 3 ช่อง = ยอดปัจจุบันของรายการที่ยังไม่ถูกลบ · `received`/`purchased`/`cut_out` = ยอดไหลในช่วง `days` วัน (นับรายการที่ถูกลบไปแล้วด้วย)
