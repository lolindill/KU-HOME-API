<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BookingConfirmation;
use App\Models\BookingRoom;
use App\Models\HousekeepingTask;
use App\Models\Image;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * 🖼️ Image Controller (19/08/26) — ให้บริการไฟล์รูปผ่าน signed URL
 *
 * draft upload() ถูกถอดออกแล้ว — รูปถูกสร้างผ่าน flow ของเจ้าของเสมอ
 * (ปัจจุบัน: POST /bookings/{id}/confirm สร้าง slip Image ผูกกับ confirmation
 *  และ POST /profile/avatar สร้าง avatar Image ผูกกับ user)
 *
 * 🔐 (26/10/26) กติกาสิทธิ์ — token + signature คุมคู่กัน (2 ชั้น):
 *   admin ผ่านทุกประเภท · เจ้าของตาม imageable:
 *   - BookingConfirmation (สลิป) / BookingRoom (check-in evidence) → เจ้าของ booking
 *     (org booking user_id = null → admin เท่านั้น เหมือน semantics ของ BookingController::showById)
 *   - HousekeepingTask (รูปก่อน/หลังเก็บ) → assigned_to
 *   - 🖼️ (11/11/26) User (รูปโปรไฟล์ avatar) → เจ้าของโปรไฟล์เอง
 *   - type อื่น/ไม่รู้จัก → admin เท่านั้น (fail-closed)
 */
class ImageController extends Controller
{
    /**
     * GET /api/v1/images/{image}/file?expires=...&signature=...
     *
     * 🔐 auth:sanctum + signed (ดู middleware ใน routes/api.php) — ผู้ขอต้องเป็น
     *    เจ้าของรูปตาม imageable หรือ admin เท่านั้น
     *    🪪 (02/12/26, housekeeping-head-verify) ข้อยกเว้นเดียว: รูปงานแม่บ้าน (HousekeepingTask)
     *    หัวหน้าแม่บ้านดูได้ด้วย — ตรวจรับงานต้องเห็นหลักฐาน before/after
     *    (รูปอื่น — สลิป/evidence/avatar — ยังเข้มเดิม เจ้าของหรือ admin เท่านั้น)
     *    และ route นี้ exempt RequireJsonAccept เพื่อให้ fetch ที่ส่ง Accept: image/* โหลดได้
     *    (frontend ใช้ fetch + Authorization header + blob URL — <img src> ใส่ token ไม่ได้)
     */
    public function show(Request $request, Image $image)
    {
        $user = $request->user('sanctum');

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'กรุณาเข้าสู่ระบบก่อน',
            ], 401);
        }

        $imageable = $image->imageable;

        $ownerId = match (true) {
            $imageable instanceof BookingConfirmation => $imageable->booking?->user_id,
            $imageable instanceof BookingRoom => $imageable->booking?->user_id,
            $imageable instanceof HousekeepingTask => $imageable->assigned_to,
            // 🖼️ รูปโปรไฟล์ (avatar) → เจ้าของโปรไฟล์เอง
            $imageable instanceof User => $imageable->id,
            default => null,
        };

        // 🪪 (02/12/26) หัวหน้าแม่บ้านดูรูปงานแม่บ้านได้ (evidence ของการตรวจรับ) — เคสอื่นยังเข้มเดิม
        $headMayView = $imageable instanceof HousekeepingTask && $user->role === 'housekeeping_head';

        if ($user->role !== 'admin' && $user->id !== $ownerId && ! $headMayView) {
            return response()->json([
                'status' => 'error',
                'message' => 'คุณไม่มีสิทธิ์ดูรูปภาพนี้ (เฉพาะเจ้าของหรือผู้ดูแลระบบ)',
            ], 403);
        }

        if (! Storage::disk($image->disk)->exists($image->path)) {
            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบไฟล์รูป (อาจถูกลบไปแล้วตามรอบการเก็บกวาด)',
            ], 404);
        }

        // stream ไฟล์ inline พร้อม Content-Type ที่บันทึกไว้ตอนอัปโหลด
        return Storage::disk($image->disk)->response($image->path, null, [
            'Content-Type' => $image->mime_type ?? 'application/octet-stream',
        ]);
    }
}
