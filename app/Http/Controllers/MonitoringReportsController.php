<?php

namespace App\Http\Controllers;

use App\Actions\UpdateZabbixMonitoringReport;
use App\Http\Requests\GenerateMonitoringReportRequest;
use App\Models\Customer;
use App\Models\MonitoringReport;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class MonitoringReportsController extends Controller
{
    public function index(Customer $customer): View
    {
        $reports = MonitoringReport::query()
            ->where('customer_id', $customer->id)
            ->latest('period_start')
            ->paginate(12);

        return view('monitoring-reports.index', [
            'customer' => $customer,
            'reports' => $reports,
            'defaultMonth' => now()->subMonthNoOverflow()->format('Y-m'),
        ]);
    }

    public function store(
        GenerateMonitoringReportRequest $request,
        Customer $customer,
        UpdateZabbixMonitoringReport $updateReport,
    ): RedirectResponse {
        $validated = $request->validated();
        $month = Carbon::createFromFormat('Y-m', (string) $validated['month'])->startOfMonth();

        $report = $updateReport->execute(
            $customer,
            $month->clone(),
            $month->clone()->endOfMonth(),
            $request->user(),
        );

        return redirect()
            ->route('monitoring-reports.show', [$customer, $report])
            ->with('status', 'Report Zabbix rigenerato.');
    }

    public function show(Customer $customer, MonitoringReport $monitoringReport): View
    {
        abort_unless($monitoringReport->customer_id === $customer->id, 404);

        return view('monitoring-reports.show', [
            'customer' => $customer,
            'report' => $monitoringReport,
        ]);
    }

    public function preview(Customer $customer, MonitoringReport $monitoringReport): View
    {
        abort_unless($monitoringReport->customer_id === $customer->id, 404);

        return view('monitoring-reports.preview', [
            'customer' => $customer,
            'report' => $monitoringReport,
        ]);
    }
}
