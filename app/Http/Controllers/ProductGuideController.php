<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductGuideController extends Controller
{
    public function index(): View
    {
        $tenant = app('currentTenant');
        $workflows = collect(config('product_workflows', []));

        return view('guide.index', [
            'workflows' => $workflows,
            'tenant' => $tenant,
            'isPublic' => false,
            'layout' => 'layouts.tenant',
        ]);
    }

    public function show(string $slug): View
    {
        $tenant = app('currentTenant');
        $workflows = collect(config('product_workflows', []));
        $workflow = $workflows->firstWhere('slug', $slug);
        abort_unless($workflow !== null, 404);

        return view('guide.show', [
            'workflow' => $workflow,
            'allWorkflows' => $workflows,
            'tenant' => $tenant,
            'isPublic' => false,
            'layout' => 'layouts.tenant',
        ]);
    }

    public function publicIndex(): View
    {
        $workflows = collect(config('product_workflows', []));

        return view('guide.index', [
            'workflows' => $workflows,
            'tenant' => null,
            'isPublic' => true,
            'layout' => 'layouts.central',
        ]);
    }

    public function publicShow(string $slug): View
    {
        $workflows = collect(config('product_workflows', []));
        $workflow = $workflows->firstWhere('slug', $slug);
        abort_unless($workflow !== null, 404);

        return view('guide.show', [
            'workflow' => $workflow,
            'allWorkflows' => $workflows,
            'tenant' => null,
            'isPublic' => true,
            'layout' => 'layouts.central',
        ]);
    }
}
