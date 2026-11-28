<?php

namespace App\Services;

use App\Models\ComplianceRecord;
use App\Models\ResponsibleUnit;
use App\Models\College;
use App\Models\Program;
use App\Models\User;
use Illuminate\Validation\Rule;

class ComplianceService
{
    /**
     * Returns the shared validation rules used in both store() and update().
     */
    public function validationRules(bool $isUpdate = false): array
    {
        $rules = [
            'program_id'             => 'nullable|exists:programs,program_id',
            'program_ids'            => 'nullable|array',
            'program_ids.*'          => 'nullable',
            'responsible_unit_id'    => 'nullable|exists:responsible_units,responsible_unit_id',
            'responsible_unit_ids'   => 'nullable|array',
            'responsible_unit_ids.*' => 'nullable',
            'status'                 => ['required', Rule::in(['Resolution and Tracking', 'Pending Approval', 'Accomplished', 'Not Accomplished'])],
            'priority'               => ['nullable', Rule::in(['Critical', 'High', 'Medium', 'Low'])],
            'due_date'               => 'nullable|date',
            'responsible_unit'       => 'nullable|string|max:255',
            'contact_person'         => 'nullable|string|max:255',
            'contact_email'          => 'nullable|email|max:255',
            'document_link'          => 'nullable|url',
            'accrediting_body'       => 'required|string|max:255',
            'school'                 => 'nullable|string|max:255',
            'schools'                => 'nullable|array',
            'schools.*'              => 'nullable|string|max:255',
            'categories'             => 'required|array|min:1',
            'categories.*'           => 'required|string|max:255',
            'areas'                  => 'required|array|min:1',
            'areas.*'                => 'required|string|max:255',
            'general_area'           => 'nullable|string|max:255',
            'action_plan'            => 'nullable|string',
            'visit_date'             => 'nullable|date',
        ];

        if ($isUpdate) {
            $rules['recommendation'] = 'required|string|max:2000';
        } else {
            $rules['recommendation']    = 'required_without:recommendations|nullable|string|max:2000';
            $rules['recommendations']   = 'required_without:recommendation|nullable|array|min:1';
            $rules['recommendations.*'] = 'required|string|max:2000';
        }

        return $rules;
    }

    /**
     * Normalise the validated payload.
     *
     * @return array{0: array, 1: int[], 2: int[], 3: bool, 4: string[]}
     */
    public function processPayload(array $validated, array $rawUnitIds): array
    {
        if (isset($validated['schools']) && is_array($validated['schools'])) {
            $schools = array_values(array_filter(array_map('trim', $validated['schools'])));
            $validated['school'] = !empty($schools) ? implode('; ', $schools) : 'General';
        }
        if (empty($validated['school'])) {
            $validated['school'] = 'General';
        }
        unset($validated['schools']);

        $programIds = [];
        if (!empty($validated['program_ids'])) {
            $programIds = array_values(array_unique(array_filter(array_map('intval', $validated['program_ids']))));
        } elseif (!empty($validated['program_id'])) {
            $programIds = [(int) $validated['program_id']];
        }

        $isAllUnits = is_array($rawUnitIds) && (in_array('all', $rawUnitIds) || in_array('ALL_UNITS', $rawUnitIds));
        $unitIds    = [];
        if ($isAllUnits) {
            $unitIds = ResponsibleUnit::pluck('responsible_unit_id')->toArray();
        } elseif (!empty($validated['responsible_unit_ids'])) {
            $unitIds = array_values(array_unique(array_filter(array_map('intval', $validated['responsible_unit_ids']))));
        } elseif (!empty($validated['responsible_unit_id'])) {
            $unitIds = [(int) $validated['responsible_unit_id']];
        }

        unset($validated['program_ids'], $validated['responsible_unit_ids']);

        $validated['program_id']          = $programIds[0] ?? null;
        $validated['responsible_unit_id'] = $unitIds[0] ?? null;

        if ($isAllUnits) {
            $validated['responsible_unit'] = 'All Departments & Units';
        } elseif (!empty($unitIds)) {
            $names = ResponsibleUnit::whereIn('responsible_unit_id', $unitIds)->pluck('name')->toArray();
            if (!empty($names)) {
                $validated['responsible_unit'] = implode('; ', $names);
            }
        } elseif (!empty($validated['responsible_unit_id'])) {
            $ru = ResponsibleUnit::find($validated['responsible_unit_id']);
            if ($ru) {
                $validated['responsible_unit'] = $ru->name;
            }
        }

        $validated['category'] = implode(', ', array_map('trim', $validated['categories']));
        $validated['area']     = implode('; ', array_map('trim', $validated['areas']));

        $manualGeneralArea = isset($validated['general_area']) ? trim((string) $validated['general_area']) : '';
        $validated['general_area'] = $manualGeneralArea !== ''
            ? $manualGeneralArea
            : GeneralInstrumentService::resolveForAreas($validated['accrediting_body'] ?? null, $validated['areas']);

        unset($validated['categories'], $validated['areas']);

        $recommendations = [];
        if (!empty($validated['recommendations']) && is_array($validated['recommendations'])) {
            $recommendations = array_values(array_filter(array_map('trim', $validated['recommendations'])));
        } elseif (!empty($validated['recommendation'])) {
            $recommendations = [trim((string) $validated['recommendation'])];
        }
        unset($validated['recommendations']);

        $validated['recommendation'] = $recommendations[0] ?? '';

        return [$validated, $programIds, $unitIds, $isAllUnits, $recommendations];
    }

