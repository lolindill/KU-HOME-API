<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStockCategoryRequest;
use App\Http\Requests\UpdateStockCategoryRequest;
use App\Models\StockCategory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🏷️ StockCategoryController — จัดการหมวดหมู่สินค้าในคลัง (03/12/26)
 *
 *    - สิทธิ์: อ่าน admin + staff + housekeeping · เขียน admin + staff (ชุดเดียวกับ /stock)
 *    - ลบ: ได้เฉพาะหมวดที่ไม่มี stock อ้างอิง (รวม soft-deleted) — ไม่งั้นให้ toggle ปิดใช้งานแทน
 *    - rename มีผลกับทุกรายการทันที (stock ผูกด้วย FK ไม่ได้เก็บชื่อซ้ำ)
 */
class StockCategoryController extends Controller
{
    private function authorizeRead(Request $request): void
    {
        $user = $request->user('sanctum');
        if (! $user || ! in_array($user->role, ['admin', 'staff', 'housekeeping'], true)) {
            abort(403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลหมวดหมู่สินค้า');
        }
    }

    private function authorizeWrite(Request $request): void
    {
        $user = $request->user('sanctum');
        if (! $user || ! in_array($user->role, ['admin', 'staff'], true)) {
            abort(403, 'เฉพาะผู้ดูแลระบบหรือเจ้าหน้าที่เท่านั้นที่สามารถจัดการหมวดหมู่สินค้าได้');
        }
    }

    /**
     * 📋 รายการหมวดหมู่ — เรียง sort_order แล้วชื่อ · ?active=1|0 · items_count = stock ที่ยังไม่ถูกลบ
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeRead($request);

        $request->validate([
            'active' => ['nullable', 'boolean'],
        ], [
            'active.boolean' => 'active ต้องเป็น 1 หรือ 0',
        ]);

        $query = StockCategory::query()->withCount('stockInventories as items_count');

        if ($request->filled('active')) {
            $query->whereRaw($request->boolean('active') ? 'is_active = TRUE' : 'is_active = FALSE');
        }

        $categories = $query->orderBy('sort_order')->orderBy('name')->get();

        return response()->json([
            'status' => 'success',
            'data' => $categories,
            'categories' => $categories,
        ]);
    }

    /**
     * ➕ สร้างหมวดหมู่ (admin + staff)
     */
    public function store(StoreStockCategoryRequest $request): JsonResponse
    {
        $this->authorizeWrite($request);

        $validated = $request->validated();

        try {
            $category = StockCategory::create([
                'name' => $validated['name'],
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->duplicateNameResponse();
        }

        $category = $category->fresh()->loadCount('stockInventories as items_count');

        return response()->json([
            'status' => 'success',
            'message' => 'เพิ่มหมวดหมู่สินค้าเรียบร้อยแล้ว',
            'data' => $category,
            'category' => $category,
        ], 201);
    }

    /**
     * ✏️ แก้ไขชื่อ / ลำดับ (admin + staff)
     */
    public function update(UpdateStockCategoryRequest $request, string $id): JsonResponse
    {
        $this->authorizeWrite($request);

        $category = StockCategory::findOrFail($id);
        $validated = $request->validated();

        try {
            $category->update(array_intersect_key($validated, array_flip(['name', 'sort_order'])));
        } catch (UniqueConstraintViolationException) {
            return $this->duplicateNameResponse();
        }

        $category = $category->fresh()->loadCount('stockInventories as items_count');

        return response()->json([
            'status' => 'success',
            'message' => 'แก้ไขหมวดหมู่สินค้าเรียบร้อยแล้ว',
            'data' => $category,
            'category' => $category,
        ]);
    }

    /**
     * 🔁 เปิด/ปิดใช้งาน (admin + staff) — รายการเดิมคงหมวดไว้ แต่เลือกหมวดที่ปิดให้รายการอื่นไม่ได้
     */
    public function toggle(Request $request, string $id): JsonResponse
    {
        $this->authorizeWrite($request);

        $category = StockCategory::findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);

        $category = $category->fresh()->loadCount('stockInventories as items_count');

        return response()->json([
            'status' => 'success',
            'message' => $category->is_active
                ? 'เปิดใช้งานหมวดหมู่สินค้าเรียบร้อยแล้ว'
                : 'ปิดใช้งานหมวดหมู่สินค้าเรียบร้อยแล้ว',
            'data' => $category,
            'category' => $category,
        ]);
    }

    /**
     * 🗑️ ลบหมวดหมู่ (admin + staff) — เฉพาะหมวดที่ไม่มี stock อ้างอิง (รวมรายการที่ถูกลบแล้ว)
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->authorizeWrite($request);

        $category = StockCategory::findOrFail($id);

        if ($category->isInUse()) {
            return response()->json([
                'status' => 'error',
                'message' => 'ไม่สามารถลบหมวดหมู่ที่มีรายการสินค้าอ้างอิงอยู่ได้ (รวมรายการที่ถูกลบแล้ว) กรุณาปิดใช้งานหมวดหมู่แทน',
            ], 422);
        }

        $category->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'ลบหมวดหมู่สินค้าเรียบร้อยแล้ว',
        ]);
    }

    /** 🛡️ ชนกันจังหวะ insert พร้อมกัน — DB index LOWER(name) จับได้ แปลงเป็น 422 */
    private function duplicateNameResponse(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'ชื่อหมวดหมู่นี้ถูกใช้แล้ว',
            'errors' => ['name' => ['ชื่อหมวดหมู่นี้ถูกใช้แล้ว']],
        ], 422);
    }
}
