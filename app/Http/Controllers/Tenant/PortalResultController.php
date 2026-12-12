<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\StudentTermResult;
use App\Services\Academics\ReportCardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PortalResultController extends Controller
{
    public function parentIndex(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isParent(), 403);

        $children = $user->children();
        $childId = $request->query('student_id', session('active_child_id', $children->first()?->id));
        $selectedChild = $children->firstWhere('id', $childId);
        abort_unless($selectedChild !== null, 403);

        $results = StudentTermResult::where('tenant_id', $tenant->id)
            ->where('student_id', $selectedChild->id)
            ->whereHas('term', fn ($q) => $q->where('is_published', true))
            ->with(['term.academicYear', 'section.schoolClass'])
            ->latest('compiled_at')
            ->get();

        return view('tenant.portal.results', [
            'student' => $selectedChild,
            'results' => $results,
            'isParent' => true,
        ]);
    }

    public function studentIndex(): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isStudent(), 403);

        $student = $user->student;
        abort_unless($student && $student->tenant_id === $tenant->id, 403);

        $results = StudentTermResult::where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->whereHas('term', fn ($q) => $q->where('is_published', true))
            ->with(['term.academicYear', 'section.schoolClass'])
            ->latest('compiled_at')
            ->get();

        return view('tenant.portal.results', [
            'student' => $student,
            'results' => $results,
            'isParent' => false,
        ]);
    }

    public function downloadPdf(StudentTermResult $result, ReportCardService $service): Response
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($result->tenant_id === $tenant->id, 403);

        $result->loadMissing('term');
        abort_unless($result->term && $result->term->is_published, 403, 'Report card is not published yet.');

        if ($user->isStudent()) {
            $student = $user->student;
            abort_unless($student && $student->id === $result->student_id, 403);
        } elseif ($user->isParent()) {
            $allowedIds = $user->children()->pluck('id')->all();
            abort_unless(in_array($result->student_id, $allowedIds, true), 403);
        } else {
            abort(403);
        }

        $data = $service->buildReportCardData($result);
        $pdf = Pdf::loadView('tenant.academics.pdf.report_card', $data)->setPaper('a4', 'portrait');

        return $pdf->download("report-card-{$result->student->admission_number}.pdf");
    }
}