    /**
     * Create one separate ComplianceRecord per recommendation string, syncing assignments and risks.
     *
     * @return ComplianceRecord[]
     */
    public function createSeparateRecords(
        array $basePayload,
        array $programIds,
        array $unitIds,
        bool $isAllUnits,
        array $recommendations
    ): array {
        if (empty($basePayload['contact_person'])) {
            $assignedUser = $this->resolveContactUser($basePayload);
            if ($assignedUser) {
                $emailDomain = config('institution.email_domain', 'hau.edu.ph');
                $basePayload['contact_person'] = $assignedUser->name;
                $basePayload['contact_email']  = $assignedUser->email ?? ($assignedUser->username . '@' . $emailDomain);
            }
        }

        $created = [];
        foreach ($recommendations as $recText) {
            $recText = trim((string) $recText);
            if ($recText === '') {
                continue;
            }

            $payload                   = $basePayload;
            $payload['recommendation'] = $recText;

            $compliance = ComplianceRecord::create($payload);
            $this->syncAssignments($compliance, $programIds, $unitIds, $isAllUnits, $payload, true);
            RiskAutoLogService::syncFromCompliance($compliance);

            $created[] = $compliance;
        }

        return $created;
    }

    /**
     * Sync school, program, and unit assignments for a compliance record using N x M combination matrix.
     */
    public function syncAssignments(
        ComplianceRecord $compliance,
        array $programIds,
        array $unitIds,
        bool $isAllUnits,
        array $validated,
        bool $isCreate = false
    ): void {
        $status        = $validated['status'];
        $approvalState = $validated['approval_state'] ?? 'None';
        $docLink       = ($approvalState !== 'Pending Approval') ? ($validated['document_link'] ?? null) : null;
        $pendingDoc    = ($approvalState === 'Pending Approval') ? ($validated['document_link'] ?? null) : null;

        $schoolsList = [];
        if (!empty($validated['school']) && $validated['school'] !== 'General') {
            $schoolsList = array_values(array_filter(array_map('trim', explode(';', $validated['school']))));
        }

        // Build desired target matrix pairs: [ ['school_name' => ..., 'responsible_unit_id' => ..., 'program_id' => ...] ]
        $targetPairs = [];

        if (!empty($schoolsList) && !empty($unitIds)) {
            $unitsData = ResponsibleUnit::with('college')->whereIn('responsible_unit_id', $unitIds)->get()->keyBy('responsible_unit_id');
            $officeUnits = [];
            $deptUnits   = [];

            foreach ($unitIds as $uId) {
                $ru = $unitsData[$uId] ?? null;
                if ($ru && $ru->college_id !== null && $ru->unit_id === null) {
                    $deptUnits[$uId] = $ru;
                } else {
                    $officeUnits[$uId] = $ru;
                }
            }

            // 1. Support Units / Offices: paired across ALL assigned schools
            foreach ($schoolsList as $sName) {
                foreach (array_keys($officeUnits) as $uId) {
                    $targetPairs[] = [
                        'school_name'         => $sName,
                        'responsible_unit_id' => $uId,
                        'program_id'          => null,
                    ];
                }
            }

            // 2. Academic Departments: ONLY paired with their OWN school
            foreach ($schoolsList as $sName) {
                $matchedDept = false;
                foreach ($deptUnits as $uId => $ru) {
                    $collegeName = $ru->college?->name;
                    $collegeCode = $ru->college?->code;
                    $unitName    = $ru->name;
                    $unitCode    = $ru->code;

                    if (strcasecmp(trim($sName), trim($unitName)) === 0 ||
                        ($unitCode && strcasecmp(trim($sName), trim($unitCode)) === 0) ||
                        ($collegeName && strcasecmp(trim($sName), trim($collegeName)) === 0) ||
                        ($collegeCode && strcasecmp(trim($sName), trim($collegeCode)) === 0)) {
                        $targetPairs[] = [
                            'school_name'         => $sName,
                            'responsible_unit_id' => $uId,
                            'program_id'          => null,
                        ];
                        $matchedDept = true;
                    }
                }

                // If no office was assigned and no dept specifically matched, self-assign school
                if (!$matchedDept && empty($officeUnits)) {
                    $targetPairs[] = [
                        'school_name'         => $sName,
                        'responsible_unit_id' => $validated['responsible_unit_id'] ?? null,
                        'program_id'          => null,
                    ];
                }
            }
        } elseif (!empty($schoolsList) && empty($unitIds)) {
            // Case 2: N Schools only (Unit self-reported by school)
            foreach ($schoolsList as $sName) {
                $targetPairs[] = [
                    'school_name'         => $sName,
                    'responsible_unit_id' => $validated['responsible_unit_id'] ?? null,
                    'program_id'          => null,
                ];
            }
        } elseif (empty($schoolsList) && !empty($unitIds)) {
            // Case 3: M Units only (Institutional / General school)
            $generalSchool = !empty($validated['school']) ? $validated['school'] : 'General';
            foreach ($unitIds as $uId) {
                $targetPairs[] = [
                    'school_name'         => $generalSchool,
                    'responsible_unit_id' => $uId,
                    'program_id'          => null,
                ];
            }
        }

        // Also incorporate specific program targets if provided
        if (!empty($programIds)) {
            if (!empty($unitIds)) {
                $unitsData = ResponsibleUnit::whereIn('responsible_unit_id', $unitIds)->get()->keyBy('responsible_unit_id');
                foreach ($programIds as $pId) {
                    $prog = Program::find($pId);
                    foreach ($unitIds as $uId) {
                        $ru = $unitsData[$uId] ?? null;
                        // If ru is an academic department, only pair if it belongs to this program's college
                        if ($ru && $ru->college_id !== null && $ru->unit_id === null) {
                            if ($prog && (int)$prog->college_id !== (int)$ru->college_id) {
                                continue;
                            }
                        }
                        $targetPairs[] = [
                            'school_name'         => null,
                            'responsible_unit_id' => $uId,
                            'program_id'          => $pId,
                        ];
                    }
                }
            } else {
                foreach ($programIds as $pId) {
                    $targetPairs[] = [
                        'school_name'         => null,
                        'responsible_unit_id' => $validated['responsible_unit_id'] ?? null,
                        'program_id'          => $pId,
                    ];
                }
            }
        }

        if ($isCreate) {
            foreach ($targetPairs as $pair) {
                $compliance->assignments()->create([
                    'school_name'           => $pair['school_name'],
                    'responsible_unit_id'   => $pair['responsible_unit_id'],
                    'program_id'            => $pair['program_id'],
                    'status'                => $status,
                    'approval_state'        => $approvalState,
                    'document_link'         => $docLink,
                    'pending_document_link' => $pendingDoc,
                ]);
            }
        } else {
            $existingAssignments = $compliance->assignments()->get();
            $keptAssignmentIds = [];

            foreach ($targetPairs as $pair) {
                // Find existing match
                $existing = $existingAssignments->first(function ($a) use ($pair) {
                    $schoolMatches = (string)$a->school_name === (string)$pair['school_name'];
                    $unitMatches   = (int)$a->responsible_unit_id === (int)$pair['responsible_unit_id'];
                    $progMatches   = (int)$a->program_id === (int)$pair['program_id'];
                    return $schoolMatches && $unitMatches && $progMatches;
                });

                if ($existing) {
                    $keptAssignmentIds[] = $existing->id;
                } else {
                    $newAss = $compliance->assignments()->create([
                        'school_name'           => $pair['school_name'],
                        'responsible_unit_id'   => $pair['responsible_unit_id'],
                        'program_id'            => $pair['program_id'],
                        'status'                => $status,
                        'approval_state'        => 'None',
                        'document_link'         => $validated['document_link'] ?? null,
                    ]);
                    $keptAssignmentIds[] = $newAss->id;
                }
            }

            // Remove assignments no longer present in target pairs
            $compliance->assignments()->whereNotIn('id', $keptAssignmentIds)->delete();
        }
    }

