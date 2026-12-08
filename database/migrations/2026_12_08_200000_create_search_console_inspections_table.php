<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index status of each sitemap URL from Search Console's URL Inspection API (SEO dashboard →
 * Indexing). One row per URL, refreshed by `php artisan app:inspect-search-console`.
 * Docs: docs/FUNCTIONS_DOCS/user/seo_dashboard.md#indexing
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_console_inspections', function (Blueprint $table) {
            $table->id();
            $table->char('url_hash', 40)->unique();
            $table->text('url');
            $table->string('host', 100)->index();
            $table->string('verdict', 20)->nullable()->index();          // PASS / NEUTRAL / FAIL / PARTIAL
            $table->string('coverage_state', 191)->nullable()->index();  // "Submitted and indexed", "Crawled - currently not indexed"…
            $table->string('indexing_state', 60)->nullable();
            $table->string('page_fetch_state', 60)->nullable();
            $table->string('robots_txt_state', 30)->nullable();
            $table->text('google_canonical')->nullable();
            $table->text('user_canonical')->nullable();
            $table->timestamp('last_crawl_time')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('inspected_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_console_inspections');
    }
};
