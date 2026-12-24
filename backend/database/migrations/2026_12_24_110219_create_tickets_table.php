<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('subject', 255);
            $table->string('status', 20)->default('open');

            $table->timestamp('closed_at')->nullable();
            $table->timestamp('archived_at')->nullable();

            $table->foreignId('archived_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(['user_id', 'status', 'archived_at']);
            $table->index(['status', 'archived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
