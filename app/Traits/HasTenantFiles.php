<?php

namespace App\Traits;

use App\Models\TenantFile;
use App\Services\TenantFileService;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasTenantFiles
{
    public static function bootHasTenantFiles(): void
    {
        static::deleting(function ($model) {
            if (method_exists($model, 'isForceDeleting') && !$model->isForceDeleting()) {
                return;
            }

            $service = app(TenantFileService::class);
            $model->files()->get()->each(function (TenantFile $file) use ($service) {
                $service->deleteFile($file);
            });
        });
    }

    public function files(): MorphMany
    {
        return $this->morphMany(TenantFile::class, 'fileable')->latest();
    }

    public function filesByCategory(string $category): MorphMany
    {
        return $this->files()->where('category', $category);
    }
}
