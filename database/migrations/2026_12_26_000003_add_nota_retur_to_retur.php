<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['wms_retur_penjualan', 'wms_retur_pembelian'] as $nama) {
            Schema::table($nama, function (Blueprint $table) {
                $table->string('status_nota', 20)->default('TIDAK_PERLU');
                $table->string('nomor_nota_retur', 50)->nullable();
                $table->date('tanggal_nota_retur')->nullable();
                $table->string('alasan_tolak_nota')->nullable();
                $table->unsignedBigInteger('ppn_journal_id')->nullable();
            });
        }

        Schema::table('wms_retur_pembelian', function (Blueprint $table) {
            $table->decimal('dpp', 18, 2)->default(0);
            $table->decimal('ppn', 18, 2)->default(0);
            $table->unsignedBigInteger('ppn_advance_payment_id')->nullable();
        });

        Schema::table('wms_retur_pembelian_detail', function (Blueprint $table) {
            $table->decimal('total_pemasok', 18, 2)->nullable();
        });

        DB::table('wms_retur_penjualan')
            ->where('status', 'POSTED')
            ->whereNotNull('faktur_penjualan_id')
            ->where('total_ppn', '>', 0)
            ->update(['ppn_journal_id' => DB::raw('journal_id')]);
    }

    public function down(): void
    {
        Schema::table('wms_retur_pembelian_detail', fn (Blueprint $table) => $table->dropColumn('total_pemasok'));
        Schema::table('wms_retur_pembelian', fn (Blueprint $table) => $table->dropColumn(['dpp', 'ppn', 'ppn_advance_payment_id']));
        foreach (['wms_retur_penjualan', 'wms_retur_pembelian'] as $nama) {
            Schema::table($nama, fn (Blueprint $table) => $table->dropColumn(['status_nota', 'nomor_nota_retur', 'tanggal_nota_retur', 'alasan_tolak_nota', 'ppn_journal_id']));
        }
    }
};
