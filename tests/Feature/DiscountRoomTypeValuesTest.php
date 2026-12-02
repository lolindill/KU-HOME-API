<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\GlobalRate;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\Discount\DiscountService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 🎟️ (02/12/26) ค่าส่วนลดแยกตามประเภทห้องในโค้ดเดียว — `room_type_values` (แบบ B) ทุก type
 *
 *    - แบบ A (เดิม) `value` ค่าเดียว · แบบ B `room_type_values` — เลือกได้แบบเดียว
 *    - แบบ B: room_type_ids derive จาก map · ประเภทห้องนอก map ใช้โค้ดไม่ได้ (ไม่กินโควตา)
 *    - ค่ารายแถวใช้ช่วงตาม type (percent 1–100 · fixed ≥ 1 · set_room_price ≥ 0)
 */
class DiscountRoomTypeValuesTest extends TestCase
{
    use RefreshDatabase;

    private static int $roomSeq = 0;

    private function createRoomType(string $name, int $dailyRate): RoomType
    {
        $rt = RoomType::create([
            'id' => (string) Str::uuid(),
            'name_en' => $name,
            'name_th' => $name,
            'max_guests' => 2,
        ]);

        GlobalRate::create([
            'rate_type' => 'daily',
            'room_type_id' => $rt->id,
            'code' => null,
            'name_en' => "{$name} Daily",
            'default_price' => $dailyRate,
            'is_active' => true,
        ]);

        Room::create([
            'id' => (string) Str::uuid(),
            'room_type_id' => $rt->id,
            'room_number' => '20'.(++self::$roomSeq),
            'status' => 'available',
        ]);

        return $rt;
    }

    private function makeUser(string $role = 'user'): User
    {
        return User::create([
            'id' => (string) Str::uuid(),
            'name' => 'Test User',
            'email' => 'user_'.Str::random(6).'@kuhome.com',
            'password' => bcrypt('password123'),
            'role' => $role,
            'phone' => '0812345678',
        ]);
    }

