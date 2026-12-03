# 🏷️ Stock categories — master table + CRUD API (plan)

> สถานะ: **implemented** (03/12/26, branch `stock-categories`) · มติ owner ล็อกแล้ว 4 ข้อ (ด้านล่าง) · `StockCategoryTest` 11 เคส + full suite 1145 passed

## ปัญหา

`stock_inventories.category` เป็น free-text (`nullable|string|max:100`) — ไม่มีตาราง ไม่มี endpoint เพิ่ม/ลิสต์หมวด
→ พิมพ์ต่างนิดเดียว (`Linen` vs `linen`) กลายเป็นคนละหมวด · FE ต้อง derive รายการหมวดเองจาก `GET /stock` · สร้างหมวดล่วงหน้าไม่ได้

จุดที่อ่าน/เขียน `category` วันนี้:

- `StockController::store` / `update` (เขียน) · `index` filter `?category=` · `allMovements` filter `?category=` (ผ่าน `whereHas`)
- `StoreStockInventoryRequest` / `UpdateStockInventoryRequest` / `ListStockMovementsRequest`
- `SuppliesReportData` (filter + คอลัมน์ `category` ในรายงานวัสดุ xlsx/pdf)
- tests: `StockTest`, `StockMovementFilterTest`, `SuppliesReportDataTest`

## มติ (owner 03/12/26 — ห้าม re-litigate)

1. **FK + ชื่อใน JSON:** `stock_inventories.stock_category_id` (FK restrict) · JSON ของ stock ยังมี `category` = ชื่อหมวด (string|null) → FE เดิมอ่านได้เหมือนเดิม · filter รับได้ทั้งชื่อและ id
2. **ผู้จัดการหมวด = admin + staff** (ชุดเดียวกับที่เขียน `/stock` ได้) · housekeeping อ่านอย่างเดียว · housekeeping_head ไม่มีสิทธิ์ stock (คงเดิม)
3. **ลบ = toggle + delete เฉพาะที่ไม่ถูกใช้:** `PATCH .../toggle` สลับ `is_active` · `DELETE` ได้เมื่อไม่มี stock row ใดอ้างอิง (**นับรวม soft-deleted**) ไม่งั้น 422
4. **Backfill อัตโนมัติ:** migration สร้างหมวดจากค่า `category` เดิมบน prod (trim + รวมแบบ case-insensitive) แล้วผูก FK ให้ทุกแถว

## Design

### Schema — migration `2026_12_03_120000_create_stock_categories_table.php`

- `stock_categories`: `id` uuid PK · `name` string(100) · `sort_order` int default 0 · `is_active` boolean default true · timestamps
  - unique แบบ case-insensitive: `CREATE UNIQUE INDEX stock_categories_name_lower_unique ON stock_categories (LOWER(name))` ผ่าน `DB::statement` (รองรับทั้ง pgsql และ sqlite)
- `stock_inventories.stock_category_id` uuid nullable + FK `restrictOnDelete` + index
- **Backfill (ใน `up()` ผ่าน `DB::table` — ไม่ใช้ model):**
  1. ดึง `category` ทุกแถว (รวม soft-deleted) ที่ trim แล้วไม่ว่าง
  2. group ตาม `LOWER(TRIM(category))` → ชื่อที่ใช้ = spelling ที่พบบ่อยสุดในกลุ่ม (เสมอ → เรียงตัวอักษรตัวแรก)
  3. insert `stock_categories` (`is_active = TRUE` เขียนแบบ raw ตาม PgBoolean rule) → update `stock_category_id` ของทุกแถวในกลุ่ม
  4. แถวที่ว่าง/null → `stock_category_id = null`
- จากนั้น **drop column `category`** (ชื่อมาจาก relation แทน — single source of truth)
- `down()`: เพิ่ม `category` string คืน → เติมชื่อจาก join → drop FK/column → drop table

### Models

- ใหม่ `App\Models\StockCategory`: `HasUuids` · `is_active` cast `PgBoolean` · `hasMany(StockInventory)` · scope `active()`
- `StockInventory`:
  - `belongsTo(StockCategory, 'stock_category_id')` ชื่อ relation `stockCategory`
  - accessor `category` (append) = `$this->stockCategory?->name` · ซ่อน relation `stockCategory` ใน JSON เพื่อคง shape เดิม
  - `fillable`: เอา `category` ออก ใส่ `stock_category_id`
  - query ที่คืน stock หลายแถว (`index`, `allMovements`, `rotatingSummary`, report) ต้อง `with('stockCategory')` กัน N+1

### Resolver (จุดเดียว)

`StockCategory::resolve(?string $id, ?string $name): ?StockCategory` — ใช้ทั้ง write และ filter

- ส่ง `stock_category_id` → หาด้วย id · ส่ง `category` (ชื่อ) → หาแบบ `LOWER(name) = LOWER(trim(?))`
- ส่งทั้งคู่แต่ไม่ตรงกัน → 422 · ชื่อ `all` / `ทั้งหมด` = ไม่กรอง (คงพฤติกรรมเดิมของ filter)

### Stock write (`POST /stock`, `PUT /stock/{id}`)

