<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['users', 'admin_profiles', 'news', 'news_translations'] as $table) {
            if (!Schema::hasTable($table)) throw new RuntimeException('Import the existing DNA schema and data before migrating.');
        }
        if (DB::table('users')->where('role', 'admin')->count() > 1) {
            throw new RuntimeException('Multiple administrators exist. An operator must resolve the accounts before migration.');
        }
        if (!Schema::hasColumn('users', 'dna_admin_slot')) {
            DB::statement("ALTER TABLE users ADD COLUMN dna_admin_slot TINYINT AS (CASE WHEN role = 'admin' THEN 1 ELSE NULL END) STORED, ADD UNIQUE INDEX dna_only_one_admin (dna_admin_slot)");
        }
        if (!Schema::hasIndex('users', 'dna_only_one_admin', 'unique')) {
            throw new RuntimeException('The administrator slot exists without the required unique index.');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('The single administrator constraint is retained on rollback.');
    }
};

