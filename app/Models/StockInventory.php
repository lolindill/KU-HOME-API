<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

/**
 * 📦 StockInventory — คลังสินค้า/วัสดุสิ้นเปลือง (REQ-051/052)
 *
 *    - Master stock คลังโรงแรม — 1 row = 1 ชนิดสินค้า (ไม่ใช่รายชิ้น)
 *    - Derived status: 'ok' / 'low' (<= reorder_point) / 'out' (<= 0)
 *    - 🏷️ (03/12/26) หมวด = FK `stock_category_id` → StockCategory · JSON `category` = ชื่อหมวด (accessor)
 *    - SoftDeletes: คงข้อมูล master ไว้อ้างอิงใน stock_movements / reports ย้อนหลัง 1 ปี
 *    - 🧺 (03/12/26) kind:
 *        * consumable — ยอดเดียว `quantity` ปรับผ่าน adjust/update
 *        * rotating   — ผ้า/ลินิน วน 3 ช่อง clean → in_room → laundry → clean
 *                       `quantity` = ผลรวม 3 ช่อง (read-only) · ย้ายยอดผ่าน transfer() เท่านั้น
 *                       `reorder_point` = par ผ้าสะอาดขั้นต่ำ · `status` คิดจาก qty_clean
 *    - 🧭 movement ทุกแบบ: delta / quantity_before / quantity_after = การเปลี่ยนของ "ยอดรวม"
 *         (transfer ภายใน delta = 0) → summary in/out + รายงานวัสดุใช้ได้ไม่ต้องแยก kind
 */
