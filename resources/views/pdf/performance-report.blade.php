@php
    $summary = $report['summary'];
    $filters = $report['filters'];
    $topOrganisations = $report['top_organisations'];
    $topUsers = $report['top_users'];
    $topValidators = $report['top_validators'];
    $overdueSla = $report['overdue_sla'];

    $periodStartLabel = \Illuminate\Support\Carbon::parse($filters['period_start'])->format('d/m/Y');
    $periodEndLabel = \Illuminate\Support\Carbon::parse($filters['period_end'])->format('d/m/Y');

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
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport de performance — AlertBook</title>
    <style>
        @page {
            margin: 18mm 12mm 16mm 12mm;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #1f2937;
            background: #ffffff;
        }

        .footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: -9mm;
            color: #64748b;
            font-size: 8px;
            border-top: 1px solid #dbe5ef;
            padding-top: 4px;
        }

        .page-number:after {
            content: counter(page);
        }

        .banner {
            margin: -6mm 0 12px 0;
            padding: 14px 16px;
            color: #ffffff;
            background: #0b4f8a;
            border-radius: 8px;
        }

        .banner h1 {
            margin: 0;
            font-size: 19px;
            line-height: 1.2;
        }

        .banner .meta {
            margin-top: 6px;
            font-size: 9.5px;
            color: #dbeafe;
        }

        .kpi-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 10px -6px;
        }

        .kpi-grid td {
            border: 0;
            padding: 0;
            vertical-align: top;
            width: 25%;
        }

        .kpi-grid-3 td {
            width: 33.33%;
        }

        .metric {
            background: #f8fafc;
            border: 1px solid #dbe5ef;
            border-radius: 7px;
            padding: 9px 10px;
        }

        .metric .label {
            font-size: 7.5px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: .04em;
        }

        .metric .value {
            margin-top: 4px;
            font-size: 17px;
            font-weight: 700;
            color: #0b4f8a;
        }

        .metric .value.green { color: #047857; }
        .metric .value.red { color: #b91c1c; }
        .metric .value.amber { color: #b45309; }

        .metric .sub {
            margin-top: 3px;
            font-size: 8px;
            color: #64748b;
        }

        .bar {
            margin-top: 5px;
            height: 6px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
        }

        .bar span {
            display: block;
            height: 6px;
            border-radius: 999px;
            background: #0b4f8a;
        }

        .bar.green span {
            background: #059669;
        }

        .section {
            page-break-inside: avoid;
            background: #ffffff;
            border: 1px solid #dbe5ef;
            border-radius: 8px;
            padding: 10px 12px;
            margin: 10px 0;
        }

        .section h2 {
            margin: 0 0 2px 0;
            font-size: 12px;
            color: #0b4f8a;
        }

        .section .subtitle {
            margin: 0 0 8px 0;
            font-size: 8.5px;
            color: #64748b;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
        }

        table.data th,
        table.data td {
            border: 1px solid #e2e8f0;
            padding: 5px 6px;
            vertical-align: middle;
        }

        table.data th {
            background: #f1f5f9;
            color: #334155;
            text-align: left;
            font-size: 8px;
            text-transform: uppercase;
        }

        .right {
            text-align: right;
        }

        .center {
            text-align: center;
        }

        .muted {
            color: #64748b;
            font-size: 8px;
        }

        .bold {
            font-weight: 700;
        }

        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 999px;
            font-size: 7.5px;
            font-weight: 700;
            background: #e6f0fa;
            color: #0b4f8a;
        }

        .badge-rank {
            display: inline-block;
            width: 18px;
            text-align: center;
            padding: 2px 0;
            border-radius: 999px;
            font-size: 8px;
            font-weight: 700;
            background: #fef3c7;
            color: #92400e;
        }

        .text-green { color: #047857; }
        .text-red { color: #b91c1c; }
        .text-amber { color: #b45309; }

        .two-col {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 0 -8px;
        }

        .two-col > tbody > tr > td {
            width: 50%;
            border: 0;
            padding: 0;
            vertical-align: top;
        }
    </style>
</head>
<body>
    <div class="footer">
        <table style="width:100%; border-collapse:collapse;">
            <tr>
                <td style="border:0; padding:0;">
                    AlertBook — Rapport de performance • Généré par {{ $generatedBy->name ?? 'Super Administrateur' }} le {{ $generatedAt->format('d/m/Y à H:i') }}
                </td>
                <td style="border:0; padding:0; text-align:right;">
                    Page <span class="page-number"></span>
                </td>
            </tr>
        </table>
    </div>

    <div class="banner">
        <h1>Rapport de performance opérationnelle</h1>
        <div class="meta">
            Période glissante ({{ $filters['months'] }} mois) : <strong>{{ $periodStartLabel }} au {{ $periodEndLabel }}</strong>
            &nbsp;|&nbsp;
            Périmètre : <strong>{{ $filters['province_name'] ?? 'Toutes les provinces' }}</strong>
            &nbsp;|&nbsp;
            Généré le {{ $generatedAt->format('d/m/Y à H:i') }}
        </div>
    </div>

    {{-- Row 1: Core KPIs --}}
    <table class="kpi-grid">
        <tr>
            <td>
                <div class="metric">
                    <div class="label">Total organisations</div>
                    <div class="value">{{ number_format($summary['organisations_total'], 0, ',', ' ') }}</div>
                    <div class="sub">{{ $summary['organisations_active'] }} actives • {{ $summary['organisations_contributing'] }} contributrices</div>
                </div>
            </td>
            <td>
                <div class="metric">
                    <div class="label">Utilisateurs actifs</div>
                    <div class="value green">{{ number_format($summary['active_users_total'], 0, ',', ' ') }}</div>
                    <div class="sub">{{ $summary['active_users_contributing'] }} contributeurs • {{ $summary['inactive_users_total'] }} inactifs</div>
                </div>
            </td>
            <td>
                <div class="metric">
                    <div class="label">Alertes rapportées (3m)</div>
                    <div class="value">{{ number_format($summary['alerts_total'], 0, ',', ' ') }}</div>
                    <div class="sub">{{ $summary['alerts_validated'] }} validées ({{ number_format($summary['alerts_validation_rate'], 1, ',', ' ') }}%)</div>
                </div>
            </td>
            <td>
                <div class="metric">
                    <div class="label">Délai moyen validation</div>
                    <div class="value {{ $summary['avg_validation_hours'] !== null && $summary['avg_validation_hours'] > $summary['sla_validation_hours'] ? 'red' : 'green' }}">
                        {{ $formatHours($summary['avg_validation_hours']) }}
                    </div>
                    <div class="sub">{{ number_format($summary['within_sla_rate'], 1, ',', ' ') }}% ≤ {{ $summary['sla_validation_hours'] }}h ({{ $summary['validations_total'] }} val.)</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- Row 2: Operational Activation & SLA --}}
    <table class="kpi-grid kpi-grid-3">
        <tr>
            <td>
                <div class="metric">
                    <div class="label">Activation organisations (3m)</div>
                    <div class="value">{{ number_format($summary['organisation_activation_rate'], 1, ',', ' ') }}%</div>
                    <div class="bar"><span style="width: {{ min(100, $summary['organisation_activation_rate']) }}%"></span></div>
                    <div class="sub">{{ $summary['organisations_contributing'] }} / {{ $summary['organisations_total'] }} organisations</div>
                </div>
            </td>
            <td>
                <div class="metric">
                    <div class="label">Activation utilisateurs actifs (3m)</div>
                    <div class="value green">{{ number_format($summary['user_activation_rate'], 1, ',', ' ') }}%</div>
                    <div class="bar green"><span style="width: {{ min(100, $summary['user_activation_rate']) }}%"></span></div>
                    <div class="sub">{{ $summary['active_users_contributing'] }} / {{ $summary['active_users_total'] }} utilisateurs actifs</div>
                </div>
            </td>
            <td>
                <div class="metric">
                    <div class="label">En attente hors SLA (&gt; {{ $overdueSla['sla_hours'] }}h)</div>
                    <div class="value {{ $overdueSla['total'] > 0 ? 'red' : 'green' }}">{{ number_format($overdueSla['total'], 0, ',', ' ') }}</div>
                    <div class="sub">Dont {{ $overdueSla['unassigned_total'] }} non assignée(s)</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- Top 3 Organisations --}}
    <div class="section">
        <h2>Top 3 des organisations (3 derniers mois)</h2>
        <div class="subtitle">Organisations ayant rapporté le plus d'alertes entre le {{ $periodStartLabel }} et le {{ $periodEndLabel }}.</div>
        @if (empty($topOrganisations))
            <div class="muted">Aucune alerte rapportée par une organisation sur la période.</div>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th class="center" style="width:32px;">#</th>
                        <th>Organisation</th>
                        <th class="right">Rapporteurs</th>
                        <th class="right">Alertes</th>
                        <th class="right">Validées</th>
                        <th class="right">En attente</th>
                        <th class="right">Taux validation</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($topOrganisations as $org)
                        <tr>
                            <td class="center"><span class="badge-rank">{{ $org['rank'] }}</span></td>
                            <td>
                                <div class="bold">{{ $org['label'] }}</div>
                                @if ($org['sigle'] && $org['sigle'] !== $org['name'])
                                    <div class="muted">{{ $org['name'] }}</div>
                                @endif
                            </td>
                            <td class="right">{{ $org['active_reporters'] }}</td>
                            <td class="right bold">{{ number_format($org['alerts_total'], 0, ',', ' ') }}</td>
                            <td class="right text-green bold">{{ number_format($org['validated_total'], 0, ',', ' ') }}</td>
                            <td class="right text-amber">{{ number_format($org['pending_total'], 0, ',', ' ') }}</td>
                            <td class="right bold">{{ number_format($org['validation_rate'], 1, ',', ' ') }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Top 3 Users --}}
    <div class="section">
        <h2>Top 3 des utilisateurs (3 derniers mois)</h2>
        <div class="subtitle">Utilisateurs ayant rapporté le plus d'alertes sur la période.</div>
        @if (empty($topUsers))
            <div class="muted">Aucune alerte rapportée par un utilisateur sur la période.</div>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th class="center" style="width:32px;">#</th>
                        <th>Utilisateur</th>
                        <th>Organisation</th>
                        <th>Province</th>
                        <th class="right">Alertes</th>
                        <th class="right">Validées</th>
                        <th class="right">Taux validation</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($topUsers as $usr)
                        <tr>
                            <td class="center"><span class="badge-rank">{{ $usr['rank'] }}</span></td>
                            <td>
                                <div class="bold">{{ $usr['name'] }}</div>
                                <div class="muted">{{ $usr['email'] }}</div>
                            </td>
                            <td>{{ $usr['organisation'] }}</td>
                            <td>{{ $usr['province'] }}</td>
                            <td class="right bold">{{ number_format($usr['alerts_total'], 0, ',', ' ') }}</td>
                            <td class="right text-green bold">{{ number_format($usr['validated_total'], 0, ',', ' ') }}</td>
                            <td class="right bold">{{ number_format($usr['validation_rate'], 1, ',', ' ') }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Top 5 Validators --}}
    <div class="section">
        <h2>Top 5 des validateurs (3 derniers mois)</h2>
        <div class="subtitle">Superviseurs, administrateurs et super administrateurs ayant validé le plus d'alertes.</div>
        @if (empty($topValidators))
            <div class="muted">Aucune validation enregistrée sur la période.</div>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th class="center" style="width:32px;">#</th>
                        <th>Validateur</th>
                        <th>Rôle</th>
                        <th>Province</th>
                        <th class="right">Validées</th>
                        <th class="right">Délai moyen</th>
                        <th class="right">Respect SLA (≤ 24h)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($topValidators as $validator)
                        <tr>
                            <td class="center"><span class="badge-rank">{{ $validator['rank'] }}</span></td>
                            <td>
                                <div class="bold">{{ $validator['name'] }}</div>
                                <div class="muted">{{ $validator['email'] }}</div>
                            </td>
                            <td><span class="badge">{{ $validator['role_label'] }}</span></td>
                            <td>{{ $validator['province'] }}</td>
                            <td class="right bold">{{ number_format($validator['validated_total'], 0, ',', ' ') }}</td>
                            <td class="right {{ $validator['avg_validation_hours'] !== null && $validator['avg_validation_hours'] > $summary['sla_validation_hours'] ? 'text-red bold' : 'text-green bold' }}">
                                {{ $formatHours($validator['avg_validation_hours']) }}
                            </td>
                            <td class="right bold">{{ number_format($validator['within_sla_rate'], 1, ',', ' ') }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- Overdue SLA > 24h Breakdown --}}
    <table class="two-col">
        <tbody>
            <tr>
                <td>
                    <div class="section" style="margin:0;">
                        <h2>Hors SLA (&gt; 24h) par province</h2>
                        <div class="subtitle">Alertes en attente dépassant 24h.</div>
                        @if (empty($overdueSla['by_province']))
                            <div class="muted text-green">Aucune alerte hors SLA.</div>
                        @else
                            <table class="data">
                                <thead>
                                    <tr>
                                        <th>Province</th>
                                        <th class="right">En retard</th>
                                        <th class="right">Max</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($overdueSla['by_province'] as $row)
                                        <tr>
                                            <td class="bold">{{ $row['label'] }}</td>
                                            <td class="right text-red bold">{{ number_format($row['total'], 0, ',', ' ') }}</td>
                                            <td class="right">{{ $formatHours($row['oldest_hours']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </td>
                <td>
                    <div class="section" style="margin:0;">
                        <h2>Hors SLA (&gt; 24h) par superviseur</h2>
                        <div class="subtitle">Répartition de la charge en souffrance.</div>
                        @if (empty($overdueSla['by_supervisor']))
                            <div class="muted text-green">Aucune alerte hors SLA.</div>
                        @else
                            <table class="data">
                                <thead>
                                    <tr>
                                        <th>Superviseur</th>
                                        <th class="right">En retard</th>
                                        <th class="right">Max</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($overdueSla['by_supervisor'] as $row)
                                        <tr>
                                            <td>
                                                <div class="bold">{{ $row['name'] }}</div>
                                                <div class="muted">{{ $row['province'] }}</div>
                                            </td>
                                            <td class="right text-red bold">{{ number_format($row['total'], 0, ',', ' ') }}</td>
                                            <td class="right">{{ $formatHours($row['oldest_hours']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </td>
            </tr>
        </tbody>
    </table>
</body>
</html>
