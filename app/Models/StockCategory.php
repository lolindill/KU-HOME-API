<?php

namespace App\Models;

use App\Casts\PgBoolean;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 🏷️ StockCategory — หมวดหมู่สินค้าในคลัง (03/12/26)
 *
 *    - แทน free-text `stock_inventories.category` เดิม → stock ผูกผ่าน FK `stock_category_id` (restrict)
 *    - ชื่อห้ามซ้ำแบบไม่สนตัวพิมพ์ (DB index LOWER(name) + ตรวจใน Form Request)
 *    - ปิดใช้งาน = toggle `is_active` (รายการเดิมคงหมวดไว้ · ห้ามเลือกหมวดที่ปิดให้รายการใหม่/ที่เปลี่ยนหมวด)
 *    - ลบได้เฉพาะหมวดที่ไม่มี stock อ้างอิง — นับรวม soft-deleted (ใช้ isInUse())
 */
class StockCategory extends Model
{
    use HasFactory, HasUuids;

    /** ชื่อสงวน — filter เดิมตีความเป็น "ไม่กรอง" */
    public const RESERVED_NAMES = ['all', 'ทั้งหมด'];

    protected $fillable = [
        'name',
        'sort_order',
        'is_active',
    ];

    protected $attributes = [
        'sort_order' => 0,
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => PgBoolean::class,
    ];

    public function stockInventories(): HasMany
    {
        return $this->hasMany(StockInventory::class, 'stock_category_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereRaw('is_active = TRUE');
    }

    /**
     * 🔍 หาหมวดด้วยชื่อแบบไม่สนตัวพิมพ์ (trim ก่อนเทียบ)
     */
    public function scopeNamed(Builder $query, string $name): Builder
    {
        return $query->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))]);
    }

    public static function findByName(?string $name): ?self
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        return static::query()->named($name)->first();
    }

    public static function isReservedName(string $name): bool
    {
        return in_array(mb_strtolower(trim($name)), self::RESERVED_NAMES, true);
    }

    /**
     * 🔗 มี stock อ้างอิงอยู่หรือไม่ — นับรวม soft-deleted (FK ยังชี้อยู่)
     */
    public function isInUse(): bool
    {
        return $this->stockInventories()->withTrashed()->exists();
    }
}
