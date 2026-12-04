<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scrape_failures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scrape_run_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->text('reason');
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('scrape_runs', function (Blueprint $table) {
            $table->dropColumn('failed_urls');
        });
    }

    public function down(): void
    {
        Schema::table('scrape_runs', function (Blueprint $table) {
            $table->json('failed_urls')->nullable();
        });

        Schema::dropIfExists('scrape_failures');
    }
};
