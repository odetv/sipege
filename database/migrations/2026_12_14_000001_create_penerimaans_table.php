<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerimaans', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('unit_sppg_id')->nullable()->constrained('unit_sppg')->cascadeOnDelete();
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('supplier_nama')->nullable();
            $table->foreignId('penerima_petugas_id')->nullable()->constrained('petugas')->nullOnDelete();
            $table->string('penerima_nama');
            $table->string('nama_barang');
            $table->string('kategori', 50)->default('Bahan Baku'); // Bahan Baku | Operasional
            $table->string('kondisi', 100)->default('Baik / Layak');
            $table->decimal('jumlah', 12, 2)->default(0);
            $table->string('satuan', 40)->default('Kg');
            $table->date('tanggal_terima');
            $table->string('waktu_terima', 10)->default('08:00');
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['unit_sppg_id', 'tanggal_terima'], 'penerimaans_unit_tanggal_idx');
            $table->index('work_order_id', 'penerimaans_work_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerimaans');
    }
};
