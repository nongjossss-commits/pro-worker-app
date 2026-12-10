<?php

namespace Tests\Feature;

use App\Services\AiAssistant\DocDraft;
use Tests\TestCase;

/** 2026-12-09 — รูปถ่ายที่แนบมาในไฟล์ (เช่น รูปพื้นฟ้า) ต้องถูกใช้ก่อนรูปที่ตัดจากพาสปอร์ต */
class AiDocPhotoTest extends TestCase
{
    public function test_attached_photo_wins_over_passport_crop(): void
    {
        $file = ['file' => 'x.pdf', 'owner' => 'SAW HTOO', 'pages' => [
            ['page' => 1, 'type' => 'photo', 'image' => 'pages/x-1.jpg', 'crops' => [['file' => 'crops/x-1-photo.jpg', 'how' => 'photo_page']]],
            ['page' => 2, 'type' => 'ci_book', 'source' => 'mrz', 'image' => 'pages/x-2.jpg', 'crops' => [['file' => 'crops/x-2-photo.jpg', 'how' => 'photo']]],
        ]];
        $d = DocDraft::build($file);
        $this->assertSame('crops/x-1-photo.jpg', $d['photo']);
        $this->assertNotContains(1, array_column($d['loose'], 'page'), 'the photo page is used, not left unattached');

        unset($file['pages'][0]);
        $this->assertSame('crops/x-2-photo.jpg', DocDraft::build(['pages' => array_values($file['pages'])] + $file)['photo']);
    }

    /** 2026-12-10 — รูปที่การ์ดจอทำให้ชัดขึ้น: เสนอเป็นตัวเลือกคู่กับรูปเดิม (ไม่แทนที่) */
    public function test_sharpened_photo_is_offered_next_to_the_original(): void
    {
        $file = ['file' => 'x.pdf', 'owner' => 'SAW HTOO', 'pages' => [
            ['page' => 1, 'type' => 'passport', 'source' => 'mrz', 'image' => 'pages/x-1.jpg', 'crops' => [['file' => 'crops/x-1-photo.jpg', 'how' => 'photo', 'sharp' => 'crops/x-1-photo-sharp.jpg']]],
        ]];
        $d = DocDraft::build($file);
        $this->assertSame('crops/x-1-photo.jpg', $d['photo'], 'the original stays the default');
        $this->assertSame('crops/x-1-photo-sharp.jpg', $d['photo_sharp']);

        unset($file['pages'][0]['crops'][0]['sharp']);
        $this->assertNull(DocDraft::build($file)['photo_sharp']);
    }
}
