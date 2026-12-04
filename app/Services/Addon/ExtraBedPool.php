<?php

namespace App\Services\Addon;

use App\Models\BookingRoom;
use Carbon\Carbon;
use Exception;

/**
 * 🛏️ (03/12/26) Extra-bed pool guard — เพดานเตียงเสริมเคลื่อนที่ "ทั้งโรงแรม" ต่อคืน
 *
 *    เดิมระบบตรวจแค่เพดานรายห้อง (room_types.max_extra_beds ผ่าน AddonPricing) — ทุกบิลรวมกัน
 *    ขอเตียงเสริมเกินจำนวนเตียงที่มีจริงได้ แล้วไปโผล่เป็น Balance ติดลบในรายงาน extra-bed ทีหลัง
 *
 *    - pool size = config reporting.extra_bed_fleet_size (env REPORTING_EXTRA_BED_FLEET_SIZE,
 *      default 35) — source of truth เดียวกับรายงาน extra-bed (ห้ามแยก key ใหม่)
 *    - usage ต่อคืน = Σ addons.extra_beds_by_night[คืนนั้น] ของ BR ใน holdingSlot()
 *      (draft หมดอายุ / บิล complete / ห้อง checked_out ไม่กินเตียง — ธรรมเนียมเดียวกับ availability)
 *    - ตรวจแบบ post-write ภายใน transaction ของ write path: เขียน addon ลง DB ก่อนแล้วนับรวม
 *      → นับ batch/ตัวเองครบโดยไม่ต้องทำบัญชี exclude แยก · เกิน → throw 422 → caller rollBack
 *    - ตรวจเฉพาะคืนที่ write นั้น "เพิ่ม" จำนวนเตียง (increasedNights) — การลด/ไม่แตะเตียง
 *      ไม่ถูก block แม้คืนนั้นจะเกิน pool อยู่ก่อนแล้ว (ข้อมูลเก่าก่อนมี guard)
 *    - ใช้กับทุก role รวม admin — เตียงเป็นของกายภาพ จองเกินก็ไม่มีเตียงให้จริง
 *    - SQLite caveat เดียวกับ availability: ไม่ lock — race จังหวะเดียวกันเป๊ะ owner ยอมรับแล้ว (AGENTS.md)
 */
final class ExtraBedPool
{
    /**
     * จำนวนเตียงเสริมทั้งโรงแรมต่อคืน
     */
    public static function size(): int
    {
        return max(0, (int) config('reporting.extra_bed_fleet_size', 35));
    }

    /**
     * คืนที่จำนวนเตียงเสริมใหม่ "มากกว่า" เดิม — ใช้เลือกคืนที่ต้องตรวจ pool
     *
     * @param  array<string,int>|null  $old
     * @param  array<string,int>|null  $new
     * @return list<string>
     */
    public static function increasedNights(?array $old, ?array $new): array
    {
        $old ??= [];
        $nights = [];
        foreach ($new ?? [] as $night => $qty) {
            if ((int) $qty > (int) ($old[$night] ?? 0)) {
                $nights[] = (string) $night;
            }
        }

        return $nights;
    }

    /**
     * ยอดเตียงเสริมที่ถูกจองต่อคืน (เฉพาะคืนที่ขอ)
     *
     * @param  list<string>  $nights  YYYY-MM-DD
     * @return array<string,int>
     */
    public static function usageByNight(array $nights): array
    {
        $nights = array_values(array_unique($nights));
        if ($nights === []) {
            return [];
        }
        sort($nights);

        $usage = array_fill_keys($nights, 0);
        $from = Carbon::parse($nights[0])->startOfDay();
        $to = Carbon::parse(end($nights))->startOfDay()->addDay();

        BookingRoom::query()
            ->holdingSlot()
            ->where('check_in', '<', $to)
            ->where('check_out', '>', $from)
            ->whereHas('addon', fn ($q) => $q->whereNotNull('extra_beds_by_night'))
            ->with('addon')
            ->get()
            ->each(function (BookingRoom $br) use (&$usage) {
                $byNight = $br->addon?->extra_beds_by_night;
                if (! is_array($byNight)) {
                    return;
                }
                foreach ($byNight as $night => $qty) {
                    if (array_key_exists((string) $night, $usage)) {
                        $usage[(string) $night] += (int) $qty;
                    }
                }
            });

        return $usage;
    }

    /**
     * 🛑 post-write guard — เรียกหลังเขียน addon ลง DB แล้ว (ภายใน transaction)
     *
     * @param  list<string>  $nights  คืนที่ write นี้เพิ่มจำนวนเตียง
     *
     * @throws Exception 422 — คืนใดยอดรวมเกิน pool
     */
    public static function assertWithinPool(array $nights): void
    {
        if ($nights === []) {
            return;
        }

        $pool = self::size();
        foreach (self::usageByNight($nights) as $night => $used) {
            if ($used > $pool) {
                throw new Exception(
                    "ขออภัย เตียงเสริมคืนวันที่ {$night} ไม่เพียงพอ (รองรับรวมสูงสุด {$pool} เตียงต่อคืน) — กรุณาลดจำนวนเตียงเสริมหรือเปลี่ยนวันเข้าพัก",
                    422
                );
            }
        }
    }
}
