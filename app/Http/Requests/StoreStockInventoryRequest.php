<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ResolvesStockCategory;
use App\Models\StockInventory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockInventoryRequest extends FormRequest
{
    use ResolvesStockCategory;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_code' => 'nullable|string|max:100',
            'item_name' => 'required|string|max:255',
            // 🏷️ (03/12/26) หมวดต้องมีอยู่ใน stock_categories — ส่ง stock_category_id หรือ category (ชื่อ)
            ...$this->stockCategoryRules(),
            // 🧺 (03/12/26) rotating = ผ้าหมุนเวียน — quantity เริ่มต้นลง qty_clean · แก้ไม่ได้หลังสร้าง
            'kind' => ['nullable', 'string', Rule::in(StockInventory::KINDS)],
            'quantity' => 'nullable|integer|min:0',
            'unit' => 'nullable|string|max:50',
            'reorder_point' => 'nullable|integer|min:0',
            'notes' => 'nullable|string',
            'reason' => 'nullable|string|max:255',
        ];
    }

    public function messages(): array
    {
        return [
            ...$this->stockCategoryMessages(),
            'item_name.required' => 'กรุณาระบุชื่อสินค้าหรือวัสดุสิ้นเปลือง',
            'kind.in' => 'ประเภทสินค้า (kind) ต้องเป็น consumable หรือ rotating',
            'quantity.integer' => 'จำนวนคงเหลือต้องเป็นตัวเลขจำนวนเต็ม',
            'quantity.min' => 'จำนวนคงเหลือต้องไม่ติดลบ',
            'reorder_point.integer' => 'จุดสั่งซื้อต้องเป็นตัวเลขจำนวนเต็ม',
            'reorder_point.min' => 'จุดสั่งซื้อต้องไม่ติดลบ',
        ];
    }
}
