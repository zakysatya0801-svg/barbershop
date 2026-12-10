<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (
            Schema::hasColumn('owners', 'phonr') &&
            ! Schema::hasColumn('owners', 'phone')
        ) {
            Schema::table('owners', function (Blueprint $table): void {
                $table->renameColumn('phonr', 'phone');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (
            Schema::hasColumn('owners', 'phone') &&
            ! Schema::hasColumn('owners', 'phonr')
        ) {
            Schema::table('owners', function (Blueprint $table): void {
                $table->renameColumn('phone', 'phonr');
            });
        }
    }
};
