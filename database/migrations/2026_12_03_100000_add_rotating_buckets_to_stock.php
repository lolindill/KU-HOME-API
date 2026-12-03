<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🧺 สต๊อกหมุนเวียน (ผ้า/ลินิน) — REQ-051/052 (03/12/26)
 *
 *    1. stock_inventories:
 *       - kind = consumable | rotating (string + validate ที่ app — ไม่ใช้ DB enum เพื่อให้ PG/SQLite เหมือนกัน)
 *       - qty_clean / qty_in_room / qty_laundry (ใช้เฉพาะ rotating · quantity = ผลรวม 3 ช่อง)
 *    2. stock_movements:
 *       - action (transfer action ของ rotating · consumable = null)
 *       - from_bucket / to_bucket (null = นอกระบบ: purchase เข้าจากนอก · ตัดออกไปนอก)
 *       - qty (จำนวนชิ้นที่ action ย้าย — ส่วนเพิ่มจาก ticket เพราะ delta ของ transfer ภายใน = 0)
 *    🧭 delta / quantity_before / quantity_after = การเปลี่ยนของ "ยอดรวม" เสมอ
 *       → summary in/out, SuppliesReportData, cleanup ใช้ได้เหมือนเดิมไม่ต้องแก้
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->string('kind', 20)->default('consumable')->after('category');
            $table->integer('qty_clean')->default(0)->after('quantity');
            $table->integer('qty_in_room')->default(0)->after('qty_clean');
            $table->integer('qty_laundry')->default(0)->after('qty_in_room');

            $table->index('kind');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('action', 30)->nullable()->after('reason');
            $table->string('from_bucket', 20)->nullable()->after('action');
            $table->string('to_bucket', 20)->nullable()->after('from_bucket');
            // 🧺 จำนวนชิ้นที่ action ย้าย — จำเป็นเพราะ transfer ภายใน (issue/send) มี delta = 0
            //    receive_laundry: qty = ชิ้นที่กลับเข้า clean · ผ้าเสีย = −delta
            $table->integer('qty')->nullable()->after('to_bucket');

            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['action', 'created_at']);
            $table->dropColumn(['action', 'from_bucket', 'to_bucket', 'qty']);
        });

        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'qty_clean', 'qty_in_room', 'qty_laundry']);
        });
    }
};
