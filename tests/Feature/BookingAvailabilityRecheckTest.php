<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\GlobalRate;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🛡️ (2026-12-08, wayfinder/booking-burst-hardening ticket 01) — TOCTOU createBooking
 *
 *    เดิม createBooking นับ availability ครั้งเดียว "ก่อน" Booking::generateUniqueConfirmation()
 *    — แต่ DB::transaction ซ้อนข้างในเป็น savepoint (ไม่ commit) row lock ของ booking_sequences
 *    จึงถือต่อจนถึง DB::commit() ชั้นนอก → หน้าต่าง race กว้างเท่าช่วง "นับ availability → commit"
 *    request อื่นที่ commit draft ในช่วงนั้นไม่เคยถูกนับ → สร้าง draft เกินจำนวนห้องได้
 *    เท่าจำนวน worker ที่รันพร้อมกัน
 *
 *    แก้ = นับซ้ำหลัง generateUniqueConfirmation() คืนค่า (จุดที่สอง authoritative —
 *    ขณะนั้นถือ lock อยู่ คู่แข่งต้องรอคิวแล้ว commit ก่อนเข้ามาเสมอ)
 *
 *    จำลอง race ใน test ด้วย DB::listen: ณ จุด query ครั้งแรกที่แตะ booking_sequences
 *    (จุดที่ request ถือ sequence lock แล้ว) ให้ฝัง booking_room draft แข่ง (holdingSlot นับ —
 *    ชนิดห้อง/ช่วงวันเดียวกัน) เข้า transaction เดียวกัน เทียบเท่า rival ที่ commit
 *    ระหว่าง "นับ availability ครั้งแรก → ถือ lock" พอดี
 *    - โค้ดเก่า (นับครั้งเดียว): ได้ 201 + booking_rooms ในช่วงเวลานั้นเกิน capacity → test ต้อง fail
 *    - โค้ดใหม่ (นับสองจุด): การนับจุดที่สองเห็น draft แข่ง → 422 + ไม่มี booking ค้าง
 */
class BookingAvailabilityRecheckTest extends TestCase
{
    use RefreshDatabase;

    // counter แทน rand() — กันเลขห้องชนกันเอง (precedent FrontDeskTest / BookingCapacitySellablePoolTest)
    private static int $roomSeq = 0;

