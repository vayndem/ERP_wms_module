<?php

use App\Http\Controllers\FakturPembelianController;
use App\Http\Controllers\PembayaranFakturController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('faktur-pembelian/lpb-detail/{id_lpb}', [FakturPembelianController::class, 'getLpbDetail'])->name('faktur-pembelian.get-lpb-detail');
    Route::get('faktur-pembelian-report/pdf', [FakturPembelianController::class, 'reportPdf'])->name('faktur-pembelian.report.pdf');
    Route::get('faktur-pembelian-report/excel', [FakturPembelianController::class, 'reportExcel'])->name('faktur-pembelian.report.excel');
    Route::post('faktur-pembelian/{id}/approve', [FakturPembelianController::class, 'approve'])->name('faktur-pembelian.approve');
    Route::post('faktur-pembelian/{id}/nota-diskon', [\App\Http\Controllers\NotaDiskonPembelianController::class, 'store'])->name('faktur-pembelian.nota-diskon');
    Route::post('nota-diskon-pembelian/{nota}/setujui', [\App\Http\Controllers\NotaDiskonPembelianController::class, 'setujui'])->name('nota-diskon-pembelian.setujui');
    Route::post('nota-diskon-pembelian/{nota}/balik', [\App\Http\Controllers\NotaDiskonPembelianController::class, 'balik'])->name('nota-diskon-pembelian.balik');
    Route::post('nota-diskon-pembelian/{nota}/batal', [\App\Http\Controllers\NotaDiskonPembelianController::class, 'batal'])->name('nota-diskon-pembelian.batal');
    Route::post('faktur-pembelian/{id}/nomor-pajak', [FakturPembelianController::class, 'nomorPajak'])->name('faktur-pembelian.nomor-pajak');
    Route::post('faktur-pembelian/ppn-impor/{ppnImpor}/batal', [\App\Http\Controllers\PpnImporController::class, 'batal'])->name('faktur-pembelian.ppn-impor.batal');
    Route::post('faktur-pembelian/{faktur}/ppn-impor', [\App\Http\Controllers\PpnImporController::class, 'store'])->name('faktur-pembelian.ppn-impor');
    Route::resource('faktur-pembelian', FakturPembelianController::class);
    Route::get('pembayaran-faktur/available-advances/{supplier}', [PembayaranFakturController::class, 'availableAdvances'])->name('pembayaran-faktur.available-advances');
    Route::post('pembayaran-faktur', [PembayaranFakturController::class, 'store'])->name('pembayaran-faktur.store');
    Route::delete('pembayaran-faktur/{payment}', [PembayaranFakturController::class, 'destroy'])->name('pembayaran-faktur.destroy');
});
