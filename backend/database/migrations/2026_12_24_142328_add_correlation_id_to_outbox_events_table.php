<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbox_events', function (Blueprint $table) {
            $table->uuid('correlation_id')
                ->nullable()
                ->after('aggregate_id');

            $table->index('correlation_id', 'outbox_events_correlation_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('outbox_events', function (Blueprint $table) {
            $table->dropIndex('outbox_events_correlation_id_index');
            $table->dropColumn('correlation_id');
        });
    }
};
