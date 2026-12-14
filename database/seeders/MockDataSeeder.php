<?php

namespace Database\Seeders;

use App\Models\Accreditation;
use App\Models\AccreditingBody;
use App\Models\College;
use App\Models\ComplianceAssignment;
use App\Models\ComplianceRecord;
use App\Models\GraduateRecord;
use App\Models\Program;
use App\Models\ResponsibleUnit;
use App\Models\RiskItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\GeneralInstrumentService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MockDataSeeder extends Seeder
{
    public function run(): void
    {
        // ── 1. Accrediting Bodies ──────────────────────────────────────────
        $bodies = [
            [
                'name' => 'Philippine Accrediting Association of Schools, Colleges and Universities',
                'code' => 'PAASCU',
                'type' => 'Local',
                'description' => 'Private, voluntary non-profit accrediting agency in the Philippines.',
                'areas' => json_encode([
                    'Area 1: Leadership and Governance',
                    'Area 2: Quality Assurance (QA Systems)',
                    'Area 3: Resource Management (Human, Financial, and Learning/Physical/IT Resources)',
                    'Area 4: Teaching-Learning (Curricular Programs, Teaching-Learning Methods, Assessment)',
                    'Area 5: Student Services',
                    'Area 6: External Relations (Networks/Linkages and Community Engagement)',
                    'Area 7: Research',
                    'Area 8: Results (Educational, Community Engagement, Research, and Financial/Competitiveness Results)',
                ]),
            ],
            [
                'name' => 'Philippine Association of Colleges and Universities Commission on Accreditation',
                'code' => 'PACUCOA',
                'type' => 'Local',
                'description' => 'Private accrediting agency providing institutional and program accreditation.',
                'areas' => json_encode([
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
                ]),
            ],
            [
                'name' => 'Commission on Higher Education',
                'code' => 'CHED',
                'type' => 'Regulatory',
                'description' => 'Government regulatory body overseeing higher education programs and standards (COE/COD/ISA).',
                'areas' => json_encode([
                    'Criterion 1: Instructional Quality',
                    'Criterion 2: Research and Publications',
                    'Criterion 3: Extension and Linkages',
                    'Criterion 4: Institutional Qualifications',
                ]),
            ],
            [
                'name' => 'Philippine Technological Council',
                'code' => 'PTC',
                'type' => 'Specialized',
                'description' => 'Engineering accreditation body aligning with the Washington Accord.',
                'areas' => json_encode([
                    'Criterion 1: Program Educational Objectives',
                    'Criterion 2: Student Outcomes',
                    'Criterion 3: Students',
                    'Criterion 4: Faculty and Support Staff',
                    'Criterion 5: Curriculum',
                    'Criterion 6: Facilities and Learning Environment',
                    'Criterion 7: Support and Financial Resources',
                    'Criterion 8: Continuous Quality Improvement',
                ]),
            ],
            [
                'name' => 'ASEAN University Network-Quality Assurance',
                'code' => 'AUN-QA',
                'type' => 'International',
                'description' => 'Regional quality assurance network for Southeast Asian higher education institutions.',
                'areas' => json_encode([
                    'Criterion 1.0: Expected Learning Outcomes',
                    'Criterion 2.0: Programme Structure and Content',
                    'Criterion 3.0: Teaching and Learning Approach',
                    'Criterion 4.0: Student Assessment',
                    'Criterion 5.0: Academic Staff',
                    'Criterion 6.0: Student Support Services',
                    'Criterion 7.0: Facilities and Infrastructure',
                    'Criterion 8.0: Output and Outcomes',
                ]),
            ],
            [
                'name' => 'Accreditation Commission for Programs in Hospitality Administration',
                'code' => 'ACPHA',
                'type' => 'International',
                'description' => 'Specialized accrediting commission for hospitality administration and tourism programs.',
                'areas' => json_encode([
                    'Standard Area I: Mission',
                    'Standard Area II: Administration and Governance',
                    'Standard Area III: Planning',
                    'Standard Area IV: Curriculum',
                    'Standard Area V: Assurance of Student Learning',
                    'Standard Area VI: Instructional Resources',
                    'Standard Area VII: Student Support Services',
                    'Standard Area VIII: Physical and Learning Resources',
                    'Standard Area IX: Financial Resources',
                ]),
            ],
            [
                'name' => 'International Accreditation Council for Business Education',
                'code' => 'IACBE',
                'type' => 'International',
                'description' => 'Outcomes-based programmatic accreditation body for business and accounting education.',
                'areas' => json_encode([
                    'Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior',
                    'Principle 2: Quality Assessment and Advancement',
                    'Principle 3: Strategic Planning',
                    'Principle 4: Business Curricula and Learning Opportunities',
                    'Principle 5: Business Faculty Characteristics, Activities, and Processes',
                    'Principle 6: Policies, Procedures, and Processes',
                    'Principle 7: Resources Supporting Business Programs',
                    'Principle 8: External Relationships',
                    'Principle 9: Innovation in Business Education',
                ]),
            ],
        ];

        foreach ($bodies as $b) {
            AccreditingBody::updateOrCreate(['code' => $b['code']], $b);
        }

        // ── 2. Colleges ────────────────────────────────────────────────────
        $collegesData = [
            ['name' => 'School of Computing', 'code' => 'SOC', 'former_name' => 'College of Information Technology'],
            ['name' => 'School of Engineering and Architecture', 'code' => 'SEA', 'former_name' => null],
            ['name' => 'School of Business and Accountancy', 'code' => 'SBA', 'former_name' => null],
            ['name' => 'School of Nursing and Allied Medical Sciences', 'code' => 'SNAMS', 'former_name' => 'College of Nursing'],
            ['name' => 'School of Arts and Sciences', 'code' => 'SAS', 'former_name' => null],
            ['name' => 'School of Education', 'code' => 'SED', 'former_name' => null],
            ['name' => 'School of Hospitality and Tourism Management', 'code' => 'SHTM', 'former_name' => null],
            ['name' => 'College of Criminal Justice Education and Forensic Sciences', 'code' => 'CCJEF', 'former_name' => null],
            ['name' => 'Basic Education Department', 'code' => 'BED', 'former_name' => null],
        ];

        $colleges = [];
        $responsibleUnits = [];
        foreach ($collegesData as $cd) {
            $college = College::updateOrCreate(['name' => $cd['name']], $cd);
            $colleges[$cd['code']] = $college;
            $responsibleUnits[$college->name] = ResponsibleUnit::updateOrCreate(
                ['name' => $college->name],
                [
                    'code' => $college->code,
                    'college_id' => $college->college_id,
                ]
            );
        }

        // ── 3. Administrative / Support Units ──────────────────────────────
        $unitsData = [
            ['name' => 'Campus Planning Office', 'code' => 'CPO'],
            ['name' => 'Office of Student Affairs', 'code' => 'OSA'],
            ['name' => 'Human Resources Development Office', 'code' => 'HRDO'],
            ['name' => 'University Library Services', 'code' => 'LIB'],
            ['name' => 'Information Technology Services Office', 'code' => 'ITSO'],
            ['name' => 'Quality Assurance Office', 'code' => 'QAO'],
        ];

        $units = [];
        foreach ($unitsData as $ud) {
            $unit = Unit::updateOrCreate(['name' => $ud['name']], $ud);
            $units[$ud['code']] = $unit;
            $responsibleUnits[$unit->name] = ResponsibleUnit::updateOrCreate(
                ['name' => $unit->name],
                [
                    'code' => $unit->code,
                    'unit_id' => $unit->unit_id,
                ]
            );
        }

        // ── 4. Academic Programs ───────────────────────────────────────────
        $programsData = [
            // SOC
            ['college' => 'SOC', 'code' => 'BSCS', 'name' => 'Bachelor of Science in Computer Science', 'level' => 'Undergraduate', 'dept' => 'Computer Science'],
            ['college' => 'SOC', 'code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology', 'level' => 'Undergraduate', 'dept' => 'Information Technology'],
            ['college' => 'SOC', 'code' => 'BSCYB', 'name' => 'Bachelor of Science in Cybersecurity', 'level' => 'Undergraduate', 'dept' => 'Cybersecurity'],
            ['college' => 'SOC', 'code' => 'MSIT', 'name' => 'Master of Science in Information Technology', 'level' => "Master's", 'dept' => 'Graduate School of Computing'],

            // SEA
            ['college' => 'SEA', 'code' => 'BSCE', 'name' => 'Bachelor of Science in Civil Engineering', 'level' => 'Undergraduate', 'dept' => 'Civil Engineering'],
            ['college' => 'SEA', 'code' => 'BSECE', 'name' => 'Bachelor of Science in Electronics Engineering', 'level' => 'Undergraduate', 'dept' => 'Electronics Engineering'],
            ['college' => 'SEA', 'code' => 'BSME', 'name' => 'Bachelor of Science in Mechanical Engineering', 'level' => 'Undergraduate', 'dept' => 'Mechanical Engineering'],
            ['college' => 'SEA', 'code' => 'BSARCH', 'name' => 'Bachelor of Science in Architecture', 'level' => 'Undergraduate', 'dept' => 'Architecture'],

            // SBA
            ['college' => 'SBA', 'code' => 'BSA', 'name' => 'Bachelor of Science in Accountancy', 'level' => 'Undergraduate', 'dept' => 'Accountancy'],
            ['college' => 'SBA', 'code' => 'BSBA', 'name' => 'Bachelor of Science in Business Administration', 'level' => 'Undergraduate', 'dept' => 'Business Administration'],
            ['college' => 'SBA', 'code' => 'MBA', 'name' => 'Master in Business Administration', 'level' => "Master's", 'dept' => 'Graduate School of Business'],

            // SNAMS
            ['college' => 'SNAMS', 'code' => 'BSN', 'name' => 'Bachelor of Science in Nursing', 'level' => 'Undergraduate', 'dept' => 'Nursing'],
            ['college' => 'SNAMS', 'code' => 'BSMT', 'name' => 'Bachelor of Science in Medical Technology', 'level' => 'Undergraduate', 'dept' => 'Medical Technology'],
            ['college' => 'SNAMS', 'code' => 'MAN', 'name' => 'Master of Arts in Nursing', 'level' => "Master's", 'dept' => 'Graduate School of Nursing'],

            // SAS
            ['college' => 'SAS', 'code' => 'BAC', 'name' => 'Bachelor of Arts in Communication', 'level' => 'Undergraduate', 'dept' => 'Communication'],
            ['college' => 'SAS', 'code' => 'BSPSYCH', 'name' => 'Bachelor of Science in Psychology', 'level' => 'Undergraduate', 'dept' => 'Psychology'],

            // SED
            ['college' => 'SED', 'code' => 'BEED', 'name' => 'Bachelor of Elementary Education', 'level' => 'Undergraduate', 'dept' => 'Teacher Education'],
            ['college' => 'SED', 'code' => 'BSED', 'name' => 'Bachelor of Secondary Education', 'level' => 'Undergraduate', 'dept' => 'Teacher Education'],

            // SHTM
            ['college' => 'SHTM', 'code' => 'BSHM', 'name' => 'Bachelor of Science in Hospitality Management', 'level' => 'Undergraduate', 'dept' => 'Hospitality Management'],
            ['college' => 'SHTM', 'code' => 'BSTM', 'name' => 'Bachelor of Science in Tourism Management', 'level' => 'Undergraduate', 'dept' => 'Tourism Management'],

            // CCJEF
            ['college' => 'CCJEF', 'code' => 'BSCRIM', 'name' => 'Bachelor of Science in Criminology', 'level' => 'Undergraduate', 'dept' => 'Criminology'],

            // BED
            ['college' => 'BED', 'code' => 'SHS', 'name' => 'Senior High School Program', 'level' => 'K-12', 'dept' => 'Senior High School'],
            ['college' => 'BED', 'code' => 'JHS', 'name' => 'Junior High School Program', 'level' => 'K-12', 'dept' => 'Junior High School'],
        ];

        $programs = [];
        foreach ($programsData as $pd) {
            $college = $colleges[$pd['college']] ?? null;
            if (!$college) {
                continue;
            }

            $programs[$pd['code']] = Program::updateOrCreate(
                ['program_code' => $pd['code']],
                [
                    'college_id'      => $college->college_id,
                    'program_name'    => $pd['name'],
                    'program_level'   => $pd['level'],
                    'department'      => $pd['dept'],
                    'is_accreditable' => true,
                ]
            );
        }

        // ── 5. Mock Accreditations ─────────────────────────────────────────
        $accreditationsData = [
            // SOC
            ['code' => 'BSCS',  'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Level III Re-accredited',     'last_visit' => '2023-11-15', 'expiry_date' => '2028-11-30', 'status' => 'Active'],
            ['code' => 'BSIT',  'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Level III Re-accredited',     'last_visit' => '2023-11-15', 'expiry_date' => '2028-11-30', 'status' => 'Active'],
            ['code' => 'BSCS',  'body' => 'CHED',    'type' => 'Regulatory',    'level' => 'Center of Development (COD)', 'last_visit' => '2024-03-10', 'expiry_date' => '2027-03-31', 'status' => 'Active'],
            ['code' => 'BSCYB', 'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Candidate',                   'last_visit' => '2025-02-20', 'expiry_date' => '2027-02-28', 'status' => 'Pending'],

            // SEA
            ['code' => 'BSCE',  'body' => 'PTC',     'type' => 'International', 'level' => 'Full Accreditation (Tier 1)', 'last_visit' => '2022-10-10', 'expiry_date' => '2027-10-31', 'status' => 'Active'],
            ['code' => 'BSECE', 'body' => 'PTC',     'type' => 'International', 'level' => 'Full Accreditation (Tier 1)', 'last_visit' => '2022-10-10', 'expiry_date' => '2027-10-31', 'status' => 'Active'],
            ['code' => 'BSME',  'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Level II Re-accredited',      'last_visit' => '2024-01-18', 'expiry_date' => '2029-01-31', 'status' => 'Active'],

            // SBA
            ['code' => 'BSA',   'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Level IV Accredited',         'last_visit' => '2021-09-14', 'expiry_date' => '2026-09-30', 'status' => 'Expiring Soon'],
            ['code' => 'BSBA',  'body' => 'IACBE',   'type' => 'International', 'level' => 'Specialized Accreditation',   'last_visit' => '2024-05-12', 'expiry_date' => '2029-05-31', 'status' => 'Active'],
            ['code' => 'MBA',   'body' => 'IACBE',   'type' => 'International', 'level' => 'Specialized Accreditation',   'last_visit' => '2024-05-12', 'expiry_date' => '2029-05-31', 'status' => 'Active'],

            // SNAMS
            ['code' => 'BSN',   'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Level III Re-accredited',     'last_visit' => '2022-04-10', 'expiry_date' => '2027-04-30', 'status' => 'Active'],
            ['code' => 'BSMT',  'body' => 'PACUCOA', 'type' => 'Local',         'level' => 'Level II Accredited',         'last_visit' => '2023-08-22', 'expiry_date' => '2026-08-31', 'status' => 'Expiring Soon'],

            // SAS & SED
            ['code' => 'BSPSYCH', 'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Level II Re-accredited', 'last_visit' => '2024-06-15', 'expiry_date' => '2029-06-30', 'status' => 'Active'],
            ['code' => 'BEED',    'body' => 'AUN-QA',  'type' => 'International', 'level' => 'AUN-QA Certified',       'last_visit' => '2023-09-05', 'expiry_date' => '2028-09-30', 'status' => 'Active'],
            ['code' => 'BSED',    'body' => 'PACUCOA', 'type' => 'Local',         'level' => 'Level III Accredited',   'last_visit' => '2024-02-14', 'expiry_date' => '2029-02-28', 'status' => 'Active'],

            // SHTM
            ['code' => 'BSHM',  'body' => 'ACPHA',   'type' => 'International', 'level' => 'Accredited',                  'last_visit' => '2023-07-19', 'expiry_date' => '2028-07-31', 'status' => 'Active'],
            ['code' => 'BSTM',  'body' => 'ACPHA',   'type' => 'International', 'level' => 'Accredited',                  'last_visit' => '2023-07-19', 'expiry_date' => '2028-07-31', 'status' => 'Active'],

            // BED
            ['code' => 'JHS',   'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Level III Re-accredited',     'last_visit' => '2022-11-20', 'expiry_date' => '2027-11-30', 'status' => 'Active'],
            ['code' => 'SHS',   'body' => 'PAASCU',  'type' => 'Local',         'level' => 'Candidate',                   'last_visit' => '2024-11-10', 'expiry_date' => '2027-11-30', 'status' => 'Pending'],
        ];

        foreach ($accreditationsData as $ad) {
            $prog = $programs[$ad['code']] ?? null;
            if (!$prog) {
                continue;
            }

            Accreditation::updateOrCreate(
                [
                    'program_id'       => $prog->program_id,
                    'accrediting_body' => $ad['body'],
                ],
                [
                    'type'          => $ad['type'],
                    'level_or_tier' => $ad['level'],
                    'last_visit'    => $ad['last_visit'],
                    'expiry_date'   => $ad['expiry_date'],
                    'status'        => $ad['status'],
                ]
            );
        }

        // ── 6. Mock Users ──────────────────────────────────────────────────
        $usersData = [
            [
                'username'   => 'admin',
                'name'       => 'System Administrator',
                'first_name' => 'System',
                'last_name'  => 'Administrator',
                'email'      => 'admin@example.edu',
                'usertype'   => 'QA Admin',
                'college_id' => null,
                'unit_id'    => null,
                'ru_name'    => null,
            ],
            [
                'username'   => 'qaoadmin',
                'name'       => 'QA Officer Lead',
                'first_name' => 'QA',
                'last_name'  => 'Officer',
                'email'      => 'qao@example.edu',
                'usertype'   => 'QA Admin',
                'college_id' => null,
                'unit_id'    => $units['QAO']->unit_id ?? null,
                'ru_name'    => 'Quality Assurance Office',
            ],
            [
                'username'   => 'dean_soc',
                'name'       => 'Dean School of Computing',
                'first_name' => 'Dean',
                'last_name'  => 'Computing',
                'email'      => 'dean.soc@example.edu',
                'usertype'   => 'Dean',
                'college_id' => $colleges['SOC']->college_id ?? null,
                'unit_id'    => null,
                'ru_name'    => 'School of Computing',
            ],
            [
                'username'   => 'dean_sea',
                'name'       => 'Dean School of Engineering',
                'first_name' => 'Dean',
                'last_name'  => 'Engineering',
                'email'      => 'dean.sea@example.edu',
                'usertype'   => 'Dean',
                'college_id' => $colleges['SEA']->college_id ?? null,
                'unit_id'    => null,
                'ru_name'    => 'School of Engineering and Architecture',
            ],
            [
                'username'   => 'dean_snams',
                'name'       => 'Dean Nursing & Allied Medical',
                'first_name' => 'Dean',
                'last_name'  => 'Nursing',
                'email'      => 'dean.snams@example.edu',
                'usertype'   => 'Dean',
                'college_id' => $colleges['SNAMS']->college_id ?? null,
                'unit_id'    => null,
                'ru_name'    => 'School of Nursing and Allied Medical Sciences',
            ],
            [
                'username'   => 'dean_sba',
                'name'       => 'Dean Business & Accountancy',
                'first_name' => 'Dean',
                'last_name'  => 'Business',
                'email'      => 'dean.sba@example.edu',
                'usertype'   => 'Dean',
                'college_id' => $colleges['SBA']->college_id ?? null,
                'unit_id'    => null,
                'ru_name'    => 'School of Business and Accountancy',
            ],
            [
                'username'   => 'dean_shtm',
                'name'       => 'Dean Hospitality & Tourism',
                'first_name' => 'Dean',
                'last_name'  => 'Hospitality',
                'email'      => 'dean.shtm@example.edu',
                'usertype'   => 'Dean',
                'college_id' => $colleges['SHTM']->college_id ?? null,
                'unit_id'    => null,
                'ru_name'    => 'School of Hospitality and Tourism Management',
            ],
            [
                'username'   => 'unit_cpo',
                'name'       => 'Head Campus Planning',
                'first_name' => 'Campus',
                'last_name'  => 'Planning',
                'email'      => 'cpo@example.edu',
                'usertype'   => 'Staff',
                'college_id' => null,
                'unit_id'    => $units['CPO']->unit_id ?? null,
                'ru_name'    => 'Campus Planning Office',
            ],
            [
                'username'   => 'unit_itso',
                'name'       => 'Head IT Services',
                'first_name' => 'IT',
                'last_name'  => 'Services',
                'email'      => 'itso@example.edu',
                'usertype'   => 'Staff',
                'college_id' => null,
                'unit_id'    => $units['ITSO']->unit_id ?? null,
                'ru_name'    => 'Information Technology Services Office',
            ],
            [
                'username'   => 'unit_lib',
                'name'       => 'Head University Library',
                'first_name' => 'University',
                'last_name'  => 'Library',
                'email'      => 'library@example.edu',
                'usertype'   => 'Staff',
                'college_id' => null,
                'unit_id'    => $units['LIB']->unit_id ?? null,
                'ru_name'    => 'University Library Services',
            ],
        ];

        $contactByUnit = [];
        foreach ($usersData as $ud) {
            $ruName = $ud['ru_name'];
            unset($ud['ru_name']);
            $ruId = $ruName && isset($responsibleUnits[$ruName])
                ? $responsibleUnits[$ruName]->responsible_unit_id
                : null;

            $user = User::updateOrCreate(
                ['username' => $ud['username']],
                array_merge($ud, [
                    'responsible_unit_id' => $ruId,
                    'password' => Hash::make('password'),
                ])
            );

            if ($ruName) {
                $contactByUnit[$ruName] = [
                    'name'  => $user->name,
                    'email' => $user->email,
                ];
            }
        }

        // ── 7. Mock Compliance Recommendations (All Bodies, Statuses & General Domains) ──
        $complianceRecordsData = [
            // PAASCU
            [
                'program_code'     => 'BSCS',
                'accrediting_body' => 'PAASCU',
                'school'           => 'School of Computing',
                'area'             => 'Area 3: Resource Management (Human, Financial, and Learning/Physical/IT Resources)',
                'category'         => 'Laboratories',
                'priority'         => 'High',
                'status'           => 'Resolution and Tracking',
                'due_date'         => Carbon::now()->addMonths(3)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(6)->format('Y-m-d'),
                'responsible_unit' => 'School of Computing',
                'recommendation'   => 'Acquire dedicated GPU workstations for deep learning and data engineering capstone projects as cited during PAASCU survey visit.',
                'action_plan'      => 'Procure 20 RTX 4080 GPU workstations and configure isolated containerized runtime environments for student capstone experiments.',
                'document_link'    => 'https://example.edu/evidence/soc-hpc-procurement.pdf',
            ],
            [
                'program_code'     => 'BSN',
                'accrediting_body' => 'PAASCU',
                'school'           => 'School of Nursing and Allied Medical Sciences',
                'area'             => 'Area 4: Teaching-Learning (Curricular Programs, Teaching-Learning Methods, Assessment)',
                'category'         => 'Curriculum / Instruction',
                'priority'         => 'Critical',
                'status'           => 'Accomplished',
                'due_date'         => Carbon::now()->subMonths(1)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(8)->format('Y-m-d'),
                'responsible_unit' => 'School of Nursing and Allied Medical Sciences',
                'recommendation'   => 'Ensure full clinical affiliation contracts are in active status with Level 3 tertiary hospitals in the region for nursing student duties.',
                'action_plan'      => 'Review legal contracts, secure endorsements from the University Legal Counsel, and sign bilateral MOA agreements.',
                'document_link'    => 'https://example.edu/evidence/snams-hospital-moa-signed.pdf',
            ],
            [
                'program_code'     => 'BSA',
                'accrediting_body' => 'PAASCU',
                'school'           => 'School of Business and Accountancy',
                'area'             => 'Area 8: Results (Educational, Community Engagement, Research, and Financial/Competitiveness Results)',
                'category'         => 'Outcomes Assessment',
                'priority'         => 'High',
                'status'           => 'Pending Approval',
                'pending_status'   => 'Accomplished',
                'due_date'         => Carbon::now()->addMonths(1)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(10)->format('Y-m-d'),
                'responsible_unit' => 'School of Business and Accountancy',
                'recommendation'   => 'Document five-year CPA licensure examination trend analysis, employer satisfaction benchmarks, and tracer results for Level IV audit.',
                'action_plan'      => 'Compile alumni employment tracker and longitudinal board exam cohorts into an executive outcomes dossier.',
                'document_link'    => null,
                'pending_document_link' => 'https://example.edu/evidence/sba-cpa-outcomes-dossier.pdf',
            ],
            [
                'program_code'     => null,
                'accrediting_body' => 'PAASCU',
                'school'           => 'Campus Planning Office',
                'area'             => 'Area 1: Leadership and Governance',
                'category'         => 'Governance / Administration',
                'priority'         => 'Medium',
                'status'           => 'Accomplished',
                'due_date'         => Carbon::now()->subMonths(2)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(12)->format('Y-m-d'),
                'responsible_unit' => 'Campus Planning Office',
                'recommendation'   => 'Publish updated institutional master development plan aligned with board-approved safety and accessibility policies.',
                'action_plan'      => 'Ratify updated Campus Master Plan and post governance charters across unit portals.',
                'document_link'    => 'https://example.edu/evidence/cpo-master-plan-governance.pdf',
            ],

            // PACUCOA
            [
                'program_code'     => 'BSMT',
                'accrediting_body' => 'PACUCOA',
                'school'           => 'School of Nursing and Allied Medical Sciences',
                'area'             => 'Area 1: Philosophy and Objectives',
                'category'         => 'Institutional Identity',
                'priority'         => 'Medium',
                'status'           => 'Accomplished',
                'due_date'         => Carbon::now()->subMonths(2)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(8)->format('Y-m-d'),
                'responsible_unit' => 'School of Nursing and Allied Medical Sciences',
                'recommendation'   => 'Align program educational objectives with updated institutional vision-mission statements.',
                'action_plan'      => 'Publish revised program mission alignment matrix in department handbook.',
                'document_link'    => 'https://example.edu/evidence/snams-mission-alignment.pdf',
            ],
            [
                'program_code'     => 'BSMT',
                'accrediting_body' => 'PACUCOA',
                'school'           => 'School of Nursing and Allied Medical Sciences',
                'area'             => 'Area 2: Faculty',
                'category'         => 'Faculty Development',
                'priority'         => 'High',
                'status'           => 'Resolution and Tracking',
                'due_date'         => Carbon::now()->addMonths(2)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(5)->format('Y-m-d'),
                'responsible_unit' => 'School of Nursing and Allied Medical Sciences',
                'recommendation'   => 'Increase percentage of full-time Medical Technology faculty holding master’s or doctoral degrees in allied health disciplines.',
                'action_plan'      => 'Enroll four full-time instructors under the faculty graduate scholarship grant with reduced teaching load.',
                'document_link'    => 'https://example.edu/evidence/snams-faculty-scholarship-plan.pdf',
            ],
            [
                'program_code'     => 'BSED',
                'accrediting_body' => 'PACUCOA',
                'school'           => 'School of Education',
                'area'             => 'Area 7: Library',
                'category'         => 'Library Resources',
                'priority'         => 'Medium',
                'status'           => 'Accomplished',
                'due_date'         => Carbon::now()->subWeeks(3)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(7)->format('Y-m-d'),
                'responsible_unit' => 'University Library Services',
                'recommendation'   => 'Expand recent 5-year educational pedagogy print titles and ProQuest e-journal access for Secondary Education majors.',
                'action_plan'      => 'Acquire 180 recent pedagogy references and renew EBSCO/ProQuest Education database subscriptions.',
                'document_link'    => 'https://example.edu/evidence/lib-sed-acquisitions-2026.pdf',
            ],
            [
                'program_code'     => 'BSED',
                'accrediting_body' => 'PACUCOA',
                'school'           => 'School of Education',
                'area'             => 'Area 9: Social Orientation and Community Involvement',
                'category'         => 'Community Extension',
                'priority'         => 'Low',
                'status'           => 'Resolution and Tracking',
                'due_date'         => Carbon::now()->addMonths(4)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(4)->format('Y-m-d'),
                'responsible_unit' => 'School of Education',
                'recommendation'   => 'Establish longitudinal literacy impact evaluation metrics for partner public elementary schools.',
                'action_plan'      => 'Deploy pre/post reading comprehension rubrics with adopted community schools every semester.',
                'document_link'    => null,
            ],

            // AUN-QA
            [
                'program_code'     => 'BEED',
                'accrediting_body' => 'AUN-QA',
                'school'           => 'School of Education',
                'area'             => 'Criterion 1.0: Expected Learning Outcomes',
                'category'         => 'Curriculum / Instruction',
                'priority'         => 'High',
                'status'           => 'Pending Approval',
                'pending_status'   => 'Accomplished',
                'due_date'         => Carbon::now()->addDays(20)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(9)->format('Y-m-d'),
                'responsible_unit' => 'Quality Assurance Office',
                'recommendation'   => 'Ensure Expected Learning Outcomes (ELOs) are explicitly mapped to Philippine Qualifications Framework (PQF) Level 6 and stakeholder needs.',
                'action_plan'      => 'Publish revised OBE curriculum matrix validated by DepEd supervisors and alumni focus groups.',
                'document_link'    => null,
                'pending_document_link' => 'https://example.edu/evidence/sed-aunqa-elo-matrix.pdf',
            ],
            [
                'program_code'     => 'BEED',
                'accrediting_body' => 'AUN-QA',
                'school'           => 'School of Education',
                'area'             => 'Criterion 6.0: Student Support Services',
                'category'         => 'Student Services',
                'priority'         => 'Medium',
                'status'           => 'Accomplished',
                'due_date'         => Carbon::now()->subMonths(1)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(9)->format('Y-m-d'),
                'responsible_unit' => 'Office of Student Affairs',
                'recommendation'   => 'Formalize early academic advising alert workflows for at-risk pre-service teachers during practicum readiness.',
                'action_plan'      => 'Launch digital mentoring logs and mid-semester counseling referrals tracked by OSA and Education advisers.',
                'document_link'    => 'https://example.edu/evidence/osa-student-advising-sop.pdf',
            ],

            // ACPHA
            [
                'program_code'     => 'BSHM',
                'accrediting_body' => 'ACPHA',
                'school'           => 'School of Hospitality and Tourism Management',
                'area'             => 'Standard Area VIII: Physical and Learning Resources',
                'category'         => 'Facilities',
                'priority'         => 'Critical',
                'status'           => 'Not Accomplished',
                'due_date'         => Carbon::now()->subDays(14)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(11)->format('Y-m-d'),
                'responsible_unit' => 'School of Hospitality and Tourism Management',
                'recommendation'   => 'Upgrade commercial culinary demonstration hood ventilation and fire suppression certifications in Hospitality Lab Kitchen 2.',
                'action_plan'      => 'Complete mechanical ducting overhaul and secure BFP commercial kitchen safety clearance.',
                'document_link'    => null,
            ],
            [
                'program_code'     => 'BSTM',
                'accrediting_body' => 'ACPHA',
                'school'           => 'School of Hospitality and Tourism Management',
                'area'             => 'Standard Area V: Assurance of Student Learning',
                'category'         => 'Curriculum / Instruction',
                'priority'         => 'Medium',
                'status'           => 'Resolution and Tracking',
                'due_date'         => Carbon::now()->addMonths(2)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(5)->format('Y-m-d'),
                'responsible_unit' => 'School of Hospitality and Tourism Management',
                'recommendation'   => 'Integrate standardized global distribution system (GDS) simulation rubrics into capstone tourism practicum evaluations.',
                'action_plan'      => 'Adopt industry partner assessment checklists for internship supervisors and capstone panels.',
                'document_link'    => 'https://example.edu/evidence/shtm-gds-rubrics.pdf',
            ],

            // IACBE
            [
                'program_code'     => 'BSBA',
                'accrediting_body' => 'IACBE',
                'school'           => 'School of Business and Accountancy',
                'area'             => 'Principle 2: Quality Assessment and Advancement',
                'category'         => 'Quality Assurance',
                'priority'         => 'High',
                'status'           => 'Accomplished',
                'due_date'         => Carbon::now()->subMonths(1)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(8)->format('Y-m-d'),
                'responsible_unit' => 'Quality Assurance Office',
                'recommendation'   => 'Close the assessment loop by documenting curricular adjustments resulting from annual IACBE Outcomes Assessment Results.',
                'action_plan'      => 'Publish 2025-2026 Outcomes Assessment Report showing direct and indirect measure improvements.',
                'document_link'    => 'https://example.edu/evidence/sba-iacbe-oar-2026.pdf',
            ],
            [
                'program_code'     => 'MBA',
                'accrediting_body' => 'IACBE',
                'school'           => 'School of Business and Accountancy',
                'area'             => 'Principle 8: External Relationships',
                'category'         => 'Industry Linkages',
                'priority'         => 'Medium',
                'status'           => 'Pending Approval',
                'pending_status'   => 'Accomplished',
                'due_date'         => Carbon::now()->addDays(15)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(6)->format('Y-m-d'),
                'responsible_unit' => 'School of Business and Accountancy',
                'recommendation'   => 'Convene semiannual Business Advisory Council reviews with documented executive feedback on MBA analytics electives.',
                'action_plan'      => 'Submit signed Advisory Council minutes and updated MBA elective proposals.',
                'document_link'    => null,
                'pending_document_link' => 'https://example.edu/evidence/sba-advisory-council-minutes.pdf',
            ],

            // CHED & PTC
            [
                'program_code'     => 'BSCS',
                'accrediting_body' => 'CHED',
                'school'           => 'School of Computing',
                'area'             => 'Criterion 2: Research and Publications',
                'category'         => 'Research',
                'priority'         => 'High',
                'status'           => 'Resolution and Tracking',
                'due_date'         => Carbon::now()->addMonths(3)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(4)->format('Y-m-d'),
                'responsible_unit' => 'School of Computing',
                'recommendation'   => 'Increase Scopus/IEEE-indexed peer-reviewed publications per full-time Computer Science faculty member for COD retention.',
                'action_plan'      => 'Provide publication APC grants and quarterly manuscript clinics for computing research clusters.',
                'document_link'    => 'https://example.edu/evidence/soc-research-incentive-tracker.pdf',
            ],
            [
                'program_code'     => 'BSCE',
                'accrediting_body' => 'PTC',
                'school'           => 'School of Engineering and Architecture',
                'area'             => 'Criterion 6: Facilities and Learning Environment',
                'category'         => 'Laboratories',
                'priority'         => 'Medium',
                'status'           => 'Resolution and Tracking',
                'due_date'         => Carbon::now()->addMonths(1)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(4)->format('Y-m-d'),
                'responsible_unit' => 'School of Engineering and Architecture',
                'recommendation'   => 'All Universal Testing Machines (UTM) and hydraulic flumes require annual ISO calibration certificates for PTC compliance.',
                'action_plan'      => 'Engage DOST-accredited calibration laboratory for on-site inspection and tagging of civil engineering testing rigs.',
                'document_link'    => 'https://example.edu/evidence/sea-calibration-certs.pdf',
            ],
            [
                'program_code'     => 'BSECE',
                'accrediting_body' => 'PTC',
                'school'           => 'School of Engineering and Architecture',
                'area'             => 'Criterion 8: Continuous Quality Improvement',
                'category'         => 'Quality Assurance',
                'priority'         => 'High',
                'status'           => 'Not Accomplished',
                'due_date'         => Carbon::now()->subDays(10)->format('Y-m-d'),
                'visit_date'       => Carbon::now()->subMonths(10)->format('Y-m-d'),
                'responsible_unit' => 'School of Engineering and Architecture',
                'recommendation'   => 'Complete faculty peer-audit CQI action cycle closure forms for all Electronics Engineering laboratory courses.',
                'action_plan'      => 'Standardize course-level CQI summary sheets across all ECE technical instructors.',
                'document_link'    => null,
            ],
        ];

        foreach ($complianceRecordsData as $crd) {
            $prog = $crd['program_code'] ? ($programs[$crd['program_code']] ?? null) : null;
            unset($crd['program_code']);

            $ruName = $crd['responsible_unit'];
            $ru = $responsibleUnits[$ruName] ?? null;
            $contact = $contactByUnit[$ruName] ?? ['name' => 'QA Officer Lead', 'email' => 'qao@example.edu'];

            $status = $crd['status'];
            $pendingStatus = $crd['pending_status'] ?? null;
            $approvalState = match ($status) {
                'Pending Approval' => 'Pending Approval',
                'Accomplished'     => 'Approved',
                default            => 'None',
            };

            $attributes = [
                'program_id'            => $prog ? $prog->program_id : null,
                'school'                => $crd['school'],
                'area'                  => $crd['area'],
                'general_area'          => GeneralInstrumentService::resolveForAreas(
                    $crd['accrediting_body'] ?? null,
                    $crd['area'] ?? null
                ),
                'category'              => $crd['category'],
                'priority'              => $crd['priority'],
                'status'                => $status,
                'pending_status'        => $pendingStatus,
                'approval_state'        => $approvalState,
                'due_date'              => $crd['due_date'],
                'visit_date'            => $crd['visit_date'],
                'responsible_unit'      => $ruName,
                'responsible_unit_id'   => $ru ? $ru->responsible_unit_id : null,
                'contact_person'        => $contact['name'],
                'contact_email'         => $contact['email'],
                'action_plan'           => $crd['action_plan'],
                'document_link'         => $crd['document_link'] ?? null,
                'pending_document_link' => $crd['pending_document_link'] ?? null,
            ];

            $record = ComplianceRecord::updateOrCreate(
                [
                    'accrediting_body' => $crd['accrediting_body'],
                    'recommendation'   => $crd['recommendation'],
                ],
                $attributes
            );

            ComplianceAssignment::updateOrCreate(
                [
                    'compliance_record_id' => $record->compliance_record_id,
                    'program_id'           => $prog ? $prog->program_id : null,
                    'responsible_unit_id'  => $ru ? $ru->responsible_unit_id : null,
                ],
                [
                    'school_name'           => $record->school,
                    'status'                => $status === 'Pending Approval' ? ($pendingStatus ?? 'Pending Approval') : $status,
                    'approval_state'        => $approvalState,
                    'document_link'         => $record->document_link,
                    'pending_document_link' => $record->pending_document_link,
                    'action_plan'           => $record->action_plan,
                ]
            );
        }

        // ── 8. Mock Risk Items ─────────────────────────────────────────────
        $risksData = [
            ['BSCS', 'Insufficient faculty members holding earned doctorate degrees in computer science affecting PAASCU Level IV accreditation benchmark.', 'High', 'High', 'Sponsor full faculty doctoral scholarships and create research release time incentives.', 'Monitoring'],
            ['BSIT', 'Rapid hardware lifecycle obsolescence in networking and cloud virtualization labs.', 'Medium', 'Medium', 'Adopt hybrid cloud virtualization subscriptions (AWS / Azure) and annual hardware replacement budget.', 'Identified'],
            ['BSN', 'Changes in PRC Nursing Licensure Exam guidelines requiring increased clinical simulation laboratory hours.', 'Low', 'High', 'Procure high-fidelity patient mannequins and expand simulation center shift capacity.', 'Mitigated'],
            ['BSA', 'Fluctuating CPA board examination pass rates below university strategic target.', 'Medium', 'High', 'Mandate diagnostic pre-board mock examinations and integrate specialized review modules.', 'Monitoring'],
            ['BSCE', 'Accreditation expiry approaching within 18 months requiring completion of Self-Survey Report (SSR).', 'High', 'High', 'Form specialized survey committees per area and conduct internal mock evaluation.', 'Monitoring'],
            ['BSHM', 'ACPHA facility inspection risk on Kitchen 2 ventilation clearance requiring urgent remediation.', 'Medium', 'High', 'Prioritize capital repair allocation and complete safety clearance inspection.', 'Identified'],
            ['SHS', 'Classroom space constraints due to surging senior high school track enrollment.', 'Medium', 'Medium', 'Optimize room scheduling algorithms and allocate newly constructed academic wing.', 'Mitigated'],
        ];

        foreach ($risksData as [$progCode, $desc, $likelihood, $impact, $mitigation, $status]) {
            $prog = $programs[$progCode] ?? null;
            if (!$prog) {
                continue;
            }

            RiskItem::updateOrCreate(
                [
                    'program_id'  => $prog->program_id,
                    'description' => $desc,
                ],
                [
                    'likelihood'      => $likelihood,
                    'impact'          => $impact,
                    'mitigation_plan' => $mitigation,
                    'status'          => $status,
                ]
            );
        }

        // ── 9. Mock Graduate Records ───────────────────────────────────────
        $graduatesData = [
            ['BSCS', '2023-2024', '1st Semester', 42],
            ['BSCS', '2023-2024', '2nd Semester', 58],
            ['BSCS', '2024-2025', '1st Semester', 48],
            ['BSCS', '2024-2025', '2nd Semester', 65],
            ['BSIT', '2023-2024', '1st Semester', 75],
            ['BSIT', '2023-2024', '2nd Semester', 92],
            ['BSIT', '2024-2025', '1st Semester', 84],
            ['BSIT', '2024-2025', '2nd Semester', 106],
            ['BSA',  '2024-2025', '1st Semester', 45],
            ['BSA',  '2024-2025', '2nd Semester', 60],
            ['BSBA', '2024-2025', '1st Semester', 70],
            ['BSBA', '2024-2025', '2nd Semester', 88],
            ['BSN',  '2024-2025', '1st Semester', 62],
            ['BSN',  '2024-2025', '2nd Semester', 76],
            ['BSCE', '2024-2025', '1st Semester', 39],
            ['BSCE', '2024-2025', '2nd Semester', 52],
            ['BSHM', '2024-2025', '1st Semester', 44],
            ['BSHM', '2024-2025', '2nd Semester', 54],
        ];

        foreach ($graduatesData as [$progCode, $sy, $term, $count]) {
            $prog = $programs[$progCode] ?? null;
            if (!$prog) {
                continue;
            }

            GraduateRecord::updateOrCreate(
                [
                    'program_id'  => $prog->program_id,
                    'school_year' => $sy,
                    'term'        => $term,
                ],
                [
                    'graduates_count' => $count,
                ]
            );
        }
    }
}
