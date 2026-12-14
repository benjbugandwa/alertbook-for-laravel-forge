<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Pages\Dashboard;
use App\Models\Incident;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_all_five_chart_canvases_with_wire_ignore_and_dispatches_updates(): void
    {
        $user = $this->seedDashboardScenario();

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertOk()
            ->assertSeeHtml('id="chartEvolution"')
            ->assertSeeHtml('id="chartStatus"')
            ->assertSeeHtml('id="chartEventType"')
            ->assertSeeHtml('id="chartOrganisation"')
            ->assertSeeHtml('id="chartProvince"')
            ->assertSeeHtml('wire:ignore')
            ->assertDontSeeHtml('x-init="init()"')
            ->assertNotDispatched('dashboard-charts-updated')
            ->call('setDays', 90)
            ->assertSet('days', 90)
            ->assertDispatched('dashboard-charts-updated')
            ->set('selectedProvince', 'P01')
            ->assertSet('selectedProvince', 'P01')
            ->assertDispatched('dashboard-charts-updated');
    }

    public function test_dashboard_chart_payload_serializes_clean_arrays_and_handles_empty_org_sigle(): void
    {
        $user = $this->seedDashboardScenario();

        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertViewHas('chart', function (array $chart): bool {
                return $chart['byOrganisation']['labels']->contains('Organisation Sans Sigle')
                    && $chart['byStatus']['labels']->all() === ['Validées', 'Non validées']
                    && $chart['byProvince']['labels']->contains('Nord-Kivu')
                    && $chart['byEventType']['labels']->contains('Incident securitaire')
                    && $chart['evolution']['data']->sum() === 1;
            });
    }

    private function seedDashboardScenario(): User
    {
        DB::table('provinces')->insert([
            'code_province' => 'P01',
            'nom_province' => 'Nord-Kivu',
            'is_active' => 'YES',
        ]);

        DB::table('territoires')->insert([
            'code_territoire' => 'T01',
            'nom_territoire' => 'Goma',
            'code_province' => 'P01',
            'latitude' => -1.6585,
            'longitude' => 29.2205,
        ]);

        DB::table('evenements')->insert([
            'code_evenement' => 'EVT01',
            'nom_evenement' => 'Incident securitaire',
        ]);

        $org = Organisation::create([
            'org_sigle' => '   ',
            'org_name' => 'Organisation Sans Sigle',
            'is_active' => true,
        ]);

        $role = Role::create([
            'slug' => 'superadmin',
            'name' => 'Super Administrateur',
        ]);

        $user = User::factory()->create([
            'is_active' => true,
            'org_id' => $org->id,
            'code_province' => 'P01',
        ]);
        $user->roles()->attach($role->id);

        DB::table('incidents')->insert([
            'id' => (string) Str::uuid(),
            'code_incident' => 'ALT-000101',
            'date_incident' => now()->subDays(3),
            'created_at' => now()->subDays(3),
            'created_by' => $user->id,
            'statut_incident' => Incident::STATUS_VALIDATED,
            'code_province' => 'P01',
            'code_territoire' => 'T01',
            'code_evenement' => 'EVT01',
        ]);

        return $user;
    }
}
