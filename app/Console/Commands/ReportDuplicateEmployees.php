<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ProductionItem;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * รายงานลูกจ้างซ้ำ (อ่านอย่างเดียว ไม่แก้/ไม่ลบอะไร) — 2026-12-22
 * กลุ่มที่เลขพาสปอร์ต/เลขประจำตัว/เลขบัตรชมพู/เลขใบอนุญาตทำงาน ตรงกัน พร้อมเวลาที่สร้างแต่ละรายการ ห่างกันเท่าไร ใครสร้าง จากเครื่องไหน
 * ห่างกันเป็นวินาที–ไม่กี่นาที = กดซ้ำ / กดบันทึกใหม่หลังหน้าจอขึ้น error (สาเหตุที่ EmployeeCreateGuard ป้องกันแล้ว)
 * พิมพ์สรุปก่อน (หน้าต่าง Plesk ตัดข้อความยาว) · รายละเอียดทั้งหมดอยู่ที่ storage/logs/duplicate-employees-report.txt
 */
class ReportDuplicateEmployees extends Command
{
    protected $signature = 'employees:duplicates {--since= : นับเฉพาะกลุ่มที่มีรายการสร้างตั้งแต่วันที่นี้ (YYYY-MM-DD)}';

    protected $description = 'รายงานลูกจ้างที่ข้อมูลซ้ำ พร้อมเวลาสร้าง/ผู้สร้าง เพื่อหาสาเหตุ (อ่านอย่างเดียว)';

    private const FIELDS = ['employeePassport' => 'พาสปอร์ต', 'employee_id_number' => 'เลขประจำตัว', 'pinkCardNo' => 'บัตรชมพู', 'employeeWorkPermit' => 'ใบอนุญาตทำงาน'];

