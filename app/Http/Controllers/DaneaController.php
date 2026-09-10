<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DaneaSyncRun;
use Illuminate\View\View;

class DaneaController extends Controller
{
    public function index(): View
    {
        $lastSync = DaneaSyncRun::query()->latest('completed_at')->first();
        $syncedCustomersCount = Customer::query()
            ->whereNotNull('danea_synced_at')
            ->whereNull('danea_excluded_at')
            ->count();
        $connectivityCustomersCount = Customer::query()
            ->whereNotNull('danea_synced_at')
            ->whereNull('danea_excluded_at')
            ->where('has_connectivity_services', true)
            ->count();

        return view('danea.index', [
            'lastSync' => $lastSync,
            'syncedCustomersCount' => $syncedCustomersCount,
            'connectivityCustomersCount' => $connectivityCustomersCount,
        ]);
    }
}