class StockInventory extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public const KIND_CONSUMABLE = 'consumable';

    public const KIND_ROTATING = 'rotating';

    public const KINDS = [self::KIND_CONSUMABLE, self::KIND_ROTATING];

    public const BUCKET_CLEAN = 'clean';

    public const BUCKET_IN_ROOM = 'in_room';

    public const BUCKET_LAUNDRY = 'laundry';

    public const BUCKETS = [self::BUCKET_CLEAN, self::BUCKET_IN_ROOM, self::BUCKET_LAUNDRY];

    public const ACTION_ISSUE_TO_ROOM = 'issue_to_room';

    public const ACTION_SEND_LAUNDRY = 'send_laundry';

    public const ACTION_RECEIVE_LAUNDRY = 'receive_laundry';

    public const ACTION_REPORT_DAMAGED = 'report_damaged';

    public const ACTION_PURCHASE = 'purchase';

    /** 🔁 action สำหรับแปลงรายการเดิม consumable → rotating (artisan command เท่านั้น) */
    public const ACTION_CONVERT = 'convert';

    public const TRANSFER_ACTIONS = [
        self::ACTION_ISSUE_TO_ROOM,
        self::ACTION_SEND_LAUNDRY,
        self::ACTION_RECEIVE_LAUNDRY,
        self::ACTION_REPORT_DAMAGED,
        self::ACTION_PURCHASE,
    ];

    /** 🧹 action ที่ housekeeping เรียกได้ (purchase = admin/staff เท่านั้น) */
    public const HOUSEKEEPING_TRANSFER_ACTIONS = [
        self::ACTION_ISSUE_TO_ROOM,
        self::ACTION_SEND_LAUNDRY,
        self::ACTION_RECEIVE_LAUNDRY,
        self::ACTION_REPORT_DAMAGED,
    ];

    public const BUCKET_LABELS = [
        self::BUCKET_CLEAN => 'ผ้าสะอาด',
        self::BUCKET_IN_ROOM => 'ใช้งานในห้อง',
        self::BUCKET_LAUNDRY => 'ส่งซัก',
    ];

    protected $fillable = [
        'item_code',
        'item_name',
        'stock_category_id',
        'kind',
        'quantity',
        'qty_clean',
        'qty_in_room',
        'qty_laundry',
        'unit',
        'reorder_point',
        'notes',
    ];

    protected $attributes = [
        'kind' => self::KIND_CONSUMABLE,
        'qty_clean' => 0,
        'qty_in_room' => 0,
        'qty_laundry' => 0,
    ];

    protected $casts = [
        'quantity' => 'integer',
        'qty_clean' => 'integer',
        'qty_in_room' => 'integer',
        'qty_laundry' => 'integer',
        'reorder_point' => 'integer',
    ];

    protected $appends = [
        'status',
        'category',
    ];

    /** 🏷️ (03/12/26) โหลดหมวดเสมอ — JSON ใช้ชื่อหมวดผ่าน accessor `category` (กัน N+1) */
    protected $with = [
        'stockCategory',
    ];

    /** คง JSON shape เดิม: `stock_category_id` + `category` (ชื่อ) — ไม่ส่ง object relation */
    protected $hidden = [
        'stockCategory',
    ];

    public function isRotating(): bool
    {
        return $this->kind === self::KIND_ROTATING;
    }

    /**
     * 🏷️ สถานะ derived ตาม REQ-052:
     *    - 'out' เมื่อยอดฐาน <= 0
     *    - 'low' เมื่อยอดฐาน <= reorder_point
     *    - 'ok' เมื่อปกติ
     *    ยอดฐาน: consumable = quantity · rotating = qty_clean (ผ้าสะอาดพร้อมใช้)
     *    (backend ส่ง enum status อย่างเดียว — แถบสีให้ frontend render)
     */
    protected function status(): Attribute
    {
        return Attribute::get(function (): string {
            $base = $this->isRotating() ? (int) $this->qty_clean : (int) $this->quantity;

            if ($base <= 0) {
                return 'out';
            }

            if ($this->reorder_point !== null && $base <= $this->reorder_point) {
                return 'low';
            }

            return 'ok';
        });
    }

    /**
     * 🏷️ หมวดหมู่สินค้า (03/12/26 — แทน free-text `category` เดิม)
     */
    public function stockCategory(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class, 'stock_category_id');
    }

    /**
     * 🏷️ ชื่อหมวด (read-only) — คง field `category` ใน JSON ให้ frontend เดิมอ่านได้
     *    เปลี่ยนหมวดผ่าน `stock_category_id` เท่านั้น
     */
    protected function category(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->stockCategory?->name);
    }

    /**
     * 🔍 กรองตามหมวด — `category_id` (uuid) และ/หรือ `category` (ชื่อ ไม่สนตัวพิมพ์)
     *    ชื่อ 'all' / 'ทั้งหมด' = ไม่กรอง · ชื่อที่ไม่มีในระบบ = ผลว่าง (ไม่ 422)
     */
    public function scopeInCategory(Builder $query, ?string $categoryId, ?string $categoryName): Builder
    {
        if ($categoryId !== null && $categoryId !== '') {
            $query->where('stock_category_id', $categoryId);
        }

        if ($categoryName !== null && trim($categoryName) !== '' && ! StockCategory::isReservedName($categoryName)) {
            $query->whereIn('stock_category_id', StockCategory::query()->named($categoryName)->select('id'));
        }

        return $query;
    }

    /**
     * 📜 ประวัติการเคลื่อนไหวสต๊อก (audit trail 1 ปี)
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'stock_inventory_id');
    }

    /**
     * 🔄 บันทึกการเคลื่อนไหวสต๊อกและปรับปรุงยอดคงเหลือ (consumable)
     */
    public function recordMovement(
        int $delta,
        string $reason,
        ?string $housekeepingTaskId = null,
        ?string $userId = null,
        ?string $notes = null
    ): StockMovement {
        $before = (int) $this->quantity;
        $after = $before + $delta;

        $movement = $this->movements()->create([
            'delta' => $delta,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'reason' => $reason,
            'housekeeping_task_id' => $housekeepingTaskId,
            'user_id' => $userId,
            'notes' => $notes,
        ]);

        $this->quantity = $after;
        $this->save();

        return $movement;
    }

    /**
     * 🧺 ย้ายผ้าระหว่างช่อง (rotating เท่านั้น) — ผู้เรียกต้องอยู่ใน transaction + lockForUpdate แล้ว
     *
     *    issue_to_room   clean → in_room            delta 0
     *    send_laundry    in_room → laundry          delta 0
     *    receive_laundry laundry −(qty+damaged) · clean +qty · ตัดออก damaged   delta −damaged
     *    report_damaged  $from → ตัดออกทันที          delta −qty
     *    purchase        +clean                     delta +qty
     *
     * @throws InvalidArgumentException เมื่อไม่ใช่ rotating / action ไม่ถูกต้อง / ต้นทางไม่พอ
     */
    public function transfer(
        string $action,
        int $qty,
        int $damagedQty = 0,
        ?string $from = null,
        ?string $userId = null,
        ?string $notes = null
    ): StockMovement {
        if (! $this->isRotating()) {
            throw new InvalidArgumentException('การย้ายสต๊อกใช้ได้เฉพาะรายการประเภทหมุนเวียน (rotating) เท่านั้น');
        }

        if ($qty < 1 || $damagedQty < 0) {
            throw new InvalidArgumentException('จำนวนที่ย้ายต้องมากกว่า 0');
        }

        if ($damagedQty > 0 && $action !== self::ACTION_RECEIVE_LAUNDRY) {
            throw new InvalidArgumentException('ระบุจำนวนผ้าเสีย (damaged_qty) ได้เฉพาะ action receive_laundry เท่านั้น');
        }

        // [ช่องต้นทาง, ช่องปลายทาง, จำนวนที่ออกจากต้นทาง, จำนวนที่เข้าปลายทาง]
        [$fromBucket, $toBucket, $outQty, $inQty] = match ($action) {
            self::ACTION_ISSUE_TO_ROOM => [self::BUCKET_CLEAN, self::BUCKET_IN_ROOM, $qty, $qty],
            self::ACTION_SEND_LAUNDRY => [self::BUCKET_IN_ROOM, self::BUCKET_LAUNDRY, $qty, $qty],
            self::ACTION_RECEIVE_LAUNDRY => [self::BUCKET_LAUNDRY, self::BUCKET_CLEAN, $qty + $damagedQty, $qty],
            self::ACTION_REPORT_DAMAGED => [$from, null, $qty, 0],
            self::ACTION_PURCHASE => [null, self::BUCKET_CLEAN, 0, $qty],
            default => throw new InvalidArgumentException('ไม่รู้จัก action ที่ระบุ'),
        };

        if ($action === self::ACTION_REPORT_DAMAGED && ! in_array($fromBucket, self::BUCKETS, true)) {
            throw new InvalidArgumentException('กรุณาระบุช่องต้นทางของผ้าเสีย (from) เป็น clean, in_room หรือ laundry');
        }

        if ($fromBucket !== null) {
            $available = (int) $this->{"qty_{$fromBucket}"};
            if ($available < $outQty) {
                $label = self::BUCKET_LABELS[$fromBucket];
                throw new InvalidArgumentException(
                    "จำนวนในช่อง{$label}ไม่เพียงพอ (คงเหลือ {$available} ต้องการ {$outQty})"
                );
            }
            $this->{"qty_{$fromBucket}"} = $available - $outQty;
        }

        if ($toBucket !== null) {
            $this->{"qty_{$toBucket}"} = (int) $this->{"qty_{$toBucket}"} + $inQty;
        }

        $before = (int) $this->quantity;
        $after = $this->rotatingTotal();

        $movement = $this->movements()->create([
            'delta' => $after - $before,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'reason' => $action,
            'action' => $action,
            'from_bucket' => $fromBucket,
            'to_bucket' => $toBucket,
            'qty' => $qty,
            'user_id' => $userId,
            'notes' => $notes,
        ]);

        $this->quantity = $after;
        $this->save();

        return $movement;
    }

    /**
     * 🔁 แปลงรายการ consumable เดิม → rotating (ยอดเดิมทั้งหมดลง qty_clean)
     *    ใช้โดย artisan command `app:stock-convert-rotating` เท่านั้น — API ห้ามเปลี่ยน kind
     */
    public function convertToRotating(?string $userId = null): StockMovement
    {
        if ($this->isRotating()) {
            throw new InvalidArgumentException('รายการนี้เป็นประเภทหมุนเวียนอยู่แล้ว');
        }

        $total = max(0, (int) $this->quantity);

        $this->kind = self::KIND_ROTATING;
        $this->quantity = $total;
        $this->qty_clean = $total;
        $this->qty_in_room = 0;
        $this->qty_laundry = 0;

        $movement = $this->movements()->create([
            'delta' => 0,
            'quantity_before' => $total,
            'quantity_after' => $total,
            'reason' => self::ACTION_CONVERT,
            'action' => self::ACTION_CONVERT,
            'from_bucket' => null,
            'to_bucket' => self::BUCKET_CLEAN,
            'qty' => $total,
            'user_id' => $userId,
            'notes' => 'แปลงรายการเป็นประเภทหมุนเวียน (ยอดเดิมทั้งหมดเป็นผ้าสะอาด)',
        ]);

        $this->save();

        return $movement;
    }

    private function rotatingTotal(): int
    {
        return (int) $this->qty_clean + (int) $this->qty_in_room + (int) $this->qty_laundry;
    }
}
