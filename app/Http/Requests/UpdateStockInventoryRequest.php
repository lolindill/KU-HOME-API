<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStockInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'item_code' => 'nullable|string|max:100',
            'item_name' => 'sometimes|required|string|max:255',
            'category' => 'nullable|string|max:100',
            // 🧺 (03/12/26) kind แก้ไม่ได้หลังสร้าง (แปลงของเดิมใช้ app:stock-convert-rotating)
            'kind' => 'prohibited',
            'quantity' => 'nullable|integer|min:0',
            'unit' => 'nullable|string|max:50',
            'reorder_point' => 'nullable|integer|min:0',
            'notes' => 'nullable|string',
            'reason' => 'nullable|string|max:255',
            'housekeeping_task_id' => 'nullable|uuid|exists:housekeeping_tasks,id',
        ];
    }

    public function messages(): array
    {
        return [
            'item_name.required' => 'ชื่อสินค้าหรือวัสดุสิ้นเปลืองต้องไม่เว้นว่าง',
            'kind.prohibited' => 'ไม่สามารถเปลี่ยนประเภทสินค้า (kind) หลังสร้างรายการแล้ว',
            'quantity.integer' => 'จำนวนคงเหลือต้องเป็นตัวเลขจำนวนเต็ม',
            'quantity.min' => 'จำนวนคงเหลือต้องไม่ติดลบ',
            'reorder_point.integer' => 'จุดสั่งซื้อต้องเป็นตัวเลขจำนวนเต็ม',
            'reorder_point.min' => 'จุดสั่งซื้อต้องไม่ติดลบ',
            'housekeeping_task_id.exists' => 'ไม่พบงานแม่บ้านที่ระบุ',
        ];
    }
}
