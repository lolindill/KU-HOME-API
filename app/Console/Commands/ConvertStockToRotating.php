<?php

namespace App\Console\Commands;

use App\Models\StockInventory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🧺 แปลงรายการสต๊อกเดิม consumable → rotating (ผ้าหมุนเวียน · 03/12/26)
 *
 *    - API ห้ามเปลี่ยน kind (UpdateStockInventoryRequest: prohibited) — ผ้าที่มีอยู่ก่อนระบบหมุนเวียน
 *      ต้องแปลงผ่าน command นี้ครั้งเดียวโดย admin บน server
 *    - ระบุรายการด้วย item_code หรือ UUID · ยอดเดิมทั้งหมดลง qty_clean + บันทึก movement action=convert (delta 0)
 *    - ข้าม (ไม่ error) รายการที่เป็น rotating อยู่แล้ว / หาไม่เจอ / ถูกลบแล้ว
 */
#[Signature('app:stock-convert-rotating {items* : item_code หรือ UUID ของรายการที่จะแปลง} {--dry-run : แสดงผลอย่างเดียว ไม่แปลงจริง}')]
#[Description('Convert existing consumable stock items into rotating (linen) items — quantity moves into qty_clean')]
class ConvertStockToRotating extends Command
{
    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $converted = 0;
        $skipped = 0;

        foreach ((array) $this->argument('items') as $key) {
            $item = StockInventory::query()
                ->when(
                    preg_match('/^[0-9a-f\-]{36}$/i', $key) === 1,
                    fn ($q) => $q->where('id', $key),
                    fn ($q) => $q->where('item_code', $key)
                )
                ->first();

            if (! $item) {
                $this->warn("  ✗ {$key}: ไม่พบรายการ (หรือถูกลบแล้ว) — ข้าม");
                $skipped++;

                continue;
            }

            if ($item->isRotating()) {
                $this->line("  ⏭️ {$key} ({$item->item_name}): เป็น rotating อยู่แล้ว — ข้าม");
                $skipped++;

                continue;
            }

            if ($dryRun) {
                $this->line("  ⏸️ Dry run — {$key} ({$item->item_name}): จะแปลงเป็น rotating, qty_clean = {$item->quantity}");
                $converted++;

                continue;
            }

            DB::transaction(function () use ($item) {
                $locked = StockInventory::where('id', $item->id)->lockForUpdate()->firstOrFail();
                $locked->convertToRotating();
            });

            $this->info("  ✓ {$key} ({$item->item_name}): แปลงเป็น rotating แล้ว (qty_clean = {$item->quantity})");
            $converted++;
        }

        $verb = $dryRun ? 'would convert' : 'converted';
        $this->info("📦 Done — {$verb} {$converted}, skipped {$skipped}");

        if (! $dryRun && $converted > 0) {
            Log::info('app:stock-convert-rotating converted stock items', [
                'converted' => $converted,
                'skipped' => $skipped,
            ]);
        }

        return self::SUCCESS;
    }
}
