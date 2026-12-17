<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\GlobalRate;
use App\Models\Room;
use App\Models\RoomStatePeriod;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🔎 (2026-12-17) GET /front-desk/available-rooms — เลขห้องที่ว่างตลอดช่วง [check_in, check_out)
 *    ทุกประเภทห้อง สำหรับ admin/staff ตัดสินใจย้ายห้องเอง (change-room)
 *
 * สัญญาที่ pin:
 * - ไม่กรอง room type · เรียงตาม room_number
 * - "ว่าง" = ไม่มี BR holdingSlot() ผูกห้องทับช่วง + ไม่ติด maintenance period (ชุดเดียวกับ change-room)
 * - reserved period ไม่บล็อก แต่ติดธง is_reserved + reserved_periods
 * - BR ที่ไม่ยึด slot (checked_out / no_show / บิล complete / draft หมดเวลา) และ BR ไม่มีเลขห้อง ไม่ตัดห้อง
 * - half-open: BR ที่จบวัน check_in หรือเริ่มวัน check_out ไม่ทับ
 * - check_in ย้อนอดีตได้ (ย้ายกลางพัก) · เพดาน 366 คืน · admin+staff เท่านั้น
 */
class AvailableRoomsForMoveTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/front-desk/available-rooms';

    private function createRoomType(string $nameEn, int $dailyRate = 1500): RoomType
    {
        $rt = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => $nameEn,
            'name_th' => $nameEn.' TH',
            'max_guests' => 2,
        ]);
        GlobalRate::create([
            'rate_type' => 'daily',
            'room_type_id' => $rt->id,
            'code' => 'daily',
            'name_en' => $nameEn.' Daily',
            'default_price' => $dailyRate,
            'is_active' => true,
        ]);

        return $rt;
    }

    private function createRoom(RoomType $roomType, string $number, string $status = 'available'): Room
    {
        return Room::create([
            'id' => Str::uuid(),
            'room_type_id' => $roomType->id,
            'room_number' => $number,
            'status' => $status,
        ]);
    }

    private function createBooking(array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'source' => 'online',
            'status' => 'confirmed',
            'total_amount' => 3000,
        ], $overrides));
    }

    private function createBookingRoom(Booking $booking, RoomType $roomType, ?Room $room, string $checkIn, string $checkOut, string $status = 'confirmed'): BookingRoom
    {
        return BookingRoom::create([
            'id' => Str::uuid(),
            'booking_id' => $booking->id,
            'room_type_id' => $roomType->id,
            'room_id' => $room?->id,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'guests' => [['title' => 'mr', 'name' => 'Guest', 'nationality' => 'TH']],
            'status' => $status,
            'room_amount' => 3000,
            'discount_amount' => 0,
            'amount' => 3000,
        ]);
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    private function asStaff(): static
    {
        return $this->actingAs(User::factory()->create(['role' => 'staff']), 'sanctum');
    }

    private function fetch(string $checkIn, string $checkOut)
    {
        return $this->asStaff()->getJson(self::ENDPOINT.'?check_in='.$checkIn.'&check_out='.$checkOut);
    }

    /** @return string[] */
    private function roomNumbers($response): array
    {
        return array_column($response->json('rooms'), 'room_number');
    }

    // ============================================
    // 🏨 1. รายการห้องข้ามประเภท + รูปแบบ response
    // ============================================

    public function test_lists_free_rooms_of_every_room_type_sorted_by_room_number(): void
    {
        $standard = $this->createRoomType('Standard');
        $deluxe = $this->createRoomType('Deluxe', 2500);
        $this->createRoom($deluxe, '701');
        $this->createRoom($standard, '502');
        $room501 = $this->createRoom($standard, '501', 'dirty');

        $response = $this->fetch($this->day(10), $this->day(13));

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('check_in', $this->day(10))
            ->assertJsonPath('check_out', $this->day(13))
            ->assertJsonPath('nights', 3)
            ->assertJsonPath('total_rooms', 3);
        $this->assertSame(['501', '502', '701'], $this->roomNumbers($response));

        $first = $response->json('rooms.0');
        $this->assertSame((string) $room501->id, (string) $first['id']);
        $this->assertSame((string) $standard->id, (string) $first['room_type_id']);
        $this->assertSame('Standard', $first['room_type_name_en']);
        $this->assertSame('Standard TH', $first['room_type_name_th']);
        $this->assertSame(2, $first['max_guests']);
        // สถานะบอร์ดถูกส่งออกไปเฉย ๆ ไม่ใช่เงื่อนไขกรอง
        $this->assertSame('dirty', $first['status']);
        $this->assertFalse($first['is_reserved']);
        $this->assertSame([], $first['reserved_periods']);
    }

    // ============================================
    // ⏱️ 2. Overlap กับ BR ที่ยึด slot
    // ============================================

    public function test_excludes_room_held_by_booking_on_any_night_of_the_range(): void
    {
        $standard = $this->createRoomType('Standard');
        $partial = $this->createRoom($standard, '501');
        $this->createRoom($standard, '502');

        // ทับแค่คืนสุดท้ายของช่วง → ห้องไม่ว่าง "ตลอดทั้งช่วง"
        $this->createBookingRoom($this->createBooking(), $standard, $partial, $this->day(12), $this->day(15));

        $this->assertSame(['502'], $this->roomNumbers($this->fetch($this->day(10), $this->day(13))));
    }

    public function test_half_open_adjacent_bookings_do_not_block(): void
    {
        $standard = $this->createRoomType('Standard');
        $room = $this->createRoom($standard, '501');
        $booking = $this->createBooking();

        // จบวัน check_in และเริ่มวัน check_out พอดี — ไม่ทับคืนใดในช่วง
        $this->createBookingRoom($booking, $standard, $room, $this->day(7), $this->day(10));
        $this->createBookingRoom($booking, $standard, $room, $this->day(13), $this->day(15));

        $this->assertSame(['501'], $this->roomNumbers($this->fetch($this->day(10), $this->day(13))));
    }

    public function test_bookings_that_do_not_hold_a_slot_do_not_block(): void
    {
        $standard = $this->createRoomType('Standard');
        $checkedOut = $this->createRoom($standard, '501');
        $noShow = $this->createRoom($standard, '502');
        $completeBill = $this->createRoom($standard, '503');
        $expiredDraft = $this->createRoom($standard, '504');

        [$in, $out] = [$this->day(10), $this->day(13)];
        $this->createBookingRoom($this->createBooking(), $standard, $checkedOut, $in, $out, 'checked_out');
        $this->createBookingRoom($this->createBooking(), $standard, $noShow, $in, $out, 'no_show');
        $this->createBookingRoom($this->createBooking(['status' => 'complete']), $standard, $completeBill, $in, $out);
        $this->createBookingRoom($this->createBooking([
            'status' => 'draft',
            'payment_type' => 'full',
            'payment_deadline' => now()->subMinutes(5),
        ]), $standard, $expiredDraft, $in, $out, 'draft');

        $this->assertSame(['501', '502', '503', '504'], $this->roomNumbers($this->fetch($in, $out)));
    }

    public function test_unassigned_booking_room_does_not_block_any_physical_room(): void
    {
        $standard = $this->createRoomType('Standard');
        $this->createRoom($standard, '501');
        $this->createBookingRoom($this->createBooking(), $standard, null, $this->day(10), $this->day(13));

        $this->assertSame(['501'], $this->roomNumbers($this->fetch($this->day(10), $this->day(13))));
    }

    // ============================================
    // 🗓️ 3. Room state periods
    // ============================================

    public function test_maintenance_period_blocks_and_reserved_period_is_flagged(): void
    {
        $standard = $this->createRoomType('Standard');
        $maintenance = $this->createRoom($standard, '501');
        $reserved = $this->createRoom($standard, '502');
        $this->createRoom($standard, '503');
        $admin = User::factory()->create(['role' => 'admin']);

        RoomStatePeriod::create([
            'room_id' => $maintenance->id,
            'kind' => RoomStatePeriod::KIND_MAINTENANCE,
            'start_date' => $this->day(12),
            'end_date' => $this->day(14),
            'created_by' => $admin->id,
        ]);
        RoomStatePeriod::create([
            'room_id' => $reserved->id,
            'kind' => RoomStatePeriod::KIND_RESERVED,
            'start_date' => $this->day(11),
            'end_date' => null,
            'created_by' => $admin->id,
        ]);

        $response = $this->fetch($this->day(10), $this->day(13));

        $this->assertSame(['502', '503'], $this->roomNumbers($response));
        $this->assertTrue($response->json('rooms.0.is_reserved'));
        $this->assertSame($this->day(11), $response->json('rooms.0.reserved_periods.0.start_date'));
        $this->assertNull($response->json('rooms.0.reserved_periods.0.end_date'));
        $this->assertFalse($response->json('rooms.1.is_reserved'));
    }

    // ============================================
    // 🚪 4. สัญญาคู่กับ change-room
    // ============================================

    public function test_listed_room_is_accepted_by_change_room_and_unlisted_room_is_rejected(): void
    {
        $standard = $this->createRoomType('Standard');
        $current = $this->createRoom($standard, '501');
        $free = $this->createRoom($standard, '502');
        $taken = $this->createRoom($standard, '503');

        [$in, $out] = [$this->day(10), $this->day(13)];
        $booking = $this->createBooking(['status' => 'paid']);
        $br = $this->createBookingRoom($booking, $standard, $current, $in, $out);
        $this->createBookingRoom($this->createBooking(), $standard, $taken, $this->day(11), $this->day(12));

        // ห้องปัจจุบันของ BR เองก็ถูกนับว่าไม่ว่าง (change-room ห้ามย้ายเข้าห้องเดิมอยู่แล้ว)
        $this->assertSame(['502'], $this->roomNumbers($this->fetch($in, $out)));

        $changeRoom = "/api/v1/front-desk/{$booking->id}/rooms/{$br->id}/change-room";
        $this->asStaff()->postJson($changeRoom, ['room_id' => $taken->id])->assertStatus(422);
        $this->asStaff()->postJson($changeRoom, ['room_id' => $free->id])->assertOk();
    }

    // ============================================
    // ✅ 5. Validation
    // ============================================

    public function test_past_check_in_is_allowed_for_in_stay_moves(): void
    {
        $standard = $this->createRoomType('Standard');
        $this->createRoom($standard, '501');

        $this->fetch($this->day(-2), $this->day(1))
            ->assertOk()
            ->assertJsonPath('nights', 3);
    }

    public function test_requires_both_dates(): void
    {
        $this->asStaff()->getJson(self::ENDPOINT)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['check_in', 'check_out']);
    }

    public function test_check_out_must_be_after_check_in(): void
    {
        $this->fetch($this->day(10), $this->day(10))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['check_out']);
    }

    public function test_range_is_capped_at_366_nights(): void
    {
        $this->fetch($this->day(1), $this->day(368))
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->fetch($this->day(1), $this->day(367))->assertOk();
    }

    // ============================================
    // 🔒 6. Authorization
    // ============================================

    public function test_admin_can_access(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->getJson(self::ENDPOINT.'?check_in='.$this->day(1).'&check_out='.$this->day(2))
            ->assertOk();
    }

    public function test_non_front_desk_roles_are_forbidden(): void
    {
        foreach (['user', 'ku_member', 'housekeeping'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]), 'sanctum')
                ->getJson(self::ENDPOINT.'?check_in='.$this->day(1).'&check_out='.$this->day(2))
                ->assertStatus(403);
        }
    }

    public function test_requires_authentication(): void
    {
        $this->getJson(self::ENDPOINT.'?check_in='.$this->day(1).'&check_out='.$this->day(2))
            ->assertStatus(401);
    }
}
