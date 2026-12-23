<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('visa_payments')) {
            return;
        }

        Schema::table('visa_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('visa_payments', 'handover_status')) {
                $table->string('handover_status', 50)->default('not_required')->after('user_id');
            }
            if (!Schema::hasColumn('visa_payments', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('handover_status');
            }
            if (!Schema::hasColumn('visa_payments', 'received_by')) {
                $table->unsignedBigInteger('received_by')->nullable()->after('submitted_at');
            }
            if (!Schema::hasColumn('visa_payments', 'received_at')) {
                $table->timestamp('received_at')->nullable()->after('received_by');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('visa_payments')) {
            return;
        }

        Schema::table('visa_payments', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['handover_status', 'submitted_at', 'received_by', 'received_at'],
                fn ($column) => Schema::hasColumn('visa_payments', $column)
            ));

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};
