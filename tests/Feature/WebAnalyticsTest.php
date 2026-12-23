<?php

namespace Tests\Feature;

use App\Models\FormView;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class WebAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(StatusSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_supervisor_can_view_web_analytics(): void
    {
        $this->actingAs($this->userWithRole('supervisor'))
            ->get(route('web-analytics'))
            ->assertOk()
            ->assertSee('Métricas web');
    }

    public function test_capturista_and_vendor_cannot_view_web_analytics(): void
    {
        $this->actingAs($this->userWithRole('capturista'))
            ->get(route('web-analytics'))
            ->assertForbidden();

        $this->actingAs($this->userWithRole('vendedor'))
            ->get(route('web-analytics'))
            ->assertForbidden();
    }

    public function test_summary_totals_and_conversion_are_computed(): void
    {
        $form = LeadForm::factory()->create();
        FormView::create([
            'company_id' => $form->company_id,
            'lead_form_id' => $form->id,
            'landing' => 'https://cliente.com/a',
            'day' => now()->toDateString(),
            'views' => 100,
        ]);
        Lead::factory()->count(5)->create([
            'lead_form_id' => $form->id,
            'created_at' => now(),
        ]);

        $summary = Volt::actingAs($this->userWithRole('supervisor'))
            ->test('web-analytics')
            ->instance()->summary;

        $this->assertSame(100, $summary['views']);
        $this->assertSame(5, $summary['leads']);
        $this->assertSame(5.0, $summary['conv']);
        $this->assertSame(95.0, $summary['bounce']);
    }

    public function test_date_range_excludes_data_outside_the_window(): void
    {
        $form = LeadForm::factory()->create();
        FormView::create([
            'company_id' => $form->company_id,
            'lead_form_id' => $form->id,
            'landing' => '',
            'day' => now()->subDays(60)->toDateString(),
            'views' => 999,
        ]);

        $summary = Volt::actingAs($this->userWithRole('supervisor'))
            ->test('web-analytics')
            ->instance()->summary;

        // El rango por defecto son los últimos 30 días: la vista de hace 60 no cuenta.
        $this->assertSame(0, $summary['views']);
    }

    public function test_preset_sets_a_seven_day_range(): void
    {
        $component = Volt::actingAs($this->userWithRole('supervisor'))
            ->test('web-analytics')
            ->call('preset', 7);

        $this->assertSame(now()->toDateString(), $component->get('to'));
        $this->assertSame(now()->subDays(6)->toDateString(), $component->get('from'));
    }

    public function test_by_form_breakdown_lists_views_and_leads(): void
    {
        $form = LeadForm::factory()->create(['name' => 'Contacto Promo']);
        FormView::create([
            'company_id' => $form->company_id,
            'lead_form_id' => $form->id,
            'landing' => 'https://cliente.com/promo',
            'day' => now()->toDateString(),
            'views' => 40,
        ]);
        Lead::factory()->count(4)->create([
            'lead_form_id' => $form->id,
            'created_at' => now(),
        ]);

        $rows = Volt::actingAs($this->userWithRole('supervisor'))
            ->test('web-analytics')
            ->instance()->byForm;

        $this->assertCount(1, $rows);
        $this->assertSame('Contacto Promo', $rows->first()->name);
        $this->assertSame(40, $rows->first()->views);
        $this->assertSame(4, $rows->first()->leads);
        $this->assertSame(10.0, $rows->first()->conv);
    }
}
