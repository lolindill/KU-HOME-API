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
 * 🛡️ (2026-12-17) RoomMove type-capacity guard (change-room + shift-dates) — regression ของ bug overbooking
 *
 *    เดิม change-room ตรวจแค่ห้องกายภาพ (overlap + maintenance) → ย้ายแขกข้ามประเภทเข้าห้องที่ว่างจริง
 *    ได้แม้ประเภทปลายทางถูก BR ที่ยังไม่มีเลขห้องจองเต็มแล้ว → assign-rooms จัดห้องไม่ลงภายหลัง
 *    shift-dates เดิมไม่ตรวจเลย (BR ไม่มีห้องข้ามตรวจทั้งหมด · BR มีห้องตรวจแค่ห้องตัวเอง)
 *
 *    กติการายคืน: demand + 1 ≤ pool
 *    - pool = ห้องของประเภทไม่ติด period คืนนั้น + ห้องที่ BR จะอยู่เสมอ (แม้ติด reserved)
 *    - demand = BR holdingSlot ของประเภท (ตัดตัวเอง · ตัด BR ที่อยู่ห้องนอก pool)
 *    - change-room: ตรวจ [max(check_in, วันนี้), check_out) เฉพาะย้ายข้ามประเภท
 *    - shift-dates: ตรวจเฉพาะคืนที่เพิ่งได้มา (ชุดใหม่ − ชุดเดิม)
 */
class RoomMoveTypeCapacityTest extends TestCase
{
    use RefreshDatabase;

    private RoomType $standard;

    private RoomType $deluxe;

    protected function setUp(): void
    {
        parent::setUp();
        $this->standard = $this->createRoomType('Standard', 1500);
        $this->deluxe = $this->createRoomType('Deluxe', 2500);
    }

