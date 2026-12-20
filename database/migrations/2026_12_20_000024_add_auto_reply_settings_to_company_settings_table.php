<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->boolean('auto_send_safe_replies')->default(false)->after('auto_analyze_tickets');
            $table->decimal('auto_send_min_confidence', 3, 2)->default(0.85)->after('auto_send_safe_replies');
            $table->boolean('auto_send_require_citation')->default(true)->after('auto_send_min_confidence');
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn([
                'auto_send_safe_replies',
                'auto_send_min_confidence',
                'auto_send_require_citation',
            ]);
        });
    }
};
