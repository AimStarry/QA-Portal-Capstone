<?php

use App\Services\GeneralInstrumentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('compliance_records') || !Schema::hasColumn('compliance_records', 'general_area')) {
            return;
        }

        $legacyMap = [
            'Governance, Leadership & Administration'     => 'Leadership, Governance, and Administration',
            'Quality Assurance & Continuous Improvement'  => 'Quality Assurance and Continuous Improvement',
            'Curriculum, Instruction & Assessment'        => 'Curriculum and Academic Program Management; Teaching, Learning, and Assessment',
            'Faculty & Academic Staff'                    => 'Academic Personnel and Faculty Development',
            'Student Services & Support'                  => 'Student Development and Support Services',
            'Research & Scholarly Activity'               => 'Research, Innovation, and Knowledge Development',
            'External Relations & Community Engagement'   => 'External Relations and Community Engagement',
            'Resources, Facilities & Learning Environment' => 'Learning Resources and Educational Facilities; Physical Infrastructure and Institutional Facilities; Financial Management and Institutional Sustainability',
            'Outcomes, Results & Employability'           => 'Institutional Performance and Outcomes',
        ];

        DB::table('compliance_records')
            ->select(['compliance_record_id', 'accrediting_body', 'area', 'general_area'])
            ->orderBy('compliance_record_id')
            ->chunk(200, function ($rows) use ($legacyMap) {
                foreach ($rows as $row) {
                    $resolved = GeneralInstrumentService::resolveForAreas(
                        $row->accrediting_body,
                        $row->area
                    );

                    if ($resolved !== null) {
                        DB::table('compliance_records')
                            ->where('compliance_record_id', $row->compliance_record_id)
                            ->update(['general_area' => $resolved]);
                        continue;
                    }

                    // Fallback mapping for manual overrides that used legacy domain names
                    if (!empty($row->general_area)) {
                        $parts = array_filter(array_map('trim', preg_split('/[;]+/', $row->general_area)));
                        $mapped = [];
                        foreach ($parts as $part) {
                            $target = $legacyMap[$part] ?? $part;
                            foreach (array_filter(array_map('trim', preg_split('/[;]+/', $target))) as $item) {
                                if (!in_array($item, $mapped, true)) {
                                    $mapped[] = $item;
                                }
                            }
                        }

                        if (!empty($mapped)) {
                            DB::table('compliance_records')
                                ->where('compliance_record_id', $row->compliance_record_id)
                                ->update(['general_area' => implode('; ', $mapped)]);
                        }
                    }
                }
            });
    }

    public function down(): void
    {
        // Re-evaluating from current configuration keeps rollback non-destructive
    }
};