<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🎟️ ค่าส่วนลดแยกตามประเภทห้องในโค้ดเดียว — owner 2026-12-02
 *
 *    โค้ด 1 ตัวมี 2 แบบ (เลือกได้แบบเดียว):
 *    - แบบ A (เดิม): `value` ค่าเดียว + `room_type_ids` (null = ทุกประเภท)
 *    - แบบ B (ใหม่): `room_type_values` = [{room_type_id, value}, ...] — `value` ระดับโค้ด = null
 *      และ `room_type_ids` ถูก derive จาก key ของ map (isEligible/โควตาไม่ต้องแก้)
 *    ความหมายของ value รายแถวตาม `type` เดิม (percent 1–100 · fixed ≥ 1 · set_room_price ≥ 0)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $table) {
            $table->json('room_type_values')->nullable()->after('room_type_ids');
            $table->integer('value')->nullable()->change();
        });
    }

    /**
     * ⚠️ rollback จะล้มถ้ามีโค้ดแบบ B ค้างอยู่ (value = null ขัด NOT NULL) — ตั้งใจไม่เดาค่าแทน
     *    เพราะเป็นเงื่อนไขราคาที่บิลถือสิทธิ์อยู่จริง
     */
    public function down(): void
    {
        Schema::table('discounts', function (Blueprint $table) {
            $table->integer('value')->nullable(false)->change();
            $table->dropColumn('room_type_values');
        });
    }
};
