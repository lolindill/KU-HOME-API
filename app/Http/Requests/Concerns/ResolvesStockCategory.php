<?php

namespace App\Http\Requests\Concerns;

use App\Models\StockCategory;
use Illuminate\Validation\Validator;

/**
 * 🏷️ ResolvesStockCategory — แปลง input หมวดของ stock เป็น stock_category_id จุดเดียว (03/12/26)
 *
 *    รับได้ 2 ทาง: `stock_category_id` (uuid) หรือ `category` (ชื่อ ไม่สนตัวพิมพ์ — backward compat)
 *      - ไม่ส่งทั้งคู่            → ไม่แตะหมวด (store = ไม่มีหมวด)
 *      - ส่งค่าว่าง/null ทั้งหมด   → ล้างหมวด
 *      - ไม่พบ id/ชื่อ           → 422
 *      - ส่งทั้งคู่แต่คนละหมวด     → 422
 *      - หมวดปิดใช้งาน           → 422 เมื่อเป็นการ "เลือกใหม่" (หมวดเดิมของรายการยังคงได้)
 */
trait ResolvesStockCategory
{
    private ?StockCategory $resolvedStockCategory = null;

    /** ไม่มี stock_category_id/category ใน request เลย = ไม่ต้องแตะหมวด */
    public function hasStockCategoryInput(): bool
    {
        return $this->exists('stock_category_id') || $this->exists('category');
    }

    public function resolvedStockCategoryId(): ?string
    {
        return $this->resolvedStockCategory?->id;
    }

    /**
     * หมวดปัจจุบันของรายการที่กำลังแก้ไข (store = null) — ใช้ยกเว้นการตรวจหมวดที่ปิดใช้งาน
     */
    protected function currentStockCategoryId(): ?string
    {
        return null;
    }

    protected function stockCategoryRules(): array
    {
        return [
            'stock_category_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:100'],
        ];
    }

    protected function stockCategoryMessages(): array
    {
        return [
            'stock_category_id.uuid' => 'stock_category_id ต้องเป็น UUID',
            'category.max' => 'ชื่อหมวดหมู่ต้องไม่เกิน 100 ตัวอักษร',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty() || ! $this->hasStockCategoryInput()) {
                    return;
                }

                $id = $this->input('stock_category_id');
                $name = $this->input('category');

                $byId = null;
                if ($id !== null && $id !== '') {
                    $byId = StockCategory::find($id);
                    if (! $byId) {
                        $validator->errors()->add('stock_category_id', 'ไม่พบหมวดหมู่สินค้าที่ระบุ');

                        return;
                    }
                }

                $byName = null;
                if (is_string($name) && trim($name) !== '') {
                    $byName = StockCategory::findByName($name);
                    if (! $byName) {
                        $validator->errors()->add('category', 'ไม่พบหมวดหมู่สินค้าชื่อนี้ กรุณาสร้างหมวดหมู่ก่อนใช้งาน');

                        return;
                    }
                }

                if ($byId && $byName && $byId->id !== $byName->id) {
                    $validator->errors()->add('category', 'stock_category_id และ category ระบุหมวดหมู่ไม่ตรงกัน');

                    return;
                }

                $category = $byId ?? $byName;

                if ($category && ! $category->is_active && $category->id !== $this->currentStockCategoryId()) {
                    $validator->errors()->add(
                        $byId ? 'stock_category_id' : 'category',
                        'หมวดหมู่สินค้านี้ถูกปิดใช้งานแล้ว'
                    );

                    return;
                }

                $this->resolvedStockCategory = $category;
            },
        ];
    }
}