    private function createRoomType(string $nameEn, int $dailyRate): RoomType
    {
        $rt = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => $nameEn,
            'name_th' => $nameEn,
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

    private function createBooking(string $status = 'confirmed'): Booking
    {
        return Booking::create([
            'user_id' => User::factory()->create()->id,
            'source' => 'online',
            'status' => $status,
            'total_amount' => 3000,
        ]);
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

    /** BR ประเภทปลายทางที่ยังไม่มีเลขห้อง (รอ assign-rooms) */
    private function holdUnassigned(RoomType $roomType, string $checkIn, string $checkOut): BookingRoom
    {
        return $this->createBookingRoom($this->createBooking(), $roomType, null, $checkIn, $checkOut);
    }

    private function reserve(Room $room, string $start, ?string $end): void
    {
        RoomStatePeriod::create([
            'room_id' => $room->id,
            'kind' => RoomStatePeriod::KIND_RESERVED,
            'start_date' => $start,
            'end_date' => $end,
            'created_by' => User::factory()->create(['role' => 'admin'])->id,
        ]);
    }

    private function day(int $offset): string
    {
        return now()->addDays($offset)->toDateString();
    }

    /** BR ประเภท Standard ที่มีเลขห้องแล้ว พร้อมย้าย (pre-checkin) ช่วง [day(in), day(out)) */
    private function movableStandardBr(int $in = 10, int $out = 13): array
    {
        $booking = $this->createBooking('paid');
        $br = $this->createBookingRoom($booking, $this->standard, $this->createRoom($this->standard, '501'), $this->day($in), $this->day($out));

        return [$booking, $br];
    }

    private function changeRoom(Booking $booking, BookingRoom $br, Room $target)
    {
        return $this->actingAs(User::factory()->create(['role' => 'staff']), 'sanctum')
            ->postJson("/api/v1/front-desk/{$booking->id}/rooms/{$br->id}/change-room", ['room_id' => $target->id]);
    }

    // ============================================
    // 🐛 1. Bug เดิม — ประเภทปลายทางเต็มด้วย BR ที่ยังไม่มีเลขห้อง
    // ============================================

    public function test_cross_type_move_is_rejected_when_target_type_is_fully_held_by_unassigned_bookings(): void
    {
        [$booking, $br] = $this->movableStandardBr();
        $target = $this->createRoom($this->deluxe, '701');
        $this->createRoom($this->deluxe, '702');
        // Deluxe 2 ห้องว่างกายภาพ แต่มี BR Deluxe รอจัดห้อง 2 รายการทับช่วง
        $this->holdUnassigned($this->deluxe, $this->day(10), $this->day(13));
        $this->holdUnassigned($this->deluxe, $this->day(11), $this->day(12));

        $response = $this->changeRoom($booking, $br, $target);

        $response->assertStatus(422)->assertJsonPath('status', 'error');
        $this->assertStringContainsString('ไม่มีที่ว่างเหลือในคืนวันที่ '.$this->day(11), $response->json('message'));
        // ไม่มีอะไรถูกเขียน — BR ยังอยู่ห้อง/ประเภทเดิม
        $this->assertDatabaseHas('booking_rooms', [
            'id' => $br->id,
            'room_type_id' => $this->standard->id,
            'room_id' => $br->room_id,
        ]);
    }

    public function test_cross_type_move_is_allowed_when_target_type_has_a_spare_slot_every_night(): void
    {
        [$booking, $br] = $this->movableStandardBr();
        $target = $this->createRoom($this->deluxe, '701');
        $this->createRoom($this->deluxe, '702');
        $this->holdUnassigned($this->deluxe, $this->day(10), $this->day(13));

        $this->changeRoom($booking, $br, $target)->assertOk();
        $this->assertDatabaseHas('booking_rooms', [
            'id' => $br->id,
            'room_type_id' => $this->deluxe->id,
            'room_id' => $target->id,
        ]);
    }

    // ============================================
    // 🌙 2. นับรายคืน ไม่ใช่นับทั้งช่วง
    // ============================================

    public function test_capacity_is_checked_per_night_not_per_range(): void
    {
        // พัก 10 คืน · Deluxe 2 ห้อง · BR Deluxe รอจัดห้อง 2 รายการ แต่ไม่ทับกันเอง (สูงสุด 1 รายการ/คืน)
        // นับทั้งช่วงจะได้ 2 + 1 > 2 (false 422) · รายคืนได้ 1 + 1 ≤ 2 → ผ่าน
        [$booking, $br] = $this->movableStandardBr(10, 20);
        $target = $this->createRoom($this->deluxe, '701');
        $this->createRoom($this->deluxe, '702');
        $this->holdUnassigned($this->deluxe, $this->day(10), $this->day(13));
        $this->holdUnassigned($this->deluxe, $this->day(15), $this->day(18));

        $this->changeRoom($booking, $br, $target)->assertOk();
    }

    public function test_past_nights_of_an_in_stay_move_are_not_checked(): void
    {
        // แขกเข้าพักแล้ว (check_in ย้อน 3 วัน) · Deluxe 1 ห้อง · มี BR Deluxe ค้างข้อมูลเฉพาะคืนที่ผ่านไปแล้ว
        $booking = $this->createBooking('confirmed');
        $br = $this->createBookingRoom(
            $booking,
            $this->standard,
            $this->createRoom($this->standard, '501', 'occupied'),
            $this->day(-3),
            $this->day(2),
            'checked_in'
        );
        $target = $this->createRoom($this->deluxe, '701');
        $this->holdUnassigned($this->deluxe, $this->day(-3), $this->day(-1));

        $this->changeRoom($booking, $br, $target)->assertOk();
    }

    // ============================================
    // 🏨 3. ห้องสำรอง (reserved period)
    // ============================================

    public function test_reserved_target_room_joins_the_pool(): void
    {
        // Deluxe: 701 ติด reserved · 702 ขายได้ · BR Deluxe รอจัดห้อง 1 รายการ (กิน 702)
        // ย้ายเข้า 701 (ห้องสำรอง) ไม่แย่งห้องขาย → ผ่าน
        [$booking, $br] = $this->movableStandardBr();
        $reservedRoom = $this->createRoom($this->deluxe, '701');
        $this->createRoom($this->deluxe, '702');
        $this->reserve($reservedRoom, $this->day(0), null);
        $this->holdUnassigned($this->deluxe, $this->day(10), $this->day(13));

        $this->changeRoom($booking, $br, $reservedRoom)->assertOk();
    }

    public function test_reserved_room_of_target_type_is_not_counted_as_capacity_for_another_room(): void
    {
        // สถานการณ์เดียวกัน แต่ย้ายเข้า 702 (ห้องขายห้องสุดท้าย) → BR ที่รอจัดห้องจะไม่มีห้อง → 422
        [$booking, $br] = $this->movableStandardBr();
        $reservedRoom = $this->createRoom($this->deluxe, '701');
        $sellable = $this->createRoom($this->deluxe, '702');
        $this->reserve($reservedRoom, $this->day(0), null);
        $this->holdUnassigned($this->deluxe, $this->day(10), $this->day(13));

        $this->changeRoom($booking, $br, $sellable)->assertStatus(422);
    }

    public function test_booking_assigned_into_a_reserved_room_does_not_consume_the_pool(): void
    {
        // Deluxe: 701 ติด reserved และมีแขกที่ admin จัดลงห้องสำรองไว้แล้ว · 702 ว่าง
        // แขกใน 701 ไม่ได้ใช้ห้องขาย → ย้ายเข้า 702 ได้
        [$booking, $br] = $this->movableStandardBr();
        $reservedRoom = $this->createRoom($this->deluxe, '701');
        $sellable = $this->createRoom($this->deluxe, '702');
        $this->reserve($reservedRoom, $this->day(0), null);
        $this->createBookingRoom($this->createBooking(), $this->deluxe, $reservedRoom, $this->day(10), $this->day(13));

        $this->changeRoom($booking, $br, $sellable)->assertOk();
    }

    // ============================================
    // 🚪 4. ย้ายในประเภทเดิม — ไม่ตรวจ
    // ============================================

    public function test_same_type_move_is_not_blocked_even_if_the_type_is_already_over_capacity(): void
    {
        // Standard 2 ห้อง: 501 (BR ที่จะย้าย) + 502 ว่าง · BR Standard รอจัดห้องอีก 2 รายการ (ล้นอยู่แล้ว)
        // ย้ายหนีห้องในประเภทเดิมไม่เปลี่ยนจำนวน BR ต่อประเภท → ต้องผ่าน
        [$booking, $br] = $this->movableStandardBr();
        $target = $this->createRoom($this->standard, '502');
        $this->holdUnassigned($this->standard, $this->day(10), $this->day(13));
        $this->holdUnassigned($this->standard, $this->day(10), $this->day(13));

        $this->changeRoom($booking, $br, $target)->assertOk();
    }

    // ============================================
    // 📅 5. Shift-dates (PUT /front-desk/{bookingId}/rooms/{bookingRoomId}/dates)
    // ============================================

    private function shiftDates(Booking $booking, BookingRoom $br, int $in, int $out)
    {
        return $this->actingAs(User::factory()->create(['role' => 'staff']), 'sanctum')
            ->putJson("/api/v1/front-desk/{$booking->id}/rooms/{$br->id}/dates", [
                'check_in' => $this->day($in),
                'check_out' => $this->day($out),
            ]);
    }

    public function test_shift_dates_of_unassigned_booking_room_is_rejected_when_type_is_full_on_new_nights(): void
    {
        // Deluxe 1 ห้อง · BR Deluxe ไม่มีเลขห้อง (เดิมข้ามตรวจทั้งหมด) · คืน 20–21 มี BR Deluxe รอจัดห้องอยู่แล้ว
        $this->createRoom($this->deluxe, '701');
        $booking = $this->createBooking('paid');
        $br = $this->createBookingRoom($booking, $this->deluxe, null, $this->day(10), $this->day(12));
        $this->holdUnassigned($this->deluxe, $this->day(20), $this->day(22));

        $response = $this->shiftDates($booking, $br, 20, 22);

        $response->assertStatus(422)->assertJsonPath('status', 'error');
        $this->assertStringContainsString('ไม่มีที่ว่างเหลือในคืนวันที่ '.$this->day(20), $response->json('message'));
        $this->assertSame($this->day(10), $br->fresh()->check_in->toDateString());
    }

    public function test_shift_dates_of_assigned_booking_room_is_rejected_when_type_is_full_on_new_nights(): void
    {
        // Deluxe 2 ห้อง · BR อยู่ 701 (ห้องตัวเองว่างช่วงใหม่ — ผ่าน guard ห้องเดิม)
        // คืนใหม่มี BR Deluxe รอจัดห้อง 2 รายการ → เหลือ 702 ห้องเดียวให้ 2 รายการ = overbooking
        $own = $this->createRoom($this->deluxe, '701');
        $this->createRoom($this->deluxe, '702');
        $booking = $this->createBooking('paid');
        $br = $this->createBookingRoom($booking, $this->deluxe, $own, $this->day(10), $this->day(12));
        $this->holdUnassigned($this->deluxe, $this->day(20), $this->day(22));
        $this->holdUnassigned($this->deluxe, $this->day(20), $this->day(22));

        $this->shiftDates($booking, $br, 20, 22)->assertStatus(422);
        $this->assertSame($this->day(10), $br->fresh()->check_in->toDateString());
    }

    public function test_shift_dates_only_checks_nights_the_booking_room_did_not_already_hold(): void
    {
        // Deluxe 1 ห้อง ล้นอยู่แล้วคืน 10–12 (BR นี้ + BR อื่นไม่มีห้อง) · เลื่อน +1 วัน → คืนใหม่คือ 13 คืนเดียว
        // คืน 13 ว่าง → ผ่าน (ตรวจคืน 11–12 ที่ซ้อนชุดเดิมจะได้ false 422 ทั้งที่การเลื่อนไม่ได้ทำให้แย่ลง)
        $this->createRoom($this->deluxe, '701');
        $booking = $this->createBooking('paid');
        $br = $this->createBookingRoom($booking, $this->deluxe, null, $this->day(10), $this->day(13));
        $this->holdUnassigned($this->deluxe, $this->day(10), $this->day(13));

        $this->shiftDates($booking, $br, 11, 14)->assertOk();
        $this->assertSame($this->day(11), $br->fresh()->check_in->toDateString());
    }

    public function test_shift_dates_counts_own_reserved_room_into_the_pool(): void
    {
        // Deluxe: 701 (ห้องของ BR) ติด reserved · 702 ขายได้ · คืนใหม่มี BR Deluxe รอจัดห้อง 1 รายการ (กิน 702)
        // BR นี้อยู่ห้องสำรองของตัวเอง ไม่แย่งห้องขาย → ผ่าน
        $own = $this->createRoom($this->deluxe, '701');
        $this->createRoom($this->deluxe, '702');
        $this->reserve($own, $this->day(0), null);
        $booking = $this->createBooking('paid');
        $br = $this->createBookingRoom($booking, $this->deluxe, $own, $this->day(10), $this->day(12));
        $this->holdUnassigned($this->deluxe, $this->day(20), $this->day(22));

        $this->shiftDates($booking, $br, 20, 22)->assertOk();
    }
}
