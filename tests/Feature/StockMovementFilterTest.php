<?php

namespace Tests\Feature;

use App\Models\StockCategory;
use App\Models\StockInventory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 📊 StockMovementFilterTest — filter movement log สำหรับ dashboard (02/12/26)
 *    GET /stock/movements (ทุกรายการ) + GET /stock/{id}/movements (รายการเดียว)
 */
class StockMovementFilterTest extends TestCase
{
    use RefreshDatabase;

    private StockInventory $soap;

    private StockInventory $towel;

    private User $staffA;

    private User $staffB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staffA = User::factory()->create(['role' => 'staff']);
        $this->staffB = User::factory()->create(['role' => 'staff']);

        $this->soap = StockInventory::create([
            'item_code' => 'SKU-SOAP',
            'item_name' => 'สบู่เหลว',
            'stock_category_id' => StockCategory::firstOrCreate(['name' => 'Guest Amenities'])->id,
            'quantity' => 0,
            'unit' => 'ขวด',
        ]);
        $this->towel = StockInventory::create([
            'item_code' => 'SKU-TOWEL',
            'item_name' => 'ผ้าเช็ดตัว',
            'stock_category_id' => StockCategory::firstOrCreate(['name' => 'Linen and Bedding'])->id,
            'quantity' => 0,
            'unit' => 'ผืน',
        ]);

