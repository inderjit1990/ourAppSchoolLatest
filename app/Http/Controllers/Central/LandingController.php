<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function index(): View
    {
        $plans = Plan::where('is_active', true)->orderBy('price_monthly')->get();
        return view('central.landing', compact('plans'));
    }
}
