---
label: wayfinder:task
type: HITL
title: "เก็บข้อเท็จจริงจาก server + จำกัด MaxRequestWorkers ของ prefork + เพิ่ม swap"
summary: รันคำสั่งวัดแบบ read-only บน VPS แล้วจำกัด prefork ให้พอดี RAM พร้อม swap เพื่อกัน OOM ตอน burst โดยไม่แตะ setting อื่น
status: closed *(2026-12-08 — A–D ครบ: วัดสำเร็จ · prefork 40 + swap 1GB · mock ปิดบน server)*
assignee: kevii
blocked-by: []
---

# 05: ข้อเท็จจริงจาก server + จำกัด prefork

## Question

(1) ยังไม่มีตัวเลขจริงจาก server เลย: IP ที่ Apache เห็น, RTT ต่อ query, ค่า prefork ปัจจุบัน, flag ใน `.env`, มี cron ของ scheduler ไหม (2) ค่า default ของ Ubuntu (`MaxRequestWorkers 150`) คูณ mod_php ที่ ≥50MB ต่อ process บน RAM 3.8GB ที่ไม่มี swap → OOM ได้ตอน burst จะเก็บข้อเท็จจริงและปิดความเสี่ยง OOM โดยไม่แตะ setting อื่นของรุ่นพี่ได้อย่างไร?

**มติที่ล็อก (grill-me 2026-12-08):** ฝั่ง server รอบนี้จูน prefork เท่านั้น ไม่สลับ php-fpm / mpm_event · ticket นี้เป็น HITL — นายท่านรันบน VPS แล้วนำผลมาใส่ Resolution

## ข้อเท็จจริงที่รู้แล้ว (2026-12-08)

- VPS: RAM 3.8Gi (used 0.64Gi / available 3.2Gi), 4 vCPU, **Swap 0B** · Apache 2.4.58 + `libapache2-mod-php8.3` (mpm_prefork) · PHP 8.3.6 + `php8.3-opcache` ติดตั้งแล้ว · ไม่มี php-fpm, ไม่มี nginx บนเครื่อง
- Apache child ตอน idle ≈ 49–50MB/ตัว (7 ตัว) · `.env` บน server: `APP_ENV=local`, `APP_URL=http://localhost`, `CACHE_STORE=database`, Config/Routes NOT CACHED
- ผลวัดจากภายนอก: `GET /api/v1/room-types` (public ไม่มี throttle) ตอบ 57–72 ms คงที่ (request แรก 687 ms เป็นเคสเย็น) · route ที่ไม่อ่าน DB 30 ms → ฐาน framework+proxy ≈ 30 ms และ DB ไม่ได้อยู่ไกล

## ผลวัดรอบ A (2026-12-08 — owner รันบน VPS)

- ✅ **ผ่านครบที่วัดได้:** `bootstrap/cache/` มีแค่ `packages.php services.php` (Config/Routes NOT CACHED ยืนยันแล้ว) · prefork ปัจจุบัน = default Ubuntu (Start 5 / MinSpare 5 / MaxSpare 10 / **MaxRequestWorkers 150** / **MaxConnectionsPerChild 0**) · RSS apache2 **avg 48 MB ต่อ 8 procs** · **RTT 1 ms/query** · virt = **kvm** (swap ทำได้) · ดิสก์ 96G เหลือ 90G (ใช้ 7%)
- ✅ **`.env`:** line 11 = `MOCK_ROUTES_ENABLED=true` (ตรงตาม probe 200 ที่ยืนยันไว้) · **ไม่มี key `*_RETENTION_DAYS`** เลย → server ใช้ default 30/365/90 — ตรงกับ default ของ `config/image_retention.php` จาก ticket 02 เป๊ะ (deploy แล้วพฤติกรรมไม่เปลี่ยน)
- ⚠️ **ความเสี่ยง OOM ยืนยันจริง:** 150 workers × 48 MB ≈ **7.2 GB > RAM 3.8 GB** (ไม่มี swap) — burst แรงพอก็ OOM ได้แน่นอน · ที่ MaxRequestWorkers 40: 40 × 48 = 1.9 GB (×1.4 เผื่อ RSS โต ≈ 2.7 GB < ~2.9 GB ที่เหลือให้ Apache) → **ตัวเลข 40 ที่เสนอไว้ใน section B ตรวจแล้วพอดี ใช้ตามนั้น** (MaxConnectionsPerChild 0 → 1000 ตาม spec)
- ⚠️ **access.log อ่านไม่ได้โดยไม่ใช้ sudo** (`Permission denied`) → **ยังไม่รู้ว่า Apache เห็น IP เดียวหรือไม่** (ผูกตัดสิน ticket 04) — ต้องรันซ้ำด้วย `sudo` · LogFormat ใช้ `%h` ล้วน (ไม่มี `%{X-Forwarded-For}i` ใน log เดิม)
- ⚠️ **ยังไม่พบ scheduler ของ Laravel:** crontab ของ kuhomeadmin ว่าง + systemd ไม่มี schedule/queue service (เห็นแค่ apache2) → น่าจะ **ไม่มีใครรัน `schedule:run`** บน server นี้ — ต้องยืนยันเพิ่ม (`sudo crontab -l` + `sudo -u www-data crontab -l` + `systemctl list-timers --all`) · ถ้าจริง: `CleanupExpiredDrafts` (GC ล้วน — slot ปลอดภัยเพราะ query-time `holdingSlot()` จัดการเอง) และ `app:cleanup-images` ไม่เคยทำงาน → รูปสลิป rejected จะสะสมโดยไม่มี retention ตัด (ต้องตัดสินหลังตรวจเสร็จ)
- 📌 **ตัวเลข RTT 1 ms → อ่าน fog ของ map ล่วงหน้า:** database cache store ของ throttle มีโสหุ้ย ~11 round-trip ≈ **~11 ms/request** — ที่ RTT นี้ **Redis ยังไม่น่าคุ้ม** (ตัดสินจริงเมื่อ burst profile ถูกนิยาม) · sequence lock ถือ ~28 round-trip ≈ **~28 ms/บิล** → throughput สูงสุดผ่าน lock ~35 บิล/วินาที (ก่อนคิด PHP work อื่น)

