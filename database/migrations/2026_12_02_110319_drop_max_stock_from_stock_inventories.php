<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 📦 ตัด column `max_stock` ออกจาก stock_inventories (2026-12-02)
 *
 *    - หลังตัดคอลัมน์ สต็อกสูงสุด/จุดสั่งซื้อ/สเตตัส ออกจากรายงานวัสดุสิ้นเปลืองแล้ว
 *      field max_stock ไม่ถูกใช้ต่อในระบบ — ถอดทั้ง column/model/validation/api_guide
 *    - derived status ('ok'/'low'/'out') ใช้ reorder_point เพียงพอ ไม่เกี่ยวกับ max_stock
 *    - down(): เติม column กลับแบบ nullable (ข้อมูลเดิมไม่กลับมา)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->dropColumn('max_stock');
        });
    }

    public function down(): void
    {
        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->integer('max_stock')->nullable()->after('reorder_point');
        });
    }
};