    public function handle(): int
    {
        $since = $this->option('since') ? Carbon::parse($this->option('since'))->startOfDay() : null;
        $rows = Employee::withoutGlobalScopes()->whereNull('deleted_at')
            ->get(array_merge(['id', 'employeeNameEn', 'employeeNameTh', 'employer_id', 'created_at', 'terminated_at', 'resolution_tab_id', 'status'], array_keys(self::FIELDS)));

        // จับกลุ่มด้วยเลขเอกสารที่ตัดช่องว่าง/ขีดแล้ว (คนเดียวกันอยู่กลุ่มเดียว แม้ซ้ำหลายเลข)
        $parent = [];
        $find = function ($x) use (&$parent, &$find) {
            return ($parent[$x] ?? $x) === $x ? $x : ($parent[$x] = $find($parent[$x]));
        };
        $owner = [];
        foreach ($rows as $e) {
            foreach (self::FIELDS as $f => $label) {
                $n = \App\Services\EmployeeCreateGuard::normalize($e->{$f});
                if ($n === '') {
                    continue;
                }
                $k = $f.':'.$n;
                if (isset($owner[$k])) {
                    $parent[$find($e->id)] = $find($owner[$k]);
                } else {
                    $owner[$k] = $e->id;
                }
            }
        }
        $groups = $rows->groupBy(fn ($e) => $find($e->id))->filter(fn ($g) => $g->count() > 1);
        if ($since) {
            $groups = $groups->filter(fn ($g) => $g->contains(fn ($e) => $e->created_at && $e->created_at->gte($since)));
        }

        $ids = $groups->flatten()->pluck('id');
        $logs = ActivityLog::with('user:id,name')->where('subject_type', Employee::class)->where('action', 'create')
            ->whereIn('subject_id', $ids)->get()->keyBy('subject_id');
        $inJobs = ProductionItem::whereIn('employee_id', $ids)->selectRaw('employee_id, count(*) as n')->groupBy('employee_id')->pluck('n', 'employee_id');
        $employers = \App\Models\Employer::withoutGlobalScopes()->whereIn('id', $groups->flatten()->pluck('employer_id')->filter()->unique())
            ->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix'])->keyBy('id');

        $fast = $slow = 0;
        $byUser = [];
        $bySource = [];
        $lines = [];
        foreach ($groups->sortByDesc(fn ($g) => $g->max('created_at')) as $root => $g) {
            $g = $g->sortBy('created_at')->values();
            $first = $g->first()->created_at;
            $gap = $g->last()->created_at && $first ? $first->diffInSeconds($g->last()->created_at) : null;
            $isFast = $gap !== null && $gap <= 600;
            $isFast ? $fast++ : $slow++;
            $same = [];
            foreach (self::FIELDS as $f => $label) {
                foreach ($g->groupBy(fn ($e) => \App\Services\EmployeeCreateGuard::normalize($e->{$f})) as $n => $sub) {
                    if ($n !== '' && $sub->count() > 1) {
                        $same[] = $label.' '.$sub->first()->{$f};
                    }
                }
            }
            $lines[] = sprintf('■ %s · %d รายการ · ห่างกัน %s%s', implode(', ', $same) ?: 'เลขเอกสารตรงกัน',
                $g->count(), $gap === null ? '?' : $this->span($gap), $isFast ? '  ← น่าจะกดซ้ำ/บันทึกซ้ำ' : '');
            foreach ($g as $e) {
                $log = $logs[$e->id] ?? null;
                $user = $log?->user?->name ?? '-';
                $src = $log?->properties['source']['route'] ?? null;
                if ($isFast) {
                    $byUser[$user] = ($byUser[$user] ?? 0) + 1;
                    if ($src) {
                        $bySource[$src] = ($bySource[$src] ?? 0) + 1;
                    }
                }
                $lines[] = sprintf('   #%d %s · %s · สร้าง %s โดย %s%s · งาน Workflow %d%s%s%s',
                    $e->id, $e->employeeNameEn ?: $e->employeeNameTh, $employers[$e->employer_id]->display_name ?? '-',
                    $e->created_at?->format('d/m/Y H:i:s') ?? '?', $user, $log?->ip_address ? ' ('.$log->ip_address.')' : '',
                    (int) ($inJobs[$e->id] ?? 0), $e->resolution_tab_id ? ' · มติ #'.$e->resolution_tab_id : '',
                    $e->terminated_at ? ' · แจ้งออกแล้ว' : '', $src ? ' · จาก '.$src : '');
            }
        }

        $summary = sprintf('สรุป: กลุ่มซ้ำ %d กลุ่ม (%d รายการ) · สร้างห่างกันไม่เกิน 10 นาที %d กลุ่ม (กดซ้ำ/บันทึกซ้ำ) · ห่างกันนานกว่านั้น %d กลุ่ม',
            $groups->count(), $groups->sum->count(), $fast, $slow);
        $who = collect($byUser)->sortDesc()->map(fn ($n, $u) => "{$u} {$n}")->implode(', ');
        $out = [$summary];
        if ($who !== '') {
            $out[] = 'ผู้สร้างในกลุ่มที่กดซ้ำ: '.$who;
        }
        if ($bySource) {
            $out[] = 'เมนูที่สร้าง (เฉพาะรายการหลัง 22/12/2026): '.collect($bySource)->sortDesc()->map(fn ($n, $s) => "{$s} {$n}")->implode(', ');
        }
        $path = storage_path('logs/duplicate-employees-report.txt');
        file_put_contents($path, implode("\n", array_merge($out, [''], $lines))."\n");
        foreach ($out as $l) {
            $this->line($l);
        }
        $this->line('รายละเอียดทุกกลุ่ม: '.$path.' (ไม่ได้แก้หรือลบข้อมูลใด ๆ)');
        foreach (array_slice($lines, 0, 12) as $l) {
            $this->line($l);
        }

        return self::SUCCESS;
    }

    private function span(int $s): string
    {
        return match (true) {
            $s < 60 => $s.' วินาที',
            $s < 3600 => intdiv($s, 60).' นาที '.($s % 60).' วินาที',
            $s < 86400 => intdiv($s, 3600).' ชม. '.intdiv($s % 3600, 60).' นาที',
            default => intdiv($s, 86400).' วัน',
        };
    }
}
