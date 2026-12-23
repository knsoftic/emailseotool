<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RapidAPI sources for the domain authority checker (DA, PA, Spam, DR).
 * The checker takes turns between the switched-on ones and stops a source
 * for the rest of its day or month when its free limit is used up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_api_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('link', 255)->nullable();
            $table->string('host', 150);
            $table->string('method', 6)->default('GET');
            $table->string('path', 200)->default('/');
            $table->string('query_param', 40)->nullable();
            $table->string('body_field', 40)->nullable();
            $table->boolean('body_list')->default(false);
            $table->json('metrics');
            $table->unsignedInteger('quota')->default(25);
            $table->string('quota_period', 5)->default('month');
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('used')->default(0);
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('paused_until')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('last_ok_at')->nullable();
            $table->timestamps();
            $table->unique(['host', 'path']);
        });

        $now = now();
        $rows = [
            ['Check DA PA - Moz Metrics', 'mrsonj/api/check-da-pa-moz-metrics', 'check-da-pa-moz-metrics.p.rapidapi.com', 'GET', '/', 'url', null, false, ['da', 'pa'], 20, 'day'],
            ['Moz DA/PA/SPAM SCORE', 'watermark/api/moz-da-pa-spam-score', 'moz-da-pa-spam-score.p.rapidapi.com', 'GET', '/dapa', 'domain', null, false, ['da', 'pa', 'spam'], 200, 'month'],
            ['Moz', 'jobykjoseph10/api/moz8', 'moz8.p.rapidapi.com', 'GET', '/moz', 'url', null, false, ['da', 'pa', 'spam'], 25, 'month'],
            ['Moz DA PA low cost', 'sunnyocean/api/moz-da-pa-low-cost', 'moz-da-pa-low-cost.p.rapidapi.com', 'POST', '/v2/getDaPa', null, 'q', false, ['da', 'pa', 'spam'], 10, 'month'],
            ['Domain Metrics Check', 'titan-dev-squad-titan-dev-squad-default/api/domain-metrics-check', 'domain-metrics-check.p.rapidapi.com', 'GET', '/domain-metrics/{domain}/', null, null, false, ['da', 'pa', 'spam', 'dr'], 25, 'month'],
            ['Ahrefs Domain Research', 'seodataset/api/ahrefs-domain-research', 'ahrefs-domain-research.p.rapidapi.com', 'GET', '/basic-metrics', 'url', null, false, ['dr'], 250, 'month'],
            ['Ahrefs X', 'apivantage/api/ahrefs-x', 'ahrefs-x.p.rapidapi.com', 'GET', '/check-dr-ar', 'url', null, false, ['dr'], 250, 'month'],
            ['SEO Intelligence', 'karmalabs/api/seo-intelligence', 'seo-intelligence.p.rapidapi.com', 'GET', '/check-dr-ar', 'url', null, false, ['dr'], 50, 'day'],
            ['SEO API - DR, RD, Rank', 'apiverse1-apiverse-default/api/seo-api-dr-rd-rank-keywords-backlinks1', 'seo-api-dr-rd-rank-keywords-backlinks1.p.rapidapi.com', 'GET', '/basic-metrics', 'url', null, false, ['dr'], 100, 'month'],
            ['SEO API - DR, RD, Keywords', 'gtownapi/api/seo-api-dr-rd-keywords-backlinks', 'seo-api-dr-rd-keywords-backlinks.p.rapidapi.com', 'GET', '/basic-metrics', 'url', null, false, ['dr'], 50, 'month'],
            ['Ahrefs Domain Rating DR SEO Score', 'ahmadshakeel/api/ahrefs-domain-rating-dr-seo-score', 'domain-rating-dr-checker-api.p.rapidapi.com', 'POST', '/v1/dr', null, 'domains', true, ['dr'], 25, 'month'],
        ];

        DB::table('seo_api_providers')->insert(array_map(fn (array $r) => [
            'name' => $r[0],
            'link' => 'https://rapidapi.com/'.$r[1],
            'host' => $r[2],
            'method' => $r[3],
            'path' => $r[4],
            'query_param' => $r[5],
            'body_field' => $r[6],
            'body_list' => $r[7],
            'metrics' => json_encode($r[8]),
            'quota' => $r[9],
            'quota_period' => $r[10],
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows));
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_api_providers');
    }
};
