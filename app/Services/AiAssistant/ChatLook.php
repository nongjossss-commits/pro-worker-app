<?php

namespace App\Services\AiAssistant;

use App\Models\AiChatIntake;
use App\Models\AiRequest;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * ส่งไฟล์มาให้ AI ดู / ถาม (2026-12-17)
 *
 * ไม่ใช่ทุกไฟล์ที่แนบในแชทคือคำสั่งงาน — บางทีผู้ใช้อยากให้ดูว่ารูปมีอะไร ผิดตรงไหน
 * เป็นตัวอย่างที่ถูกไหม หรือส่งไว้ใช้ประกอบงานรอบหลัง (ChatIntake::purpose)
 * ข้อความแบบ "ดู" เข้าคิวผู้ช่วย AI ตามปกติ + รายการไฟล์ → เครื่อง AI ในออฟฟิศโหลดรูปไปให้โมเดลดูแล้วตอบ
 * Excel / CSV: อ่านเป็นตัวอักษรให้ที่นี่เลย (โมเดลอ่านตารางจากตัวอักษรได้แม่นกว่ารูป)
 * ไม่บันทึกอะไร · ไฟล์ยังเก็บไว้ให้สั่งงานต่อได้ (AiAssistantController::KEEP_HOURS)
 */
class ChatLook
{
    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'pdf'];

    public const MAX_FILES = 8;

    /** ส่วน "look" ของงานที่ส่งให้เครื่อง AI — null = ไม่ใช่งานดูไฟล์ */
    public static function payload(AiRequest $r): ?array
    {
        $in = self::intake($r);
        if (! $in) {
            return null;
        }
        $files = [];
        $sheets = [];
        foreach (array_slice($in->files ?? [], 0, 30) as $n => $f) {
            $ext = strtolower($f['ext'] ?? '');
            if (in_array($ext, self::IMAGE_EXT, true) && count($files) < self::MAX_FILES) {
                $files[] = ['n' => $n, 'name' => $f['name'], 'ext' => $ext, 'size' => (int) ($f['size'] ?? 0)];
            } elseif (in_array($ext, ChatIntake::SHEET_EXT, true) && count($sheets) < 3) {
                $sheets[] = ['name' => $f['name'], 'text' => self::sheetText($f['path'])];
            }
        }

        return [
            'question' => (string) ($r->data['look']['question'] ?? ''),
            'files' => $files,
            'sheets' => $sheets,
            'more' => max(0, count($in->files ?? []) - count($files) - count($sheets)),
        ];
    }

    /** ไฟล์ที่ n ของงานดูไฟล์นี้ (เฉพาะรูป/PDF ที่อยู่ในรายการ) */
    public static function file(AiRequest $r, int $n): ?array
    {
        $in = self::intake($r);
        $f = $in ? (($in->files ?? [])[$n] ?? null) : null;
        if (! $f || ! in_array(strtolower($f['ext'] ?? ''), self::IMAGE_EXT, true) || ! Storage::disk(AiChatIntake::DISK)->exists($f['path'])) {
            return null;
        }

        return $f;
    }

    /** ตอบเสร็จ: เก็บ look ไว้ (ถามต่อได้) + ปุ่มทำงานต่อกับไฟล์ชุดนี้ ตามสิทธิ์ของคนที่ถาม */
    public static function after(AiRequest $r): array
    {
        $out = ['look' => $r->data['look']];
        $in = self::intake($r);
        if (! $in || ! $r->user) {
            return $out;
        }
        $choices = array_values(array_filter(ChatIntake::actionChoices($r->user, $in->files ?? []),
            fn ($c) => ! in_array($c['value'], ['look', 'keep'], true)));
        if ($choices) {
            $out['intake'] = ['id' => $in->id, 'status' => 'asking', 'ask' => ['key' => 'action', 'question' => '', 'choices' => $choices]];
        }

        return $out;
    }

    private static function intake(AiRequest $r): ?AiChatIntake
    {
        $id = (int) ($r->data['look']['intake'] ?? 0);
        if (! $id) {
            return null;
        }
        $in = AiChatIntake::find($id);

        return $in && $in->user_id === $r->user_id && $in->status === 'asking' ? $in : null;
    }

    /** Excel / CSV → ตัวอักษร (แผ่นแรก ๆ ไม่เกิน 60 แถว × 20 คอลัมน์) */
    private static function sheetText(string $path): string
    {
        try {
            $book = IOFactory::load(Storage::disk(AiChatIntake::DISK)->path($path));
            $out = [];
            foreach (array_slice($book->getAllSheets(), 0, 3) as $sheet) {
                $out[] = '['.$sheet->getTitle().']';
                $rows = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = [];
                    foreach ($row->getCellIterator() as $k => $cell) {
                        if (count($cells) >= 20) {
                            break;
                        }
                        $cells[] = Str::limit(trim((string) $cell->getFormattedValue()), 60, '…');
                    }
                    if (implode('', $cells) === '') {
                        continue;
                    }
                    $out[] = implode("\t", $cells);
                    if (++$rows >= 60) {
                        $out[] = '… ('.__('more rows').')';
                        break;
                    }
                }
            }

            return Str::limit(implode("\n", $out), 6000, "\n…");
        } catch (Throwable $e) {
            return '('.__('This file could not be read').')';
        }
    }
}
