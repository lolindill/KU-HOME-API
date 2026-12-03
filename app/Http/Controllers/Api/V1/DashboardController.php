<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AssignTaskRequest;
use App\Http\Requests\StoreHousekeepingTaskRequest;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * 🧹 Housekeeping Dashboard Controller (Phase A refactor — 15/07/26 · 🪪 verification 2026-12-02)
 *
 *    Endpoint map:
 *      GET    /dashboard/tasks               (admin|head)   — listTasks (+ filter ?status=&type=)
 *      POST   /dashboard/tasks               (admin)        — createTask (manual: daily/monthly/group/pre_checkin)
 *      PUT    /dashboard/tasks/{id}/assign   (admin)        — assignTask (skip accepted)
 *      GET    /dashboard/tasks/unassigned    (admin|hk)     — unassignedTasks
 *      POST   /dashboard/tasks/{id}/accept   (admin|hk)     — acceptTask
 *      PATCH  /dashboard/tasks/{id}/status   (admin|hk)     — updateStatus (by task_id — in_progress|pending_verification เท่านั้น)
 *      POST   /dashboard/tasks/{id}/verify   (admin|staff|head) — verifyTask — pending_verification → done + room → available
 *      POST   /dashboard/tasks/{id}/reject   (admin|staff|head) — rejectTask — pending_verification → rejected (+verification_note)
 *      POST   /dashboard/tasks/{id}/photos   (admin|hk)     — uploadPhoto
 *      GET    /dashboard/tasks/{id}/photos   (admin|hk|head) — listPhotos (head ดูหลักฐานเพื่อตรวจ)
 *
 *    🪪 (2026-12-02, housekeeping-head-verify): แม่บ้านกดเสร็จ → งานเข้า pending_verification
 *    — "done" ต้องผ่านการตรวจรับเสมอ (head + admin + staff) · hook ห้อง → available ย้ายมาอยู่
 *    ที่ verifyTask · role `housekeeping_head` = **ตรวจอย่างเดียว** (มติแก้ 02/12/26 — ถอด
 *    assign + สิทธิ์แม่บ้านทั้งหมดแล้ว) เหลือแค่ list + verify/reject + ดูรูปหลักฐาน
 *
 *    Fix S-B2: updateStatus ใช้ task_id แทน room_id (กันสับสนเมื่อมีหลาย task/ห้อง)
 *    Fix S-B4: แยก routes admin vs housekeeper + defense-in-depth role check ในทุก method
 *    Fix L3 (เขียนใหม่): guard `done → *` ทำงานจริง อยู่ใน HousekeepingTask::transitionStatus()
 */
class DashboardController extends Controller
{
    // ============================================
    // 🔐 Admin endpoints
    // ============================================

