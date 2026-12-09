<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_files', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->foreignId('unit_sppg_id')->nullable()->constrained('unit_sppg')->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 32)->default('tenant_private');
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('extension', 20)->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('sha256_hash', 64)->nullable();
            $table->string('category', 64)->default('lainnya');
            $table->string('visibility', 20)->default('private');
            $table->nullableMorphs('fileable');
            $table->json('metadata')->nullable();
            $table->timestamp('last_accessed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['unit_sppg_id', 'category']);
            $table->index(['unit_sppg_id', 'sha256_hash']);
            $table->index(['disk', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_files');
    }
};
