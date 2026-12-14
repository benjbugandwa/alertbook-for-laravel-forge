@php
    $summary = $report['summary'];
    $filters = $report['filters'];
    $topOrganisations = $report['top_organisations'];
    $topUsers = $report['top_users'];
    $topValidators = $report['top_validators'];
    $overdueSla = $report['overdue_sla'];

    $periodStartLabel = \Illuminate\Support\Carbon::parse($filters['period_start'])->format('d/m/Y');
    $periodEndLabel = \Illuminate\Support\Carbon::parse($filters['period_end'])->format('d/m/Y');

    $rankBadge = static function (int $rank): string {
        return match ($rank) {
            1 => 'bg-amber-100 text-amber-800 border-amber-200',
            2 => 'bg-slate-100 text-slate-700 border-slate-200',
            3 => 'bg-orange-100 text-orange-800 border-orange-200',
            default => 'bg-blue-50 text-blue-700 border-blue-100',
        };
    };

    $roleBadge = static function (string $slug): string {
        return match ($slug) {
            'superadmin' => 'bg-purple-50 text-purple-800 border-purple-200',
            'admin' => 'bg-blue-50 text-blue-800 border-blue-200',
            default => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        };
    };

    $delayColor = static function (?float $hours, int $sla): string {
        if ($hours === null) {
            return 'text-gray-500';
        }

        if ($hours <= $sla) {
            return 'text-emerald-700 font-semibold';
        }

        if ($hours <= $sla * 2) {
            return 'text-amber-700 font-semibold';
        }

        return 'text-red-700 font-semibold';
    };

    $formatHours = static function (?float $hours): string {
        if ($hours === null) {
            return '—';
        }

        if ($hours >= 48) {
            return number_format($hours / 24, 1, ',', ' ').' j';
        }

        return number_format($hours, 1, ',', ' ').' h';
    };
@endphp

