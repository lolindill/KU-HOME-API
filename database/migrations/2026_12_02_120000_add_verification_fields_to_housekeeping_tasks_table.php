<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 🧹 (2026-12-02, housekeeping-head-verify) — สนามตรวจรับงานแม่บ้าน
 *
 *    pending_verification → done (ตรวจผ่าน) / rejected (ตีกลับ)
 *    - verified_by / verified_at  = ผู้ตรวจรับ (housekeeping_head + admin + staff) ตอน verify
 *    - verification_note          = เหตุผลตีกลับ (required ตอน reject) — เคลียร์ทุกครั้งที่ส่งตรวจใหม่
 *    - nullable ทั้งหมด → ข้อมูล task 'done' เดิมอยู่รอด ไม่ต้อง migrate:fresh
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('housekeeping_tasks', function (Blueprint $table) {
            $table->foreignUuid('verified_by')->nullable()->constrained('users')->after('completed_at');
            $table->timestamp('verified_at')->nullable()->after('verified_by');
            $table->text('verification_note')->nullable()->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('housekeeping_tasks', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
            $table->dropColumn(['verified_by', 'verified_at', 'verification_note']);
        });
    }
};
