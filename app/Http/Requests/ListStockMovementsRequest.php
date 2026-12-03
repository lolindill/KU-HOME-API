<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 📜 ListStockMovementsRequest — filter ประวัติการเคลื่อนไหวสต๊อก (02/12/26 — dashboard)
 *
 *    ใช้ร่วมกัน 2 endpoint:
 *      - GET /stock/movements           (ทุกรายการ — paginate + summary)
 *      - GET /stock/{id}/movements      (รายการเดียว — ใช้ filter ชุดเดียวกัน; stock_inventory_id/category/category_id/search ไม่มีผล)
 *    สิทธิ์คุมด้วย route middleware + StockController::authorizeRead (ไม่ใช่ที่นี่)
 */
class ListStockMovementsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'type' => ['nullable', 'in:in,out'],
            'reason' => ['nullable', 'string', 'max:255'],
            'user_id' => ['nullable', 'uuid'],
            'housekeeping_task_id' => ['nullable', 'uuid'],
            'stock_inventory_id' => ['nullable', 'uuid'],
            'category' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'date_from.date' => 'date_from ต้องเป็นวันที่ที่ถูกต้อง',
            'date_to.date' => 'date_to ต้องเป็นวันที่ที่ถูกต้อง',
            'date_to.after_or_equal' => 'date_to ต้องเป็นวันเดียวกันหรือหลัง date_from',
            'type.in' => 'type รองรับเฉพาะ in (รับเข้า) หรือ out (เบิกออก)',
            'user_id.uuid' => 'user_id ต้องเป็น UUID',
            'housekeeping_task_id.uuid' => 'housekeeping_task_id ต้องเป็น UUID',
            'stock_inventory_id.uuid' => 'stock_inventory_id ต้องเป็น UUID',
            'category_id.uuid' => 'category_id ต้องเป็น UUID',
            'sort.in' => 'sort รองรับเฉพาะ asc หรือ desc',
            'per_page.integer' => 'per_page ต้องเป็นตัวเลขจำนวนเต็ม',
            'per_page.min' => 'per_page ต้องมีค่าอย่างน้อย 1',
            'per_page.max' => 'per_page ต้องไม่เกิน 100',
        ];
    }
}
