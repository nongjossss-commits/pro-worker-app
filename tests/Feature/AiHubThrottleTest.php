<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 2026-12-09 — เครื่อง AI ในออฟฟิศเรียก /ai-hub บ่อยจาก IP เดียวกับพนักงาน
 * เดิมโควตานับรวมกับหน้า login (6 ครั้ง/นาที) → login ขึ้น 429 · ตอนนี้ต้องแยกกัน
 */
class AiHubThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_machine_polling_does_not_lock_people_out_of_login(): void
    {
        config(['services.ai_hub.key' => str_repeat('k', 40)]);
        for ($i = 0; $i < 12; $i++) {
            $this->withServerVariables(['HTTP_X_AI_HUB_KEY' => str_repeat('k', 40)])->postJson('/ai-hub/doc-jobs/claim');
        }
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertStatus(302);
    }
}
