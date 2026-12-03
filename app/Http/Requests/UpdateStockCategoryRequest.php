<?php

namespace App\Http\Requests;

/**
 * 🏷️ แก้ไขหมวดหมู่สินค้า (03/12/26) — rename / sort_order (เปิด-ปิดใช้งานผ่าน toggle เท่านั้น)
 */
class UpdateStockCategoryRequest extends StoreStockCategoryRequest
{
    protected function ignoreCategoryId(): ?string
    {
        return $this->route('id');
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100', $this->nameRule()],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'name.required' => 'ชื่อหมวดหมู่ต้องไม่เว้นว่าง',
            'is_active.prohibited' => 'กรุณาใช้ PATCH /stock/categories/{id}/toggle เพื่อเปิดหรือปิดใช้งานหมวดหมู่',
        ];
    }
}
