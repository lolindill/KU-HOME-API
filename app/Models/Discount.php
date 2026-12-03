<?php

namespace App\Models;

use App\Casts\PgBoolean;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Discount extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'code',
        'type',
        'value',
        'room_type_ids',
        'room_type_values',
        'usable_from',
        'usable_until',
        'stay_from',
        'stay_until',
        'max_uses',
        'max_uses_per_user',
        'is_active',
    ];

    protected $casts = [
        'value' => 'integer',
        'max_uses' => 'integer',
        'max_uses_per_user' => 'integer',
        'room_type_ids' => 'array',
        // 🎟️ (02/12/26) แบบ B: [{room_type_id, value}, ...] — null = แบบ A (ใช้ `value` ค่าเดียว)
        'room_type_values' => 'array',
        'usable_from' => 'datetime',
        'usable_until' => 'datetime',
        'stay_from' => 'date',
        'stay_until' => 'date',
        'is_active' => PgBoolean::class, // 🔒 PostgreSQL strict boolean
    ];

    /**
     * Normalize discount code to trimmed uppercase
     */
    public function setCodeAttribute($value): void
    {
        $this->attributes['code'] = strtoupper(trim((string) $value));
    }

    /**
     * 🎟️ (02/12/26) ค่าส่วนลดที่ใช้กับประเภทห้องนี้ — แบบ B คืนค่าจาก map · แบบ A คืน `value`
     *    null = ไม่มีค่าสำหรับประเภทห้องนี้ (แบบ B ที่ไม่อยู่ใน map — isEligible กันไว้ก่อนแล้ว)
     */
    public function valueFor(?string $roomTypeId): ?int
    {
        if ($this->room_type_values === null) {
            return $this->value;
        }

        foreach ($this->room_type_values as $row) {
            if (strtolower((string) ($row['room_type_id'] ?? '')) === strtolower((string) $roomTypeId)) {
                return (int) $row['value'];
            }
        }

        return null;
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(DiscountRedemption::class);
    }
}