    /**
     * Resolve the most appropriate contact user for a given validated payload.
     */
    public function resolveContactUser(array $validated): ?User
    {
        $assignedUser = null;

        if (!empty($validated['responsible_unit_id'])) {
            $ru = ResponsibleUnit::with(['users', 'parent.users'])->find($validated['responsible_unit_id']);
            if ($ru) {
                $assignedUser = $ru->users->first()
                    ?? ($ru->unit_id ? User::where('unit_id', $ru->unit_id)->first() : null)
                    ?? ($ru->college_id ? User::where('college_id', $ru->college_id)->first() : null)
                    ?? User::where('responsible_unit_id', $ru->responsible_unit_id)->first()
                    ?? ($ru->parent ? $ru->parent->users->first() : null);
            }
        }

        if (!$assignedUser && !empty($validated['program_id'])) {
            $prog = Program::find($validated['program_id']);
            if ($prog && $prog->college_id) {
                $assignedUser = User::where('college_id', $prog->college_id)->first();
            }
        }

        if (!$assignedUser && !empty($validated['school']) && $validated['school'] !== 'General') {
            $schools = array_filter(array_map('trim', explode(';', $validated['school'])));
            foreach ($schools as $sName) {
                $col = College::where('name', $sName)->orWhere('code', $sName)->first();
                if ($col) {
                    $assignedUser = User::where('college_id', $col->college_id)->first();
                    if (!$assignedUser && $col->code === 'SED') {
                        $assignedUser = User::where('email', 'anatividad@hau.edu.ph')->first();
                    }
                    if ($assignedUser) break;
                }
            }
        }

        if (!$assignedUser && !empty($validated['responsible_unit'])) {
            $ruNames = array_filter(array_map('trim', explode(';', $validated['responsible_unit'])));
            foreach ($ruNames as $ruName) {
                $ru = ResponsibleUnit::where('name', $ruName)
                    ->orWhere('code', $ruName)
                    ->first();
                if ($ru) {
                    $assignedUser = $ru->users->first()
                        ?? ($ru->unit_id ? User::where('unit_id', $ru->unit_id)->first() : null)
                        ?? ($ru->college_id ? User::where('college_id', $ru->college_id)->first() : null)
                        ?? User::where('responsible_unit_id', $ru->responsible_unit_id)->first()
                        ?? ($ru->parent ? $ru->parent->users->first() : null);
                    if ($assignedUser) break;
                }
            }
        }

        return $assignedUser;
    }
}