        // สบู่: +100 (1 พ.ย., A) · -10 (5 พ.ย., B) · -5 (20 พ.ย., A)
        $this->movement($this->soap, 100, 'restock', $this->staffA, '2026-11-01 09:00:00');
        $this->movement($this->soap, -10, 'used', $this->staffB, '2026-11-05 10:00:00', 'ห้อง 204');
        $this->movement($this->soap, -5, 'damage', $this->staffA, '2026-11-20 11:00:00');
        // ผ้า: +50 (3 พ.ย., B) · -20 (10 พ.ย., B)
        $this->movement($this->towel, 50, 'restock', $this->staffB, '2026-11-03 09:00:00');
        $this->movement($this->towel, -20, 'used', $this->staffB, '2026-11-10 15:00:00');
    }

    private function movement(StockInventory $item, int $delta, string $reason, User $user, string $at, ?string $notes = null): void
    {
        $m = $item->recordMovement(delta: $delta, reason: $reason, userId: $user->id, notes: $notes);
        $m->forceFill(['created_at' => Carbon::parse($at), 'updated_at' => Carbon::parse($at)])->save();
    }

    public function test_all_movements_returns_everything_with_summary_and_pagination(): void
    {
        $this->actingAsAdmin();

        $res = $this->getJson('/api/v1/stock/movements')->assertOk();

        $this->assertCount(5, $res->json('data'));
        $this->assertSame(['count' => 5, 'received' => 150, 'issued' => 35, 'net' => 115], $res->json('summary'));
        $this->assertSame(5, $res->json('pagination.total'));
        $this->assertSame(20, $res->json('pagination.per_page'));
        // ใหม่ → เก่า + แนบชื่อสินค้า
        $this->assertSame(-5, $res->json('data.0.delta'));
        $this->assertSame('สบู่เหลว', $res->json('data.0.stock_inventory.item_name'));
    }

    public function test_filter_by_date_range_is_inclusive_whole_days(): void
    {
        $this->actingAsAdmin();

        $res = $this->getJson('/api/v1/stock/movements?date_from=2026-11-03&date_to=2026-11-10')->assertOk();

        $this->assertSame(3, $res->json('summary.count'));
        $this->assertSame(50, $res->json('summary.received'));
        $this->assertSame(30, $res->json('summary.issued'));
    }

    public function test_filter_by_type_reason_user_item_and_category(): void
    {
        $this->actingAsAdmin();

        $this->assertSame(2, $this->getJson('/api/v1/stock/movements?type=in')->json('summary.count'));
        $this->assertSame(3, $this->getJson('/api/v1/stock/movements?type=out')->json('summary.count'));
        $this->assertSame(2, $this->getJson('/api/v1/stock/movements?reason=used')->json('summary.count'));
        $this->assertSame(2, $this->getJson('/api/v1/stock/movements?user_id='.$this->staffA->id)->json('summary.count'));
        $this->assertSame(3, $this->getJson('/api/v1/stock/movements?stock_inventory_id='.$this->soap->id)->json('summary.count'));
        $this->assertSame(2, $this->getJson('/api/v1/stock/movements?category=Linen and Bedding')->json('summary.count'));
        $this->assertSame(5, $this->getJson('/api/v1/stock/movements?category=all')->json('summary.count'));
    }

    public function test_search_matches_item_name_code_reason_and_notes(): void
    {
        $this->actingAsAdmin();

        $this->assertSame(2, $this->getJson('/api/v1/stock/movements?search=ผ้าเช็ด')->json('summary.count'));
        $this->assertSame(3, $this->getJson('/api/v1/stock/movements?search=SKU-SOAP')->json('summary.count'));
        $this->assertSame(1, $this->getJson('/api/v1/stock/movements?search=damage')->json('summary.count'));
        $this->assertSame(1, $this->getJson('/api/v1/stock/movements?search=204')->json('summary.count'));
    }

    public function test_pagination_and_sort_ascending(): void
    {
        $this->actingAsAdmin();

        $res = $this->getJson('/api/v1/stock/movements?per_page=2&page=2&sort=asc')->assertOk();

        $this->assertCount(2, $res->json('data'));
        $this->assertSame(3, $res->json('pagination.last_page'));
        // asc: 1 พ.ย. · 3 พ.ย. | 5 พ.ย. · 10 พ.ย. | 20 พ.ย.
        $this->assertSame(-10, $res->json('data.0.delta'));
        $this->assertSame(-20, $res->json('data.1.delta'));
        // summary ครอบทั้งชุด ไม่ใช่แค่หน้านี้
        $this->assertSame(5, $res->json('summary.count'));
    }

    public function test_soft_deleted_item_movements_are_still_listed(): void
    {
        $this->actingAsAdmin();

        $this->towel->delete();

        $res = $this->getJson('/api/v1/stock/movements?category=Linen and Bedding')->assertOk();
        $this->assertSame(2, $res->json('summary.count'));
        $this->assertSame('ผ้าเช็ดตัว', $res->json('data.0.stock_inventory.item_name'));
    }

    public function test_per_item_movements_accept_filters_and_return_summary(): void
    {
        $this->actingAsAdmin();

        $res = $this->getJson("/api/v1/stock/{$this->soap->id}/movements?type=out&date_from=2026-11-01&date_to=2026-11-30")
            ->assertOk();

        $this->assertCount(2, $res->json('data'));
        $this->assertSame(['count' => 2, 'received' => 0, 'issued' => 15, 'net' => -15], $res->json('summary'));

        // ไม่ส่ง filter = ทุก movement ของสินค้านี้ (shape เดิม — ไม่ paginate)
        $all = $this->getJson("/api/v1/stock/{$this->soap->id}/movements")->assertOk();
        $this->assertCount(3, $all->json('data'));
        $this->assertNull($all->json('pagination'));
    }

    public function test_invalid_filters_return_422(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/stock/movements?type=sideways')->assertStatus(422)->assertJsonValidationErrors('type');
        $this->getJson('/api/v1/stock/movements?date_from=2026-11-10&date_to=2026-11-01')
            ->assertStatus(422)->assertJsonValidationErrors('date_to');
        $this->getJson('/api/v1/stock/movements?per_page=500')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->getJson('/api/v1/stock/movements?user_id=not-a-uuid')->assertStatus(422)->assertJsonValidationErrors('user_id');
    }

    public function test_role_matrix_for_all_movements(): void
    {
        $this->getJson('/api/v1/stock/movements')->assertStatus(401);

        $this->actingAsHousekeeping();
        $this->getJson('/api/v1/stock/movements')->assertOk();

        foreach (['user', 'housekeeping_head'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]), 'sanctum');
            $this->getJson('/api/v1/stock/movements')->assertStatus(403);
        }
    }
}
