<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KODE = '1105';
    private const NAMA = 'PPh 23 Dibayar di Muka';
    private const KUNCI = 'PPH23_DIBAYAR_DIMUKA';

    public function up(): void
    {
        $sudahDipetakan = DB::table('accounting_settings')->where('key', self::KUNCI)->exists();
        $akun = DB::table('wms_bagan_akun')->where('kode_akun', self::KODE)->first();

        if (!$sudahDipetakan && $akun && $akun->nama_akun !== self::NAMA) {
            throw new RuntimeException('Kode akun ' . self::KODE . " sudah dipakai oleh {$akun->nama_akun}; tentukan kode lain untuk " . self::NAMA . '.');
        }

        Schema::create('wms_nota_diskon_pembelian', function (Blueprint $table) {
            $table->id();
            $table->string('nomor', 50);
            $table->date('tanggal');
            $table->foreignId('faktur_pembelian_id')->constrained('wms_faktur_pembelian')->restrictOnDelete();
            $table->string('jenis', 20);
            $table->decimal('nilai', 18, 2);
            $table->decimal('ppn', 18, 2)->default(0);
            $table->decimal('pph', 18, 2)->default(0);
            $table->string('no_faktur_pajak_pengganti', 30)->nullable();
            $table->date('tanggal_faktur_pajak_pengganti')->nullable();
            $table->string('nomor_bukti_potong', 50)->nullable();
            $table->string('alasan')->nullable();
            $table->string('status', 20);
            $table->decimal('porsi_hutang', 18, 2)->default(0);
            $table->decimal('porsi_uang_muka', 18, 2)->default(0);
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->boolean('perlu_koreksi_pph')->default(false);
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disetujui_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disetujui_pada')->nullable();
            $table->timestamps();

            $table->unique(['faktur_pembelian_id', 'nomor'], 'nota_diskon_nomor_unik');
        });

        if ($sudahDipetakan) {
            return;
        }

        if (!$akun) {
            DB::table('wms_bagan_akun')->insert([
                'kode_akun' => self::KODE,
                'nama_akun' => self::NAMA,
                'kategori_akun' => 'ASET',
                'posisi_normal' => 'DEBIT',
                'is_active' => true,
                'is_postable' => true,
                'is_cash_bank' => false,
                'klasifikasi_fiskal' => 'NONE',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('accounting_settings')->insert([
            'key' => self::KUNCI,
            'coa_id' => DB::table('wms_bagan_akun')->where('kode_akun', self::KODE)->value('id'),
            'description' => 'Mapping sistem WMS; nama dan kode akun tetap dapat disesuaikan accountant.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('accounting_settings')->where('key', self::KUNCI)->delete();
        Schema::dropIfExists('wms_nota_diskon_pembelian');
    }
};
