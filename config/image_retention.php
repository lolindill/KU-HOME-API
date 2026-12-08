<?php

/**
 * 🖼️ Image Retention Configuration — KU HOME API
 *
 *    Config อายุการเก็บรักษารูป (retention) ของ app:cleanup-images (schedule รายวัน 02:30 ผ่าน routes/console.php)
 *    ปรับค่าได้ผ่าน .env โดยไม่ต้องแก้โค้ด หรือใช้ config:cache ใน production
 *
 *    อ้างอิง: wayfinder/booking-burst-hardening ticket 02 — ย้าย env() ใน CleanupImages เข้า config
 *    (เดิม command อ่าน env() ตรง ๆ — พอมีคนเปิด config:cache env() คืน null แล้ว retention
 *     กลายเป็น default เงียบ ๆ ทั้งที่ .env ตั้งค่าไว้)
 */
return [

    // =========================================================
    // 💸 สลิปของ confirmation ที่ถูก rejected เก็บ N วัน (default 30)
    //    ⚠️ สลิป verified เป็นหลักฐานการเงิน — ห้ามลบอัตโนมัติเสมอ ไม่ขึ้นกับค่านี้
    // =========================================================
    'slip_days' => (int) env('SLIP_RETENTION_DAYS', 30),

    // =========================================================
    // 🛎️ หลักฐานการเข้าพัก check-in เก็บ N วัน (default 365 = 1 ปี — REQ-033)
    // =========================================================
    'checkin_evidence_days' => (int) env('CHECKIN_EVIDENCE_RETENTION_DAYS', 365),

    // =========================================================
    // 🧹 รูปแม่บ้าน (HousekeepingTask) เก็บ N วัน (default 90 — REQ-048)
    // =========================================================
    'housekeeping_photo_days' => (int) env('HOUSEKEEPING_PHOTO_RETENTION_DAYS', 90),
];
