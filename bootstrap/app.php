<?php

use App\Http\Middleware\CheckRole;
use App\Http\Middleware\RequireJsonAccept;
use Composer\Autoload\ClassLoader;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$baseDir = dirname(__DIR__);
$_ENV['APP_BASE_PATH'] = $baseDir;
$_SERVER['APP_BASE_PATH'] = $baseDir;

if (class_exists(ClassLoader::class)) {
    foreach (ClassLoader::getRegisteredLoaders() as $loader) {
        $loader->setPsr4('App\\', [$baseDir.'/app']);
        $loader->setPsr4('Database\\Factories\\', [$baseDir.'/database/factories']);
        $loader->setPsr4('Database\\Seeders\\', [$baseDir.'/database/seeders']);
        $loader->setPsr4('Tests\\', [$baseDir.'/tests']);

        try {
            $ref = new ReflectionProperty($loader, 'classMap');
            $ref->setAccessible(true);
            $map = $ref->getValue($loader);
            foreach ($map as $class => $path) {
                if (str_starts_with($class, 'App\\') || str_starts_with($class, 'Database\\') || str_starts_with($class, 'Tests\\')) {
                    unset($map[$class]);
                }
            }
            $ref->setValue($loader, $map);
        } catch (Throwable) {
            // best-effort
        }
    }
}

return Application::configure(basePath: $baseDir)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => CheckRole::class, // 👈 เติมบรรทัดนี้ลงไปค่ะ!
        ]);

        // 🌐 (2026-12-08, booking-burst-hardening ticket 04) Trust reverse proxy ของ KU เฉพาะ IP เดียว
        //    — หลักฐาน access.log บน VPS (ticket 05): REMOTE_ADDR = 158.108.224.12 ทุกบรรทัด
        //    (proxy ของ KU คั่นอยู่) → Request::ip()/throttle:5,1 ของ login/SSO นับ IP client
        //    จริงจาก X-Forwarded-For เฉพาะเมื่อ request มาจาก proxy นี้เท่านั้น
        //    ⚠️ ต้องเป็น literal IP — ห้าม env(): closure นี้รันตอน resolve HttpKernel
        //       (ก่อน Dotenv โหลด .env) env() ที่นี่จะได้ null เสมอบน HTTP
        //    🛑 ห้าม trust กว้างกว่านี้ (* หรือ CIDR กว้าง) — REMOTE_ADDR อื่นส่ง XFF ปลอม
        //       จะถูกเมิน (fail-closed) · เจอ IP proxy เพิ่มใน access.log ค่อยเติมทีหลัง
        $middleware->trustProxies(at: '158.108.224.12');

        // 🎯 Global middleware บน API group: บังคับ Accept: application/json ทุก /api/* request
        //    (prepend ให้ทำงานก่อน throttle/auth:sanctum — see RequireJsonAccept)
        $middleware->api(prepend: [
            RequireJsonAccept::class,
        ]);

        // 🔐 (26/10/26) API-only — ไม่มี route 'login' ให้ redirect: guest ที่ไม่ยอมรับ JSON
        //    (เช่น request รูปที่ส่ง Accept: image/* ผ่าน route images.file ที่ exempt
        //    RequireJsonAccept) ต้องโดน AuthenticationException → 401 JSON ด้านล่าง
        //    ไม่ใช่ 500 RouteNotFoundException
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // 🔐 (26/10/26) unauthenticated บน /api/* → 401 JSON ตาม error shape ของระบบเสมอ
        //    (ปกติ RequireJsonAccept คอย default Accept: application/json ให้ — จุดเดียวที่
        //    ลุยถึงตรงนี้ได้คือ route ที่ exempt เช่น images.file)
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'กรุณาเข้าสู่ระบบก่อน',
                ], 401);
            }
        });
    })->create();
