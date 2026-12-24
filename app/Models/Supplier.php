<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use App\Traits\HasTenantFiles;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, BelongsToTenant, HasTenantFiles, SoftDeletes;

    protected $table = 'suppliers';

    protected $guarded = ['id'];

    protected $casts = [
        'is_aktif' => 'boolean',
        'komoditas' => 'array',
        'pks_uploaded_at' => 'datetime',
    ];

    /**
     * Daftar kolom wajib legalitas & rekening pada data supplier.
     *
     * @var array<string, string>
     */
    public const REQUIRED_FIELD_LABELS = [
        'jenis_supplier' => 'Jenis Supplier',
        'jenis_usaha' => 'Jenis Usaha',
        'nama_usaha' => 'Nama Usaha',
        'nik_pemilik' => 'NIK Pemilik',
        'nib' => 'NIB',
        'nib_file_uuid' => 'File PDF NIB',
        'nama_sesuai_nib' => 'Nama Sesuai NIB',
        'npwp' => 'NPWP',
        'npwp_file_uuid' => 'File PDF NPWP',
        'nama_bank' => 'Bank Rekening',
        'nomor_rekening' => 'Nomor Rekening',
        'nama_pemilik_rekening' => 'Nama Pemilik Rekening',
        'pks_file_uuid' => 'File PDF PKS Tertandatangan',
    ];

    /**
     * Ambil daftar label kolom wajib yang belum diisi pada supplier ini.
     *
     * @return array<int, string>
     */
    public static function missingRequiredFieldsFor(self $supplier): array
    {
        $missing = [];
        foreach (self::REQUIRED_FIELD_LABELS as $field => $label) {
            if (trim((string) ($supplier->{$field} ?? '')) === '') {
                $missing[] = $label;
            }
        }
        return $missing;
    }

    public function unitSppg(): BelongsTo
    {
        return $this->belongsTo(UnitSppg::class, 'unit_sppg_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'supplier_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(SupplierHistory::class, 'supplier_id')
            ->orderByDesc('berlaku_mulai')
            ->orderByDesc('id');
    }
}
