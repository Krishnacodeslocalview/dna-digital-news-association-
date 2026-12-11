<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('dna_contact_messages')) {
            Schema::create('dna_contact_messages', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('email', 254);
                $table->text('message');
                $table->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Export and retain contact messages before removing this table.');
    }
};
