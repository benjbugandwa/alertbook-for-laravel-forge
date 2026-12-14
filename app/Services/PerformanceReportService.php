<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Incident;
use App\Models\Province;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PerformanceReportService
{
    public const CACHE_VERSION = 'perf_report_v1';

    public const DEFAULT_MONTHS = 3;

    public const VALIDATOR_ROLE_SLUGS = ['superviseur', 'admin', 'superadmin'];

    /**
     * Build the full performance report dataset for a rolling period (default 3 months).
     *
     * @return array<string, mixed>
     */
    public function build(?string $provinceCode = null, int $months = self::DEFAULT_MONTHS, bool $forceRefresh = false): array
    {
        $provinceCode = $provinceCode !== null && trim($provinceCode) !== '' ? trim($provinceCode) : null;
        $months = max(1, min($months, 12));
        $cacheKey = $this->cacheKey($provinceCode, $months);

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($provinceCode, $months): array {
            return $this->compute($provinceCode, $months);
        });
    }

    public function cacheKey(?string $provinceCode = null, int $months = self::DEFAULT_MONTHS): string
    {
        return sprintf(
            '%s_prov_%s_months_%d',
            self::CACHE_VERSION,
            $provinceCode ?: 'all',
            $months
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function compute(?string $provinceCode, int $months): array
    {
        $periodEnd = now();
        $periodStart = $periodEnd->copy()->subMonths($months);
        $slaHours = IncidentSlaService::VALIDATION_HOURS;

        $provinceName = $provinceCode
            ? Province::withoutGlobalScope('active')
                ->where('code_province', $provinceCode)
                ->value('nom_province')
            : null;

        $organisationsStats = $this->organisationSummary($provinceCode, $periodStart);
        $usersStats = $this->userSummary($provinceCode, $periodStart);
        $alertsStats = $this->alertSummary($provinceCode, $periodStart);
        $validationDelayStats = $this->validationDelaySummary($provinceCode, $periodStart, $slaHours);
        $topOrganisations = $this->topOrganisations($provinceCode, $periodStart, 3);
        $topUsers = $this->topUsers($provinceCode, $periodStart, 3);
        $topValidators = $this->topValidators($provinceCode, $periodStart, $slaHours, 5);
        $overdueSla = $this->overdueValidationSla($provinceCode, $slaHours);

        $orgActivationRate = $this->percentage(
            $organisationsStats['contributing'],
            $organisationsStats['total']
        );
        $userActivationRate = $this->percentage(
            $usersStats['contributing_active'],
            $usersStats['active']
        );

        return [
            'generated_at' => $periodEnd->toIso8601String(),
            'filters' => [
                'months' => $months,
                'period_start' => $periodStart->toDateTimeString(),
                'period_end' => $periodEnd->toDateTimeString(),
                'province_code' => $provinceCode,
                'province_name' => $provinceName,
            ],
            'summary' => [
                'organisations_total' => $organisationsStats['total'],
                'organisations_active' => $organisationsStats['active'],
                'organisations_contributing' => $organisationsStats['contributing'],
                'organisation_activation_rate' => $orgActivationRate,

                'users_total' => $usersStats['total'],
                'active_users_total' => $usersStats['active'],
                'inactive_users_total' => $usersStats['inactive'],
                'active_users_contributing' => $usersStats['contributing_active'],
                'user_activation_rate' => $userActivationRate,

                'alerts_total' => $alertsStats['total'],
                'alerts_validated' => $alertsStats['validated'],
                'alerts_pending' => $alertsStats['pending'],
                'alerts_validation_rate' => $this->percentage($alertsStats['validated'], $alertsStats['total']),

                'validations_total' => $validationDelayStats['total'],
                'avg_validation_hours' => $validationDelayStats['avg_hours'],
                'within_sla_validations' => $validationDelayStats['within_sla'],
                'within_sla_rate' => $this->percentage($validationDelayStats['within_sla'], $validationDelayStats['total']),
                'sla_validation_hours' => $slaHours,

                'overdue_pending_total' => $overdueSla['total'],
            ],
            'top_organisations' => $topOrganisations,
            'top_users' => $topUsers,
            'top_validators' => $topValidators,
            'overdue_sla' => $overdueSla,
        ];
    }

    /**
     * @return array{total: int, active: int, contributing: int}
     */
    private function organisationSummary(?string $provinceCode, Carbon $periodStart): array
    {
        $counts = DB::table('organisations')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as active', [true])
            ->first();

        $contributingQuery = DB::table('incidents')
            ->join('users', 'incidents.created_by', '=', 'users.id')
            ->whereNotNull('users.org_id')
            ->whereNotNull('incidents.created_at')
            ->where('incidents.created_at', '>=', $periodStart);
        Incident::applyNotArchivedConstraint($contributingQuery);

        if ($provinceCode) {
            $contributingQuery->where('incidents.code_province', $provinceCode);
        }

        $contributing = (int) $contributingQuery->distinct()->count('users.org_id');

        return [
            'total' => (int) ($counts->total ?? 0),
            'active' => (int) ($counts->active ?? 0),
            'contributing' => $contributing,
        ];
    }

    /**
     * @return array{total: int, active: int, inactive: int, contributing_active: int}
     */
    private function userSummary(?string $provinceCode, Carbon $periodStart): array
    {
        $usersQuery = DB::table('users')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = ? THEN 1 ELSE 0 END) as active', [true]);

        if ($provinceCode) {
            $usersQuery->where('users.code_province', $provinceCode);
        }

        $counts = $usersQuery->first();
        $total = (int) ($counts->total ?? 0);
        $active = (int) ($counts->active ?? 0);

        $contributingQuery = DB::table('incidents')
            ->join('users', 'incidents.created_by', '=', 'users.id')
            ->where('users.is_active', true)
            ->whereNotNull('incidents.created_at')
            ->where('incidents.created_at', '>=', $periodStart);
        Incident::applyNotArchivedConstraint($contributingQuery);

        if ($provinceCode) {
            $contributingQuery->where('incidents.code_province', $provinceCode);
        }

        $contributingActive = (int) $contributingQuery->distinct()->count('incidents.created_by');

        return [
            'total' => $total,
            'active' => $active,
            'inactive' => max(0, $total - $active),
            'contributing_active' => $contributingActive,
        ];
    }

    /**
     * @return array{total: int, validated: int, pending: int}
     */
    private function alertSummary(?string $provinceCode, Carbon $periodStart): array
    {
        $query = DB::table('incidents')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN incidents.statut_incident IN (?, 'Cloturée') THEN 1 ELSE 0 END) as validated", [Incident::STATUS_VALIDATED])
            ->selectRaw("SUM(CASE WHEN incidents.statut_incident = 'En attente' THEN 1 ELSE 0 END) as pending")
            ->whereNotNull('incidents.created_at')
            ->where('incidents.created_at', '>=', $periodStart);
        Incident::applyNotArchivedConstraint($query);

        if ($provinceCode) {
            $query->where('incidents.code_province', $provinceCode);
        }

        $row = $query->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'validated' => (int) ($row->validated ?? 0),
            'pending' => (int) ($row->pending ?? 0),
        ];
    }

    /**
     * @return array{total: int, avg_hours: ?float, within_sla: int}
     */
    private function validationDelaySummary(?string $provinceCode, Carbon $periodStart, int $slaHours): array
    {
        $delayExpr = $this->hoursBetweenSql('audit_logs.created_at', 'incidents.created_at');

        $query = DB::table('audit_logs')
            ->join('incidents', function (JoinClause $join): void {
                $this->joinAuditLogToIncident($join);
            })
            ->where('audit_logs.user_action', 'incident_validated')
            ->whereNotNull('audit_logs.created_at')
            ->where('audit_logs.created_at', '>=', $periodStart)
            ->whereNotNull('incidents.created_at');
        Incident::applyNotArchivedConstraint($query);
        $this->applyValidatorRoleFilter($query, 'audit_logs.user_id');

        if ($provinceCode) {
            $query->where('incidents.code_province', $provinceCode);
        }

        $row = $query
            ->selectRaw('COUNT(DISTINCT audit_logs.model_id) as total')
            ->selectRaw("AVG({$delayExpr}) as avg_hours")
            ->selectRaw("SUM(CASE WHEN {$delayExpr} <= ? THEN 1 ELSE 0 END) as within_sla", [$slaHours])
            ->first();

        $total = (int) ($row->total ?? 0);

        return [
            'total' => $total,
            'avg_hours' => $total > 0 && $row->avg_hours !== null ? round((float) $row->avg_hours, 1) : null,
            'within_sla' => (int) ($row->within_sla ?? 0),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topOrganisations(?string $provinceCode, Carbon $periodStart, int $limit): array
    {
        $query = DB::table('incidents')
            ->join('users', 'incidents.created_by', '=', 'users.id')
            ->join('organisations', 'users.org_id', '=', 'organisations.id')
            ->whereNotNull('incidents.created_at')
            ->where('incidents.created_at', '>=', $periodStart);
        Incident::applyNotArchivedConstraint($query);

        if ($provinceCode) {
            $query->where('incidents.code_province', $provinceCode);
        }

        $rows = $query
            ->select([
                'organisations.id',
                'organisations.org_sigle',
                'organisations.org_name',
                'organisations.org_categorie',
                'organisations.is_active',
            ])
            ->selectRaw('COUNT(incidents.id) as alerts_total')
            ->selectRaw("SUM(CASE WHEN incidents.statut_incident IN (?, 'Cloturée') THEN 1 ELSE 0 END) as validated_total", [Incident::STATUS_VALIDATED])
            ->selectRaw("SUM(CASE WHEN incidents.statut_incident = 'En attente' THEN 1 ELSE 0 END) as pending_total")
            ->selectRaw('COUNT(DISTINCT incidents.created_by) as active_reporters')
            ->groupBy(
                'organisations.id',
                'organisations.org_sigle',
                'organisations.org_name',
                'organisations.org_categorie',
                'organisations.is_active'
            )
            ->orderByDesc('alerts_total')
            ->orderByDesc('validated_total')
            ->orderBy('organisations.org_name')
            ->limit($limit)
            ->get();

        return $rows->values()->map(function ($row, int $index): array {
            $alertsTotal = (int) $row->alerts_total;
            $validatedTotal = (int) $row->validated_total;
            $pendingTotal = (int) $row->pending_total;
            $sigle = trim((string) ($row->org_sigle ?? ''));

            return [
                'rank' => $index + 1,
                'id' => (int) $row->id,
                'sigle' => $sigle !== '' ? $sigle : null,
                'name' => (string) $row->org_name,
                'label' => $sigle !== '' ? $sigle : (string) $row->org_name,
                'categorie' => $row->org_categorie ? (string) $row->org_categorie : null,
                'is_active' => (bool) $row->is_active,
                'alerts_total' => $alertsTotal,
                'validated_total' => $validatedTotal,
                'pending_total' => $pendingTotal,
                'active_reporters' => (int) $row->active_reporters,
                'validation_rate' => $this->percentage($validatedTotal, $alertsTotal),
            ];
        })->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topUsers(?string $provinceCode, Carbon $periodStart, int $limit): array
    {
        $query = DB::table('incidents')
            ->join('users', 'incidents.created_by', '=', 'users.id')
            ->leftJoin('organisations', 'users.org_id', '=', 'organisations.id')
            ->leftJoin('provinces', 'users.code_province', '=', 'provinces.code_province')
            ->whereNotNull('incidents.created_at')
            ->where('incidents.created_at', '>=', $periodStart);
        Incident::applyNotArchivedConstraint($query);

        if ($provinceCode) {
            $query->where('incidents.code_province', $provinceCode);
        }

        $rows = $query
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.is_active',
                'organisations.org_sigle',
                'organisations.org_name',
                'provinces.nom_province',
            ])
            ->selectRaw('COUNT(incidents.id) as alerts_total')
            ->selectRaw("SUM(CASE WHEN incidents.statut_incident IN (?, 'Cloturée') THEN 1 ELSE 0 END) as validated_total", [Incident::STATUS_VALIDATED])
            ->selectRaw("SUM(CASE WHEN incidents.statut_incident = 'En attente' THEN 1 ELSE 0 END) as pending_total")
            ->groupBy(
                'users.id',
                'users.name',
                'users.email',
                'users.is_active',
                'organisations.org_sigle',
                'organisations.org_name',
                'provinces.nom_province'
            )
            ->orderByDesc('alerts_total')
            ->orderByDesc('validated_total')
            ->orderBy('users.name')
            ->limit($limit)
            ->get();

        return $rows->values()->map(function ($row, int $index): array {
            $alertsTotal = (int) $row->alerts_total;
            $validatedTotal = (int) $row->validated_total;
            $pendingTotal = (int) $row->pending_total;
            $sigle = trim((string) ($row->org_sigle ?? ''));
            $orgName = trim((string) ($row->org_name ?? ''));

            return [
                'rank' => $index + 1,
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'is_active' => (bool) $row->is_active,
                'organisation' => $sigle !== '' ? $sigle : ($orgName !== '' ? $orgName : 'Indépendante'),
                'province' => $row->nom_province ? (string) $row->nom_province : '-',
                'alerts_total' => $alertsTotal,
                'validated_total' => $validatedTotal,
                'pending_total' => $pendingTotal,
                'validation_rate' => $this->percentage($validatedTotal, $alertsTotal),
            ];
        })->all();
    }

    /**
     * Top validators (superviseur, admin, superadmin) who validated the most alerts over the rolling period.
     *
     * @return array<int, array<string, mixed>>
     */
    private function topValidators(?string $provinceCode, Carbon $periodStart, int $slaHours, int $limit): array
    {
        $delayExpr = $this->hoursBetweenSql('audit_logs.created_at', 'incidents.created_at');

        $query = DB::table('audit_logs')
            ->join('users', 'audit_logs.user_id', '=', 'users.id')
            ->join('incidents', function (JoinClause $join): void {
                $this->joinAuditLogToIncident($join);
            })
            ->leftJoin('provinces', 'users.code_province', '=', 'provinces.code_province')
            ->leftJoin('organisations', 'users.org_id', '=', 'organisations.id')
            ->where('audit_logs.user_action', 'incident_validated')
            ->whereNotNull('audit_logs.created_at')
            ->where('audit_logs.created_at', '>=', $periodStart);
        Incident::applyNotArchivedConstraint($query);
        $this->applyValidatorRoleFilter($query, 'users.id');

        if ($provinceCode) {
            $query->where('incidents.code_province', $provinceCode);
        }

        $rows = $query
            ->select([
                'users.id',
                'users.name',
                'users.email',
                'users.is_active',
                'provinces.nom_province',
                'organisations.org_sigle',
                'organisations.org_name',
            ])
            ->selectRaw('COUNT(DISTINCT audit_logs.model_id) as validated_total')
            ->selectRaw("AVG(CASE WHEN incidents.created_at IS NOT NULL THEN {$delayExpr} ELSE NULL END) as avg_validation_hours")
            ->selectRaw("SUM(CASE WHEN incidents.created_at IS NOT NULL AND {$delayExpr} <= ? THEN 1 ELSE 0 END) as within_sla_count", [$slaHours])
            ->groupBy(
                'users.id',
                'users.name',
                'users.email',
                'users.is_active',
                'provinces.nom_province',
                'organisations.org_sigle',
                'organisations.org_name'
            )
            ->orderByDesc('validated_total')
            ->orderBy('avg_validation_hours')
            ->orderBy('users.name')
            ->limit($limit)
            ->get();

        $userIds = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $rolesByUser = $this->fetchRolesForUsers($userIds);

        return $rows->values()->map(function ($row, int $index) use ($rolesByUser): array {
            $userId = (int) $row->id;
            $validatedTotal = (int) $row->validated_total;
            $withinSla = min($validatedTotal, (int) ($row->within_sla_count ?? 0));
            $sigle = trim((string) ($row->org_sigle ?? ''));
            $orgName = trim((string) ($row->org_name ?? ''));
            $userRoles = $rolesByUser[$userId] ?? [];

            return [
                'rank' => $index + 1,
                'id' => $userId,
                'name' => (string) $row->name,
                'email' => (string) $row->email,
                'is_active' => (bool) $row->is_active,
                'role_slug' => $userRoles[0]['slug'] ?? 'superviseur',
                'role_label' => $userRoles[0]['name'] ?? 'Superviseur',
                'organisation' => $sigle !== '' ? $sigle : ($orgName !== '' ? $orgName : '-'),
                'province' => $row->nom_province ? (string) $row->nom_province : 'Global',
                'validated_total' => $validatedTotal,
                'avg_validation_hours' => $row->avg_validation_hours !== null ? round((float) $row->avg_validation_hours, 1) : null,
                'within_sla_rate' => $this->percentage($withinSla, $validatedTotal),
            ];
        })->all();
    }

    /**
     * Pending alerts exceeding the 24h validation SLA, broken down by province and assigned supervisor.
     *
     * @return array<string, mixed>
     */
    private function overdueValidationSla(?string $provinceCode, int $slaHours): array
    {
        $now = now();
        $nowStr = $now->toDateTimeString();
        $cutoff = $now->copy()->subHours($slaHours);
        $nowSql = DB::connection()->getDriverName() === 'pgsql' ? 'CAST(? AS timestamp)' : '?';
        $ageExpr = $this->hoursBetweenSql($nowSql, 'COALESCE(incidents.created_at, incidents.date_incident)');

        $baseOverdue = function () use ($provinceCode, $cutoff): Builder {
            $q = DB::table('incidents')
                ->where('incidents.statut_incident', 'En attente')
                ->whereRaw('COALESCE(incidents.created_at, incidents.date_incident) <= ?', [$cutoff->toDateTimeString()]);

            if ($provinceCode) {
                $q->where('incidents.code_province', $provinceCode);
            }

            return $q;
        };

        $totals = $baseOverdue()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN incidents.assigned_to IS NULL THEN 1 ELSE 0 END) as unassigned_total')
            ->first();

        $byProvince = $baseOverdue()
            ->leftJoin('provinces', 'incidents.code_province', '=', 'provinces.code_province')
            ->selectRaw("COALESCE(provinces.nom_province, incidents.code_province, 'Non renseignée') as label")
            ->selectRaw('incidents.code_province')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("MAX({$ageExpr}) as oldest_hours", [$nowStr])
            ->groupByRaw("COALESCE(provinces.nom_province, incidents.code_province, 'Non renseignée'), incidents.code_province")
            ->orderByDesc('total')
            ->orderByDesc('oldest_hours')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'code_province' => $row->code_province ? (string) $row->code_province : null,
                'label' => (string) $row->label,
                'total' => (int) $row->total,
                'oldest_hours' => $row->oldest_hours !== null ? round((float) $row->oldest_hours, 1) : 0.0,
            ])
            ->all();

        $bySupervisor = $baseOverdue()
            ->leftJoin('users', 'incidents.assigned_to', '=', 'users.id')
            ->leftJoin('provinces', 'users.code_province', '=', 'provinces.code_province')
            ->select([
                'incidents.assigned_to',
                'users.name',
                'provinces.nom_province',
            ])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("MAX({$ageExpr}) as oldest_hours", [$nowStr])
            ->groupBy('incidents.assigned_to', 'users.name', 'provinces.nom_province')
            ->orderByDesc('total')
            ->orderByDesc('oldest_hours')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'user_id' => $row->assigned_to !== null ? (int) $row->assigned_to : null,
                'name' => $row->assigned_to !== null ? (string) ($row->name ?? 'Utilisateur #'.$row->assigned_to) : 'Non assignées',
                'province' => $row->nom_province ? (string) $row->nom_province : ($row->assigned_to === null ? 'Toutes' : '-'),
                'total' => (int) $row->total,
                'oldest_hours' => $row->oldest_hours !== null ? round((float) $row->oldest_hours, 1) : 0.0,
            ])
            ->all();

        return [
            'sla_hours' => $slaHours,
            'total' => (int) ($totals->total ?? 0),
            'unassigned_total' => (int) ($totals->unassigned_total ?? 0),
            'by_province' => $byProvince,
            'by_supervisor' => $bySupervisor,
        ];
    }

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, array<int, array{slug: string, name: string}>>
     */
    private function fetchRolesForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $priority = [
            'superviseur' => 1,
            'admin' => 2,
            'superadmin' => 3,
        ];

        $rows = DB::table('roles_users')
            ->join('roles', 'roles_users.role_id', '=', 'roles.id')
            ->whereIn('roles_users.user_id', $userIds)
            ->whereIn('roles.slug', self::VALIDATOR_ROLE_SLUGS)
            ->get(['roles_users.user_id', 'roles.slug', 'roles.name']);

        $grouped = [];
        foreach ($rows as $row) {
            $uid = (int) $row->user_id;
            $grouped[$uid][] = [
                'slug' => (string) $row->slug,
                'name' => (string) $row->name,
                'order' => $priority[(string) $row->slug] ?? 99,
            ];
        }

        foreach ($grouped as $uid => $items) {
            usort($items, fn (array $a, array $b): int => $a['order'] <=> $b['order']);
            $grouped[$uid] = array_map(
                fn (array $item): array => ['slug' => $item['slug'], 'name' => $item['name']],
                $items
            );
        }

        return $grouped;
    }

    private function applyValidatorRoleFilter(Builder $query, string $userIdColumn): void
    {
        $query->whereExists(function (Builder $exists) use ($userIdColumn): void {
            $exists->selectRaw('1')
                ->from('roles_users')
                ->join('roles', 'roles_users.role_id', '=', 'roles.id')
                ->whereColumn('roles_users.user_id', $userIdColumn)
                ->whereIn('roles.slug', self::VALIDATOR_ROLE_SLUGS);
        });
    }

    private function joinAuditLogToIncident(JoinClause $join): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $join->whereRaw('audit_logs.model_id::text = incidents.id::text');

            return;
        }

        $join->on('audit_logs.model_id', '=', 'incidents.id');
    }

    private function hoursBetweenSql(string $laterExpression, string $earlierExpression): string
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'pgsql') {
            return "GREATEST(EXTRACT(EPOCH FROM ({$laterExpression} - {$earlierExpression})) / 3600.0, 0)";
        }

        if ($driver === 'sqlite') {
            return "MAX((julianday({$laterExpression}) - julianday({$earlierExpression})) * 24.0, 0)";
        }

        return "GREATEST(TIMESTAMPDIFF(SECOND, {$earlierExpression}, {$laterExpression}) / 3600.0, 0)";
    }

    private function percentage(int $part, int $total): float
    {
        return $total > 0 ? round(($part / $total) * 100, 1) : 0.0;
    }
}
