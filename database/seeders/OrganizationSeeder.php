<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class OrganizationSeeder extends Seeder
{
    /**
     * 🏛️ Seed หน่วยงาน มก. จากไฟล์ "รหัสโอนระหว่างหน่วยงาน มก." (export จาก Excel)
     *
     * - แหล่งข้อมูล: `database/seeders/data/organizations.csv`
     *   (หัวตาราง: รหัสหน่วยงาน, ชื่อหน่วยงาน, ระดับหน่วยงาน)
     * - `รหัสหน่วยงาน` → `erp` (logical key ฝั่ง ERP — unique) · `ชื่อหน่วยงาน` → `name`
     * - `ระดับหน่วยงาน` (วิทยาเขต/คณะ/ภาควิชา) ไม่ถูกเก็บ — ตาราง organizations ไม่มี column นี้
     * - Idempotent: upsert ตาม `erp` · แถวที่มีอยู่แล้วอัปเดตแค่ `name`
     *   (ไม่แตะ `is_active` — ค่าที่ admin toggle ไว้จะไม่ถูกรีเซ็ตเมื่อรัน seed ซ้ำ)
     * - แถวว่าง (`,,`) ในไฟล์ถูกข้าม
     */
    public function run(): void
    {
        $path = database_path('seeders/data/organizations.csv');

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException("ไม่พบไฟล์ข้อมูลหน่วยงาน: {$path}");
        }

        $rows = [];
        fgetcsv($handle, escape: ''); // ข้ามหัวตาราง

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            $erp = trim((string) ($line[0] ?? ''));
            $name = trim((string) ($line[1] ?? ''));

            if ($erp === '' || $name === '') {
                continue; // 🧹 แถวว่างจาก Excel export
            }

            $rows[$erp] = $name;
        }
        fclose($handle);

        DB::transaction(function () use ($rows) {
            foreach ($rows as $erp => $name) {
                $org = Organization::firstOrNew(['erp' => $erp]);
                $org->name = $name;
                if (! $org->exists) {
                    $org->is_active = true;
                }
                $org->save();
            }
        });

        $this->command?->info('🏛️ Seeded '.count($rows).' organizations');
    }
}
