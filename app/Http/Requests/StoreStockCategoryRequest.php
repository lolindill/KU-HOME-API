<?php

namespace App\Http\Requests;

use App\Models\StockCategory;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 🏷️ สร้างหมวดหมู่สินค้า (03/12/26) — ชื่อห้ามซ้ำแบบไม่สนตัวพิมพ์ · ห้ามใช้ชื่อสงวน all / ทั้งหมด
 */
class StoreStockCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** id ของหมวดที่กำลังแก้ไข (store = null) — ยกเว้นตัวเองตอนตรวจชื่อซ้ำ */
    protected function ignoreCategoryId(): ?string
    {
        return null;
    }

    protected function nameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! is_string($value)) {
                return;
            }

            if (StockCategory::isReservedName($value)) {
                $fail('ไม่สามารถใช้ชื่อนี้เป็นชื่อหมวดหมู่ได้ เนื่องจากเป็นคำสงวนของระบบ');

                return;
            }

            $duplicate = StockCategory::query()
                ->named($value)
                ->when($this->ignoreCategoryId(), fn ($q, $id) => $q->whereKeyNot($id))
                ->exists();

            if ($duplicate) {
                $fail('ชื่อหมวดหมู่นี้ถูกใช้แล้ว');
            }
        };
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->nameRule()],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'กรุณาระบุชื่อหมวดหมู่',
            'name.max' => 'ชื่อหมวดหมู่ต้องไม่เกิน 100 ตัวอักษร',
            'sort_order.integer' => 'ลำดับการแสดงผลต้องเป็นตัวเลขจำนวนเต็ม',
            'sort_order.min' => 'ลำดับการแสดงผลต้องไม่ติดลบ',
        ];
    }
}
