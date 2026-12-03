<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRoomTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name_en' => 'required|string|max:255',
            'name_th' => 'required|string|max:255',
            'max_guests' => 'required|integer|min:1',
            'max_extra_beds' => 'sometimes|integer|min:0', // 🛏️ 0 = ไม่มีเตียงเสริม (NOT NULL — 01/12/26)
            'extra_bed_price' => 'nullable|integer|min:0',
        ];
    }
}