<div class="space-y-6">
    <div wire:loading.flex wire:target="selectedProvince,refreshReport"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-white/60 backdrop-blur-sm">
        <div class="flex flex-col items-center rounded-xl bg-white p-6 shadow-xl">
            <svg class="h-10 w-10 animate-spin text-onu" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor"
                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                </path>
            </svg>
            <span class="mt-4 text-sm font-semibold text-gray-700">Calcul des indicateurs de performance...</span>
        </div>
    </div>

    {{-- Header & Actions --}}
    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
        <div>
            <div class="text-2xl font-bold text-gray-900">Rapport de performance</div>
            <div class="mt-1 text-sm text-gray-600">
                Période glissante de {{ $filters['months'] }} mois :
                <span class="font-medium text-gray-800">{{ $periodStartLabel }} au {{ $periodEndLabel }}</span>
                — Périmètre :
                <span class="font-medium text-onu">{{ $filters['province_name'] ?? 'Toutes les provinces' }}</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <select wire:model.live="selectedProvince"
                class="rounded-lg border border-gray-300 bg-white py-2 pl-3 pr-8 text-sm text-gray-800 focus:border-onu focus:ring-onu">
                <option value="">Toutes les provinces</option>
                @foreach ($provinces as $prov)
                    <option value="{{ $prov['code_province'] }}">{{ $prov['nom_province'] }}</option>
                @endforeach
            </select>

            <x-ui-button variant="secondary" size="sm" wire:click="refreshReport" wire:loading.attr="disabled">
                <i data-lucide="refresh-cw" class="h-4 w-4"></i>
                <span>Actualiser</span>
            </x-ui-button>

            <a href="{{ $pdfUrl }}" target="_blank"
                class="inline-flex h-9 items-center justify-center gap-2 rounded-lg bg-onu px-3 text-sm font-medium text-white transition hover:bg-onu-dark focus:outline-none focus:ring-2 focus:ring-onu focus:ring-offset-2">
                <i data-lucide="file-down" class="h-4 w-4"></i>
                <span>Télécharger PDF</span>
            </a>
        </div>
    </div>

    {{-- Row 1: Core KPIs --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui-card>
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Total organisations</div>
            <div class="mt-2 text-3xl font-bold text-onu">
                {{ number_format($summary['organisations_total'], 0, ',', ' ') }}
            </div>
            <div class="mt-2 text-xs text-gray-500">
                {{ number_format($summary['organisations_active'], 0, ',', ' ') }} actives •
                {{ number_format($summary['organisations_contributing'], 0, ',', ' ') }} contributrices (3 mois)
            </div>
        </x-ui-card>

        <x-ui-card>
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Utilisateurs actifs</div>
            <div class="mt-2 text-3xl font-bold text-emerald-700">
                {{ number_format($summary['active_users_total'], 0, ',', ' ') }}
            </div>
            <div class="mt-2 text-xs text-gray-500">
                {{ number_format($summary['active_users_contributing'], 0, ',', ' ') }} contributeurs (3 mois) •
                {{ number_format($summary['inactive_users_total'], 0, ',', ' ') }} inactifs
            </div>
        </x-ui-card>

        <x-ui-card>
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Alertes rapportées (3 mois)</div>
            <div class="mt-2 text-3xl font-bold text-gray-900">
                {{ number_format($summary['alerts_total'], 0, ',', ' ') }}
            </div>
            <div class="mt-2 text-xs text-gray-500">
                <span class="font-semibold text-emerald-700">{{ number_format($summary['alerts_validated'], 0, ',', ' ') }}</span> validées
                ({{ number_format($summary['alerts_validation_rate'], 1, ',', ' ') }}%) •
                <span class="font-semibold text-amber-700">{{ number_format($summary['alerts_pending'], 0, ',', ' ') }}</span> en attente
            </div>
        </x-ui-card>

        <x-ui-card>
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Délai moyen de validation</div>
            <div class="mt-2 text-3xl font-bold {{ $delayColor($summary['avg_validation_hours'], $summary['sla_validation_hours']) }}">
                {{ $formatHours($summary['avg_validation_hours']) }}
            </div>
            <div class="mt-2 text-xs text-gray-500">
                {{ number_format($summary['within_sla_rate'], 1, ',', ' ') }}% sous SLA ≤ {{ $summary['sla_validation_hours'] }}h
                ({{ number_format($summary['validations_total'], 0, ',', ' ') }} validations)
            </div>
        </x-ui-card>
    </div>

    {{-- Row 2: Operational Activation & Overdue SLA --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <x-ui-card>
            <div class="flex items-center justify-between">
                <div class="text-sm font-semibold text-gray-900">Activation des organisations</div>
                <span class="text-lg font-bold text-onu">
                    {{ number_format($summary['organisation_activation_rate'], 1, ',', ' ') }}%
                </span>
            </div>
            <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-gray-100">
                <div class="h-2.5 rounded-full bg-onu"
                    style="width: {{ min(100, $summary['organisation_activation_rate']) }}%"></div>
            </div>
            <div class="mt-2 text-xs text-gray-500">
                {{ $summary['organisations_contributing'] }} sur {{ $summary['organisations_total'] }} organisations ont rapporté ≥ 1 alerte sur 3 mois.
            </div>
        </x-ui-card>

        <x-ui-card>
            <div class="flex items-center justify-between">
                <div class="text-sm font-semibold text-gray-900">Activation des utilisateurs actifs</div>
                <span class="text-lg font-bold text-emerald-700">
                    {{ number_format($summary['user_activation_rate'], 1, ',', ' ') }}%
                </span>
            </div>
            <div class="mt-3 h-2.5 w-full overflow-hidden rounded-full bg-gray-100">
                <div class="h-2.5 rounded-full bg-emerald-600"
                    style="width: {{ min(100, $summary['user_activation_rate']) }}%"></div>
            </div>
            <div class="mt-2 text-xs text-gray-500">
                {{ $summary['active_users_contributing'] }} sur {{ $summary['active_users_total'] }} utilisateurs actifs ont rapporté ≥ 1 alerte sur 3 mois.
            </div>
        </x-ui-card>

        <x-ui-card>
            <div class="flex items-center justify-between">
                <div class="text-sm font-semibold text-gray-900">En attente hors SLA (&gt; {{ $overdueSla['sla_hours'] }}h)</div>
                <span class="text-2xl font-bold {{ $overdueSla['total'] > 0 ? 'text-red-700' : 'text-emerald-700' }}">
                    {{ number_format($overdueSla['total'], 0, ',', ' ') }}
                </span>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs">
                <span class="rounded-full border border-red-200 bg-red-50 px-2.5 py-1 font-medium text-red-700">
                    Dont {{ $overdueSla['unassigned_total'] }} non assignée(s)
                </span>
                <span class="rounded-full border border-gray-200 bg-gray-50 px-2.5 py-1 text-gray-600">
                    {{ count($overdueSla['by_province']) }} province(s) concernée(s)
                </span>
            </div>
            <div class="mt-2 text-xs text-gray-500">
                Alertes actuellement au statut « En attente » depuis plus de {{ $overdueSla['sla_hours'] }} heures.
            </div>
        </x-ui-card>
    </div>

    {{-- Row 3: Top 3 Organisations & Top 3 Users --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <x-ui-card title="Top 3 des organisations" subtitle="Organisations ayant rapporté le plus d'alertes sur les 3 derniers mois">
            @if (empty($topOrganisations))
                <div class="py-6 text-center text-sm text-gray-500">
                    Aucune alerte rapportée par une organisation sur les 3 derniers mois.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-gray-100 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="py-2 pr-3 text-left font-medium">#</th>
                                <th class="py-2 pr-3 text-left font-medium">Organisation</th>
                                <th class="py-2 px-2 text-right font-medium">Alertes</th>
                                <th class="py-2 px-2 text-right font-medium">Validées</th>
                                <th class="py-2 pl-2 text-right font-medium">Taux valid.</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($topOrganisations as $org)
                                <tr class="hover:bg-gray-50/70">
                                    <td class="py-3 pr-3 align-top">
                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full border text-xs font-bold {{ $rankBadge($org['rank']) }}">
                                            {{ $org['rank'] }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-3">
                                        <div class="font-semibold text-gray-900">{{ $org['label'] }}</div>
                                        @if ($org['sigle'] && $org['sigle'] !== $org['name'])
                                            <div class="text-xs text-gray-500">{{ $org['name'] }}</div>
                                        @endif
                                        <div class="mt-1 text-xs text-gray-400">
                                            {{ $org['active_reporters'] }} rapporteur(s)
                                            @if ($org['categorie'])
                                                • {{ $org['categorie'] }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="py-3 px-2 text-right font-bold text-gray-900">
                                        {{ number_format($org['alerts_total'], 0, ',', ' ') }}
                                    </td>
                                    <td class="py-3 px-2 text-right">
                                        <div class="font-semibold text-emerald-700">{{ number_format($org['validated_total'], 0, ',', ' ') }}</div>
                                        <div class="text-xs text-amber-600">{{ $org['pending_total'] }} att.</div>
                                    </td>
                                    <td class="py-3 pl-2 text-right">
                                        <div class="font-semibold text-gray-900">{{ number_format($org['validation_rate'], 1, ',', ' ') }}%</div>
                                        <div class="mt-1 ml-auto h-1.5 w-16 overflow-hidden rounded-full bg-gray-100">
                                            <div class="h-1.5 rounded-full bg-emerald-600"
                                                style="width: {{ min(100, $org['validation_rate']) }}%"></div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui-card>

        <x-ui-card title="Top 3 des utilisateurs" subtitle="Utilisateurs ayant rapporté le plus d'alertes sur les 3 derniers mois">
            @if (empty($topUsers))
                <div class="py-6 text-center text-sm text-gray-500">
                    Aucune alerte rapportée par un utilisateur sur les 3 derniers mois.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-gray-100 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="py-2 pr-3 text-left font-medium">#</th>
                                <th class="py-2 pr-3 text-left font-medium">Utilisateur</th>
                                <th class="py-2 px-2 text-right font-medium">Alertes</th>
                                <th class="py-2 px-2 text-right font-medium">Validées</th>
                                <th class="py-2 pl-2 text-right font-medium">Taux valid.</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($topUsers as $usr)
                                <tr class="hover:bg-gray-50/70">
                                    <td class="py-3 pr-3 align-top">
                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full border text-xs font-bold {{ $rankBadge($usr['rank']) }}">
                                            {{ $usr['rank'] }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-3">
                                        <div class="font-semibold text-gray-900">{{ $usr['name'] }}</div>
                                        <div class="text-xs text-gray-500">{{ $usr['organisation'] }} • {{ $usr['province'] }}</div>
                                        <div class="text-xs text-gray-400">{{ $usr['email'] }}</div>
                                    </td>
                                    <td class="py-3 px-2 text-right font-bold text-gray-900">
                                        {{ number_format($usr['alerts_total'], 0, ',', ' ') }}
                                    </td>
                                    <td class="py-3 px-2 text-right">
                                        <div class="font-semibold text-emerald-700">{{ number_format($usr['validated_total'], 0, ',', ' ') }}</div>
                                        <div class="text-xs text-amber-600">{{ $usr['pending_total'] }} att.</div>
                                    </td>
                                    <td class="py-3 pl-2 text-right">
                                        <div class="font-semibold text-gray-900">{{ number_format($usr['validation_rate'], 1, ',', ' ') }}%</div>
                                        <div class="mt-1 ml-auto h-1.5 w-16 overflow-hidden rounded-full bg-gray-100">
                                            <div class="h-1.5 rounded-full bg-onu"
                                                style="width: {{ min(100, $usr['validation_rate']) }}%"></div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui-card>
    </div>

    {{-- Row 4: Top 5 Validators (Superviseurs, Admins & Superadmins) --}}
    <x-ui-card title="Top 5 des validateurs (3 derniers mois)"
        subtitle="Superviseurs, administrateurs et super administrateurs ayant validé le plus d'alertes">
        @if (empty($topValidators))
            <div class="py-6 text-center text-sm text-gray-500">
                Aucune validation d'alerte enregistrée sur les 3 derniers mois.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-gray-100 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2 pr-3 text-left font-medium">#</th>
                            <th class="py-2 pr-3 text-left font-medium">Validateur</th>
                            <th class="py-2 px-3 text-left font-medium">Rôle</th>
                            <th class="py-2 px-3 text-left font-medium">Province</th>
                            <th class="py-2 px-3 text-right font-medium">Alertes validées</th>
                            <th class="py-2 px-3 text-right font-medium">Délai moyen</th>
                            <th class="py-2 pl-3 text-right font-medium">Respect SLA (≤ 24h)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($topValidators as $validator)
                            <tr class="hover:bg-gray-50/70">
                                <td class="py-3 pr-3">
                                    <span class="inline-flex h-6 w-6 items-center justify-center rounded-full border text-xs font-bold {{ $rankBadge($validator['rank']) }}">
                                        {{ $validator['rank'] }}
                                    </span>
                                </td>
                                <td class="py-3 pr-3">
                                    <div class="font-semibold text-gray-900">{{ $validator['name'] }}</div>
                                    <div class="text-xs text-gray-500">{{ $validator['email'] }}</div>
                                </td>
                                <td class="py-3 px-3">
                                    <span class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium {{ $roleBadge($validator['role_slug']) }}">
                                        {{ $validator['role_label'] }}
                                    </span>
                                </td>
                                <td class="py-3 px-3 text-gray-700">{{ $validator['province'] }}</td>
                                <td class="py-3 px-3 text-right font-bold text-onu">
                                    {{ number_format($validator['validated_total'], 0, ',', ' ') }}
                                </td>
                                <td class="py-3 px-3 text-right {{ $delayColor($validator['avg_validation_hours'], $summary['sla_validation_hours']) }}">
                                    {{ $formatHours($validator['avg_validation_hours']) }}
                                </td>
                                <td class="py-3 pl-3 text-right">
                                    <span class="font-semibold text-gray-900">{{ number_format($validator['within_sla_rate'], 1, ',', ' ') }}%</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui-card>

    {{-- Row 5: Overdue Validation SLA Breakdown --}}
    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <x-ui-card title="Alertes hors SLA (&gt; 24h) par province"
            subtitle="Répartition des alertes en attente de validation dépassant le délai cible">
            @if (empty($overdueSla['by_province']))
                <div class="py-6 text-center text-sm text-emerald-700">
                    Aucune alerte en attente hors SLA sur ce périmètre.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-gray-100 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="py-2 pr-3 text-left font-medium">Province</th>
                                <th class="py-2 px-3 text-right font-medium">En retard</th>
                                <th class="py-2 pl-3 text-right font-medium">Ancienneté max</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($overdueSla['by_province'] as $row)
                                <tr class="hover:bg-gray-50/70">
                                    <td class="py-2.5 pr-3 font-medium text-gray-900">{{ $row['label'] }}</td>
                                    <td class="py-2.5 px-3 text-right font-bold text-red-700">{{ number_format($row['total'], 0, ',', ' ') }}</td>
                                    <td class="py-2.5 pl-3 text-right text-gray-600">{{ $formatHours($row['oldest_hours']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui-card>

        <x-ui-card title="Alertes hors SLA (&gt; 24h) par superviseur assigné"
            subtitle="Charge en souffrance pour équilibrer la validation">
            @if (empty($overdueSla['by_supervisor']))
                <div class="py-6 text-center text-sm text-emerald-700">
                    Aucune alerte en attente hors SLA assignée ou non assignée.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="border-b border-gray-100 text-xs uppercase text-gray-500">
                            <tr>
                                <th class="py-2 pr-3 text-left font-medium">Superviseur</th>
                                <th class="py-2 px-3 text-left font-medium">Province</th>
                                <th class="py-2 px-3 text-right font-medium">En retard</th>
                                <th class="py-2 pl-3 text-right font-medium">Ancienneté max</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($overdueSla['by_supervisor'] as $row)
                                <tr class="hover:bg-gray-50/70">
                                    <td class="py-2.5 pr-3 font-medium {{ $row['user_id'] === null ? 'text-amber-800' : 'text-gray-900' }}">
                                        {{ $row['name'] }}
                                    </td>
                                    <td class="py-2.5 px-3 text-gray-600">{{ $row['province'] }}</td>
                                    <td class="py-2.5 px-3 text-right font-bold text-red-700">{{ number_format($row['total'], 0, ',', ' ') }}</td>
                                    <td class="py-2.5 pl-3 text-right text-gray-600">{{ $formatHours($row['oldest_hours']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui-card>
    </div>
</div>
