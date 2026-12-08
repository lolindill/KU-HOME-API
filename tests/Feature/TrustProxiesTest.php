<?php

namespace Tests\Feature;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * 🌐 TrustProxies — proxy IP เดียวของ KU (booking-burst-hardening ticket 04, 2026-12-08)
 *
 *    หลักฐาน (ticket 05 บน VPS): access.log ของ Apache เห็น REMOTE_ADDR เดียว
 *    158.108.224.12 ทุกบรรทัด ทั้งที่ UA จริงของ client หลากหลาย → reverse proxy ของ KU
 *    คั่นอยู่ → ปกติ Request::ip() คืน IP ของ proxy ทำให้ throttle:5,1 ของ login/SSO
 *    นับรวมผู้ใช้ทั้งเว็บเป็น bucket เดียว
 *
 *    แก้ด้วย $middleware->trustProxies(at: '158.108.224.12') ใน bootstrap/app.php
 *    (literal IP — closure withMiddleware รันก่อน Dotenv โหลด .env จึงห้ามใช้ env())
 *    · headers ใช้ default ของ framework (bitfield รวม X-Forwarded-For/Host/Port/
 *      Proto/Prefix + AWS_ELB) — ไม่ override
 *
 *    Test ผ่าน global middleware stack จริง (kernel handle route /up — health route
 *    ของ framework ที่ global middleware รันครบ) เพื่อพิสูจน์พฤติกรรมปลายทาง
 *    ไม่เพิ่ม route ใหม่และไม่เรียก middleware ตรง
 */
class TrustProxiesTest extends TestCase
{
    /** 🏢 IP proxy ของ KU ที่ trust — ต้องตรงกับ literal ใน bootstrap/app.php */
    private const PROXY_IP = '158.108.224.12';

    /** 👤 IP client จำลอง (TEST-NET-3 — สงวนไว้ใช้เขียน doc/test ตาม RFC 5737) */
    private const CLIENT_IP = '203.0.113.50';

    protected function tearDown(): void
    {
        // ♻️ ล้าง static ของ Symfony Request (trustedProxies/trustedHeaderSet เป็นค่า
        //    ระดับ process) และ state static ของ TrustProxies — กันค่าค้างไป test อื่น
        //    (ทุก test บูต app ใหม่และ middleware re-set ให้เอง จึงไม่มีอะไรพึ่งพาค่าเดิม)
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        TrustProxies::flushState();

        parent::tearDown();
    }

    public function test_request_via_ku_proxy_sees_real_client_ip_from_x_forwarded_for(): void
    {
        // 🅰️ (เคสบังคับ a) REMOTE_ADDR = proxy ที่ trust + X-Forwarded-For ของ client
        //    → app ต้องเห็น IP client จริง (throttle นับราย client แยกกันได้)
        $response = $this->withServerVariables(['REMOTE_ADDR' => self::PROXY_IP])
            ->withHeaders(['X-Forwarded-For' => self::CLIENT_IP])
            ->get('/up');

        // 🌟 sanity — route /up (health) ตอบ 200 แปลว่า global stack รันครบไม่ติดขัด
        $response->assertOk();
        $this->assertSame(self::CLIENT_IP, request()->ip());
    }

    public function test_x_forwarded_for_from_untrusted_addr_is_ignored(): void
    {
        // 🅱️ (เคสบังคับ b) REMOTE_ADDR ไม่ใช่ IP ที่ trust (127.0.0.1) ปลอม X-Forwarded-For
        //    → header ต้องถูกเมิน (fail-closed) — ip() คืน REMOTE_ADDR เดิม
        //    (ถ้า trust กว้างเกิน เช่น * → เคสนี้จะได้ CLIENT_IP ทันที = โดน spoof ข้าม throttle)
        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-For' => self::CLIENT_IP])
            ->get('/up');

        $response->assertOk();
        $this->assertSame('127.0.0.1', request()->ip());
        $this->assertNotSame(self::CLIENT_IP, request()->ip());
    }

    public function test_regular_request_without_proxy_headers_keeps_remote_addr(): void
    {
        // ♻️ regression — request ปกติ (REMOTE_ADDR 127.0.0.1, ไม่มี header proxy)
        //    ต้องเป็นพฤติกรรมเดิม: ip() = REMOTE_ADDR (test env/suite อื่นทั้งหมดอยู่เคสนี้)
        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/up');

        $response->assertOk();
        $this->assertSame('127.0.0.1', request()->ip());
    }
}
