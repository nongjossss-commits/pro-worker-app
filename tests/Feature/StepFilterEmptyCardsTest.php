<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeRenewalLink;
use App\Models\Employer;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-08: clicking a step badge (e.g. "ได้ประกัน") in Registration /
 * Renewal Resolution listed employer cards that opened EMPTY. The employer
 * filter matched employees who finished more than 24 hours ago — they sit in
 * the "Job History" popup, not the card, and the step badge doesn't count
 * them either. The "Cancelled" badge had the same problem: the card list
 * still hid cancelled employees by default, so every card opened empty.
 */
class StepFilterEmptyCardsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin);
    }

    private function employee(Employer $er, string $name, array $attrs, array $steps = []): Employee
    {
        $e = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => $name] + $attrs);
        if (array_key_exists('resolution_completed_at', $attrs)) {
            $e->forceFill(['resolution_completed_at' => $attrs['resolution_completed_at']])->saveQuietly();
        }
        foreach ($steps as $s) {
            $e->registrationSteps()->attach($s->id, ['completed_at' => now()]);
        }
        return $e;
    }

    /** @return array{0: ResolutionTab, 1: RegistrationStep, 2: RegistrationStep} */
    private function tab(string $type): array
    {
        $tab = ResolutionTab::create(['name' => 'แท็บทดสอบ ' . $type, 'type' => $type, 'slug' => $type . '-' . uniqid()]);
        $s1 = RegistrationStep::create(['name' => 'ขั้น 1', 'order' => 1, 'type' => $type, 'resolution_tab_id' => $tab->id]);
        $s2 = RegistrationStep::create(['name' => 'ได้ประกัน', 'order' => 2, 'type' => $type, 'resolution_tab_id' => $tab->id]);
        return [$tab, $s1, $s2];
    }

    private function employerIds($response): array
    {
        return collect($response->viewData('employers')->items())->pluck('id')->sort()->values()->all();
    }

    /** @dataProvider types */
    public function test_step_filter_lists_only_employers_whose_cards_show_someone(string $type): void
    {
        [$tab, $s1, $s2] = $this->tab($type);
        $base = ['resolution_tab_id' => $tab->id];

        $archivedOnly = Employer::factory()->create();   // only a person finished 3 days ago
        $this->employee($archivedOnly, 'OLDDONE', $base + ['status' => "{$type}_completed", 'resolution_completed_at' => now()->subDays(3)], [$s1, $s2]);
        $noDate = Employer::factory()->create();          // finished before finish dates were kept
        $this->employee($noDate, 'NODATEDONE', $base + ['status' => "{$type}_completed", 'resolution_completed_at' => null], [$s1, $s2]);
        $pending = Employer::factory()->create();
        $this->employee($pending, 'DOING', $base + ['status' => "{$type}_pending"], [$s1, $s2]);
        $fresh = Employer::factory()->create();           // finished 2h ago — green card still shown
        $this->employee($fresh, 'FRESHDONE', $base + ['status' => "{$type}_completed", 'resolution_completed_at' => now()->subHours(2)], [$s1, $s2]);

        $url = route("production.{$type}.operations", $tab->id) . '?filter=' . $s2->id;
        $res = $this->get($url)->assertOk();

        $this->assertSame(collect([$pending->id, $fresh->id])->sort()->values()->all(), $this->employerIds($res));
        $this->assertSame(2, $res->viewData('stepStats')[$s2->id]);

        foreach ([$pending, $fresh] as $er) {
            $list = $this->get(route("production.{$type}.employer.employees", [$tab->id, $er->id]) . '?filter=' . $s2->id)->assertOk()->getContent();
            $this->assertStringContainsString('employee-card-wrapper', $list);
        }
    }

    /** @dataProvider types */
    public function test_cancelled_filter_card_lists_the_cancelled_employees(string $type): void
    {
        [$tab] = $this->tab($type);
        $er = Employer::factory()->create();
        $this->employee($er, 'GONEPERSON', ['resolution_tab_id' => $tab->id, 'status' => "{$type}_cancelled"]);
        $this->employee($er, 'STILLHERE', ['resolution_tab_id' => $tab->id, 'status' => "{$type}_pending"]);

        $res = $this->get(route("production.{$type}.operations", $tab->id) . '?filter=cancelled')->assertOk();
        $this->assertSame([$er->id], $this->employerIds($res));

        $list = $this->get(route("production.{$type}.employer.employees", [$tab->id, $er->id]) . '?filter=cancelled')->assertOk()->getContent();
        $this->assertStringContainsString('GONEPERSON', $list);
        $this->assertStringNotContainsString('STILLHERE', $list);
    }

    public function test_renewal_step_filter_skips_dual_listed_employees_already_in_history(): void
    {
        [$tab, $s1, $s2] = $this->tab('renewal');
        $old = Employer::factory()->create();
        $e = $this->employee($old, 'LINKOLD', ['status' => 'registration_completed'], [$s1, $s2]);
        $link = EmployeeRenewalLink::create(['employee_id' => $e->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_completed']);
        $link->forceFill(['resolution_completed_at' => now()->subDays(2)])->save();

        $live = Employer::factory()->create();
        $e2 = $this->employee($live, 'LINKLIVE', ['status' => 'registration_completed'], [$s1, $s2]);
        EmployeeRenewalLink::create(['employee_id' => $e2->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_pending']);

        $res = $this->get(route('production.renewal.operations', $tab->id) . '?filter=' . $s2->id)->assertOk();
        $this->assertSame([$live->id], $this->employerIds($res));
        $this->assertSame(1, $res->viewData('stepStats')[$s2->id]);
    }

    public static function types(): array
    {
        return [['registration'], ['renewal']];
    }
}
