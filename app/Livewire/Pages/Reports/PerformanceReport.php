<?php

declare(strict_types=1);

namespace App\Livewire\Pages\Reports;

use App\Models\Province;
use App\Services\PerformanceReportService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class PerformanceReport extends Component
{
    public string $selectedProvince = '';

    /** @var array<int, array{code_province: string, nom_province: string}> */
    public array $provinces = [];

    private bool $forceRefresh = false;

    public function mount(): void
    {
        $this->ensureSuperAdmin();

        $query = Province::withoutGlobalScope('active')->orderBy('nom_province');

        if (Schema::hasColumn('provinces', 'is_active')) {
            $query->where('is_active', 'YES');
        }

        $this->provinces = $query
            ->get(['code_province', 'nom_province'])
            ->map(fn (Province $province): array => [
                'code_province' => (string) $province->code_province,
                'nom_province' => (string) $province->nom_province,
            ])
            ->all();
    }

    public function refreshReport(): void
    {
        $this->ensureSuperAdmin();
        $this->forceRefresh = true;
        $this->dispatch('toast', message: 'Rapport de performance actualisé.', type: 'success', duration: 3000);
    }

    public function render(PerformanceReportService $service)
    {
        $this->ensureSuperAdmin();

        $report = $service->build(
            provinceCode: $this->selectedProvince !== '' ? $this->selectedProvince : null,
            months: PerformanceReportService::DEFAULT_MONTHS,
            forceRefresh: $this->forceRefresh
        );

        $this->forceRefresh = false;

        $pdfUrl = route('reports.performance.pdf', array_filter([
            'province' => $this->selectedProvince !== '' ? $this->selectedProvince : null,
        ]));

        return view('livewire.pages.reports.performance-report', [
            'report' => $report,
            'pdfUrl' => $pdfUrl,
        ])->title('Rapport de performance — AlertBook');
    }

    private function ensureSuperAdmin(): void
    {
        if (! Auth::user()?->hasRole('superadmin')) {
            abort(403, 'Accès réservé aux super administrateurs.');
        }
    }
}
