<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wms_ppn_impor', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('faktur_pembelian_id')->index();
            $table->date('tanggal')->index();
            $table->string('nomor_pib', 50);
            $table->decimal('jumlah', 18, 2);
            $table->unsignedBigInteger('coa_kas_bank_id');
            $table->string('status', 20)->default('POSTED');
            $table->unsignedBigInteger('dicatat_oleh')->nullable();
            $table->unsignedBigInteger('dibatalkan_oleh')->nullable();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->string('alasan_batal')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wms_ppn_impor');
    }
};
