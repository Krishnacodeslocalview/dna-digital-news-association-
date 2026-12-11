<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('news')) {
            throw new RuntimeException('Import the existing DNA news schema before migrating.');
        }

        if (!Schema::hasTable('news_categories')) {
            Schema::create('news_categories', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 100)->unique();
                $table->string('slug', 120)->unique();
            });
        }

        if (!Schema::hasColumn('news', 'category_id')) {
            Schema::table('news', function (Blueprint $table) {
                $table->unsignedInteger('category_id')->nullable();
            });
        }

        $hasCategoryForeignKey = collect(Schema::getForeignKeys('news'))
            ->contains(fn (array $key) => $key['name'] === 'news_category_id_foreign');

        if (!$hasCategoryForeignKey) {
            Schema::table('news', function (Blueprint $table) {
                $table->foreign('category_id')->references('id')->on('news_categories')->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('news', 'is_featured')) {
            Schema::table('news', function (Blueprint $table) {
                $table->boolean('is_featured')->default(false);
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Rolling back would discard category assignments and featured selections.');
    }
};
