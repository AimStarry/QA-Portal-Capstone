<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $bodies = [
            [
                'code'        => 'PACUCOA',
                'name'        => 'Philippine Association of Colleges and Universities Commission on Accreditation',
                'type'        => 'Local',
                'description' => 'Private accrediting agency providing institutional and program accreditation.',
                'areas'       => [
                    'Area 1: Philosophy and Objectives',
                    'Area 2: Faculty',
                    'Area 3: Instruction',
                    'Area 4: Laboratories',
                    'Area 5: Employability',
                    'Area 6: Research',
                    'Area 7: Library',
                    'Area 8: Student Services',
                    'Area 9: Social Orientation and Community Involvement',
                    'Area 10: Physical Plant and Facilities',
                    'Area 11: Organization and Administration',
                ],
            ],
            [
                'code'        => 'AUN-QA',
                'name'        => 'ASEAN University Network-Quality Assurance',
                'type'        => 'International',
                'description' => 'Regional quality assurance network for Southeast Asian higher education institutions.',
                'areas'       => [
                    'Criterion 1.0: Expected Learning Outcomes',
                    'Criterion 2.0: Programme Structure and Content',
                    'Criterion 3.0: Teaching and Learning Approach',
                    'Criterion 4.0: Student Assessment',
                    'Criterion 5.0: Academic Staff',
                    'Criterion 6.0: Student Support Services',
                    'Criterion 7.0: Facilities and Infrastructure',
                    'Criterion 8.0: Output and Outcomes',
                ],
            ],
            [
                'code'        => 'PAASCU',
                'name'        => 'Philippine Accrediting Association of Schools, Colleges and Universities',
                'type'        => 'Local',
                'description' => 'Private, voluntary non-profit accrediting agency in the Philippines.',
                'areas'       => [
                    'Area 1: Leadership and Governance',
                    'Area 2: Quality Assurance (QA Systems)',
                    'Area 3: Resource Management (Human, Financial, and Learning/Physical/IT Resources)',
                    'Area 4: Teaching-Learning (Curricular Programs, Teaching-Learning Methods, Assessment)',
                    'Area 5: Student Services',
                    'Area 6: External Relations (Networks/Linkages and Community Engagement)',
                    'Area 7: Research',
                    'Area 8: Results (Educational, Community Engagement, Research, and Financial/Competitiveness Results)',
                ],
            ],
            [
                'code'        => 'ACPHA',
                'name'        => 'Accreditation Commission for Programs in Hospitality Administration',
                'type'        => 'International',
                'description' => 'Specialized accrediting commission for hospitality administration and tourism programs.',
                'areas'       => [
                    'Standard Area I: Mission',
                    'Standard Area II: Administration and Governance',
                    'Standard Area III: Planning',
                    'Standard Area IV: Curriculum',
                    'Standard Area V: Assurance of Student Learning',
                    'Standard Area VI: Instructional Resources',
                    'Standard Area VII: Student Support Services',
                    'Standard Area VIII: Physical and Learning Resources',
                    'Standard Area IX: Financial Resources',
                ],
            ],
            [
                'code'        => 'IACBE',
                'name'        => 'International Accreditation Council for Business Education',
                'type'        => 'International',
                'description' => 'Outcomes-based programmatic accreditation body for business and accounting education.',
                'areas'       => [
                    'Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior',
                    'Principle 2: Quality Assessment and Advancement',
                    'Principle 3: Strategic Planning',
                    'Principle 4: Business Curricula and Learning Opportunities',
                    'Principle 5: Business Faculty Characteristics, Activities, and Processes',
                    'Principle 6: Policies, Procedures, and Processes',
                    'Principle 7: Resources Supporting Business Programs',
                    'Principle 8: External Relationships',
                    'Principle 9: Innovation in Business Education',
                ],
            ],
        ];

        foreach ($bodies as $body) {
            $existing = DB::table('accrediting_bodies')->where('code', $body['code'])->first();

            if ($existing) {
                DB::table('accrediting_bodies')
                    ->where('accrediting_body_id', $existing->accrediting_body_id)
                    ->update([
                        'areas'      => json_encode($body['areas']),
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('accrediting_bodies')->insert([
                    'name'        => $body['name'],
                    'code'        => $body['code'],
                    'type'        => $body['type'],
                    'description' => $body['description'],
                    'areas'       => json_encode($body['areas']),
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Intentionally left non-destructive for custom accrediting body data.
    }
};
