<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdjustStockInventoryRequest;
use App\Http\Requests\ListStockMovementsRequest;
use App\Http\Requests\RotatingStockSummaryRequest;
use App\Http\Requests\StoreStockInventoryRequest;
use App\Http\Requests\TransferStockInventoryRequest;
use App\Http\Requests\UpdateStockInventoryRequest;
use App\Models\StockInventory;
use App\Models\StockMovement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 📦 StockController — ระบบจัดการสต็อกสินค้าและวัสดุสิ้นเปลือง (REQ-051/052)
 *
 *    - สิทธิ์:
 *      * admin + staff: อ่านและเขียน (CRUD + adjust + transfer ทุก action)
 *      * housekeeping: อ่าน + transfer 4 action (issue_to_room/send_laundry/receive_laundry/report_damaged)
 *                      — CRUD/adjust/purchase ยังห้าม (03/12/26)
 *    - Derived status: ok / low / out (คำนวณผ่าน model accessor — rotating คิดจาก qty_clean)
 *    - SoftDeletes เพื่อรักษา audit trail 1 ปี ของ stock_movements
 *    - 🧺 rotating (ผ้าหมุนเวียน): ยอดเปลี่ยนผ่าน transfer เท่านั้น — adjust / PUT quantity → 422
 */
class StockController extends Controller
{
    /**
     * 🛡️ ตรวจสอบสิทธิ์สำหรับอ่าน: admin, staff, housekeeping (head ตรวจอย่างเดียว — ไม่มีสิทธิ์ stock)
     */
    private function authorizeRead(Request $request): void
    {
        $user = $request->user('sanctum');
        if (! $user || ! in_array($user->role, ['admin', 'staff', 'housekeeping'], true)) {
            abort(403, 'ไม่มีสิทธิ์เข้าถึงข้อมูลสต็อกสินค้า');
        }
    }

    /**
     * 🛡️ ตรวจสอบสิทธิ์สำหรับเขียน: admin, staff เท่านั้น (housekeeping 403)
     */
    private function authorizeWrite(Request $request): void
    {
        $user = $request->user('sanctum');
        if (! $user || ! in_array($user->role, ['admin', 'staff'], true)) {
            abort(403, 'เฉพาะผู้ดูแลระบบหรือเจ้าหน้าที่เท่านั้นที่สามารถจัดการสต็อกสินค้าได้');
        }
    }

