<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_executions', function (Blueprint $table) {
            $table->foreignId('workflow_run_id')
                ->nullable()
                ->after('ticket_id')
                ->constrained('workflow_runs')
                ->nullOnDelete();

            $table->index(['workflow_run_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('agent_executions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workflow_run_id');
        });
    }
};
