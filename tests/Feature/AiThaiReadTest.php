<?php

namespace Tests\Feature;

use App\Services\AiAssistant\DocDraft;
use Tests\TestCase;

class AiThaiReadTest extends TestCase
{
    private function file(array $thai): array
    {
        return ['file' => 'x.pdf', 'owner' => 'CHU DINH HUNG', 'pages' => [], 'thai' => $thai];
    }

    public function test_thai_name_and_job_title_fill_as_unsure(): void
    {
        $d = DocDraft::build($this->file([
            'name_th' => ['value' => 'ชู ดินห์ ฮุง', 'pages' => 1, 'others' => []],
            'position_th' => ['value' => 'กรรมกร', 'pages' => 1, 'others' => []],
        ]));
        $this->assertSame('ชู ดินห์ ฮุง', $d['fields']['employeeNameTh']);
        $this->assertSame('กรรมกร', $d['fields']['job_title']);
        $this->assertContains('employeeNameTh', $d['unsure'], 'AI-read Thai is always marked for a person to check');
        $this->assertContains('job_title', $d['unsure']);
    }

    public function test_pages_that_disagree_fill_nothing(): void
    {
        $d = DocDraft::build($this->file([
            'name_th' => ['value' => 'สิรัก นเหบ', 'pages' => 1, 'others' => ['สิรัก เญบ']],
        ]));
        $this->assertNull($d['fields']['employeeNameTh']);
        $this->assertNull(DocDraft::build($this->file([]))['fields']['job_title']);
    }
}