    /**
     * 📋 รายการสต็อกสินค้าทั้งหมด
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeRead($request);

        $request->validate([
            'category' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'uuid'],
        ], [
            'category_id.uuid' => 'category_id ต้องเป็น UUID',
        ]);

        $query = StockInventory::query();

        // 🔍 ค้นหาตามคำค้น (search)
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('item_name', 'like', "%{$search}%")
                    ->orWhere('item_code', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        // 🏷️ กรองตามหมวดหมู่ — category_id (uuid) และ/หรือ category (ชื่อ ไม่สนตัวพิมพ์)
        $query->inCategory($request->query('category_id'), $request->query('category'));

        // 🧺 กรองตามประเภท (kind: consumable | rotating)
        if ($request->filled('kind') && in_array($request->kind, StockInventory::KINDS, true)) {
            $query->where('kind', $request->kind);
        }

        // 🚦 กรองตามสถานะ derived (status: ok | low | out)
        //    ยอดฐานแยกตาม kind ให้ตรงกับ accessor: consumable = quantity · rotating = qty_clean
        if ($request->filled('status')) {
            $status = strtolower(trim($request->status));
            if (in_array($status, ['ok', 'low', 'out'], true)) {
                $query->where(function ($outer) use ($status) {
                    $outer->where(function ($q) use ($status) {
                        $q->where('kind', StockInventory::KIND_CONSUMABLE);
                        $this->applyStatusCondition($q, 'quantity', $status);
                    })->orWhere(function ($q) use ($status) {
                        $q->where('kind', StockInventory::KIND_ROTATING);
                        $this->applyStatusCondition($q, 'qty_clean', $status);
                    });
                });
            }
        }

        $items = $query->orderBy('item_name')->get();

        return response()->json([
            'status' => 'success',
            'data' => $items,
            'stock' => $items,
        ]);
    }

    /**
     * 🔍 รายละเอียดสต็อกสินค้าชิ้นเดียว
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $this->authorizeRead($request);

        $item = StockInventory::findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $item,
            'stock' => $item,
        ]);
    }

    /**
     * ➕ สร้างรายการสต็อกสินค้าใหม่ (admin + staff)
     */
    public function store(StoreStockInventoryRequest $request): JsonResponse
    {
        $this->authorizeWrite($request);

        $validated = $request->validated();
        $user = $request->user('sanctum');

        $initialQuantity = (int) ($validated['quantity'] ?? 0);
        $kind = $validated['kind'] ?? StockInventory::KIND_CONSUMABLE;
        $isRotating = $kind === StockInventory::KIND_ROTATING;
        $categoryId = $request->resolvedStockCategoryId();

        $item = DB::transaction(function () use ($validated, $initialQuantity, $kind, $isRotating, $categoryId, $user) {
            $stock = StockInventory::create([
                'item_code' => $validated['item_code'] ?? null,
                'item_name' => $validated['item_name'],
                'stock_category_id' => $categoryId,
                'kind' => $kind,
                'quantity' => $initialQuantity,
                // 🧺 rotating: ยอดเริ่มต้นทั้งหมดเป็นผ้าสะอาด (quantity = ผลรวม 3 ช่อง)
                'qty_clean' => $isRotating ? $initialQuantity : 0,
                'unit' => $validated['unit'] ?? 'unit',
                'reorder_point' => (int) ($validated['reorder_point'] ?? 0),
                'notes' => $validated['notes'] ?? null,
            ]);

            // บันทึก initial movement ถ้ามีจำนวนเริ่มต้น > 0
            if ($initialQuantity > 0) {
                $stock->movements()->create([
                    'delta' => $initialQuantity,
                    'quantity_before' => 0,
                    'quantity_after' => $initialQuantity,
                    'reason' => $validated['reason'] ?? 'initial_stock',
                    'to_bucket' => $isRotating ? StockInventory::BUCKET_CLEAN : null,
                    'qty' => $isRotating ? $initialQuantity : null,
                    'user_id' => $user?->id,
                    'notes' => 'สร้างรายการสินค้าเริ่มต้น',
                ]);
            }

            return $stock;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'เพิ่มรายการสินค้าในคลังเรียบร้อยแล้ว',
            'data' => $item->fresh(),
            'stock' => $item->fresh(),
        ], 201);
    }

    /**
     * ✏️ แก้ไขข้อมูลสต็อกสินค้า (admin + staff)
     */
    public function update(UpdateStockInventoryRequest $request, string $id): JsonResponse
    {
        $this->authorizeWrite($request);

        $validated = $request->validated();
        $user = $request->user('sanctum');

        $item = StockInventory::findOrFail($id);

        // 🧺 rotating: quantity = ผลรวม 3 ช่อง (read-only) — เปลี่ยนยอดผ่าน transfer เท่านั้น
        if ($item->isRotating() && isset($validated['quantity'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'รายการประเภทหมุนเวียนไม่สามารถแก้ไขจำนวนโดยตรงได้ กรุณาใช้การย้ายสต๊อก (transfer)',
            ], 422);
        }

        $item = DB::transaction(function () use ($item, $validated, $user, $request) {
            $oldQuantity = (int) $item->quantity;
            $newQuantity = isset($validated['quantity']) ? (int) $validated['quantity'] : $oldQuantity;

            // ตรวจจับการเปลี่ยนแปลงของ quantity เพื่อบันทึก movement
            if (isset($validated['quantity']) && $newQuantity !== $oldQuantity) {
                $delta = $newQuantity - $oldQuantity;
                $item->recordMovement(
                    delta: $delta,
                    reason: $validated['reason'] ?? 'manual_update',
                    housekeepingTaskId: $validated['housekeeping_task_id'] ?? null,
                    userId: $user?->id,
                    notes: $validated['notes'] ?? null
                );
            }

            $updateData = [];
            foreach (['item_code', 'item_name', 'unit', 'reorder_point', 'notes'] as $field) {
                if (array_key_exists($field, $validated)) {
                    $updateData[$field] = $validated[$field];
                }
            }

            // 🏷️ หมวด: แตะเฉพาะเมื่อส่ง stock_category_id/category มา (ค่าว่าง = ล้างหมวด)
            if ($request->hasStockCategoryInput()) {
                $updateData['stock_category_id'] = $request->resolvedStockCategoryId();
            }

            if (! empty($updateData)) {
                $item->update($updateData);
            }

            return $item;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'อัปเดตข้อมูลสินค้าในคลังเรียบร้อยแล้ว',
            'data' => $item->fresh(),
            'stock' => $item->fresh(),
        ]);
    }