## A. วัด (read-only — รันก่อนแตะอะไร)

```bash
cd /var/www/ku-home-api
tail -n 3 /var/log/apache2/access.log                      # คอลัมน์แรกซ้ำทุกบรรทัดไหม → proxy
grep -nE "LogFormat" /etc/apache2/apache2.conf | head -4   # ดูว่า log มี X-Forwarded-For ไหม
grep -nE "MOCK_ROUTES_ENABLED|RETENTION" .env
ls bootstrap/cache/                                        # ต้องไม่มี config.php / routes-v7.php
cat /etc/apache2/mods-enabled/mpm_prefork.conf
crontab -l; systemctl list-units --type=service --no-pager | grep -iE "schedule|queue|laravel|apache2"
ps --no-headers -o rss -C apache2 | awk '{s+=$1;n++} END{printf "avg %.0f MB over %d procs\n", s/n/1024, n}'
php artisan tinker --execute "\$t=microtime(true); for(\$i=0;\$i<20;\$i++){\\Illuminate\\Support\\Facades\\DB::select('select 1');} echo round((microtime(true)-\$t)/20*1000,1).' ms/query';"
systemd-detect-virt; df -h /                               # เงื่อนไขก่อนทำ C
```

## B. จำกัด prefork (ไฟล์เดียว 5 ตัวเลข)

1. backup: `sudo tar czf ~/backup-apache2-$(date +%Y%m%d).tgz /etc/apache2`
2. ใน `/etc/apache2/mods-enabled/mpm_prefork.conf` แก้เฉพาะ 5 ตัวเลขภายใน `<IfModule mpm_prefork_module>` — คง wrapper และทุกอย่างอื่นไว้ตามเดิม:

   ```apache
   StartServers             8
   MinSpareServers          8
   MaxSpareServers         16
   MaxRequestWorkers       40
   MaxConnectionsPerChild 1000
   ```

   comment ในไฟล์ Apache ขึ้นต้นบรรทัดด้วย `#` เท่านั้น · ค่า 40 มาจาก `(3.8GB − ~0.9GB สำรองระบบ) ÷ RSS ต่อ process` โดยเผื่อ RSS โต ~40% จากที่วัดใน A ถ้าวัดแล้วได้เลขต่างให้คำนวณใหม่แล้วจดใน Resolution · ไม่ต้องแตะ `ServerLimit` (default 256 ≥ 40)
3. `apachectl configtest` ต้องขึ้น `Syntax OK` — ไม่ผ่านห้าม restart ให้คืนไฟล์จาก backup ก่อน
4. `sudo systemctl restart apache2` แล้วยืนยัน `curl -s -o /dev/null -w "%{http_code}\n" -H "Accept: application/json" https://ku-home.ku.ac.th/backend/api/v1/room-types` ต้อง 200
5. ทางถอย: คืน `mpm_prefork.conf` จาก tarball → `apachectl configtest` → restart

## C. swap 1GB (เมื่อ A บอกว่าไม่ใช่ lxc/openvz และดิสก์เหลือพอ)

```bash
sudo fallocate -l 1G /swapfile && sudo chmod 600 /swapfile
sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
echo 'vm.swappiness=10' | sudo tee /etc/sysctl.d/99-kuhome.conf && sudo sysctl --system
```

## D. ปิด mock route บน server

