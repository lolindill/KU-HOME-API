<?php

namespace Tests\Feature;

use App\Models\Addon;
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
 * 👑 King-size capacity guard ตอนจอง/แก้ห้อง (01/12/26)
 *
 * เดิม availability ตอนจองนับแค่ราย room_type → ขอ bed_preference=king_size เกินจำนวนห้อง king
 * ได้ 201 แล้วไปพังตอน auto-assign (allocator บังคับ king เป็น hard constraint)
 * ตอนนี้ทั้ง 4 write paths (create / add rooms / PUT BR / batch PUT) ตรวจ pool king เพิ่ม —
 * semantics เดียวกับ GET /availability?bed_type=king_size (RoomKingAvailabilityTest)
 */
class BookingKingCapacityTest extends TestCase
{
    use RefreshDatabase;

    private static int $roomSeq = 0;

    private function createRoomType(): RoomType
    {
        $rt = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => 'Deluxe',
            'name_th' => 'ดีลักซ์',
            'max_guests' => 2,
            'extra_bed_enabled' => false,
        ]);
        GlobalRate::create([
            'rate_type' => 'daily',
            'room_type_id' => $rt->id,
            'code' => null,
            'name_en' => 'Deluxe Daily',
            'default_price' => 1500,
            'is_active' => true,
        ]);

        return $rt;
    }

    private function createRoom(RoomType $roomType, string $bedType = 'twin'): Room
    {
        return Room::create([
            'id' => Str::uuid(),
            'room_type_id' => $roomType->id,
            'room_number' => '9'.str_pad((string) ++self::$roomSeq, 2, '0', STR_PAD_LEFT),
            'status' => 'available',
            'bed_type' => $bedType,
        ]);
    }

    /** BR ของบิลอื่นที่ยึด slot อยู่แล้ว (confirmed) ในช่วงวัน +2..+4 */
    private function holdOther(RoomType $roomType, ?string $bedPreference, ?Room $room = null): BookingRoom
    {
        $booking = Booking::create([
            'user_id' => User::factory()->create()->id,
            'source' => 'admin',
            'status' => 'confirmed',
            'total_amount' => 3000,
        ]);

        return BookingRoom::create([
            'booking_id' => $booking->id,
            'room_type_id' => $roomType->id,
            'room_id' => $room?->id,
            'bed_preference' => $bedPreference,
            'check_in' => now()->addDays(2)->toDateString(),
            'check_out' => now()->addDays(4)->toDateString(),
            'status' => 'confirmed',
        ]);
    }

    private function createDraftBooking(User $user, RoomType $roomType, array $prefs): Booking
    {
        $booking = Booking::create([
            'user_id' => $user->id,
            'source' => 'online',
            'status' => 'draft',
            'total_amount' => 3000 * count($prefs),
            'payment_deadline' => now()->addHours(24),
        ]);

        foreach ($prefs as $pref) {
            $br = BookingRoom::create([
                'booking_id' => $booking->id,
                'room_type_id' => $roomType->id,
                'room_id' => null,
                'bed_preference' => $pref,
                'check_in' => now()->addDays(2)->toDateString(),
                'check_out' => now()->addDays(4)->toDateString(),
                'status' => 'draft',
            ]);
            Addon::create([
                'booking_room_id' => $br->id,
                'early_checkIn_price' => 0,
                'late_checkOut_price' => 0,
            ]);
        }

        return $booking->fresh(['bookingRooms']);
    }

    private function roomRow(RoomType $roomType, ?string $pref, int $from = 2, int $to = 4): array
    {
        return array_filter([
            'room_type_id' => $roomType->id,
            'check_in' => now()->addDays($from)->toDateString(),
            'check_out' => now()->addDays($to)->toDateString(),
            'bed_preference' => $pref,
        ], fn ($v) => $v !== null);
    }

    private function postBooking(User $user, array $rows)
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'source' => 'online',
            'booking_rooms' => $rows,
        ]);
    }

    // ============================================
    // POST /bookings
    // ============================================

    public function test_create_rejects_more_king_requests_than_king_rooms(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $this->createRoom($rt);

        // ห้องรวมพอ (2 ≤ 3) แต่ king มีแค่ 1
        $response = $this->postBooking($user, [
            $this->roomRow($rt, 'king_size'),
            $this->roomRow($rt, 'king_size'),
        ]);

        $response->assertStatus(422)->assertJson(['status' => 'error']);
        $this->assertSame(0, Booking::where('user_id', $user->id)->count());
    }

    public function test_create_allows_king_requests_within_king_pool(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);

        $response = $this->postBooking($user, [
            $this->roomRow($rt, 'king_size'),
            $this->roomRow($rt, null),
        ]);

        $response->assertStatus(201);
    }

    public function test_create_rejects_king_when_room_type_has_no_king_rooms(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt);
        $this->createRoom($rt);

        $this->postBooking($user, [$this->roomRow($rt, 'king_size')])->assertStatus(422);
        // ไม่ระบุเตียง → จองได้ตามปกติ
        $this->postBooking($user, [$this->roomRow($rt, null)])->assertStatus(201);
    }

    public function test_unassigned_king_preference_of_other_booking_consumes_king_pool(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $this->holdOther($rt, 'king_size');

        $this->postBooking($user, [$this->roomRow($rt, 'king_size')])->assertStatus(422);
        // ห้อง twin ยังว่าง → ไม่ระบุเตียงจองได้
        $this->postBooking($user, [$this->roomRow($rt, null)])->assertStatus(201);
    }

    public function test_no_preference_booking_assigned_to_king_room_consumes_king_pool(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $king = $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $this->holdOther($rt, null, $king);

        $this->postBooking($user, [$this->roomRow($rt, 'king_size')])->assertStatus(422);
    }

    public function test_booking_assigned_to_twin_room_does_not_consume_king_pool(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $twin = $this->createRoom($rt);
        $this->createRoom($rt, 'king_size');
        $this->holdOther($rt, null, $twin);

        $this->postBooking($user, [$this->roomRow($rt, 'king_size')])->assertStatus(201);
    }

    public function test_king_request_on_non_overlapping_dates_is_allowed(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $this->holdOther($rt, 'king_size'); // +2..+4

        // +4..+6 — เช็คอินวันที่อีกบิลเช็คเอาท์ ไม่ทับ
        $this->postBooking($user, [$this->roomRow($rt, 'king_size', 4, 6)])->assertStatus(201);
    }

    public function test_king_room_under_maintenance_period_is_not_in_pool(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $king = $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        RoomStatePeriod::create([
            'room_id' => $king->id,
            'kind' => 'maintenance',
            'start_date' => now()->toDateString(),
            'end_date' => null,
        ]);

        $this->postBooking($user, [$this->roomRow($rt, 'king_size')])->assertStatus(422);
    }

    // ============================================
    // POST /bookings/{id}/rooms
    // ============================================

    public function test_add_rooms_counts_king_already_in_same_draft(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $this->createRoom($rt);
        $booking = $this->createDraftBooking($user, $rt, ['king_size']);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->id}/rooms", [
                'booking_rooms' => [$this->roomRow($rt, 'king_size')],
            ])
            ->assertStatus(422);

        $this->assertCount(1, $booking->fresh()->bookingRooms);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/bookings/{$booking->id}/rooms", [
                'booking_rooms' => [$this->roomRow($rt, null)],
            ])
            ->assertStatus(200);
    }

    // ============================================
    // PUT /bookings/{id}/rooms/{brId}
    // ============================================

    public function test_update_room_to_king_rejected_when_king_pool_full(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $this->createRoom($rt);
        $this->holdOther($rt, 'king_size');
        $booking = $this->createDraftBooking($user, $rt, [null]);
        $br = $booking->bookingRooms->first();

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", ['bed_preference' => 'king_size'])
            ->assertStatus(422);

        $this->assertNull($br->fresh()->bed_preference);
    }

    public function test_update_room_to_king_allowed_when_king_free(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $booking = $this->createDraftBooking($user, $rt, [null]);
        $br = $booking->bookingRooms->first();

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", ['bed_preference' => 'king_size'])
            ->assertStatus(200);

        $this->assertSame('king_size', $br->fresh()->bed_preference);
    }

    public function test_update_king_room_dates_onto_full_king_range_rejected(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $this->createRoom($rt);
        $this->holdOther($rt, 'king_size'); // +2..+4

        // draft king อยู่ช่วง +5..+7 ก่อน แล้วขยับมาทับ +2..+4
        $booking = $this->createDraftBooking($user, $rt, ['king_size']);
        $br = $booking->bookingRooms->first();
        $br->update([
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(7)->toDateString(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", [
                'check_in' => now()->addDays(2)->toDateString(),
                'check_out' => now()->addDays(4)->toDateString(),
            ])
            ->assertStatus(422);
    }

    public function test_update_unrelated_field_on_king_room_skips_king_recheck(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $booking = $this->createDraftBooking($user, $rt, ['king_size']);
        $br = $booking->bookingRooms->first();
        // ห้อง king ถูกปิดซ่อมทีหลัง — แก้ comment อย่างเดียวต้องไม่โดนบล็อก
        RoomStatePeriod::create([
            'room_id' => Room::where('bed_type', 'king_size')->first()->id,
            'kind' => 'maintenance',
            'start_date' => now()->toDateString(),
            'end_date' => null,
        ]);

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", ['billing_comment' => 'note'])
            ->assertStatus(200);
    }

    // ============================================
    // PUT /bookings/{id}/rooms (batch)
    // ============================================

    public function test_batch_update_rejects_two_rooms_switching_to_single_king(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $booking = $this->createDraftBooking($user, $rt, [null, null]);
        [$br1, $br2] = $booking->bookingRooms->values()->all();

        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms", [
                'booking_rooms' => [
                    ['booking_room_id' => $br1->id, 'bed_preference' => 'king_size'],
                    ['booking_room_id' => $br2->id, 'bed_preference' => 'king_size'],
                ],
            ])
            ->assertStatus(422);

        $this->assertNull($br1->fresh()->bed_preference);
        $this->assertNull($br2->fresh()->bed_preference);
    }

    public function test_batch_update_allows_swapping_king_between_rooms(): void
    {
        $user = User::factory()->create();
        $rt = $this->createRoomType();
        $this->createRoom($rt, 'king_size');
        $this->createRoom($rt);
        $booking = $this->createDraftBooking($user, $rt, ['king_size', null]);
        $br1 = $booking->bookingRooms->firstWhere('bed_preference', 'king_size');
        $br2 = $booking->bookingRooms->firstWhere('bed_preference', null);

        // final state มี king แค่ 1 → ผ่าน
        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms", [
                'booking_rooms' => [
                    ['booking_room_id' => $br1->id, 'bed_preference' => null],
                    ['booking_room_id' => $br2->id, 'bed_preference' => 'king_size'],
                ],
            ])
            ->assertStatus(200);

        $this->assertNull($br1->fresh()->bed_preference);
        $this->assertSame('king_size', $br2->fresh()->bed_preference);
    }
}
