<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-11-27 — after a "Manage selected" tool (Automated PDF, Advanced Edit, …)
 * the user lands back on the same spot: one script in the main layout
 * (partials/_return_to_spot) remembers the spot when a form leaves the page
 * with redirect_url / redirect_to / return_url = this page, and restores it on
 * the way back. Behaviour checked in a browser (Workflow, Renewal: PDF cancel,
 * Advanced Edit save); here: it is on every page and covers the right fields.
 */
class ReturnToSpotTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_carries_the_return_to_spot_script(): void
    {
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);

        $html = $this->actingAs($u)->get(route('workflow.index', ['tab' => 'x']))->assertOk()->getContent();
        $this->assertStringContainsString('window.rememberReturnSpot', $html);
        $this->assertStringContainsString("['redirect_url', 'redirect_to', 'return_url']", $html);
        $this->assertStringContainsString('HTMLFormElement.prototype.submit', $html, 'form.submit() is covered too');
    }

    public function test_pdf_page_sends_the_user_back_to_the_page_they_came_from(): void
    {
        $view = file_get_contents(resource_path('views/pdf_templates/generate_modal.blade.php'));
        $this->assertStringContainsString('window.location.href = this.redirectUrl', $view);
        $this->assertStringNotContainsString('this.$parent', $view, 'Alpine 3 has no $parent (the importer-employer list threw)');
    }
}
