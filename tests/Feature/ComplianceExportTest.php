<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\ComplianceRecord;
use App\Models\Program;
use App\Models\ResponsibleUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ComplianceExportTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $dean;
    protected $college1;
    protected $college2;
    protected $program1;
    protected $program2;
    protected $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->college1 = College::create([
            'name' => 'School of Computing',
            'code' => 'SOC',
        ]);

        $this->college2 = College::create([
            'name' => 'School of Business and Accountancy',
            'code' => 'SBA',
        ]);

        $this->admin = User::create([
            'name' => 'QA Admin',
            'username' => 'qaadmin',
            'usertype' => 'QA Admin',
            'email' => 'admin@hau.edu.ph',
            'password' => bcrypt('password'),
        ]);

        $this->dean = User::create([
            'name' => 'Dean Computing',
            'username' => 'dean_soc',
            'usertype' => 'Dean',
            'email' => 'dean_soc@hau.edu.ph',
            'password' => bcrypt('password'),
            'college_id' => $this->college1->college_id,
        ]);

        $this->program1 = Program::create([
            'program_code' => 'BSCS',
            'program_name' => 'Computer Science',
            'college_id' => $this->college1->college_id,
            'department' => 'CS Dept',
            'program_level' => 'Undergraduate',
            'is_accreditable' => true,
        ]);

        $this->program2 = Program::create([
            'program_code' => 'BSA',
            'program_name' => 'Accountancy',
            'college_id' => $this->college2->college_id,
            'department' => 'Acc Dept',
            'program_level' => 'Undergraduate',
            'is_accreditable' => true,
        ]);

        $this->unit = ResponsibleUnit::create([
            'name' => 'Information Technology Services',
            'code' => 'ITS',
        ]);
    }

    public function test_database_has_no_title_description_or_checklist_table()
    {
        $this->assertFalse(Schema::hasColumn('compliance_records', 'title'));
        $this->assertFalse(Schema::hasColumn('compliance_records', 'description'));
        $this->assertFalse(Schema::hasColumn('compliance_records', 'workflow_stage'));
        $this->assertFalse(Schema::hasColumn('compliance_assignments', 'workflow_stage'));
        $this->assertFalse(Schema::hasTable('recommendation_items'));
    }

    public function test_compliance_export_returns_streamed_xlsx_spreadsheet()
    {
        ComplianceRecord::create([
            'recommendation' => 'Upgrade Lab Servers with redundant power supplies',
            'status' => 'Resolution and Tracking',
            'priority' => 'High',
            'due_date' => now()->addDays(30),
            'program_id' => $this->program1->program_id,
            'accrediting_body' => 'PAASCU',
            'school' => 'School of Computing',
            'category' => 'Laboratories',
            'area' => 'Area VII',
            'responsible_unit' => 'Information Technology Services',
        ]);

        $response = $this->actingAs($this->admin)->get(route('compliance.export'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $content = $response->streamedContent();
        $this->assertNotEmpty($content);
        $this->assertStringStartsWith('PK', $content);
    }

    public function test_compliance_export_csv_excludes_title_description_and_checklist()
    {
        ComplianceRecord::create([
            'recommendation' => 'Procure 2 redundant PSUs for lab servers',
            'status' => 'Resolution and Tracking',
            'priority' => 'High',
            'due_date' => now()->addDays(30),
            'program_id' => $this->program1->program_id,
            'accrediting_body' => 'PAASCU',
            'school' => 'School of Computing',
            'category' => 'Laboratories',
            'area' => 'Area VII',
            'responsible_unit' => 'Information Technology Services',
        ]);

        $response = $this->actingAs($this->admin)->get(route('compliance.export', ['format' => 'csv']));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();
        $this->assertStringStartsWith(chr(0xEF) . chr(0xBB) . chr(0xBF), $content);
        $this->assertStringContainsString('Compliance ID', $content);
        $this->assertStringContainsString('Recommendation', $content);
        $this->assertStringContainsString('Procure 2 redundant PSUs for lab servers', $content);
        $this->assertStringContainsString('PAASCU', $content);

        // Verify removed columns are not in export
        $this->assertStringNotContainsString('Task Title', $content);
        $this->assertStringNotContainsString('Description', $content);
        $this->assertStringNotContainsString('Recommendation Checklist', $content);
        $this->assertStringNotContainsString('Checklist Progress (%)', $content);
    }

    public function test_compliance_export_orders_by_compliance_record_id_asc()
    {
        ComplianceRecord::create([
            'recommendation' => 'First Recommendation',
            'status' => 'Resolution and Tracking',
            'program_id' => $this->program1->program_id,
        ]);

        ComplianceRecord::create([
            'recommendation' => 'Second Recommendation',
            'status' => 'Accomplished',
            'program_id' => $this->program1->program_id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('compliance.export', ['format' => 'csv']));
        $content = $response->streamedContent();

        $pos1 = strpos($content, 'First Recommendation');
        $pos2 = strpos($content, 'Second Recommendation');

        $this->assertNotFalse($pos1);
        $this->assertNotFalse($pos2);
        $this->assertTrue($pos1 < $pos2);
    }

    public function test_compliance_export_filters_by_query_parameters()
    {
        ComplianceRecord::create([
            'recommendation' => 'PAASCU Recommendation 1',
            'status' => 'Accomplished',
            'accrediting_body' => 'PAASCU',
            'program_id' => $this->program1->program_id,
        ]);

        ComplianceRecord::create([
            'recommendation' => 'PACUCOA Recommendation 2',
            'status' => 'Not Accomplished',
            'accrediting_body' => 'PACUCOA',
            'program_id' => $this->program2->program_id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('compliance.export', ['body' => 'PAASCU', 'format' => 'csv']));
        $content = $response->streamedContent();

        $this->assertStringContainsString('PAASCU Recommendation 1', $content);
        $this->assertStringNotContainsString('PACUCOA Recommendation 2', $content);
    }

    public function test_dean_export_is_scoped_to_their_college()
    {
        ComplianceRecord::create([
            'recommendation' => 'Computing Faculty Recommendation',
            'status' => 'Resolution and Tracking',
            'accrediting_body' => 'PAASCU',
            'program_id' => $this->program1->program_id, // SOC
        ]);

        ComplianceRecord::create([
            'recommendation' => 'Business Curriculum Recommendation',
            'status' => 'Resolution and Tracking',
            'accrediting_body' => 'PAASCU',
            'program_id' => $this->program2->program_id, // SBA
        ]);

        $response = $this->actingAs($this->dean)->get(route('compliance.export', ['format' => 'csv']));
        $content = $response->streamedContent();

        $this->assertStringContainsString('Computing Faculty Recommendation', $content);
        $this->assertStringNotContainsString('Business Curriculum Recommendation', $content);
    }

    public function test_admin_can_download_styled_excel_import_template()
    {
        $response = $this->actingAs($this->admin)->get(route('compliance.import-template'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $binary = $response->streamedContent();
        $this->assertStringStartsWith('PK', $binary);

        $tmpPath = tempnam(sys_get_temp_dir(), 'tpl_') . '.xlsx';
        file_put_contents($tmpPath, $binary);

        try {
            $spreadsheet = IOFactory::load($tmpPath);
            $sheet       = $spreadsheet->getActiveSheet();
            $headerRow   = $sheet->rangeToArray('A1:O1')[0];

            $this->assertEquals([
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
            ], $headerRow);

            // System-generated / workflow columns must NOT be in the import template
            $this->assertNotContains('Compliance ID', $headerRow);
            $this->assertNotContains('Workflow Stage', $headerRow);
            $this->assertNotContains('Approval State', $headerRow);
            $this->assertNotContains('Rejection / Revision Reason', $headerRow);
            $this->assertNotContains('Created Date', $headerRow);
            $this->assertNotContains('Last Updated', $headerRow);
            $this->assertNotContains('Task Title', $headerRow);
            $this->assertNotContains('Description', $headerRow);

            // Verify Excel export header styling (HAU Maroon fill + bold white text)
            $headerStyle = $sheet->getStyle('A1');
            $this->assertEquals('5C0000', $headerStyle->getFill()->getStartColor()->getRGB());
            $this->assertTrue($headerStyle->getFont()->getBold());
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_full_report_export_works_without_title_description_or_checklist()
    {
        ComplianceRecord::create([
            'recommendation' => 'Full report verification recommendation',
            'status' => 'Accomplished',
            'priority' => 'Medium',
            'program_id' => $this->program1->program_id,
            'accrediting_body' => 'PAASCU',
            'school' => 'School of Computing',
            'category' => 'General',
            'area' => 'Area I',
            'responsible_unit' => 'Information Technology Services',
        ]);

        $response = $this->actingAs($this->admin)->get(route('reports.export-full'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $response->streamedContent());
    }

    public function test_admin_can_bulk_import_recommendations_from_csv()
    {
        $csvContent = implode("\n", [
            'Recommendation,Accrediting Body,School / College,Academic Program(s),Area / Standard,Category,Unit or Department,Priority,Status,Due Date',
            '"Establish annual research mentoring for junior faculty.",PAASCU,SOC,BSCS,Area II: Faculty,Accreditor Recommendation,ITS,High,Resolution and Tracking,2026-12-31',
            '"Upgrade laboratory emergency eyewash stations.",PTC,SBA,BSA,Area VI: Facilities,Resurvey Feedback,ITS,Critical,Accomplished,2026-10-15',
        ]);

        $file = UploadedFile::fake()->createWithContent('recommendations.csv', $csvContent);

        $response = $this->actingAs($this->admin)->post(route('compliance.import'), [
            'csv_file' => $file,
        ]);

        $response->assertRedirect(route('compliance.index'));
        $response->assertSessionHas('success');

        $this->assertEquals(2, ComplianceRecord::count());

        $first = ComplianceRecord::where('recommendation', 'Establish annual research mentoring for junior faculty.')->first();
        $this->assertNotNull($first);
        $this->assertEquals('PAASCU', $first->accrediting_body);
        $this->assertEquals('School of Computing', $first->school);
        $this->assertEquals($this->program1->program_id, $first->program_id);
        $this->assertEquals($this->unit->responsible_unit_id, $first->responsible_unit_id);
        $this->assertEquals('High', $first->priority);
        $this->assertEquals('Resolution and Tracking', $first->status);
        $this->assertTrue($first->assignments()->exists());

        $second = ComplianceRecord::where('recommendation', 'Upgrade laboratory emergency eyewash stations.')->first();
        $this->assertNotNull($second);
        $this->assertEquals('PTC', $second->accrediting_body);
        $this->assertEquals('School of Business and Accountancy', $second->school);
        $this->assertEquals('Accomplished', $second->status);
    }

    public function test_admin_can_bulk_import_recommendations_from_excel_xlsx_with_commas_in_area()
    {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            [
                'Recommendation',
                'Status',
                'Priority',
                'Accrediting Body',
                'School / College',
                'Academic Program(s)',
                'Area / Criterion / Principle',
                'Category',
                'Unit or Department',
                'Due Date',
            ],
            [
                'Align strategic plan milestones with IACBE annual reporting cycle.',
                'Resolution and Tracking',
                'High',
                'IACBE',
                'SBA',
                'BSA',
                'Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior',
                'Accreditor Recommendation',
                'ITS',
                '2026-11-30',
            ],
            [
                'Modernize QA documentation workflows across academic units.',
                'Accomplished',
                'Medium',
                'PAASCU',
                'SOC',
                'BSCS',
                'Area 3: Resource Management (Human, Financial, and Learning/Physical/IT Resources)',
                'Internal Quality Audit',
                'ITS',
                '2026-10-15',
            ],
        ], null, 'A1');

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'imp_') . '.xlsx';
        $writer  = new Xlsx($spreadsheet);
        $writer->save($tmpXlsx);

        try {
            $uploaded = new UploadedFile(
                $tmpXlsx,
                'recommendations.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $response = $this->actingAs($this->admin)->post(route('compliance.import'), [
                'csv_file' => $uploaded,
            ]);

            $response->assertRedirect(route('compliance.index'));
            $response->assertSessionHas('success');

            $this->assertEquals(2, ComplianceRecord::count());

            $iacbe = ComplianceRecord::where('accrediting_body', 'IACBE')->first();
            $this->assertNotNull($iacbe);
            $this->assertEquals('Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior', $iacbe->area);

            $paascu = ComplianceRecord::where('accrediting_body', 'PAASCU')->first();
            $this->assertNotNull($paascu);
            $this->assertEquals('Area 3: Resource Management (Human, Financial, and Learning/Physical/IT Resources)', $paascu->area);
        } finally {
            @unlink($tmpXlsx);
        }
    }

    public function test_csv_import_rejects_invalid_rows_atomically()
    {
        $csvContent = implode("\n", [
            'Recommendation,Accrediting Body,Priority,Status',
            '"Valid recommendation row",PAASCU,High,Resolution and Tracking',
            '"",PAASCU,InvalidPriority,Resolution and Tracking',
        ]);

        $file = UploadedFile::fake()->createWithContent('bad_import.csv', $csvContent);

        $response = $this->actingAs($this->admin)->post(route('compliance.import'), [
            'csv_file' => $file,
        ]);

        $response->assertRedirect(route('compliance.index'));
        $response->assertSessionHas('import_errors');
        $this->assertEquals(0, ComplianceRecord::count());
    }

    public function test_non_admin_cannot_import_csv()
    {
        $file = UploadedFile::fake()->createWithContent('recs.csv', "Recommendation,Accrediting Body\n\"Test rec\",PAASCU");

        $response = $this->actingAs($this->dean)->post(route('compliance.import'), [
            'csv_file' => $file,
        ]);

        $response->assertStatus(403);
        $this->assertEquals(0, ComplianceRecord::count());
    }
}
