<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per recorded request (ADR 0012). The bodies are text, not JSON columns, because a cut body is not
     * valid JSON.
     */
    public function up(): void
    {
        Schema::create('activity_entries', function (Blueprint $table) {
            $table->id();
            // No foreign key: a debugging log must never stop a Staff member being removed.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('method', 10);
            $table->string('route_name')->nullable();
            $table->text('address');
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('duration_ms');
            $table->mediumText('input')->nullable();
            $table->mediumText('output')->nullable();
            $table->boolean('trimmed');
            $table->boolean('truncated');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('trace_id', 32)->nullable()->index();
            $table->timestamp('created_at')->nullable()->index();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_entries');
    }
};
