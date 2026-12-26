<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wms_retur_penjualan', function (Blueprint $table) {
            $table->decimal('porsi_piutang', 18, 2)->default(0);
            $table->decimal('porsi_saldo', 18, 2)->default(0);
            $table->decimal('ppn_porsi_piutang', 18, 2)->default(0);
            $table->decimal('ppn_porsi_saldo', 18, 2)->default(0);
        });

        Schema::table('wms_uang_muka_pelanggan', function (Blueprint $table) {
            $table->string('asal', 20)->default('KELEBIHAN_BAYAR');
            $table->foreignId('retur_penjualan_id')->nullable()->constrained('wms_retur_penjualan')->restrictOnDelete();
        });

        DB::table('wms_retur_penjualan')->whereNotNull('faktur_penjualan_id')->update(['porsi_piutang' => DB::raw('total_dpp')]);
        DB::table('wms_retur_penjualan')->whereNotNull('ppn_journal_id')->update(['ppn_porsi_piutang' => DB::raw('total_ppn')]);
    }

    public function down(): void
    {
        Schema::table('wms_uang_muka_pelanggan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('retur_penjualan_id');
            $table->dropColumn('asal');
        });
        Schema::table('wms_retur_penjualan', fn (Blueprint $table) => $table->dropColumn(['porsi_piutang', 'porsi_saldo', 'ppn_porsi_piutang', 'ppn_porsi_saldo']));
    }
};
