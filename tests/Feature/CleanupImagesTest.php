<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingConfirmation;
use App\Models\BookingRoom;
use App\Models\HousekeepingTask;
use App\Models\Image;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 🧹 (19/08/26): app:cleanup-images — เก็บกวาดรูปสลิปรอบ 02:30
 *
 * สายที่ทดสอบ:
 *   1. ไฟล์กำพร้าบน disk (ไม่มี Image row คุม) → ลบ
 *   2. Image row กำพร้า (confirmation หายไปแล้ว / ไม่มี imageable แก่กว่า 24 ชม.) → ลบ (ไฟล์ถูกลบโดย hook)
 *   3. retention — สลิป rejected เก่ากว่า 30 วัน → ลบรูป แต่คง confirmation row (audit trail)
 *   4. สลิป verified/pending อยู่รอดเสมอ (หลักฐานการเงิน/กำลังใช้งาน)
 *   5. (2026-12-08, ticket 02 booking-burst-hardening) retention อ่านผ่าน config/image_retention.php:
 *      override ค่า config ต้องเปลี่ยนอายุที่ใช้ตัดจริง + ไม่ override = default 30/365/90
 */
class CleanupImagesTest extends TestCase
{
    use RefreshDatabase;

    /** 🔢 นับหมายเลขห้องที่ helper สร้างไปแล้ว — rooms.room_number มี unique constraint */
    protected int $roomSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * Helper: สร้าง booking + confirmation + ไฟล์ slip จริงบน fake disk + Image morph
     */
    private function createConfirmationWithSlip(string $status = 'pending', ?CarbonInterface $createdAt = null): BookingConfirmation
    {
        $user = User::factory()->create();
        $booking = Booking::create([
            'user_id' => $user->id,
            'source' => 'online',
            'status' => 'draft',
            'total_amount' => 4500,
            'payment_deadline' => now()->addHours(24),
        ]);

        $confirmation = BookingConfirmation::create([
            'booking_id' => $booking->id,
            'status' => $status,
        ]);

        $path = 'slips/'.str()->uuid().'.jpg';
        Storage::disk('local')->put($path, 'fake-slip-content');

        $confirmation->slipImage()->create([
            'path' => $path,
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'size' => 19,
            'original_name' => 'slip.jpg',
            'uploaded_by' => $user->id,
        ]);

        if ($createdAt) {
            // query-builder update — ข้าม casts/fillable ตั้ง created_at ย้อนหลังได้ตรงๆ
            BookingConfirmation::where('id', $confirmation->id)->update(['created_at' => $createdAt]);
            Image::where('imageable_id', $confirmation->id)->update(['created_at' => $createdAt]);
        }

        return $confirmation->fresh();
    }

    // ============================================
    // 1) ไฟล์กำพร้าบน disk
    // ============================================

    public function test_orphan_files_are_deleted_but_referenced_files_kept(): void
    {
        $confirmation = $this->createConfirmationWithSlip();
        $keptPath = $confirmation->slipImage->path;

        // ไฟล์หลงเหลือจาก failed transaction (เขียนไปแล้วแต่ไม่มี row)
        Storage::disk('local')->put('slips/orphan-from-rollback.jpg', 'stray');

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        Storage::disk('local')->assertMissing('slips/orphan-from-rollback.jpg');
        Storage::disk('local')->assertExists($keptPath);
        $this->assertDatabaseHas('images', ['id' => $confirmation->slipImage->id]);
    }

    // ============================================
    // 2) Image row กำพร้า
    // ============================================

    public function test_images_of_deleted_confirmation_are_swept(): void
    {
        $confirmation = $this->createConfirmationWithSlip();
        $image = $confirmation->slipImage;

        // จำลอง "จุดลบที่ลืมเก็บรูป" — ลบ confirmation ตรงๆ ทิ้ง image ไว้
        BookingConfirmation::where('id', $confirmation->id)->delete();

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        $this->assertDatabaseMissing('images', ['id' => $image->id]);
        Storage::disk('local')->assertMissing($image->path); // hook deleting ลบไฟล์ให้
    }

    public function test_old_unlinked_images_are_swept_but_fresh_ones_kept(): void
    {
        // แก่กว่า 24 ชม. → ลบ
        $old = Image::create([
            'path' => 'slips/old-unlinked.jpg',
            'disk' => 'local',
        ]);
        Image::where('id', $old->id)->update(['created_at' => now()->subHours(25)]);
        Storage::disk('local')->put('slips/old-unlinked.jpg', 'x');

        // สดว่า 24 ชม. → คงไว้ (อาจกำลังอยู่ระหว่าง flow ที่ยังไม่ผูก imageable)
        $fresh = Image::create([
            'path' => 'slips/fresh-unlinked.jpg',
            'disk' => 'local',
        ]);
        Storage::disk('local')->put('slips/fresh-unlinked.jpg', 'x');

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        $this->assertDatabaseMissing('images', ['id' => $old->id]);
        Storage::disk('local')->assertMissing('slips/old-unlinked.jpg');
        $this->assertDatabaseHas('images', ['id' => $fresh->id]);
    }

