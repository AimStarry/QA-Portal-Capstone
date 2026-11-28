<?php

namespace App\Http\Controllers;

use App\Mail\QaAdminAlertMail;
use App\Models\AccreditingBody;
use App\Models\College;
use App\Models\ComplianceAssignment;
use App\Models\ComplianceRecord;
use App\Models\Notification;
use App\Models\Program;
use App\Models\ResponsibleUnit;
use App\Models\User;
use App\Services\ComplianceService;
use App\Services\GeneralInstrumentService;
use App\Services\RiskAutoLogService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ComplianceController extends Controller
{
    public function __construct(private ComplianceService $service) {}

    private function userScopeFilter(object $user): \Closure
    {
        // Resolve the user's department/unit ID and its parent (school) ID
        $userUnitId   = $user->responsible_unit_id ?? $user->unit_id ?? null;
        $unitName     = $user->unit->name ?? '';
        $unitCode     = $user->unit->code ?? '';

        // Also pull the name from the ResponsibleUnit record if available
        $ru = $userUnitId ? \App\Models\ResponsibleUnit::with('parent')->find($userUnitId) : null;
        $ruName   = $ru->name ?? $unitName;
        $ruCode   = $ru->code ?? $unitCode;

        return function ($q) use ($userUnitId, $ruName, $ruCode) {
            $q->where(function ($sq) use ($userUnitId, $ruName, $ruCode) {
                // Always show items targeted at "all units"
                $sq->orWhere('responsible_unit', 'like', '%All Units%')
                   ->orWhere('responsible_unit', 'like', '%All Departments%');

                // Match by FK on the compliance record itself (most accurate)
                if ($userUnitId) {
                    $sq->orWhere('responsible_unit_id', $userUnitId);
                }

                // Match via assignment to this specific unit
                if ($userUnitId) {
                    $sq->orWhereHas('assignments', fn ($aq) =>
                        $aq->where('responsible_unit_id', $userUnitId)
                    );
                }

                // Legacy text-based fallback
                if ($ruName) $sq->orWhere('responsible_unit', 'like', "%{$ruName}%");
                if ($ruCode) $sq->orWhere('responsible_unit', 'like', "%{$ruCode}%");
            });
        };
    }

    private function userCanAccessRecord(ComplianceRecord $compliance, object $user): bool
    {
        if ($user->usertype === 'QA Admin') {
            return true;
        }

        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $collegeId = $user->college_id;
            $viaProgram = $compliance->program && $compliance->program->college_id == $collegeId;
            $viaAssignment = $compliance->assignments
                ->filter(fn ($a) => $a->program && $a->program->college_id == $collegeId)
                ->isNotEmpty();
            return $viaProgram || $viaAssignment;
        }

        if ($user->usertype === 'Head of Unit') {
            $userUnitId = $user->responsible_unit_id ?? $user->unit_id ?? null;
            $ru         = $userUnitId ? \App\Models\ResponsibleUnit::find($userUnitId) : null;
            $ruName     = $ru->name ?? ($user->unit->name ?? '');
            $ruCode     = $ru->code ?? ($user->unit->code ?? '');

            // Match by FK on the compliance record
            if ($userUnitId && $compliance->responsible_unit_id == $userUnitId) {
                return true;
            }

            // Match via assignment
            if ($userUnitId && $compliance->assignments->where('responsible_unit_id', $userUnitId)->isNotEmpty()) {
                return true;
            }

            // Legacy text-based check
            $viaLegacy = (
                str_contains($compliance->responsible_unit ?? '', 'All Units') ||
                str_contains($compliance->responsible_unit ?? '', 'All Departments') ||
                ($ruName && str_contains($compliance->responsible_unit ?? '', $ruName)) ||
                ($ruCode && str_contains($compliance->responsible_unit ?? '', $ruCode))
            );

            return $viaLegacy;
        }

        return false;
    }

    public function index(Request $request)
    {
        $user       = auth()->user();
        $role       = $user->usertype === 'QA Admin' ? session('active_role', 'QA Admin') : 'Unit or Department';
        $collegeId  = $user->college_id;
        $unitFilter = $this->userScopeFilter($user);

        if ($user->usertype !== 'QA Admin') {
            session(['active_role' => 'Unit or Department']);
        }

        $programsQuery = Program::with('college')->orderBy('program_code');
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $programsQuery->where('college_id', $collegeId);
        }
        $programs = $programsQuery->get();

        $college     = $user->college;
        $collegeName = $college->name ?? '';
        $collegeCode = $college->code ?? '';

        $deanScope = function ($q) use ($collegeId, $collegeName, $collegeCode) {
            $q->whereHas('program', fn ($pq) => $pq->where('college_id', $collegeId))
              ->orWhereHas('assignments.program', fn ($pq) => $pq->where('college_id', $collegeId));

            if ($collegeName) {
                $q->orWhere('school', 'like', "%{$collegeName}%")
                  ->orWhereHas('assignments', fn ($aq) => $aq->where('school_name', 'like', "%{$collegeName}%"));
            }
            if ($collegeCode) {
                $q->orWhere('school', 'like', "%{$collegeCode}%")
                  ->orWhereHas('assignments', fn ($aq) => $aq->where('school_name', 'like', "%{$collegeCode}%"));
            }
            $q->orWhere('school', 'like', '%All Schools%')
              ->orWhere('school', 'like', '%All Colleges%');
        };

        $baseQuery = ComplianceRecord::query();
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $baseQuery->where($deanScope);
        } elseif ($user->usertype === 'Head of Unit') {
            $baseQuery->where($unitFilter);
        }

        $bodies     = (clone $baseQuery)->distinct()->pluck('accrediting_body')->filter()->sort()->values();
        $categories = (clone $baseQuery)->pluck('category')
            ->flatMap(fn ($c) => preg_split('/[,;]+/', $c))
            ->map(fn ($c) => trim($c))->filter()->unique()->sort()->values();
        $areas = (clone $baseQuery)->pluck('area')
            ->flatMap(fn ($a) => preg_split('/[,;]+/', $a))
            ->map(fn ($a) => trim($a))->filter()->unique()->sort()->values();

        $totalCompliance      = (clone $baseQuery)->count();
        $compliantCount       = (clone $baseQuery)->where('status', 'Accomplished')->count();
        $nonCompliantCount    = (clone $baseQuery)->where('status', 'Not Accomplished')->count();
        $pendingCount         = (clone $baseQuery)->where('status', 'Resolution and Tracking')->count();
        $pendingApprovalCount = (clone $baseQuery)->where('status', 'Pending Approval')->count();

        $query = ComplianceRecord::with(['program', 'assignments.program', 'assignments.responsibleUnit']);
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $query->where($deanScope);
        } elseif ($user->usertype === 'Head of Unit') {
            // $unitFilter already scopes to: direct responsible_unit_id match,
            // assignment-level match, and legacy text-based match.
            $query->where($unitFilter);
        }

        if ($request->filled('search')) {
            $s = $request->input('search');
            $query->where(function ($q) use ($s) {
                $q->where('recommendation', 'like', "%{$s}%")
                  ->orWhere('responsible_unit', 'like', "%{$s}%")
                  ->orWhere('category', 'like', "%{$s}%")
                  ->orWhere('area', 'like', "%{$s}%")
                  ->orWhere('general_area', 'like', "%{$s}%")
                  ->orWhere('school', 'like', "%{$s}%")
                  ->orWhereHas('program', fn ($pq) => $pq->where('program_code', 'like', "%{$s}%"))
                  ->orWhereHas('assignments.program', fn ($pq) => $pq->where('program_code', 'like', "%{$s}%"))
                  ->orWhereHas('assignments.responsibleUnit', fn ($ruq) => $ruq->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
            });
        }
        if ($request->filled('status'))   $query->where('status', $request->input('status'));
        if ($request->filled('body'))     $query->where('accrediting_body', $request->input('body'));
        if ($request->filled('category')) $query->where('category', 'like', '%' . $request->input('category') . '%');
        if ($request->filled('area'))     $query->where('area', 'like', '%' . $request->input('area') . '%');
        if ($request->filled('general_area')) $query->where('general_area', 'like', '%' . $request->input('general_area') . '%');
        if ($request->filled('priority')) $query->where('priority', $request->input('priority'));
        if ($request->filled('responsible_unit')) {
            $unit = $request->input('responsible_unit');
            $query->where(function ($q) use ($unit) {
                $q->where('responsible_unit', $unit)
                  ->orWhereHas('assignments.responsibleUnit', fn ($ruq) => $ruq->where('name', $unit)->orWhere('code', $unit));
            });
        }

        $complianceRecords = $query->orderBy('due_date', 'asc')->get();

        $pendingApprovals = ($role === 'QA Admin')
            ? ComplianceRecord::with(['program', 'assignments.program', 'assignments.responsibleUnit'])
                ->where(function ($q) {
                    $q->where('approval_state', 'Pending Approval')
                      ->orWhereHas('assignments', fn ($aq) => $aq->where('approval_state', 'Pending Approval'));
                })
                ->orderBy('updated_at', 'desc')->get()
            : collect();

        $responsibleUnits    = ComplianceRecord::distinct()->pluck('responsible_unit')->filter()->sort()->values();
        $dbResponsibleUnits  = ResponsibleUnit::with(['users', 'parent', 'children'])->orderBy('name')->get();
        $colleges            = College::orderBy('name')->get();
        $units               = \App\Models\Unit::orderBy('name')->get();
        $dbAccreditingBodies = AccreditingBody::orderBy('code')->get();

        $contactsMap = [];
        $usersForMap = User::whereIn('usertype', ['Dean', 'Head of Unit', 'Principal'])->with(['college', 'unit'])->get();
        $emailDomain = config('institution.email_domain', 'hau.edu.ph');
        foreach ($usersForMap as $u) {
            if (($u->usertype === 'Dean' || $u->usertype === 'Principal') && $u->college) {
                $contactsMap[$u->college->name] = [
                    'name'  => $u->name,
                    'email' => $u->email ?? ($u->username . '@' . $emailDomain),
                ];
            } elseif ($u->usertype === 'Head of Unit' && $u->unit) {
                $contactsMap[$u->unit->name] = [
                    'name'  => $u->name,
                    'email' => $u->email ?? ($u->username . '@' . $emailDomain),
                ];
            }
        }

        $recentQuery = ComplianceRecord::with(['program'])->where('status', 'Accomplished');
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $recentQuery->where($deanScope);
        } elseif ($user->usertype === 'Head of Unit') {
            $recentQuery->where($unitFilter);
        }
        $recentlyCompletedRecommendations = $recentQuery->orderBy('updated_at', 'desc')->take(10)->get();

        $summaryQuery = Program::query();
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $summaryQuery->where('college_id', $collegeId)->with(['complianceRecords']);
        } elseif ($user->usertype === 'Head of Unit') {
            $summaryQuery->whereHas('complianceRecords', $unitFilter)
                ->with(['complianceRecords' => $unitFilter]);
        } else {
            $summaryQuery->with(['complianceRecords']);
        }

        $programComplianceSummary = $summaryQuery->get()->map(function ($p) {
            $total     = $p->complianceRecords->count();
            $completed = $p->complianceRecords->where('status', 'Accomplished')->count();
            $rate      = $total > 0 ? round(($completed / $total) * 100) : 0;
            $status    = $total === 0 ? 'No Tasks' : ($rate === 100 ? 'Accomplished' : 'In Progress');
            return (object) [
                'code'      => $p->program_code,
                'name'      => $p->program_name,
                'total'     => $total,
                'completed' => $completed,
                'rate'      => $rate,
                'status'    => $status,
            ];
        })->filter(fn ($p) => $p->total > 0)->sortByDesc('rate')->values();

        $generalInstrumentDomains = GeneralInstrumentService::domains();
        $generalAreaMap           = GeneralInstrumentService::areaMappings();
        $dbGeneralAreas           = (clone $baseQuery)->pluck('general_area')
            ->flatMap(fn ($g) => preg_split('/[;]+/', (string) $g))
            ->map(fn ($g) => trim($g))
            ->filter();
        $generalAreas = collect($generalInstrumentDomains)->merge($dbGeneralAreas)->unique()->values();
        $generalInstrumentSummary = GeneralInstrumentService::buildSummary($complianceRecords);

        return view('compliance.index', compact(
            'role', 'complianceRecords', 'programs', 'bodies', 'categories', 'areas',
            'generalAreas', 'generalInstrumentDomains', 'generalAreaMap', 'generalInstrumentSummary',
            'totalCompliance', 'compliantCount', 'nonCompliantCount', 'pendingCount', 'pendingApprovalCount',
            'pendingApprovals', 'responsibleUnits', 'dbResponsibleUnits', 'colleges', 'units',
            'recentlyCompletedRecommendations', 'programComplianceSummary', 'contactsMap', 'dbAccreditingBodies'
        ));
    }

    public function show($id)
    {
        $user       = auth()->user();
        $compliance = ComplianceRecord::with(['program', 'assignments.program', 'assignments.responsibleUnit'])->findOrFail($id);

        if (!$this->userCanAccessRecord($compliance, $user)) {
            abort(403, 'You do not have access to this compliance record.');
        }

        return redirect()->route('compliance.index')->with('highlight_record', $id);
    }

    public function store(Request $request)
    {
        if ($request->filled('category') && !$request->filled('categories')) {
            $request->merge(['categories' => [$request->input('category')]]);
        }
        if (!$request->filled('categories')) {
            $request->merge(['categories' => ['General']]);
        }

        $validated = $request->validate($this->service->validationRules(false));

        [$validated, $programIds, $unitIds, $isAllUnits, $recommendations]
            = $this->service->processPayload($validated, $request->input('responsible_unit_ids', []));

        $isAdmin = auth()->user()->usertype === 'QA Admin';

        if (!$isAdmin) {
            $validated['approval_state']        = 'Pending Approval';
            $validated['pending_status']        = 'Accomplished';
            $validated['pending_document_link'] = $validated['document_link'] ?? null;
            $validated['status']                = 'Pending Approval';
            $validated['document_link']         = null;
        } else {
            $validated['approval_state'] = $validated['status'] === 'Pending Approval' ? 'Pending Approval' : 'None';
        }

        $created = $this->service->createSeparateRecords(
            $validated,
            $programIds,
            $unitIds,
            $isAllUnits,
            $recommendations
        );

        $count = count($created);
        if (!$isAdmin) {
            $message = $count > 1
                ? "{$count} compliance recommendations logged and submitted to QA Admin for approval."
                : 'Compliance recommendation logged and submitted to QA Admin for approval.';
        } else {
            $message = $count > 1
                ? "{$count} compliance recommendations logged separately."
                : 'Compliance recommendation logged successfully.';
        }

        return redirect()->route('compliance.index')->with('success', $message);
    }

    public function update(Request $request, $id)
    {
        if (auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action.');
        }

        $compliance = ComplianceRecord::findOrFail($id);

        if ($request->filled('category') && !$request->filled('categories')) {
            $request->merge(['categories' => [$request->input('category')]]);
        }
        if (!$request->filled('categories')) {
            $request->merge(['categories' => ['General']]);
        }

        $validated = $request->validate($this->service->validationRules(true));

        [$validated, $programIds, $unitIds, $isAllUnits]
            = $this->service->processPayload($validated, $request->input('responsible_unit_ids', []));

        $validated['approval_state']   = $validated['status'] === 'Pending Approval' ? 'Pending Approval' : 'None';
        $validated['rejection_reason'] = null;

        if (empty($validated['contact_person'])) {
            $assignedUser = $this->service->resolveContactUser($validated);
            if ($assignedUser) {
                $emailDomain = config('institution.email_domain', 'hau.edu.ph');
                $validated['contact_person'] = $assignedUser->name;
                $validated['contact_email']  = $assignedUser->email ?? ($assignedUser->username . '@' . $emailDomain);
            }
        }

        $compliance->update($validated);

        $this->service->syncAssignments($compliance, $programIds, $unitIds, $isAllUnits, $validated, false);

        // Auto-log or resolve risk based on updated compliance status
        RiskAutoLogService::syncFromCompliance($compliance->fresh());

        return redirect()->route('compliance.index')->with('success', 'Compliance recommendation updated successfully.');
    }

    public function submitUpdate(Request $request, $id)
    {
        $compliance = ComplianceRecord::findOrFail($id);

        if ($request->filled('responsible_unit_id')) {
            $ru = ResponsibleUnit::find($request->responsible_unit_id);
            if ($ru) $request->merge(['responsible_unit' => $ru->name]);
        }

        $validated = $request->validate([
            'assignment_id'         => 'nullable|exists:compliance_assignments,id',
            'pending_document_link' => 'required|url',
            'action_plan'           => 'required|string',
            'responsible_unit'      => 'nullable|string|max:255',
            'responsible_unit_id'   => 'nullable|exists:responsible_units,responsible_unit_id',
            'contact_person'        => 'nullable|string|max:255',
            'contact_email'         => 'nullable|email|max:255',
        ]);

        $assignment = null;
        if (!empty($validated['assignment_id'])) {
            $assignment = ComplianceAssignment::where('compliance_record_id', $compliance->compliance_record_id)
                ->find($validated['assignment_id']);
        }

        if (!$assignment) {
            $user          = auth()->user();
            $userUnitId    = $user->responsible_unit_id ?? $user->unit_id;
            $userCollegeId = $user->college_id;

            $assignment = $compliance->assignments()
                ->where(function ($q) use ($userUnitId, $userCollegeId) {
                    if ($userUnitId)    $q->orWhere('responsible_unit_id', $userUnitId);
                    if ($userCollegeId) $q->orWhereHas('program', fn ($pq) => $pq->where('college_id', $userCollegeId));
                })->first() ?? $compliance->assignments()->first();
        }

        if ($assignment) {
            if (!$assignment->canUserSubmit(auth()->user())) {
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized: School departments may only submit evidence for their own department, school, or programs, and offices may only submit for their assigned units.',
                    ], 403);
                }
                return redirect()->back()->with('error', 'Unauthorized: School departments may only submit evidence for their own department, school, or programs.');
            }

            $assignment->update([
                'status'                => 'Pending Approval',
                'pending_document_link' => $validated['pending_document_link'],
                'action_plan'           => $validated['action_plan'],
                'approval_state'        => 'Pending Approval',
                'rejection_reason'      => null,
            ]);
        }

        $compliancePayload = [
            'status'              => 'Pending Approval',
            'pending_status'      => 'Accomplished',
            'action_plan'         => $validated['action_plan'],
            'responsible_unit'    => $validated['responsible_unit'] ?? $compliance->responsible_unit,
            'responsible_unit_id' => $validated['responsible_unit_id'] ?? $compliance->responsible_unit_id,
            'contact_person'      => $validated['contact_person'] ?? $compliance->contact_person,
            'contact_email'       => $validated['contact_email'] ?? $compliance->contact_email,
            'approval_state'      => 'Pending Approval',
            'rejection_reason'    => null,
        ];

        if ($compliance->assignments()->count() === 0) {
            $compliancePayload['pending_document_link'] = $validated['pending_document_link'];
        }

        $compliance->update($compliancePayload);

        $recSummary = Str::limit((string) ($compliance->recommendation ?: 'Compliance #' . $compliance->compliance_record_id), 80);

        // Dispatch in-app notification to QA Admins
        $adminUsers = User::where('usertype', 'QA Admin')->get();
        foreach ($adminUsers as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type'    => 'action_plan_submitted',
                'message' => "Unit submitted action plan & evidence link for \"{$recSummary}\".",
                'link'    => route('compliance.index'),
                'is_read' => false,
            ]);
        }

        // Dispatch email notification to QA Admins
        $recipients    = User::getQaAdminRecipients();
        $submitterName = auth()->user()?->name ?? 'Department/Unit User';
        $unitName      = $compliance->responsible_unit ?? ($compliance->program->program_name ?? 'Responsible Unit');

        foreach ($recipients as $recipient) {
            try {
                Mail::to($recipient->email)->send(new QaAdminAlertMail(
                    subjectTitle: "[QA Portal] Action Plan Submitted: {$recSummary}",
                    badge: 'Pending Review',
                    headline: 'Action Plan & Evidence Link Submitted',
                    messageBody: "A unit has submitted an action plan and evidence documentation for recommendation \"{$recSummary}\". This submission is now awaiting QA Admin review and approval.",
                    details: [
                        'Recommendation' => $compliance->recommendation ?? $recSummary,
                        'Unit / Program' => $unitName,
                        'Submitted By'   => $submitterName . (auth()->user()?->email ? ' (' . auth()->user()->email . ')' : ''),
                        'Action Plan'    => $validated['action_plan'],
                        'Evidence Link'  => $validated['pending_document_link'] ?? 'N/A',
                    ],
                    actionUrl: route('compliance.index'),
                    actionText: 'Review in Compliance Tracker',
                    badgeType: 'warning'
                ));
            } catch (\Throwable $e) {
                Log::error("Failed to send action plan submission email to QA Admin ({$recipient->email}): " . $e->getMessage());
            }
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'        => true,
                'message'        => 'Action plan & evidence link submitted. Awaiting QA Admin review.',
                'assignment'     => $assignment,
                'overall_status' => $compliance->fresh()->status,
                'approval_state' => $compliance->fresh()->approval_state,
            ]);
        }

        return redirect()->route('compliance.index')->with('success', 'Action plan & evidence link submitted. Awaiting QA Admin review.');
    }

    public function approve(Request $request, $id)
    {
        if (auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action.');
        }

        $compliance   = ComplianceRecord::findOrFail($id);
        $assignmentId = $request->input('assignment_id');

        if ($assignmentId) {
            $assignment = ComplianceAssignment::where('compliance_record_id', $compliance->compliance_record_id)->find($assignmentId);
            if ($assignment && $assignment->approval_state === 'Pending Approval') {
                $assignment->update([
                    'status'                => 'Accomplished',
                    'document_link'         => $assignment->pending_document_link ?? $assignment->document_link,
                    'pending_document_link' => null,
                    'approval_state'        => 'None',
                    'rejection_reason'      => null,
                ]);
            }
        } else {
            foreach ($compliance->assignments()->where('approval_state', 'Pending Approval')->get() as $assignment) {
                $assignment->update([
                    'status'                => 'Accomplished',
                    'document_link'         => $assignment->pending_document_link ?? $assignment->document_link,
                    'pending_document_link' => null,
                    'approval_state'        => 'None',
                    'rejection_reason'      => null,
                ]);
            }
        }

        $remainingPending = $compliance->assignments()->where('approval_state', 'Pending Approval')->count();
        $hasOpenItems     = $compliance->assignments()->where('status', '!=', 'Accomplished')->exists();

        $compliancePayload = [
            'status'                => $remainingPending > 0 ? 'Pending Approval' : ($hasOpenItems ? 'Resolution and Tracking' : 'Accomplished'),
            'pending_status'        => null,
            'pending_document_link' => null,
            'approval_state'        => $remainingPending > 0 ? 'Pending Approval' : 'None',
            'rejection_reason'      => null,
        ];

        if ($compliance->assignments()->count() === 0 && $compliance->pending_document_link) {
            $compliancePayload['document_link'] = $compliance->pending_document_link;
        }

        $compliance->update($compliancePayload);
        RiskAutoLogService::syncFromCompliance($compliance->fresh());

        $recSummary = Str::limit((string) ($compliance->recommendation ?: 'Compliance #' . $compliance->compliance_record_id), 80);
        $this->notifyContactUser($compliance, 'approved',
            "Your compliance submission for \"{$recSummary}\" has been approved by QA Admin."
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'        => true,
                'message'        => 'Compliance update approved.',
                'overall_status' => $compliance->fresh()->status,
                'approval_state' => $compliance->fresh()->approval_state,
            ]);
        }

        return redirect()->back()->with('success', 'Compliance update approved.');
    }

    public function reject(Request $request, $id)
    {
        if (auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action.');
        }

        $compliance = ComplianceRecord::findOrFail($id);
        $validated  = $request->validate([
            'rejection_reason' => 'required|string|max:255',
            'assignment_id'    => 'nullable|exists:compliance_assignments,id',
        ]);

        $assignmentId = $validated['assignment_id'] ?? null;

        if ($assignmentId) {
            $assignment = ComplianceAssignment::where('compliance_record_id', $compliance->compliance_record_id)->find($assignmentId);
            if ($assignment) {
                $assignment->update([
                    'status'           => 'Resolution and Tracking',
                    'approval_state'   => 'Rejected',
                    'rejection_reason' => $validated['rejection_reason'],
                ]);
            }
        } else {
            foreach ($compliance->assignments()->where('approval_state', 'Pending Approval')->get() as $assignment) {
                $assignment->update([
                    'status'           => 'Resolution and Tracking',
                    'approval_state'   => 'Rejected',
                    'rejection_reason' => $validated['rejection_reason'],
                ]);
            }
        }

        $remainingPending = $compliance->assignments()->where('approval_state', 'Pending Approval')->count();
        $compliance->update([
            'status'           => $remainingPending > 0 ? 'Pending Approval' : 'Resolution and Tracking',
            'approval_state'   => $remainingPending > 0 ? 'Pending Approval' : 'Rejected',
            'rejection_reason' => $validated['rejection_reason'],
        ]);

        RiskAutoLogService::syncFromCompliance($compliance->fresh());

        $recSummary = Str::limit((string) ($compliance->recommendation ?: 'Compliance #' . $compliance->compliance_record_id), 80);
        $this->notifyContactUser($compliance, 'rejected',
            "Your compliance submission for \"{$recSummary}\" was rejected. Reason: {$validated['rejection_reason']}"
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success'          => true,
                'message'          => 'Compliance update rejected. Unit will be prompted to revise.',
                'rejection_reason' => $validated['rejection_reason'],
                'overall_status'   => $compliance->fresh()->status,
                'approval_state'   => $compliance->fresh()->approval_state,
            ]);
        }

        return redirect()->back()->with('success', 'Compliance update rejected. Unit will be prompted to revise.');
    }

    public function destroy($id)
    {
        if (auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action.');
        }

        $compliance = ComplianceRecord::findOrFail($id);
        $compliance->delete();

        return redirect()->route('compliance.index')->with('success', 'Compliance recommendation deleted successfully.');
    }

    public function bulkDestroy(Request $request)
    {
        if (auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'ids'   => 'required|array',
            'ids.*' => 'exists:compliance_records,compliance_record_id',
        ]);

        $count = ComplianceRecord::whereKey($validated['ids'])->delete();

        return redirect()->route('compliance.index')->with('success', "{$count} compliance recommendations deleted successfully.");
    }

    /**
     * Download a clean CSV template for bulk importing recommendations.
     */
    private function applyHeaderRowStyle(Worksheet $sheet, string $range): void
    {
        $sheet->getRowDimension(1)->setRowHeight(32);
        $sheet->getStyle($range)->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size'  => 11,
                'name'  => 'Calibri',
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '5C0000'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders' => [
                'bottom' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color'       => ['rgb' => 'D4AF37'],
                ],
            ],
        ]);
    }

    private function applyDataRowBaseStyle(Worksheet $sheet, int $rowNum, string $lastCol): void
    {
        $bgHex = ($rowNum % 2 === 0) ? 'F8FAFC' : 'FFFFFF';
        $sheet->getStyle("A{$rowNum}:{$lastCol}{$rowNum}")->applyFromArray([
            'font' => [
                'size' => 10.5,
                'name' => 'Calibri',
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => $bgHex],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'E2E8F0'],
                ],
            ],
        ]);
    }

    private function applyStatusPriorityStyle(
        Worksheet $sheet,
        string $statusCol,
        string $priorityCol,
        int $rowNum,
        string $statusVal,
        string $priorityVal
    ): void {
        if ($statusVal === 'Accomplished') {
            $sheet->getStyle("{$statusCol}{$rowNum}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D1E7DD']],
                'font' => ['bold' => true, 'color' => ['rgb' => '0F5132']],
            ]);
        } elseif ($statusVal === 'Not Accomplished') {
            $sheet->getStyle("{$statusCol}{$rowNum}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8D7DA']],
                'font' => ['bold' => true, 'color' => ['rgb' => '842029']],
            ]);
        } elseif ($statusVal !== '') {
            $sheet->getStyle("{$statusCol}{$rowNum}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF3CD']],
                'font' => ['bold' => true, 'color' => ['rgb' => '664D03']],
            ]);
        }

        if ($priorityVal === 'Critical') {
            $sheet->getStyle("{$priorityCol}{$rowNum}")->getFont()->setBold(true)->getColor()->setRGB('991B1B');
        } elseif ($priorityVal === 'High') {
            $sheet->getStyle("{$priorityCol}{$rowNum}")->getFont()->setBold(true)->getColor()->setRGB('C2410C');
        } elseif ($priorityVal === 'Medium') {
            $sheet->getStyle("{$priorityCol}{$rowNum}")->getFont()->getColor()->setRGB('1E40AF');
        }
    }

    private function parseImportFileRows(string $path, string $extension): array
    {
        if (in_array(strtolower($extension), ['xlsx', 'xls'], true)) {
            $spreadsheet = IOFactory::load($path);
            return $spreadsheet->getActiveSheet()->toArray(null, true, false, false);
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('Unable to read the uploaded file.');
        }

        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    private function parseSpreadsheetDate(mixed $rawValue): ?string
    {
        if ($rawValue === null || trim((string) $rawValue) === '') {
            return null;
        }

        if (is_numeric($rawValue)) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $rawValue))->format('Y-m-d');
        }

        return Carbon::parse(trim((string) $rawValue))->format('Y-m-d');
    }

    /**
     * Download a styled Excel (.xlsx) template for bulk importing recommendations.
     */
    public function downloadImportTemplate()
    {
        if (auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action.');
        }

        $headersList = [
            'Recommendation',
            'Status',
            'Priority',
            'Accrediting Body',
            'School / College',
            'Academic Program(s)',
            'Area / Criterion / Principle',
            'Category',
            'Unit or Department',
            'Contact Person',
            'Contact Email',
            'Due Date',
            'Visit Date',
            'Action Plan',
            'Document / Evidence Links',
        ];

        $sampleRows = [
            [
                'Conduct annual faculty research seminar and publish outputs in peer-reviewed journals.',
                'Resolution and Tracking',
                'High',
                'PAASCU',
                'School of Computing',
                'BSCS; BSIT',
                'Area 4: Teaching-Learning (Curricular Programs, Teaching-Learning Methods, Assessment)',
                'Accreditor Recommendation',
                'School of Computing',
                'Dr. Juan Dela Cruz',
                'jdelacruz@hau.edu.ph',
                date('Y-m-d', strtotime('+60 days')),
                date('Y-m-d', strtotime('-30 days')),
                'Schedule quarterly research colloquium for CS and IT faculty.',
                '',
            ],
            [
                'Update laboratory safety signage and emergency evacuation maps across all engineering labs.',
                'Resolution and Tracking',
                'Critical',
                'AUN-QA',
                'School of Engineering and Architecture',
                'BSCE',
                'Criterion 7.0: Facilities and Infrastructure',
                'Resurvey Feedback',
                'Campus Planning Office',
                '',
                '',
                date('Y-m-d', strtotime('+30 days')),
                '',
                '',
                '',
            ],
        ];

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Import Template');

        $columnWidths = [
            'A' => 48, // Recommendation
            'B' => 16, // Status
            'C' => 15, // Priority
            'D' => 18, // Accrediting Body
            'E' => 32, // School / College
            'F' => 32, // Academic Program(s)
            'G' => 34, // Area / Criterion / Principle
            'H' => 24, // Category
            'I' => 32, // Unit or Department
            'J' => 24, // Contact Person
            'K' => 28, // Contact Email
            'L' => 15, // Due Date
            'M' => 15, // Visit Date
            'N' => 40, // Action Plan
            'O' => 38, // Document / Evidence Links
        ];

        foreach ($columnWidths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $sheet->fromArray($headersList, null, 'A1');
        $this->applyHeaderRowStyle($sheet, 'A1:O1');

        $totalTemplateRows = 20;
        for ($currentRow = 2; $currentRow <= $totalTemplateRows; $currentRow++) {
            $sampleIdx = $currentRow - 2;
            $row       = $sampleRows[$sampleIdx] ?? array_fill(0, count($headersList), '');

            if (isset($sampleRows[$sampleIdx])) {
                $sheet->fromArray($row, null, "A{$currentRow}");
                $sheet->getRowDimension($currentRow)->setRowHeight(-1);
            } else {
                $sheet->getRowDimension($currentRow)->setRowHeight(22);
            }

            $this->applyDataRowBaseStyle($sheet, $currentRow, 'O');

            $sheet->getStyle("B{$currentRow}:D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("L{$currentRow}:M{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            $sheet->getStyle("E{$currentRow}:K{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            $sheet->getStyle("N{$currentRow}:O{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);

            if (isset($sampleRows[$sampleIdx])) {
                $this->applyStatusPriorityStyle($sheet, 'B', 'C', $currentRow, $row[1], $row[2]);
            }
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:O' . (count($sampleRows) + 1));

        $filename = 'recommendations_import_template.xlsx';
        $headers  = [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Bulk import recommendations / compliance items from an Excel (.xlsx/.xls) or CSV file.
     */
    public function importCsv(Request $request)
    {
        if (auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt,xlsx,xls|max:5120',
        ]);

        $uploadedFile = $request->file('csv_file');
        $path         = $uploadedFile->getRealPath();
        $extension    = strtolower($uploadedFile->getClientOriginalExtension() ?: ($uploadedFile->guessExtension() ?? 'csv'));

        try {
            $rawRows = $this->parseImportFileRows($path, $extension);
        } catch (\Throwable) {
            return redirect()->route('compliance.index')->with('error', 'Unable to read the uploaded Excel/CSV file.');
        }

        if (empty($rawRows)) {
            return redirect()->route('compliance.index')->with('error', 'The uploaded file is empty.');
        }

        $headerRow = array_shift($rawRows);
        if (empty($headerRow)) {
            return redirect()->route('compliance.index')->with('error', 'The uploaded file is empty.');
        }

        // Strip UTF-8 BOM from first header cell if present
        $headerRow[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headerRow[0]);

        $aliasMap = [
            'recommendation'             => 'recommendation',
            'recommendations'            => 'recommendation',
            'recommendation_statement'   => 'recommendation',
            'recommendation_text'        => 'recommendation',
            'accrediting_body'           => 'accrediting_body',
            'body'                       => 'accrediting_body',
            'accreditor'                 => 'accrediting_body',
            'accrediting_agency'         => 'accrediting_body',
            'school'                     => 'school',
            'schools'                    => 'school',
            'school_college'             => 'school',
            'college'                    => 'school',
            'program'                    => 'programs',
            'programs'                   => 'programs',
            'program_code'               => 'programs',
            'program_codes'              => 'programs',
            'academic_program'           => 'programs',
            'academic_programs'          => 'programs',
            'academic_program_s'         => 'programs',
            'area'                       => 'area',
            'areas'                      => 'area',
            'area_standard'              => 'area',
            'area_criterion_principle'   => 'area',
            'criterion'                  => 'area',
            'criteria'                   => 'area',
            'standard_area'              => 'area',
            'principle'                  => 'area',
            'accreditation_principle'    => 'area',
            'general_area'               => 'general_area',
            'general_instrument'         => 'general_area',
            'umbrella_area'              => 'general_area',
            'category'                   => 'category',
            'categories'                 => 'category',
            'responsible_unit'           => 'responsible_unit',
            'responsible_units'          => 'responsible_unit',
            'unit'                       => 'responsible_unit',
            'units'                      => 'responsible_unit',
            'unit_or_department'         => 'responsible_unit',
            'department'                 => 'responsible_unit',
            'priority'                   => 'priority',
            'status'                     => 'status',
            'due_date'                   => 'due_date',
            'deadline'                   => 'due_date',
            'visit_date'                 => 'visit_date',
            'action_plan'                => 'action_plan',
            'document_link'              => 'document_link',
            'evidence_link'              => 'document_link',
            'document_evidence_links'    => 'document_link',
            'evidence_links'             => 'document_link',
            'link'                       => 'document_link',
            'contact_person'             => 'contact_person',
            'contact_email'              => 'contact_email',
        ];

        $columnIndexes = [];
        foreach ($headerRow as $idx => $rawHeader) {
            $normalized = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', (string) $rawHeader), '_'));
            if (isset($aliasMap[$normalized])) {
                $canonical = $aliasMap[$normalized];
                if (!isset($columnIndexes[$canonical])) {
                    $columnIndexes[$canonical] = $idx;
                }
            }
        }

        if (!isset($columnIndexes['recommendation'])) {
            return redirect()->route('compliance.index')
                ->with('error', 'The uploaded file must include a "Recommendation" column.');
        }

        // Preload reference tables for fast case-insensitive lookup
        $bodiesByCode = [];
        $bodiesByName = [];
        foreach (AccreditingBody::all() as $ab) {
            $bodiesByCode[strtolower(trim($ab->code))] = $ab->code;
            $bodiesByName[strtolower(trim($ab->name))] = $ab->code;
        }

        $collegesByCode = [];
        $collegesByName = [];
        foreach (College::all() as $col) {
            if ($col->code) $collegesByCode[strtolower(trim($col->code))] = $col->name;
            $collegesByName[strtolower(trim($col->name))] = $col->name;
        }

        $programsByCode = [];
        $programsByName = [];
        foreach (Program::all() as $prog) {
            $programsByCode[strtolower(trim($prog->program_code))] = (int) $prog->program_id;
            $programsByName[strtolower(trim($prog->program_name))] = (int) $prog->program_id;
        }

        $unitsByCode = [];
        $unitsByName = [];
        foreach (ResponsibleUnit::all() as $ru) {
            if ($ru->code) $unitsByCode[strtolower(trim($ru->code))] = (int) $ru->responsible_unit_id;
            $unitsByName[strtolower(trim($ru->name))] = (int) $ru->responsible_unit_id;
        }

        $validPriorities = ['critical' => 'Critical', 'high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];
        $validStatuses   = [
            'resolution and tracking' => 'Resolution and Tracking',
            'resolution & tracking'   => 'Resolution and Tracking',
            'pending approval'        => 'Pending Approval',
            'accomplished'            => 'Accomplished',
            'not accomplished'        => 'Not Accomplished',
        ];

        $parsedRows = [];
        $rowErrors  = [];
        $lineNum    = 1;

        foreach ($rawRows as $row) {
            $lineNum++;

            if (!is_array($row)) {
                continue;
            }

            // Skip completely empty rows
            $nonEmpty = array_filter($row, fn ($v) => trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $getRawCell = function (string $key) use ($columnIndexes, $row): mixed {
                if (!isset($columnIndexes[$key])) return null;
                return $row[$columnIndexes[$key]] ?? null;
            };

            $getCell = fn (string $key): string => trim((string) ($getRawCell($key) ?? ''));

            $recText = $getCell('recommendation');
            if ($recText === '') {
                $rowErrors[] = "Row {$lineNum}: Recommendation cannot be empty.";
                continue;
            }
            if (mb_strlen($recText) > 2000) {
                $rowErrors[] = "Row {$lineNum}: Recommendation exceeds 2000 characters.";
                continue;
            }

            $rawBody = $getCell('accrediting_body');
            if ($rawBody === '' || strcasecmp($rawBody, 'N/A') === 0) {
                $rowErrors[] = "Row {$lineNum}: Accrediting Body is required.";
                continue;
            }
            $bodyKey         = strtolower($rawBody);
            $accreditingBody = $bodiesByCode[$bodyKey] ?? $bodiesByName[$bodyKey] ?? $rawBody;

            // Status
            $rawStatus = $getCell('status');
            $status    = 'Resolution and Tracking';
            if ($rawStatus !== '') {
                $sKey = strtolower($rawStatus);
                if (!isset($validStatuses[$sKey])) {
                    $rowErrors[] = "Row {$lineNum}: Invalid status \"{$rawStatus}\" (expected Resolution and Tracking, Pending Approval, Accomplished, or Not Accomplished).";
                    continue;
                }
                $status = $validStatuses[$sKey];
            }

            // Priority
            $rawPriority = $getCell('priority');
            $priority    = 'Medium';
            if ($rawPriority !== '') {
                $pKey = strtolower($rawPriority);
                if (!isset($validPriorities[$pKey])) {
                    $rowErrors[] = "Row {$lineNum}: Invalid priority \"{$rawPriority}\" (expected Critical, High, Medium, or Low).";
                    continue;
                }
                $priority = $validPriorities[$pKey];
            }

            // Dates
            $rawDue  = $getRawCell('due_date');
            $dueDate = null;
            if ($rawDue !== null && trim((string) $rawDue) !== '') {
                try {
                    $dueDate = $this->parseSpreadsheetDate($rawDue);
                } catch (\Throwable) {
                    $rowErrors[] = "Row {$lineNum}: Invalid due date \"{$rawDue}\".";
                    continue;
                }
            }

            $rawVisit  = $getRawCell('visit_date');
            $visitDate = null;
            if ($rawVisit !== null && trim((string) $rawVisit) !== '') {
                try {
                    $visitDate = $this->parseSpreadsheetDate($rawVisit);
                } catch (\Throwable) {
                    $rowErrors[] = "Row {$lineNum}: Invalid visit date \"{$rawVisit}\".";
                    continue;
                }
            }

            // Document link
            $docLink = null;
            $rawLink = $getCell('document_link');
            if ($rawLink !== '' && strcasecmp($rawLink, 'None') !== 0) {
                $firstLink = trim(preg_split('/[\r\n]+/', $rawLink)[0] ?? '');
                $firstLink = preg_replace('/^Pending:\s*/i', '', $firstLink);
                if ($firstLink !== '') {
                    if (!filter_var($firstLink, FILTER_VALIDATE_URL)) {
                        $rowErrors[] = "Row {$lineNum}: Invalid URL in Document Link \"{$firstLink}\".";
                        continue;
                    }
                    $docLink = $firstLink;
                }
            }

            // Contact email
            $contactEmail = $getCell('contact_email') ?: null;
            if ($contactEmail !== null && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
                $rowErrors[] = "Row {$lineNum}: Invalid contact email \"{$contactEmail}\".";
                continue;
            }

            // Schools
            $rawSchool = $getCell('school');
            $schools   = [];
            if ($rawSchool !== '' && strcasecmp($rawSchool, 'General') !== 0) {
                foreach (preg_split('/[;]+/', $rawSchool) as $sPart) {
                    $sPart = trim($sPart);
                    if ($sPart === '') continue;
                    $sKey      = strtolower($sPart);
                    $schools[] = $collegesByName[$sKey] ?? $collegesByCode[$sKey] ?? $sPart;
                }
            }

            // Programs
            $rawPrograms = $getCell('programs');
            $programIds  = [];
            if ($rawPrograms !== '' && !str_contains(strtolower($rawPrograms), 'general / institutional')) {
                foreach (preg_split('/[,;]+/', $rawPrograms) as $pPart) {
                    $pPart = trim($pPart);
                    if ($pPart === '') continue;
                    $codeCandidate = trim(explode(' - ', $pPart)[0]);
                    $pKey          = strtolower($codeCandidate);
                    $fullKey       = strtolower($pPart);
                    $foundId       = $programsByCode[$pKey] ?? $programsByCode[$fullKey] ?? $programsByName[$fullKey] ?? null;
                    if ($foundId) {
                        $programIds[] = $foundId;
                    }
                }
                $programIds = array_values(array_unique($programIds));
            }

            // Responsible units
            $rawUnits     = $getCell('responsible_unit');
            $unitIds      = [];
            $isAllUnits   = false;
            $rawUnitNames = [];
            if ($rawUnits !== '' && strcasecmp($rawUnits, 'Unassigned') !== 0) {
                $lowerUnits = strtolower($rawUnits);
                if (str_contains($lowerUnits, 'all departments') || str_contains($lowerUnits, 'all units') || $lowerUnits === 'all') {
                    $isAllUnits = true;
                } else {
                    foreach (preg_split('/[;]+/', $rawUnits) as $uPart) {
                        $uPart = trim($uPart);
                        if ($uPart === '') continue;
                        $uKey    = strtolower($uPart);
                        $foundId = $unitsByName[$uKey] ?? $unitsByCode[$uKey] ?? null;
                        if ($foundId) {
                            $unitIds[] = $foundId;
                        } else {
                            $rawUnitNames[] = $uPart;
                        }
                    }
                    $unitIds = array_values(array_unique($unitIds));
                }
            }

            // Areas / Criteria / Principles (split by semicolon only so commas inside principle/area names remain intact)
            $rawArea = $getCell('area');
            $areas   = $rawArea !== '' && strcasecmp($rawArea, 'N/A') !== 0
                ? array_values(array_filter(array_map('trim', preg_split('/[;]+/', $rawArea))))
                : ['General'];
            if (empty($areas)) $areas = ['General'];

            $rawCat     = $getCell('category');
            $categories = $rawCat !== '' && strcasecmp($rawCat, 'N/A') !== 0
                ? array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $rawCat))))
                : ['General Compliance'];
            if (empty($categories)) $categories = ['General Compliance'];

            $parsedRows[] = [
                'recommendation'   => $recText,
                'accrediting_body' => $accreditingBody,
                'schools'          => $schools,
                'program_ids'      => $programIds,
                'raw_unit_ids'     => $isAllUnits ? ['all'] : $unitIds,
                'responsible_unit' => !empty($rawUnitNames) ? implode('; ', $rawUnitNames) : null,
                'areas'            => $areas,
                'general_area'     => $getCell('general_area') ?: null,
                'categories'       => $categories,
                'priority'         => $priority,
                'status'           => $status,
                'due_date'         => $dueDate,
                'visit_date'       => $visitDate,
                'action_plan'      => $getCell('action_plan') ?: null,
                'document_link'    => $docLink,
                'contact_person'   => $getCell('contact_person') ?: null,
                'contact_email'    => $contactEmail,
            ];
        }

        if (!empty($rowErrors)) {
            return redirect()->route('compliance.index')
                ->with('error', 'Import aborted due to validation errors. Please fix the highlighted rows and try again.')
                ->with('import_errors', $rowErrors);
        }

        if (empty($parsedRows)) {
            return redirect()->route('compliance.index')
                ->with('error', 'No valid recommendation rows were found in the uploaded file.');
        }

        $importedCount = 0;

        DB::transaction(function () use ($parsedRows, &$importedCount) {
            foreach ($parsedRows as $rowData) {
                $rawUnitIds = $rowData['raw_unit_ids'];
                $payload    = [
                    'recommendation'       => $rowData['recommendation'],
                    'accrediting_body'     => $rowData['accrediting_body'],
                    'schools'              => $rowData['schools'],
                    'program_ids'          => $rowData['program_ids'],
                    'responsible_unit_ids' => $rawUnitIds,
                    'responsible_unit'     => $rowData['responsible_unit'],
                    'areas'                => $rowData['areas'],
                    'general_area'         => $rowData['general_area'],
                    'categories'           => $rowData['categories'],
                    'priority'             => $rowData['priority'],
                    'status'               => $rowData['status'],
                    'due_date'             => $rowData['due_date'],
                    'visit_date'           => $rowData['visit_date'],
                    'action_plan'          => $rowData['action_plan'],
                    'document_link'        => $rowData['document_link'],
                    'contact_person'       => $rowData['contact_person'],
                    'contact_email'        => $rowData['contact_email'],
                    'approval_state'       => $rowData['status'] === 'Pending Approval' ? 'Pending Approval' : 'None',
                ];

                [$normalized, $programIds, $unitIds, $isAllUnits, $recommendations]
                    = $this->service->processPayload($payload, $rawUnitIds);

                // Preserve fallback raw unit name if no matching ResponsibleUnit record was found in DB
                if (empty($normalized['responsible_unit']) && !empty($rowData['responsible_unit'])) {
                    $normalized['responsible_unit'] = $rowData['responsible_unit'];
                }

                $created = $this->service->createSeparateRecords(
                    $normalized,
                    $programIds,
                    $unitIds,
                    $isAllUnits,
                    $recommendations
                );
                $importedCount += count($created);
            }
        });

        return redirect()->route('compliance.index')
            ->with('success', "{$importedCount} compliance recommendation(s) imported successfully.");
    }

    public function exportCsv(Request $request)
    {
        $user      = auth()->user();
        $collegeId = $user->college_id;

        $college     = $user->college;
        $collegeName = $college->name ?? '';
        $collegeCode = $college->code ?? '';

        $deanScope = function ($q) use ($collegeId, $collegeName, $collegeCode) {
            $q->whereHas('program', fn ($pq) => $pq->where('college_id', $collegeId))
              ->orWhereHas('assignments.program', fn ($pq) => $pq->where('college_id', $collegeId));

            if ($collegeName) {
                $q->orWhere('school', 'like', "%{$collegeName}%")
                  ->orWhereHas('assignments', fn ($aq) => $aq->where('school_name', 'like', "%{$collegeName}%"));
            }
            if ($collegeCode) {
                $q->orWhere('school', 'like', "%{$collegeCode}%")
                  ->orWhereHas('assignments', fn ($aq) => $aq->where('school_name', 'like', "%{$collegeCode}%"));
            }
            $q->orWhere('school', 'like', '%All Schools%')
              ->orWhere('school', 'like', '%All Colleges%');
        };

        $unitFilter = $this->userScopeFilter($user);

        $query = ComplianceRecord::with([
            'program.college',
            'assignments.program.college',
            'assignments.responsibleUnit',
            'responsibleUnitRelation',
        ]);

        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $query->where($deanScope);
        } elseif ($user->usertype === 'Head of Unit') {
            $query->where($unitFilter);
        }

        if ($request->filled('ids')) {
            $ids = is_array($request->input('ids')) ? $request->input('ids') : explode(',', $request->input('ids'));
            $query->whereIn('compliance_record_id', array_filter($ids));
        }

        if ($request->filled('search')) {
            $s = $request->input('search');
            $query->where(function ($q) use ($s) {
                $q->where('recommendation', 'like', "%{$s}%")
                  ->orWhere('responsible_unit', 'like', "%{$s}%")
                  ->orWhere('category', 'like', "%{$s}%")
                  ->orWhere('area', 'like', "%{$s}%")
                  ->orWhere('general_area', 'like', "%{$s}%")
                  ->orWhere('school', 'like', "%{$s}%")
                  ->orWhereHas('program', fn ($pq) => $pq->where('program_code', 'like', "%{$s}%")->orWhere('program_name', 'like', "%{$s}%"))
                  ->orWhereHas('assignments.program', fn ($pq) => $pq->where('program_code', 'like', "%{$s}%")->orWhere('program_name', 'like', "%{$s}%"))
                  ->orWhereHas('assignments.responsibleUnit', fn ($ruq) => $ruq->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('body') || $request->filled('accrediting_body')) {
            $bodyVal = $request->input('body') ?: $request->input('accrediting_body');
            $query->where('accrediting_body', 'like', '%' . $bodyVal . '%');
        }
        if ($request->filled('category')) {
            $query->where('category', 'like', '%' . $request->input('category') . '%');
        }
        if ($request->filled('area')) {
            $query->where('area', 'like', '%' . $request->input('area') . '%');
        }
        if ($request->filled('general_area')) {
            $query->where('general_area', 'like', '%' . $request->input('general_area') . '%');
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->input('priority'));
        }
        if ($request->filled('responsible_unit') || $request->filled('unit')) {
            $unit = $request->input('responsible_unit') ?: $request->input('unit');
            $query->where(function ($q) use ($unit) {
                $q->where('responsible_unit', 'like', "%{$unit}%")
                  ->orWhereHas('assignments.responsibleUnit', fn ($ruq) => $ruq->where('name', 'like', "%{$unit}%")->orWhere('code', 'like', "%{$unit}%"));
            });
        }
        if ($request->filled('school')) {
            $sch = $request->input('school');
            $query->where(function ($q) use ($sch) {
                $q->where('school', 'like', "%{$sch}%")
                  ->orWhereHas('assignments', fn ($aq) => $aq->where('school_name', 'like', "%{$sch}%"))
                  ->orWhereHas('assignments.program.college', fn ($cq) => $cq->where('name', 'like', "%{$sch}%")->orWhere('code', 'like', "%{$sch}%"))
                  ->orWhereHas('program.college', fn ($cq) => $cq->where('name', 'like', "%{$sch}%")->orWhere('code', 'like', "%{$sch}%"));
            });
        }

        $records = $query->orderBy('compliance_record_id', 'asc')->get();

        $format = strtolower($request->input('format', 'xlsx'));

        $cleanText = function (?string $text): string {
            if ($text === null) return '';
            $t = strip_tags($text);
            $t = str_replace(["\r\n", "\r"], "\n", $t);
            return trim($t);
        };

        // Prepare data rows (no title, no description, no checklist)
        $dataRows = [];
        foreach ($records as $r) {
            // 1. Programs list
            $programs = [];
            if ($r->program) {
                $progCode = $r->program->program_code ? $r->program->program_code : '';
                $progName = $r->program->program_name ? $r->program->program_name : '';
                $progStr  = trim($progCode . ($progCode && $progName ? ' - ' : '') . $progName);
                if ($progStr) $programs[] = $progStr;
            }
            foreach ($r->assignments as $a) {
                if ($a->program) {
                    $pCode = $a->program->program_code ?: '';
                    $pName = $a->program->program_name ?: '';
                    $pStr  = trim($pCode . ($pCode && $pName ? ' - ' : '') . $pName);
                    if ($pStr && !in_array($pStr, $programs)) {
                        $programs[] = $pStr;
                    }
                }
            }
            $programDisplay = !empty($programs) ? implode('; ', $programs) : 'General / Institutional';

            // 2. Schools list
            $schools = [];
            if ($r->school && $r->school !== 'General') {
                foreach (preg_split('/[,;]+/', $r->school) as $s) {
                    $s = trim($s);
                    if ($s && !in_array($s, $schools)) $schools[] = $s;
                }
            }
            foreach ($r->assignments as $a) {
                if (!empty($a->school_name) && !in_array(trim($a->school_name), $schools)) {
                    $schools[] = trim($a->school_name);
                } elseif ($a->program && $a->program->college && !in_array(trim($a->program->college->name), $schools)) {
                    $schools[] = trim($a->program->college->name);
                }
            }
            $schoolDisplay = !empty($schools) ? implode('; ', $schools) : ($r->school ?: 'General');

            // 3. Units list
            $units = [];
            if ($r->responsible_unit && $r->responsible_unit !== 'Unassigned') {
                foreach (preg_split('/[,;]+/', $r->responsible_unit) as $u) {
                    $u = trim($u);
                    if ($u && !in_array($u, $units)) $units[] = $u;
                }
            }
            if ($r->responsibleUnitRelation && !in_array($r->responsibleUnitRelation->name, $units)) {
                $units[] = $r->responsibleUnitRelation->name;
            }
            foreach ($r->assignments as $a) {
                if ($a->responsibleUnit && !in_array($a->responsibleUnit->name, $units)) {
                    $units[] = $a->responsibleUnit->name;
                }
            }
            $unitDisplay = !empty($units) ? implode('; ', $units) : ($r->responsible_unit ?: 'Unassigned');

            // 4. Evidence Links
            $links = [];
            if ($r->document_link) $links[] = $r->document_link;
            if ($r->pending_document_link && $r->pending_document_link !== $r->document_link) {
                $links[] = 'Pending: ' . $r->pending_document_link;
            }
            foreach ($r->assignments as $a) {
                if ($a->document_link && !in_array($a->document_link, $links)) {
                    $links[] = $a->document_link;
                }
                if ($a->pending_document_link && !in_array('Pending: ' . $a->pending_document_link, $links)) {
                    $links[] = 'Pending: ' . $a->pending_document_link;
                }
            }
            $evidenceDisplay = !empty($links) ? implode("\n", $links) : 'None';

            $dataRows[] = [
                'id'             => $r->compliance_record_id,
                'recommendation' => $cleanText($r->recommendation),
                'status'         => $r->status ?: 'Resolution and Tracking',
                'approval_state' => $r->approval_state ?: 'None',
                'priority'       => $r->priority ?: 'Medium',
                'body'           => $r->accrediting_body ?: 'N/A',
                'school'         => $schoolDisplay,
                'programs'       => $programDisplay,
                'general_area'   => $r->general_area ?: (GeneralInstrumentService::resolveForAreas($r->accrediting_body, $r->area) ?? 'N/A'),
                'area'           => $r->area ?: 'N/A',
                'category'       => $r->category ?: 'N/A',
                'unit'           => $unitDisplay,
                'contact_person' => $r->contact_person ?: '',
                'contact_email'  => $r->contact_email ?: '',
                'due_date'       => $r->due_date ? $r->due_date->format('Y-m-d') : '',
                'visit_date'     => $r->visit_date ? $r->visit_date->format('Y-m-d') : '',
                'action_plan'    => $cleanText($r->action_plan),
                'evidence'       => $evidenceDisplay,
                'rejection'      => $cleanText($r->rejection_reason),
                'created_at'     => $r->created_at ? $r->created_at->format('Y-m-d') : '',
                'updated_at'     => $r->updated_at ? $r->updated_at->format('Y-m-d') : '',
            ];
        }

        $headersList = [
            'Compliance ID',
            'Recommendation',
            'Status',
            'Approval State',
            'Priority',
            'Accrediting Body',
            'School / College',
            'Academic Program(s)',
            'General Instrument',
            'Area / Criterion / Principle',
            'Category',
            'Unit or Department',
            'Contact Person',
            'Contact Email',
            'Due Date',
            'Visit Date',
            'Action Plan',
            'Document / Evidence Links',
            'Rejection / Revision Reason',
            'Created Date',
            'Last Updated',
        ];

        // If explicitly requested as CSV
        if ($format === 'csv') {
            $filename = 'compliance_report_' . date('Y-m-d_His') . '.csv';
            $headers  = [
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
                'Expires'             => '0',
            ];

            $callback = function () use ($headersList, $dataRows) {
                $file = fopen('php://output', 'w');
                fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
                fputcsv($file, $headersList);
                foreach ($dataRows as $row) {
                    fputcsv($file, array_values($row));
                }
                fclose($file);
            };

            return response()->stream($callback, 200, $headers);
        }

        // Default: Generate Excel XLSX Spreadsheet
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Compliance Tracker');

        $columnWidths = [
            'A' => 16, // Compliance ID
            'B' => 48, // Recommendation
            'C' => 22, // Status
            'D' => 18, // Approval State
            'E' => 15, // Priority
            'F' => 18, // Accrediting Body
            'G' => 32, // School / College
            'H' => 32, // Academic Program(s)
            'I' => 34, // General Instrument
            'J' => 34, // Area / Criterion / Principle
            'K' => 22, // Category
            'L' => 32, // Unit or Department
            'M' => 24, // Contact Person
            'N' => 28, // Contact Email
            'O' => 15, // Due Date
            'P' => 15, // Visit Date
            'Q' => 40, // Action Plan
            'R' => 38, // Document / Evidence Links
            'S' => 32, // Rejection / Revision Reason
            'T' => 15, // Created Date
            'U' => 15, // Last Updated
        ];

        foreach ($columnWidths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }

        $sheet->fromArray($headersList, null, 'A1');
        $this->applyHeaderRowStyle($sheet, 'A1:U1');

        $currentRow = 2;
        foreach ($dataRows as $row) {
            $sheet->fromArray(array_values($row), null, "A{$currentRow}");
            $sheet->getRowDimension($currentRow)->setRowHeight(-1);

            $this->applyDataRowBaseStyle($sheet, $currentRow, 'U');

            $sheet->getStyle("A{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("C{$currentRow}:F{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("O{$currentRow}:P{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("T{$currentRow}:U{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->getStyle("B{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            $sheet->getStyle("G{$currentRow}:N{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            $sheet->getStyle("Q{$currentRow}:S{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);

            $sheet->getStyle("A{$currentRow}")->getFont()->setBold(true)->getColor()->setRGB('1E293B');

            $this->applyStatusPriorityStyle($sheet, 'C', 'E', $currentRow, $row['status'], $row['priority']);

            $currentRow++;
        }

        $lastRow = max(2, $currentRow - 1);

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:U{$lastRow}");

        $filename = 'compliance_report_' . date('Y-m-d_His') . '.xlsx';






        $headers = [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        };

        return response()->stream($callback, 200, $headers);
    }

    private function notifyContactUser(ComplianceRecord $compliance, string $outcome, string $message): void
    {
        $contactEmail = $compliance->contact_email;
        $targetUser   = $contactEmail ? User::where('email', $contactEmail)->first() : null;

        if (!$targetUser && $compliance->responsible_unit_id) {
            $ru         = ResponsibleUnit::with('users')->find($compliance->responsible_unit_id);
            $targetUser = $ru?->users->first();
        }

        if ($targetUser) {
            Notification::create([
                'user_id' => $targetUser->id,
                'type'    => "compliance_{$outcome}",
                'message' => $message,
                'link'    => route('compliance.index'),
                'is_read' => false,
            ]);
        }
    }
}