ตั้ง `MOCK_ROUTES_ENABLED=false` ใน `.env` ของ server (ไม่ต้อง `config:clear` เพราะไม่ได้เปิด config cache — ยืนยันจากผล `ls bootstrap/cache/` ใน A) แล้วยืนยัน `GET /api/v1/mock/availability-ranges` ตอบ 404 · ก่อนปิดเช็กกับทีม frontend ว่าไม่มีหน้าบน prod ที่ยังเรียก route นี้ · ฝั่ง repo เป็นของ ticket 03

## ห้ามใน ticket นี้

สลับ php-fpm / mpm_event · เปิด `config:cache` / `route:cache` · ติดตั้ง Redis (รอตัดสินจากผล RTT — อยู่ใน Not yet specified ของ map) · OPcache JIT / `validate_timestamps=0` · เปลี่ยน pooler ของ DB · load test ผ่าน domain `ku-home.ku.ac.th` · แก้ `.env` อื่นที่ไม่ใช่ mock flag

## Resolution ต้องบันทึก (ticket 04 และ fog ของ Redis รอตัวเลขเหล่านี้)

- IP ที่ Apache เห็น: เป็น IP เดียวทุกบรรทัดไหม + ค่า IP นั้น + มี `X-Forwarded-For` ส่งมาไหม
- RTT: ___ ms/query
- prefork ก่อนแก้ → หลังแก้ (`MaxRequestWorkers` ที่ตั้ง + RSS ที่วัด) + swap เพิ่มได้ไหม
- `.env`: mock flag ก่อน/หลัง · มี key `*_RETENTION_DAYS` ไหม
- scheduler: มี cron/schedule service ไหม

## Resolution

**ปิดงาน 2026-12-08 (owner รันบน VPS ครบ A–D — orchestrator บันทึกผล):**

- **IP ที่ Apache เห็น:** `sudo tail access.log` ยืนยัน **IP เดียว `158.108.224.12` ทุกบรรทัด** (UA จริงของ client หลากหลาย — iPhone/Facebook browser — จึงเป็น reverse proxy ของ KU ที่คั่นอยู่ ไม่ใช่ client ตัวเดียว) → โจทย์ ticket 04 ยืนยัน: `Request::ip()` = IP proxy ทำให้ throttle นับรวมทั้งเว็บ · LogFormat ใช้ `%h` ล้วน — log ไม่จด `X-Forwarded-For` (ตรวจ header ที่ proxy ส่งมาตอน implement 04)
- **RTT: 1 ms/query** (20 × `select 1` ผ่าน tinker)
- **prefork ก่อนแก้ → หลังแก้:** `5/5/10/150/0` → **`8/8/16/40/1000`** (backup `~/backup-apache2-20261208.tgz` → sed 5 ค่า → `apachectl configtest` = Syntax OK → restart → curl room-types = **200**) · RSS ที่วัด avg **48 MB ต่อ 8 procs** → 40 × 48 = 1.9 GB (×1.4 เผื่อโต ≈ 2.7 GB < ~2.9 GB ที่เหลือให้ Apache) พอดีตามสูตร · **swap 1 GB เพิ่มสำเร็จ** (fstab + `vm.swappiness=10` — `free -h` ยืนยัน 1.0Gi)
- **`.env`:** mock flag `true → false` — `/mock/availability-ranges` = **404** + room-types = **200** ✓ (ไม่ต้อง config:clear — bootstrap/cache ว่าง) · **ไม่มี key `*_RETENTION_DAYS`** → server ใช้ default 30/365/90 ตรงกับ `config/image_retention.php` (ticket 02) เป๊ะ
- **Scheduler: ไม่มีจริง** — root/www-data crontab ว่าง + `systemctl list-timers` ไม่มี schedule/queue ของ Laravel → **`schedule:run` ไม่เคยรันบน server นี้**: `CleanupExpiredDrafts` (GC ล้วน) และ `app:cleanup-images` ไม่เคยทำงาน → สลิป rejected/รูป orphan สะสมโดยไม่มี retention ตัด (slot ไม่กระทบ — ปลอดภัยที่ query-time `holdingSlot()`) — **ยกไปตัดสินกับ owner นอก ticket** (ติดตั้ง cron scheduler หรือไม่)
- **ผลต่อ fog ของ map:** RTT 1 ms → **Redis ยังไม่น่าคุ้ม** (~11 ms/request โสหุ้ยของ database cache store — ตัดสินจริงเมื่อ burst profile ถูกนิยาม) · sequence lock ถือ ~28 round-trip ≈ **~28 ms/บิล** → เพดานผ่าน lock ~35 บิล/วินาที

**ผูก ticket 04:** evidence ครบ — IP เดียวยืนยันแล้ว → **04 ปลดล็อก** · เงื่อนไขยกเลิก "transparent proxy" ไม่เกิด
