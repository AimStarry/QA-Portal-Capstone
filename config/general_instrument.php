<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Provisional General Instrument (Institutional Umbrella Areas)
    |--------------------------------------------------------------------------
    | Central mapping grouping accrediting-body-specific Areas, Criteria,
    | Standard Areas, and Accreditation Principles under uniform institutional
    | domains for cross-body analytics and reporting.
    */
    'domains' => [
        'Governance, Leadership & Administration',
        'Quality Assurance & Continuous Improvement',
        'Curriculum, Instruction & Assessment',
        'Faculty & Academic Staff',
        'Student Services & Support',
        'Research & Scholarly Activity',
        'External Relations & Community Engagement',
        'Resources, Facilities & Learning Environment',
        'Outcomes, Results & Employability',
    ],

    'area_mappings' => [
        'PAASCU' => [
            'Area 1: Leadership and Governance' => 'Governance, Leadership & Administration',
            'Area 2: Quality Assurance (QA Systems)' => 'Quality Assurance & Continuous Improvement',
            'Area 3: Resource Management (Human, Financial, and Learning/Physical/IT Resources)' => 'Resources, Facilities & Learning Environment',
            'Area 4: Teaching-Learning (Curricular Programs, Teaching-Learning Methods, Assessment)' => 'Curriculum, Instruction & Assessment',
            'Area 5: Student Services' => 'Student Services & Support',
            'Area 6: External Relations (Networks/Linkages and Community Engagement)' => 'External Relations & Community Engagement',
            'Area 7: Research' => 'Research & Scholarly Activity',
            'Area 8: Results (Educational, Community Engagement, Research, and Financial/Competitiveness Results)' => 'Outcomes, Results & Employability',
        ],
        'PACUCOA' => [
            'Area 1: Philosophy and Objectives' => 'Governance, Leadership & Administration',
            'Area 2: Faculty' => 'Faculty & Academic Staff',
            'Area 3: Instruction' => 'Curriculum, Instruction & Assessment',
            'Area 4: Laboratories' => 'Resources, Facilities & Learning Environment',
            'Area 5: Employability' => 'Outcomes, Results & Employability',
            'Area 6: Research' => 'Research & Scholarly Activity',
            'Area 7: Library' => 'Resources, Facilities & Learning Environment',
            'Area 8: Student Services' => 'Student Services & Support',
            'Area 9: Social Orientation and Community Involvement' => 'External Relations & Community Engagement',
            'Area 10: Physical Plant and Facilities' => 'Resources, Facilities & Learning Environment',
            'Area 11: Organization and Administration' => 'Governance, Leadership & Administration',
        ],
        'AUN-QA' => [
            'Criterion 1.0: Expected Learning Outcomes' => 'Curriculum, Instruction & Assessment',
            'Criterion 2.0: Programme Structure and Content' => 'Curriculum, Instruction & Assessment',
            'Criterion 3.0: Teaching and Learning Approach' => 'Curriculum, Instruction & Assessment',
            'Criterion 4.0: Student Assessment' => 'Curriculum, Instruction & Assessment',
            'Criterion 5.0: Academic Staff' => 'Faculty & Academic Staff',
            'Criterion 6.0: Student Support Services' => 'Student Services & Support',
            'Criterion 7.0: Facilities and Infrastructure' => 'Resources, Facilities & Learning Environment',
            'Criterion 8.0: Output and Outcomes' => 'Outcomes, Results & Employability',
        ],
        'ACPHA' => [
            'Standard Area I: Mission' => 'Governance, Leadership & Administration',
            'Standard Area II: Administration and Governance' => 'Governance, Leadership & Administration',
            'Standard Area III: Planning' => 'Governance, Leadership & Administration',
            'Standard Area IV: Curriculum' => 'Curriculum, Instruction & Assessment',
            'Standard Area V: Assurance of Student Learning' => 'Curriculum, Instruction & Assessment',
            'Standard Area VI: Instructional Resources' => 'Resources, Facilities & Learning Environment',
            'Standard Area VII: Student Support Services' => 'Student Services & Support',
            'Standard Area VIII: Physical and Learning Resources' => 'Resources, Facilities & Learning Environment',
            'Standard Area IX: Financial Resources' => 'Resources, Facilities & Learning Environment',
        ],
        'IACBE' => [
            'Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior' => 'Governance, Leadership & Administration',
            'Principle 2: Quality Assessment and Advancement' => 'Quality Assurance & Continuous Improvement',
            'Principle 3: Strategic Planning' => 'Governance, Leadership & Administration',
            'Principle 4: Business Curricula and Learning Opportunities' => 'Curriculum, Instruction & Assessment',
            'Principle 5: Business Faculty Characteristics, Activities, and Processes' => 'Faculty & Academic Staff',
            'Principle 6: Policies, Procedures, and Processes' => 'Governance, Leadership & Administration',
            'Principle 7: Resources Supporting Business Programs' => 'Resources, Facilities & Learning Environment',
            'Principle 8: External Relationships' => 'External Relations & Community Engagement',
            'Principle 9: Innovation in Business Education' => 'Quality Assurance & Continuous Improvement',
        ],
        'CHED' => [
            'Criterion 1: Instructional Quality' => 'Curriculum, Instruction & Assessment',
            'Criterion 2: Research and Publications' => 'Research & Scholarly Activity',
            'Criterion 3: Extension and Linkages' => 'External Relations & Community Engagement',
            'Criterion 4: Institutional Qualifications' => 'Faculty & Academic Staff',
        ],
        'PTC' => [
            'Criterion 1: Program Educational Objectives' => 'Governance, Leadership & Administration',
            'Criterion 2: Student Outcomes' => 'Curriculum, Instruction & Assessment',
            'Criterion 3: Students' => 'Student Services & Support',
            'Criterion 4: Faculty and Support Staff' => 'Faculty & Academic Staff',
            'Criterion 5: Curriculum' => 'Curriculum, Instruction & Assessment',
            'Criterion 6: Facilities and Learning Environment' => 'Resources, Facilities & Learning Environment',
            'Criterion 7: Support and Financial Resources' => 'Resources, Facilities & Learning Environment',
            'Criterion 8: Continuous Quality Improvement' => 'Quality Assurance & Continuous Improvement',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fallback Keyword Rules
    |--------------------------------------------------------------------------
    | Used only when an imported or legacy area string does not exactly match
    | an entry in area_mappings above.
    */
    'keyword_rules' => [
        'Governance, Leadership & Administration' => ['governance', 'leadership', 'administration', 'philosophy', 'mission', 'vision', 'objective', 'planning', 'integrity', 'policy', 'policies'],
        'Quality Assurance & Continuous Improvement' => ['quality assurance', 'qa system', 'quality assessment', 'continuous quality', 'continuous improvement', 'innovation'],
        'Curriculum, Instruction & Assessment' => ['curriculum', 'curricula', 'instruction', 'teaching', 'learning outcome', 'student assessment', 'assurance of student learning', 'student outcomes', 'programme structure'],
        'Faculty & Academic Staff' => ['faculty', 'academic staff', 'institutional qualifications'],
        'Student Services & Support' => ['student service', 'student personnel', 'student support', 'students'],
        'Research & Scholarly Activity' => ['research', 'publication'],
        'External Relations & Community Engagement' => ['external relation', 'external relationship', 'community', 'extension', 'linkage', 'social orientation'],
        'Resources, Facilities & Learning Environment' => ['resource management', 'resources', 'financial', 'facilit', 'laborator', 'library', 'physical plant', 'infrastructure', 'learning environment'],
        'Outcomes, Results & Employability' => ['result', 'employability', 'output and outcomes', 'output'],
    ],
];
