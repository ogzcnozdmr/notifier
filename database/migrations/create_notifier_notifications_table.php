<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(config('notifier.channels.database.table', 'notifier_notifications'), function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('level', 20)->index();
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->string('url', 2000)->nullable();
            $table->json('context')->nullable();
            $table->json('exception')->nullable();
            $table->string('environment', 50)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(config('notifier.channels.database.table', 'notifier_notifications'));
    }
};
