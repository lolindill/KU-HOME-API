<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * 🏷️ หมวดหมู่สต๊อก (stock_categories) — master table แทน free-text (03/12/26)
 *
 *    1. stock_categories: name (unique แบบ case-insensitive ผ่าน index LOWER(name)) · sort_order · is_active
 *    2. stock_inventories.stock_category_id (FK restrict) แทน column `category` เดิม
 *    3. Backfill: ค่า `category` เดิมทุกแถว (รวม soft-deleted) → trim → รวมกลุ่มแบบ case-insensitive
 *       ชื่อหมวด = spelling ที่พบบ่อยสุดในกลุ่ม (เท่ากัน → เรียงตามตัวอักษร) · ค่าว่าง/null → ไม่มีหมวด
 *    4. drop column `category` — ชื่อมาจาก relation (StockInventory accessor `category`) จุดเดียว
 *
 *    ⚠️ เขียนผ่าน DB::table ล้วน (ไม่ใช้ model) + boolean เป็น SQL literal (PostgreSQL strict typing)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 🛡️ ชื่อหมวดห้ามซ้ำแบบไม่สนตัวพิมพ์ — expression index รองรับทั้ง PostgreSQL และ SQLite
        DB::statement('CREATE UNIQUE INDEX stock_categories_name_lower_unique ON stock_categories (LOWER(name))');

        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->foreignUuid('stock_category_id')
                ->nullable()
                ->after('item_name')
                ->constrained('stock_categories')
                ->restrictOnDelete();
        });

        $this->backfillFromLegacyColumn();

        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }

    public function down(): void
    {
        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->string('category')->nullable()->after('item_name');
        });

        foreach (DB::table('stock_categories')->get(['id', 'name']) as $category) {
            DB::table('stock_inventories')
                ->where('stock_category_id', $category->id)
                ->update(['category' => $category->name]);
        }

        Schema::table('stock_inventories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_category_id');
        });

        Schema::dropIfExists('stock_categories');
    }

    /**
     * 🔁 สร้างหมวดจากค่า free-text เดิม แล้วผูก stock_category_id ให้ทุกแถว
     */
    private function backfillFromLegacyColumn(): void
    {
        // key = ชื่อแบบตัวพิมพ์เล็ก → ['spellings' => [spelling => count], 'ids' => [...]]
        $groups = [];

        $rows = DB::table('stock_inventories')->whereNotNull('category')->get(['id', 'category']);

        foreach ($rows as $row) {
            $name = mb_substr(trim((string) $row->category), 0, 100);
            if ($name === '') {
                continue;
            }

            $key = mb_strtolower($name);
            $groups[$key]['spellings'][$name] = ($groups[$key]['spellings'][$name] ?? 0) + 1;
            $groups[$key]['ids'][] = $row->id;
        }

        $now = now();

        foreach ($groups as $group) {
            $spellings = $group['spellings'];
            uksort($spellings, fn ($a, $b) => ($spellings[$b] <=> $spellings[$a]) ?: strcmp($a, $b));
            $name = array_key_first($spellings);

            $categoryId = (string) Str::uuid();

            DB::table('stock_categories')->insert([
                'id' => $categoryId,
                'name' => $name,
                'sort_order' => 0,
                'is_active' => DB::raw('TRUE'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // แบ่งชุดกันเพดานจำนวน parameter ของ SQLite
            foreach (array_chunk($group['ids'], 500) as $ids) {
                DB::table('stock_inventories')
                    ->whereIn('id', $ids)
                    ->update(['stock_category_id' => $categoryId]);
            }
        }
    }
};
