<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 🧺 GET /stock/rotating/summary — สรุปยอด flow ผ้าหมุนเวียน (03/12/26)
 */
class RotatingStockSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'days' => 'nullable|integer|min:1|max:365',
        ];
    }

    public function messages(): array
    {
        return [
            'days.integer' => 'จำนวนวัน (days) ต้องเป็นตัวเลขจำนวนเต็ม',
            'days.min' => 'จำนวนวัน (days) ต้องอยู่ระหว่าง 1 ถึง 365',
            'days.max' => 'จำนวนวัน (days) ต้องอยู่ระหว่าง 1 ถึง 365',
        ];
    }
}
