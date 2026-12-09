<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class TenantFile extends Model
{
    use HasFactory, BelongsToTenant, SoftDeletes;

    protected $table = 'tenant_files';

    protected $fillable = [
        'uuid',
        'unit_sppg_id',
        'uploaded_by',
        'disk',
        'path',
        'original_name',
        'extension',
        'mime_type',
        'size_bytes',
        'sha256_hash',
        'category',
        'visibility',
        'fileable_type',
        'fileable_id',
        'metadata',
        'last_accessed_at',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'metadata' => 'array',
        'last_accessed_at' => 'datetime',
    ];

    protected $appends = [
        'stream_url',
        'download_url',
        'size_formatted',
    ];

    protected static function booted(): void
    {
        static::creating(function (TenantFile $file) {
            if (empty($file->uuid)) {
                $file->uuid = Str::uuid()->toString();
            }
        });
    }

    public function fileable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getStreamUrlAttribute(): string
    {
        return route('files.stream', ['uuid' => $this->uuid], false);
    }

    public function getDownloadUrlAttribute(): string
    {
        return route('files.download', ['uuid' => $this->uuid], false);
    }

    public function getSizeFormattedAttribute(): string
    {
        return self::formatBytes((int) $this->size_bytes);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/')
            || in_array(strtolower((string) $this->extension), ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif'], true);
    }

    public function isPdf(): bool
    {
        return $this->mime_type === 'application/pdf' || strtolower((string) $this->extension) === 'pdf';
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
