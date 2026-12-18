<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * คืนลูกจ้างที่ "แสดงคู่" ในมติต่ออายุ (2026-12-18 เจ้าของ)
 *
 * migration 2026_12_09_120000_end_dual_listed_renewal_links เอาลูกจ้างที่ยังอยู่มติลงทะเบียนออกจากแถบมติต่ออายุ
 * (และย้ายคนที่ลงทะเบียนเสร็จแล้วออกจากมติลงทะเบียน) — เจ้าของยืนยัน: สองเมนูเป็นงานคนละส่วน คนเดียวกันอยู่ทั้งสองเมนูพร้อมกันได้
 * คำสั่งนี้คืนสภาพเดิมจากไฟล์สำรองที่ migration เขียนไว้ (storage/app/private/backups/employee_renewal_links_*.json):
 *
 *  A. คนที่ยังอยู่มติลงทะเบียน (registration_*) → ใส่แถวแสดงคู่กลับ (สถานะ/วันเสร็จในแถบต่ออายุตามไฟล์สำรอง)
 *  B. คนที่ถูกย้ายจากมติลงทะเบียน (ตอนนี้เป็นลูกจ้างของแถบต่ออายุนั้น) → กลับเป็น "ลงทะเบียนเสร็จแล้ว" ในแถบลงทะเบียนเดิม
 *     + แสดงคู่ในแถบต่ออายุ โดยใช้สถานะต่ออายุ "ปัจจุบัน" (งานที่ทำต่อหลังย้ายไม่หาย)
 *     แถบลงทะเบียนเดิมหาจากข้อมูลของแถบที่ยังอยู่ (ขั้นงานที่ติ๊ก / วันนัด / เลขคำขอ / ทีม) — หาไม่ได้ = ไม่แตะ แจ้งในรายงาน
 *  C. คนที่ถูกย้ายหลังจากนั้นด้วยกติกาใหม่ (ไม่อยู่ในไฟล์สำรอง): เป็นลูกจ้างต่ออายุ แต่มีขั้นงานในแถบลงทะเบียน และแก้ไขหลัง 9 ธ.ค. → ทำแบบ B
 *  ขั้นงาน วันนัด เลขคำขอ ทีม ของแต่ละแถบเก็บแยกตามแถบอยู่แล้ว → กลับมาครบเอง
 *
 * ค่าเริ่มต้น = ดูอย่างเดียว (ไม่แก้อะไร) · --apply = ทำจริง (สำรองสภาพก่อนแก้ไว้ที่ backups/restore_dual_links_*.json ก่อน)
 */
class RestoreDualListedRenewal extends Command
{
    protected $signature = 'renewal:restore-dual-links {--file= : ไฟล์สำรองใน storage/app/private (ไม่ใส่ = ไฟล์ล่าสุด)} {--since=2026-12-09 : ข้อ C: แก้ไขตั้งแต่วันนี้} {--apply : ทำจริง}';

    protected $description = 'คืนลูกจ้างที่แสดงคู่ในมติต่ออายุ ที่ถูกเอาออกตอน 9 ธ.ค. (ค่าเริ่มต้นดูอย่างเดียว)';

    private const REG = ['registration_pending', 'registration_completed', 'registration_cancelled'];

    private const REN = ['renewal_pending', 'renewal_completed', 'renewal_cancelled'];

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $file = $this->option('file') ?: collect($disk->files('backups'))->filter(fn ($f) => str_contains(basename($f), 'employee_renewal_links_'))->sort()->last();
        $links = collect();
        if ($file) {
            if (! $disk->exists($file)) {
                $this->error("ไม่พบไฟล์ {$file}");

                return self::FAILURE;
            }
            $links = collect(json_decode($disk->get($file), true) ?: []);
            $this->line("ไฟล์สำรอง: {$file} ({$links->count()} แถว)");
        } else {
            $this->warn('ไม่พบไฟล์สำรอง employee_renewal_links_*.json — ทำได้แค่ข้อ C');
        }