    /**
     * 🗑️ ลบสต็อกสินค้า (Soft delete เพื่อรักษา movement log 1 ปี)
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->authorizeWrite($request);

        $item = StockInventory::findOrFail($id);
        $item->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'ลบรายการสินค้าในคลังเรียบร้อยแล้ว',
        ]);
    }

    /**
     * 🔄 ปรับปรุงจำนวนสต็อกสินค้า (admin + staff)
     */
    public function adjust(AdjustStockInventoryRequest $request, string $id): JsonResponse
    {
        $this->authorizeWrite($request);

        $validated = $request->validated();
        $user = $request->user('sanctum');

        try {
            [$item, $movement] = DB::transaction(function () use ($id, $validated, $user) {
                $item = StockInventory::where('id', $id)->lockForUpdate()->firstOrFail();

                // 🧺 rotating: เปลี่ยนยอดผ่าน transfer เท่านั้น
                if ($item->isRotating()) {
                    throw new \InvalidArgumentException('รายการประเภทหมุนเวียนไม่สามารถปรับจำนวนโดยตรงได้ กรุณาใช้การย้ายสต๊อก (transfer)');
                }

                if (isset($validated['delta'])) {
                    $delta = (int) $validated['delta'];
                    $newQuantity = $item->quantity + $delta;
                } else {
                    $newQuantity = (int) $validated['quantity'];
                    $delta = $newQuantity - $item->quantity;
                }

                if ($newQuantity < 0) {
                    throw new \InvalidArgumentException('จำนวนสินค้าคงเหลือไม่สามารถติดลบได้');
                }

                $movement = $item->recordMovement(
                    delta: $delta,
                    reason: $validated['reason'],
                    housekeepingTaskId: $validated['housekeeping_task_id'] ?? null,
                    userId: $user?->id,
                    notes: $validated['notes'] ?? null
                );

                return [$item, $movement];
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ปรับปรุงจำนวนสต็อกสินค้าเรียบร้อยแล้ว',
            'data' => $item->fresh(),
            'stock' => $item->fresh(),
            'movement' => $movement,
        ]);
    }

    /**
     * 🧺 ย้ายผ้าระหว่างช่อง (rotating เท่านั้น · 03/12/26)
     *    - admin + staff: ทุก action · housekeeping: 4 action (ยกเว้น purchase → 403)
     *    - consumable / ต้นทางไม่พอ → 422 · transaction + lockForUpdate
     */
    public function transfer(TransferStockInventoryRequest $request, string $id): JsonResponse
    {
        $user = $request->user('sanctum');
        $validated = $request->validated();
        $action = $validated['action'];

        $allowedActions = match ($user?->role) {
            'admin', 'staff' => StockInventory::TRANSFER_ACTIONS,
            'housekeeping' => StockInventory::HOUSEKEEPING_TRANSFER_ACTIONS,
            default => [],
        };

        if (! in_array($action, $allowedActions, true)) {
            abort(403, 'คุณไม่มีสิทธิ์ดำเนินการย้ายสต๊อกประเภทนี้');
        }

        try {
            [$item, $movement] = DB::transaction(function () use ($id, $validated, $action, $user) {
                $item = StockInventory::where('id', $id)->lockForUpdate()->firstOrFail();

                $movement = $item->transfer(
                    action: $action,
                    qty: (int) $validated['qty'],
                    damagedQty: (int) ($validated['damaged_qty'] ?? 0),
                    from: $validated['from'] ?? null,
                    userId: $user?->id,
                    notes: $validated['notes'] ?? null
                );

                return [$item, $movement];
            });
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'ย้ายสต๊อกเรียบร้อยแล้ว',
            'data' => $item->fresh(),
            'stock' => $item->fresh(),
            'movement' => $movement,
        ]);
    }

