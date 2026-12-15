<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // The existing admin enum and generated column remain compatible with legacy accounts.
        if (!Schema::hasTable('newsroom_access')) {
            $owners = DB::table('users')->where('role', 'admin')->pluck('id');
            if ($owners->count() !== 1) {
                throw new RuntimeException('Verify a single existing DNA administrator before enabling staff access.');
            }
            Schema::create('newsroom_access', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('role', 16);
                $table->boolean('active')->default(true);
                $table->json('permissions')->nullable();
            });
            DB::table('newsroom_access')->insert(['user_id'=>$owners->first(), 'role'=>'super_admin']);
        }
        if (!DB::table('newsroom_access')->where('role','super_admin')->where('active',true)->exists()) {
            throw new RuntimeException('No active newsroom owner. Verify the migration before continuing.');
        }
        foreach (['news'=>'article', 'news_categories'=>'category'] as $parent=>$kind) {
            if (!Schema::hasTable("newsroom_{$kind}_access")) {
                Schema::create("newsroom_{$kind}_access", function (Blueprint $table) use ($parent) {
                    $table->unsignedInteger('user_id');
                    $table->unsignedInteger('item_id');
                    $table->primary(['user_id','item_id']);
                    $table->foreign('user_id')->references('user_id')->on('newsroom_access')->cascadeOnDelete();
                    $table->foreign('item_id')->references('id')->on($parent)->cascadeOnDelete();
                });
            }
        }
        if (Schema::hasIndex('users','dna_only_one_admin','unique')) {
            Schema::table('users', fn(Blueprint $table) => $table->dropUnique('dna_only_one_admin'));
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a verified pre-migration backup to preserve staff assignments.');
    }
};
