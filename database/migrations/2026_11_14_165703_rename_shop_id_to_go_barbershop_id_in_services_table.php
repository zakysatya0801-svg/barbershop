<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasLegacyColumn = Schema::hasColumn('services', 'shop_id');

        $hasCanonicalColumn = Schema::hasColumn(
            'services',
            'go_barbershop_id'
        );

        // Kolom baru sudah tersedia, sehingga tidak perlu melakukan perubahan.
        if ($hasCanonicalColumn && ! $hasLegacyColumn) {
            return;
        }

        // Hindari kondisi dua kolom yang berpotensi menyebabkan data tidak konsisten.
        if ($hasLegacyColumn && $hasCanonicalColumn) {
            throw new RuntimeException(
                'The services table contains both shop_id and go_barbershop_id.'
            );
        }

        if (! $hasLegacyColumn) {
            throw new RuntimeException(
                'The services table is missing the shop_id column.'
            );
        }

        $isSqlite = DB::connection()->getDriverName() === 'sqlite';

        // SQLite menangani foreign key berbeda dari MySQL.
        if (! $isSqlite) {
            Schema::table('services', function (Blueprint $table): void {
                $table->dropForeign(['shop_id']);
            });
        }

        // Mengubah nama kolom shop_id menjadi go_barbershop_id.
        Schema::table('services', function (Blueprint $table): void {
            $table->renameColumn('shop_id', 'go_barbershop_id');
        });

        // Membuat kembali foreign key untuk database selain SQLite.
        if (! $isSqlite) {
            Schema::table('services', function (Blueprint $table): void {
                $table->foreign('go_barbershop_id')
                    ->references('go_barbershop_id')
                    ->on('go_barbershops')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        throw new LogicException(
            'This compatibility migration cannot be rolled back safely.'
        );
    }
};