    /**
     * 📊 สรุปยอด flow ผ้าหมุนเวียน (แถบ 1→5 บนหน้า /admin/stock · 03/12/26)
     *    - clean / in_room / laundry = ผลรวมของรายการ rotating ที่ยังไม่ถูกลบ (snapshot ปัจจุบัน)
     *    - received / purchased / cut_out = คิดจาก movement log ล้วนในช่วง days วันล่าสุด
     *      ไม่ join กับคลัง → นับ movement ของรายการที่ถูก soft delete ไปแล้วด้วย (เหตุการณ์ที่เกิดขึ้นจริง)
     *    - cut_out = −Σdelta ของ report_damaged + receive_laundry (delta ของ receive = −damaged_qty)
     */
    public function rotatingSummary(RotatingStockSummaryRequest $request): JsonResponse
    {
        $this->authorizeRead($request);

        $days = (int) ($request->validated()['days'] ?? 30);

        $rotating = StockInventory::where('kind', StockInventory::KIND_ROTATING);
        $since = Carbon::now()->subDays($days);
        $movements = StockMovement::where('created_at', '>=', $since);

        return response()->json([
            'status' => 'success',
            'data' => [
                'clean' => (int) (clone $rotating)->sum('qty_clean'),
                'in_room' => (int) (clone $rotating)->sum('qty_in_room'),
                'laundry' => (int) (clone $rotating)->sum('qty_laundry'),
                'days' => $days,
                'received' => (int) (clone $movements)
                    ->where('action', StockInventory::ACTION_RECEIVE_LAUNDRY)
                    ->sum('qty'),
                'purchased' => (int) (clone $movements)
                    ->where('action', StockInventory::ACTION_PURCHASE)
                    ->sum('qty'),
                'cut_out' => (int) abs((int) (clone $movements)
                    ->whereIn('action', [StockInventory::ACTION_REPORT_DAMAGED, StockInventory::ACTION_RECEIVE_LAUNDRY])
                    ->sum('delta')),
            ],
        ]);
    }

    /**
     * 🚦 เงื่อนไขสถานะ derived บนคอลัมน์ยอดฐาน (quantity หรือ qty_clean)
     */
    private function applyStatusCondition(Builder|\Illuminate\Database\Query\Builder $query, string $column, string $status): void
    {
        if ($status === 'out') {
            $query->where($column, '<=', 0);
        } elseif ($status === 'low') {
            $query->where($column, '>', 0)
                ->whereNotNull('reorder_point')
                ->whereColumn($column, '<=', 'reorder_point');
        } elseif ($status === 'ok') {
            $query->where($column, '>', 0)
                ->where(function ($q) use ($column) {
                    $q->whereNull('reorder_point')
                        ->orWhereColumn($column, '>', 'reorder_point');
                });
        }
    }

