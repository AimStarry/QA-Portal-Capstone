<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AccreditingBody;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccreditingBodyAreasTest extends TestCase
{
    use RefreshDatabase;

    protected $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'usertype' => 'QA Admin',
            'username' => 'qa_admin_test',
        ]);
    }

    public function test_admin_can_create_accrediting_body_with_areas()
    {
        $response = $this->actingAs($this->admin)->post(route('accrediting-bodies.store'), [
            'name' => 'Western Association of Schools and Colleges',
            'code' => 'WASC',
            'type' => 'International',
            'description' => 'WASC description',
            'areas' => [
                'Standard 1: Defining Institutional Purposes',
                'Standard 2: Achieving Educational Objectives',
                'Standard 3: Developing and Applying Resources',
            ],
        ]);

        $response->assertRedirect();
        
        $body = AccreditingBody::where('code', 'WASC')->first();
        $this->assertNotNull($body);
        $this->assertEquals('WASC', $body->code);
        $this->assertCount(3, $body->areas);
        $this->assertEquals('Standard 1: Defining Institutional Purposes', $body->areas[0]);
    }

    public function test_empty_areas_are_filtered_when_creating_accrediting_body()
    {
        $response = $this->actingAs($this->admin)->post(route('accrediting-bodies.store'), [
            'name' => 'Accrediting Association of Chartered Colleges and Universities of the Philippines',
            'code' => 'AACCUP',
            'type' => 'Local',
            'description' => 'AACCUP description',
            'areas' => [
                'Area I: Philosophy and Objectives',
                '   ', // empty string
                'Area II: Faculty',
                null,
            ],
        ]);

        $response->assertRedirect();
        
        $body = AccreditingBody::where('code', 'AACCUP')->first();
        $this->assertNotNull($body);
        $this->assertCount(2, $body->areas);
        $this->assertEquals('Area I: Philosophy and Objectives', $body->areas[0]);
        $this->assertEquals('Area II: Faculty', $body->areas[1]);
    }

    public function test_migration_seeds_updated_areas_criteria_and_principles_for_all_bodies()
    {
        $pacucoa = AccreditingBody::where('code', 'PACUCOA')->first();
        $this->assertNotNull($pacucoa);
        $this->assertCount(11, $pacucoa->areas);
        $this->assertEquals('Area 1: Philosophy and Objectives', $pacucoa->areas[0]);
        $this->assertEquals('Area 5: Employability', $pacucoa->areas[4]);
        $this->assertEquals('Area 11: Organization and Administration', $pacucoa->areas[10]);

        $aunqa = AccreditingBody::where('code', 'AUN-QA')->first();
        $this->assertNotNull($aunqa);
        $this->assertCount(8, $aunqa->areas);
        $this->assertEquals('Criterion 1.0: Expected Learning Outcomes', $aunqa->areas[0]);
        $this->assertEquals('Criterion 8.0: Output and Outcomes', $aunqa->areas[7]);

        $paascu = AccreditingBody::where('code', 'PAASCU')->first();
        $this->assertNotNull($paascu);
        $this->assertCount(8, $paascu->areas);
        $this->assertEquals('Area 1: Leadership and Governance', $paascu->areas[0]);
        $this->assertEquals('Area 8: Results (Educational, Community Engagement, Research, and Financial/Competitiveness Results)', $paascu->areas[7]);

        $acpha = AccreditingBody::where('code', 'ACPHA')->first();
        $this->assertNotNull($acpha);
        $this->assertCount(9, $acpha->areas);
        $this->assertEquals('Standard Area I: Mission', $acpha->areas[0]);
        $this->assertEquals('Standard Area IX: Financial Resources', $acpha->areas[8]);

        $iacbe = AccreditingBody::where('code', 'IACBE')->first();
        $this->assertNotNull($iacbe);
        $this->assertCount(9, $iacbe->areas);
        $this->assertEquals('Principle 1: Commitment to Integrity, Responsibility, and Ethical Behavior', $iacbe->areas[0]);
        $this->assertEquals('Principle 9: Innovation in Business Education', $iacbe->areas[8]);
    }
}
