<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('event_type', 100);
            $table->unsignedBigInteger('aggregate_id');
            $table->json('payload');

            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');

            $table->uuid('lock_token')->nullable();
            $table->timestamp('locked_at')->nullable();

            $table->timestamp('processed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('last_error', 1000)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['processed_at', 'failed_at', 'available_at'],
                'outbox_events_pending_index'
            );

            $table->index(
                ['aggregate_id', 'created_at'],
                'outbox_events_aggregate_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