    /**
     * 📜 ประวัติการเคลื่อนไหวสต๊อกของรายการนี้
     *    (02/12/26) รับ filter ชุดเดียวกับ allMovements — ไม่ paginate (คง shape เดิม) + แนบ summary
     */
    public function movements(ListStockMovementsRequest $request, string $id): JsonResponse
    {
        $this->authorizeRead($request);

        $item = StockInventory::withTrashed()->findOrFail($id);
        $filters = $request->validated();

        $query = $this->applyMovementFilters($item->movements()->getQuery(), $filters);

        $summary = $this->movementSummary($query);

        $movements = $this->applyMovementSort($query->with(['user', 'housekeepingTask']), $filters)->get();

        return response()->json([
            'status' => 'success',
            'data' => $movements,
            'movements' => $movements,
            'summary' => $summary,
        ]);
    }

    /**
     * 📊 ประวัติการเคลื่อนไหวสต๊อกทุกรายการ — สำหรับ dashboard (02/12/26)
     *    filter: date_from/date_to · type in|out · reason · user_id · housekeeping_task_id
     *            · stock_inventory_id · category (ชื่อ) / category_id · search (ชื่อ/รหัสสินค้า/เหตุผล/หมายเหตุ)
     *    paginate (per_page default 20, max 100) + summary รวมทั้งชุดที่ผ่าน filter (ไม่ใช่แค่หน้านี้)
     *    รวม movement ของสินค้าที่ถูก soft delete ด้วย (audit trail)
     */
    public function allMovements(ListStockMovementsRequest $request): JsonResponse
    {
        $this->authorizeRead($request);

        $filters = $request->validated();

        $query = $this->applyMovementFilters(StockMovement::query(), $filters);

        if (! empty($filters['stock_inventory_id'])) {
            $query->where('stock_inventory_id', $filters['stock_inventory_id']);
        }

        if (! empty($filters['category_id']) || ! empty($filters['category'])) {
            $query->whereHas('stockInventory', fn ($q) => $q->inCategory(
                $filters['category_id'] ?? null,
                $filters['category'] ?? null
            ));
        }

        if (! empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function ($q) use ($search) {
                $q->where('reason', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('stockInventory', function ($sq) use ($search) {
                        $sq->where('item_name', 'like', "%{$search}%")
                            ->orWhere('item_code', 'like', "%{$search}%");
                    });
            });
        }

        $summary = $this->movementSummary($query);

        $page = $this->applyMovementSort(
            $query->with(['stockInventory', 'user', 'housekeepingTask']),
            $filters
        )->paginate((int) ($filters['per_page'] ?? 20));

        return response()->json([
            'status' => 'success',
            'data' => $page->items(),
            'movements' => $page->items(),
            'summary' => $summary,
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * 🔍 filter ร่วมของ movement log (ใช้ทั้ง per-item และ all)
     */
    private function applyMovementFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['date_from'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
        }

        if (! empty($filters['date_to'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['date_to'])->endOfDay());
        }

        if (($filters['type'] ?? null) === 'in') {
            $query->where('delta', '>', 0);
        } elseif (($filters['type'] ?? null) === 'out') {
            $query->where('delta', '<', 0);
        }

        if (! empty($filters['reason'])) {
            $query->where('reason', $filters['reason']);
        }

        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (! empty($filters['housekeeping_task_id'])) {
            $query->where('housekeeping_task_id', $filters['housekeeping_task_id']);
        }

        return $query;
    }

    /**
     * ↕️ เรียงตามเวลา (default ใหม่ → เก่า) · id เป็นตัวตัดสินเมื่อเวลาเท่ากัน
     */
    private function applyMovementSort(Builder $query, array $filters): Builder
    {
        $direction = ($filters['sort'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy('created_at', $direction)->orderBy('id', $direction);
    }

    /**
     * 🧮 สรุปยอดรับเข้า/เบิกออกของชุดที่ผ่าน filter (คำนวณใน DB — ไม่โหลด row)
     */
    private function movementSummary(Builder $query): array
    {
        $received = (int) (clone $query)->where('delta', '>', 0)->sum('delta');
        $issued = (int) abs((int) (clone $query)->where('delta', '<', 0)->sum('delta'));

        return [
            'count' => (clone $query)->count(),
            'received' => $received,
            'issued' => $issued,
            'net' => $received - $issued,
        ];
    }
}
