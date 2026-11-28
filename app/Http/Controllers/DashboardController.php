<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Models\Accreditation;
use App\Models\ComplianceRecord;
use App\Models\RiskItem;
use App\Services\GeneralInstrumentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /**
     * Display the portal dashboard based on user role.
     */
    public function index()
    {
        // Get active role from session, default to QA Admin
        $role = session('active_role', 'QA Admin');
        $user = auth()->user();

        if ($user->usertype !== 'QA Admin') {
            $role = 'Unit or Department';
            session(['active_role' => 'Unit or Department']);
        }

        // Cache key scoped per user + role so different users get their own cache.
        // TTL = 2 minutes. Heavy aggregate stats (20+ queries) are cached;
        // live action items (pending approvals, overdue, recent) are always fresh.
        $statsCacheKey = 'dashboard_stats_' . $user->id . '_' . $role;

        $stats = Cache::remember($statsCacheKey, now()->addMinutes(2), function () use ($user, $role) {

        $collegeId = $user->college_id;
        $unitName = $user->unit->name ?? '';
        $unitCode = $user->unit->code ?? '';

        $unitFilter = function($q) use ($unitName, $unitCode) {
            $q->where(function($sq) use ($unitName, $unitCode) {
                $sq->orWhere('responsible_unit', 'like', '%All Units%')
                  ->orWhere('responsible_unit', 'like', '%All Departments%');
                if ($unitName) $sq->orWhere('responsible_unit', 'like', "%{$unitName}%");
                if ($unitCode) $sq->orWhere('responsible_unit', 'like', "%{$unitCode}%");
            });
        };

        // Initialize variables with university-wide counts as fallback
        $totalPrograms = Program::count();
        $totalAccreditations = Accreditation::count();
        $totalRisks = RiskItem::count();
        $totalAccreditingBodies = Accreditation::distinct()->pluck('accrediting_body')->filter()->count();
        $activeAccreditations = Accreditation::where('status', 'Active')->count();

        $liveOfferingsCount = Program::count();
        $liveAccreditableCount = Program::where('is_accreditable', true)->count();
        $liveLocallyAccreditedCount = Program::whereHas('accreditations', fn($q) => $q->where('type', 'Local')->where('status', 'Active'))->count();
        $liveInternationallyAccreditedCount = Program::whereHas('accreditations', fn($q) => $q->where('type', 'International')->where('status', 'Active'))->count();
        $liveAccreditedCount = Program::whereHas('accreditations', fn($q) => $q->where('status', 'Active')
                ->whereNotIn('level_or_tier', ['Candidate', 'Associate']))
            ->count();

        // 1. Core Counts Scoping
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $totalPrograms = Program::where('college_id', $collegeId)->count();
            $totalAccreditations = Accreditation::whereHas('program', fn($q) => $q->where('college_id', $collegeId))->count();
            $totalRisks = RiskItem::whereHas('program', fn($q) => $q->where('college_id', $collegeId))->count();
            $totalAccreditingBodies = Accreditation::whereHas('program', fn($q) => $q->where('college_id', $collegeId))->distinct()->pluck('accrediting_body')->filter()->count();
            $activeAccreditations = Accreditation::where('status', 'Active')->whereHas('program', fn($q) => $q->where('college_id', $collegeId))->count();

            $liveOfferingsCount = Program::where('college_id', $collegeId)->count();
            $liveAccreditableCount = Program::where('college_id', $collegeId)->where('is_accreditable', true)->count();
            $liveLocallyAccreditedCount = Program::where('college_id', $collegeId)->whereHas('accreditations', fn($q) => $q->where('type', 'Local')->where('status', 'Active'))->count();
            $liveInternationallyAccreditedCount = Program::where('college_id', $collegeId)->whereHas('accreditations', fn($q) => $q->where('type', 'International')->where('status', 'Active'))->count();
            $liveAccreditedCount = Program::where('college_id', $collegeId)
                ->whereHas('accreditations', fn($q) => $q->where('status', 'Active')
                    ->whereNotIn('level_or_tier', ['Candidate', 'Associate']))
                ->count();
        }

        // 2. Percentage accomplishment by type
        if ($user->usertype === 'QA Admin') {
            $baseRecordsQuery = ComplianceRecord::query();
        } elseif ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $baseRecordsQuery = ComplianceRecord::whereHas('program', fn($q) => $q->where('college_id', $collegeId));
        } else {
            $baseRecordsQuery = ComplianceRecord::where($unitFilter);
        }

        $localBodies = Accreditation::where('type', 'Local')->distinct()->pluck('accrediting_body')->toArray();
        $localTotalItems = (clone $baseRecordsQuery)->whereIn('accrediting_body', $localBodies)->count();
        $localCompleted = (clone $baseRecordsQuery)->whereIn('accrediting_body', $localBodies)->where('status', 'Accomplished')->count();
        $localPercentage = $localTotalItems > 0 ? round(($localCompleted / $localTotalItems) * 100) : 0;

        $intlBodies = Accreditation::where('type', 'International')->distinct()->pluck('accrediting_body')->toArray();
        $intlTotalItems = (clone $baseRecordsQuery)->whereIn('accrediting_body', $intlBodies)->count();
        $intlCompleted = (clone $baseRecordsQuery)->whereIn('accrediting_body', $intlBodies)->where('status', 'Accomplished')->count();
        $intlPercentage = $intlTotalItems > 0 ? round(($intlCompleted / $intlTotalItems) * 100) : 0;

        $regBodies = Accreditation::where('type', 'Regulatory')->distinct()->pluck('accrediting_body')->toArray();
        $regTotalItems = (clone $baseRecordsQuery)->whereIn('accrediting_body', $regBodies)->count();
        $regCompleted = (clone $baseRecordsQuery)->whereIn('accrediting_body', $regBodies)->where('status', 'Accomplished')->count();
        $regulatoryPercentage = $regTotalItems > 0 ? round(($regCompleted / $regTotalItems) * 100) : 0;

        // 3. Compliance rates per body
        $bodies = (clone $baseRecordsQuery)->distinct()->pluck('accrediting_body')->filter()->values();
        $scopeKey = 'body_rates_' . $user->usertype . '_' . ($user->college_id ?? 0) . '_' . ($user->unit_id ?? 0);
        $bodyComplianceRates = Cache::remember($scopeKey, now()->addMinutes(5), function () use ($bodies, $baseRecordsQuery) {
            $rates = [];
            foreach ($bodies as $body) {
                $totalItems     = (clone $baseRecordsQuery)->where('accrediting_body', $body)->count();
                $completedItems = (clone $baseRecordsQuery)->where('accrediting_body', $body)->where('status', 'Accomplished')->count();
                $rates[$body] = $totalItems > 0 ? round(($completedItems / $totalItems) * 100) : 0;
            }
            return $rates;
        });

        $allAccreditingBodies = Accreditation::where('status', 'Active')->distinct()->pluck('accrediting_body')->filter()->values()->toArray();

        $programsCountsQuery = Program::whereHas('accreditations', function($q) {
                $q->where('status', 'Active')->whereNotIn('level_or_tier', ['Candidate', 'Associate']);
            });
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $programsCountsQuery->where('college_id', $collegeId);
        }
        $totalAccreditedProgramsCount = (clone $programsCountsQuery)->count();
        $accreditationCounts = [
            '' => $totalAccreditedProgramsCount,
        ];
        foreach ($allAccreditingBodies as $body) {
            $accreditationCounts[$body] = (clone $programsCountsQuery)
                ->whereHas('accreditations', function($q) use ($body) {
                    $q->where('status', 'Active')
                      ->where('accrediting_body', $body)
                      ->whereNotIn('level_or_tier', ['Candidate', 'Associate']);
                })->count();
        }

        // 5. Levels summary
        $levelsQuery = Accreditation::selectRaw('level_or_tier, count(*) as count');
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $levelsQuery->whereHas('program', fn($q) => $q->where('college_id', $collegeId));
        }
        $levelsSummary = $levelsQuery->groupBy('level_or_tier')->orderBy('count', 'desc')->get()
            ->map(fn($item) => [
                'level_or_tier' => $item->level_or_tier ?: 'No Level Set',
                'count' => (int) $item->count,
            ])->all();

        return compact(
            'totalPrograms', 'totalAccreditations', 'totalAccreditingBodies', 'totalRisks',
            'activeAccreditations', 'bodyComplianceRates',
            'allAccreditingBodies', 'totalAccreditedProgramsCount', 'localPercentage',
            'intlPercentage', 'regulatoryPercentage', 'levelsSummary', 'liveOfferingsCount',
            'liveAccreditableCount', 'liveAccreditedCount', 'liveLocallyAccreditedCount',
            'liveInternationallyAccreditedCount', 'accreditationCounts'
        );
        }); // end Cache::remember

        // Extract cached stats into local variables
        extract($stats);

        // Define user scope variables
        $collegeId = $user->college_id;
        $unitName = $user->unit->name ?? '';
        $unitCode = $user->unit->code ?? '';

        $unitFilter = function($q) use ($unitName, $unitCode) {
            $q->where(function($sq) use ($unitName, $unitCode) {
                $sq->orWhere('responsible_unit', 'like', '%All Units%')
                  ->orWhere('responsible_unit', 'like', '%All Departments%');
                if ($unitName) $sq->orWhere('responsible_unit', 'like', "%{$unitName}%");
                if ($unitCode) $sq->orWhere('responsible_unit', 'like', "%{$unitCode}%");
            });
        };

        // Fetch live accredited programs list
        if ($user->usertype === 'QA Admin') {
            $accreditedPrograms = Program::whereHas('accreditations', function($q) {
                    $q->where('status', 'Active')->whereNotIn('level_or_tier', ['Candidate', 'Associate']);
                })->with(['college', 'accreditations' => function($q) {
                    $q->where('status', 'Active')->whereNotIn('level_or_tier', ['Candidate', 'Associate']);
                }])->get();
        } elseif ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $accreditedPrograms = Program::where('college_id', $collegeId)
                ->whereHas('accreditations', function($q) {
                    $q->where('status', 'Active')->whereNotIn('level_or_tier', ['Candidate', 'Associate']);
                })->with(['college', 'accreditations' => function($q) {
                    $q->where('status', 'Active')->whereNotIn('level_or_tier', ['Candidate', 'Associate']);
                }])->get();
        } else {
            $accreditedPrograms = collect();
        }

        // Define query scopes / filters (needed for live queries below)
        $collegeId = $user->college_id;
        $unitName = $user->unit->name ?? '';
        $unitCode = $user->unit->code ?? '';

        $unitFilter = function($q) use ($unitName, $unitCode) {
            $q->where(function($sq) use ($unitName, $unitCode) {
                $sq->orWhere('responsible_unit', 'like', '%All Units%')
                  ->orWhere('responsible_unit', 'like', '%All Departments%');
                if ($unitName) $sq->orWhere('responsible_unit', 'like', "%{$unitName}%");
                if ($unitCode) $sq->orWhere('responsible_unit', 'like', "%{$unitCode}%");
            });
        };

        // --- Live (uncached) queries below: always fresh ---

        // Overdue compliance
        $overdueQuery = ComplianceRecord::with('program')
            ->whereIn('status', ['Not Accomplished', 'Resolution and Tracking'])
            ->where('approval_state', '!=', 'Pending Approval')
            ->where('due_date', '<', now()->toDateString());
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $overdueQuery->whereHas('program', fn($q) => $q->where('college_id', $collegeId));
        } elseif ($user->usertype === 'Head of Unit') {
            $overdueQuery->where($unitFilter);
        }
        $overdueCompliance = $overdueQuery->orderBy('due_date', 'asc')->get();

        // 6. Recently completed recommendations
        $recentRecsQuery = ComplianceRecord::with(['program'])->where('status', 'Accomplished');
        if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
            $recentRecsQuery->whereHas('program', fn($q) => $q->where('college_id', $collegeId));
        } elseif ($user->usertype === 'Head of Unit') {
            $recentRecsQuery->where($unitFilter);
        }
        $recentlyCompletedRecommendations = $recentRecsQuery->orderBy('updated_at', 'desc')->take(10)->get();

        // 8. Viewport Specific Queries
        if ($role === 'QA Admin') {
            $pendingApprovals = ComplianceRecord::with(['program'])
                ->where('approval_state', 'Pending Approval')
                ->orderBy('updated_at', 'desc')
                ->get();

            $warningAccreditations = Accreditation::with('program')
                ->whereIn('status', ['Expired', 'Expiring Soon'])
                ->orderBy('expiry_date', 'asc')
                ->take(5)
                ->get();

            $urgentCompliance = ComplianceRecord::with('program')
                ->whereIn('status', ['Not Accomplished', 'Resolution and Tracking'])
                ->where('approval_state', '!=', 'Pending Approval')
                ->orderBy('due_date', 'asc')
                ->take(5)
                ->get();

            $criticalRisks = RiskItem::with('program')
                ->where(function($q) {
                    $q->where('likelihood', 'High')->orWhere('impact', 'High');
                })
                ->where('status', '!=', 'Mitigated')
                ->take(5)
                ->get();

            $generalInstrumentStats = GeneralInstrumentService::buildSummary(ComplianceRecord::all());

            return view('dashboard', compact(
                'role',
                'totalPrograms',
                'totalAccreditations',
                'totalAccreditingBodies',
                'totalRisks',
                'activeAccreditations',
                'bodyComplianceRates',
                'accreditedPrograms',
                'allAccreditingBodies',
                'totalAccreditedProgramsCount',
                'pendingApprovals',
                'warningAccreditations',
                'urgentCompliance',
                'overdueCompliance',
                'criticalRisks',
                'localPercentage',
                'intlPercentage',
                'regulatoryPercentage',
                'recentlyCompletedRecommendations',
                'levelsSummary',
                'liveOfferingsCount',
                'liveAccreditableCount',
                'liveAccreditedCount',
                'liveLocallyAccreditedCount',
                'liveInternationallyAccreditedCount',
                'accreditationCounts',
                'generalInstrumentStats'
            ));
        } else {
            // Unit or Department Viewport (For Deans or Heads of Units or QA Admin in viewport mode)
            $unitTotalQuery = ComplianceRecord::query();
            if ($user->usertype === 'Dean' || $user->usertype === 'Principal') {
                $unitTotalQuery->whereHas('program', fn($q) => $q->where('college_id', $collegeId));
            } elseif ($user->usertype === 'Head of Unit') {
                $unitTotalQuery->where($unitFilter);
            }

            $unitTotalTasks = (clone $unitTotalQuery)->count();
            $unitPendingApprovalsCount = (clone $unitTotalQuery)->where('approval_state', 'Pending Approval')->count();
            $unitRejectedCount = (clone $unitTotalQuery)->where('approval_state', 'Rejected')->count();
            $unitCompliantCount = (clone $unitTotalQuery)->where('status', 'Accomplished')->count();

            $rejectedTasks = (clone $unitTotalQuery)->with('program')
                ->where('approval_state', 'Rejected')
                ->orderBy('updated_at', 'desc')
                ->get();

            $awaitingTasks = (clone $unitTotalQuery)->with('program')
                ->where('approval_state', 'Pending Approval')
                ->orderBy('updated_at', 'desc')
                ->get();

            // Active tasks = items in Resolution and Tracking or Not Accomplished (action required)
            $pendingTasks = (clone $unitTotalQuery)->with('program')
                ->whereIn('status', ['Resolution and Tracking', 'Not Accomplished'])
                ->where('approval_state', '!=', 'Pending Approval')
                ->orderBy('due_date', 'asc')
                ->get();

            $unitPendingCount = $pendingTasks->count();

            return view('dashboard', compact(
                'role',
                'unitTotalTasks',
                'unitPendingApprovalsCount',
                'unitRejectedCount',
                'unitCompliantCount',
                'bodyComplianceRates',
                'accreditedPrograms',
                'allAccreditingBodies',
                'totalAccreditedProgramsCount',
                'rejectedTasks',
                'awaitingTasks',
                'pendingTasks',
                'unitPendingCount',
                'overdueCompliance',
                'localPercentage',
                'intlPercentage',
                'regulatoryPercentage',
                'recentlyCompletedRecommendations',
                'levelsSummary',
                'liveOfferingsCount',
                'liveAccreditableCount',
                'liveAccreditedCount',
                'liveLocallyAccreditedCount',
                'liveInternationallyAccreditedCount',
                'totalPrograms',
                'totalAccreditations',
                'totalRisks',
                'totalAccreditingBodies',
                'activeAccreditations',
                'accreditationCounts'
            ));
        }
    }
}
