<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom deleted_at
     * untuk mendukung fitur Soft Delete.
     */
    public function up(): void
    {
        Schema::table('go_barbershops', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    /**
     * Menghapus kolom deleted_at
     * ketika migration dibatalkan.
     */
    public function down(): void
    {
        Schema::table('go_barbershops', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
