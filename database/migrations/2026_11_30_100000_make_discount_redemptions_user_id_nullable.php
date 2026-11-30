<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🎟️ discount_redemptions.user_id → nullable — owner decision 2026-11-30
 *
 *    บิล userless (walk-in โหมด B / บิลหน่วยงาน — bookings.user_id = null) ใส่โค้ดส่วนลดแล้ว
 *    insert redemption ชน NOT NULL → HTTP 500 (finding ใน api_guide ticket 08/09 รอ owner ตัดสิน)
 *    มติ: ให้ใช้โค้ดได้ — slot ของบิล userless เก็บ user_id = null · นับโควตารวม (max_uses) ตามปกติ
 *    · ข้ามโควตาต่อคน (max_uses_per_user) เพราะไม่มีเจ้าของให้นับ (ตรวจใน DiscountService)
 *
 *    FK users คงเดิม (null ผ่าน FK ได้)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discount_redemptions', function (Blueprint $table) {
            $table->uuid('user_id')->nullable()->change();
        });
    }

    /**
     * ⚠️ rollback จะล้มถ้ามี redemption ของบิล userless ค้างอยู่ (null ขัด NOT NULL) — ตั้งใจไม่ลบ
     *    แถวทิ้งเงียบ ๆ เพราะเป็น slot ที่บิลถืออยู่จริง (held/used = หลักฐานการเงิน)
     */
    public function down(): void
    {
        Schema::table('discount_redemptions', function (Blueprint $table) {
            $table->uuid('user_id')->nullable(false)->change();
        });
    }
};
