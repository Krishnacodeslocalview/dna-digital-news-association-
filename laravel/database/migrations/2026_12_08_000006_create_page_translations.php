<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('dna_page_translations')) {
            Schema::create('dna_page_translations', function (Blueprint $table) {
                $table->id();
                $table->string('page', 24);
                $table->string('language', 2);
                $table->mediumText('draft')->nullable();
                $table->mediumText('approved')->nullable();
                $table->string('status', 12);
                $table->timestamps();
                $table->unique(['page', 'language']);
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain the reviewed public page translations on rollback.');
    }
};
