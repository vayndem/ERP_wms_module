<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wms_penerimaan_barang_detail', function (Blueprint $table) {
            $table->decimal('harga', 18, 4)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('wms_penerimaan_barang_detail', function (Blueprint $table) {
            $table->integer('harga')->nullable()->change();
        });
    }
};