    private RoomType $roomType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->roomType = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => 'Standard Twin',
            'name_th' => 'สแตนดาร์ด ทวิน',
            'max_guests' => 2,
        ]);
        GlobalRate::create([
            'rate_type' => 'daily',
            'room_type_id' => $this->roomType->id,
            'code' => null,
            'name_en' => 'Standard Twin Daily',
            'default_price' => 1500,
            'is_active' => true,
        ]);
        Room::create([
            'id' => Str::uuid(),
            'room_type_id' => $this->roomType->id,
            'room_number' => '9'.(++self::$roomSeq),
            'status' => 'available',
            'bed_type' => 'twin',
        ]);
    }

    private function window(int $startDays, int $endDays): array
    {
        return [
            'check_in' => now()->addDays($startDays)->toDateString(),
            'check_out' => now()->addDays($endDays)->toDateString(),
        ];
    }

    private function bookingPayload(array $window): array
    {
        return [
            'source' => 'online',
            'booking_rooms' => [
                [
                    'room_type_id' => $this->roomType->id,
                    'check_in' => $window['check_in'],
                    'check_out' => $window['check_out'],
                ],
            ],
        ];
    }

    /**
     * ติดตั้ง trigger ผ่าน DB::listen — ณ จุด query ครั้งแรกที่แตะ booking_sequences
     * (Booking::generateUniqueConfirmation ถือ row lock ณ จุดนี้แล้ว) ให้ฝัง booking_room
     * draft แข่ง (ชนิดห้อง/ช่วงวันเดียวกัน — holdingSlot นับ) เข้า transaction เดียวกัน
     * คืน closure สำหรับเช็คว่า trigger ทำงานแล้วหรือยัง
     */
    private function injectRivalRoomAtSequenceLock(string $rivalBookingId, array $window): \Closure
    {
        $fired = false;

        DB::listen(function ($query) use (&$fired, $rivalBookingId, $window) {
            if ($fired || ! str_contains($query->sql, 'booking_sequences')) {
                return;
            }
            $fired = true;

            // จำลอง rival ที่ commit draft เข้ามาระหว่าง "นับ availability ครั้งแรก → ถือ sequence lock"
            BookingRoom::create([
                'booking_id' => $rivalBookingId,
                'room_type_id' => $this->roomType->id,
                'check_in' => $window['check_in'],
                'check_out' => $window['check_out'],
                'status' => 'draft',
            ]);
        });

        // ⚠️ ต้องเป็น closure แบบ use (&$fired) — arrow fn จับค่าแบบ by-value ตอนสร้าง (ได้ false ตลอด)
        return function () use (&$fired): bool {
            return $fired;
        };
    }

    /** เคสควบคุม: ห้องเหลือพอ → ยังสร้างได้ปกติ (นับสองจุดต้องไม่ทำ happy path พัง) */
    public function test_capacity_available_creates_booking_normally(): void
    {
        $window = $this->window(2, 4);

        $response = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', $this->bookingPayload($window));

        $response->assertStatus(201);
        $response->assertJsonPath('status', 'success');
        $this->assertSame(1, Booking::count());
        $this->assertSame(1, BookingRoom::count());
    }

    /** เคสควบคุม: ห้องเต็มตั้งแต่การนับแรก → 422 ทันทีโดยไม่เข้าคิวถือ sequence lock (fast-fail เดิม) */
    public function test_full_capacity_fails_fast_before_reaching_sequence_lock(): void
    {
        $window = $this->window(2, 4);

        // ห้องเดียวถูกจองไปก่อนแล้ว (draft ถือ slot อยู่)
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', $this->bookingPayload($window))
            ->assertStatus(201);

        $sequenceQueryCount = 0;
        DB::listen(function ($query) use (&$sequenceQueryCount) {
            if (str_contains($query->sql, 'booking_sequences')) {
                $sequenceQueryCount++;
            }
        });

        $response = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', $this->bookingPayload($window));

        $response->assertStatus(422);
        $this->assertSame('ขออภัย ห้องพักประเภทที่เลือกเต็มแล้วในช่วงเวลาดังกล่าว', $response->json('message'));
        // fast-fail — ตอบก่อนเข้าคิวถือ sequence lock (ไม่มี query ใดแตะ booking_sequences)
        $this->assertSame(0, $sequenceQueryCount);
        // transactional boundary — booking ไม่เหลือค้างจากคำขอที่ล้ม
        $this->assertSame(1, Booking::count());
    }

    /** 🛑 เคสหลัก (regression ของ race): rival commit draft ระหว่าง "นับแรก → ถือ lock" → ต้อง 422 */
    public function test_recheck_after_sequence_lock_catches_rival_draft_committed_mid_flight(): void
    {
        $window = $this->window(2, 4);
        $outsideWindow = $this->window(10, 12);

        // บิล rival (เฮดมีอยู่แล้ว — แต่ห้องใน window ของเรายังว่างตอนนับครั้งแรก)
        $rival = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', $this->bookingPayload($outsideWindow));
        $rival->assertStatus(201);
        $rivalBookingId = $rival->json('booking_id');

        $triggered = $this->injectRivalRoomAtSequenceLock($rivalBookingId, $window);

        $response = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', $this->bookingPayload($window));

        $this->assertTrue($triggered(), 'ไม่พบ query booking_sequences — กลไกจำลอง race ไม่ทำงาน');
        // โค้ดใหม่: การนับหลังถือ lock เห็น draft แข่ง → 422 (โค้ดเก่าได้ 201 — จุดที่ test นี้ fail)
        $response->assertStatus(422);
        $this->assertSame('ขออภัย ห้องพักประเภทที่เลือกเต็มแล้วในช่วงเวลาดังกล่าว', $response->json('message'));

        // ไม่มี booking ค้างจากคำขอที่ล้ม — เหลือแค่บิล rival เดิม
        $this->assertSame(1, Booking::count());
        // บิล rival ยังมีห้องเดิม (window นอกช่วง) เท่านั้น — draft แข่งที่ฝังถูก rollback ตาม
        $this->assertSame(1, BookingRoom::where('booking_id', $rivalBookingId)->count());
        // capacity invariant — ห้องที่ถือ slot ในช่วงเวลานี้ต้องไม่เกิน sellable (1)
        $held = BookingRoom::where('room_type_id', $this->roomType->id)
            ->holdingSlot()
            ->where('check_in', '<', $window['check_out'])
            ->where('check_out', '>', $window['check_in'])
            ->count();
        $this->assertLessThanOrEqual(1, $held);
    }

    /** เคสควบคุม: rival commit แข่งแต่ห้องยังพอ → การนับจุดที่สองต้องผ่าน ไม่ over-block */
    public function test_recheck_passes_when_rival_draft_still_fits_capacity(): void
    {
        // capacity 2 ห้องใน type เดียว
        Room::create([
            'id' => Str::uuid(),
            'room_type_id' => $this->roomType->id,
            'room_number' => '9'.(++self::$roomSeq),
            'status' => 'available',
            'bed_type' => 'twin',
        ]);

        $window = $this->window(2, 4);
        $outsideWindow = $this->window(10, 12);

        $rival = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', $this->bookingPayload($outsideWindow));
        $rival->assertStatus(201);
        $rivalBookingId = $rival->json('booking_id');

        $triggered = $this->injectRivalRoomAtSequenceLock($rivalBookingId, $window);

        $response = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/v1/bookings', $this->bookingPayload($window));

        $this->assertTrue($triggered(), 'ไม่พบ query booking_sequences — กลไกจำลอง race ไม่ทำงาน');
        // rival กินไป 1 + ขอเอง 1 ≤ capacity 2 → ยัง 201
        $response->assertStatus(201);
        $this->assertSame(2, Booking::count());
    }
}
