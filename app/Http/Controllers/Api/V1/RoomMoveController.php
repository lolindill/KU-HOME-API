<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\DiscountRedemption;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\RoomStatePeriod;
use App\Models\RoomType;
use App\Models\StatusChangeLog;
use App\Services\Addon\ExtraBedPool;
use App\Services\Discount\DiscountService;
use App\Support\BookingRule;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoomMoveController extends Controller
{
    // 🚪 2.5 Change Room (In-stay room move, BR-level) — 2026-11-04
    //    ย้ายห้องจริง (room_id) หลัง check-in ได้ · เปลี่ยน room_type_id ได้เมื่อ type ใหม่แพงกว่า
    //    เท่านั้น (upgrade-only) · ห้องเก่า → dirty + งานแม่บ้าน 'checkout'
    //    🚪 (2026-11-09): ① รับ BR confirmed (มีเลขห้องผูกไว้) — บิล paid/confirmed ย้ายล่วงหน้าได้
    //    โดยไม่แตะสถานะห้องทั้งสองฝั่ง · ② ห้องปลายทางรับ dirty — in-stay: เปิด task 'daily'
    //    ให้ห้องใหม่ก่อน transition → occupied · BR confirmed: คง dirty + task 'daily' รอเก็บ
    //    · ห้องเก่า in-stay เดิม checkout_makeup → เปลี่ยนเป็น dirty (มติ owner)
    public function changeRoom(Request $request, $bookingId, $bookingRoomId)
    {
        // 🌟 Defense-in-depth: ตรวจ role ใน controller ด้วย ไม่พึ่ง middleware อย่างเดียว
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'staff'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'ต้องเป็นแอดมินหรือเจ้าหน้าที่เท่านั้นถึงจะย้ายห้องได้',
            ], 403);
        }

        $validated = $request->validate([
            'room_id' => 'required|uuid|exists:rooms,id',
            'notes' => 'nullable|string|max:255',
            'price_per_night' => 'nullable|integer|min:0',
            'apply_new_rate' => 'nullable|boolean',
        ], [
            'apply_new_rate.boolean' => 'สถานะการคิดเรทห้องใหม่ (apply_new_rate) ต้องเป็น true หรือ false',
        ]);

        try {
            DB::beginTransaction();

            $booking = Booking::findOrFail($bookingId);

            // 🔒 BR ต้องอยู่ใต้ booking นี้จริง (ของ booking อื่น = 404)
            $bookingRoom = $booking->bookingRooms()->where('id', $bookingRoomId)->firstOrFail();

            // 🛡️ Guard: BR ต้อง checked_in หรือ confirmed หรือ draft (ที่มีเลขห้องผูกไว้แล้ว — tier-endpoints-v2 มติ v2 ข้อ 7)
            if (! in_array($bookingRoom->status, ['draft', 'confirmed', 'checked_in'], true)) {
                throw new \Exception(
                    "ย้ายห้องได้เฉพาะห้องที่มีเลขห้องแล้ว (สถานะ draft หรือ confirmed ก่อนเช็คอิน หรือ checked_in ที่เข้าพักแล้ว) เท่านั้น ห้องนี้สถานะ '{$bookingRoom->status}'",
                    422
                );
            }

            // 🛡️ Guard: booking ตามสถานะ BR — BR checked_in มาจาก flow check-in (บิล confirmed) เสมอ
            //    (2026-11-09): BR confirmed ยังไม่เข้าพัก → บิล paid หรือ confirmed ก็ย้ายได้
            $isInStay = $bookingRoom->status === 'checked_in';
            $allowedBookingStatuses = $isInStay ? ['confirmed'] : ['paid', 'confirmed'];
            if (! in_array($booking->status, $allowedBookingStatuses)) {
                throw new \Exception(
                    'ย้ายห้องได้เฉพาะรายการจองสถานะ \''.implode('\' หรือ \'', $allowedBookingStatuses).
                    "' เท่านั้น สถานะปัจจุบันคือ '{$booking->status}'",
                    422
                );
            }

            if (! $bookingRoom->room_id) {
                throw new \Exception('ห้องนี้ยังไม่มีเลขห้องจริงที่จัดไว้ จึงไม่มีห้องให้ย้ายออก', 422);
            }

            if ((string) $validated['room_id'] === (string) $bookingRoom->room_id) {
                throw new \Exception('แขกอยู่ห้องนี้อยู่แล้ว กรุณาระบุห้องใหม่ที่ต่างจากเดิม', 422);
            }

            // 🌟 lock ทั้งบิล + ห้องเก่า + ห้องใหม่ แล้ว re-check กัน race กับ check-in/check-out พร้อมกัน
            $locked = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $allowedBookingStatuses)) {
                throw new \Exception(
                    'ย้ายห้องได้เฉพาะรายการจองสถานะ \''.implode('\' หรือ \'', $allowedBookingStatuses).
                    "' เท่านั้น สถานะปัจจุบันคือ '{$locked->status}'",
                    422
                );
            }

            $oldRoom = Room::lockForUpdate()->findOrFail($bookingRoom->room_id);
            $newRoom = Room::with('roomType')->lockForUpdate()->findOrFail($validated['room_id']);

            // 🛡️ ห้องใหม่ต้องพร้อมรับแขก — transition → occupied ถูกกฎ state machine เสมอ
            //    (2026-11-09): รับ dirty ด้วย — แขกยอมเข้าห้องที่ยังไม่เก็บ (occupied รับ dirty แล้ว)
            //    (2026-11-26): เช็คเฉพาะ in-stay — pre-checkin move (BR draft/confirmed) เป็น re-point
            //    ล้วนไม่แตะห้องกายภาพ สถานะบอร์ด "วันนี้" ไม่เกี่ยวกับช่วงพักในอนาคต (เช่นห้องที่วันนี้
            //    occupied แต่แขกออกก่อนวันเข้าพัก) — กันซ้อนด้วย overlap guard + maintenance period
            //    ข้างล่างแทน · ความพร้อมห้องจริงถูกตรวจอีกครั้งตอนเช็คอิน (transitionStatusTo occupied)
            if ($isInStay && ! in_array($newRoom->status, ['available', 'prep_checkin', 'dirty'])) {
                throw new \Exception(
                    "ห้องหมายเลข {$newRoom->room_number} ไม่พร้อมให้เข้าพัก (สถานะ: {$newRoom->status}) กรุณาเลือกห้องอื่น",
                    422
                );
            }

            // 🗓️ (24/09/26) room-state-periods: maintenance period ทับช่วงพักของ BR → reject
            //    (reserved period ไม่บล็อก — ตามธรรมเนียม check-in ของ admin/staff)
            if (RoomStatePeriod::where('room_id', $newRoom->id)
                ->overlapping($bookingRoom->check_in, $bookingRoom->check_out, RoomStatePeriod::KIND_MAINTENANCE)
                ->exists()) {
                throw new \Exception(
                    "ห้อง {$newRoom->room_number} อยู่ในช่วงซ่อมแซม (maintenance period) ทับช่วงเข้าพัก ".
                    "({$bookingRoom->check_in->toDateString()} – {$bookingRoom->check_out->toDateString()}) ".
                    'ไม่สามารถย้ายเข้าได้',
                    422
                );
            }

            // ⏱️ overlap guard — ห้ามย้ายทับห้องที่มี BR อื่น (holdingSlot) ยึดช่วงเดียวกัน
            //    (pattern เดียวกับ check-in assigned_rooms — ตัดตัวเองออก)
            $overlap = $newRoom->bookingRooms()
                ->where('booking_rooms.id', '!=', $bookingRoom->id)
                ->holdingSlot()
                ->where('check_in', '<', $bookingRoom->check_out)
                ->where('check_out', '>', $bookingRoom->check_in)
                ->exists();
            if ($overlap) {
                throw new \Exception(
                    "ห้องหมายเลข {$newRoom->room_number} มีการจองอื่นทับช่วงเข้าพัก ".
                    "({$bookingRoom->check_in->toDateString()} – {$bookingRoom->check_out->toDateString()}) ".
                    'ไม่สามารถย้ายเข้าได้ กรุณาเลือกห้องอื่น',
                    422
                );
            }

            $newRoomType = $newRoom->roomType;
            $oldRoomType = RoomType::findOrFail($bookingRoom->room_type_id);
            $typeChanged = (string) $newRoom->room_type_id !== (string) $bookingRoom->room_type_id;
            $previousTotal = (int) $locked->total_amount;
            $previousRoomAmount = (int) $bookingRoom->room_amount;

            // 👥 guests cap — จำนวนแขกเดิมต้องไม่เกิน max_guests ของ type ใหม่
            $guests = $bookingRoom->guests;
            if (! empty($guests) && is_array($guests) && $newRoomType && count($guests) > $newRoomType->max_guests) {
                throw new \Exception(
                    'ผู้เข้าพัก '.count($guests).' คนเกินจำนวนสูงสุด '.$newRoomType->max_guests.' คนของห้องประเภทนี้',
                    422
                );
            }

            // 🛡️ (2026-12-17) type-capacity guard — ย้ายข้ามประเภทต้องเหลือที่ว่างระดับประเภททุกคืน
            //    เดิมตรวจแค่ห้องกายภาพ → ย้ายเข้าห้องที่ว่างจริง แต่ประเภทนั้นถูก BR ที่ยังไม่มีเลขห้อง
            //    จองเต็มแล้ว = overbooking (assign-rooms จัดห้องไม่ลงภายหลัง) · ย้ายในประเภทเดิมไม่ตรวจ
            //    (จำนวน BR ต่อประเภทไม่เปลี่ยน — กันประเภทที่ล้นอยู่แล้วบล็อกการย้ายหนีห้องเสีย)
            if ($typeChanged) {
                $this->assertTypeCapacityForMove($bookingRoom, $newRoom);
            }

            // 🚪 Commit การย้าย — BR คงสถานะเดิม (สถานะไม่เปลี่ยน จึงไม่ผ่าน transitionStatus)
            $bookingRoom->update([
                'room_id' => $newRoom->id,
                'room_type_id' => $newRoom->room_type_id,
            ]);

            // 🧹 ห้องเก่า (in-stay) → dirty + งานแม่บ้าน task_type 'checkout' — แขกย้ายออก = ห้องต้องเก็บ
            //    duplicate-guard: ถ้ามี active task อยู่แล้วไม่สร้างซ้ำ (Fix S-B2 pattern)
            //    (2026-11-09): เดิม checkout_makeup → เปลี่ยนเป็น dirty (owner มติ) · เฉพาะ
            //    in-stay เท่านั้น — BR confirmed แขกยังไม่เคยเข้าพัก = ไม่มี checkout
            //    → ปล่อยห้องเก่าคงสถานะเดิม ไม่เปิดงานแม่บ้าน (tier-endpoints-v2 มติ v2 ข้อ 4)
            $housekeepingTaskId = null;
            $newRoomHousekeepingTaskId = null;
            if ($isInStay) {
                $oldRoom->transitionStatusTo('dirty', $user->id);
                $activeExists = HousekeepingTask::where('room_id', $oldRoom->id)
                    ->whereIn('status', HousekeepingTask::ACTIVE_STATUSES) // 🪪 รวม pending_verification/rejected — งานยังไม่ปิดจริง
                    ->exists();

                if (! $activeExists) {
                    $task = HousekeepingTask::create([
                        'id' => Str::uuid(),
                        'room_id' => $oldRoom->id,
                        'task_type' => 'checkout',
                        'status' => 'unassigned',
                        'notes' => $validated['notes'] ?? ('Auto-generated from room change ('.$oldRoom->room_number.' → '.$newRoom->room_number.')'),
                    ]);
                    $housekeepingTaskId = $task->id;
                }

                // 🧹 ห้องปลายทาง dirty → เปิด task 'daily' ให้แม่บ้านก่อน transition (มติ 2026-11-09
                //    "call housekeeping task first") · ห้อง available/prep_checkin ไม่ต้อง
                if ($newRoom->status === 'dirty') {
                    $newRoomTaskExists = HousekeepingTask::where('room_id', $newRoom->id)
                        ->whereIn('status', HousekeepingTask::ACTIVE_STATUSES) // 🪪 รวม pending_verification/rejected — งานยังไม่ปิดจริง
                        ->exists();
                    if (! $newRoomTaskExists) {
                        $newRoomTask = HousekeepingTask::create([
                            'id' => Str::uuid(),
                            'room_id' => $newRoom->id,
                            'task_type' => 'daily',
                            'status' => 'unassigned',
                            'notes' => 'Auto: guest moved into dirty room ('.$oldRoom->room_number.' → '.$newRoom->room_number.') — cleaning required',
                        ]);
                        $newRoomHousekeepingTaskId = $newRoomTask->id;
                    }
                }

                // 🌟 ห้องใหม่ → occupied (dirty ผ่าน — machine รับ dirty→occupied แล้ว 2026-11-09)
                $newRoom->transitionStatusTo('occupied', $user->id);
            }

            // 💰 Reprice ทั้งบิล (full-stay) — (2026-11-16): default คงราคาห้องเดิมทั้งขาขึ้น/ลง
            //    ต้องส่ง apply_new_rate=true เพื่อคิดเรทห้องใหม่ หรือส่ง manual price_per_night เอง
            $hasManualPrice = isset($validated['price_per_night']) && $validated['price_per_night'] !== null;
            $applyNewRate = filter_var($validated['apply_new_rate'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $nights = (int) Carbon::parse($bookingRoom->check_in)->startOfDay()
                ->diffInDays(Carbon::parse($bookingRoom->check_out)->startOfDay()) ?: 1;
            $roomAmountOverrides = [];
            if ($hasManualPrice) {
                $manualRate = (int) $validated['price_per_night'];
                $roomAmountOverrides[$bookingRoom->id] = $manualRate * $nights;
            } elseif (! $applyNewRate) {
                foreach ($locked->fresh()->bookingRooms as $r) {
                    $roomAmountOverrides[$r->id] = (string) $r->id === (string) $bookingRoom->id
                        ? $previousRoomAmount
                        : (int) $r->room_amount;
                }
            }
            app(DiscountService::class)->reprice($locked, $roomAmountOverrides);

            $newTotal = (int) $locked->fresh()->total_amount;
            $paidAmount = $locked->paid_amount;

            // 🚪 tier-endpoints-v2 (มติ v2 ข้อ 1): ตัด ledger-guard 422 ออก, recompute is_paid ตามนิยาม
            $locked->fresh()->syncIsPaid();

            // 📝 Audit — note row ของ BR (from=to=สถานะ BR เดิม · note เล่าการย้าย)
            //    (tier-endpoints-v2: บันทึก pre-checkin move สำหรับ BR confirmed, บันทึก direction + ราคาเดิม→ใหม่)
            $keptOriginalRate = $typeChanged && ! $hasManualPrice && ! $applyNewRate;
            $direction = match (true) {
                $newTotal > $previousTotal => 'upgrade',
                $newTotal < $previousTotal => 'downgrade',
                $keptOriginalRate => 'keep-price',
                default => 'same-tier',
            };
            $movePrefix = $isInStay ? 'ย้ายห้อง' : 'ย้ายห้องก่อนเช็คอิน (pre-checkin move)';
            $noteParts = ["{$movePrefix} {$oldRoom->room_number} → {$newRoom->room_number}"];
            if ($typeChanged) {
                $noteParts[] = "{$direction} type {$oldRoomType->name_en} → {$newRoomType->name_en}";
            }
            if ($hasManualPrice) {
                $noteParts[] = "manual rate {$validated['price_per_night']} บาท/คืน";
            } elseif ($keptOriginalRate) {
                $noteParts[] = 'คงราคาเดิม (apply_new_rate=false)';
            }
            if ($newTotal !== $previousTotal) {
                $noteParts[] = "price {$previousTotal} → {$newTotal} บาท";
            }

            StatusChangeLog::create([
                'entity_type' => 'booking_room',
                'entity_id' => $bookingRoom->id,
                'from_status' => $bookingRoom->status,
                'to_status' => $bookingRoom->status,
                'role' => $user->role,
                'causer_id' => $user->id,
                'note' => implode(' · ', $noteParts),
            ]);

            DB::commit();

            $typeChangeMessage = '';
            if ($typeChanged) {
                if ($newTotal > $previousTotal) {
                    $typeChangeMessage = ' อัปเกรดประเภทห้องเป็น '.$newRoomType->name_en.' — ส่วนต่างเข้ายอดค้างชำระ เก็บต่อผ่าน front-desk ได้';
                } elseif ($newTotal < $previousTotal) {
                    $typeChangeMessage = ' ปรับลดประเภทห้องเป็น '.$newRoomType->name_en.' — ยอดรวมปรับลดตามส่วนต่าง';
                } else {
                    $typeChangeMessage = ' เปลี่ยนประเภทห้องเป็น '.$newRoomType->name_en.' เรียบร้อยแล้ว (คงราคาเดิม)';
                }
            }

            return response()->json([
                'status' => 'success',
                'message' => 'ย้ายห้องเรียบร้อยแล้ว ('.$oldRoom->room_number.' → '.$newRoom->room_number.')'.$typeChangeMessage,
                'booking_id' => $booking->id,
                'booking_room_id' => $bookingRoom->id,
                'old_room_number' => $oldRoom->room_number,
                'new_room_number' => $newRoom->room_number,
                'room_type_changed' => $typeChanged,
                'old_room_type' => $oldRoomType->name_en,
                'new_room_type' => $newRoomType->name_en,
                'previous_total_amount' => $previousTotal,
                'total_amount' => $newTotal,
                'surcharge_amount' => $newTotal - $previousTotal,
                'paid_amount' => $paidAmount,
                'outstanding_amount' => $locked->fresh()->outstanding_amount,
                'housekeeping_task_id' => $housekeepingTaskId,
                'new_room_housekeeping_task_id' => $newRoomHousekeepingTaskId,
            ], 200);

        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            $modelName = class_basename($e->getModel());

            return response()->json([
                'status' => 'error',
                'message' => "ไม่พบข้อมูล {$modelName} ที่ระบุในระบบ",
            ], 404);

        } catch (\Exception $e) {
            return $this->handleCatch('Change-room', $e);
        }
    }

    /**
     * 🔎 Available rooms for manual move (2026-12-17) — เลขห้องที่ว่าง "ตลอดทั้งช่วง" [check_in, check_out)
     *    ทุกประเภทห้อง (ไม่กรอง room type) — ใช้ประกอบการตัดสินใจของ admin/staff ก่อนยิง change-room
     *
     *    นิยาม "ว่าง" = ชุดเดียวกับ guard ของ changeRoom เป๊ะ (ห้องที่โผล่ในรายการ = ผ่าน overlap
     *    + maintenance guard ของ change-room สำหรับช่วงเดียวกัน):
     *      ① ไม่มี BR ใดใน holdingSlot() ผูก room_id นี้ทับช่วง (half-open เดียวกับทุก availability)
     *      ② ไม่ติด maintenance period ทับช่วง
     *      · reserved period ไม่บล็อก (ธรรมเนียม check-in/change-room ของ admin/staff) — ติดธง
     *        is_reserved + แนบช่วงให้เห็นแทน
     *    · check_in ย้อนอดีตได้ — การย้ายกลางพัก (BR checked_in) guard ของ change-room ตรวจทั้งช่วงพัก
     *      รวมคืนที่ผ่านไปแล้ว frontend จึงควรส่งวันที่ของ BR ตรง ๆ
     *    · ไม่ตรวจสถานะบอร์ด — คืน `status` ให้ frontend ตัดสินเอง (change-room กลางพักรับเฉพาะ
     *      available|prep_checkin|dirty · ก่อนเช็คอินไม่ตรวจ)
     *    · ไม่ตรวจ capacity ระดับประเภทห้อง (ไม่รู้ประเภทต้นทาง) — change-room ข้ามประเภทตรวจเองผ่าน
     *      assertTypeCapacityForMove() (17/12/26) → ห้องในรายการอาจโดน 422 ถ้าประเภทปลายทางเต็ม
     *    · read-only ล้วน ไม่ lock ไม่ถือ slot — ผลเป็น snapshot ตอน query, change-room ตรวจซ้ำตอน commit
     */
    public function availableRooms(Request $request): JsonResponse
    {
        // 🌟 Defense-in-depth: ตรวจ role ใน controller ด้วย ไม่พึ่ง middleware อย่างเดียว
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'staff'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'ต้องเป็นแอดมินหรือเจ้าหน้าที่เท่านั้นถึงจะดูรายการห้องว่างสำหรับย้ายห้องได้',
            ], 403);
        }

        $validated = $request->validate([
            'check_in' => 'required|date',
            'check_out' => 'required|date|after:check_in',
        ]);

        $checkIn = Carbon::parse($validated['check_in'])->startOfDay();
        $checkOut = Carbon::parse($validated['check_out'])->startOfDay();
        $nights = (int) $checkIn->diffInDays($checkOut);

        // 🌟 DoS guard: เพดาน 366 คืน (ระดับเดียวกับ calendar endpoints)
        if ($nights > 366) {
            return response()->json([
                'status' => 'error',
                'message' => 'ช่วงวันที่ต้องไม่เกิน 366 คืน',
            ], 422);
        }

        $rooms = Room::query()
            ->with([
                'roomType:id,name_en,name_th,max_guests',
                // 🏨 reserved period ที่ทับช่วง — ไม่บล็อกการย้าย แต่ต้องโชว์ให้ admin เห็น
                'periods' => fn ($q) => $q->overlapping($checkIn, $checkOut, RoomStatePeriod::KIND_RESERVED)
                    ->orderBy('start_date'),
            ])
            // ② maintenance period absolute — shared scope เดียวกับ availability ทุก endpoint
            ->freeOfPeriod($checkIn, $checkOut, RoomStatePeriod::KIND_MAINTENANCE)
            // ① ไม่มี BR ที่ยึด slot ผูกห้องนี้ทับช่วง (holdingSlot — ห้ามเขียนเงื่อนไขสถานะเอง)
            ->whereDoesntHave('bookingRooms', fn ($q) => $q->holdingSlot()
                ->where('check_in', '<', $checkOut)
                ->where('check_out', '>', $checkIn))
            ->orderBy('room_number')
            ->get()
            ->map(fn (Room $room) => [
                'id' => $room->id,
                'room_number' => $room->room_number,
                'floor' => $room->floor,
                'bed_type' => $room->bed_type,
                'room_type_id' => $room->room_type_id,
                'room_type_name_en' => $room->roomType->name_en ?? null,
                'room_type_name_th' => $room->roomType->name_th ?? null,
                'max_guests' => $room->roomType->max_guests ?? null,
                // สถานะบอร์ด "วันนี้" — ไม่ใช่ความว่างของช่วง (ดู docblock)
                'status' => $room->status,
                'is_reserved' => $room->periods->isNotEmpty(),
                'reserved_periods' => $room->periods->map(fn (RoomStatePeriod $period) => [
                    'id' => $period->id,
                    'start_date' => $period->start_date->toDateString(),
                    'end_date' => $period->end_date?->toDateString(),
                ])->values()->all(),
            ])
            ->values();

        return response()->json([
            'status' => 'success',
            'message' => 'ดึงรายการห้องที่ว่างตลอดช่วงวันที่เรียบร้อยแล้ว',
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkOut->toDateString(),
            'nights' => $nights,
            'total_rooms' => $rooms->count(),
            'rooms' => $rooms,
        ]);
    }

    /**
     * 🔀 Mid-stay split-upgrade (2026-11-11 — wayfinder/mid-stay-split-upgrade)
     * แบ่ง booking_room ของบิลที่ยังไม่ปิด ออกเป็น 2 ช่วง:
     * BR-1: ตัด check_out สั้นลงถึง split_date (สัญญาสัดส่วน intdiv)
     * BR-2: ใหม่ช่วงครึ่งหลัง tier เดิม (same-tier, v2) · ✂️ v3 (04/12/26): default ใช้ห้องเดียวกับ BR-1
     *       — เปลี่ยน tier ครึ่งหลังทำต่อด้วย change-room บน BR-2 · check-in/out ห้องเดิมใช้กฎ "พักต่อเนื่อง"
     *       (BookingRoom::continuationSuccessor()/continuationPredecessor())
     */
    public function splitUpgrade(Request $request, $bookingId, $bookingRoomId): JsonResponse
    {
        // 🌟 Defense-in-depth: ตรวจ role ใน controller ด้วย ไม่พึ่ง middleware อย่างเดียว (pattern :157-164)
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'staff'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'ต้องเป็นแอดมินหรือเจ้าหน้าที่เท่านั้นถึงจะดำเนินการได้',
            ], 403);
        }

        // 🌟 1. Load + scope: บิลจาก bookingId, BR จากบิลนั้นเท่านั้น (404 ข้ามบิล — pattern :175-176)
        $booking = Booking::findOrFail($bookingId);
        $bookingRoom = $booking->bookingRooms()->where('id', $bookingRoomId)->firstOrFail();

        // 🚪 tier-endpoints-v2 (มติ v2 ข้อ 5): ตรวจสอบพารามิเตอร์ที่ตัดออกก่อน validate อื่นทั้งหมด
        if ($request->has('room_type_id') || $request->has('price_per_night')) {
            return response()->json([
                'status' => 'error',
                'message' => 'การแบ่งช่วงพักเป็นแบบประเภทห้องเดิม (same-tier) เท่านั้น ไม่รองรับ room_type_id หรือ price_per_night แล้ว — หากต้องการเปลี่ยนประเภทห้อง กรุณาใช้ PUT โหมด 2 หรือ change-room แทน',
            ], 422);
        }

        $validated = $request->validate([
            'split_date' => 'required|date',
            'room_id' => 'nullable|uuid|exists:rooms,id',
            'notes' => 'nullable|string|max:255',
        ]);

        try {
            DB::beginTransaction();

            // 🌟 Lock ทั้งบิล + ห้องเก่า (ถ้ามี) + ห้องใหม่ (ถ้ามี) แบบ changeRoom :389-399
            $locked = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();

            // Container gate: container ต้อง confirmed|draft (มติ #1 รอบสอง)
            if (! in_array($locked->status, ['confirmed', 'draft'], true)) {
                throw new \Exception(
                    "ไม่สามารถแบ่งห้องพักได้ รายการจองต้องอยู่ในสถานะ confirmed หรือ draft เท่านั้น (สถานะปัจจุบันคือ '{$locked->status}')",
                    422
                );
            }

            // BR status gate: ภายใต้บิล confirmed = checked_in|confirmed · ภายใต้บิล draft = draft
            if ($locked->status === 'confirmed') {
                if (! in_array($bookingRoom->status, ['checked_in', 'confirmed'], true)) {
                    throw new \Exception(
                        "ไม่สามารถแบ่งห้องพักได้ ภายใต้รายการจองที่ยืนยันแล้ว ห้องพักต้องมีสถานะ checked_in หรือ confirmed เท่านั้น (สถานะปัจจุบันคือ '{$bookingRoom->status}')",
                        422
                    );
                }
            } else { // draft
                if ($bookingRoom->status !== 'draft') {
                    throw new \Exception(
                        "ไม่สามารถแบ่งห้องพักได้ ภายใต้รายการจองร่าง ห้องพักต้องมีสถานะ draft เท่านั้น (สถานะปัจจุบันคือ '{$bookingRoom->status}')",
                        422
                    );
                }
            }

            // 🌟 2. บล็อก v1 (มติ #6): บิลมี discount_code หรือ discount_redemptions (held/used) ใดๆ → 422
            $hasDiscount = ! empty($locked->discount_code)
                || DiscountRedemption::whereIn('booking_room_id', $locked->bookingRooms()->pluck('id'))->exists();
            if ($hasDiscount) {
                throw new \Exception(
                    'รายการจองนี้มีส่วนลด ระบบยังไม่รองรับการแบ่งห้องพักสำหรับรายการจองที่มีส่วนลดในเวอร์ชันนี้',
                    422
                );
            }

            // 🌟 3. Validate split_date (มติ #2 รอบสอง):
            // ต้องอยู่ใน (check_in, check_out) เคร่งครัด ครึ่งละ ≥ 1 คืน + ≥ วันนี้ (ห้ามย้อนหลัง)
            // เทียบ Carbon::today(BookingRule::TIMEZONE) — tz Asia/Bangkok
            $today = Carbon::today(BookingRule::TIMEZONE)->startOfDay();
            $splitDate = Carbon::parse($validated['split_date'])->startOfDay();

            if ($splitDate->lt($today)) {
                throw new \Exception('วันที่ต้องการแบ่งห้องพัก (split_date) ต้องไม่เป็นวันที่ในอดีต', 422);
            }

            $checkIn = Carbon::parse($bookingRoom->check_in)->startOfDay();
            $checkOut = Carbon::parse($bookingRoom->check_out)->startOfDay();

            if ($splitDate->lte($checkIn) || $splitDate->gte($checkOut)) {
                throw new \Exception(
                    "วันที่ต้องการแบ่งห้องพัก ({$splitDate->toDateString()}) ต้องอยู่ระหว่างช่วงเข้าพัก ({$checkIn->toDateString()} ถึง {$checkOut->toDateString()}) และต้องมีระยะเวลาพักอย่างน้อยช่วงละ 1 คืน",
                    422
                );
            }

            $n0 = (int) $checkIn->diffInDays($checkOut);
            $n1 = (int) $checkIn->diffInDays($splitDate);
            $n2 = (int) $splitDate->diffInDays($checkOut);

            // 🌟 4. Same-tier split (มติ v2 ข้อ 5):
            $roomType = RoomType::findOrFail($bookingRoom->room_type_id);
            $roomAmount0 = (int) $bookingRoom->room_amount;
            $previousTotal = (int) $locked->total_amount;
            $br1RoomAmount = intdiv($roomAmount0 * $n1, $n0);
            $br2RoomAmount = $roomAmount0 - $br1RoomAmount;

            // 🌟 5. Trim BR-1: check_out = split_date (ห้ามเปลี่ยน status ตามมติ #3)
            $bookingRoom->update([
                'check_out' => $splitDate->toDateString(),
            ]);

            // 🌟 6. สร้าง BR-2 (same-tier):
            $guests = $bookingRoom->guests;
            $bedPreference = $bookingRoom->bed_preference;
            if ($bedPreference !== null) {
                $hasBedOption = Room::where('room_type_id', $roomType->id)
                    ->where('bed_type', $bedPreference)
                    ->exists();
                if (! $hasBedOption) {
                    $bedPreference = null;
                }
            }

            // สร้าง status 'draft' เสมอ แล้วภายใต้บิล confirmed เรียก transitionStatus('confirmed', $userRole)
            $br2 = BookingRoom::create([
                'booking_id' => $locked->id,
                'room_type_id' => $roomType->id,
                'room_id' => null,
                'check_in' => $splitDate->toDateString(),
                'check_out' => $checkOut->toDateString(),
                'guests' => $guests,
                'status' => 'draft',
                'bed_preference' => $bedPreference,
                'billing_address' => $bookingRoom->billing_address,
                'billing_comment' => $bookingRoom->billing_comment,
                'room_amount' => 0,
                'discount_amount' => 0,
                'amount' => 0,
            ]);

            if ($locked->status === 'confirmed') {
                $br2->transitionStatus('confirmed', $user->role);
            }

            // 🌟 7. Addon carry + re-slice (มติ #7):
            $addon = $bookingRoom->addon;
            if ($addon) {
                $byNight = is_array($addon->extra_beds_by_night) ? $addon->extra_beds_by_night : [];
                $br1Beds = [];
                $br2Beds = [];

                foreach ($byNight as $dateKey => $qty) {
                    $qty = (int) $qty;
                    if ($qty <= 0) {
                        continue;
                    }
                    $nightDate = Carbon::parse($dateKey)->startOfDay();
                    if ($nightDate->lt($splitDate)) {
                        $br1Beds[$dateKey] = $qty;
                    } else {
                        if ($qty > $roomType->max_extra_beds) { // 🛏️ NOT NULL — 0 = ไม่มีเตียงเสริม (01/12/26)
                            throw new \Exception(
                                "จำนวนเตียงเสริมคืน {$dateKey} ({$qty} เตียง) เกินขีดสุดของประเภทห้อง {$roomType->name_en} (สูงสุด {$roomType->max_extra_beds} ต่อคืน)",
                                422
                            );
                        }
                        $br2Beds[$dateKey] = $qty;
                    }
                }

                // 🌟 ดักจับ late_hours ก่อน update ที่ BR-1 — อ่านหลัง update = ได้ 0 เสมอ (instance เดิมโดน mutate)
                $lateHoursToCarry = (int) ($addon->late_hours ?? 0);

                $addon->update([
                    'extra_beds_by_night' => ! empty($br1Beds) ? $br1Beds : null,
                    'late_hours' => 0,
                ]);

                Addon::create([
                    'booking_room_id' => $br2->id,
                    // 🍳 (19/11/26) toggle + code — copy ทั้งคู่ (breakfast ทั้งสองช่วงกินเหมือนเดิม)
                    'breakfast_enabled' => (bool) ($addon->breakfast_enabled ?? false),
                    'breakfast_code' => $addon->breakfast_code,
                    'extra_beds_by_night' => ! empty($br2Beds) ? $br2Beds : null,
                    'early_hours' => 0,
                    'late_hours' => $lateHoursToCarry,
                ]);
            }

            // 🌟 8. จัดห้อง BR-2 (✂️ v3 04/12/26 — owner: BR-2 ใช้ห้องเดิมได้ · แทนมติ split ข้อ 8):
            //    · BR-1 มีห้อง + ไม่ pin (หรือ pin ห้องเดิม) → BR-2 ใช้ห้องเดียวกับ BR-1 ("พักต่อเนื่อง")
            //      ไม่เรียก allocator — ไม่ต้องมีห้อง tier เดิมว่างเพิ่ม · เปลี่ยน tier ต่อด้วย change-room บน BR-2
            //    · pin ห้องอื่น → ตรวจ type → status บอร์ด → maintenance → overlap ตามลำดับเดิม
            //    · BR-1 ไม่มีห้อง + ไม่ pin → room_id = null (ไม่ allocate)
            $targetRoomId = $validated['room_id'] ?? $bookingRoom->room_id;

            if ($targetRoomId !== null) {
                $assignedRoom = Room::with('roomType')->lockForUpdate()->findOrFail($targetRoomId);
                $isSameRoom = $bookingRoom->room_id !== null
                    && (string) $assignedRoom->id === (string) $bookingRoom->room_id;

                if (! $isSameRoom) {
                    // Pin check: type ต้องตรง tier เดิม (ตรวจก่อนเช็คอื่น)
                    if ((string) $assignedRoom->room_type_id !== (string) $roomType->id) {
                        throw new \Exception(
                            "ห้องหมายเลข {$assignedRoom->room_number} (ประเภท: {$assignedRoom->roomType->name_en}) ".
                            "ไม่ตรงกับประเภทห้องเดิม ({$roomType->name_en}) กรุณาตรวจสอบอีกครั้ง",
                            422
                        );
                    }

                    // ตรวจความพร้อมของห้อง — ห้องเดิมข้าม (สถานะบอร์ด occupied มาจากแขกคนเดิม)
                    if (! in_array($assignedRoom->status, ['available', 'prep_checkin', 'dirty'], true)) {
                        throw new \Exception(
                            "ห้องหมายเลข {$assignedRoom->room_number} ไม่พร้อมให้เข้าพัก (สถานะ: {$assignedRoom->status}) กรุณาเลือกห้องอื่น",
                            422
                        );
                    }
                }

                // ห้องเดิมก็ต้องตรวจ — maintenance period อาจถูกเพิ่มทับครึ่งหลังภายหลังการจอง
                if (RoomStatePeriod::where('room_id', $assignedRoom->id)
                    ->overlapping($br2->check_in, $br2->check_out, RoomStatePeriod::KIND_MAINTENANCE)
                    ->exists()) {
                    throw new \Exception(
                        "ห้อง {$assignedRoom->room_number} อยู่ในช่วงซ่อมแซม (maintenance period) ทับช่วงเข้าพัก ".
                        "({$br2->check_in->toDateString()} – {$br2->check_out->toDateString()}) ".
                        'ไม่สามารถจัดเข้าพักได้',
                        422
                    );
                }

                // overlap: BR-1 ถูกตัด check_out = split_date แล้ว (half-open) จึงไม่ชนกับ BR-2 ในห้องเดิม
                $overlap = $assignedRoom->bookingRooms()
                    ->where('booking_rooms.id', '!=', $br2->id)
                    ->holdingSlot()
                    ->where('check_in', '<', $br2->check_out)
                    ->where('check_out', '>', $br2->check_in)
                    ->exists();
                if ($overlap) {
                    throw new \Exception(
                        "ห้องหมายเลข {$assignedRoom->room_number} มีการจองอื่นทับช่วงเข้าพัก ".
                        "({$br2->check_in->toDateString()} – {$br2->check_out->toDateString()}) ".
                        'ไม่สามารถจัดเข้าพักได้ กรุณาเลือกห้องอื่น',
                        422
                    );
                }

                $br2->update(['room_id' => $assignedRoom->id]);
            }

            // 🌟 9. Reprice ผ่าน override — pin ทุก BR
            $overrideMap = [];
            foreach ($locked->fresh()->bookingRooms as $r) {
                if ((string) $r->id === (string) $bookingRoom->id) {
                    $overrideMap[$r->id] = $br1RoomAmount;
                } elseif ((string) $r->id === (string) $br2->id) {
                    $overrideMap[$r->id] = $br2RoomAmount;
                } else {
                    $overrideMap[$r->id] = (int) $r->room_amount;
                }
            }

            app(DiscountService::class)->reprice($locked, $overrideMap);

            $lockedFresh = $locked->fresh();
            $newTotal = (int) $lockedFresh->total_amount;

            // 🌟 10. Guard invariant (มติ v2 ข้อ 5): total หลัง split == total ก่อนเป๊ะ (surcharge 0)
            if ($newTotal !== $previousTotal) {
                throw new \Exception(
                    "Invariant violation: total_amount หลังแบ่งช่วงพักต้องเท่ากับยอดเดิมเป๊ะ ({$previousTotal} !== {$newTotal})",
                    500
                );
            }

            // 🌟 11. Audit:
            StatusChangeLog::create([
                'entity_type' => 'booking_room',
                'entity_id' => $bookingRoom->id,
                'from_status' => $bookingRoom->status,
                'to_status' => $bookingRoom->status,
                'role' => $user->role,
                'causer_id' => $user->id,
                'note' => "split: check_out trimmed to {$splitDate->toDateString()}, price {$roomAmount0}→{$br1RoomAmount}",
            ]);

            $oldRoomNumber = Room::find($bookingRoom->room_id)?->room_number;
            $newRoomNumber = Room::find($br2->fresh()->room_id)?->room_number;
            $roomChangeNote = ($oldRoomNumber && $newRoomNumber) ? " · room {$oldRoomNumber}→{$newRoomNumber}" : '';
            $noteSuffix = ! empty($validated['notes']) ? ' · '.$validated['notes'] : '';

            StatusChangeLog::create([
                'entity_type' => 'booking_room',
                'entity_id' => $br2->id,
                'from_status' => $br2->status,
                'to_status' => $br2->status,
                'role' => $user->role,
                'causer_id' => $user->id,
                'note' => "split: spawned from {$bookingRoom->id}, tier {$roomType->name_en}, {$n2} nights{$roomChangeNote}".$noteSuffix,
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'แบ่งช่วงพักเรียบร้อยแล้ว ยอดรวมคงเดิมไม่มีส่วนต่างราคา',
                'split_summary' => [
                    'br1_id' => $bookingRoom->id,
                    'br2_id' => $br2->id,
                    'br1_new' => [
                        'check_out' => $bookingRoom->fresh()->check_out->toDateString(),
                        'room_amount' => (int) $bookingRoom->fresh()->room_amount,
                    ],
                    'br2' => [
                        'check_in' => $br2->fresh()->check_in->toDateString(),
                        'check_out' => $br2->fresh()->check_out->toDateString(),
                        'room_id' => $br2->fresh()->room_id,
                        'nights' => $n2,
                    ],
                ],
                'previous_total_amount' => $previousTotal,
                'total_amount' => $newTotal,
                'surcharge_amount' => 0,
                'paid_amount' => (int) $lockedFresh->paid_amount,
                'outstanding_amount' => (int) $lockedFresh->outstanding_amount,
                'payment_type' => $lockedFresh->payment_type,
                'deposit_amount' => (int) $lockedFresh->deposit_amount,
            ], 200);

        } catch (ValidationException $e) {
            throw $e;
        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบข้อมูลการจองหรือห้องพักที่ระบุ',
            ], 404);
        } catch (\Throwable $e) {
            // 🌟 \Throwable ไม่ใช่ \Exception — TypeError/Error กลาง transaction ต้อง rollback เสมอ
            //    ไม่งั้น transaction ค้างเปิด (พิสูจน์แล้วใน test suite: "already an active transaction" cascade)
            DB::rollBack();
            $code = $e->getCode();
            if (in_array($code, [401, 403, 404, 422])) {
                return response()->json([
                    'status' => 'error',
                    'message' => $e->getMessage(),
                ], $code);
            }

            Log::error('FrontDesk splitUpgrade error: '.$e->getMessage(), [
                'exception' => $e,
                'booking_id' => $bookingId,
                'booking_room_id' => $bookingRoomId,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'เกิดข้อผิดพลาดในการแบ่งช่วงพัก กรุณาลองใหม่อีกครั้ง',
            ], 500);
        }
    }

    /**
     * 📅 Shift dates — ย้ายชุดวันเข้าพัก (shift-only) — 2026-11-16
     *
     * บิล paid|confirmed + BR confirmed (room_id nullable — มี/ไม่มีเลขห้องก็ได้) ย้าย
     * check_in+check_out ไปชุดวันใหม่ได้ โดย **จำนวนคืนต้องเท่าเดิมเป๊ะ** (มติ owner —
     * เปลี่ยนจำนวนคืนใช้ PUT /bookings/{id}/rooms/{brId} โหมด 2 เฉพาะ BR ที่ยังไม่มีห้อง)
     *
     * - มีห้อง → strict same-room: ห้องเดิมต้องว่างช่วงวันใหม่ (overlap ผ่าน holdingSlot
     *   ตัดตัวเองออก + maintenance period บล็อก — reserved ไม่บล็อก ตามธรรมเนียม
     *   change-room/split-upgrade ฝั่ง admin+staff) · ไม่ว่าง = 422 ชี้ change-room
     *   (ไม่ auto-allocate — มติ owner)
     * - ไม่มีห้อง → ข้ามตรวจห้อง (ไปจัดตอน assign-rooms ตามปกติ)
     * - 🛡️ (2026-12-17) ทั้งมี/ไม่มีห้อง: type capacity รายคืนเฉพาะคืนที่เพิ่งได้มา (assertTypeCapacity) —
     *   ประเภทเต็มด้วย BR รอจัดห้อง = 422 (เดิมไม่ตรวจ → overbooking)
     * - ไม่ transition สถานะใด (มติตระกูล — audit ผ่าน StatusChangeLog note row)
     * - addon extra_beds_by_night เลื่อน key ตาม delta วัน คง qty เดิม (คืนคงเดิมทั้งหมด)
     * - reprice ทั้งบิลจากเรทวันนี้ (caveat ตระกูล — float) + syncIsPaid (มติ v2 ข้อ 1)
     * - เพดานคืนตามเขตเดิม: non-admin ≥ block_min_nights (20) 422 · ทุก role > monthly_max_nights (90) 422
     */
    public function changeDates(Request $request, $bookingId, $bookingRoomId)
    {
        // 🌟 Defense-in-depth: ตรวจ role ใน controller ด้วย ไม่พึ่ง middleware อย่างเดียว
        $user = $request->user();
        if (! $user || ! in_array($user->role, ['admin', 'staff'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'ต้องเป็นแอดมินหรือเจ้าหน้าที่เท่านั้นถึงจะย้ายวันเข้าพักได้',
            ], 403);
        }

        // 🚪 Single-intent: พารามิเตอร์อื่นถูกตัดออก (มติ owner — เปลี่ยนห้อง/type/ราคา ใช้ endpoint ข้างเคียง)
        if ($request->has('room_id') || $request->has('room_type_id') || $request->has('price_per_night')) {
            return response()->json([
                'status' => 'error',
                'message' => 'ย้ายวันเข้าพักไม่รองรับ room_id, room_type_id หรือ price_per_night — เปลี่ยนห้องใช้ change-room · เปลี่ยนประเภทห้อง/ราคาใช้ PUT โหมด 2 แทน',
            ], 422);
        }

        $validated = $request->validate([
            'check_in' => 'required|date',
            'check_out' => 'required|date',
            'notes' => 'nullable|string|max:255',
        ]);

        try {
            DB::beginTransaction();

            // 🌟 1. Load + scope: บิลจาก bookingId, BR จากบิลนั้นเท่านั้น (404 ข้ามบิล — pattern :58-61)
            $booking = Booking::findOrFail($bookingId);
            $bookingRoom = $booking->bookingRooms()->where('id', $bookingRoomId)->firstOrFail();

            // 🛡️ BR gate — เฉพาะ confirmed (pre-checkin): draft ยังแก้วันที่ผ่าน PUT BR ได้ ·
            //    checked_in ยังไม่รองรับ (กลางพัก — out of scope มติ owner)
            if ($bookingRoom->status !== 'confirmed') {
                throw new \Exception(
                    "ย้ายชุดวันเข้าพักได้เฉพาะห้องสถานะ confirmed เท่านั้น (สถานะปัจจุบันคือ '{$bookingRoom->status}' — draft แก้วันที่ผ่าน PUT /bookings/{id}/rooms/{brId} ได้อยู่ · checked_in เข้าพักแล้วยังไม่รองรับ)",
                    422
                );
            }

            // 🛡️ Container gate — บิลต้อง paid|confirmed (pattern changeRoom :74)
            if (! in_array($booking->status, ['paid', 'confirmed'], true)) {
                throw new \Exception(
                    "ย้ายวันเข้าพักได้เฉพาะรายการจองสถานะ 'paid' หรือ 'confirmed' เท่านั้น สถานะปัจจุบันคือ '{$booking->status}'",
                    422
                );
            }

            // 🗓️ 2. Date guards — target ชุดใหม่
            $today = Carbon::today(BookingRule::TIMEZONE)->startOfDay();
            $oldIn = Carbon::parse($bookingRoom->check_in)->startOfDay();
            $oldOut = Carbon::parse($bookingRoom->check_out)->startOfDay();
            $newIn = Carbon::parse($validated['check_in'])->startOfDay();
            $newOut = Carbon::parse($validated['check_out'])->startOfDay();

            if ($newOut->lte($newIn)) {
                throw new \Exception(
                    'วันที่เช็คเอาท์ใหม่ต้องอยู่หลังวันที่เช็คอินใหม่',
                    422
                );
            }

            if ($newIn->lt($today)) {
                throw new \Exception('วันที่เช็คอินใหม่ต้องไม่เป็นวันที่ในอดีต', 422);
            }

            // ⏱️ Shift-only (มติ owner): จำนวนคืนต้องเท่าเดิมเป๊ะ
            $oldNights = (int) $oldIn->diffInDays($oldOut);
            $newNights = (int) $newIn->diffInDays($newOut);
            if ($newNights !== $oldNights) {
                throw new \Exception(
                    "ย้ายชุดวันเข้าพักต้องคงจำนวนคืนเดิมไว้ (เดิม {$oldNights} คืน · ชุดใหม่ {$newNights} คืน) — หากต้องการเปลี่ยนจำนวนคืน กรุณาใช้ PUT /bookings/{id}/rooms/{brId} แทน",
                    422
                );
            }

            if ($newIn->toDateString() === $oldIn->toDateString()
                && $newOut->toDateString() === $oldOut->toDateString()) {
                throw new \Exception('ชุดวันที่ส่งมาเหมือนวันเดิมทุกอย่าง ไม่มีอะไรให้ย้าย', 422);
            }

            // 🌙 เพดานคืนตามเขตเดิม (คงเขตแม้คืนไม่เปลี่ยน — คู่ guardMonthlyNights)
            $cap = BookingRule::monthlyNightsCap($user);
            $max = BookingRule::monthlyMaxNights();
            if ($newNights >= $cap) {
                throw new \Exception(
                    "การจองตั้งแต่ {$cap} คืนขึ้นไป (จองรายเดือน/จองเหมา — ห้องนี้ {$newNights} คืน) เป็นเขตบริการของผู้ดูแลระบบ กรุณาติดต่อผู้ดูแล",
                    422
                );
            }
            if ($newNights > $max) {
                throw new \Exception(
                    "การจองรายเดือน/จองเหมา สามารถจองได้สูงสุด {$max} คืน (ห้องนี้ {$newNights} คืน) หากต้องการพักนานกว่านี้ กรุณาแบ่งการจองหรือติดต่อผู้ดูแล",
                    422
                );
            }

            // 🌟 3. Lock บิล + re-check container กัน race กับ check-in/verify พร้อมกัน (pattern :92-99)
            $locked = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['paid', 'confirmed'], true)) {
                throw new \Exception(
                    "ย้ายวันเข้าพักได้เฉพาะรายการจองสถานะ 'paid' หรือ 'confirmed' เท่านั้น สถานะปัจจุบันคือ '{$locked->status}'",
                    422
                );
            }

            // 🏨 4. Room checks — เฉพาะ BR ที่มีเลขห้อง (ไม่มีห้อง = ข้าม ไปจัดตอน assign-rooms)
            $roomNumber = null;
            if ($bookingRoom->room_id !== null) {
                $room = Room::lockForUpdate()->findOrFail($bookingRoom->room_id);
                $roomNumber = $room->room_number;

                // 🗓️ maintenance period ทับช่วงวันใหม่ → reject (reserved ไม่บล็อก — ธรรมเนียม admin/staff)
                if (RoomStatePeriod::where('room_id', $room->id)
                    ->overlapping($newIn->toDateString(), $newOut->toDateString(), RoomStatePeriod::KIND_MAINTENANCE)
                    ->exists()) {
                    throw new \Exception(
                        "ห้อง {$room->room_number} อยู่ในช่วงซ่อมแซม (maintenance period) ทับช่วงวันใหม่ ".
                        "({$newIn->toDateString()} – {$newOut->toDateString()}) ไม่สามารถย้ายวันเข้าได้",
                        422
                    );
                }

                // ⏱️ overlap guard — ห้องเดิมต้องว่างช่วงวันใหม่ (holdingSlot ตัดตัวเองออก — pattern changeRoom :128-133)
                $overlap = $room->bookingRooms()
                    ->where('booking_rooms.id', '!=', $bookingRoom->id)
                    ->holdingSlot()
                    ->where('check_in', '<', $newOut->toDateString())
                    ->where('check_out', '>', $newIn->toDateString())
                    ->exists();
                if ($overlap) {
                    throw new \Exception(
                        "ห้องหมายเลข {$room->room_number} มีการจองอื่นทับช่วงวันใหม่ ".
                        "({$newIn->toDateString()} – {$newOut->toDateString()}) ไม่สามารถย้ายวันเข้าได้ ".
                        'หากต้องการชุดวันนี้ กรุณาใช้ change-room ย้ายไปห้องอื่น',
                        422
                    );
                }
            }

            // 🛡️ (2026-12-17) type-capacity guard — เดิมไม่ตรวจเลย: BR ไม่มีห้องข้ามตรวจทั้งหมด และ BR
            //    มีห้องตรวจแค่ห้องตัวเอง → เลื่อนเข้าคืนที่ประเภทนั้นถูก BR รอจัดห้องจองเต็มได้ = overbooking
            //    · ตรวจเฉพาะ "คืนที่เพิ่งได้มา" (ชุดใหม่ − ชุดเดิม) — คืนที่ซ้อนชุดเดิม BR ถือ slot อยู่แล้ว
            //      จำนวนต่อประเภทไม่เปลี่ยน (กันประเภทที่ล้นอยู่แล้วบล็อกการเลื่อนที่ไม่ได้ทำให้แย่ลง)
            //    · BR มีห้อง → ห้องตัวเองเป็น pool room (ติด reserved ก็ไม่แย่งห้องขาย)
            $addedNights = array_values(array_diff(
                $this->nightsBetween($newIn, $newOut),
                $this->nightsBetween($oldIn, $oldOut)
            ));
            $this->assertTypeCapacity(
                $bookingRoom->room_type_id,
                $addedNights,
                $bookingRoom->id,
                $bookingRoom->room_id,
                'ไม่สามารถย้ายวันเข้าพักมาชุดวันนี้ได้ เนื่องจากจะทำให้รายการจองที่ยังรอจัดห้องไม่มีห้องเข้าพัก กรุณาเลือกชุดวันอื่น'
            );

            $previousTotal = (int) $locked->total_amount;

            // 📅 5. Commit การย้าย — BR คงสถานะเดิม (สถานะไม่เปลี่ยน จึงไม่ผ่าน transitionStatus)
            $bookingRoom->update([
                'check_in' => $newIn->toDateString(),
                'check_out' => $newOut->toDateString(),
            ]);

            // 🛏️ 6. Addon extra_beds_by_night เลื่อน key ตาม delta วัน คง qty เดิม
            //    (คืนคงเดิมทั้งหมด จึงไม่มี key หลุดช่วง — ต่างจากการสไลซ์ของ split)
            $deltaDays = (int) (($newIn->timestamp - $oldIn->timestamp) / 86400);
            $addon = $bookingRoom->addon;
            if ($addon && is_array($addon->extra_beds_by_night) && $deltaDays !== 0) {
                $shifted = [];
                foreach ($addon->extra_beds_by_night as $dateKey => $qty) {
                    $qty = (int) $qty;
                    if ($qty <= 0) {
                        continue;
                    }
                    $shifted[Carbon::parse($dateKey)->startOfDay()->addDays($deltaDays)->toDateString()] = $qty;
                }
                $oldBeds = $addon->extra_beds_by_night;
                $addon->update([
                    'extra_beds_by_night' => ! empty($shifted) ? $shifted : null,
                ]);

                // 🛏️ (03/12/26) pool เตียงเสริมทั้งโรงแรม — คืนปลายทางใหม่ต้องมีเตียงพอ (post-write)
                ExtraBedPool::assertWithinPool(ExtraBedPool::increasedNights($oldBeds, $shifted));
            }

            // 💰 7. Reprice ทั้งบิล (เรทวันนี้ — caveat ตระกูล) + syncIsPaid (มติ v2 ข้อ 1 — ไม่มี ledger-guard 422)
            app(DiscountService::class)->reprice($locked);

            $newTotal = (int) $locked->fresh()->total_amount;
            $paidAmount = $locked->paid_amount;
            $locked->fresh()->syncIsPaid();

            // 📝 8. Audit — note row ของ BR (from=to=สถานะ BR เดิม · note เล่าการย้ายวัน)
            $deltaLabel = ($deltaDays > 0 ? '+' : '').$deltaDays;
            $noteParts = [
                "ย้ายชุดวันเข้าพัก {$oldIn->toDateString()}–{$oldOut->toDateString()} → ".
                "{$newIn->toDateString()}–{$newOut->toDateString()} (delta {$deltaLabel} วัน)",
            ];
            if ($newTotal !== $previousTotal) {
                $noteParts[] = "price {$previousTotal} → {$newTotal} บาท";
            }
            $noteSuffix = ! empty($validated['notes']) ? ' · '.$validated['notes'] : '';

            StatusChangeLog::create([
                'entity_type' => 'booking_room',
                'entity_id' => $bookingRoom->id,
                'from_status' => $bookingRoom->status,
                'to_status' => $bookingRoom->status,
                'role' => $user->role,
                'causer_id' => $user->id,
                'note' => implode(' · ', $noteParts).$noteSuffix,
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'ย้ายชุดวันเข้าพักเรียบร้อยแล้ว '.
                    "({$oldIn->toDateString()}–{$oldOut->toDateString()} → {$newIn->toDateString()}–{$newOut->toDateString()})".
                    ($roomNumber ? " คงห้อง {$roomNumber} เดิม" : ''),
                'booking_id' => $booking->id,
                'booking_room_id' => $bookingRoom->id,
                'room_number' => $roomNumber,
                'old_check_in' => $oldIn->toDateString(),
                'old_check_out' => $oldOut->toDateString(),
                'check_in' => $newIn->toDateString(),
                'check_out' => $newOut->toDateString(),
                'nights' => $newNights,
                'previous_total_amount' => $previousTotal,
                'total_amount' => $newTotal,
                'surcharge_amount' => $newTotal - $previousTotal,
                'paid_amount' => (int) $paidAmount,
                'outstanding_amount' => (int) $locked->fresh()->outstanding_amount,
            ], 200);

        } catch (ModelNotFoundException $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'ไม่พบข้อมูลการจองหรือห้องพักที่ระบุ',
            ], 404);

        } catch (\Exception $e) {
            return $this->handleCatch('Change-dates', $e);
        }
    }

    /**
     * 🛡️ (2026-12-17) change-room ข้ามประเภท → ตรวจ type capacity ทุกคืนในช่วง [max(check_in, วันนี้), check_out)
     *    ห้องปลายทางเป็น pool room (นับเข้า pool แม้ติด reserved) · คืนในอดีตไม่ตรวจ (ย้ายกลางพัก —
     *    ไม่มีผลกับการจัดห้องในอนาคต และกันข้อมูลเก่าทำ false 422)
     */
    private function assertTypeCapacityForMove(BookingRoom $bookingRoom, Room $newRoom): void
    {
        $today = Carbon::today(BookingRule::TIMEZONE)->startOfDay();
        $checkIn = Carbon::parse($bookingRoom->check_in)->startOfDay();

        $this->assertTypeCapacity(
            $newRoom->room_type_id,
            $this->nightsBetween($checkIn->gt($today) ? $checkIn : $today, Carbon::parse($bookingRoom->check_out)->startOfDay()),
            $bookingRoom->id,
            $newRoom->id,
            'การย้ายเข้าห้องนี้จะทำให้รายการจองที่ยังรอจัดห้องไม่มีห้องเข้าพัก กรุณาเลือกห้องประเภทอื่น'
        );
    }

    /**
     * 🛡️ (2026-12-17) Type-capacity guard ของตระกูล RoomMove (change-room ข้ามประเภท + shift-dates) — ตรวจรายคืน
     *
     *    ทุกคืน n ใน $nights ต้องได้  demand(n) + 1 ≤ pool(n)   (+1 = BR ที่กำลังย้าย)
     *    - pool(n)   = ห้องของประเภทที่ไม่ติด period ใด ๆ ในคืนนั้น (sellable pool เดียวกับ availability —
     *                  ตัด maintenance + reserved) · $poolRoomId (ห้องที่ BR จะอยู่) นับเข้า pool เสมอแม้ติด
     *                  reserved — admin/staff ใช้ห้องสำรองเอง ไม่ได้แย่งห้องขาย (maintenance ของห้องนั้น
     *                  ถูก reject ที่ call site ก่อนแล้ว)
     *    - demand(n) = BR holdingSlot() ของประเภทนั้นที่ค้างคืนนั้น (ตัด BR ที่กำลังย้าย) · BR ที่ผูกห้องนอก
     *                  pool ในคืนนั้น (เช่น assign ลงห้องสำรองด้วย include_reserved) ไม่นับ เพราะไม่ได้ใช้ห้องใน pool
     *    - รายคืน (ไม่ใช่นับ BR ที่ทับทั้งช่วงแบบ write path ฝั่ง booking) — กัน false 422 กับการพักยาว
     *      ที่มี BR สั้น ๆ หมุนเวียนในประเภทนั้นหลายรายการ
     *    - call site เลือกคืนที่ต้องตรวจเอง (เช่น shift-dates ตรวจเฉพาะคืนที่เพิ่งได้มา)
     *    ⚠️ residual race กับ createBooking พร้อมกันยังมี (ไม่ถือ lock booking_sequences) — ระดับเดียวกับ
     *       path อื่นที่ Out of scope ของ booking-burst-hardening
     *
     * @param  string[]  $nights  วันที่ YYYY-MM-DD (คืนละวัน)
     */
    private function assertTypeCapacity(string $roomTypeId, array $nights, string $excludeBookingRoomId, ?string $poolRoomId, string $failureHint): void
    {
        if (empty($nights)) {
            return;
        }
        sort($nights);
        $from = Carbon::parse($nights[0])->startOfDay();
        $to = Carbon::parse(end($nights))->startOfDay()->addDay();

        // 🗓️ ห้องของประเภท + period ที่ทับช่วง → ชุดห้องที่หลุด pool รายคืน
        $rooms = Room::where('room_type_id', $roomTypeId)
            ->with(['periods' => fn ($q) => $q->overlapping($from, $to)])
            ->get();

        $outOfPool = []; // [date => [room_id => true]]
        foreach ($rooms as $room) {
            foreach ($room->periods as $period) {
                if ($poolRoomId !== null && (string) $room->id === (string) $poolRoomId
                    && $period->kind === RoomStatePeriod::KIND_RESERVED) {
                    continue;
                }
                $periodStart = $period->start_date->toDateString();
                $periodEnd = $period->end_date?->toDateString();
                foreach ($nights as $night) {
                    if ($periodStart <= $night && ($periodEnd === null || $periodEnd > $night)) {
                        $outOfPool[$night][(string) $room->id] = true;
                    }
                }
            }
        }

        $demand = array_fill_keys($nights, 0);
        $held = BookingRoom::where('room_type_id', $roomTypeId)
            ->holdingSlot()
            ->where('id', '!=', $excludeBookingRoomId)
            ->where('check_in', '<', $to)
            ->where('check_out', '>', $from)
            ->get(['room_id', 'check_in', 'check_out']);
        foreach ($held as $br) {
            $brIn = Carbon::parse($br->check_in)->toDateString();
            $brOut = Carbon::parse($br->check_out)->toDateString();
            foreach ($nights as $night) {
                if ($brIn > $night || $brOut <= $night) {
                    continue;
                }
                // BR ที่อยู่ในห้องนอก pool คืนนั้น ไม่ได้แย่งห้องใน pool
                if ($br->room_id !== null && isset($outOfPool[$night][(string) $br->room_id])) {
                    continue;
                }
                $demand[$night]++;
            }
        }

        foreach ($nights as $night) {
            $pool = $rooms->count() - count($outOfPool[$night] ?? []);
            if ($pool < $demand[$night] + 1) {
                $typeName = RoomType::find($roomTypeId)?->name_en ?? '';
                throw new \Exception(
                    "ห้องประเภท {$typeName} ไม่มีที่ว่างเหลือในคืนวันที่ {$night} ".
                    "(มีการจองประเภทนี้ {$demand[$night]} รายการ จากห้องที่ใช้งานได้ {$pool} ห้อง) ".
                    $failureHint,
                    422
                );
            }
        }
    }

    /**
     * @return string[] คืนในช่วง [from, to) เป็น YYYY-MM-DD
     */
    private function nightsBetween(Carbon $from, Carbon $to): array
    {
        $nights = [];
        for ($d = $from->copy()->startOfDay(); $d->lt($to); $d->addDay()) {
            $nights[] = $d->toDateString();
        }

        return $nights;
    }

    private function handleCatch(string $action, \Exception $e): JsonResponse
    {
        DB::rollBack();

        if ($e instanceof QueryException || $e instanceof \PDOException) {
            Log::error("{$action} database error: ".$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => "เกิดข้อผิดพลาดในการดำเนินการ {$action} กรุณาลองใหม่อีกครั้ง",
            ], 500);
        }

        Log::error("{$action} failed: ".$e->getMessage());
        $statusCode = $e->getCode();
        $statusCode = ($statusCode >= 400 && $statusCode <= 599) ? $statusCode : 400;

        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
        ], $statusCode);
    }
}
