<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('news_translations', 'approved_at')) {
            Schema::table('news_translations', function (Blueprint $table) {
                $table->timestamp('approved_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('news_translations', 'approved_at')) {
            Schema::table('news_translations', function (Blueprint $table) {
                $table->dropColumn('approved_at');
            });
        }
    }
};
