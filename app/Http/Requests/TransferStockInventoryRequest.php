<?php

namespace App\Http\Requests;

use App\Models\StockInventory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 🧺 POST /stock/{id}/transfer — ย้ายผ้าระหว่างช่อง (rotating เท่านั้น · 03/12/26)
 */
class TransferStockInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(StockInventory::TRANSFER_ACTIONS)],
            'qty' => 'required|integer|min:1',
            'damaged_qty' => [
                'nullable',
                'integer',
                'min:0',
                Rule::prohibitedIf(fn () => $this->input('action') !== StockInventory::ACTION_RECEIVE_LAUNDRY
                    && (int) $this->input('damaged_qty', 0) > 0),
            ],
            'from' => [
                Rule::requiredIf(fn () => $this->input('action') === StockInventory::ACTION_REPORT_DAMAGED),
                'nullable',
                'string',
                Rule::in(StockInventory::BUCKETS),
            ],
            'notes' => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'action.required' => 'กรุณาระบุ action ของการย้ายสต๊อก',
            'action.in' => 'action ต้องเป็น issue_to_room, send_laundry, receive_laundry, report_damaged หรือ purchase',
            'qty.required' => 'กรุณาระบุจำนวนที่ย้าย (qty)',
            'qty.integer' => 'จำนวนที่ย้าย (qty) ต้องเป็นตัวเลขจำนวนเต็ม',
            'qty.min' => 'จำนวนที่ย้าย (qty) ต้องมากกว่า 0',
            'damaged_qty.integer' => 'จำนวนผ้าเสีย (damaged_qty) ต้องเป็นตัวเลขจำนวนเต็ม',
            'damaged_qty.min' => 'จำนวนผ้าเสีย (damaged_qty) ต้องไม่ติดลบ',
            'damaged_qty.prohibited' => 'ระบุจำนวนผ้าเสีย (damaged_qty) ได้เฉพาะ action receive_laundry เท่านั้น',
            'from.required' => 'กรุณาระบุช่องต้นทางของผ้าเสีย (from)',
            'from.in' => 'ช่องต้นทาง (from) ต้องเป็น clean, in_room หรือ laundry',
        ];
    }
}
