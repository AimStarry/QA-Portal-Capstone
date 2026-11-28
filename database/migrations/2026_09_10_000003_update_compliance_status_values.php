<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('compliance_records')) {
            DB::table('compliance_records')
                ->where('approval_state', 'Pending Approval')
                ->whereIn('status', ['Pending', 'Non-Compliant', 'Resolution and Tracking', 'Not Accomplished'])
                ->update(['status' => 'Pending Approval']);

            DB::table('compliance_records')
                ->where('status', 'Pending')
                ->update(['status' => 'Resolution and Tracking']);

            DB::table('compliance_records')
                ->where('status', 'Compliant')
                ->update(['status' => 'Accomplished']);

            DB::table('compliance_records')
                ->where('status', 'Non-Compliant')
                ->update(['status' => 'Not Accomplished']);

            if (Schema::hasColumn('compliance_records', 'pending_status')) {
                DB::table('compliance_records')
                    ->where('pending_status', 'Compliant')
                    ->update(['pending_status' => 'Accomplished']);
            }
        }

        if (Schema::hasTable('compliance_assignments')) {
            DB::table('compliance_assignments')
                ->where('approval_state', 'Pending Approval')
                ->whereIn('status', ['Pending', 'Non-Compliant', 'Resolution and Tracking', 'Not Accomplished'])
                ->update(['status' => 'Pending Approval']);

            DB::table('compliance_assignments')
                ->where('status', 'Pending')
                ->update(['status' => 'Resolution and Tracking']);

            DB::table('compliance_assignments')
                ->where('status', 'Compliant')
                ->update(['status' => 'Accomplished']);

            DB::table('compliance_assignments')
                ->where('status', 'Non-Compliant')
                ->update(['status' => 'Not Accomplished']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('compliance_records')) {
            DB::table('compliance_records')
                ->whereIn('status', ['Resolution and Tracking', 'Pending Approval'])
                ->update(['status' => 'Pending']);

            DB::table('compliance_records')
                ->where('status', 'Accomplished')
                ->update(['status' => 'Compliant']);

            DB::table('compliance_records')
                ->where('status', 'Not Accomplished')
                ->update(['status' => 'Non-Compliant']);
        }

        if (Schema::hasTable('compliance_assignments')) {
            DB::table('compliance_assignments')
                ->whereIn('status', ['Resolution and Tracking', 'Pending Approval'])
                ->update(['status' => 'Pending']);

            DB::table('compliance_assignments')
                ->where('status', 'Accomplished')
                ->update(['status' => 'Compliant']);

            DB::table('compliance_assignments')
                ->where('status', 'Not Accomplished')
                ->update(['status' => 'Non-Compliant']);
        }
    }
};
