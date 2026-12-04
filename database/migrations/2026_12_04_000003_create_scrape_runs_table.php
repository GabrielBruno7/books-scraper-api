<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scrape_runs', function (Blueprint $table) {
            $table->id();
            $table->string('status')->index();
            $table->string('batch_id')->nullable();
            $table->unsignedSmallInteger('total_pages')->nullable();
            $table->unsignedSmallInteger('processed_pages')->default(0);
            $table->unsignedInteger('books_created')->default(0);
            $table->unsignedInteger('books_updated')->default(0);
            $table->unsignedInteger('books_unchanged')->default(0);
            $table->unsignedInteger('books_failed')->default(0);
            $table->json('failed_urls')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scrape_runs');
    }
};
