<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            if (!Schema::hasColumn('branches', 'bank_name')) {
                $table->string('bank_name', 60)->nullable()->after('attendance_radius_m');
            }
            if (!Schema::hasColumn('branches', 'bank_account_number')) {
                $table->string('bank_account_number', 60)->nullable()->after('bank_name');
            }
            if (!Schema::hasColumn('branches', 'bank_account_holder')) {
                $table->string('bank_account_holder', 120)->nullable()->after('bank_account_number');
            }
            if (!Schema::hasColumn('branches', 'transfer_note')) {
                $table->string('transfer_note', 255)->nullable()->after('bank_account_holder');
            }
        });

        // Pre-populate rekening resmi Cabang Zamrud sesuai permintaan kasir/cabang
        DB::table('branches')
            ->whereRaw("LOWER(nama_cabang) LIKE '%zamrud%'")
            ->whereNull('bank_account_number')
            ->update([
                'bank_name' => 'BCA',
                'bank_account_number' => '3521648773',
                'bank_account_holder' => 'Muhamad Rengga S H',
                'transfer_note' => 'Mohon kirimkan bukti transfernya agar bisa kami proses cetak ya ka',
            ]);
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $cols = array_filter(
                ['bank_name', 'bank_account_number', 'bank_account_holder', 'transfer_note'],
                fn ($c) => Schema::hasColumn('branches', $c)
            );
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
