<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DiscountController extends Controller
{
    /**
     * 🎟️ Preview โค้ดส่วนลด (ไม่มี side-effect ไม่จับ slot)
     */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string',
            'check_in' => 'nullable|date',
            'check_out' => 'nullable|date|after:check_in',
        ]);

        $code = strtoupper(trim($request->code));
        $discount = Discount::where('code', $code)->first();

        if (! $discount) {
            return response()->json([
                'status' => 'error',
                'message' => "ไม่พบโค้ดส่วนลด {$code} ในระบบ",
            ], 422);
        }

        if (! $discount->is_active) {
            return response()->json([
                'status' => 'error',
                'message' => "โค้ด {$discount->code} ถูกปิดใช้งานแล้ว",
            ], 422);
        }

        $now = Carbon::now();
        if ($discount->usable_from && $now->lt($discount->usable_from)) {
            return response()->json([
                'status' => 'error',
                'message' => "โค้ด {$discount->code} ยังไม่ถึงช่วงเวลาใช้งาน (ใช้ได้ตั้งแต่ {$discount->usable_from->format('Y-m-d H:i')})",
            ], 422);
        }

        if ($discount->usable_until && $now->gt($discount->usable_until)) {
            return response()->json([
                'status' => 'error',
                'message' => "โค้ด {$discount->code} หมดเขตใช้งานแล้ว (ใช้ได้ถึง {$discount->usable_until->format('Y-m-d H:i')})",
            ], 422);
        }

        if ($request->filled('check_in') && $request->filled('check_out')) {
            $checkIn = Carbon::parse($request->check_in);
            $checkOut = Carbon::parse($request->check_out);

            if ($discount->stay_from !== null && $discount->stay_until !== null) {
                if ($checkIn->lt($discount->stay_from) || $checkOut->gt($discount->stay_until)) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "ช่วงเข้าพักไม่อยู่ในเขตของโค้ด (พักได้ {$discount->stay_from->format('Y-m-d')} ถึง {$discount->stay_until->format('Y-m-d')})",
                    ], 422);
                }
            }
        }

        $globalUsed = DiscountRedemption::where('discount_id', $discount->id)->count();
        $user = $request->user('sanctum');
        $userUsed = $user
            ? DiscountRedemption::where('discount_id', $discount->id)->where('user_id', $user->id)->count()
            : 0;

        $globalMax = $discount->max_uses;
        $perUserMax = $discount->max_uses_per_user;

        $globalRemaining = $globalMax !== null ? max(0, $globalMax - $globalUsed) : null;
        $perUserRemaining = $perUserMax !== null ? max(0, $perUserMax - $userUsed) : null;

        if ($globalMax !== null && $globalUsed >= $globalMax) {
            return response()->json([
                'status' => 'error',
                'message' => "โค้ด {$discount->code} ถูกใช้ครบโควตาแล้ว",
            ], 422);
        }

        if ($perUserMax !== null && $userUsed >= $perUserMax) {
            return response()->json([
                'status' => 'error',
                'message' => "คุณใช้โค้ด {$discount->code} ครบโควตาต่อคนแล้ว ({$perUserMax} ห้อง)",
            ], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'โค้ดใช้งานได้',
            'discount' => $discount,
            'quota' => [
                'global_used' => $globalUsed,
                'global_max' => $globalMax,
                'global_remaining' => $globalRemaining,
                'per_user_used' => $userUsed,
                'per_user_max' => $perUserMax,
                'per_user_remaining' => $perUserRemaining,
            ],
        ], 200);
    }

    /**
     * 👥 Admin: แสดงรายการส่วนลดทั้งหมด
     */
    public function index(Request $request): JsonResponse
    {
        $discounts = Discount::query()
            ->when($request->has('is_active'), function ($q) use ($request) {
                $isActive = filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                if ($isActive !== null) {
                    $q->where('is_active', $isActive);
                }
            })
            ->when($request->filled('code'), function ($q) use ($request) {
                $code = strtoupper(trim((string) $request->query('code')));
                $q->where('code', $code);
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = strtoupper(trim((string) $request->query('search')));
                $q->where('code', 'like', "%{$search}%");
            })
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'message' => 'ดึงข้อมูลโค้ดส่วนลดเรียบร้อยแล้ว',
            'discounts' => $discounts,
        ], 200);
    }

    /**
     * 👥 Admin: แสดงรายละเอียดโค้ดส่วนลด (ค้นหาด้วย Code Name หรือ UUID)
     */
    public function show(Request $request, string $code): JsonResponse
    {
        $code = trim($code);
        $discount = Str::isUuid($code)
            ? Discount::where('id', $code)->orWhere('code', strtoupper($code))->first()
            : Discount::where('code', strtoupper($code))->first();

        if (! $discount) {
            return response()->json([
                'status' => 'error',
                'message' => "ไม่พบโค้ดส่วนลด {$code}",
            ], 404);
        }

        $user = $request->user('sanctum');

        if ($user?->role === 'admin') {
            return response()->json([
                'status' => 'success',
                'message' => 'ดึงข้อมูลโค้ดส่วนลดเรียบร้อยแล้ว',
                'discount' => $discount,
            ], 200);
        }

        // Non-admin or guest: if inactive, return 404
        if (! $discount->is_active) {
            return response()->json([
                'status' => 'error',
                'message' => "ไม่พบโค้ดส่วนลด {$code}",
            ], 404);
        }

        $safeDiscount = [
            'id' => $discount->id,
            'code' => $discount->code,
            'type' => $discount->type,
            'value' => $discount->value,
            // 🎟️ (02/12/26) หน้าจองโชว์ได้ว่าประเภทห้องไหนใช้โค้ดได้/ได้ส่วนลดเท่าไร
            'room_type_ids' => $discount->room_type_ids,
            'room_type_values' => $discount->room_type_values,
            'start_date' => $discount->usable_from?->toISOString(),
            'end_date' => $discount->usable_until?->toISOString(),
            'usable_from' => $discount->usable_from,
            'usable_until' => $discount->usable_until,
            'stay_from' => $discount->stay_from,
            'stay_until' => $discount->stay_until,
        ];

        return response()->json([
            'status' => 'success',
            'message' => 'ดึงข้อมูลโค้ดส่วนลดเรียบร้อยแล้ว',
            'discount' => $safeDiscount,
        ], 200);
    }

    /**
     * 👥 Admin: สร้างโค้ดส่วนลดใหม่
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:50',
                function ($attribute, $value, $fail) {
                    // 🛡️ (27/08/26): เช็คซ้ำแบบ case-insensitive (mutator บังคับ UPPERCASE ตอนบันทึก)
                    //   DB unique rule จับไม่ได้ถ้า client ส่งต่าง case แล้วกลายเป็น QueryException 500
                    if (Discount::where('code', strtoupper(trim((string) $value)))->exists()) {
                        $fail('รหัสโค้ดส่วนลดนี้ถูกใช้แล้ว');
                    }
                },
            ],
            'type' => 'required|in:percent,fixed,set_room_price',
            ...$this->valueRules(fn () => $request->input('type')),
            'usable_from' => 'nullable|date',
            'usable_until' => 'nullable|date|after:usable_from',
            // 🛡️ (27/08/26): บังคับมาเป็นคู่เสมอ — isEligible() ตีความ half-set window เป็น "ไม่ eligible"
            'stay_from' => 'nullable|date|required_with:stay_until',
            'stay_until' => 'nullable|date|after_or_equal:stay_from|required_with:stay_from',
            'max_uses' => 'nullable|integer|min:1',
            'max_uses_per_user' => 'nullable|integer|min:1',
        ], $this->valueMessages());

        $validated = $this->resolveValueMode($validated, null);

        $discount = Discount::create($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'สร้างโค้ดส่วนลดเรียบร้อยแล้ว',
            'discount' => $discount->fresh(),
        ], 201);
    }

    /**
     * 👥 Admin: แก้ไขโค้ดส่วนลด
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $discount = Discount::findOrFail($id);

        $validated = $request->validate([
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                function ($attribute, $value, $fail) use ($discount) {
                    $newCode = strtoupper(trim((string) $value));
                    if ($newCode === $discount->code) {
                        return; // ส่งชื่อเดิมกลับมา = no-op อนุญาต
                    }

                    // 🛡️ (27/08/26): ห้าม rename ถ้ามี redemption ผูกอยู่ — bookings.discount_code เป็น
                    //   string snapshot reprice() จะหาโค้ดไม่เจอ → hold ค้างแต่ส่วนลดหาย (draft พัง)
                    if ($discount->redemptions()->exists()) {
                        $fail('ไม่สามารถเปลี่ยนรหัสโค้ดได้ เนื่องจากมีการจองที่ถือสิทธิ์โค้ดนี้อยู่ (ใช้ PATCH /discounts/{id}/toggle เพื่อปิดใช้งานแทน)');
                    }

                    // 🛡️ เช็คซ้ำแบบ case-insensitive (DB unique rule จับต่าง case ไม่ได้)
                    if (Discount::where('code', $newCode)->where('id', '!=', $discount->id)->exists()) {
                        $fail('รหัสโค้ดส่วนลดนี้ถูกใช้แล้ว');
                    }
                },
            ],
            'type' => 'sometimes|required|in:percent,fixed,set_room_price',
            ...$this->valueRules(fn () => $request->input('type', $discount->type)),
            'usable_from' => 'nullable|date',
            'usable_until' => 'nullable|date|after:usable_from',
            // 🛡️ (27/08/26): บังคับมาเป็นคู่เสมอ — isEligible() ตีความ half-set window เป็น "ไม่ eligible"
            'stay_from' => 'nullable|date|required_with:stay_until',
            'stay_until' => 'nullable|date|after_or_equal:stay_from|required_with:stay_from',
            'max_uses' => 'nullable|integer|min:1',
            'max_uses_per_user' => 'nullable|integer|min:1',
        ], $this->valueMessages());

        $validated = $this->resolveValueMode($validated, $discount);

        $discount->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'แก้ไขโค้ดส่วนลดเรียบร้อยแล้ว',
            'discount' => $discount->fresh(),
        ], 200);
    }

    /**
     * 🎟️ (02/12/26) rules ของค่าส่วนลด — ใช้ร่วม store/update
     *    `value` (แบบ A) และ `room_type_values.*.value` (แบบ B) ใช้ช่วงค่าตาม type เดียวกัน
     *
     * @param  \Closure(): ?string  $typeResolver  type ที่มีผลหลังบันทึก (update = ส่งมาใหม่ หรือของเดิม)
     */
    private function valueRules(\Closure $typeResolver): array
    {
        $range = function ($attribute, $value, $fail) use ($typeResolver) {
            if (! is_numeric($value)) {
                return; // ให้ rule integer รายงานเอง
            }
            $type = $typeResolver();
            $value = (int) $value;
            if ($type === 'percent' && ($value < 1 || $value > 100)) {
                $fail('สำหรับประเภท percent ค่าส่วนลดต้องอยู่ระหว่าง 1 ถึง 100');
            }
            // 🎟️ (30/11/26 owner): fixed มูลค่า 0 = โค้ดที่ไม่ลดอะไรเลย → ต้อง ≥ 1 บาท
            //    (set_room_price ยังรับ 0 ได้ — ราคาห้อง 0 บาท/คืนมีความหมาย)
            if ($type === 'fixed' && $value < 1) {
                $fail('สำหรับประเภท fixed ค่าส่วนลดต้องอย่างน้อย 1 บาท');
            }
        };

        return [
            'value' => ['nullable', 'integer', 'min:0', $range],
            'room_type_ids' => 'nullable|array',
            'room_type_ids.*' => 'uuid|exists:room_types,id|distinct',
            'room_type_values' => 'nullable|array|min:1',
            'room_type_values.*' => 'required|array',
            'room_type_values.*.room_type_id' => 'required|uuid|distinct:ignore_case|exists:room_types,id',
            'room_type_values.*.value' => ['required', 'integer', 'min:0', $range],
        ];
    }

    private function valueMessages(): array
    {
        return [
            'room_type_values.min' => 'ต้องระบุอย่างน้อย 1 ประเภทห้อง',
        ];
    }

    /**
     * 🎟️ (02/12/26) ตัดสินแบบของโค้ดหลังบันทึก — แบบ A (`value` ค่าเดียว) หรือ แบบ B (`room_type_values`)
     *
     *    - ส่ง room_type_values → แบบ B: value = null · room_type_ids derive จาก map (ห้ามส่ง value/room_type_ids มาด้วย)
     *    - ส่ง value → แบบ A: room_type_values = null · room_type_ids คงเดิมเว้นแต่ส่งมาใหม่
     *    - ไม่ส่งทั้งคู่ (update) → คงแบบเดิม · แบบ B ห้ามส่ง room_type_ids ลอย ๆ
     *    - ส่ง type (update) → ต้องส่ง value หรือ room_type_values มาด้วย เพราะความหมายของค่าเปลี่ยนตาม type
     *
     * @throws ValidationException
     */
    private function resolveValueMode(array $validated, ?Discount $current): array
    {
        $newValues = $validated['room_type_values'] ?? null;
        $newValue = $validated['value'] ?? null;
        $sendsIds = ($validated['room_type_ids'] ?? null) !== null;

        if ($newValues !== null && $newValue !== null) {
            throw ValidationException::withMessages([
                'room_type_values' => 'ไม่สามารถส่ง value พร้อมกับ room_type_values ได้',
            ]);
        }

        if ($current !== null && array_key_exists('type', $validated) && $newValues === null && $newValue === null) {
            throw ValidationException::withMessages([
                'value' => 'เปลี่ยนประเภทส่วนลดต้องส่ง value หรือ room_type_values มาพร้อมกันเสมอ',
            ]);
        }

        if ($newValues !== null) {
            if ($sendsIds) {
                throw ValidationException::withMessages([
                    'room_type_ids' => 'ไม่สามารถส่ง room_type_ids พร้อมกับ room_type_values ได้',
                ]);
            }

            $rows = array_map(fn ($row) => [
                'room_type_id' => strtolower((string) $row['room_type_id']),
                'value' => (int) $row['value'],
            ], array_values($newValues));

            $validated['room_type_values'] = $rows;
            $validated['room_type_ids'] = array_column($rows, 'room_type_id');
            $validated['value'] = null;

            return $validated;
        }

        if ($newValue !== null) {
            $validated['room_type_values'] = null;

            return $validated;
        }

        // ไม่ได้ส่งค่าใหม่ทั้งคู่ — สถานะสุดท้าย = ของเดิม เว้นแต่ส่ง null มาล้าง
        $finalValues = array_key_exists('room_type_values', $validated) ? null : $current?->room_type_values;
        $finalValue = array_key_exists('value', $validated) ? null : $current?->value;

        if ($finalValues === null && $finalValue === null) {
            throw ValidationException::withMessages([
                'value' => 'ต้องระบุ value หรือ room_type_values อย่างใดอย่างหนึ่ง',
            ]);
        }

        if ($finalValues !== null && array_key_exists('room_type_ids', $validated)) {
            throw ValidationException::withMessages([
                'room_type_ids' => 'โค้ดที่กำหนดค่าแยกตามประเภทห้อง ให้แก้ประเภทห้องผ่าน room_type_values',
            ]);
        }

        return $validated;
    }

    /**
     * 👥 Admin: เปิด/ปิดการใช้งานโค้ดส่วนลด
     */
    public function toggleActive(Request $request, string $id): JsonResponse
    {
        $discount = Discount::findOrFail($id);
        $discount->update(['is_active' => ! $discount->is_active]);

        return response()->json([
            'status' => 'success',
            'message' => 'เปลี่ยนสถานะโค้ดส่วนลดเรียบร้อยแล้ว',
            'discount' => $discount->fresh(),
        ], 200);
    }
}
