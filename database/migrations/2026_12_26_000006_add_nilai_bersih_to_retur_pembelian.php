<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wms_retur_pembelian', function (Blueprint $table) {
            $table->decimal('nilai_bersih', 18, 2)->default(0);
        });

        $akun = DB::table('accounting_settings')->whereIn('key', ['HUTANG_USAHA', 'UANG_MUKA_SUPPLIER'])->pluck('coa_id');

        DB::table('wms_jurnal_detail as d')
            ->join('wms_jurnal as j', 'j.id', '=', 'd.jurnal_id')
            ->where('j.sumber_transaksi', 'RETUR_PEMBELIAN')
            ->whereIn('d.coa_id', $akun)
            ->groupBy('j.reff_id')
            ->selectRaw('j.reff_id id, SUM(d.debit) nilai')
            ->get()
            ->each(fn ($baris) => DB::table('wms_retur_pembelian')->where('id', $baris->id)->update(['nilai_bersih' => $baris->nilai]));
    }

    public function down(): void
    {
        Schema::table('wms_retur_pembelian', fn (Blueprint $table) => $table->dropColumn('nilai_bersih'));
    }
};
