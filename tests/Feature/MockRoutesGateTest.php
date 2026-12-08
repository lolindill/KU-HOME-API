<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * 🔒 Mock routes gate (booking-burst-hardening ticket 03, 2026-12-08)
 *
 *    Route /api/v1/mock/* ถูกครอบด้วย `if (config('booking.mock_routes_enabled'))`
 *    ใน routes/api.php — flag ถูกอ่านตอน route registration (app boot) จึงต้อง
 *    override env var ก่อน boot เท่านั้น (การ config([...]) ทีหลังใน test body
 *    ไม่มีผลกับ route ที่ register ไปแล้ว)
 *
 *    ตามมติ chart 2026-12-08: .env.example ส่ง MOCK_ROUTES_ENABLED=false —
 *    เมื่อ gate ปิด request ต้องไม่ตอบ 200 (route ไม่ถูก register → 404)
 */
class MockRoutesGateTest extends TestCase
{
    /** @var array<string, string|null> ค่า env เดิมก่อน override (ไว้คืนตอน tearDown) */
    private array $envBackup = [];

    protected function setUp(): void
    {
        // 🚧 ตั้ง flag = false ก่อน parent::setUp() boot app — จึงมีผลกับการ load routes
        $this->envBackup = [
            'MOCK_ROUTES_ENABLED' => $_ENV['MOCK_ROUTES_ENABLED'] ?? null,
        ];
        $_ENV['MOCK_ROUTES_ENABLED'] = 'false';
        $_SERVER['MOCK_ROUTES_ENABLED'] = 'false';
        putenv('MOCK_ROUTES_ENABLED=false');

        parent::setUp();
    }

    protected function tearDown(): void
    {
        // ♻️ คืนค่า env เดิม — phpunit.xml (<env>) ตั้งค่าระดับ process เดียวตอน start
        //    ไม่ restore แล้ว test ถัดไปใน process เดียวกันจะโหลด config false ค้าง
        if ($this->envBackup['MOCK_ROUTES_ENABLED'] !== null) {
            $value = $this->envBackup['MOCK_ROUTES_ENABLED'];
            $_ENV['MOCK_ROUTES_ENABLED'] = $value;
            $_SERVER['MOCK_ROUTES_ENABLED'] = $value;
            putenv('MOCK_ROUTES_ENABLED='.$value);
        } else {
            unset($_ENV['MOCK_ROUTES_ENABLED'], $_SERVER['MOCK_ROUTES_ENABLED']);
            putenv('MOCK_ROUTES_ENABLED');
        }

        parent::tearDown();
    }

    public function test_mock_availability_ranges_returns_404_when_gate_disabled(): void
    {
        // 🌟 sanity — ยืนยันว่า env override เข้าถึง config จริง (ถ้า plumbing พัง
        //    ค่านี้จะเป็น true ตาม phpunit.xml และ test ล่างจะพางทันที)
        $this->assertSame(false, config('booking.mock_routes_enabled'));

        $response = $this->getJson('/api/v1/mock/availability-ranges');

        // gate ปิด = route ไม่ถูก register เลย → 404 (ไม่ใช่ 403/410)
        $response->assertStatus(404);
    }
}
