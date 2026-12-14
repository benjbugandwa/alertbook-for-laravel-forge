<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Pages\Reports\PerformanceReport;
use App\Models\Incident;
use App\Models\Organisation;
use App\Models\Role;
use App\Models\User;
use App\Services\PerformanceReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PerformanceReportTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_superadmin_can_access_performance_report_page_and_pdf(): void
    {
        $this->withoutVite();
        $data = $this->seedPerformanceScenario();

        $this->actingAs($data['superadmin'])
            ->get(route('reports.performance'))
            ->assertOk()
            ->assertSee('Rapport de performance');

        $this->actingAs($data['superadmin'])
            ->get(route('reports.performance.pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        foreach (['admin', 'superviseur', 'moniteur'] as $roleKey) {
            $this->actingAs($data[$roleKey])
                ->get(route('reports.performance'))
                ->assertForbidden();

            $this->actingAs($data[$roleKey])
                ->get(route('reports.performance.pdf'))
                ->assertForbidden();
        }
    }

    public function test_performance_report_service_computes_exact_kpis_and_rankings(): void
    {
        $data = $this->seedPerformanceScenario();

        $report = app(PerformanceReportService::class)->build(forceRefresh: true);
        $summary = $report['summary'];

        // 1. All organisations counted (including inactive)
        $this->assertSame(5, $summary['organisations_total']);
        $this->assertSame(4, $summary['organisations_active']);
        $this->assertSame(4, $summary['organisations_contributing']);
        $this->assertSame(80.0, $summary['organisation_activation_rate']);

        // 2. Active users = users.is_active = true (5 active, 1 inactive)
        $this->assertSame(5, $summary['active_users_total']);
        $this->assertSame(1, $summary['inactive_users_total']);
        $this->assertSame(4, $summary['active_users_contributing']);
        $this->assertSame(80.0, $summary['user_activation_rate']);

        // 3. Alerts in rolling 3 months based on incidents.created_at (excludes old & archived)
        // 10 recent non-archived alerts total:
        // Org A (4), Org B (3), Org C (2), Org D (1); old alert (4 months ago) & archived excluded
        $this->assertSame(10, $summary['alerts_total']);
        $this->assertSame(7, $summary['alerts_validated']);
        $this->assertSame(3, $summary['alerts_pending']);
        $this->assertSame(70.0, $summary['alerts_validation_rate']);

        // Top 3 organisations
        $this->assertCount(3, $report['top_organisations']);
        $this->assertSame('ORGA', $report['top_organisations'][0]['label']);
        $this->assertSame(4, $report['top_organisations'][0]['alerts_total']);
        $this->assertSame(3, $report['top_organisations'][0]['validated_total']);
        $this->assertSame(75.0, $report['top_organisations'][0]['validation_rate']);

        $this->assertSame('ORGB', $report['top_organisations'][1]['label']);
        $this->assertSame(3, $report['top_organisations'][1]['alerts_total']);

        $this->assertSame('ORGC', $report['top_organisations'][2]['label']);
        $this->assertSame(2, $report['top_organisations'][2]['alerts_total']);

        // Top 3 users
        $this->assertCount(3, $report['top_users']);
        $this->assertSame($data['reporters'][0]->id, $report['top_users'][0]['id']);
        $this->assertSame(4, $report['top_users'][0]['alerts_total']);
        $this->assertSame($data['reporters'][1]->id, $report['top_users'][1]['id']);
        $this->assertSame(3, $report['top_users'][1]['alerts_total']);
        $this->assertSame($data['reporters'][2]->id, $report['top_users'][2]['id']);
        $this->assertSame(2, $report['top_users'][2]['alerts_total']);

        // Top 5 validators (includes superviseurs, admin, superadmin)
        $this->assertCount(5, $report['top_validators']);
        $this->assertSame($data['superviseur']->id, $report['top_validators'][0]['id']);
        $this->assertSame(3, $report['top_validators'][0]['validated_total']);
        $this->assertSame('superviseur', $report['top_validators'][0]['role_slug']);

        $validatorIds = array_column($report['top_validators'], 'id');
        $this->assertContains($data['admin']->id, $validatorIds);
        $this->assertContains($data['superadmin']->id, $validatorIds);

        // Validation average delay (in hours) & SLA <= 24h
        $this->assertSame(7, $summary['validations_total']);
        $this->assertNotNull($summary['avg_validation_hours']);
        $this->assertGreaterThan(0, $summary['avg_validation_hours']);
        $this->assertSame(6, $summary['within_sla_validations']);

        // Overdue pending alerts (> 24h)
        // 2 pending alerts are > 24h old (1 assigned to superviseur, 1 unassigned), 1 pending is only 4h old
        $this->assertSame(2, $report['overdue_sla']['total']);
        $this->assertSame(1, $report['overdue_sla']['unassigned_total']);
        $this->assertNotEmpty($report['overdue_sla']['by_province']);
        $this->assertNotEmpty($report['overdue_sla']['by_supervisor']);
    }

    public function test_livewire_component_supports_province_filtering_and_refresh(): void
    {
        $data = $this->seedPerformanceScenario();

        Livewire::actingAs($data['superadmin'])
            ->test(PerformanceReport::class)
            ->assertOk()
            ->assertSee('ORGA')
            ->set('selectedProvince', 'P02')
            ->assertSet('selectedProvince', 'P02')
            ->assertViewHas('report', fn (array $report): bool => $report['filters']['province_code'] === 'P02')
            ->call('refreshReport')
            ->assertDispatched('toast');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedPerformanceScenario(): array
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00'));

        DB::table('provinces')->insert([
            ['code_province' => 'P01', 'nom_province' => 'Nord-Kivu', 'is_active' => 'YES'],
            ['code_province' => 'P02', 'nom_province' => 'Sud-Kivu', 'is_active' => 'YES'],
        ]);

        $roleSuper = Role::create(['slug' => 'superadmin', 'name' => 'Super Administrateur']);
        $roleAdmin = Role::create(['slug' => 'admin', 'name' => 'Administrateur']);
        $roleSup = Role::create(['slug' => 'superviseur', 'name' => 'Superviseur']);
        $roleMon = Role::create(['slug' => 'moniteur', 'name' => 'Moniteur']);

        $orgA = Organisation::create(['org_sigle' => 'ORGA', 'org_name' => 'Organisation Alpha', 'is_active' => true]);
        $orgB = Organisation::create(['org_sigle' => 'ORGB', 'org_name' => 'Organisation Beta', 'is_active' => true]);
        $orgC = Organisation::create(['org_sigle' => 'ORGC', 'org_name' => 'Organisation Gamma', 'is_active' => true]);
        $orgD = Organisation::create(['org_sigle' => 'ORGD', 'org_name' => 'Organisation Delta', 'is_active' => true]);
        Organisation::create(['org_sigle' => 'ORGE', 'org_name' => 'Organisation Inactive', 'is_active' => false]);

        $superadmin = User::factory()->create(['name' => 'Super Admin', 'is_active' => true, 'org_id' => $orgA->id, 'code_province' => 'P01']);
        $superadmin->roles()->attach($roleSuper->id);

        $admin = User::factory()->create(['name' => 'Admin Province', 'is_active' => true, 'org_id' => $orgB->id, 'code_province' => 'P01']);
        $admin->roles()->attach($roleAdmin->id);

        $superviseur = User::factory()->create(['name' => 'Superviseur Un', 'is_active' => true, 'org_id' => $orgC->id, 'code_province' => 'P01']);
        $superviseur->roles()->attach($roleSup->id);

        $superviseur2 = User::factory()->create(['name' => 'Superviseur Deux', 'is_active' => true, 'org_id' => $orgD->id, 'code_province' => 'P02']);
        $superviseur2->roles()->attach($roleSup->id);

        $moniteur = User::factory()->create(['name' => 'Moniteur Actif', 'is_active' => true, 'org_id' => $orgA->id, 'code_province' => 'P01']);
        $moniteur->roles()->attach($roleMon->id);

        $inactiveSup = User::factory()->create(['name' => 'Superviseur Inactif', 'is_active' => false, 'org_id' => $orgD->id, 'code_province' => 'P02']);
        $inactiveSup->roles()->attach($roleSup->id);

        $seq = 1;
        $createIncident = function (
            User $creator,
            string $status,
            Carbon $createdAt,
            string $province = 'P01',
            ?User $assignedTo = null,
            ?User $validator = null,
            ?Carbon $validatedAt = null
        ) use (&$seq): string {
            $id = (string) Str::uuid();
            DB::table('incidents')->insert([
                'id' => $id,
                'code_incident' => 'ALT-'.str_pad((string) $seq++, 6, '0', STR_PAD_LEFT),
                'date_incident' => $createdAt->copy()->subDays(1),
                'created_at' => $createdAt,
                'created_by' => $creator->id,
                'assigned_to' => $assignedTo?->id,
                'assigned_at' => $assignedTo ? $createdAt : null,
                'statut_incident' => $status,
                'code_province' => $province,
            ]);

            if ($validator && $validatedAt) {
                DB::table('audit_logs')->insert([
                    'user_id' => $validator->id,
                    'user_action' => 'incident_validated',
                    'model_type' => 'incident',
                    'model_id' => $id,
                    'created_at' => $validatedAt,
                    'updated_at' => $validatedAt,
                ]);
            }

            return $id;
        };

        // Org A (moniteur): 4 recent alerts (3 validated, 1 pending overdue > 24h assigned to superviseur)
        $createIncident($moniteur, Incident::STATUS_VALIDATED, now()->subDays(10), 'P01', $superviseur, $superviseur, now()->subDays(10)->addHours(4));
        $createIncident($moniteur, Incident::STATUS_VALIDATED, now()->subDays(9), 'P01', $superviseur, $superviseur, now()->subDays(9)->addHours(8));
        $createIncident($moniteur, Incident::STATUS_VALIDATED, now()->subDays(8), 'P01', $superviseur, $superviseur, now()->subDays(8)->addHours(12));
        $createIncident($moniteur, 'En attente', now()->subHours(50), 'P01', $superviseur);

        // Org B (admin as reporter): 3 recent alerts (2 validated by admin & superadmin, 1 pending overdue unassigned)
        $createIncident($admin, Incident::STATUS_VALIDATED, now()->subDays(7), 'P01', null, $admin, now()->subDays(7)->addHours(6));
        $createIncident($admin, Incident::STATUS_VALIDATED, now()->subDays(6), 'P01', null, $superadmin, now()->subDays(6)->addHours(10));
        $createIncident($admin, 'En attente', now()->subHours(36), 'P01', null);

        // Org C (superviseur as reporter): 2 recent alerts (1 validated by superviseur2 in 30h > SLA, 1 pending 4h < SLA)
        $createIncident($superviseur, Incident::STATUS_VALIDATED, now()->subDays(5), 'P02', $superviseur2, $superviseur2, now()->subDays(5)->addHours(30));
        $createIncident($superviseur, 'En attente', now()->subHours(4), 'P02', $superviseur2);

        // Org D (superviseur2 as reporter): 1 recent alert validated by inactiveSup (still has superviseur role, makes 5th validator)
        $createIncident($superviseur2, Incident::STATUS_VALIDATED, now()->subDays(4), 'P02', $inactiveSup, $inactiveSup, now()->subDays(4)->addHours(5));

        // Out of rolling 3-month window (should NOT count in 3-month KPIs or Tops)
        $createIncident($moniteur, Incident::STATUS_VALIDATED, now()->subMonths(4), 'P01', $superviseur, $superviseur, now()->subMonths(4)->addHours(3));

        // Archived alert inside 3-month window (should NOT count)
        $createIncident($moniteur, Incident::STATUS_ARCHIVED, now()->subDays(2), 'P01');

        return [
            'superadmin' => $superadmin,
            'admin' => $admin,
            'superviseur' => $superviseur,
            'superviseur2' => $superviseur2,
            'moniteur' => $moniteur,
            'reporters' => [$moniteur, $admin, $superviseur, $superviseur2],
        ];
    }
}
