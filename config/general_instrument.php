<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Approved General Instrument (Master Accreditation Classification List)
    |--------------------------------------------------------------------------
    | Central mapping grouping accrediting-body-specific Areas, Criteria,
    | Standard Areas, and Accreditation Principles under HAU's 13 approved
    | institutional umbrella categories for cross-body analytics and reporting.
    */
    'domains' => [
        'Institutional Identity and Strategic Direction',
        'Leadership, Governance, and Administration',
        'Quality Assurance and Continuous Improvement',
        'Academic Personnel and Faculty Development',
        'Curriculum and Academic Program Management',
        'Teaching, Learning, and Assessment',
        'Student Development and Support Services',
        'Learning Resources and Educational Facilities',
        'Physical Infrastructure and Institutional Facilities',
        'Research, Innovation, and Knowledge Development',
        'External Relations and Community Engagement',
        'Institutional Performance and Outcomes',
        'Financial Management and Institutional Sustainability',
    ],

    'area_mappings' => [
        'PAASCU' => [
            'Area 1: Leadership and Governance' => 'Leadership, Governance, and Administration',
            'Area 2: Quality Assurance (QA Systems)' => 'Quality Assurance and Continuous Improvement',
            'Area 3: Resource Management (Human, Financial, and Learning/Physical/IT Resources)' => [
                'Academic Personnel and Faculty Development',
                'Learning Resources and Educational Facilities',
                'Physical Infrastructure and Institutional Facilities',
                'Financial Management and Institutional Sustainability',
            ],
            'Area 3: Resource Management (Human Resources component)' => 'Academic Personnel and Faculty Development',
            'Area 3: Resource Management (Learning and IT Resources components)' => 'Learning Resources and Educational Facilities',
            'Area 3: Resource Management (Physical Resources component)' => 'Physical Infrastructure and Institutional Facilities',
            'Area 3: Resource Management (Financial Resources component)' => 'Financial Management and Institutional Sustainability',
            'Area 4: Teaching-Learning (Curricular Programs, Teaching-Learning Methods, Assessment)' => [
                'Curriculum and Academic Program Management',
                'Teaching, Learning, and Assessment',
            ],
            'Area 4: Teaching-Learning (Curricular Programs component)' => 'Curriculum and Academic Program Management',
            'Area 4: Teaching-Learning (Teaching-Learning Methods and Assessment components)' => 'Teaching, Learning, and Assessment',
            'Area 5: Student Services' => 'Student Development and Support Services',
            'Area 6: External Relations (Networks/Linkages and Community Engagement)' => 'External Relations and Community Engagement',
            'Area 7: Research' => 'Research, Innovation, and Knowledge Development',
            'Area 8: Results (Educational, Community Engagement, Research, and Financial/Competitiveness Results)' => 'Institutional Performance and Outcomes',
        ],
        'PACUCOA' => [
            'Area 1: Philosophy and Objectives' => 'Institutional Identity and Strategic Direction',
            'Area 2: Faculty' => 'Academic Personnel and Faculty Development',
            'Area 3: Instruction' => 'Teaching, Learning, and Assessment',
            'Area 4: Laboratories' => 'Learning Resources and Educational Facilities',
            'Area 5: Employability' => 'Institutional Performance and Outcomes',
            'Area 6: Research' => 'Research, Innovation, and Knowledge Development',
            'Area 7: Library' => 'Learning Resources and Educational Facilities',
            'Area 8: Student Services' => 'Student Development and Support Services',
            'Area 9: Social Orientation and Community Involvement' => 'External Relations and Community Engagement',
            'Area 10: Physical Plant and Facilities' => 'Physical Infrastructure and Institutional Facilities',
            'Area 11: Organization and Administration' => 'Leadership, Governance, and Administration',
        ],
        'AUN-QA' => [
            'Criterion 1.0: Expected Learning Outcomes' => 'Curriculum and Academic Program Management',
            'Criterion 2.0: Programme Structure and Content' => 'Curriculum and Academic Program Management',
            'Criterion 3.0: Teaching and Learning Approach' => 'Teaching, Learning, and Assessment',
            'Criterion 4.0: Student Assessment' => 'Teaching, Learning, and Assessment',
            'Criterion 5.0: Academic Staff' => 'Academic Personnel and Faculty Development',
            'Criterion 6.0: Student Support Services' => 'Student Development and Support Services',
            'Criterion 7.0: Facilities and Infrastructure' => 'Physical Infrastructure and Institutional Facilities',
            'Criterion 8.0: Output and Outcomes' => 'Institutional Performance and Outcomes',
        ],
        'ACPHA' => [
            'Standard Area I: Mission' => 'Institutional Identity and Strategic Direction',
            'Standard Area II: Administration and Governance' => 'Leadership, Governance, and Administration',
            'Standard Area III: Planning' => 'Institutional Identity and Strategic Direction',
            'Standard Area IV: Curriculum' => 'Curriculum and Academic Program Management',
            'Standard Area V: Assurance of Student Learning' => 'Teaching, Learning, and Assessment',
            'Standard Area VI: Instructional Resources' => 'Learning Resources and Educational Facilities',
            'Standard Area VII: Student Support Services' => 'Student Development and Support Services',
            'Standard Area VIII: Physical and Learning Resources' => [
                'Learning Resources and Educational Facilities',
                'Physical Infrastructure and Institutional Facilities',
            ],
            'Standard Area IX: Financial Resources' => 'Financial Management and Institutional Sustainability',
        ],
        'IACBE' => [
            'Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior' => 'Leadership, Governance, and Administration',
            'Principle 2: Quality Assessment and Advancement' => 'Quality Assurance and Continuous Improvement',
            'Principle 3: Strategic Planning' => 'Institutional Identity and Strategic Direction',
            'Principle 4: Business Curricula and Learning Opportunities' => 'Curriculum and Academic Program Management',
            'Principle 5: Business Faculty Characteristics, Activities, and Processes' => 'Academic Personnel and Faculty Development',
            'Principle 6: Policies, Procedures, and Processes' => 'Leadership, Governance, and Administration',
            'Principle 7: Resources Supporting Business Programs' => [
                'Learning Resources and Educational Facilities',
                'Financial Management and Institutional Sustainability',
            ],
            'Principle 7: Resources Supporting Business Programs (Financial Resources component)' => 'Financial Management and Institutional Sustainability',
            'Principle 8: External Relationships' => 'External Relations and Community Engagement',
            'Principle 9: Innovation in Business Education' => 'Curriculum and Academic Program Management',
        ],
        'CHED' => [
            'Criterion 1: Instructional Quality' => 'Teaching, Learning, and Assessment',
            'Criterion 2: Research and Publications' => 'Research, Innovation, and Knowledge Development',
            'Criterion 3: Extension and Linkages' => 'External Relations and Community Engagement',
            'Criterion 4: Institutional Qualifications' => 'Academic Personnel and Faculty Development',
        ],
        'PTC' => [
            'Criterion 1: Program Educational Objectives' => 'Institutional Identity and Strategic Direction',
            'Criterion 2: Student Outcomes' => 'Institutional Performance and Outcomes',
            'Criterion 3: Students' => 'Student Development and Support Services',
            'Criterion 4: Faculty and Support Staff' => 'Academic Personnel and Faculty Development',
            'Criterion 5: Curriculum' => 'Curriculum and Academic Program Management',
            'Criterion 6: Facilities and Learning Environment' => 'Physical Infrastructure and Institutional Facilities',
            'Criterion 7: Support and Financial Resources' => 'Financial Management and Institutional Sustainability',
            'Criterion 8: Continuous Quality Improvement' => 'Quality Assurance and Continuous Improvement',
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
        'Institutional Identity and Strategic Direction' => ['philosophy', 'mission', 'vision', 'objective', 'strategic planning', 'planning'],
        'Leadership, Governance, and Administration' => ['governance', 'leadership', 'administration', 'integrity', 'policy', 'policies'],
        'Quality Assurance and Continuous Improvement' => ['quality assurance', 'qa system', 'quality assessment', 'continuous quality', 'continuous improvement'],
        'Academic Personnel and Faculty Development' => ['faculty', 'academic staff', 'human resource', 'institutional qualifications'],
        'Curriculum and Academic Program Management' => ['curriculum', 'curricula', 'programme structure', 'innovation in business'],
        'Teaching, Learning, and Assessment' => ['instruction', 'teaching', 'learning approach', 'student assessment', 'assurance of student learning', 'learning outcome'],
        'Student Development and Support Services' => ['student service', 'student personnel', 'student support', 'students'],
        'Learning Resources and Educational Facilities' => ['laborator', 'library', 'instructional resource', 'learning resource', 'it resource'],
        'Physical Infrastructure and Institutional Facilities' => ['physical plant', 'physical resource', 'infrastructure', 'facilit', 'learning environment'],
        'Research, Innovation, and Knowledge Development' => ['research', 'publication'],
        'External Relations and Community Engagement' => ['external relation', 'external relationship', 'community', 'extension', 'linkage', 'social orientation'],
        'Institutional Performance and Outcomes' => ['result', 'employability', 'output and outcomes', 'student outcomes', 'output'],
        'Financial Management and Institutional Sustainability' => ['financial', 'budget', 'sustainability'],
    ],
];