<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PerformanceReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PerformanceReportController extends Controller
{
    public function download(Request $request, PerformanceReportService $service)
    {
        $user = $request->user();

        if (! $user?->hasRole('superadmin')) {
            abort(403, 'Accès réservé aux super administrateurs.');
        }

        $validated = $request->validate([
            'province' => ['nullable', 'string', 'exists:provinces,code_province'],
        ]);

        $provinceCode = $validated['province'] ?? null;
        $report = $service->build(
            provinceCode: $provinceCode,
            months: PerformanceReportService::DEFAULT_MONTHS
        );
        $generatedAt = now();

        $pdf = Pdf::loadView('pdf.performance-report', [
            'report' => $report,
            'generatedBy' => $user->loadMissing('organisation'),
            'generatedAt' => $generatedAt,
        ])->setPaper('a4', 'portrait')
            ->setOptions([
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
            ]);

        $scopeSlug = $report['filters']['province_code'] ?: 'global';
        $filename = sprintf('Rapport-Performance-%s-%s.pdf', $scopeSlug, $generatedAt->format('Ymd'));

        return $pdf->download($filename);
    }
}
