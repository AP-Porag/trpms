<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Already complete (the full table was created earlier): nothing to do
        if (Schema::hasColumn('subscribers', 'name')) {
            return;
        }

        Schema::table('subscribers', function (Blueprint $table) {
            $table->string('name')->default('');
            $table->string('credentials')->nullable();
            $table->string('title')->nullable();
            $table->string('employer')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone')->nullable();
            $table->string('linkedin')->nullable();
            $table->json('extra_data')->nullable();
            $table->string('source')->default('manual');
            $table->boolean('subscribed')->default(true);
        });
    }

    public function down(): void
    {
        // Left empty on purpose: rolling back must never delete subscriber data
    }
};
