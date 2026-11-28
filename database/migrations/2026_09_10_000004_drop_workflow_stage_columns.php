<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('compliance_records') && Schema::hasColumn('compliance_records', 'workflow_stage')) {
            Schema::table('compliance_records', function (Blueprint $table) {
                $table->dropColumn('workflow_stage');
            });
        }

        if (Schema::hasTable('compliance_assignments') && Schema::hasColumn('compliance_assignments', 'workflow_stage')) {
            Schema::table('compliance_assignments', function (Blueprint $table) {
                $table->dropColumn('workflow_stage');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('compliance_records') && !Schema::hasColumn('compliance_records', 'workflow_stage')) {
            Schema::table('compliance_records', function (Blueprint $table) {
                $table->string('workflow_stage')->default('recommendation_created')->nullable();
            });
        }

        if (Schema::hasTable('compliance_assignments') && !Schema::hasColumn('compliance_assignments', 'workflow_stage')) {
            Schema::table('compliance_assignments', function (Blueprint $table) {
                $table->string('workflow_stage')->default('recommendation_created')->nullable();
            });
        }
    }
};
