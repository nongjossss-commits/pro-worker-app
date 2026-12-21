<?php

namespace Tests\Feature;

use App\Models\AiDocGuide;
use App\Models\User;
use App\Models\WorkPermitType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-21 — สมุดคู่มือเอกสาร AI ขั้น 1: คนสอน AI ทีละแบบเอกสาร (หน้าตัวอย่าง + กรอบไฮไลต์ + ช่วงที่ใช้ได้) */
class AiDocGuideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Role::findOrCreate('staff');
        foreach (['use-ai-assistant', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
    }

    private function teacher(array $perms = ['use-ai-assistant', 'edit-employees']): User
    {
        $u = User::factory()->create();
        $u->assignRole('staff');
        $u->givePermissionTo($perms);

        return $u;
    }

    private function png(int $w = 800, int $h = 500): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        $p = tempnam(sys_get_temp_dir(), 'g').'.png';
        imagepng($im, $p);

        return new UploadedFile($p, 'wp-front.png', 'image/png', null, true);
    }

    public function test_teach_a_document_type_with_pages_and_boxes(): void
    {
        $u = $this->teacher();
        $type = WorkPermitType::create(['name' => 'มติ 24 ก.ย. 67', 'slug' => 'm-24-9-67']);

        $this->actingAs($u)->get(route('ai-guides.index'))->assertOk()->assertSee(__('AI document handbook'));
        $this->post(route('ai-guides.store'), ['name' => 'บัตรใบอนุญาตทำงาน มติ 24 ก.ย. 67 (หน้า)', 'category' => 'work_permit'])->assertRedirect();
        $g = AiDocGuide::firstOrFail();
        $this->assertSame($u->id, $g->created_by);

        $this->put(route('ai-guides.update', $g), [
            'name' => $g->name, 'category' => 'work_permit', 'work_permit_type_id' => $type->id,
            'valid_from' => '2024-09-24', 'valid_until' => '2025-02-13', 'transition_note' => 'หมดอายุ 13 ก.พ. 68 แต่ต่อได้ถึง 30 มิ.ย. 68',
            'notes' => 'เลขมุมขวาบน = เลขใบอนุญาต', 'active' => '1',
        ])->assertRedirect();
        $g->refresh();
        $this->assertSame('expired', $g->period(), 'past valid_until = old form');
        $this->assertSame($type->id, $g->work_permit_type_id);

        // หน้าตัวอย่าง (PDF แปลงเป็นรูปในเบราว์เซอร์ → ส่งมาทีละหน้า)
        $page = $this->post(route('ai-guides.page.add', $g), ['image' => $this->png(), 'source_name' => 'sample.pdf', 'page_no' => 2], ['Accept' => 'application/json'])
            ->assertOk()->json('page');
        $this->assertSame([800, 500, 2], [$page['width'], $page['height'], $page['page_no']]);
        $this->get($page['url'])->assertOk();

        // กรอบไฮไลต์
        $this->putJson(route('ai-guides.page.marks', [$g, $page['id']]), ['side' => 'front', 'marks' => [
            ['field' => 'employeeWorkPermit', 'label' => 'เลข 13 หลักมุมขวาบน', 'x' => 0.6, 'y' => 0.05, 'w' => 0.35, 'h' => 0.08],
            ['field' => 'workPermitExpiryDate', 'label' => 'วันหมดอายุ ปี พ.ศ.', 'x' => 0.1, 'y' => 0.8, 'w' => 0.3, 'h' => 0.06],
        ]])->assertOk()->assertJsonPath('page.marks.1.field', 'workPermitExpiryDate');
        $this->assertSame(2, $g->marks()->count());
        $this->assertSame('front', $g->pages()->first()->side);

        // บันทึกใหม่ = แทนชุดเดิม · ช่องที่ไม่มีในรายการ = ปฏิเสธ
        $this->putJson(route('ai-guides.page.marks', [$g, $page['id']]), ['marks' => [['field' => 'other', 'label' => 'ตราประทับ', 'x' => 0, 'y' => 0, 'w' => 0.2, 'h' => 0.2]]])->assertOk();
        $this->assertSame(1, $g->marks()->count());
        $this->putJson(route('ai-guides.page.marks', [$g, $page['id']]), ['marks' => [['field' => 'password', 'x' => 0, 'y' => 0, 'w' => 0.2, 'h' => 0.2]]])->assertStatus(422);

        // หน้าแก้ไขเปิดได้ (มีตัวแก้ + pdf.js)
        $this->get(route('ai-guides.edit', $g))->assertOk()->assertSee('pdfjs', false)->assertSee('pdf.min.js', false)->assertSee(trim(json_encode('ตราประทับ'), '"'), false);
        $this->get(route('ai-guides.index'))->assertOk()->assertSee($g->name);

        // ลบหน้า → ลบรูปด้วย
        $path = $g->pages()->first()->path;
        $this->deleteJson(route('ai-guides.page.delete', [$g, $page['id']]))->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, $g->marks()->count());

        $this->delete(route('ai-guides.destroy', $g))->assertRedirect(route('ai-guides.index'));
        $this->assertSoftDeleted($g);
    }

    public function test_only_people_who_can_edit_employees_teach(): void
    {
        $this->actingAs($this->teacher(['use-ai-assistant']))->get(route('ai-guides.index'))->assertForbidden();
        $g = AiDocGuide::create(['name' => 'x', 'category' => 'passport']);
        $this->postJson(route('ai-guides.page.add', $g), ['image' => $this->png()])->assertForbidden();
    }

    public function test_page_of_another_guide_is_refused(): void
    {
        $u = $this->teacher();
        $a = AiDocGuide::create(['name' => 'a', 'category' => 'passport']);
        $b = AiDocGuide::create(['name' => 'b', 'category' => 'visa']);
        $p = $this->actingAs($u)->post(route('ai-guides.page.add', $a), ['image' => $this->png()], ['Accept' => 'application/json'])->json('page');
        $this->putJson(route('ai-guides.page.marks', [$b, $p['id']]), ['marks' => []])->assertNotFound();
        $this->get(route('ai-guides.page.image', [$b, $p['id']]))->assertNotFound();
    }
}
