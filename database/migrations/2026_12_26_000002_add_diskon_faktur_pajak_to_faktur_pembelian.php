<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wms_faktur_pembelian', function (Blueprint $table) {
            $table->boolean('diskon_di_faktur_pajak')->default(false)->after('diskon');
            $table->decimal('ppn_faktur_pajak', 18, 2)->nullable()->after('diskon_di_faktur_pajak');
        });
    }

    public function down(): void
    {
        Schema::table('wms_faktur_pembelian', function (Blueprint $table) {
            $table->dropColumn(['diskon_di_faktur_pajak', 'ppn_faktur_pajak']);
        });
    }
};
