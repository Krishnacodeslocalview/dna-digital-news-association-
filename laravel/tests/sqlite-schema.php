<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

function createSqliteFixture(): void
{
    Schema::create('users', function (Blueprint $table) {
        $table->increments('id');
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->string('role');
        $table->integer('dna_admin_slot')->nullable()->unique();
        $table->integer('auth_version')->default(0);
    });
    Schema::create('admin_profiles', function (Blueprint $table) {
        $table->unsignedInteger('user_id')->unique();
        $table->string('admin_name');
        $table->string('description')->default('');
        $table->binary('profile_photo')->nullable();
    });
    Schema::create('news', function (Blueprint $table) {
        $table->increments('id');
        $table->string('title');
        $table->text('content');
        $table->binary('image')->nullable();
        $table->unsignedInteger('author_id');
        $table->enum('status', ['draft', 'published']);
        $table->dateTime('published_at')->nullable();
        $table->unsignedInteger('revision');
        $table->timestamps();
    });
    Schema::create('news_translations', function (Blueprint $table) {
        $table->increments('id');
        $table->unsignedInteger('news_id');
        $table->string('language_code', 2);
        $table->text('translated_title');
        $table->text('translated_content');
        $table->unique(['news_id', 'language_code']);
        $table->foreign('news_id')->references('id')->on('news')->cascadeOnDelete();
    });

}
