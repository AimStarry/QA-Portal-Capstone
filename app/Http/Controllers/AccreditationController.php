<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Models\Accreditation;
use App\Models\ComplianceRecord;
use App\Services\RiskAutoLogService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\StoreAccreditationRequest;
use App\Http\Requests\UpdateAccreditationRequest;

class AccreditationController extends Controller
{
    /**
     * Enforce QA Admin role.
     */
    private function enforceAdmin()
    {
        if (!auth()->check() || auth()->user()->usertype !== 'QA Admin') {
            abort(403, 'Unauthorized action. Only QA Admins can access accreditations.');
        }
    }

    /**
     * Display a listing of the resource (Dashboard + list).
     */
    public function index(Request $request)
    {
        $this->enforceAdmin();
        $programs = Program::orderBy('program_code')->get();

        // Calculate dashboard stats
        $totalPrograms = Program::count();
        $activeAccreditations = Accreditation::where('status', 'Active')->count();
        
        // PAASCU Accredited Programs: unique programs with a PAASCU accreditation
        $paascuProgramsCount = Program::whereHas('accreditations', function ($query) {
            $query->where('accrediting_body', 'PAASCU');
        })->count();

        $expiringOrExpired = Accreditation::whereIn('status', ['Expiring Soon', 'Expired'])->count();

        // Calculate dynamic recommendation accomplishment rates by type (Local, International, Regulatory)
        $localBodies = Accreditation::where('type', 'Local')->distinct()->pluck('accrediting_body')->toArray();
        $localTotalItems = ComplianceRecord::whereIn('accrediting_body', $localBodies)->count();
        $localCompleted = ComplianceRecord::whereIn('accrediting_body', $localBodies)->where('status', 'Compliant')->count();
        $localPercentage = $localTotalItems > 0 ? round(($localCompleted / $localTotalItems) * 100) : 0;

        $intlBodies = Accreditation::where('type', 'International')->distinct()->pluck('accrediting_body')->toArray();
        $intlTotalItems = ComplianceRecord::whereIn('accrediting_body', $intlBodies)->count();
        $intlCompleted = ComplianceRecord::whereIn('accrediting_body', $intlBodies)->where('status', 'Compliant')->count();
        $intlPercentage = $intlTotalItems > 0 ? round(($intlCompleted / $intlTotalItems) * 100) : 0;

        $regBodies = Accreditation::where('type', 'Regulatory')->distinct()->pluck('accrediting_body')->toArray();
        $regTotalItems = ComplianceRecord::whereIn('accrediting_body', $regBodies)->count();
        $regCompleted = ComplianceRecord::whereIn('accrediting_body', $regBodies)->where('status', 'Compliant')->count();
        $regulatoryPercentage = $regTotalItems > 0 ? round(($regCompleted / $regTotalItems) * 100) : 0;

        // Start querying accreditations with program and college relations
        $query = Accreditation::with('program.college');

        // Apply server-side filters if query params are present
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('accrediting_body', 'like', "%{$search}%")
                  ->orWhere('type', 'like', "%{$search}%")
                  ->orWhere('level_or_tier', 'like', "%{$search}%")
                  ->orWhereHas('program', function ($pq) use ($search) {
                      $pq->where('program_code', 'like', "%{$search}%")
                        ->orWhere('program_name', 'like', "%{$search}%")
                        ->orWhereHas('college', function ($cq) use ($search) {
                            $cq->where('name', 'like', "%{$search}%")
                               ->orWhere('code', 'like', "%{$search}%");
                        });
                  });
            });
        }

        if ($request->filled('college')) {
            $collegeId = $request->input('college');
            $query->whereHas('program', function ($pq) use ($collegeId) {
                $pq->where('college_id', $collegeId);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        $accreditations = $query->orderBy('expiry_date', 'asc')->get();
        $accreditingBodies = \App\Models\AccreditingBody::orderBy('code')->get();
        $colleges = \App\Models\College::orderBy('name')->get();

        return view('accreditations.index', compact(
            'accreditations',
            'programs',
            'colleges',
            'totalPrograms',
            'activeAccreditations',
            'paascuProgramsCount',
            'expiringOrExpired',
            'localPercentage',
            'intlPercentage',
            'regulatoryPercentage',
            'accreditingBodies'
        ));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAccreditationRequest $request)
    {
        $validated = $request->validated();

        if ($request->hasFile('certificate_file')) {
            $path = $request->file('certificate_file')->store('certificates', 'public');
            $validated['certificate_file'] = $path;
        }

        $accreditation = Accreditation::create($validated);

        // Auto-log or resolve risk based on the accreditation status
        RiskAutoLogService::syncFromAccreditation($accreditation);

        return redirect()->route('accreditations.index')->with('success', 'Accreditation added successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAccreditationRequest $request, Accreditation $accreditation)
    {
        $validated = $request->validated();

        if ($request->boolean('remove_certificate_file') && $accreditation->certificate_file) {
            Storage::disk('public')->delete($accreditation->certificate_file);
            $validated['certificate_file'] = null;
        }

        if ($request->hasFile('certificate_file')) {
            if ($accreditation->certificate_file) {
                Storage::disk('public')->delete($accreditation->certificate_file);
            }
            $path = $request->file('certificate_file')->store('certificates', 'public');
            $validated['certificate_file'] = $path;
        }

        $accreditation->update($validated);

        // Auto-log or resolve risk based on the updated accreditation status
        RiskAutoLogService::syncFromAccreditation($accreditation->fresh());

        return redirect()->route('accreditations.index')->with('success', 'Accreditation updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Accreditation $accreditation)
    {
        $this->enforceAdmin();
        if ($accreditation->certificate_file) {
            Storage::disk('public')->delete($accreditation->certificate_file);
        }
        $accreditation->delete();

        return redirect()->route('accreditations.index')->with('success', 'Accreditation deleted successfully.');
    }

    public function bulkDestroy(\Illuminate\Http\Request $request)
    {
        $this->enforceAdmin();

        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:accreditations,accreditation_id',
        ]);

        $count = Accreditation::whereKey($validated['ids'])->delete();

        return redirect()->route('accreditations.index')->with('success', "{$count} accreditations deleted successfully.");
    }
}