        $tabs = DB::table('resolution_tabs')->get(['id', 'name', 'type', 'deleted_at'])->keyBy('id');
        $plan = ['A' => [], 'B' => [], 'C' => [], 'skip' => []];
        $empIds = $links->pluck('employee_id')->unique();
        $emps = DB::table('employees')->whereIn('id', $empIds)->get()->keyBy('id');

        foreach ($links->groupBy('employee_id') as $empId => $rows) {
            $e = $emps[$empId] ?? null;
            $name = $e ? ($e->employeeNameEn ?: $e->employeeNameTh) : "#{$empId}";
            if (! $e || $e->deleted_at) {
                $plan['skip'][] = [$empId, $name, 'ลูกจ้างถูกลบแล้ว'];

                continue;
            }
            $rows = $rows->filter(fn ($l) => isset($tabs[$l['resolution_tab_id']]) && ! $tabs[$l['resolution_tab_id']]->deleted_at)->values();
            if ($rows->isEmpty()) {
                $plan['skip'][] = [$empId, $name, 'แถบมติต่ออายุเดิมถูกลบแล้ว'];

                continue;
            }
            if (in_array($e->status, self::REG, true)) {
                $plan['A'][] = ['emp' => $e, 'name' => $name, 'links' => $rows->all()];

                continue;
            }
            $movedTo = $rows->firstWhere('resolution_tab_id', (int) $e->resolution_tab_id);
            if (in_array($e->status, self::REN, true) && $movedTo) {
                $reg = $this->registrationTab((int) $empId, $tabs);
                $reg ? $plan['B'][] = ['emp' => $e, 'name' => $name, 'links' => $rows->all(), 'reg' => $reg]
                    : $plan['skip'][] = [$empId, $name, 'ย้ายไปต่ออายุแล้ว แต่หาแถบมติลงทะเบียนเดิมไม่เจอ (ไม่แตะ)'];

                continue;
            }
            $plan['skip'][] = [$empId, $name, 'สถานะเปลี่ยนไปแล้ว ('.($e->status ?: 'ไม่มีมติ').') — ไม่แตะ'];
        }

        // C: ย้ายหลังจากนั้นด้วยกติกาใหม่ (ไม่อยู่ในไฟล์สำรอง)
        $since = Carbon::parse((string) $this->option('since'))->startOfDay();
        $regTabIds = $tabs->where('type', 'registration')->keys();
        $candidates = DB::table('employees')->whereNull('deleted_at')->whereIn('status', ['renewal_pending', 'renewal_completed'])
            ->where('updated_at', '>=', $since)->whereNotIn('id', $empIds)
            ->whereExists(fn ($q) => $q->from('employee_registration_status as ers')->join('registration_steps as rs', 'rs.id', '=', 'ers.registration_step_id')
                ->whereColumn('ers.employee_id', 'employees.id')->whereIn('rs.resolution_tab_id', $regTabIds))
            ->whereNotExists(fn ($q) => $q->from('employee_renewal_links as l')->whereColumn('l.employee_id', 'employees.id'))
            ->get();
        foreach ($candidates as $e) {
            $reg = $this->registrationTab((int) $e->id, $tabs);
            if ($reg) {
                $plan['C'][] = ['emp' => $e, 'name' => $e->employeeNameEn ?: $e->employeeNameTh,
                    'links' => [['employee_id' => $e->id, 'resolution_tab_id' => (int) $e->resolution_tab_id, 'status' => $e->status]], 'reg' => $reg];
            }
        }

        $this->report($plan, $tabs);
        if (! $this->option('apply')) {
            $this->warn('ยังไม่ได้แก้อะไร — ตรวจแล้วรันอีกครั้งพร้อม --apply');

            return self::SUCCESS;
        }

        $this->apply($plan, $disk);

