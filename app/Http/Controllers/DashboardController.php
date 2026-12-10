<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dashboardService): View
    {
        $salesStats = $dashboardService->salesStats();
        $inventoryStats = $dashboardService->inventoryStats();

        /** Maanyag's full jump-in plays once per login; later visits get a short wave. */
        $maanyagEntrance = $request->session()->get('maanyag_entrance_played', false) ? 'greet' : 'full';
        $request->session()->put('maanyag_entrance_played', true);

        return view('dashboard', [
            'salesStats' => $salesStats,
            'inventoryStats' => $inventoryStats,
            'lowStockProducts' => $dashboardService->lowStockProducts(),
            'lowStockCount' => $dashboardService->lowStockCount(),
            'unpaidSummary' => $dashboardService->unpaidSummary(),
            'weekStats' => $dashboardService->weekStats(),
            'productStats' => $dashboardService->productStats(),
            'maanyagEntrance' => $maanyagEntrance,
        ]);
    }
}