    /**
     * บิล draft 1 ห้องต่อ 1 ประเภทห้อง ห้องละ $nights คืน
     *
     * @param  RoomType[]  $roomTypes
     */
    private function createDraftBooking(User $user, array $roomTypes, int $nights = 2): Booking
    {
        $checkIn = Carbon::today()->addDays(5)->toDateString();
        $checkOut = Carbon::today()->addDays(5 + $nights)->toDateString();

        $booking = Booking::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'confirmation' => '202612-'.str_pad((string) rand(1, 99999), 5, '0', STR_PAD_LEFT),
            'source' => 'online',
            'status' => 'draft',
            'total_amount' => 0,
            'payment_deadline' => Carbon::now()->addHours(24),
        ]);

        foreach ($roomTypes as $rt) {
            $br = BookingRoom::create([
                'id' => (string) Str::uuid(),
                'booking_id' => $booking->id,
                'room_type_id' => $rt->id,
                'check_in' => $checkIn,
                'check_out' => $checkOut,
                'status' => 'draft',
                'room_amount' => 0,
                'discount_amount' => 0,
            ]);

            Addon::create([
                'booking_room_id' => $br->id,
                'early_checkIn_price' => 0,
                'late_checkOut_price' => 0,
            ]);
        }

        app(DiscountService::class)->reprice($booking);

        return $booking->fresh();
    }

    private function discountFor(Booking $booking, RoomType $rt): int
    {
        return (int) $booking->fresh()->bookingRooms->firstWhere('room_type_id', $rt->id)->discount_amount;
    }

    // =========================================================================
    // 🧮 Pricing — ทุก type
    // =========================================================================

    public static function typeProvider(): array
    {
        // [type, deluxe value, suite value, ส่วนลด deluxe, ส่วนลด suite]
        // Deluxe 1,200 × 2 คืน = 2,400 · Suite 2,000 × 2 คืน = 4,000 · Standard นอก map
        return [
            'percent' => ['percent', 10, 20, 240, 800],
            'fixed' => ['fixed', 300, 500, 300, 500],
            'set_room_price' => ['set_room_price', 800, 1500, 800, 1000],
        ];
    }

    #[DataProvider('typeProvider')]
    public function test_each_room_type_gets_its_own_value(string $type, int $deluxeValue, int $suiteValue, int $deluxeExpected, int $suiteExpected): void
    {
        $user = $this->makeUser();
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $suite = $this->createRoomType('Suite', 2000);
        $standard = $this->createRoomType('Standard', 900);
        $booking = $this->createDraftBooking($user, [$deluxe, $suite, $standard]);

        Discount::create([
            'code' => 'CORP2027',
            'type' => $type,
            'value' => null,
            'room_type_ids' => [$deluxe->id, $suite->id],
            'room_type_values' => [
                ['room_type_id' => $deluxe->id, 'value' => $deluxeValue],
                ['room_type_id' => $suite->id, 'value' => $suiteValue],
            ],
            'is_active' => true,
        ]);

        $this->actingAs($user, 'sanctum')->putJson("/api/v1/bookings/{$booking->id}/discount-code", [
            'code' => 'CORP2027',
        ])->assertStatus(200);

        $this->assertSame($deluxeExpected, $this->discountFor($booking, $deluxe));
        $this->assertSame($suiteExpected, $this->discountFor($booking, $suite));
        $this->assertSame(0, $this->discountFor($booking, $standard));
        $this->assertSame(
            2400 + 4000 + 1800 - $deluxeExpected - $suiteExpected,
            (int) $booking->fresh()->total_amount
        );

        // 🧮 โควตานับเฉพาะห้องประเภทที่อยู่ใน map
        $this->assertSame(2, DiscountRedemption::count());
    }

    public function test_booking_without_any_mapped_room_type_is_rejected(): void
    {
        $user = $this->makeUser();
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $standard = $this->createRoomType('Standard', 900);
        $booking = $this->createDraftBooking($user, [$standard]);

        Discount::create([
            'code' => 'DELUXEONLY',
            'type' => 'fixed',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
            'is_active' => true,
        ]);

        $this->actingAs($user, 'sanctum')->putJson("/api/v1/bookings/{$booking->id}/discount-code", [
            'code' => 'DELUXEONLY',
        ])->assertStatus(422)
            ->assertJson(['message' => 'ไม่มีห้องในการจองนี้ที่ใช้โค้ด DELUXEONLY ได้']);
    }

    public function test_changing_room_type_values_reprices_draft_on_next_reprice(): void
    {
        $user = $this->makeUser();
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $booking = $this->createDraftBooking($user, [$deluxe]);
        $admin = $this->makeUser('admin');

        $discount = Discount::create([
            'code' => 'LIVE',
            'type' => 'fixed',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
            'is_active' => true,
        ]);

        $this->actingAs($user, 'sanctum')->putJson("/api/v1/bookings/{$booking->id}/discount-code", [
            'code' => 'LIVE',
        ])->assertStatus(200);
        $this->assertSame(300, $this->discountFor($booking, $deluxe));

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 450]],
        ])->assertStatus(200);

        app(DiscountService::class)->reprice($booking->fresh());
        $this->assertSame(450, $this->discountFor($booking, $deluxe));
    }

    // =========================================================================
    // 👥 Admin create
    // =========================================================================

    public function test_admin_creates_per_room_type_code_and_ids_are_derived(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $suite = $this->createRoomType('Suite', 2000);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'corp2027',
            'type' => 'percent',
            'room_type_values' => [
                ['room_type_id' => $deluxe->id, 'value' => 10],
                ['room_type_id' => $suite->id, 'value' => 20],
            ],
        ])->assertStatus(201)
            ->assertJsonPath('discount.code', 'CORP2027')
            ->assertJsonPath('discount.value', null)
            ->assertJsonPath('discount.room_type_ids', [$deluxe->id, $suite->id])
            ->assertJsonPath('discount.room_type_values', [
                ['room_type_id' => $deluxe->id, 'value' => 10],
                ['room_type_id' => $suite->id, 'value' => 20],
            ]);
    }

    public function test_create_rejects_value_and_room_type_values_together(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'BOTH',
            'type' => 'fixed',
            'value' => 100,
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
        ])->assertStatus(422)
            ->assertJsonPath('errors.room_type_values.0', 'ไม่สามารถส่ง value พร้อมกับ room_type_values ได้');
    }

    public function test_create_rejects_room_type_ids_with_room_type_values(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'IDSBOTH',
            'type' => 'fixed',
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
        ])->assertStatus(422)
            ->assertJsonPath('errors.room_type_ids.0', 'ไม่สามารถส่ง room_type_ids พร้อมกับ room_type_values ได้');
    }

    public function test_create_requires_value_or_room_type_values(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'NOTHING',
            'type' => 'fixed',
        ])->assertStatus(422)
            ->assertJsonPath('errors.value.0', 'ต้องระบุ value หรือ room_type_values อย่างใดอย่างหนึ่ง');
    }

    public function test_create_rejects_empty_room_type_values(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'EMPTY',
            'type' => 'fixed',
            'room_type_values' => [],
        ])->assertStatus(422)
            ->assertJsonPath('errors.room_type_values.0', 'ต้องระบุอย่างน้อย 1 ประเภทห้อง');
    }

    public static function rowRangeProvider(): array
    {
        return [
            'percent over 100' => ['percent', 101, 'สำหรับประเภท percent ค่าส่วนลดต้องอยู่ระหว่าง 1 ถึง 100'],
            'percent zero' => ['percent', 0, 'สำหรับประเภท percent ค่าส่วนลดต้องอยู่ระหว่าง 1 ถึง 100'],
            'fixed zero' => ['fixed', 0, 'สำหรับประเภท fixed ค่าส่วนลดต้องอย่างน้อย 1 บาท'],
        ];
    }

    #[DataProvider('rowRangeProvider')]
    public function test_create_validates_each_row_against_type(string $type, int $badValue, string $message): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $suite = $this->createRoomType('Suite', 2000);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'RANGE',
            'type' => $type,
            'room_type_values' => [
                ['room_type_id' => $deluxe->id, 'value' => 10],
                ['room_type_id' => $suite->id, 'value' => $badValue],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('errors', ['room_type_values.1.value' => [$message]]);
    }

    public function test_create_allows_set_room_price_zero_row(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'FREEDELUXE',
            'type' => 'set_room_price',
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 0]],
        ])->assertStatus(201);
    }

    public function test_create_rejects_duplicate_or_unknown_room_type(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'DUP',
            'type' => 'fixed',
            'room_type_values' => [
                ['room_type_id' => $deluxe->id, 'value' => 100],
                ['room_type_id' => $deluxe->id, 'value' => 200],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('room_type_values.1.room_type_id');

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/discounts', [
            'code' => 'UNKNOWN',
            'type' => 'fixed',
            'room_type_values' => [['room_type_id' => (string) Str::uuid(), 'value' => 100]],
        ])->assertStatus(422)->assertJsonValidationErrors('room_type_values.0.room_type_id');
    }

    // =========================================================================
    // ✏️ Admin update — สลับแบบ A ↔ B
    // =========================================================================

    public function test_update_switches_single_value_code_to_per_room_type(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $discount = Discount::create(['code' => 'ATOB', 'type' => 'fixed', 'value' => 100, 'is_active' => true]);

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
        ])->assertStatus(200);

        $fresh = $discount->fresh();
        $this->assertNull($fresh->value);
        $this->assertSame([$deluxe->id], $fresh->room_type_ids);
        $this->assertSame([['room_type_id' => $deluxe->id, 'value' => 300]], $fresh->room_type_values);
    }

    public function test_update_switches_per_room_type_code_back_to_single_value_keeping_ids(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $discount = Discount::create([
            'code' => 'BTOA',
            'type' => 'fixed',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'value' => 150,
        ])->assertStatus(200);

        $fresh = $discount->fresh();
        $this->assertSame(150, $fresh->value);
        $this->assertNull($fresh->room_type_values);
        $this->assertSame([$deluxe->id], $fresh->room_type_ids);
    }

    public function test_update_type_change_requires_new_values(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $discount = Discount::create([
            'code' => 'RETYPE',
            'type' => 'fixed',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'type' => 'percent',
        ])->assertStatus(422)
            ->assertJsonPath('errors.value.0', 'เปลี่ยนประเภทส่วนลดต้องส่ง value หรือ room_type_values มาพร้อมกันเสมอ');

        // rows ตรวจตาม type ใหม่ — 300 เกินช่วง percent
        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'type' => 'percent',
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
        ])->assertStatus(422)->assertJsonValidationErrors('room_type_values.0.value');

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'type' => 'percent',
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 15]],
        ])->assertStatus(200);

        $this->assertSame('percent', $discount->fresh()->type);
    }

    public function test_update_rejects_bare_room_type_ids_on_per_room_type_code(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $suite = $this->createRoomType('Suite', 2000);
        $discount = Discount::create([
            'code' => 'BAREIDS',
            'type' => 'fixed',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'room_type_ids' => [$deluxe->id, $suite->id],
        ])->assertStatus(422)->assertJsonValidationErrors('room_type_ids');

        $this->assertSame([$deluxe->id], $discount->fresh()->room_type_ids);
    }

    public function test_update_cannot_clear_both_value_and_room_type_values(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $discount = Discount::create([
            'code' => 'CLEAR',
            'type' => 'fixed',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'room_type_values' => null,
        ])->assertStatus(422)
            ->assertJsonPath('errors.value.0', 'ต้องระบุ value หรือ room_type_values อย่างใดอย่างหนึ่ง');
    }

    public function test_update_other_fields_keeps_per_room_type_mode(): void
    {
        $admin = $this->makeUser('admin');
        $deluxe = $this->createRoomType('Deluxe', 1200);
        $discount = Discount::create([
            'code' => 'KEEP',
            'type' => 'fixed',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 300]],
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')->putJson("/api/v1/discounts/{$discount->id}", [
            'max_uses' => 20,
        ])->assertStatus(200);

        $fresh = $discount->fresh();
        $this->assertSame(20, $fresh->max_uses);
        $this->assertSame([['room_type_id' => $deluxe->id, 'value' => 300]], $fresh->room_type_values);
    }

    // =========================================================================
    // 👀 Read
    // =========================================================================

    public function test_non_admin_show_includes_room_type_targeting_and_values(): void
    {
        $user = $this->makeUser();
        $deluxe = $this->createRoomType('Deluxe', 1200);
        Discount::create([
            'code' => 'SHOWME',
            'type' => 'set_room_price',
            'value' => null,
            'room_type_ids' => [$deluxe->id],
            'room_type_values' => [['room_type_id' => $deluxe->id, 'value' => 800]],
            'is_active' => true,
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/discounts/SHOWME')
            ->assertStatus(200)
            ->assertJsonPath('discount.value', null)
            ->assertJsonPath('discount.room_type_ids', [$deluxe->id])
            ->assertJsonPath('discount.room_type_values', [['room_type_id' => $deluxe->id, 'value' => 800]]);
    }
}
