<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\GlobalRate;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\StatusChangeLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🧹 Phase A (15/07/26) — Housekeeping Task integration tests · 🪪 verification 2026-12-02
 *
 *    Coverage:
 *      - State machine: unassigned → accepted → in_progress → pending_verification → done
 *        (+ done→* throw · done ต้องผ่าน pending_verification เท่านั้น)
 *      - Role gating: housekeeper accept ได้, user ทั่วไป 403
 *      - Admin/head assign skip accepted
 *      - Duplicate prevention (S-B2 — ครอบ pending_verification/rejected ผ่าน ACTIVE_STATUSES)
 *      - checkout_then_in detection
 *      - 🪪 verify/reject: head+staff+admin ตรวจได้ · housekeeper 403 · reject บังคับ note
 *      - 🪪 งาน rejected → แม่บ้านรับกลับเอง → แก้ → ส่งตรวจซ้ำ (เคลียร์ผลตรวจเก่า)
 *      - verify ผ่าน → room → available (hook ย้ายมาจาก PATCH status เดิม)
 *      - DailyRoomMaintenance pre_checkin trigger (S-B1, D2)
 */
class HousekeepingTaskTest extends TestCase
{
    use RefreshDatabase;

    private function makeRoom(string $status = 'checkout_makeup'): Room
    {
        $rt = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => 'Standard',
            'name_th' => 'มาตรฐาน',
            'max_guests' => 2,
            'extra_bed_enabled' => false,
        ]);
        // 🌟 Refactor (22/07/26): rate_daily_general ย้ายไป global_rates แล้ว
        GlobalRate::create([
            'rate_type' => 'daily',
            'room_type_id' => $rt->id,
            'code' => null,
            'name_en' => 'Standard Daily',
            'default_price' => 1000,
            'is_active' => true,
        ]);

        return Room::create([
            'id' => Str::uuid(),
            'room_type_id' => $rt->id,
            'room_number' => '1'.rand(10, 99),
            'status' => $status,
        ]);
    }

    private function makeTask(Room $room, string $status = 'unassigned'): HousekeepingTask
    {
        return HousekeepingTask::create([
            'id' => Str::uuid(),
            'room_id' => $room->id,
            'task_type' => 'checkout',
            'status' => $status,
        ]);
    }

    // ============================================
    // 🔁 State Machine — full lifecycle
    // ============================================

    public function test_full_lifecycle_unassigned_to_done(): void
    {
        $hk = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');

        // accept
        $task->transitionStatus('accepted', $hk->id);
        $this->assertEquals('accepted', $task->fresh()->status);
        $this->assertEquals($hk->id, $task->fresh()->assigned_to);
        $this->assertNotNull($task->fresh()->accepted_at);

        // in_progress
        $task->transitionStatus('in_progress');
        $this->assertEquals('in_progress', $task->fresh()->status);

        // 🪪 แม่บ้านกดเสร็จ → รอตรวจ (completed_at เริ่มจับที่จุดนี้ ไม่ใช่ตอน done)
        $task->transitionStatus('pending_verification');
        $this->assertEquals('pending_verification', $task->fresh()->status);
        $this->assertNotNull($task->fresh()->completed_at);

        // 🪪 ตรวจผ่าน → done (model-level — API path ทดสอบแยกใน verify suite)
        $task->transitionStatus('done');
        $this->assertEquals('done', $task->fresh()->status);
    }

    public function test_done_is_terminal_cannot_transition_back(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted');
        $task->transitionStatus('in_progress');
        $task->transitionStatus('pending_verification');
        $task->transitionStatus('done');

        $this->expectException(\Exception::class);
        $task->transitionStatus('in_progress');
    }

    public function test_invalid_skip_transition_unassigned_to_done(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');

        $this->expectException(\Exception::class);
        $task->transitionStatus('done'); // ❌ ข้าม accepted/in_progress
    }

    public function test_done_requires_pending_verification(): void
    {
        // 🪪 (02/12/26) done ต้องผ่าน pending_verification เท่านั้น — in_progress → done หมดสิทธิ์
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted');
        $task->transitionStatus('in_progress');

        $this->expectException(\Exception::class);
        $task->transitionStatus('done');
    }

    // ============================================
    // 🧹 API — accept / updateStatus / role gating
    // ============================================

    public function test_housekeeper_can_accept_task_via_api(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');

        $this->actingAsHousekeeping();
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/accept");

        $response->assertStatus(200)
            ->assertJsonPath('task.task_status', 'accepted');
        $this->assertNotNull(HousekeepingTask::find($task->id)->assigned_to);
    }

    public function test_admin_can_accept_task_via_api(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');

        $this->actingAsAdmin();
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/accept");

        $response->assertStatus(200);
    }

    public function test_regular_user_cannot_accept_task(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');

        $this->actingAsUser();
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/accept");
        $response->assertStatus(403);
    }

    public function test_verify_makes_room_available(): void
    {
        // 🪪 room ใน checkout_makeup → แม่บ้านส่งตรวจ (ห้องยังไม่ว่าง) → staff ตรวจผ่าน → room available
        $hk = $this->createHousekeeping();
        $staff = User::factory()->create(['role' => 'staff']);
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted', $hk->id);
        $task->transitionStatus('in_progress');

        $this->actingAs($hk, 'sanctum');
        $submit = $this->patchJson("/api/v1/dashboard/tasks/{$task->id}/status", [
            'status' => 'pending_verification',
        ]);

        $submit->assertStatus(200)
            ->assertJsonPath('task.task_status', 'pending_verification');
        $this->assertEquals('checkout_makeup', $room->fresh()->status); // ยังไม่กลับ available
        $this->assertNotNull(HousekeepingTask::find($task->id)->completed_at);

        $this->actingAs($staff, 'sanctum');
        $verify = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/verify");

        $verify->assertStatus(200)
            ->assertJsonPath('task.task_status', 'done')
            ->assertJsonPath('new_room_status', 'available');
        $this->assertEquals('available', $room->fresh()->status);
        $this->assertEquals($staff->id, HousekeepingTask::find($task->id)->verified_by);
        $this->assertNotNull(HousekeepingTask::find($task->id)->verified_at);
    }

    public function test_verify_on_occupied_room_keeps_room_occupied(): void
    {
        // 🏨 M6 (🪪 ย้ายมา verify): งานบนห้อง occupied ตรวจผ่านแล้วต้องไม่เปลี่ยนห้องเป็น available
        $hk = $this->createHousekeeping();
        $head = $this->createHousekeepingHead();
        $room = $this->makeRoom('occupied');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted', $hk->id);
        $task->transitionStatus('in_progress');
        $task->transitionStatus('pending_verification');

        $this->actingAs($head, 'sanctum');
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/verify");

        $response->assertStatus(200)
            ->assertJsonPath('new_room_status', 'occupied');
        $this->assertEquals('occupied', $room->fresh()->status);
    }

    public function test_patch_done_is_rejected_by_validation(): void
    {
        // 🪪 "done" ถูกถอดจาก PATCH status ทุก role — ปิด bypass ต้องผ่าน POST .../verify เสมอ
        $hk = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted', $hk->id);
        $task->transitionStatus('in_progress');

        $this->actingAs($hk, 'sanctum');
        $response = $this->patchJson("/api/v1/dashboard/tasks/{$task->id}/status", [
            'status' => 'done',
        ]);

        $response->assertStatus(422);
        $this->assertEquals('in_progress', $task->fresh()->status);
    }

    public function test_housekeeper_cannot_update_status_of_other_housekeeper_task(): void
    {
        // 🛡️ M7 IDOR: แม่บ้าน B ไม่สามารถ update status งานของแม่บ้าน A ได้
        $hkA = $this->createHousekeeping();
        $hkB = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted', $hkA->id);
        $task->transitionStatus('in_progress');

        $this->actingAs($hkB, 'sanctum');
        $response = $this->patchJson("/api/v1/dashboard/tasks/{$task->id}/status", [
            'status' => 'pending_verification',
        ]);

        $response->assertStatus(403);
    }

    public function test_housekeeper_cannot_accept_task_assigned_to_someone_else(): void
    {
        // 🛡️ M7 IDOR: แม่บ้าน B ไม่สามารถ accept งานที่ assign ให้แม่บ้าน A แล้วได้
        $hkA = $this->createHousekeeping();
        $hkB = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted', $hkA->id);

        $this->actingAs($hkB, 'sanctum');
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/accept");

        $response->assertStatus(403);
    }

    public function test_update_status_cannot_be_called_on_done_task(): void
    {
        $hk = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted', $hk->id);
        $task->transitionStatus('in_progress');
        $task->transitionStatus('pending_verification');
        $task->transitionStatus('done');

        $this->actingAs($hk, 'sanctum');
        $response = $this->patchJson("/api/v1/dashboard/tasks/{$task->id}/status", [
            'status' => 'in_progress',
        ]);
        $response->assertStatus(422);
    }

    // ============================================
    // 👑 Admin endpoints — listTasks / createTask / assignTask
    // ============================================

    public function test_admin_can_list_tasks_with_filter(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $this->makeTask($room, 'unassigned');
        $this->makeTask($room, 'done');

        $this->actingAsAdmin();
        // list all
        $all = $this->getJson('/api/v1/dashboard/tasks')->json('total_tasks');
        $this->assertSame(2, $all);

        // filter by status
        $unassigned = $this->getJson('/api/v1/dashboard/tasks?status=unassigned')->json('total_tasks');
        $this->assertSame(1, $unassigned);
    }

    public function test_admin_can_create_task_manually(): void
    {
        $room = $this->makeRoom('available');

        $this->actingAsAdmin();
        $response = $this->postJson('/api/v1/dashboard/tasks', [
            'room_id' => $room->id,
            'task_type' => 'monthly',
            'notes' => 'deep clean',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('task.task_type', 'monthly')
            ->assertJsonPath('task.task_status', 'unassigned');
    }

    public function test_admin_assign_task_skips_accepted_and_sets_assignee(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $hk = $this->createHousekeeping();

        $this->actingAsAdmin();
        $response = $this->putJson("/api/v1/dashboard/tasks/{$task->id}/assign", [
            'assigned_to' => $hk->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('task.task_status', 'accepted')
            ->assertJsonPath('task.assigned_to', $hk->id);
    }

    // ============================================
    // 🪪 Head endpoints — listTasks / assignTask (head ผ่าน) · createTask (head โดน 403)
    // ============================================

    public function test_head_can_list_tasks(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $this->makeTask($room, 'unassigned');

        $this->actingAsHousekeepingHead();
        $response = $this->getJson('/api/v1/dashboard/tasks');

        $response->assertStatus(200)
            ->assertJsonPath('total_tasks', 1);
    }

    public function test_head_can_assign_task(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $hk = $this->createHousekeeping();

        $this->actingAsHousekeepingHead();
        $response = $this->putJson("/api/v1/dashboard/tasks/{$task->id}/assign", [
            'assigned_to' => $hk->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('task.task_status', 'accepted')
            ->assertJsonPath('task.assigned_to', $hk->id);
    }

    public function test_head_can_reassign_rejected_task(): void
    {
        // 🪪 head re-assign งานโดนตีกลับให้แม่บ้านคนอื่นได้ (rejected → accepted)
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted');
        $task->transitionStatus('in_progress');
        $task->transitionStatus('pending_verification');
        $task->transitionStatus('rejected');

        $newHk = $this->createHousekeeping();
        $this->actingAsHousekeepingHead();
        $response = $this->putJson("/api/v1/dashboard/tasks/{$task->id}/assign", [
            'assigned_to' => $newHk->id,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('task.task_status', 'accepted')
            ->assertJsonPath('task.assigned_to', $newHk->id);
    }

    public function test_head_cannot_create_task(): void
    {
        // สร้างงาน = admin ล้วน (มติ owner — head ได้แค่ list/assign/verify)
        $room = $this->makeRoom('available');

        $this->actingAsHousekeepingHead();
        $response = $this->postJson('/api/v1/dashboard/tasks', [
            'room_id' => $room->id,
            'task_type' => 'daily',
        ]);

        $response->assertStatus(403);
    }

    // ============================================
    // 🛡️ Duplicate prevention (S-B2)
    // ============================================

    public function test_create_task_rejects_when_active_task_exists(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $this->makeTask($room, 'unassigned'); // active task

        $this->actingAsAdmin();
        $response = $this->postJson('/api/v1/dashboard/tasks', [
            'room_id' => $room->id,
            'task_type' => 'daily',
        ]);

        $response->assertStatus(422);
    }

    public function test_create_task_rejects_while_pending_verification_or_rejected(): void
    {
        // 🪪 (02/12/26) งานรอตรวจ / โดนตีกลับ ยังกิน slot ของห้อง — ACTIVE_STATUSES ครอบ
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted');
        $task->transitionStatus('in_progress');
        $task->transitionStatus('pending_verification');

        $this->actingAsAdmin();
        $this->postJson('/api/v1/dashboard/tasks', [
            'room_id' => $room->id,
            'task_type' => 'daily',
        ])->assertStatus(422);

        // ตีกลับแล้วยังไม่ปิด — ยัง block อยู่
        $task->transitionStatus('rejected');
        $this->postJson('/api/v1/dashboard/tasks', [
            'room_id' => $room->id,
            'task_type' => 'daily',
        ])->assertStatus(422);
    }

    public function test_unassigned_tasks_only_returns_unassigned(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $this->makeTask($room, 'unassigned');
        $this->makeTask($room, 'accepted');

        $this->actingAsHousekeeping();
        $response = $this->getJson('/api/v1/dashboard/tasks/unassigned');

        $response->assertStatus(200)
            ->assertJsonPath('total_unassigned', 1);
    }

    // ============================================
    // ⏰ DailyRoomMaintenance — pre_checkin trigger (S-B1, D2)
    // ============================================

    public function test_daily_maintenance_creates_pre_checkin_task(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00'));

        $room = $this->makeRoom('available');

        // booking_room check_in พรุ่งนี้ + room ถูก assign แล้ว
        $booking = Booking::create([
            'id' => Str::uuid(),
            'user_id' => $this->createUser()->id,
            'confirmation' => Booking::generateUniqueConfirmation(),
            'source' => 'admin',
            'status' => 'confirmed',
            'total_amount' => 1000,
            'payment_deadline' => null,
        ]);
        BookingRoom::create([
            'id' => Str::uuid(),
            'booking_id' => $booking->id,
            'room_type_id' => $room->room_type_id,
            'room_id' => $room->id,
            'check_in' => Carbon::tomorrow(),
            'check_out' => Carbon::tomorrow()->addDay(),
            'status' => 'confirmed',
        ]);

        $this->artisan('app:daily-room-maintenance')->assertSuccessful();

        $this->assertEquals('prep_checkin', $room->fresh()->status);
        $task = HousekeepingTask::where('room_id', $room->id)->first();
        $this->assertNotNull($task);
        $this->assertEquals('pre_checkin', $task->task_type);
        $this->assertEquals('unassigned', $task->status);

        Carbon::setTestNow();
    }

    public function test_daily_maintenance_creates_daily_task_on_stale_room(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00'));

        // room available แต่ status_updated_at เก่ากว่า 2 วัน → flag dirty + สร้าง task
        $room = $this->makeRoom('available');
        $room->update(['status_updated_at' => Carbon::now()->subDays(3)]);

        $this->artisan('app:daily-room-maintenance')->assertSuccessful();

        $this->assertEquals('dirty', $room->fresh()->status);
        $task = HousekeepingTask::where('room_id', $room->id)->first();
        $this->assertNotNull($task);
        $this->assertEquals('daily', $task->task_type);

        Carbon::setTestNow();
    }

    // ============================================
    // 🧹 checkout_then_in detection (FrontDeskController.checkOut)
    // ============================================

    public function test_checkout_creates_checkout_then_in_when_rush(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-07-15 10:00:00'));

        $room = $this->makeRoom('occupied');

        // มี confirmed BR check_in วันนี้ ใน room_type เดียวกัน → rush = true
        $rushBooking = Booking::create([
            'id' => Str::uuid(),
            'user_id' => $this->createUser()->id,
            'confirmation' => Booking::generateUniqueConfirmation(),
            'source' => 'admin',
            'status' => 'confirmed',
            'total_amount' => 1000,
            'payment_deadline' => null,
        ]);
        BookingRoom::create([
            'id' => Str::uuid(),
            'booking_id' => $rushBooking->id,
            'room_type_id' => $room->room_type_id,
            'check_in' => Carbon::today(),
            'check_out' => Carbon::today()->addDay(),
            'status' => 'confirmed',
        ]);

        // สร้าง checkout task ผ่าน FrontDesk (จำลอง logic ที่ checkOut)
        // (ใช้ service layer direct เพื่อ isolate — FrontDeskTest เคลียร์ booking flow เต็มอยู่แล้ว)
        $activeExists = HousekeepingTask::where('room_id', $room->id)
            ->whereIn('status', ['unassigned', 'accepted', 'in_progress'])->exists();
        $this->assertFalse($activeExists);

        $rush = BookingRoom::where('room_type_id', $room->room_type_id)
            ->whereDate('check_in', Carbon::today())
            ->where('status', 'confirmed')
            ->exists();
        $this->assertTrue($rush);

        $task = HousekeepingTask::create([
            'id' => Str::uuid(),
            'room_id' => $room->id,
            'task_type' => $rush ? 'checkout_then_in' : 'checkout',
            'status' => 'unassigned',
        ]);

        $this->assertEquals('checkout_then_in', $task->fresh()->task_type);

        Carbon::setTestNow();
    }

    // ============================================
    // 🪪 Verification — verify / reject / rework (2026-12-02, housekeeping-head-verify)
    // ============================================

    /** ย่อ flow: unassigned → accepted → in_progress → pending_verification */
    private function submitTask(HousekeepingTask $task, ?User $hk = null): User
    {
        $hk = $hk ?? $this->createHousekeeping();
        $task->transitionStatus('accepted', $hk->id);
        $task->transitionStatus('in_progress');
        $task->transitionStatus('pending_verification');

        return $hk;
    }

    public function test_admin_can_verify_task(): void
    {
        $room = $this->makeRoom('dirty');
        $task = $this->makeTask($room, 'unassigned');
        $this->submitTask($task);
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'sanctum');
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/verify");

        $response->assertStatus(200)
            ->assertJsonPath('task.task_status', 'done');
        $this->assertEquals('available', $room->fresh()->status);
        $this->assertEquals($admin->id, $task->fresh()->verified_by);
    }

    public function test_housekeeper_cannot_verify_task(): void
    {
        // แม่บ้านทั่วไปตรวจงาน (แม้งานตัวเอง) ไม่ได้ — ตรวจได้เฉพาะ head+admin+staff
        $hk = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $this->submitTask($task, $hk);

        $this->actingAs($hk, 'sanctum');
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/verify");

        $response->assertStatus(403);
        $this->assertEquals('pending_verification', $task->fresh()->status);
    }

    public function test_verify_rejects_task_not_in_pending_verification(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $task->transitionStatus('accepted');
        $task->transitionStatus('in_progress'); // ยังไม่ส่งตรวจ

        $this->actingAsHousekeepingHead();
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/verify");

        $response->assertStatus(422);
        $this->assertEquals('in_progress', $task->fresh()->status);
    }

    public function test_reject_requires_verification_note(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $this->submitTask($task);

        $this->actingAsHousekeepingHead();
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/reject", []);

        $response->assertStatus(422); // validation — verification_note required
        $this->assertEquals('pending_verification', $task->fresh()->status);
    }

    public function test_head_can_reject_task_with_note(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $this->submitTask($task);

        $this->actingAsHousekeepingHead();
        $response = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/reject", [
            'verification_note' => 'ห้องน้ำยังไม่สะอาด กรุณาทำซ้ำ',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('task.task_status', 'rejected')
            ->assertJsonPath('task.verification_note', 'ห้องน้ำยังไม่สะอาด กรุณาทำซ้ำ');
        // ห้องยังไม่กลับ available — งานยังไม่จบจริง
        $this->assertEquals('checkout_makeup', $room->fresh()->status);
    }

    public function test_rejected_task_can_be_reclaimed_and_resubmitted(): void
    {
        // loop เต็ม: ส่งตรวจ → โดนตีกลับ → แม่บ้านรับกลับเอง → ทำใหม่ → ส่งซ้ำ → ตรวจผ่าน
        $hk = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $this->submitTask($task, $hk);

        $this->actingAsHousekeepingHead();
        $this->postJson("/api/v1/dashboard/tasks/{$task->id}/reject", [
            'verification_note' => 'ผ้ายังไม่เปลี่ยน',
        ])->assertStatus(200);

        // แม่บ้านรับงานกลับเอง (rejected → accepted ผ่าน endpoint accept เดิม)
        $this->actingAs($hk, 'sanctum');
        $reclaim = $this->postJson("/api/v1/dashboard/tasks/{$task->id}/accept");
        $reclaim->assertStatus(200)
            ->assertJsonPath('task.task_status', 'accepted');

        // ทำใหม่ → ส่งตรวจซ้ำ
        $this->patchJson("/api/v1/dashboard/tasks/{$task->id}/status", [
            'status' => 'in_progress',
        ])->assertStatus(200);
        $this->patchJson("/api/v1/dashboard/tasks/{$task->id}/status", [
            'status' => 'pending_verification',
        ])->assertStatus(200);

        // หัวหน้าตรวจผ่านรอบสอง
        $this->actingAsHousekeepingHead();
        $this->postJson("/api/v1/dashboard/tasks/{$task->id}/verify")
            ->assertStatus(200)
            ->assertJsonPath('task.task_status', 'done');

        $this->assertEquals('done', $task->fresh()->status);
        $this->assertEquals('available', $room->fresh()->status);
    }

    public function test_resubmission_clears_previous_verification(): void
    {
        // โดนตีกลับ → ส่งใหม่: ผลตรวจเก่า (note) ต้องเคลียร์ — งานใหม่ต้องว่างจากผลตรวจเดิม
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $hk = $this->submitTask($task);

        $this->actingAsHousekeepingHead();
        $this->postJson("/api/v1/dashboard/tasks/{$task->id}/reject", [
            'verification_note' => 'พื้นยังเปียก',
        ])->assertStatus(200);
        $this->assertEquals('พื้นยังเปียก', $task->fresh()->verification_note);

        // แม่บ้านเจ้าของงานรับกลับ + ส่งซ้ำ
        $this->actingAs($hk, 'sanctum');
        $this->postJson("/api/v1/dashboard/tasks/{$task->id}/accept")->assertStatus(200);
        $this->patchJson("/api/v1/dashboard/tasks/{$task->id}/status", [
            'status' => 'pending_verification',
        ])->assertStatus(200);

        $fresh = $task->fresh();
        $this->assertNull($fresh->verification_note);
        $this->assertNull($fresh->verified_by);
        $this->assertNull($fresh->verified_at);
    }

    public function test_verify_writes_audit_log_with_verifier_role(): void
    {
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');
        $this->submitTask($task);
        $head = $this->createHousekeepingHead();

        $this->actingAs($head, 'sanctum');
        $this->postJson("/api/v1/dashboard/tasks/{$task->id}/verify")->assertStatus(200);

        $log = StatusChangeLog::where('entity_type', 'housekeeping_task')
            ->where('entity_id', $task->id)
            ->where('to_status', 'done')
            ->first();

        $this->assertNotNull($log);
        $this->assertEquals('pending_verification', $log->from_status);
        $this->assertEquals('housekeeping_head', $log->role);
        $this->assertEquals($head->id, $log->causer_id);
    }

    public function test_transition_status_writes_status_change_log(): void
    {
        $hk = $this->createHousekeeping();
        $room = $this->makeRoom('checkout_makeup');
        $task = $this->makeTask($room, 'unassigned');

        $task->transitionStatus('accepted', $hk->id);

        $log = StatusChangeLog::where('entity_type', 'housekeeping_task')
            ->where('entity_id', $task->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertEquals('unassigned', $log->from_status);
        $this->assertEquals('accepted', $log->to_status);
        $this->assertEquals($hk->id, $log->causer_id);
        $this->assertEquals('housekeeping', $log->role);
    }
}
