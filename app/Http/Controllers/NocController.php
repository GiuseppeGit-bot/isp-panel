<?php

namespace App\Http\Controllers;

use App\Services\NocSnapshotService;
use Illuminate\View\View;

class NocController extends Controller
{
    public function index(NocSnapshotService $noc): View
    {
        return view('noc.index', $noc->snapshot());
    }
}
