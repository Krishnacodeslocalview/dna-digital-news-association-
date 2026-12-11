<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('news_translations', 'source_revision')) {
            Schema::table('news_translations', function (Blueprint $table) {
                $table->unsignedInteger('source_revision')->nullable();
            });
        }

        DB::table('news_translations')->whereNull('source_revision')->whereNotNull('approved_at')
            ->update(['source_revision' => DB::table('news')->select('revision')->whereColumn('news.id', 'news_translations.news_id')]);

        if (!Schema::hasTable('news_translation_reviews')) {
            Schema::create('news_translation_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('news_id');
                $table->string('language_code', 2);
                $table->unsignedInteger('source_revision');
                $table->string('status', 12)->default('pending');
                $table->text('title');
                $table->mediumText('content');
                $table->timestamps();
                $table->unique(['news_id', 'language_code', 'source_revision'], 'dna_translation_review_revision');
                $table->index(['status', 'language_code']);
                $table->foreign('news_id')->references('id')->on('news')->cascadeOnDelete();
            });

        }

        $sourceRevision = 'COALESCE(news_translations.source_revision, news.revision)';
        $existing = DB::table('news_translations')->join('news', 'news.id', '=', 'news_translations.news_id')
            ->whereIn('news_translations.language_code', array_diff(array_keys(config('news.languages')), ['en']))
            ->whereNotExists(fn ($review) => $review->selectRaw('1')->from('news_translation_reviews as existing_review')
                ->whereColumn('existing_review.news_id', 'news_translations.news_id')
                ->whereColumn('existing_review.language_code', 'news_translations.language_code')
                ->whereRaw('existing_review.source_revision = '.$sourceRevision))
            ->select('news_id', 'language_code')->selectRaw($sourceRevision)
            ->addSelect('translated_title', 'translated_content')
            ->selectRaw("CASE WHEN news_translations.approved_at IS NULL THEN 'pending' ELSE 'approved' END");
        DB::table('news_translation_reviews')->insertUsing(
            ['news_id', 'language_code', 'source_revision', 'title', 'content', 'status'], $existing
        );
    }

    public function down(): void
    {
        throw new RuntimeException('Keep translation review history and source revision metadata on rollback.');
    }
};