    // ============================================
    // 3) retention — rejected เก่ากว่า 30 วัน
    // ============================================

    public function test_rejected_slips_older_than_retention_are_pruned(): void
    {
        $rejected = $this->createConfirmationWithSlip('rejected', now()->subDays(31));
        $image = $rejected->slipImage; // จับ reference ไว้ก่อน — หลัง command รูปจะหายไปแล้ว

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        // ลบเฉพาะรูป — confirmation row คงไว้ตาม audit trail
        $this->assertDatabaseMissing('images', ['id' => $image->id]);
        Storage::disk('local')->assertMissing($image->path);
        $this->assertDatabaseHas('booking_confirmations', ['id' => $rejected->id, 'status' => 'rejected']);
    }

    public function test_recent_rejected_slips_are_kept_until_retention(): void
    {
        $recentRejected = $this->createConfirmationWithSlip('rejected', now()->subDays(7));

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        $this->assertDatabaseHas('images', ['id' => $recentRejected->slipImage->id]);
        Storage::disk('local')->assertExists($recentRejected->slipImage->path);
    }

    // ============================================
    // 4) verified / pending อยู่รอดเสมอ
    // ============================================

    public function test_verified_slips_are_never_pruned(): void
    {
        $verified = $this->createConfirmationWithSlip('verified', now()->subDays(365));

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        $this->assertDatabaseHas('images', ['id' => $verified->slipImage->id]);
        Storage::disk('local')->assertExists($verified->slipImage->path);
    }

    public function test_pending_slips_are_never_pruned(): void
    {
        $pending = $this->createConfirmationWithSlip('pending', now()->subDays(31));

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        $this->assertDatabaseHas('images', ['id' => $pending->slipImage->id]);
    }

    // ============================================
    // 5) retention อ่านผ่าน config/image_retention.php (2026-12-08, ticket 02 booking-burst-hardening)
    // ============================================

    public function test_retention_config_overrides_change_the_pruning_age(): void
    {
        // ตั้ง config ให้สั้นกว่า default (30/365/90) — อายุระดับกลางต้องเริ่มโดนตัด
        // (ภายใต้ default ทั้งหมดนี้ยังรอด จึงพิสูจน์ว่าอายุที่ใช้ตัดเปลี่ยนตาม config จริง)
        config([
            'image_retention.slip_days' => 10,
            'image_retention.checkin_evidence_days' => 100,
            'image_retention.housekeeping_photo_days' => 50,
        ]);

        // เกินค่า override ใหม่ → ต้องถูกลบ
        $expiredSlip = $this->createConfirmationWithSlip('rejected', now()->subDays(11));
        $expiredSlipImage = $expiredSlip->slipImage; // จับ reference ไว้ก่อน — หลัง command รูปจะหายไปแล้ว
        [$expiredEvidence, $expiredEvidencePath] = $this->createEvidenceImage(now()->subDays(101));
        [$expiredHkPhoto, $expiredHkPath] = $this->createTaskPhoto(now()->subDays(51));

        // ยังอยู่ใต้ค่า override ใหม่ → ต้องรอด
        $youngSlip = $this->createConfirmationWithSlip('rejected', now()->subDays(9));
        [$youngEvidence] = $this->createEvidenceImage(now()->subDays(99));
        [$youngHkPhoto] = $this->createTaskPhoto(now()->subDays(49));

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        // ตัวเกินค่า override ถูกลบทั้ง DB และ disk
        $this->assertDatabaseMissing('images', ['id' => $expiredSlipImage->id]);
        $this->assertDatabaseMissing('images', ['id' => $expiredEvidence->id]);
        $this->assertDatabaseMissing('images', ['id' => $expiredHkPhoto->id]);
        Storage::disk('local')->assertMissing($expiredEvidencePath);
        Storage::disk('local')->assertMissing($expiredHkPath);

        // ตัวใต้ค่า override รอดครบทั้ง 3 ประเภท
        $this->assertDatabaseHas('images', ['id' => $youngSlip->slipImage->id]);
        $this->assertDatabaseHas('images', ['id' => $youngEvidence->id]);
        $this->assertDatabaseHas('images', ['id' => $youngHkPhoto->id]);
    }

