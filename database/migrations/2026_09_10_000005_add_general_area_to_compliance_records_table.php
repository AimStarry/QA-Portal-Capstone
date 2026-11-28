<?php

use App\Services\GeneralInstrumentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('compliance_records') && !Schema::hasColumn('compliance_records', 'general_area')) {
            Schema::table('compliance_records', function (Blueprint $table) {
                $table->string('general_area')->nullable()->after('area');
            });

            DB::table('compliance_records')
                ->select(['compliance_record_id', 'accrediting_body', 'area'])
                ->orderBy('compliance_record_id')
                ->chunk(200, function ($rows) {
                    foreach ($rows as $row) {
                        $generalArea = GeneralInstrumentService::resolveForAreas(
                            $row->accrediting_body,
                            $row->area
                        );

                        if ($generalArea !== null) {
                            DB::table('compliance_records')
                                ->where('compliance_record_id', $row->compliance_record_id)
                                ->update(['general_area' => $generalArea]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('compliance_records') && Schema::hasColumn('compliance_records', 'general_area')) {
            Schema::table('compliance_records', function (Blueprint $table) {
                $table->dropColumn('general_area');
            });
        }
    }
};