    /**
     * List ทุก housekeeping task + filter ?status=&type=
     */
    public function listTasks(Request $request)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'housekeeping_head'], true)) {
            return $this->forbidden('ต้องเป็นแอดมินหรือหัวหน้าแม่บ้านถึงจะดูรายการงานทั้งหมดได้');
        }

        $query = HousekeepingTask::with(['room.roomType', 'assignee']);

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($type = $request->input('type')) {
            $query->where('task_type', $type);
        }

        $tasks = $query->orderBy('created_at', 'asc')->get()
            ->map(fn ($t) => $this->serializeTask($t));

        return response()->json([
            'status' => 'success',
            'message' => 'Housekeeping tasks fetched successfully',
            'total_tasks' => $tasks->count(),
            'tasks' => $tasks,
        ]);
    }

    /**
     * Manual create task — admin สร้าง daily/monthly/group/pre_checkin เอง
     */
    public function createTask(StoreHousekeepingTaskRequest $request)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'admin') {
            return $this->forbidden('ต้องเป็นแอดมินเท่านั้นถึงจะสร้างงานได้');
        }

        $validated = $request->validated();

        try {
            DB::beginTransaction();

            // Fix S-B2: กัน duplicate active task ในห้องเดียวกัน
            //    🪪 (02/12/26) งานรอตรวจ (pending_verification) / โดนตีกลับ (rejected) ยังกิน slot ด้วย
            $activeExists = HousekeepingTask::where('room_id', $validated['room_id'])
                ->whereIn('status', HousekeepingTask::ACTIVE_STATUSES)
                ->exists();
            if ($activeExists) {
                throw new \Exception('ห้องนี้มีงานที่กำลังดำเนินการอยู่แล้ว กรุณาปิดงานเดิมก่อนสร้างใหม่', 422);
            }

            $task = HousekeepingTask::create([
                'id' => Str::uuid(),
                'room_id' => $validated['room_id'],
                'task_type' => $validated['task_type'] ?? 'daily',
                'status' => 'unassigned',
                'notes' => $validated['notes'] ?? null,
                'scheduled_for' => $validated['scheduled_for'] ?? null,
            ]);

            DB::commit();

            $task->load(['room.roomType', 'assignee']);

            return response()->json([
                'status' => 'success',
                'message' => 'สร้างงาน housekeeping สำเร็จแล้ว',
                'task' => $this->serializeTask($task),
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Create housekeeping task failed: '.$e->getMessage());
            $statusCode = $e->getCode();
            $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 400;

            $message = $statusCode === 422
                ? $e->getMessage()
                : 'เกิดข้อผิดพลาดในการสร้างงาน กรุณาลองใหม่อีกครั้ง';

            return response()->json(['status' => 'error', 'message' => $message], $statusCode);
        }
    }

    /**
     * Admin assign housekeeper ให้ task — skip accepted (status=accepted ตรงๆ)
     * 🪪 (02/12/26) head ตรวจอย่างเดียว — assign เป็นของ admin ล้วน (แก้มติเดิม)
     * re-assign งานโดนตีกลับ (rejected→accepted) ทำได้ผ่านทางนี้เช่นกัน
     */
    public function assignTask(AssignTaskRequest $request, $id)
    {
        $user = $request->user();
        if (! $user || $user->role !== 'admin') {
            return $this->forbidden('ต้องเป็นแอดมินเท่านั้นถึงจะ assign งานได้');
        }

        $validated = $request->validated();

        try {
            DB::beginTransaction();

            $task = HousekeepingTask::with(['room.roomType', 'assignee'])->findOrFail($id);
            $task->transitionStatus('accepted', $validated['assigned_to']);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Assign งานให้แม่บ้านเรียบร้อย',
                'task' => $this->serializeTask($task->fresh(['room.roomType', 'assignee'])),
            ]);

        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบงานที่ระบุในระบบ',
            ], 404);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Assign task failed: '.$e->getMessage());
            $statusCode = $e->getCode();
            $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 400;

            return response()->json([
                'status' => 'error',
                'message' => $statusCode === 422
                    ? $e->getMessage()
                    : 'เกิดข้อผิดพลาดในการ assign งาน กรุณาลองใหม่',
            ], $statusCode);
        }
    }

    // ============================================
    // 🧹 Shared endpoints — admin OR housekeeping (head ตรวจอย่างเดียว — ไม่อยู่กลุ่มนี้)
    // ============================================

    /**
     * List task ที่ยังไม่มีคนรับ (สำหรับ housekeeper dashboard)
     */
    public function unassignedTasks(Request $request)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'housekeeping'], true)) {
            return $this->forbidden('ต้องเป็นแอดมินหรือแม่บ้านถึงจะดูงานที่ยังไม่มีคนรับได้');
        }

        $tasks = HousekeepingTask::with(['room.roomType'])
            ->where('status', 'unassigned')
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(fn ($t) => $this->serializeTask($t));

        return response()->json([
            'status' => 'success',
            'message' => 'Unassigned tasks fetched successfully',
            'total_unassigned' => $tasks->count(),
            'tasks' => $tasks,
        ]);
    }

    /**
     * Housekeeper accept งาน — เซ็ต assigned_to = auth user + transition → accepted
     */
    public function acceptTask(Request $request, $id)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'housekeeping'], true)) {
            return $this->forbidden('ต้องเป็นแอดมินหรือแม่บ้านถึงจะ accept งานได้');
        }

        try {
            $task = HousekeepingTask::with(['room.roomType', 'assignee'])->findOrFail($id);

            // แม่บ้านไม่สามารถ accept งานที่ถูก assign ให้แม่บ้านคนอื่นไปแล้วได้
            if ($user->role === 'housekeeping' && $task->assigned_to !== null && $task->assigned_to !== $user->id) {
                return $this->forbidden('ไม่มีสิทธิ์รับงานนี้เนื่องจากมอบหมายให้ผู้อื่นแล้ว');
            }

            DB::beginTransaction();

            $task->transitionStatus('accepted', $user->id);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'รับงานเรียบร้อยแล้ว เริ่มทำได้เลย',
                'task' => $this->serializeTask($task->fresh(['room.roomType', 'assignee'])),
            ]);

        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบงานที่ระบุในระบบ',
            ], 404);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Accept task failed: '.$e->getMessage());
            $statusCode = $e->getCode();
            $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 400;

            return response()->json([
                'status' => 'error',
                'message' => $statusCode === 422
                    ? $e->getMessage()
                    : 'เกิดข้อผิดพลาดในการรับงาน กรุณาลองใหม่',
            ], $statusCode);
        }
    }

    /**
     * อัปเดต status ของ task — ใช้ task_id (Fix S-B2) ไม่ใช่ room_id
     * 🪪 (02/12/26, housekeeping-head-verify): รับเฉพาะ in_progress | pending_verification เท่านั้น
     *    — "done" ถูกถอดออกจากเส้นนี้ทุก role (ปิด bypass) ต้องผ่าน POST .../verify เสมอ
     */
    public function updateStatus(Request $request, $id)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'housekeeping'], true)) {
            return $this->forbidden('ต้องเป็นแอดมินหรือแม่บ้านถึงจะอัปเดตสถานะงานได้');
        }

        $validated = $request->validate([
            'status' => 'nullable|required_without_all:cleaning_check_1,cleaning_check_2,cleaning_check_3|in:in_progress,pending_verification',
            'cleaning_check_1' => 'nullable|boolean',
            'cleaning_check_2' => 'nullable|boolean',
            'cleaning_check_3' => 'nullable|boolean',
        ]);

        try {
            // Fix S-B2: ใช้ task_id แทน room_id — ไม่มี first() ที่จะเลือกผิด
            $task = HousekeepingTask::with(['room.roomType', 'assignee'])->findOrFail($id);

            // แม่บ้านอัปเดตสถานะได้เฉพาะงานที่ได้รับมอบหมายเท่านั้น (head = สิทธิ์ระดับ admin ไม่ติด own-task)
            if ($user->role === 'housekeeping' && $task->assigned_to !== $user->id) {
                return $this->forbidden('ไม่มีสิทธิ์อัปเดตสถานะสำหรับงานนี้');
            }

            DB::beginTransaction();

            // 📊 (05/10/26, excel-reports spec §2.4): tick ล้วน = บันทึกประกอบ ไม่ผูก done
            $hasChecklist = false;
            foreach (['cleaning_check_1', 'cleaning_check_2', 'cleaning_check_3'] as $field) {
                if ($request->has($field)) {
                    $task->{$field} = $validated[$field];
                    $hasChecklist = true;
                }
            }
            if ($hasChecklist) {
                $task->save();
            }

            $status = $validated['status'] ?? null;
            $roomStatus = $task->room->status ?? 'unknown';

            // transition เมื่อ status มีค่าเท่านั้น
            if ($status !== null) {
                // Fix L3 (เขียนใหม่): guard done→* อยู่ใน transitionStatus() แล้ว — ทำงานจริง
                $task->transitionStatus($status);
                // 🪪 ห้องยังไม่กลับ available — รอตรวจรับผ่าน (verifyTask) ก่อน
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => $status === null
                    ? 'บันทึก checklist เรียบร้อย'
                    : ($status === 'pending_verification'
                        ? 'ส่งงานเข้าสู่การตรวจรับเรียบร้อยแล้ว รอหัวหน้าแม่บ้านตรวจสอบ'
                        : 'เริ่มทำงานแล้ว'),
                'task' => $this->serializeTask($task->fresh(['room.roomType', 'assignee'])),
                'new_room_status' => $roomStatus,
            ]);

        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบงานที่ระบุในระบบ',
            ], 404);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update task status failed: '.$e->getMessage());
            $statusCode = $e->getCode();
            $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 400;

            return response()->json([
                'status' => 'error',
                'message' => $statusCode === 422
                    ? $e->getMessage()
                    : 'เกิดข้อผิดพลาดในการอัปเดตสถานะ กรุณาลองใหม่',
            ], $statusCode);
        }
    }

    /**
     * 🪪 (02/12/26, housekeeping-head-verify) ตรวจรับงานแม่บ้าน — pending_verification → done
     * hook ห้อง → available ย้ายมาจาก updateStatus เดิม: เปลี่ยนเฉพาะห้องที่พร้อมกลับมาว่าง
     * (checkout_makeup / dirty / prep_checkin — ไม่แตะห้อง occupied)
     * POST /api/v1/dashboard/tasks/{id}/verify (housekeeping_head + admin + staff)
     */
    public function verifyTask(Request $request, $id)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'staff', 'housekeeping_head'], true)) {
            return $this->forbidden('ต้องเป็นหัวหน้าแม่บ้าน แอดมิน หรือพนักงานถึงจะตรวจรับงานได้');
        }

        try {
            $task = HousekeepingTask::with(['room.roomType', 'assignee'])->findOrFail($id);

            DB::beginTransaction();

            // เซ็ตผลตรวจก่อน transition — transitionStatus() save รวมทุก attribute ให้แล้ว
            $task->verified_by = $user->id;
            $task->verified_at = now();
            $task->transitionStatus('done');

            // งานตรวจผ่าน → เปลี่ยนสถานะห้อง → available เฉพาะสถานะห้องที่พร้อมกลับมาว่าง (ไม่เปลี่ยนห้อง occupied)
            $roomStatus = $task->room->status ?? 'unknown';
            if ($task->room_id) {
                $room = Room::findOrFail($task->room_id);
                if (in_array($room->status, ['checkout_makeup', 'dirty', 'prep_checkin'], true)) {
                    $room->transitionStatusTo('available', $user->id);
                }
                $roomStatus = $room->status;
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => $roomStatus === 'available'
                    ? 'ตรวจรับงานเรียบร้อยแล้ว ห้องพร้อมให้บริการ'
                    : 'ตรวจรับงานเรียบร้อยแล้ว',
                'task' => $this->serializeTask($task->fresh(['room.roomType', 'assignee'])),
                'new_room_status' => $roomStatus,
            ]);

        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบงานที่ระบุในระบบ',
            ], 404);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Verify task failed: '.$e->getMessage());
            $statusCode = $e->getCode();
            $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 400;

            return response()->json([
                'status' => 'error',
                'message' => $statusCode === 422
                    ? $e->getMessage()
                    : 'เกิดข้อผิดพลาดในการตรวจรับงาน กรุณาลองใหม่',
            ], $statusCode);
        }
    }

    /**
     * 🪪 (02/12/26, housekeeping-head-verify) ตีกลับงานแม่บ้าน — pending_verification → rejected
     * เหตุผลบังคับ (verification_note) — แม่บ้านรับงานกลับเองได้ (rejected → accepted/in_progress)
     * ห้องคงสถานะเดิม (ยังไม่กลับ available)
     * POST /api/v1/dashboard/tasks/{id}/reject (housekeeping_head + admin + staff)
     */
    public function rejectTask(Request $request, $id)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'staff', 'housekeeping_head'], true)) {
            return $this->forbidden('ต้องเป็นหัวหน้าแม่บ้าน แอดมิน หรือพนักงานถึงจะตีกลับงานได้');
        }

        $validated = $request->validate([
            'verification_note' => 'required|string|max:1000',
        ]);

        try {
            $task = HousekeepingTask::with(['room.roomType', 'assignee'])->findOrFail($id);

            DB::beginTransaction();

            $task->verification_note = $validated['verification_note'];
            $task->transitionStatus('rejected');

            $roomStatus = $task->room->status ?? 'unknown';

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'ตีกลับงานเรียบร้อยแล้ว รอแม่บ้านแก้ไขและส่งตรวจใหม่',
                'task' => $this->serializeTask($task->fresh(['room.roomType', 'assignee'])),
                'new_room_status' => $roomStatus,
            ]);

        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบงานที่ระบุในระบบ',
            ], 404);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Reject task failed: '.$e->getMessage());
            $statusCode = $e->getCode();
            $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 400;

            return response()->json([
                'status' => 'error',
                'message' => $statusCode === 422
                    ? $e->getMessage()
                    : 'เกิดข้อผิดพลาดในการตีกลับงาน กรุณาลองใหม่',
            ], $statusCode);
        }
    }

    /**
     * 🖼️ (14/10/26, REQ-048): อัปโหลดรูปภาพงานทำความสะอาด
     * หมวด: before / after (cap 5+5 ภาพต่อ task) / forgotten_item / damage
     * หมายเหตุ: บันทึกลง notes ของ task
     * POST /api/v1/dashboard/tasks/{id}/photos
     */
    public function uploadPhoto(Request $request, string $id)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'housekeeping'], true)) {
            return $this->forbidden('ต้องเป็นแอดมินหรือแม่บ้านถึงจะอัปโหลดรูปภาพได้');
        }

        $task = HousekeepingTask::find($id);
        if (! $task) {
            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบงานที่ระบุในระบบ',
            ], 404);
        }

        // แม่บ้านอัปโหลดได้เฉพาะ task ที่ได้รับมอบหมายเท่านั้น (คนอื่น 403)
        if ($user->role === 'housekeeping' && $task->assigned_to !== $user->id) {
            return $this->forbidden('ไม่มีสิทธิ์อัปโหลดรูปภาพสำหรับงานนี้');
        }

        $request->validate([
            'category' => 'required|string|in:before,after,forgotten_item,damage',
            'photo' => 'required_without:photos|file|image|max:10240',
            'photos' => 'required_without:photo|array',
            'photos.*' => 'file|image|max:10240',
            'notes' => 'nullable|string',
        ]);

        $category = $request->input('category');

        $files = [];
        if ($request->hasFile('photo')) {
            $files[] = $request->file('photo');
        } elseif ($request->hasFile('photos')) {
            $files = $request->file('photos');
        }

        if (empty($files)) {
            return response()->json([
                'status' => 'error',
                'message' => 'กรุณาแนบไฟล์รูปภาพ',
            ], 422);
        }

        // ตรวจสอบ cap 5+5 สำหรับหมวด before และ after
        if (in_array($category, ['before', 'after'], true)) {
            $currentCount = $task->photos()->where('category', $category)->count();
            if ($currentCount + count($files) > 5) {
                return response()->json([
                    'status' => 'error',
                    'message' => "หมวด {$category} สามารถอัปโหลดได้สูงสุด 5 ภาพต่อ task (ปัจจุบันมี {$currentCount} ภาพ)",
                ], 422);
            }
        }

        $uploadedImages = [];
        $savedPaths = [];

        try {
            DB::beginTransaction();

            if ($request->has('notes')) {
                $task->notes = $request->input('notes');
                $task->save();
            }

            foreach ($files as $file) {
                $path = $file->store('housekeeping', 'local');
                $savedPaths[] = $path;

                $image = $task->photos()->create([
                    'path' => $path,
                    'disk' => 'local',
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'original_name' => $file->getClientOriginalName(),
                    'category' => $category,
                    'uploaded_by' => $user->id,
                ]);

                $uploadedImages[] = $image;
            }

            DB::commit();

            $photoPayload = array_map(fn ($img) => [
                'id' => $img->id,
                'task_id' => $task->id,
                'category' => $img->category,
                'original_name' => $img->original_name,
                'size' => $img->size,
                'mime_type' => $img->mime_type,
                'url' => $img->url,
                'uploaded_by' => $img->uploaded_by,
                'created_at' => $img->created_at?->toISOString(),
            ], $uploadedImages);

            return response()->json([
                'status' => 'success',
                'message' => 'อัปโหลดรูปภาพงานทำความสะอาดเรียบร้อย',
                'photo' => count($photoPayload) === 1 ? $photoPayload[0] : null,
                'photos' => $photoPayload,
                'task_id' => $task->id,
                'notes' => $task->notes,
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            foreach ($savedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            Log::error('Upload housekeeping photo failed: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'เกิดข้อผิดพลาดในการอัปโหลดรูปภาพ กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }
    }

    /**
     * 🖼️ (14/10/26, REQ-048): ดูรายการรูปภาพของงานทำความสะอาด
     * GET /api/v1/dashboard/tasks/{id}/photos
     */
    public function listPhotos(Request $request, string $id)
    {
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'housekeeping', 'housekeeping_head'], true)) {
            return $this->forbidden('ต้องเป็นแอดมิน หัวหน้าแม่บ้าน หรือแม่บ้านถึงจะดูรูปภาพได้');
        }

        $task = HousekeepingTask::find($id);
        if (! $task) {
            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบงานที่ระบุในระบบ',
            ], 404);
        }

        // แม่บ้านดูได้เฉพาะ task ตัวเอง (admin / หัวหน้าแม่บ้าน ดูได้ทั้งหมด — ตรวจงานต้องเห็นหลักฐาน)
        if ($user->role === 'housekeeping' && $task->assigned_to !== $user->id) {
            return $this->forbidden('ไม่มีสิทธิ์ดูรูปภาพของงานนี้');
        }

        $query = $task->photos()->orderBy('created_at', 'asc');

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }

        $allPhotos = $task->photos()->get();
        $counts = [
            'before' => $allPhotos->where('category', 'before')->count(),
            'after' => $allPhotos->where('category', 'after')->count(),
            'forgotten_item' => $allPhotos->where('category', 'forgotten_item')->count(),
            'damage' => $allPhotos->where('category', 'damage')->count(),
        ];

        $photos = $query->get()->map(fn ($img) => [
            'id' => $img->id,
            'task_id' => $task->id,
            'category' => $img->category,
            'original_name' => $img->original_name,
            'size' => $img->size,
            'mime_type' => $img->mime_type,
            'url' => $img->url,
            'uploaded_by' => $img->uploaded_by,
            'created_at' => $img->created_at?->toISOString(),
        ]);

        return response()->json([
            'status' => 'success',
            'task_id' => $task->id,
            'notes' => $task->notes,
            'total_photos' => $photos->count(),
            'counts' => $counts,
            'photos' => $photos,
        ]);
    }

    // ============================================
    // 🔧 Helpers
    // ============================================

    /**
     * แปลง task เป็น array สำหรับ JSON response (consistent shape)
     */
    private function serializeTask(HousekeepingTask $task): array
    {
        return [
            'task_id' => $task->id,
            'room_id' => $task->room_id,
            'room_number' => $task->room?->room_number ?? 'N/A',
            'room_type' => $task->room?->roomType?->name_en ?? 'N/A',
            'task_type' => $task->task_type,
            'task_status' => $task->status,
            'assigned_to' => $task->assigned_to,
            'assignee_name' => $task->assignee?->name,
            'notes' => $task->notes,
            'scheduled_for' => $task->scheduled_for?->format('Y-m-d'),
            'requested_at' => Carbon::parse($task->created_at)->format('Y-m-d H:i'),
            'accepted_at' => $task->accepted_at?->format('Y-m-d H:i'),
            'completed_at' => $task->completed_at?->format('Y-m-d H:i'),
            // 🪪 (02/12/26) ผลตรวจรับ — เต็มเมื่อ verify ผ่าน / verification_note = เหตุผลตอนโดนตีกลับ
            'verified_by' => $task->verified_by,
            'verified_at' => $task->verified_at?->format('Y-m-d H:i'),
            'verification_note' => $task->verification_note,
        ];
    }

    private function forbidden(string $message)
    {
        return response()->json(['status' => 'error', 'message' => $message], 403);
    }
}
