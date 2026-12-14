<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\ComplianceRecord;
use App\Models\Program;
use App\Models\ResponsibleUnit;
use App\Models\User;
use App\Services\GeneralInstrumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GeneralInstrumentTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;
    protected $program1;
    protected $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $college = College::create([
            'name' => 'School of Computing',
            'code' => 'SOC',
        ]);

        $this->program1 = Program::create([
            'college_id'      => $college->college_id,
            'program_code'    => 'BSCS',
            'program_name'    => 'BS Computer Science',
            'department'      => 'Computer Science',
            'program_level'   => 'Undergraduate',
            'is_accreditable' => true,
        ]);

        $this->unit = ResponsibleUnit::create([
            'name' => 'Quality Assurance Office',
            'code' => 'QAO',
        ]);

        $this->admin = User::factory()->create([
            'usertype' => 'QA Admin',
            'username' => 'qa_admin_gi',
            'email'    => 'qa_admin_gi@hau.edu.ph',
        ]);
    }

    public function test_compliance_records_table_has_general_area_column()
    {
        $this->assertTrue(Schema::hasColumn('compliance_records', 'general_area'));
    }

    public function test_every_seeded_area_of_five_primary_bodies_maps_to_approved_general_instrument_domains()
    {
        $mappings = GeneralInstrumentService::areaMappings();
        $domains  = GeneralInstrumentService::domains();

        $this->assertCount(13, $domains);

        foreach (['PAASCU', 'PACUCOA', 'AUN-QA', 'ACPHA', 'IACBE'] as $body) {
            $this->assertArrayHasKey($body, $mappings);
            foreach ($mappings[$body] as $specificArea => $mappedValue) {
                $expectedDomains = is_array($mappedValue) ? $mappedValue : [$mappedValue];
                foreach ($expectedDomains as $generalDomain) {
                    $this->assertContains($generalDomain, $domains, "Unregistered domain {$generalDomain} for {$body} -> {$specificArea}");
                }
                $this->assertEquals(
                    implode('; ', $expectedDomains),
                    GeneralInstrumentService::resolveForAreas($body, $specificArea)
                );
            }
        }
    }

    public function test_storing_compliance_record_auto_assigns_general_area_and_supports_override()
    {
        $this->actingAs($this->admin)->post('/compliance', [
            'status'               => 'Resolution and Tracking',
            'accrediting_body'     => 'AUN-QA',
            'school'               => 'School of Computing',
            'program_ids'          => [$this->program1->program_id],
            'responsible_unit_ids' => [$this->unit->responsible_unit_id],
            'categories'           => ['Accreditor Recommendation'],
            'areas'                => ['Criterion 2.0: Programme Structure and Content'],
            'recommendations'      => ['Align syllabus CLOs to AUN-QA PO mapping'],
        ])->assertRedirect('/compliance');

        $autoRecord = ComplianceRecord::where('recommendation', 'Align syllabus CLOs to AUN-QA PO mapping')->first();
        $this->assertNotNull($autoRecord);
        $this->assertEquals('Curriculum and Academic Program Management', $autoRecord->general_area);

        // Manual override takes precedence when explicitly supplied
        $this->actingAs($this->admin)->post('/compliance', [
            'status'               => 'Accomplished',
            'accrediting_body'     => 'PAASCU',
            'school'               => 'School of Computing',
            'program_ids'          => [$this->program1->program_id],
            'responsible_unit_ids' => [$this->unit->responsible_unit_id],
            'categories'           => ['Internal Quality Audit'],
            'areas'                => ['Area 1: Leadership and Governance'],
            'general_area'         => 'Quality Assurance and Continuous Improvement',
            'recommendations'      => ['Establish governance QA review committee'],
        ])->assertRedirect('/compliance');

        $overrideRecord = ComplianceRecord::where('recommendation', 'Establish governance QA review committee')->first();
        $this->assertNotNull($overrideRecord);
        $this->assertEquals('Quality Assurance and Continuous Improvement', $overrideRecord->general_area);
    }

    public function test_bulk_import_auto_populates_general_area_and_cross_body_summary_aggregates_stats()
    {
        $csvContent = implode("\n", [
            'Recommendation,Accrediting Body,School / College,Academic Program(s),Area / Criterion / Principle,Category,Unit or Department,Priority,Status',
            '"Review academic governance charter.",PAASCU,SOC,BSCS,Area 1: Leadership and Governance,Accreditor Recommendation,QAO,High,Accomplished',
            '"Document institutional integrity policies.",IACBE,SOC,BSCS,"Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior",Accreditor Recommendation,QAO,Medium,Resolution and Tracking',
        ]);

        $file = UploadedFile::fake()->createWithContent('gi_import.csv', $csvContent);

        $this->actingAs($this->admin)->post(route('compliance.import'), [
            'csv_file' => $file,
        ])->assertRedirect(route('compliance.index'));

        $records = ComplianceRecord::all();
        $this->assertCount(2, $records);
        foreach ($records as $rec) {
            $this->assertEquals('Leadership, Governance, and Administration', $rec->general_area);
        }

        $summary = GeneralInstrumentService::buildSummary($records);
        $gov     = $summary->firstWhere('domain', 'Leadership, Governance, and Administration');

        $this->assertNotNull($gov);
        $this->assertEquals(2, $gov->total);
        $this->assertEquals(1, $gov->accomplished);
        $this->assertEquals(50, $gov->rate);
        $this->assertEqualsCanonicalizing(['PAASCU', 'IACBE'], $gov->bodies);
    }

    public function test_export_filters_by_general_area_and_includes_general_instrument_column()
    {
        ComplianceRecord::create([
            'recommendation'   => 'Governance policy update',
            'status'           => 'Accomplished',
            'accrediting_body' => 'PAASCU',
            'area'             => 'Area 1: Leadership and Governance',
            'general_area'     => 'Leadership, Governance, and Administration',
            'program_id'       => $this->program1->program_id,
        ]);

        ComplianceRecord::create([
            'recommendation'   => 'Student handbook update',
            'status'           => 'Resolution and Tracking',
            'accrediting_body' => 'AUN-QA',
            'area'             => 'Criterion 6.0: Student Support Services',
            'general_area'     => 'Student Development and Support Services',
            'program_id'       => $this->program1->program_id,
        ]);

        $response = $this->actingAs($this->admin)->get(route('compliance.export', [
            'format'       => 'csv',
            'general_area' => 'Leadership, Governance, and Administration',
        ]));

        $response->assertStatus(200);
        $csv = $response->streamedContent();

        $this->assertStringContainsString('General Instrument', $csv);
        $this->assertStringContainsString('Governance policy update', $csv);
        $this->assertStringNotContainsString('Student handbook update', $csv);
    }

    public function test_dashboard_and_compliance_index_render_general_instrument_views()
    {
        ComplianceRecord::create([
            'recommendation'   => 'Update curriculum outcomes map',
            'status'           => 'Accomplished',
            'accrediting_body' => 'AUN-QA',
            'area'             => 'Criterion 2.0: Programme Structure and Content',
            'general_area'     => 'Curriculum and Academic Program Management',
            'program_id'       => $this->program1->program_id,
        ]);

        $this->actingAs($this->admin)->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('General Instrument Overview')
            ->assertSee('Curriculum and Academic Program Management', false);

        $this->actingAs($this->admin)->get(route('compliance.index'))
            ->assertStatus(200)
            ->assertSee('General Instrument (Umbrella)');
    }

    public function test_mock_data_seeder_populates_all_bodies_statuses_and_general_domains()
    {
        $this->seed(\Database\Seeders\MockDataSeeder::class);
        $firstComplianceCount = ComplianceRecord::count();

        // Running the seeder again should remain idempotent (no duplicate compliance records)
        $this->seed(\Database\Seeders\MockDataSeeder::class);
        $this->assertSame($firstComplianceCount, ComplianceRecord::count());
        $this->assertGreaterThanOrEqual(17, $firstComplianceCount);

        $seededBodies = ComplianceRecord::distinct()->pluck('accrediting_body')->all();
        foreach (['PAASCU', 'PACUCOA', 'AUN-QA', 'ACPHA', 'IACBE', 'CHED', 'PTC'] as $body) {
            $this->assertContains($body, $seededBodies);
        }

        $seededStatuses = ComplianceRecord::distinct()->pluck('status')->all();
        foreach (['Resolution and Tracking', 'Pending Approval', 'Accomplished', 'Not Accomplished'] as $status) {
            $this->assertContains($status, $seededStatuses);
        }

        $rawDomains = ComplianceRecord::distinct()->pluck('general_area')->filter()->all();
        $seededDomains = [];
        foreach ($rawDomains as $raw) {
            foreach (array_map('trim', preg_split('/[;]+/', $raw)) as $part) {
                if ($part !== '' && !in_array($part, $seededDomains, true)) {
                    $seededDomains[] = $part;
                }
            }
        }

        foreach (GeneralInstrumentService::domains() as $domain) {
            $this->assertContains($domain, $seededDomains);
        }
    }
}