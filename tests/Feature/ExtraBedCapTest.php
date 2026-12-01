<?php

namespace Tests\Feature;

use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\GlobalRate;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * 🛏️ (01/12/26 — owner) เพดานเตียงเสริม = room_types.max_extra_beds เท่านั้น
 *
 *    - max_extra_beds NOT NULL DEFAULT 0 · 0 = ไม่รองรับเตียงเสริม (ไม่มี "null = ไม่จำกัด")
 *    - column extra_bed_enabled ถูก drop — JSON ยังมี extra_bed_enabled เป็น computed (max > 0)
 *    - legacy int (extra_bed / extra_beds) ผ่าน cap เดียวกับ canonical map (เดิมข้ามการตรวจ)
 *    - แก้ห้องที่เปลี่ยน room_type_id: map เตียงเสริมเดิมที่ถูกคงไว้ต้องไม่เกินเพดาน type ใหม่
 *      (draft PUT + batch — เดิมตรวจเฉพาะโหมด 2 หลังจ่ายเงิน)
 */
class ExtraBedCapTest extends TestCase
{
    use RefreshDatabase;

    private static int $roomSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        GlobalRate::create([
            'rate_type' => 'addon', 'room_type_id' => null, 'code' => 'extra_bed',
            'name_en' => 'Extra Bed', 'default_price' => 100, 'is_active' => true,
        ]);
    }

    private function roomType(string $name, int $maxExtraBeds): RoomType
    {
        $rt = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => $name,
            'name_th' => $name,
            'max_guests' => 2,
            'max_extra_beds' => $maxExtraBeds,
        ]);
        GlobalRate::create([
            'rate_type' => 'daily', 'room_type_id' => $rt->id, 'code' => null,
            'name_en' => "{$name} Daily", 'default_price' => 1000, 'is_active' => true,
        ]);
        Room::create([
            'id' => Str::uuid(),
            'room_type_id' => $rt->id,
            'room_number' => '88'.(++self::$roomSeq),
            'status' => 'available',
        ]);

        return $rt;
    }

    private function stay(): array
    {
        return [
            'check_in' => now()->addDays(3)->toDateString(),
            'check_out' => now()->addDays(5)->toDateString(), // 2 คืน: +3 +4
        ];
    }

    private function createBooking(User $user, RoomType $type, array $roomExtra): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/bookings', [
            'source' => 'online',
            'booking_rooms' => [array_merge(['room_type_id' => $type->id], $this->stay(), $roomExtra)],
        ]);
    }

    /** draft booking + BR + addon ที่ถือเตียงเสริม $beds ทุกคืน (fixture ตรง ไม่ผ่าน API) */
    private function draftWithBeds(User $user, RoomType $type, int $beds): array
    {
        $booking = Booking::create([
            'user_id' => $user->id,
            'source' => 'online',
            'status' => 'draft',
            'total_amount' => 0,
            'payment_deadline' => now()->addHours(24),
        ]);
        $br = BookingRoom::create(array_merge([
            'booking_id' => $booking->id,
            'room_type_id' => $type->id,
            'status' => 'draft',
            'guests' => [['name' => 'A']],
        ], $this->stay()));
        Addon::create([
            'booking_room_id' => $br->id,
            'extra_beds_by_night' => [
                now()->addDays(3)->toDateString() => $beds,
                now()->addDays(4)->toDateString() => $beds,
            ],
        ]);

        return [$booking, $br];
    }

    public function test_extra_bed_enabled_column_is_dropped_and_max_extra_beds_defaults_to_zero(): void
    {
        $this->assertFalse(Schema::hasColumn('room_types', 'extra_bed_enabled'));

        // ไม่ส่ง max_extra_beds → 0 ทันทีบน model ที่เพิ่ง create (ไม่ต้อง refresh) · ส่ง extra_bed_enabled มา = ถูกทิ้ง
        $rt = RoomType::create([
            'id' => Str::uuid(),
            'name_en' => 'Legacy',
            'name_th' => 'Legacy',
            'max_guests' => 2,
            'extra_bed_enabled' => true,
        ]);

        $this->assertSame(0, $rt->max_extra_beds);
        $this->assertFalse($rt->extra_bed_enabled);
        $this->assertSame(0, $rt->fresh()->max_extra_beds);
    }

    public function test_room_type_json_extra_bed_enabled_is_computed_from_max(): void
    {
        $none = $this->roomType('None', 0);
        $some = $this->roomType('Some', 2);

        $this->getJson("/api/v1/room-types/{$none->id}")
            ->assertStatus(200)
            ->assertJsonPath('room_type.extra_bed_enabled', false)
            ->assertJsonPath('room_type.max_extra_beds', 0);

        $this->getJson("/api/v1/room-types/{$some->id}")
            ->assertStatus(200)
            ->assertJsonPath('room_type.extra_bed_enabled', true)
            ->assertJsonPath('room_type.max_extra_beds', 2);
    }

    public function test_legacy_int_extra_bed_on_type_without_extra_beds_rejected(): void
    {
        $type = $this->roomType('NoBed', 0);

        foreach ([['addons' => ['extra_bed' => 1]], ['extra_beds' => 1]] as $payload) {
            $res = $this->createBooking(User::factory()->create(), $type, $payload);
            $res->assertStatus(422);
            $this->assertSame('ห้องประเภทนี้ไม่รองรับเตียงเสริม', $res->json('message'));
        }
    }

    public function test_canonical_map_on_type_without_extra_beds_rejected(): void
    {
        $type = $this->roomType('NoBed', 0);

        $res = $this->createBooking(User::factory()->create(), $type, [
            'addons' => ['extra_beds_by_night' => [now()->addDays(3)->toDateString() => 1]],
        ]);

        $res->assertStatus(422);
        $this->assertSame('ห้องประเภทนี้ไม่รองรับเตียงเสริม', $res->json('message'));
    }

    public function test_legacy_int_over_cap_rejected_and_within_cap_accepted(): void
    {
        $type = $this->roomType('OneBed', 1);

        $over = $this->createBooking(User::factory()->create(), $type, ['addons' => ['extra_bed' => 2]]);
        $over->assertStatus(422);
        $this->assertStringContainsString('เกินขีดสุด', $over->json('message'));

        $ok = $this->createBooking(User::factory()->create(), $type, ['addons' => ['extra_bed' => 1]]);
        $ok->assertStatus(201);
        $this->assertSame(1, Addon::where('booking_room_id', $ok->json('booking_rooms.0.id'))->firstOrFail()->extra_beds_max);
    }

    public function test_draft_put_type_change_with_kept_beds_over_new_cap_rejected(): void
    {
        $suite = $this->roomType('Suite', 2);
        $superior = $this->roomType('Superior', 0);
        $user = User::factory()->create();
        [$booking, $br] = $this->draftWithBeds($user, $suite, 2);

        // เปลี่ยน type โดยไม่แตะเตียงเสริม → map เดิม (2 เตียง) ถูกคง → เกินเพดาน Superior (0)
        $res = $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", ['room_type_id' => $superior->id]);

        $res->assertStatus(422);
        $this->assertSame('ห้องประเภทนี้ไม่รองรับเตียงเสริม', $res->json('message'));
        $this->assertSame((string) $suite->id, (string) $br->fresh()->room_type_id); // rollback ทั้งก้อน

        // ล้างเตียงเสริมในคำขอเดียวกัน → ผ่าน
        $this->actingAs($user, 'sanctum')
            ->putJson("/api/v1/bookings/{$booking->id}/rooms/{$br->id}", [
                'room_type_id' => $superior->id,
                'addons' => ['extra_beds_by_night' => []],
            ])->assertStatus(200);
        $this->assertSame((string) $superior->id, (string) $br->fresh()->room_type_id);
    }

    public function test_batch_type_change_with_kept_beds_over_new_cap_rejected(): void
    {
        $suite = $this->roomType('Suite', 2);
        $deluxe = $this->roomType('Deluxe', 1);
        $user = User::factory()->create();
        [$booking, $br] = $this->draftWithBeds($user, $suite, 2);

        $res = $this->actingAs($user, 'sanctum')->putJson("/api/v1/bookings/{$booking->id}/rooms", [
            'booking_rooms' => [['booking_room_id' => $br->id, 'room_type_id' => $deluxe->id]],
        ]);

        $res->assertStatus(422);
        $this->assertStringContainsString('เกินขีดสุด', $res->json('message'));
        $this->assertSame((string) $suite->id, (string) $br->fresh()->room_type_id);
    }
}
