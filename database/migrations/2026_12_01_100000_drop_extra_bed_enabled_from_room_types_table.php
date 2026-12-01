<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 🛏️ drop room_types.extra_bed_enabled — owner decision 2026-12-01
 *
 *    "ไม่มีเตียงเสริม" = max_extra_beds = 0 ค่าเดียวพอ — flag เดิมไม่เคยถูกตรวจที่ write path ใด
 *    และขัดกับ max_extra_beds ได้ (enabled=false แต่ max=2) · max_extra_beds เป็น NOT NULL DEFAULT 0
 *    อยู่แล้วตั้งแต่ create_room_types (ไม่มี "null = ไม่จำกัด" จริงใน DB)
 *
 *    wire format คงเดิม: RoomType JSON ยังมี extra_bed_enabled เป็น computed (max_extra_beds > 0)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn('extra_bed_enabled');
        });
    }

    /**
     * rollback: คืน column + backfill จาก max_extra_beds (ค่าเดิมที่ขัดกันกู้ไม่ได้ — ตั้งใจ)
     */
    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->boolean('extra_bed_enabled')->default(false);
        });

        DB::statement('UPDATE room_types SET extra_bed_enabled = (max_extra_beds > 0)');
    }
};