- รับ `stock_category_id` (uuid) **หรือ** `category` (ชื่อ — backward compat) · ส่ง `null` = ล้างหมวด
- ชื่อ/ id ที่ไม่มีในระบบ → **422** "ไม่พบหมวดหมู่สินค้า" (⚠️ **breaking:** เดิมพิมพ์อะไรก็ได้ — ต้องสร้างหมวดก่อน)
- หมวด `is_active = false` → 422 เมื่อ **เปลี่ยนไปใช้** · แถวที่อยู่ในหมวดนั้นอยู่แล้ว `PUT` ช่องอื่นได้ปกติ

### Filters

- `GET /stock`, `GET /stock/movements`, `GET /reports/supplies/export` รับ `category` (ชื่อ, case-insensitive) และ `category_id` (uuid) เพิ่ม
- ชื่อที่ไม่มีอยู่ → ผลว่าง (ไม่ 422 — คงพฤติกรรม filter เดิม)

### Category endpoints — controller ใหม่ `StockCategoryController`

| Method | Path | Role | หมายเหตุ |
|---|---|---|---|
| GET | `/stock/categories` | admin, staff, housekeeping | เรียง `sort_order, name` · `?active=1` เฉพาะที่เปิด · แต่ละตัวมี `items_count` (นับเฉพาะ stock ที่ยังไม่ถูกลบ) |
| POST | `/stock/categories` | admin, staff | `name` required max:100 unique (case-insensitive, trim) not_in:`all`,`ทั้งหมด` · `sort_order` nullable int ≥ 0 |
| PUT | `/stock/categories/{id}` | admin, staff | rename / sort_order — rename มีผลกับทุก stock ทันที (FK) |
| PATCH | `/stock/categories/{id}/toggle` | admin, staff | สลับ `is_active` |
| DELETE | `/stock/categories/{id}` | admin, staff | 422 ถ้ามี stock (รวม soft-deleted) อ้างอิง → แนะนำให้ toggle แทน |

- route `/stock/categories` ไม่ชน `/stock/{id}` อยู่แล้ว (`{id}` มี `where` uuid) แต่วางไว้ก่อนเพื่อความชัด
- Form Requests: `StoreStockCategoryRequest` / `UpdateStockCategoryRequest` · in-controller role re-check ตาม pattern `authorizeRead`/`authorizeWrite` ของ `StockController`
- ข้อความ response ภาษาทางการ (ตาม convention 01/12/26)

## Tests

- ใหม่ `StockCategoryTest`: CRUD ครบ · role matrix (housekeeping อ่านได้/เขียน 403 · housekeeping_head 403) · unique case-insensitive + trim · ชื่อสงวน `all` · toggle · delete ไม่ถูกใช้ 200 / ถูกใช้ 422 / ถูกใช้โดย soft-deleted 422 · rename แล้ว `GET /stock` เห็นชื่อใหม่
- `StockTest`: สร้างด้วย `stock_category_id` · สร้างด้วยชื่อ (compat, case-insensitive) · ชื่อไม่มี → 422 · หมวด inactive → 422 · ส่ง id+ชื่อไม่ตรง → 422 · `null` ล้างหมวด · JSON ยังมี `category` เป็นชื่อ
- อัปเดต fixtures ใน `StockTest`, `StockMovementFilterTest`, `SuppliesReportDataTest` ให้สร้าง `StockCategory` ก่อน + เพิ่มเคส filter `category_id`
- ใหม่ `StockCategoryFactory`
- Backfill: test ที่ insert ข้อมูล legacy (`Linen`, ` linen `, `Linen`, `Amenities`, null) ลงตารางก่อน migration แล้วรัน migration นี้ตรง ๆ → ได้ 2 หมวด (`Linen`, `Amenities`) ผูกครบ + soft-deleted ถูกผูกด้วย

## Docs

- `docs/api_guide.md`: หัวข้อ stock (field `stock_category_id`, filter ใหม่, 422 ใหม่) + หัวข้อใหม่ stock categories + แถว `supplies` ในตารางรายงาน
- `docs/api_patches/`: FE patch note — **breaking:** หมวดต้องมีอยู่ก่อน · FE ควรเปลี่ยน input หมวดเป็น dropdown จาก `GET /stock/categories?active=1`
- `cline.md`: หัวข้อ "🏷️ Stock categories" + มติ 4 ข้อ · `AGENTS.md`: 1 บรรทัดใน Critical Conventions

## ลำดับงาน

1. migration + `StockCategory` model + factory + backfill test
2. `StockInventory` relation/accessor + resolver + write path + filters (stock, movements, report)
3. `StockCategoryController` + Form Requests + routes
4. tests ทั้งหมดเขียว (`php artisan test`) + `vendor/bin/pint --dirty`
5. docs + patch note

## ก่อน deploy

- รัน query ดูค่า `category` บน prod ก่อน (ดูว่าจะถูกรวมเป็นกี่หมวด/สะกดแบบไหน):
  `php artisan tinker --execute "foreach (DB::table('stock_inventories')->selectRaw('category, count(*) c')->groupBy('category')->get() as \$r) { echo var_export(\$r->category, true) . ' | ' . \$r->c . PHP_EOL; }"`
- ทดสอบ migration (up + down) กับ **PostgreSQL** อย่างน้อย 1 ครั้ง (functional unique index + raw boolean) — test suite รันบน SQLite เท่านั้น
- ส่ง patch note ให้ FE ก่อน sync main (`bash scripts/sync-main.sh`) เพราะชื่อหมวดที่ไม่มีจะโดน 422
