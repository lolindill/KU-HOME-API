<?php

namespace Tests\Feature;

use App\Models\StockCategory;
use App\Models\StockInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 🏷️ StockCategoryTest — หมวดหมู่สินค้า master table (03/12/26)
 *
 *    - CRUD /stock/categories + role matrix (housekeeping อ่านได้ · head 403)
 *    - ชื่อ unique แบบไม่สนตัวพิมพ์ + ชื่อสงวน · toggle · ลบได้เฉพาะหมวดที่ไม่ถูกใช้ (รวม soft-deleted)
 *    - stock write: stock_category_id / category (ชื่อ) · ไม่พบ / ไม่ตรงกัน / ปิดใช้งาน → 422
 *    - filter category_id · backfill จาก free-text เดิมใน migration
 */
class StockCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsRole(string $role): static
    {
        return $this->actingAs(User::factory()->create(['role' => $role]), 'sanctum');
    }

    // ============================================
    // 1. Category CRUD + roles
    // ============================================

    public function test_admin_and_staff_can_manage_categories(): void
    {
        foreach (['admin', 'staff'] as $role) {
            $this->actingAsRole($role);

            $res = $this->postJson('/api/v1/stock/categories', ['name' => "Linen {$role}", 'sort_order' => 2])
                ->assertStatus(201)
                ->assertJsonPath('data.name', "Linen {$role}")
                ->assertJsonPath('data.sort_order', 2)
                ->assertJsonPath('data.is_active', true)
                ->assertJsonPath('data.items_count', 0);
            $id = $res->json('data.id');

            $this->putJson("/api/v1/stock/categories/{$id}", ['name' => "Bedding {$role}"])
                ->assertOk()
                ->assertJsonPath('data.name', "Bedding {$role}");

            $this->patchJson("/api/v1/stock/categories/{$id}/toggle")
                ->assertOk()
                ->assertJsonPath('data.is_active', false);

            $this->deleteJson("/api/v1/stock/categories/{$id}")->assertOk();
            $this->assertDatabaseMissing('stock_categories', ['id' => $id]);
        }
    }

    public function test_housekeeping_can_read_but_not_write_and_head_has_no_access(): void
    {
        $category = StockCategory::factory()->create(['name' => 'Amenities']);

        $this->actingAsRole('housekeeping');
        $this->getJson('/api/v1/stock/categories')->assertOk()->assertJsonPath('data.0.name', 'Amenities');
        $this->postJson('/api/v1/stock/categories', ['name' => 'X'])->assertStatus(403);
        $this->putJson("/api/v1/stock/categories/{$category->id}", ['name' => 'X'])->assertStatus(403);
        $this->patchJson("/api/v1/stock/categories/{$category->id}/toggle")->assertStatus(403);
        $this->deleteJson("/api/v1/stock/categories/{$category->id}")->assertStatus(403);

        $this->actingAsRole('housekeeping_head');
        $this->getJson('/api/v1/stock/categories')->assertStatus(403);
    }

    public function test_index_orders_by_sort_order_then_name_counts_items_and_filters_active(): void
    {
        $this->actingAsRole('admin');

        $b = StockCategory::factory()->create(['name' => 'B', 'sort_order' => 1]);
        StockCategory::factory()->create(['name' => 'A', 'sort_order' => 1]);
        StockCategory::factory()->inactive()->create(['name' => 'C', 'sort_order' => 0]);

        StockInventory::create(['item_name' => 'one', 'stock_category_id' => $b->id, 'quantity' => 1]);
        $gone = StockInventory::create(['item_name' => 'two', 'stock_category_id' => $b->id, 'quantity' => 1]);
        $gone->delete();

        $res = $this->getJson('/api/v1/stock/categories')->assertOk();
        $this->assertSame(['C', 'A', 'B'], array_column($res->json('data'), 'name'));
        $this->assertSame(1, $res->json('data.2.items_count'));

        $this->assertSame(['A', 'B'], array_column($this->getJson('/api/v1/stock/categories?active=1')->json('data'), 'name'));
        $this->assertSame(['C'], array_column($this->getJson('/api/v1/stock/categories?active=0')->json('data'), 'name'));
    }

    public function test_name_is_unique_case_insensitively_and_reserved_names_are_rejected(): void
    {
        $this->actingAsRole('admin');

        $existing = StockCategory::factory()->create(['name' => 'Linen']);
        $other = StockCategory::factory()->create(['name' => 'Amenities']);

        $this->postJson('/api/v1/stock/categories', ['name' => '  linen '])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/stock/categories', ['name' => 'ALL'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/stock/categories', ['name' => 'ทั้งหมด'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/stock/categories', [])->assertStatus(422)->assertJsonValidationErrors('name');

        // rename ชนชื่อหมวดอื่น → 422 · เปลี่ยนตัวพิมพ์ของชื่อตัวเอง → ได้
        $this->putJson("/api/v1/stock/categories/{$other->id}", ['name' => 'LINEN'])->assertStatus(422);
        $this->putJson("/api/v1/stock/categories/{$existing->id}", ['name' => 'LINEN'])->assertOk()->assertJsonPath('data.name', 'LINEN');

        $this->putJson("/api/v1/stock/categories/{$existing->id}", ['is_active' => false])->assertStatus(422);
    }

    public function test_cannot_delete_category_used_by_stock_including_soft_deleted(): void
    {
        $this->actingAsRole('admin');

        $used = StockCategory::factory()->create(['name' => 'Used']);
        StockInventory::create(['item_name' => 'live', 'stock_category_id' => $used->id]);

        $trashedOnly = StockCategory::factory()->create(['name' => 'Trashed']);
        StockInventory::create(['item_name' => 'old', 'stock_category_id' => $trashedOnly->id])->delete();

        $this->deleteJson("/api/v1/stock/categories/{$used->id}")->assertStatus(422);
        $this->deleteJson("/api/v1/stock/categories/{$trashedOnly->id}")->assertStatus(422);
        $this->assertDatabaseHas('stock_categories', ['id' => $used->id]);
        $this->assertDatabaseHas('stock_categories', ['id' => $trashedOnly->id]);
    }

    public function test_rename_is_reflected_on_stock_items(): void
    {
        $this->actingAsRole('admin');

        $category = StockCategory::factory()->create(['name' => 'Linen']);
        $item = StockInventory::create(['item_name' => 'ผ้าปู', 'stock_category_id' => $category->id]);

        $this->putJson("/api/v1/stock/categories/{$category->id}", ['name' => 'Linen and Bedding'])->assertOk();

        $this->getJson("/api/v1/stock/{$item->id}")
            ->assertOk()
            ->assertJsonPath('data.category', 'Linen and Bedding')
            ->assertJsonPath('data.stock_category_id', $category->id)
            ->assertJsonMissingPath('data.stock_category');
    }

    // ============================================
    // 2. Stock write with category
    // ============================================

    public function test_create_stock_with_category_id_or_name(): void
    {
        $this->actingAsRole('staff');
        $linen = StockCategory::factory()->create(['name' => 'Linen']);

        $this->postJson('/api/v1/stock', ['item_name' => 'A', 'stock_category_id' => $linen->id])
            ->assertStatus(201)
            ->assertJsonPath('data.category', 'Linen');

        // ชื่อแบบไม่สนตัวพิมพ์ (backward compat)
        $this->postJson('/api/v1/stock', ['item_name' => 'B', 'category' => ' LINEN '])
            ->assertStatus(201)
            ->assertJsonPath('data.stock_category_id', $linen->id);

        // ส่งทั้งคู่ที่ตรงกัน → ได้
        $this->postJson('/api/v1/stock', ['item_name' => 'C', 'stock_category_id' => $linen->id, 'category' => 'linen'])
            ->assertStatus(201);

        // ไม่ระบุหมวด → null
        $this->postJson('/api/v1/stock', ['item_name' => 'D'])
            ->assertStatus(201)
            ->assertJsonPath('data.category', null)
            ->assertJsonPath('data.stock_category_id', null);
    }

    public function test_create_stock_rejects_unknown_mismatched_or_inactive_category(): void
    {
        $this->actingAsRole('admin');
        $linen = StockCategory::factory()->create(['name' => 'Linen']);
        $amenities = StockCategory::factory()->create(['name' => 'Amenities']);
        $closed = StockCategory::factory()->inactive()->create(['name' => 'Closed']);

        $this->postJson('/api/v1/stock', ['item_name' => 'A', 'category' => 'Nope'])
            ->assertStatus(422)->assertJsonValidationErrors('category');
        $this->postJson('/api/v1/stock', ['item_name' => 'A', 'stock_category_id' => (string) Str::uuid()])
            ->assertStatus(422)->assertJsonValidationErrors('stock_category_id');
        $this->postJson('/api/v1/stock', ['item_name' => 'A', 'stock_category_id' => 'not-a-uuid'])
            ->assertStatus(422)->assertJsonValidationErrors('stock_category_id');
        $this->postJson('/api/v1/stock', ['item_name' => 'A', 'stock_category_id' => $linen->id, 'category' => 'Amenities'])
            ->assertStatus(422)->assertJsonValidationErrors('category');
        $this->postJson('/api/v1/stock', ['item_name' => 'A', 'stock_category_id' => $closed->id])
            ->assertStatus(422)->assertJsonValidationErrors('stock_category_id');
        $this->postJson('/api/v1/stock', ['item_name' => 'A', 'category' => 'closed'])
            ->assertStatus(422)->assertJsonValidationErrors('category');

        $this->assertSame(0, StockInventory::count());
        $this->assertNotNull($amenities->id);
    }

    public function test_update_stock_category_change_keep_and_clear(): void
    {
        $this->actingAsRole('admin');
        $linen = StockCategory::factory()->create(['name' => 'Linen']);
        $amenities = StockCategory::factory()->create(['name' => 'Amenities']);
        $closed = StockCategory::factory()->create(['name' => 'Closed']);

        $item = StockInventory::create(['item_name' => 'A', 'stock_category_id' => $closed->id]);
        $closed->update(['is_active' => false]);

        // หมวดเดิมถูกปิด → แก้ช่องอื่นได้ปกติ + ส่งหมวดเดิมซ้ำได้
        $this->putJson("/api/v1/stock/{$item->id}", ['item_name' => 'A2'])
            ->assertOk()->assertJsonPath('data.category', 'Closed');
        $this->putJson("/api/v1/stock/{$item->id}", ['stock_category_id' => $closed->id])
            ->assertOk()->assertJsonPath('data.category', 'Closed');

        // เปลี่ยนด้วยชื่อ → id
        $this->putJson("/api/v1/stock/{$item->id}", ['category' => 'amenities'])
            ->assertOk()->assertJsonPath('data.stock_category_id', $amenities->id);
        $this->putJson("/api/v1/stock/{$item->id}", ['stock_category_id' => $linen->id])
            ->assertOk()->assertJsonPath('data.category', 'Linen');

        // ย้อนกลับไปหมวดที่ปิดแล้ว → 422
        $this->putJson("/api/v1/stock/{$item->id}", ['stock_category_id' => $closed->id])->assertStatus(422);

        // null = ล้างหมวด
        $this->putJson("/api/v1/stock/{$item->id}", ['category' => null])
            ->assertOk()->assertJsonPath('data.category', null);
        $this->assertNull($item->fresh()->stock_category_id);
    }

    // ============================================
    // 3. Filters
    // ============================================

    public function test_stock_and_movement_filters_accept_category_id_and_name(): void
    {
        $this->actingAsRole('admin');
        $linen = StockCategory::factory()->create(['name' => 'Linen']);
        $amenities = StockCategory::factory()->create(['name' => 'Amenities']);

        $towel = StockInventory::create(['item_name' => 'ผ้าเช็ดตัว', 'stock_category_id' => $linen->id]);
        $soap = StockInventory::create(['item_name' => 'สบู่', 'stock_category_id' => $amenities->id]);
        $towel->recordMovement(10, 'restock');
        $soap->recordMovement(5, 'restock');
        $soap->recordMovement(-1, 'used');

        $this->assertSame(['ผ้าเช็ดตัว'], array_column($this->getJson("/api/v1/stock?category_id={$linen->id}")->json('data'), 'item_name'));
        $this->assertSame(['ผ้าเช็ดตัว'], array_column($this->getJson('/api/v1/stock?category=LINEN')->json('data'), 'item_name'));
        $this->assertCount(2, $this->getJson('/api/v1/stock?category=all')->json('data'));
        $this->assertCount(0, $this->getJson('/api/v1/stock?category=Nope')->json('data'));
        $this->getJson('/api/v1/stock?category_id=bad')->assertStatus(422);

        $this->assertSame(2, $this->getJson("/api/v1/stock/movements?category_id={$amenities->id}")->json('summary.count'));
        $this->assertSame(1, $this->getJson('/api/v1/stock/movements?category=linen')->json('summary.count'));
        $this->getJson('/api/v1/stock/movements?category_id=bad')->assertStatus(422);

        // movement log แนบชื่อหมวดผ่าน stock_inventory.category
        $this->assertSame('Linen', $this->getJson('/api/v1/stock/movements?category=linen')->json('data.0.stock_inventory.category'));
    }

    // ============================================
    // 4. Migration backfill
    // ============================================

    public function test_migration_backfills_categories_from_legacy_free_text(): void
    {
        $migration = require database_path('migrations/2026_12_03_120000_create_stock_categories_table.php');
        $migration->down();

        $now = now();
        $insert = function (string $name, ?string $category, bool $trashed = false) use ($now): string {
            $id = (string) Str::uuid();
            DB::table('stock_inventories')->insert([
                'id' => $id,
                'item_name' => $name,
                'category' => $category,
                'quantity' => 0,
                'unit' => 'unit',
                'reorder_point' => 0,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => $trashed ? $now : null,
            ]);

            return $id;
        };

        $a = $insert('a', 'Linen');
        $b = $insert('b', ' linen ');
        $c = $insert('c', 'Linen', trashed: true);
        $d = $insert('d', 'Amenities');
        $e = $insert('e', null);
        $f = $insert('f', '   ');

        $migration->up();

        $categories = DB::table('stock_categories')->orderBy('name')->pluck('name')->all();
        $this->assertSame(['Amenities', 'Linen'], $categories);

        $linenId = DB::table('stock_categories')->where('name', 'Linen')->value('id');
        $amenitiesId = DB::table('stock_categories')->where('name', 'Amenities')->value('id');

        $byItem = DB::table('stock_inventories')->pluck('stock_category_id', 'id');
        $this->assertSame($linenId, $byItem[$a]);
        $this->assertSame($linenId, $byItem[$b]);
        $this->assertSame($linenId, $byItem[$c]);
        $this->assertSame($amenitiesId, $byItem[$d]);
        $this->assertNull($byItem[$e]);
        $this->assertNull($byItem[$f]);

        $this->assertTrue(StockCategory::find($linenId)->is_active);
    }
}
