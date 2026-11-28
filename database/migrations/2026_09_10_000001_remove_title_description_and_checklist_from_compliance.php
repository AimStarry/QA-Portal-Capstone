<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Migrate any existing recommendation_items into separate compliance_records before dropping checklist
        if (Schema::hasTable('recommendation_items') && Schema::hasTable('compliance_records')) {
            $hasTitleCol       = Schema::hasColumn('compliance_records', 'title');
            $hasDescriptionCol = Schema::hasColumn('compliance_records', 'description');
            $records           = DB::table('compliance_records')->get();

            foreach ($records as $record) {
                $items = DB::table('recommendation_items')
                    ->where('compliance_record_id', $record->compliance_record_id)
                    ->orderBy('recommendation_item_id')
                    ->get();

                if ($items->isNotEmpty()) {
                    $firstItem = $items->first();

                    // Update the primary compliance record with the first checklist item's text
                    $updateData = [
                        'recommendation' => $firstItem->text,
                    ];
                    if (empty($record->document_link) && !empty($firstItem->evidence_link)) {
                        $updateData['document_link'] = $firstItem->evidence_link;
                    }
                    DB::table('compliance_records')
                        ->where('compliance_record_id', $record->compliance_record_id)
                        ->update($updateData);

                    // Copy assignments template for split items
                    $assignments = Schema::hasTable('compliance_assignments')
                        ? DB::table('compliance_assignments')
                            ->where('compliance_record_id', $record->compliance_record_id)
                            ->get()
                        : collect();

                    // Split remaining checklist items into separate compliance_records
                    foreach ($items->slice(1) as $extraItem) {
                        $newStatus = $extraItem->is_completed ? 'Compliant' : ($record->status ?? 'Pending');
                        $newStage  = $extraItem->is_completed ? 'compliant' : ($record->workflow_stage ?? 'recommendation_created');

                        $insertPayload = [
                            'program_id'            => $record->program_id,
                            'status'                => $newStatus,
                            'priority'              => $record->priority ?? 'Medium',
                            'due_date'              => $record->due_date,
                            'responsible_unit'      => $record->responsible_unit,
                            'responsible_unit_id'   => $record->responsible_unit_id ?? null,
                            'contact_person'        => $record->contact_person,
                            'contact_email'         => $record->contact_email,
                            'document_link'         => $extraItem->evidence_link ?: $record->document_link,
                            'pending_status'        => null,
                            'pending_document_link' => null,
                            'approval_state'        => 'None',
                            'rejection_reason'      => $extraItem->admin_remarks ?? null,
                            'accrediting_body'      => $record->accrediting_body,
                            'school'                => $record->school,
                            'recommendation'        => $extraItem->text,
                            'category'              => $record->category,
                            'area'                  => $record->area,
                            'action_plan'           => $record->action_plan,
                            'visit_date'            => $record->visit_date,
                            'workflow_stage'        => $newStage,
                            'created_at'            => $extraItem->created_at ?? $record->created_at,
                            'updated_at'            => $extraItem->updated_at ?? $record->updated_at,
                        ];

                        if ($hasTitleCol) {
                            $insertPayload['title'] = $record->title ?? '';
                        }
                        if ($hasDescriptionCol) {
                            $insertPayload['description'] = $record->description ?? null;
                        }

                        $newId = DB::table('compliance_records')->insertGetId($insertPayload);

                        foreach ($assignments as $ass) {
                            DB::table('compliance_assignments')->insert([
                                'compliance_record_id'  => $newId,
                                'program_id'            => $ass->program_id,
                                'responsible_unit_id'   => $ass->responsible_unit_id,
                                'school_name'           => $ass->school_name,
                                'status'                => $newStatus,
                                'approval_state'        => 'None',
                                'document_link'         => $extraItem->evidence_link ?: $ass->document_link,
                                'pending_document_link' => null,
                                'action_plan'           => $ass->action_plan,
                                'rejection_reason'      => null,
                                'workflow_stage'        => $newStage,
                                'created_at'            => now(),
                                'updated_at'            => now(),
                            ]);
                        }
                    }
                } elseif (empty(trim((string) ($record->recommendation ?? '')))) {
                    // Fallback: copy title/description into recommendation if recommendation was empty
                    $parts = array_filter([
                        trim((string) ($record->title ?? '')),
                        trim((string) ($record->description ?? '')),
                    ]);
                    if (!empty($parts)) {
                        DB::table('compliance_records')
                            ->where('compliance_record_id', $record->compliance_record_id)
                            ->update(['recommendation' => implode(' — ', $parts)]);
                    }
                }
            }
        }

        // 2. Drop recommendation_items table (checklist removed)
        Schema::dropIfExists('recommendation_items');

        // 3. Drop title and description columns from compliance_records
        Schema::table('compliance_records', function (Blueprint $table) {
            $dropCols = [];
            if (Schema::hasColumn('compliance_records', 'title')) {
                $dropCols[] = 'title';
            }
            if (Schema::hasColumn('compliance_records', 'description')) {
                $dropCols[] = 'description';
            }
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }

    public function down(): void
    {
        Schema::table('compliance_records', function (Blueprint $table) {
            if (!Schema::hasColumn('compliance_records', 'title')) {
                $table->string('title')->default('')->after('program_id');
            }
            if (!Schema::hasColumn('compliance_records', 'description')) {
                $table->text('description')->nullable()->after('title');
            }
        });

        if (!Schema::hasTable('recommendation_items')) {
            Schema::create('recommendation_items', function (Blueprint $table) {
                $table->id('recommendation_item_id');
                $table->foreignId('compliance_record_id')->constrained('compliance_records', 'compliance_record_id')->cascadeOnDelete();
                $table->text('text');
                $table->string('status')->default('pending');
                $table->boolean('is_completed')->default(false);
                $table->timestamp('completed_at')->nullable();
                $table->text('evidence_link')->nullable();
                $table->text('admin_remarks')->nullable();
                $table->timestamps();
            });
        }
    }
};