    public function test_default_retention_days_are_used_when_config_not_overridden(): void
    {
        // ไม่แตะ config — ต้องคงพฤติกรรม default 30/365/90 ตาม config file
        $keptSlip = $this->createConfirmationWithSlip('rejected', now()->subDays(29));
        [$keptEvidence] = $this->createEvidenceImage(now()->subDays(364));
        [$keptHkPhoto] = $this->createTaskPhoto(now()->subDays(89));

        $expiredSlip = $this->createConfirmationWithSlip('rejected', now()->subDays(31));
        $expiredSlipImage = $expiredSlip->slipImage;
        [$expiredEvidence, $expiredEvidencePath] = $this->createEvidenceImage(now()->subDays(366));
        [$expiredHkPhoto, $expiredHkPath] = $this->createTaskPhoto(now()->subDays(91));

        // สลิป verified เก่าแค่ไหนก็ห้ามถูกแตะ (หลักฐานการเงิน)
        $verified = $this->createConfirmationWithSlip('verified', now()->subDays(400));

        $this->artisan('app:cleanup-images')->assertExitCode(0);

        // ใต้ default ทั้ง 3 ประเภทรอด
        $this->assertDatabaseHas('images', ['id' => $keptSlip->slipImage->id]);
        $this->assertDatabaseHas('images', ['id' => $keptEvidence->id]);
        $this->assertDatabaseHas('images', ['id' => $keptHkPhoto->id]);

        // เกิน default ถูกลบ (rejected 30 วัน / evidence 365 วัน / รูปแม่บ้าน 90 วัน)
        $this->assertDatabaseMissing('images', ['id' => $expiredSlipImage->id]);
        $this->assertDatabaseMissing('images', ['id' => $expiredEvidence->id]);
        $this->assertDatabaseMissing('images', ['id' => $expiredHkPhoto->id]);
        Storage::disk('local')->assertMissing($expiredEvidencePath);
        Storage::disk('local')->assertMissing($expiredHkPath);

        // verified ไม่ถูกแตะแม้อายุเกิน retention สลิปมาก
        $this->assertDatabaseHas('images', ['id' => $verified->slipImage->id]);
        Storage::disk('local')->assertExists($verified->slipImage->path);
    }

    /**
     * Helper: สร้าง BookingRoom จริง + ไฟล์หลักฐาน check-in บน fake disk + Image morph
     * (ต้องมี BookingRoom row จริง ไม่งั้น image โดน orphan sweep ในขั้นที่ 2b ก่อนถึง retention)
     *
     * @return array{0: Image, 1: string} [image row, path บน disk]
     */
    private function createEvidenceImage(?CarbonInterface $imageCreatedAt = null): array
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $roomType = RoomType::create([
            'name_en' => 'Standard Room',
            'name_th' => 'ห้องมาตรฐาน',
            'max_guests' => 2,
        ]);
        $room = Room::create([
            'room_number' => '3'.(++$this->roomSeq),
            'room_type_id' => $roomType->id,
            'status' => 'occupied',
            'floor' => 3,
        ]);
        $booking = Booking::create([
            'user_id' => $staff->id,
            'source' => 'online',
            'status' => 'confirmed',
            'total_amount' => 1200,
        ]);
        $bookingRoom = BookingRoom::create([
            'booking_id' => $booking->id,
            'room_type_id' => $roomType->id,
            'room_id' => $room->id,
            'check_in' => now()->startOfDay(),
            'check_out' => now()->addDays(1)->startOfDay(),
            'status' => 'checked_in',
            'room_amount' => 1200,
            'amount' => 1200,
        ]);

        $path = 'checkin_evidences/'.str()->uuid().'.jpg';
        Storage::disk('local')->put($path, 'fake-evidence-content');

        $image = $bookingRoom->evidences()->create([
            'path' => $path,
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'size' => 21,
            'original_name' => 'evidence.jpg',
            'uploaded_by' => $staff->id,
            'metadata' => ['type' => 'id_card'],
        ]);

        if ($imageCreatedAt) {
            // query-builder update — ข้าม casts/fillable ตั้ง created_at ย้อนหลังได้ตรงๆ
            Image::where('id', $image->id)->update(['created_at' => $imageCreatedAt]);
        }

        return [$image->fresh(), $path];
    }

    /**
     * Helper: สร้างงานแม่บ้านจริง + รูปก่อนเก็บห้องบน fake disk + Image morph
     *
     * @return array{0: Image, 1: string} [image row, path บน disk]
     */
    private function createTaskPhoto(?CarbonInterface $imageCreatedAt = null): array
    {
        $hk = User::factory()->create(['role' => 'housekeeping']);
        $roomType = RoomType::create([
            'name_en' => 'Standard Room',
            'name_th' => 'ห้องมาตรฐาน',
            'max_guests' => 2,
        ]);
        $room = Room::create([
            'room_number' => '4'.(++$this->roomSeq),
            'room_type_id' => $roomType->id,
            'status' => 'dirty',
            'floor' => 4,
        ]);
        $task = HousekeepingTask::create([
            'room_id' => $room->id,
            'assigned_to' => $hk->id,
            'task_type' => 'checkout',
            'status' => 'accepted',
        ]);

        $path = 'housekeeping/'.str()->uuid().'.jpg';
        Storage::disk('local')->put($path, 'fake-photo-content');

        $image = $task->photos()->create([
            'path' => $path,
            'disk' => 'local',
            'mime_type' => 'image/jpeg',
            'size' => 18,
            'original_name' => 'photo.jpg',
            'category' => 'before',
            'uploaded_by' => $hk->id,
        ]);

        if ($imageCreatedAt) {
            Image::where('id', $image->id)->update(['created_at' => $imageCreatedAt]);
        }

        return [$image->fresh(), $path];
    }
}
