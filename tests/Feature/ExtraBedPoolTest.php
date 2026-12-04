<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\GlobalRate;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Addon\ExtraBedPool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🛏️ (03/12/26) pool เตียงเสริมทั้งโรงแรมต่อคืน — config reporting.extra_bed_fleet_size
 *
 *    - Σ extra_beds_by_night ของ BR ใน holdingSlot() ต่อคืน ต้องไม่เกิน pool → เกิน 422 + rollBack
 *    - ตรวจทุก write path: create / add-rooms / PUT BR / PUT batch / shift-dates
 *    - ตรวจเฉพาะคืนที่ write "เพิ่ม" เตียง — การลดไม่ถูก block แม้คืนนั้นเกิน pool อยู่ก่อน
 *    - draft หมดอายุไม่กินเตียง · admin โดน guard เหมือนกัน
 */
class ExtraBedPoolTest extends TestCase
{
    use RefreshDatabase;

    private static int $roomSeq = 0;

    private RoomType $type;

    protected function setUp(): void
    {
        parent::setUp();

        config(['reporting.extra_bed_fleet_size' => 3]);

        GlobalRate::create([
            'rate_type' => 'addon', 'room_type_id' => null, 'code' => 'extra_bed',
            'name_en' => 'Extra Bed', 'default_price' => 100, 'is_active' => true,
        ]);

        $this->type = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => 'Family',
            'name_th' => 'Family',
            'max_guests' => 2,
            'max_extra_beds' => 2,
        ]);
        GlobalRate::create([
            'rate_type' => 'daily', 'room_type_id' => $this->type->id, 'code' => null,
            'name_en' => 'Family Daily', 'default_price' => 1000, 'is_active' => true,
        ]);
        for ($i = 0; $i < 6; $i++) {
            Room::create([
                'id' => Str::uuid(),
                'room_type_id' => $this->type->id,
                'room_number' => '77'.(++self::$roomSeq),
                'status' => 'available',
            ]);
        }
    }

    private function night(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    /** 2 คืน: +3 +4 */
    private function stay(): array
    {
        return ['check_in' => $this->night(3), 'check_out' => $this->night(5)];
    }

    /** fixture ตรง — booking + BR + addon ถือเตียงตาม map */
    private function holdBeds(array $byNight, array $bookingAttrs = [], string $brStatus = 'draft'): array
    {
        $booking = Booking::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'source' => 'online',
            'status' => 'draft',
            'total_amount' => 0,
            'payment_deadline' => now()->addHours(24),
        ], $bookingAttrs));
        $br = BookingRoom::create(array_merge([
            'booking_id' => $booking->id,
            'room_type_id' => $this->type->id,
            'status' => $brStatus,
            'guests' => [['name' => 'A']],
        ], $this->stay()));
        Addon::create(['booking_room_id' => $br->id, 'extra_beds_by_night' => $byNight ?: null]);

        return [$booking, $br];
    }

    private function createWithBeds(User $user, array $byNight)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'source' => 'online',
            'booking_rooms' => [array_merge(
                ['room_type_id' => $this->type->id, 'addons' => ['extra_beds_by_night' => $byNight]],
                $this->stay()
            )],
        ]);
    }

    public function test_create_over_pool_rejected_and_rolled_back(): void
    {
        $this->holdBeds([$this->night(3) => 2, $this->night(4) => 2]);
        $bookingsBefore = Booking::count();

        $res = $this->createWithBeds(User::factory()->create(), [$this->night(4) => 2]);

        $res->assertStatus(422);
        $this->assertStringContainsString("เตียงเสริมคืนวันที่ {$this->night(4)} ไม่เพียงพอ", $res->json('message'));
        $this->assertStringContainsString('สูงสุด 3 เตียง', $res->json('message'));
        $this->assertSame($bookingsBefore, Booking::count());
    }

    public function test_create_within_pool_accepted(): void
    {
        $this->holdBeds([$this->night(3) => 2, $this->night(4) => 2]);

        $this->createWithBeds(User::factory()->create(), [$this->night(3) => 1, $this->night(4) => 1])
            ->assertStatus(201);

        $this->assertSame([$this->night(3) => 3, $this->night(4) => 3], ExtraBedPool::usageByNight([$this->night(3), $this->night(4)]));
    }

    public function test_pool_is_counted_per_night(): void
    {
        // คืน +3 เต็ม แต่คืน +4 ว่าง → ขอเฉพาะ +4 ผ่าน
        $this->holdBeds([$this->night(3) => 2]);
        $this->holdBeds([$this->night(3) => 1]);

        $this->createWithBeds(User::factory()->create(), [$this->night(4) => 2])->assertStatus(201);
        $this->createWithBeds(User::factory()->create(), [$this->night(3) => 1])->assertStatus(422);
    }

    public function test_multi_room_create_counts_own_batch(): void
    {
        $res = $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/v1/bookings', [
            'source' => 'online',
            'booking_rooms' => [
                array_merge(['room_type_id' => $this->type->id, 'addons' => ['extra_beds_by_night' => [$this->night(3) => 2]]], $this->stay()),
                array_merge(['room_type_id' => $this->type->id, 'addons' => ['extra_beds_by_night' => [$this->night(3) => 2]]], $this->stay()),
            ],
        ]);

        $res->assertStatus(422);
        $this->assertSame(0, Booking::count());
    }

    public function test_expired_draft_and_complete_booking_do_not_hold_beds(): void
    {
        $this->holdBeds([$this->night(3) => 2], ['payment_deadline' => now()->subMinute()]);
        $this->holdBeds([$this->night(3) => 2], ['status' => 'complete'], 'checked_out');

        $this->createWithBeds(User::factory()->create(), [$this->night(3) => 2])->assertStatus(201);
    }

    public function test_admin_is_also_bound_by_pool(): void
    {
        $this->holdBeds([$this->night(3) => 2]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->createWithBeds($admin, [$this->night(3) => 2])->assertStatus(422);
    }

    public function test_add_rooms_over_pool_rejected(): void
    {
        $this->holdBeds([$this->night(3) => 2]);
        $user = User::factory()->create();
        $created = $this->createWithBeds($user, [])->assertStatus(201);
        $bookingId = $created->json('booking_id');

        $res = $this->actingAs($user, 'sanctum')->postJson("/api/v1/bookings/{$bookingId}/rooms", [
            'booking_rooms' => [array_merge(
                ['room_type_id' => $this->type->id, 'addons' => ['extra_beds_by_night' => [$this->night(3) => 2]]],
                $this->stay()
            )],
        ]);

        $res->assertStatus(422);
        $this->assertSame(1, BookingRoom::where('booking_id', $bookingId)->count());
    }

    public function test_put_room_increase_over_pool_rejected_and_unchanged(): void
    {
        $this->holdBeds([$this->night(3) => 2]);
        [$booking, $br] = $this->holdBeds([$this->night(3) => 1]);

        $res = $this->actingAs($booking->user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", [
                'addons' => ['extra_beds_by_night' => [$this->night(3) => 2]],
            ]);

        $res->assertStatus(422);
        $this->assertSame([$this->night(3) => 1], $br->fresh()->addon->extra_beds_by_night);
    }

    public function test_put_room_decrease_allowed_on_already_overflowed_night(): void
    {
        // ข้อมูลเก่าก่อนมี guard: คืน +3 ถูกจองไว้ 4 > pool 3
        $this->holdBeds([$this->night(3) => 2]);
        [$booking, $br] = $this->holdBeds([$this->night(3) => 2]);

        $this->actingAs($booking->user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", [
                'addons' => ['extra_beds_by_night' => [$this->night(3) => 1]],
            ])->assertStatus(200);

        // แก้ field อื่นที่ไม่แตะเตียงก็ไม่ถูก block
        $this->actingAs($booking->user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", [
                'addons' => ['breakfast_enabled' => false],
            ])->assertStatus(200);
    }

    public function test_batch_update_over_pool_rejected_all_or_nothing(): void
    {
        $user = User::factory()->create();
        $created = $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'source' => 'online',
            'booking_rooms' => [
                array_merge(['room_type_id' => $this->type->id], $this->stay()),
                array_merge(['room_type_id' => $this->type->id], $this->stay()),
            ],
        ])->assertStatus(201);
        $bookingId = $created->json('booking_id');
        $ids = collect($created->json('booking_rooms'))->pluck('id');

        $res = $this->actingAs($user, 'sanctum')->putJson("/api/v1/bookings/{$bookingId}/rooms", [
            'booking_rooms' => $ids->map(fn ($id) => [
                'booking_room_id' => $id,
                'addons' => ['extra_beds_by_night' => [$this->night(3) => 2]],
            ])->all(),
        ]);

        $res->assertStatus(422);
        foreach ($ids as $id) {
            $this->assertEmpty(BookingRoom::findOrFail($id)->addon?->extra_beds_by_night);
        }
    }

    public function test_shift_dates_into_full_night_rejected(): void
    {
        // คืน +5 เต็ม (3 เตียง) · BR ที่จะย้ายถือ 1 เตียงคืน +3,+4 → ย้าย +2 วันไปคืน +5,+6
        $other = Booking::create([
            'user_id' => User::factory()->create()->id, 'source' => 'online', 'status' => 'draft',
            'total_amount' => 0, 'payment_deadline' => now()->addHours(24),
        ]);
        $otherBr = BookingRoom::create([
            'booking_id' => $other->id, 'room_type_id' => $this->type->id, 'status' => 'draft',
            'check_in' => $this->night(5), 'check_out' => $this->night(6),
        ]);
        Addon::create(['booking_room_id' => $otherBr->id, 'extra_beds_by_night' => [$this->night(5) => 3]]);

        [$booking, $br] = $this->holdBeds(
            [$this->night(3) => 1, $this->night(4) => 1],
            ['status' => 'confirmed', 'payment_deadline' => null],
            'confirmed'
        );
        $admin = User::factory()->create(['role' => 'admin']);

        $res = $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/front-desk/{$booking->id}/rooms/{$br->id}/dates", [
                'check_in' => $this->night(5),
                'check_out' => $this->night(7),
            ]);

        $res->assertStatus(422);
        $this->assertStringContainsString("เตียงเสริมคืนวันที่ {$this->night(5)} ไม่เพียงพอ", $res->json('message'));
        $this->assertSame($this->night(3), $br->fresh()->check_in->toDateString());
    }
}
