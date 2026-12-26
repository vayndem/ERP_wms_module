<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wms_stock_opname', function (Blueprint $table) {
            $table->enum('status', ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'REJECTED', 'CANCELLED'])->default('DRAFT')->change();
        });
        Schema::table('wms_retur_pembelian_detail', function (Blueprint $table) {
            $table->unsignedBigInteger('inventory_layer_id')->nullable()->after('lpb_detail_id');
        });
    }

    public function down(): void
    {
        Schema::table('wms_retur_pembelian_detail', function (Blueprint $table) {
            $table->dropColumn('inventory_layer_id');
        });
        Schema::table('wms_stock_opname', function (Blueprint $table) {
            $table->enum('status', ['DRAFT', 'SUBMITTED', 'APPROVED', 'POSTED', 'REJECTED'])->default('DRAFT')->change();
        });
    }
};