        return self::SUCCESS;
    }

    /** แถบมติลงทะเบียนเดิม: แถบลงทะเบียนที่มีข้อมูลของลูกจ้างคนนี้ล่าสุด (ขั้นงาน → วันนัด → เลขคำขอ → ทีม) */
    private function registrationTab(int $empId, $tabs): ?int
    {
        $ok = fn ($id) => $id && isset($tabs[$id]) && $tabs[$id]->type === 'registration' && ! $tabs[$id]->deleted_at;
        $id = DB::table('employee_registration_status as ers')->join('registration_steps as rs', 'rs.id', '=', 'ers.registration_step_id')
            ->where('ers.employee_id', $empId)->whereIn('rs.resolution_tab_id', $tabs->where('type', 'registration')->keys())
            ->orderByDesc('ers.completed_at')->orderByDesc('ers.id')->value('rs.resolution_tab_id');
        if ($ok($id)) {
            return (int) $id;
        }
        foreach (['employee_appointments', 'employee_request_numbers', 'employee_team_assignments'] as $t) {
            $id = DB::table($t)->where('employee_id', $empId)->whereIn('resolution_tab_id', $tabs->where('type', 'registration')->keys())->orderByDesc('id')->value('resolution_tab_id');
            if ($ok($id)) {
                return (int) $id;
            }
        }

        return null;
    }

    /**
     * สรุปตัวเลขขึ้นก่อน (หน้าต่าง Run Now ของ Plesk ตัดข้อความยาวทิ้ง) · รายชื่อเต็มเขียนลงไฟล์
     * storage/logs/restore-dual-links-report.txt (เปิดดูได้ใน File Manager)
     */
    private function report(array $plan, $tabs): void
    {
        $tab = fn ($id) => $tabs[$id]->name ?? "#{$id}";
        $why = collect($plan['skip'])->countBy(fn ($r) => preg_replace('/\s*\(.*$/u', '', $r[2]));
        $this->line('สรุป: A='.count($plan['A']).' B='.count($plan['B']).' C='.count($plan['C']).' ไม่แตะ='.count($plan['skip']));
        foreach ($why as $reason => $n) {
            $this->line("  ไม่แตะ {$n} คน: {$reason}");
        }
        $this->line('A = ยังอยู่มติลงทะเบียน → แสดงคู่ในมติต่ออายุกลับมา · B/C = ถูกย้ายออกจากมติลงทะเบียน → กลับมติลงทะเบียน (เสร็จแล้ว) + อยู่ต่ออายุต่อ');

        $out = ['คืนแสดงคู่มติต่ออายุ — รายชื่อ ('.now()->format('d/m/Y H:i').')', ''];
        $out[] = 'A. ยังอยู่มติลงทะเบียน → แสดงคู่ในมติต่ออายุกลับมา: '.count($plan['A']).' คน';
        foreach ($plan['A'] as $p) {
            $out[] = "  #{$p['emp']->id}\t{$p['name']}\t{$p['emp']->status}\t".collect($p['links'])->map(fn ($l) => $tab($l['resolution_tab_id']).' ('.$l['status'].')')->implode(', ');
        }
        foreach (['B' => 'ถูกย้ายออกจากมติลงทะเบียนตอนรัน migration', 'C' => 'ถูกย้ายหลังจากนั้น (ไม่อยู่ในไฟล์สำรอง)'] as $k => $label) {
            $out[] = '';
            $out[] = "{$k}. {$label} → กลับเป็นลงทะเบียนเสร็จแล้ว + แสดงคู่ในต่ออายุ: ".count($plan[$k]).' คน';
            foreach ($plan[$k] as $p) {
                $out[] = "  #{$p['emp']->id}\t{$p['name']}\tต่ออายุตอนนี้: ".$tab($p['emp']->resolution_tab_id)." ({$p['emp']->status})\tกลับ: ".$tab($p['reg']);
            }
        }
        $out[] = '';
        $out[] = 'ไม่แตะ: '.count($plan['skip']).' คน';
        foreach ($plan['skip'] as [$id, $name, $reason]) {
            $out[] = "  #{$id}\t{$name}\t{$reason}";
        }
        $file = storage_path('logs/restore-dual-links-report.txt');
        @file_put_contents($file, implode("\n", $out)."\n");
        $this->line('รายชื่อเต็ม: storage/logs/restore-dual-links-report.txt');
    }

    private function apply(array $plan, $disk): void
    {
        $now = now();
        $backup = 'backups/restore_dual_links_'.$now->format('Ymd_His').'.json';
        $ids = collect([...$plan['A'], ...$plan['B'], ...$plan['C']])->pluck('emp.id')->unique()->values();
        $disk->put($backup, json_encode([
            'employees' => DB::table('employees')->whereIn('id', $ids)->get(['id', 'status', 'resolution_tab_id', 'resolution_completed_at', 'resolution_settings_applied']),
            'links' => DB::table('employee_renewal_links')->whereIn('employee_id', $ids)->get(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $put = function (array $l, array $override = []) use ($now) {
            $row = array_merge([
                'status' => $l['status'] ?? 'renewal_pending',
                'resolution_completed_at' => $l['resolution_completed_at'] ?? null,
                'resolution_settings_applied' => (bool) ($l['resolution_settings_applied'] ?? false),
                'created_at' => $l['created_at'] ?? $now, 'updated_at' => $now,
            ], $override);
            DB::table('employee_renewal_links')->updateOrInsert(['employee_id' => $l['employee_id'], 'resolution_tab_id' => $l['resolution_tab_id']], $row);
        };

        $n = ['A' => 0, 'B' => 0, 'C' => 0];
        DB::transaction(function () use ($plan, $put, &$n) {
            foreach ($plan['A'] as $p) {
                foreach ($p['links'] as $l) {
                    $exists = DB::table('employee_renewal_links')->where('employee_id', $l['employee_id'])->where('resolution_tab_id', $l['resolution_tab_id'])->exists();
                    if (! $exists) {
                        $put($l);
                    }
                }
                $n['A']++;
            }
            foreach (['B', 'C'] as $k) {
                foreach ($plan[$k] as $p) {
                    $e = $p['emp'];
                    foreach ($p['links'] as $l) {
                        if ((int) $l['resolution_tab_id'] === (int) $e->resolution_tab_id) {
                            // แถบที่ถูกย้ายเข้าไป: ใช้สถานะต่ออายุปัจจุบัน (งานที่ทำต่อหลังย้ายไม่หาย)
                            $done = $e->status === 'renewal_completed';
                            $put($l, ['status' => $e->status, 'resolution_completed_at' => $done ? $e->resolution_completed_at : null,
                                'resolution_settings_applied' => $done ? (bool) $e->resolution_settings_applied : false]);
                        } else {
                            $put($l);
                        }
                    }
                    $regDone = DB::table('employee_registration_status as ers')->join('registration_steps as rs', 'rs.id', '=', 'ers.registration_step_id')
                        ->where('ers.employee_id', $e->id)->where('rs.resolution_tab_id', $p['reg'])->max('ers.completed_at');
                    // DB::table = ไม่ปลุก observer (ไม่ดึงเข้า/ย้ายแถบซ้ำ)
                    // ต่ออายุยังไม่เสร็จ = ค่าวันเสร็จ/ตั้งค่าแล้ว ของลงทะเบียนเดิมยังไม่ถูกทับ → เก็บไว้ · เสร็จแล้ว = ถูกทับ → ใช้วันติ๊กขั้นสุดท้ายของแถบลงทะเบียน
                    $overwritten = $e->status === 'renewal_completed' || ! $e->resolution_completed_at;
                    DB::table('employees')->where('id', $e->id)->update([
                        'status' => 'registration_completed', 'resolution_tab_id' => $p['reg'],
                        'resolution_completed_at' => $overwritten ? ($regDone ?? $e->resolution_completed_at ?? now()) : $e->resolution_completed_at,
                        'resolution_settings_applied' => $overwritten ? true : (bool) $e->resolution_settings_applied,
                    ]);
                    $n[$k]++;
                }
            }
        });

        $msg = "restore_dual_links: A={$n['A']} B={$n['B']} C={$n['C']} backup={$backup}";
        Log::info($msg);
        $this->info("เสร็จแล้ว — แสดงคู่กลับ {$n['A']} คน · คืนมติลงทะเบียน+แสดงคู่ ".($n['B'] + $n['C'])." คน · สำรองสภาพก่อนแก้ไว้ที่ storage/app/private/{$backup}");
    }
}
