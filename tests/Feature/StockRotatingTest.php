<?php

namespace Tests\Feature;

use App\Models\StockInventory;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 🧺 สต๊อกหมุนเวียน (ผ้า/ลินิน) — REQ-051/052 (03/12/26)
 *    transfer 5 action · สิทธิ์ housekeeping · rotating ห้าม adjust/PUT quantity · status จาก qty_clean
 *    · summary (ยอดไหลคิดจาก log ล้วน) · command แปลงของเดิม
 */
class StockRotatingTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsStaff(): static
    {
        return $this->actingAs(User::factory()->create(['role' => 'staff']), 'sanctum');
    }

    private function makeRotating(int $clean = 100, int $inRoom = 0, int $laundry = 0, int $par = 20): StockInventory
    {
        return StockInventory::create([
            'item_name' => 'ผ้าเช็ดตัว',
            'kind' => StockInventory::KIND_ROTATING,
            'quantity' => $clean + $inRoom + $laundry,
            'qty_clean' => $clean,
            'qty_in_room' => $inRoom,
            'qty_laundry' => $laundry,
            'unit' => 'ผืน',
            'reorder_point' => $par,
        ]);
    }

    private function transfer(StockInventory $item, array $body)
    {
        return $this->postJson("/api/v1/stock/{$item->id}/transfer", $body);
    }

    private function assertBuckets(StockInventory $item, int $clean, int $inRoom, int $laundry): void
    {
        $item->refresh();
        $this->assertSame($clean, $item->qty_clean);
        $this->assertSame($inRoom, $item->qty_in_room);
        $this->assertSame($laundry, $item->qty_laundry);
        $this->assertSame($clean + $inRoom + $laundry, $item->quantity);
    }

    // ============================================
    // 1. Transfer — 5 actions
    // ============================================

    public function test_issue_to_room_moves_clean_to_in_room_with_zero_delta(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(100);

        $response = $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 30, 'notes' => 'ชั้น 3']);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.kind', 'rotating')
            ->assertJsonPath('data.qty_clean', 70)
            ->assertJsonPath('data.qty_in_room', 30)
            ->assertJsonPath('movement.action', 'issue_to_room')
            ->assertJsonPath('movement.from_bucket', 'clean')
            ->assertJsonPath('movement.to_bucket', 'in_room')
            ->assertJsonPath('movement.qty', 30)
            ->assertJsonPath('movement.delta', 0)
            ->assertJsonPath('movement.quantity_before', 100)
            ->assertJsonPath('movement.quantity_after', 100);

        $this->assertBuckets($item, 70, 30, 0);
    }

    public function test_send_laundry_moves_in_room_to_laundry(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(50, 40);

        $this->transfer($item, ['action' => 'send_laundry', 'qty' => 25])
            ->assertOk()
            ->assertJsonPath('movement.from_bucket', 'in_room')
            ->assertJsonPath('movement.to_bucket', 'laundry')
            ->assertJsonPath('movement.delta', 0);

        $this->assertBuckets($item, 50, 15, 25);
    }

    public function test_receive_laundry_with_damaged_deducts_qty_plus_damaged_in_one_movement(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(10, 0, 50);

        $this->transfer($item, ['action' => 'receive_laundry', 'qty' => 40, 'damaged_qty' => 2, 'notes' => 'ร้านซักรอบเช้า'])
            ->assertOk()
            ->assertJsonPath('movement.from_bucket', 'laundry')
            ->assertJsonPath('movement.to_bucket', 'clean')
            ->assertJsonPath('movement.qty', 40)
            ->assertJsonPath('movement.delta', -2)
            ->assertJsonPath('movement.quantity_before', 60)
            ->assertJsonPath('movement.quantity_after', 58);

        // laundry −42 · clean +40 · ตัดออก 2
        $this->assertBuckets($item, 50, 0, 8);
        $this->assertSame(1, StockMovement::where('stock_inventory_id', $item->id)->count());
    }

    public function test_receive_laundry_without_damaged(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(0, 0, 20);

        $this->transfer($item, ['action' => 'receive_laundry', 'qty' => 20])
            ->assertOk()
            ->assertJsonPath('movement.delta', 0);

        $this->assertBuckets($item, 20, 0, 0);
    }

    public function test_report_damaged_cuts_out_from_given_bucket(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(50, 30, 10);

        $this->transfer($item, ['action' => 'report_damaged', 'qty' => 3, 'from' => 'in_room'])
            ->assertOk()
            ->assertJsonPath('movement.from_bucket', 'in_room')
            ->assertJsonPath('movement.to_bucket', null)
            ->assertJsonPath('movement.delta', -3);

        $this->assertBuckets($item, 50, 27, 10);
    }

    public function test_purchase_adds_to_clean(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(10);

        $this->transfer($item, ['action' => 'purchase', 'qty' => 50])
            ->assertOk()
            ->assertJsonPath('movement.from_bucket', null)
            ->assertJsonPath('movement.to_bucket', 'clean')
            ->assertJsonPath('movement.delta', 50);

        $this->assertBuckets($item, 60, 0, 0);
    }

    // ============================================
    // 2. Transfer — validation / 422
    // ============================================

    public function test_transfer_on_consumable_is_rejected(): void
    {
        $this->actingAsStaff();
        $item = StockInventory::create(['item_name' => 'สบู่', 'quantity' => 10, 'unit' => 'ก้อน']);

        $this->transfer($item, ['action' => 'purchase', 'qty' => 5])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(10, $item->fresh()->quantity);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_transfer_with_insufficient_source_is_rejected_and_nothing_changes(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(5);

        $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 6])->assertStatus(422);
        // receive: qty + damaged เกินยอดซัก
        $item2 = $this->makeRotating(0, 0, 10);
        $this->transfer($item2, ['action' => 'receive_laundry', 'qty' => 10, 'damaged_qty' => 1])->assertStatus(422);

        $this->assertBuckets($item, 5, 0, 0);
        $this->assertBuckets($item2, 0, 0, 10);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_transfer_request_validation(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(50, 10, 10);

        $this->transfer($item, ['action' => 'write_off', 'qty' => 1])->assertStatus(422)->assertJsonValidationErrors('action');
        $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 0])->assertStatus(422)->assertJsonValidationErrors('qty');
        $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 1, 'damaged_qty' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('damaged_qty');
        $this->transfer($item, ['action' => 'report_damaged', 'qty' => 1])->assertStatus(422)->assertJsonValidationErrors('from');
        $this->transfer($item, ['action' => 'report_damaged', 'qty' => 1, 'from' => 'damaged'])
            ->assertStatus(422)->assertJsonValidationErrors('from');

        $this->assertSame(0, StockMovement::count());
    }

    // ============================================
    // 3. Authorization
    // ============================================

    public function test_housekeeping_can_transfer_four_actions_but_not_purchase(): void
    {
        $this->actingAsHousekeeping();
        $item = $this->makeRotating(50, 20, 20);

        $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 1])->assertOk();
        $this->transfer($item, ['action' => 'send_laundry', 'qty' => 1])->assertOk();
        $this->transfer($item, ['action' => 'receive_laundry', 'qty' => 1])->assertOk();
        $this->transfer($item, ['action' => 'report_damaged', 'qty' => 1, 'from' => 'clean'])->assertOk();
        $this->transfer($item, ['action' => 'purchase', 'qty' => 1])->assertStatus(403);

        // CRUD/adjust ยังห้าม
        $this->putJson("/api/v1/stock/{$item->id}", ['item_name' => 'ผ้าเช็ดตัวใหญ่'])->assertStatus(403);
        $this->postJson("/api/v1/stock/{$item->id}/adjust", ['delta' => 1, 'reason' => 'x'])->assertStatus(403);
    }

    public function test_housekeeping_head_and_user_cannot_transfer_or_read_summary(): void
    {
        $item = $this->makeRotating(50);

        $this->actingAsHousekeepingHead();
        $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 1])->assertStatus(403);
        $this->getJson('/api/v1/stock/rotating/summary')->assertStatus(403);

        $this->actingAsUser();
        $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 1])->assertStatus(403);
        $this->getJson('/api/v1/stock/rotating/summary')->assertStatus(403);

        $this->assertBuckets($item, 50, 0, 0);
    }

    // ============================================
    // 4. Create / update / adjust on rotating
    // ============================================

    public function test_create_rotating_puts_initial_quantity_into_clean(): void
    {
        $this->actingAsStaff();

        $response = $this->postJson('/api/v1/stock', [
            'item_name' => 'ปลอกหมอน',
            'kind' => 'rotating',
            'quantity' => 80,
            'unit' => 'ใบ',
            'reorder_point' => 30,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.kind', 'rotating')
            ->assertJsonPath('data.quantity', 80)
            ->assertJsonPath('data.qty_clean', 80)
            ->assertJsonPath('data.qty_in_room', 0)
            ->assertJsonPath('data.qty_laundry', 0);

        $movement = StockMovement::first();
        $this->assertSame(80, $movement->delta);
        $this->assertSame('clean', $movement->to_bucket);
    }

    public function test_create_defaults_to_consumable_and_rejects_unknown_kind(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/v1/stock', ['item_name' => 'แชมพู', 'quantity' => 5])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'consumable')
            ->assertJsonPath('data.qty_clean', 0);

        $this->postJson('/api/v1/stock', ['item_name' => 'x', 'kind' => 'damaged'])
            ->assertStatus(422)->assertJsonValidationErrors('kind');
    }

    public function test_rotating_rejects_adjust_and_put_quantity_but_allows_metadata_update(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(50, 10, 5);

        $this->postJson("/api/v1/stock/{$item->id}/adjust", ['delta' => 5, 'reason' => 'audit'])->assertStatus(422);
        $this->postJson("/api/v1/stock/{$item->id}/adjust", ['quantity' => 100, 'reason' => 'audit'])->assertStatus(422);
        $this->putJson("/api/v1/stock/{$item->id}", ['quantity' => 100])->assertStatus(422);

        $this->putJson("/api/v1/stock/{$item->id}", ['item_name' => 'ผ้าเช็ดตัวใหญ่', 'reorder_point' => 40])
            ->assertOk()
            ->assertJsonPath('data.item_name', 'ผ้าเช็ดตัวใหญ่')
            ->assertJsonPath('data.reorder_point', 40);

        $this->assertBuckets($item, 50, 10, 5);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_kind_cannot_be_changed_after_creation(): void
    {
        $this->actingAsStaff();
        $item = StockInventory::create(['item_name' => 'สบู่', 'quantity' => 10]);

        $this->putJson("/api/v1/stock/{$item->id}", ['kind' => 'rotating'])
            ->assertStatus(422)->assertJsonValidationErrors('kind');

        $this->assertSame('consumable', $item->fresh()->kind);
    }

    // ============================================
    // 5. Status + filters
    // ============================================

    public function test_rotating_status_is_derived_from_clean_bucket(): void
    {
        $ok = $this->makeRotating(30, 100, 100, 20);
        $low = $this->makeRotating(20, 100, 100, 20);
        $out = $this->makeRotating(0, 100, 100, 20);

        $this->assertSame('ok', $ok->fresh()->status);
        $this->assertSame('low', $low->fresh()->status);
        $this->assertSame('out', $out->fresh()->status);
    }

    public function test_status_and_kind_filters_branch_by_kind(): void
    {
        $this->actingAsStaff();

        // rotating: ยอดรวมสูงแต่ผ้าสะอาดหมด → out
        $rotOut = $this->makeRotating(0, 100, 100, 20);
        $rotOk = $this->makeRotating(50, 0, 0, 20);
        $conOut = StockInventory::create(['item_name' => 'สบู่', 'quantity' => 0, 'reorder_point' => 5]);
        $conOk = StockInventory::create(['item_name' => 'แชมพู', 'quantity' => 50, 'reorder_point' => 5]);

        $outIds = collect($this->getJson('/api/v1/stock?status=out')->assertOk()->json('data'))->pluck('id');
        $this->assertEqualsCanonicalizing([(string) $rotOut->id, (string) $conOut->id], $outIds->all());

        $okIds = collect($this->getJson('/api/v1/stock?status=ok')->json('data'))->pluck('id');
        $this->assertEqualsCanonicalizing([(string) $rotOk->id, (string) $conOk->id], $okIds->all());

        $rotIds = collect($this->getJson('/api/v1/stock?kind=rotating')->json('data'))->pluck('id');
        $this->assertEqualsCanonicalizing([(string) $rotOut->id, (string) $rotOk->id], $rotIds->all());

        $mixed = collect($this->getJson('/api/v1/stock?kind=rotating&status=out')->json('data'))->pluck('id');
        $this->assertSame([(string) $rotOut->id], $mixed->all());
    }

    // ============================================
    // 6. Summary
    // ============================================

    public function test_summary_combines_bucket_snapshot_and_flow_from_log(): void
    {
        $this->actingAsStaff();
        $a = $this->makeRotating(100, 0, 50);
        $b = $this->makeRotating(10, 20, 0);
        StockInventory::create(['item_name' => 'สบู่', 'quantity' => 999]);

        $this->transfer($a, ['action' => 'receive_laundry', 'qty' => 40, 'damaged_qty' => 2])->assertOk();
        $this->transfer($a, ['action' => 'purchase', 'qty' => 30])->assertOk();
        $this->transfer($b, ['action' => 'report_damaged', 'qty' => 3, 'from' => 'in_room'])->assertOk();
        $this->transfer($b, ['action' => 'issue_to_room', 'qty' => 5])->assertOk();

        $this->getJson('/api/v1/stock/rotating/summary')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.clean', (100 + 40 + 30) + (10 - 5))
            ->assertJsonPath('data.in_room', 20 - 3 + 5)
            ->assertJsonPath('data.laundry', 50 - 42)
            ->assertJsonPath('data.days', 30)
            ->assertJsonPath('data.received', 40)
            ->assertJsonPath('data.purchased', 30)
            ->assertJsonPath('data.cut_out', 2 + 3);
    }

    public function test_summary_flow_counts_soft_deleted_items_but_snapshot_does_not(): void
    {
        $this->actingAsStaff();
        $old = $this->makeRotating(30);
        $this->transfer($old, ['action' => 'report_damaged', 'qty' => 5, 'from' => 'clean'])->assertOk();
        $this->deleteJson("/api/v1/stock/{$old->id}")->assertOk();

        $this->getJson('/api/v1/stock/rotating/summary')
            ->assertOk()
            ->assertJsonPath('data.clean', 0)
            ->assertJsonPath('data.cut_out', 5);
    }

    public function test_summary_respects_days_window_and_validates_range(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(10);

        $this->transfer($item, ['action' => 'purchase', 'qty' => 7])->assertOk();
        StockMovement::query()->update(['created_at' => Carbon::now()->subDays(10)]);
        $this->transfer($item, ['action' => 'purchase', 'qty' => 3])->assertOk();

        $this->getJson('/api/v1/stock/rotating/summary?days=7')->assertJsonPath('data.purchased', 3);
        $this->getJson('/api/v1/stock/rotating/summary?days=30')->assertJsonPath('data.purchased', 10);

        $this->getJson('/api/v1/stock/rotating/summary?days=0')->assertStatus(422);
        $this->getJson('/api/v1/stock/rotating/summary?days=366')->assertStatus(422);
    }

    public function test_housekeeping_can_read_summary(): void
    {
        $this->actingAsHousekeeping();
        $this->makeRotating(12, 3, 4);

        $this->getJson('/api/v1/stock/rotating/summary')
            ->assertOk()
            ->assertJsonPath('data.clean', 12)
            ->assertJsonPath('data.in_room', 3)
            ->assertJsonPath('data.laundry', 4);
    }

    public function test_internal_transfers_do_not_affect_movement_in_out_summary(): void
    {
        $this->actingAsStaff();
        $item = $this->makeRotating(50);

        $this->transfer($item, ['action' => 'issue_to_room', 'qty' => 20])->assertOk();
        $this->transfer($item, ['action' => 'send_laundry', 'qty' => 20])->assertOk();
        $this->transfer($item, ['action' => 'purchase', 'qty' => 10])->assertOk();

        $this->getJson("/api/v1/stock/{$item->id}/movements")
            ->assertOk()
            ->assertJsonPath('summary.count', 3)
            ->assertJsonPath('summary.received', 10)
            ->assertJsonPath('summary.issued', 0);
    }

    // ============================================
    // 7. Convert command
    // ============================================

    public function test_convert_command_moves_quantity_into_clean(): void
    {
        $item = StockInventory::create(['item_code' => 'LIN-01', 'item_name' => 'ผ้าปู', 'quantity' => 60, 'reorder_point' => 10]);

        $this->artisan('app:stock-convert-rotating', ['items' => ['LIN-01']])->assertSuccessful();

        $item->refresh();
        $this->assertSame('rotating', $item->kind);
        $this->assertBuckets($item, 60, 0, 0);

        $movement = StockMovement::where('stock_inventory_id', $item->id)->sole();
        $this->assertSame('convert', $movement->action);
        $this->assertSame(0, $movement->delta);
        $this->assertSame(60, $movement->qty);
    }

    public function test_convert_command_dry_run_and_skips(): void
    {
        $con = StockInventory::create(['item_name' => 'ผ้าห่ม', 'quantity' => 40]);
        $rot = $this->makeRotating(10);

        $this->artisan('app:stock-convert-rotating', ['items' => [(string) $con->id], '--dry-run' => true])->assertSuccessful();
        $this->assertSame('consumable', $con->fresh()->kind);

        // rotating อยู่แล้ว / ไม่พบ → ข้าม ไม่ error
        $this->artisan('app:stock-convert-rotating', ['items' => [(string) $rot->id, 'NOPE']])->assertSuccessful();
        $this->assertSame(0, StockMovement::count());
    }
}
