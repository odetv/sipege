<?php

namespace App\Http\Middleware;

use App\Support\SchemaCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public static function forgetUnitCache(?int $unitId, ?string $bucket = null): void
    {
        if (!$unitId) {
            return;
        }
        $all = ['logos', 'kas_bank', 'periodes', 'periode_alert', 'periode_alert_v2', 'lh_warn', 'supplier_warn', 'kpm_spk_warn', 'bnba_warn', 'persuratan_warn', 'setup_warn', 'gizi_manual_warn', 'keuangan_pending'];
        $targets = $bucket ? [$bucket] : $all;
        foreach ($targets as $b) {
            Cache::forget("inertia_v1_{$b}_{$unitId}");
        }
    }

    public static function forgetUserJabatanCache(?int $userId): void
    {
        if ($userId) {
            Cache::forget("inertia_v1_jabatan_{$userId}");
        }
    }
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $skipUnitContext = $request->routeIs(
            'account.deactivated',
            'subscription.expired',
            'paket-langganan.*',
            'pembayaran.*',
            'verification.*',
            'login',
            'register'
        ) || ($user && ($user->isSuperAdmin() || !$user->isActiveAccount() || !$user->isSubscriptionActive() || $user->isGuest()));

        $unitSppg = null;
        if ($user && !$skipUnitContext) {
            try {
                if (SchemaCache::hasTable('unit_sppg')) {
                    $unitSppg = $user->getCachedUnitSppg();
                }
            } catch (\Throwable) {
                $unitSppg = null;
            }
        }

        $unitId = $unitSppg?->id;

        $jabatan = null;
        if ($user && !$skipUnitContext && !$user->isSuperAdmin()) {
            if (!empty($user->jabatan)) {
                $jabatan = \App\Models\Petugas::normalizeJabatan((string) $user->jabatan) ?: $user->jabatan;
            } else {
                $roleFallbackJabatan = match ($user->role) {
                    \App\Models\User::ROLE_ADMINISTRATOR => $unitSppg ? \App\Models\Petugas::JABATAN_KEPALA_SPPG : 'Administrator',
                    \App\Models\User::ROLE_MEMBER => 'Member',
                    \App\Models\User::ROLE_GUEST => 'Guest',
                    default => null,
                };

                try {
                    if (SchemaCache::hasTable('petugas')) {
                        $jabatan = Cache::remember("inertia_v1_jabatan_{$user->id}", 300, function () use ($user, $unitId, $roleFallbackJabatan) {
                            $petugasQuery = \App\Models\Petugas::query();
                            if ($unitId) {
                                $petugasQuery->where('unit_sppg_id', $unitId);
                            }

                            $petugas = null;
                            if (!empty($user->nik) || !empty($user->email)) {
                                $petugas = $petugasQuery->where(function ($q) use ($user) {
                                    if (!empty($user->nik)) {
                                        $q->where('nik', $user->nik);
                                    }
                                    if (!empty($user->email)) {
                                        $q->orWhere('email', $user->email);
                                    }
                                })->first(['jabatan']);
                            }

                            $rawJabatan = $petugas?->jabatan;
                            if ($rawJabatan) {
                                return \App\Models\Petugas::normalizeJabatan((string) $rawJabatan) ?: $rawJabatan;
                            }

                            return $roleFallbackJabatan;
                        });
                    } else {
                        $jabatan = $roleFallbackJabatan;
                    }
                } catch (\Throwable) {
                    $jabatan = $roleFallbackJabatan;
                }
            }
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'jabatan' => $jabatan,
                'isSuperAdmin' => (bool) $user?->isSuperAdmin(),
                'isTenantAdmin' => (bool) ($user && $user->role === \App\Models\User::ROLE_ADMINISTRATOR),
                'jabatans' => fn () => $user ? \App\Services\HakAksesService::resolveUserJabatans($user) : [],
                'permissions' => fn () => $user ? \App\Services\HakAksesService::getPermissionsForUser($user) : [],
                'paket' => ($user && !$user->isSuperAdmin()) ? \App\Services\HakAksesService::resolveUserPaket($user) : null,
                'isSubscriptionActive' => (bool) $user?->isSubscriptionActive(),
            ],
            'impersonation' => function () use ($request, $user, $jabatan) {
                $impersonatorId = $request->session()->get('impersonator_id');
                if (!$impersonatorId || !$user || (int) $impersonatorId === (int) $user->id) {
                    return null;
                }

                $impersonator = \App\Models\User::find($impersonatorId);
                if (!$impersonator || !$impersonator->isSuperAdmin() || !$impersonator->isActiveAccount()) {
                    $request->session()->forget(['impersonator_id', 'impersonator_return_url', 'impersonator_started_at']);
                    return null;
                }

                return [
                    'active' => true,
                    'impersonator_id' => $impersonator->id,
                    'impersonator_nama' => $impersonator->nama_lengkap ?: $impersonator->nama,
                    'impersonator_email' => $impersonator->email,
                    'target_nama' => $user->nama_lengkap ?: $user->nama,
                    'target_email' => $user->email,
                    'target_role' => $user->role,
                    'target_jabatan' => $jabatan ?: $user->jabatan,
                    'started_at' => $request->session()->get('impersonator_started_at'),
                ];
            },
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'info' => fn () => $request->session()->get('info'),
                'initialization_success' => fn () => $request->session()->get('initialization_success'),
                'superadmin_access_warning' => fn () => $request->session()->get('superadmin_access_warning'),
            ],
            'unitSppg' => $unitSppg,
            'resolvedLogos' => function () use ($unitId, $skipUnitContext) {
                if ($skipUnitContext) {
                    return [];
                }
                try {
                    return $unitId
                        ? Cache::remember("inertia_v1_logos_{$unitId}", 300, fn () => \App\Services\LogoResolverService::resolveAllForUnit($unitId))
                        : \App\Services\LogoResolverService::resolveAllForUnit($unitId);
                } catch (\Throwable) {
                    return [];
                }
            },
            'kasBankStatus' => function () use ($user, $unitId, $skipUnitContext) {
                if ($skipUnitContext || !$user || !$unitId) {
                    return [
                        'has_rekening' => true,
                        'missing_rekening' => false,
                        'rekening_count' => 0,
                    ];
                }

                try {
                    if (!SchemaCache::hasTable('rekening_banks')) {
                        return [
                            'has_rekening' => true,
                            'missing_rekening' => false,
                            'rekening_count' => 0,
                        ];
                    }

                    return Cache::remember("inertia_v1_kas_bank_{$unitId}", 300, function () use ($unitId) {
                        $count = \App\Models\RekeningBank::where('unit_sppg_id', $unitId)
                            ->where('status_aktif', true)
                            ->where(function ($q) {
                                $q->where(function ($q2) {
                                    $q2->whereNotNull('nomor_virtual_account')->where('nomor_virtual_account', '!=', '');
                                })->orWhere(function ($q2) {
                                    $q2->whereNotNull('nomor_rekening')->where('nomor_rekening', '!=', '');
                                });
                            })
                            ->count();

                        return [
                            'has_rekening' => $count > 0,
                            'missing_rekening' => $count === 0,
                            'rekening_count' => $count,
                        ];
                    });
                } catch (\Throwable) {
                    return [
                        'has_rekening' => true,
                        'missing_rekening' => false,
                        'rekening_count' => 0,
                    ];
                }
            },
            'periodes' => function () use ($user, $unitId, $skipUnitContext) {
                if ($skipUnitContext || !$user || !$unitId) {
                    return [];
                }

                try {
                    if (!SchemaCache::hasTable('periodes')) {
                        return [];
                    }

                    return Cache::remember("inertia_v1_periodes_{$unitId}", 300, function () use ($unitId) {
                        return \App\Models\Periode::getUntukDropdown($unitId)->map(function ($p) {
                            return [
                                'id'                => $p->id,
                                'nomor_periode'     => $p->nomor_periode,
                                'tanggal_mulai'     => $p->tanggal_mulai ? $p->tanggal_mulai->format('Y-m-d') : null,
                                'tanggal_selesai'   => $p->tanggal_selesai ? $p->tanggal_selesai->format('Y-m-d') : null,
                                'status'            => $p->status,
                                'is_penyesuaian'    => (bool) $p->is_penyesuaian,
                                'tampilkan_di_list' => (bool) $p->tampilkan_di_list,
                            ];
                        })->values()->all();
                    });
                } catch (\Throwable) {
                    return [];
                }
            },
            'periodeAlert' => function () use ($user, $unitId, $skipUnitContext) {
                if ($skipUnitContext || !$user || !$unitId) {
                    return null;
                }

                try {
                    $cached = Cache::remember("inertia_v1_periode_alert_v2_{$unitId}", 120, function () use ($unitId) {
                        return $this->getPeriodeExpirationAlert($unitId) ?? ['_empty' => true];
                    });

                    return (!is_array($cached) || !empty($cached['_empty'])) ? null : $cached;
                } catch (\Throwable) {
                    return null;
                }
            },
            'laporanHarianWarning' => fn () => (!$skipUnitContext && $user && $unitId)
                ? Cache::remember("inertia_v1_lh_warn_{$unitId}", 300, fn () => $this->getLaporanHarianDokumentasiWarning($unitId))
                : null,
            'supplierWarning' => fn () => (!$skipUnitContext && $user && $unitId)
                ? Cache::remember("inertia_v1_supplier_warn_{$unitId}", 300, fn () => $this->getSupplierWarning($unitId))
                : null,
            'kpmSpkWarning' => fn () => (!$skipUnitContext && $user && $unitId)
                ? Cache::remember("inertia_v1_kpm_spk_warn_{$unitId}", 300, fn () => $this->getKpmSpkWarning($unitId))
                : null,
            'bnbaWarning' => fn () => (!$skipUnitContext && $user && $unitId)
                ? Cache::remember("inertia_v1_bnba_warn_{$unitId}", 300, fn () => $this->getBnbaWarning($unitId))
                : null,
            'setupMandatoryWarning' => fn () => (!$skipUnitContext && $user && $unitId)
                ? Cache::remember("inertia_v1_setup_warn_{$unitId}", 300, fn () => $this->getSetupMandatoryWarning($unitId))
                : null,
            'yayasanMitraWarning' => fn () => (!$skipUnitContext && $user && $unitSppg)
                ? [
                    'missing_yayasan' => $unitSppg->missingYayasanFields(),
                    'missing_mitra' => $unitSppg->missingMitraFields(),
                    'has_warning' => count($unitSppg->missingYayasanFields()) > 0 || count($unitSppg->missingMitraFields()) > 0,
                ]
                : null,
            'persuratanWarning' => fn () => (!$skipUnitContext && $user && $unitId)
                ? Cache::remember("inertia_v1_persuratan_warn_{$unitId}", 180, fn () => $this->getPersuratanWarning($unitId))
                : null,
            'giziManualDokumenWarning' => fn () => (!$skipUnitContext && $user && $unitId)
                ? Cache::remember("inertia_v1_gizi_manual_warn_{$unitId}", 300, fn () => $this->getGiziManualDokumenWarning($unitId))
                : null,
            'keuanganPendingCount' => function () use ($user, $unitId, $skipUnitContext) {
                if ($skipUnitContext || !$user || !$unitId || !SchemaCache::hasTable('transaksi_keuangans')) {
                    return 0;
                }
                return Cache::remember("inertia_v1_keuangan_pending_{$unitId}", 180, function () use ($unitId) {
                    try {
                        $baseQuery = \App\Models\TransaksiKeuangan::where('unit_sppg_id', $unitId)
                            ->whereIn('status', ['Tertunda', 'Ditunda']);

                        if (!SchemaCache::hasColumn('transaksi_keuangans', 'batch_uuid')) {
                            return (int) $baseQuery->count();
                        }

                        $singleCount = (clone $baseQuery)
                            ->where(function ($q) {
                                $q->whereNull('batch_uuid')->orWhere('batch_uuid', '');
                            })
                            ->count();

                        $batchCount = (clone $baseQuery)
                            ->whereNotNull('batch_uuid')
                            ->where('batch_uuid', '!=', '')
                            ->distinct()
                            ->count('batch_uuid');

                        return (int) ($singleCount + $batchCount);
                    } catch (\Throwable) {
                        return 0;
                    }
                });
            },
        ];
    }

    /**
     * Hitung ringkasan surat/disposisi yang masih perlu tindak lanjut agar tidak ada yang terlewat.
     *
     * @return array<string, mixed>|null
     */
    protected function getPersuratanWarning(?int $unitId = null): ?array
    {
        if (!$unitId || !SchemaCache::hasTable('surats')) {
            return null;
        }

        $today = \Illuminate\Support\Carbon::today();
        $soonEnd = \Illuminate\Support\Carbon::today()->addDays(3);

        $openSurats = \App\Models\Surat::with(['disposisis:id,surat_id,status_disposisi'])
            ->where('unit_sppg_id', $unitId)
            ->whereNotIn('status', ['selesai', 'diarsipkan'])
            ->where(function ($q) {
                $q->where('perlu_tindak_lanjut', true)
                    ->orWhereIn('status', \App\Models\Surat::OPEN_FOLLOWUP_STATUSES)
                    ->orWhereHas('disposisis', function ($dq) {
                        $dq->whereIn('status_disposisi', ['menunggu', 'dibaca', 'dikerjakan']);
                    });
            })
            ->orderByRaw('batas_tindak_lanjut IS NULL, batas_tindak_lanjut ASC')
            ->get(['id', 'nomor_surat', 'perihal', 'status', 'batas_tindak_lanjut', 'perlu_tindak_lanjut']);

        $overdueCount = 0;
        $dueSoonCount = 0;
        $previewTitles = [];

        foreach ($openSurats as $surat) {
            if ($surat->batas_tindak_lanjut) {
                $deadline = \Illuminate\Support\Carbon::parse($surat->batas_tindak_lanjut)->startOfDay();
                if ($deadline->lt($today)) {
                    $overdueCount++;
                } elseif ($deadline->lte($soonEnd)) {
                    $dueSoonCount++;
                }
            }
            if (count($previewTitles) < 4) {
                $previewTitles[] = trim((string) ($surat->perihal ?: $surat->nomor_surat));
            }
        }

        $openCount = $openSurats->count();

        return [
            'has_warning' => $openCount > 0,
            'open_count' => $openCount,
            'overdue_count' => $overdueCount,
            'due_soon_count' => $dueSoonCount,
            'preview_titles' => $previewTitles,
        ];
    }

    /**
     * Hitung status kelengkapan Data Master Supplier untuk SPPG aktif.
     *
     * @return array<string, mixed>|null
     */
    protected function getSupplierWarning(?int $unitId = null): ?array
    {
        if (!$unitId) {
            return null;
        }

        try {
            if (!SchemaCache::hasTable('suppliers')) {
                return null;
            }

            $suppliers = \App\Models\Supplier::where('unit_sppg_id', $unitId)
                ->get([
                    'id',
                    'nama_usaha',
                    'jenis_supplier',
                    'nib',
                    'nib_file_uuid',
                    'nama_sesuai_nib',
                    'npwp',
                    'npwp_file_uuid',
                    'nama_bank',
                    'nomor_rekening',
                    'nama_pemilik_rekening',
                    'pks_file_uuid',
                ]);

            $totalCount = $suppliers->count();
            $incompleteNames = [];
            $missingPksNames = [];
            foreach ($suppliers as $supplier) {
                if (count(\App\Models\Supplier::missingRequiredFieldsFor($supplier)) > 0) {
                    $incompleteNames[] = trim((string) ($supplier->nama_usaha ?: ('Supplier #' . $supplier->id)));
                }
                if (trim((string) ($supplier->pks_file_uuid ?? '')) === '') {
                    $missingPksNames[] = trim((string) ($supplier->nama_usaha ?: ('Supplier #' . $supplier->id)));
                }
            }
            $incompleteCount = count($incompleteNames);
            $missingPksCount = count($missingPksNames);

            return [
                'has_warning' => ($totalCount === 0 || $incompleteCount > 0 || $missingPksCount > 0),
                'is_empty' => ($totalCount === 0),
                'total_count' => $totalCount,
                'incomplete_count' => $incompleteCount,
                'incomplete_names' => array_slice($incompleteNames, 0, 5),
                'missing_pks_count' => $missingPksCount,
                'missing_pks_names' => array_slice($missingPksNames, 0, 5),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Hitung KPM aktif yang belum mengunggah berkas PDF SPK tertandatangan.
     *
     * @return array<string, mixed>|null
     */
    protected function getKpmSpkWarning(?int $unitId = null): ?array
    {
        if (!$unitId) {
            return null;
        }

        try {
            if (!SchemaCache::hasTable('kelompok_penerima_manfaat')) {
                return null;
            }

            $totalCount = \App\Models\KelompokPenerimaManfaat::where('unit_sppg_id', $unitId)->count();

            $missingQuery = \App\Models\KelompokPenerimaManfaat::where('unit_sppg_id', $unitId)
                ->where('is_aktif', true)
                ->where(function ($q) {
                    $q->whereNull('pks_file_uuid')->orWhere('pks_file_uuid', '');
                });

            $missingCount = (clone $missingQuery)->count();
            $missingNames = $missingCount > 0
                ? (clone $missingQuery)->orderBy('id')->limit(5)->pluck('nama_kelompok')->filter()->values()->all()
                : [];

            $bnbaDiffCount = 0;
            $bnbaDiffNames = [];
            if ($totalCount > 0 && SchemaCache::hasTable('bnba_penerima_manfaat')) {
                $activeKpms = \App\Models\KelompokPenerimaManfaat::where('unit_sppg_id', $unitId)
                    ->where('is_aktif', true)
                    ->with('rincian')
                    ->orderBy('id', 'asc')
                    ->get();

                if ($activeKpms->isNotEmpty()) {
                    $kpmIds = $activeKpms->pluck('id')->all();
                    $aggRows = \App\Models\BnbaPenerimaManfaat::withoutGlobalScopes()
                        ->whereIn('kelompok_penerima_manfaat_id', $kpmIds)
                        ->whereNull('deleted_at')
                        ->selectRaw("kelompok_penerima_manfaat_id, TRIM(COALESCE(sub_kategori, '')) as sub_kategori, UPPER(TRIM(COALESCE(jenis_kelamin, ''))) as jk, COUNT(*) as cnt")
                        ->groupByRaw("kelompok_penerima_manfaat_id, TRIM(COALESCE(sub_kategori, '')), UPPER(TRIM(COALESCE(jenis_kelamin, '')))")
                        ->get();

                    $bnbaAggMap = [];
                    foreach ($aggRows as $ar) {
                        $kid = (int) $ar->kelompok_penerima_manfaat_id;
                        $sheet = trim((string) $ar->sub_kategori);
                        if ($sheet === '') {
                            continue;
                        }
                        $jk = strtoupper(trim((string) $ar->jk));
                        if (!isset($bnbaAggMap[$kid][$sheet])) {
                            $bnbaAggMap[$kid][$sheet] = ['l' => 0, 'p' => 0, 'unknown' => 0, 'total' => 0];
                        }
                        $cnt = (int) $ar->cnt;
                        if ($jk === 'L') {
                            $bnbaAggMap[$kid][$sheet]['l'] += $cnt;
                        } elseif ($jk === 'P') {
                            $bnbaAggMap[$kid][$sheet]['p'] += $cnt;
                        } else {
                            $bnbaAggMap[$kid][$sheet]['unknown'] += $cnt;
                        }
                        $bnbaAggMap[$kid][$sheet]['total'] += $cnt;
                    }

                    foreach ($activeKpms as $kpm) {
                        $comp = \App\Http\Controllers\KelompokPenerimaManfaatController::buildBnbaSyncComparison(
                            $kpm,
                            $bnbaAggMap[$kpm->id] ?? []
                        );
                        if (!empty($comp['has_diff'])) {
                            $bnbaDiffCount++;
                            if (count($bnbaDiffNames) < 5) {
                                $bnbaDiffNames[] = $kpm->nama_kelompok;
                            }
                        }
                    }
                }
            }

            return [
                'is_empty' => $totalCount === 0,
                'has_warning' => $totalCount === 0 || $missingCount > 0 || $bnbaDiffCount > 0,
                'missing_spk_count' => $missingCount,
                'missing_spk_names' => $missingNames,
                'bnba_diff_count' => $bnbaDiffCount,
                'bnba_diff_names' => $bnbaDiffNames,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Periksa KPM aktif yang data BNBA-nya belum diisi sama sekali atau belum lengkap sesuai target penerima.
     *
     * @return array<string, mixed>|null
     */
    protected function getBnbaWarning(?int $unitId = null): ?array
    {
        if (!$unitId) {
            return null;
        }

        try {
            if (!SchemaCache::hasTable('kelompok_penerima_manfaat') || !SchemaCache::hasTable('bnba_penerima_manfaat')) {
                return null;
            }

            $activeKpms = \App\Models\KelompokPenerimaManfaat::query()
                ->where('unit_sppg_id', $unitId)
                ->where('is_aktif', true)
                ->with('rincian')
                ->orderBy('id', 'asc')
                ->get(['id', 'nama_kelompok', 'kategori', 'jumlah_kader', 'total_penerima']);

            if ($activeKpms->isEmpty()) {
                return [
                    'has_warning' => false,
                    'total_kpm' => 0,
                    'empty_count' => 0,
                    'incomplete_count' => 0,
                    'warning_kpm_count' => 0,
                    'preview_names' => [],
                ];
            }

            $aggRows = \App\Models\BnbaPenerimaManfaat::query()
                ->withoutGlobalScopes()
                ->where('unit_sppg_id', $unitId)
                ->whereNull('deleted_at')
                ->selectRaw("kelompok_penerima_manfaat_id, TRIM(COALESCE(sub_kategori, '')) as sub_kategori, COUNT(*) as total")
                ->groupByRaw("kelompok_penerima_manfaat_id, TRIM(COALESCE(sub_kategori, ''))")
                ->get();

            $countsByKpm = [];
            foreach ($aggRows as $ar) {
                $kid = (int) $ar->kelompok_penerima_manfaat_id;
                $sub = (string) $ar->sub_kategori;
                $countsByKpm[$kid][$sub] = (int) $ar->total;
            }

            $emptyNames = [];
            $incompleteNames = [];
            foreach ($activeKpms as $kpm) {
                $target = (int) $kpm->total_penerima;
                $isPosyandu = \App\Models\BnbaPenerimaManfaat::resolveSatuanType($kpm->kategori) === 'posyandu';
                $validSheets = array_flip(array_keys(\App\Models\BnbaPenerimaManfaat::getSchemaForKelompok($kpm)['sheets']));
                $filled = 0;
                foreach ($countsByKpm[$kpm->id] ?? [] as $sub => $cnt) {
                    if (!isset($validSheets[$sub])) {
                        continue;
                    }
                    if ($isPosyandu && \App\Models\BnbaPenerimaManfaat::detectSubKategoriKind($sub) === 'kader') {
                        continue;
                    }
                    $filled += $cnt;
                }

                if ($filled === 0) {
                    $emptyNames[] = $kpm->nama_kelompok;
                } elseif ($target > 0 && $filled < $target) {
                    $incompleteNames[] = $kpm->nama_kelompok;
                }
            }

            $emptyCount = count($emptyNames);
            $incompleteCount = count($incompleteNames);
            $warningCount = $emptyCount + $incompleteCount;

            return [
                'has_warning' => $warningCount > 0,
                'total_kpm' => $activeKpms->count(),
                'empty_count' => $emptyCount,
                'incomplete_count' => $incompleteCount,
                'warning_kpm_count' => $warningCount,
                'preview_names' => array_slice(array_merge($emptyNames, $incompleteNames), 0, 5),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Periksa kelengkapan data wajib awal unit SPPG: Periode, Petugas (Pengawas Keuangan, Pengawas Gizi, Relawan), dan Saldo Awal.
     *
     * @return array<string, mixed>|null
     */
    protected function getSetupMandatoryWarning(?int $unitId = null): ?array
    {
        if (!$unitId) {
            return null;
        }

        try {
            $missingPeriode = SchemaCache::hasTable('periodes')
                && !\App\Models\Periode::where('unit_sppg_id', $unitId)->exists();

            $missingPetugasRoles = [];
            if (SchemaCache::hasTable('petugas')) {
                $jabatans = \App\Models\Petugas::where('unit_sppg_id', $unitId)
                    ->where('status', 'Aktif')
                    ->pluck('jabatan')
                    ->map(fn ($j) => \App\Models\Petugas::normalizeJabatan($j))
                    ->unique()
                    ->values()
                    ->all();

                if (!in_array(\App\Models\Petugas::JABATAN_PENGAWAS_KEUANGAN, $jabatans, true)) {
                    $missingPetugasRoles[] = 'Pengawas Keuangan';
                }
                if (!in_array(\App\Models\Petugas::JABATAN_PENGAWAS_GIZI, $jabatans, true)) {
                    $missingPetugasRoles[] = 'Pengawas Gizi';
                }
                $nonRelawan = [
                    \App\Models\Petugas::JABATAN_KEPALA_SPPG,
                    \App\Models\Petugas::JABATAN_PENGAWAS_KEUANGAN,
                    \App\Models\Petugas::JABATAN_PENGAWAS_GIZI,
                ];
                $hasRelawan = collect($jabatans)->contains(fn ($j) => $j !== '' && !in_array($j, $nonRelawan, true));
                if (!$hasRelawan) {
                    $missingPetugasRoles[] = 'Relawan';
                }
            }
            $missingPetugas = count($missingPetugasRoles) > 0;

            $missingSaldoAwal = SchemaCache::hasTable('keuangan_saldo_awals')
                && !\App\Models\KeuanganSaldoAwal::where('unit_sppg_id', $unitId)->exists();

            $missingProposal = SchemaCache::hasTable('proposals')
                && !\App\Models\Proposal::where('unit_sppg_id', $unitId)
                    ->where('is_completed', true)
                    ->exists();

            return [
                'missing_periode' => $missingPeriode,
                'missing_petugas' => $missingPetugas,
                'missing_petugas_roles' => $missingPetugasRoles,
                'missing_saldo_awal' => $missingSaldoAwal,
                'missing_proposal' => $missingProposal,
                'has_warning' => $missingPeriode || $missingPetugas || $missingSaldoAwal || $missingProposal,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Periksa kelengkapan 4 dokumen wajib untuk Work Order metode manual
     * (PO Bahan Pangan, Food Cost, Kandungan Gizi, Catatan Kerja).
     */
    protected function getGiziManualDokumenWarning(?int $unitId = null): ?array
    {
        if (!$unitId) {
            return null;
        }

        try {
            if (!SchemaCache::hasTable('work_orders') || !SchemaCache::hasColumn('work_orders', 'manual_dokumen')) {
                return null;
            }

            $manualWos = \App\Models\WorkOrder::where('unit_sppg_id', $unitId)
                ->where('metode_wo', 'manual')
                ->orderBy('tanggal_distribusi', 'desc')
                ->get(['id', 'nomor_wo', 'nama_menu', 'tanggal_distribusi', 'manual_dokumen']);

            $requiredSlots = ['po_bahan', 'food_cost', 'kandungan_gizi', 'catatan_kerja'];
            $incompleteCount = 0;
            $incompleteMenus = [];

            foreach ($manualWos as $wo) {
                $docs = is_array($wo->manual_dokumen) ? $wo->manual_dokumen : [];
                $missingCount = 0;
                foreach ($requiredSlots as $slot) {
                    if (empty($docs[$slot]['path'])) {
                        $missingCount++;
                    }
                }
                if ($missingCount > 0) {
                    $incompleteCount++;
                    if (count($incompleteMenus) < 5) {
                        $incompleteMenus[] = [
                            'id' => $wo->id,
                            'nomor_wo' => $wo->nomor_wo,
                            'nama_menu' => $wo->nama_menu,
                            'missing_count' => $missingCount,
                        ];
                    }
                }
            }

            return [
                'has_warning' => $incompleteCount > 0,
                'incomplete_count' => $incompleteCount,
                'total_manual_count' => $manualWos->count(),
                'incomplete_menus' => $incompleteMenus,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Hitung jumlah tanggal WO di periode aktif saat ini (hingga hari ini)
     * yang dokumentasi fotonya belum diisi (0) atau belum lengkap (< 4 foto).
     */
    protected function getLaporanHarianDokumentasiWarning(?int $unitId = null): ?array
    {
        if (!$unitId) {
            return null;
        }

        try {
            if (!SchemaCache::hasTable('periodes') || !SchemaCache::hasTable('work_orders')) {
                return null;
            }

            $tz = config('app.timezone', 'Asia/Makassar') ?: 'Asia/Makassar';
            $todayStr = \Illuminate\Support\Carbon::now($tz)->format('Y-m-d');

            $periodes = \App\Models\Periode::getUntukDropdown($unitId);
            $activePeriode = $periodes->first(function ($p) use ($todayStr) {
                $s = $p->tanggal_mulai?->format('Y-m-d');
                $e = $p->tanggal_selesai?->format('Y-m-d');
                return $s && $e && $todayStr >= $s && $todayStr <= $e;
            });

            if (!$activePeriode) {
                return [
                    'incomplete_count' => 0,
                    'empty_count' => 0,
                    'partial_count' => 0,
                    'periode_nomor' => null,
                ];
            }

            $startStr = $activePeriode->tanggal_mulai->format('Y-m-d');
            $endStr = min($todayStr, $activePeriode->tanggal_selesai->format('Y-m-d'));

            $wos = \App\Models\WorkOrder::where('unit_sppg_id', $unitId)
                ->whereDate('tanggal_distribusi', '>=', $startStr)
                ->whereDate('tanggal_distribusi', '<=', $endStr)
                ->withCount(['files as dokumentasi_count' => fn ($q) => $q->where('category', 'wo_dokumentasi')])
                ->get(['id', 'tanggal_distribusi']);

            $emptyCount = 0;
            $partialCount = 0;
            foreach ($wos as $wo) {
                $cnt = (int) ($wo->dokumentasi_count ?? 0);
                if ($cnt === 0) {
                    $emptyCount++;
                } elseif ($cnt < 4) {
                    $partialCount++;
                }
            }

            return [
                'incomplete_count' => $emptyCount + $partialCount,
                'empty_count' => $emptyCount,
                'partial_count' => $partialCount,
                'periode_nomor' => $activePeriode->nomor_periode,
                'tanggal_mulai' => $startStr,
                'tanggal_selesai' => $activePeriode->tanggal_selesai->format('Y-m-d'),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Cek apakah masa periode saat ini sudah mau habis (H-1 / H-0 / telah lewat)
     * dan pengguna BELUM membuat periode berikutnya (akan datang).
     *
     * @return array|null
     */
    protected function getPeriodeExpirationAlert(?int $unitId = null): ?array
    {
        if (!$unitId) {
            return null;
        }

        $today = \Illuminate\Support\Carbon::today();
        $query = \App\Models\Periode::where('unit_sppg_id', $unitId)->orderBy('nomor_periode', 'asc');
        $periodes = $query->get();

        if ($periodes->isEmpty()) {
            return null;
        }

        // Cari periode aktif (hari ini dalam rentang tanggal)
        $activePeriode = $periodes->first(function ($p) use ($today) {
            return $today->between($p->tanggal_mulai, $p->tanggal_selesai);
        });

        // Jika tidak ada yang aktif, gunakan periode terakhir yang sudah selesai
        $targetPeriode = $activePeriode ?: $periodes->last();

        if (!$targetPeriode) {
            return null;
        }

        // Cek apakah SUDAH ADA periode yang akan datang (dari collection $periodes tanpa query tambahan):
        $hasUpcoming = $periodes->contains(function ($p) use ($targetPeriode, $today) {
            if ($p->id === $targetPeriode->id || !$p->tanggal_mulai) {
                return false;
            }
            return $p->tanggal_mulai->gt($targetPeriode->tanggal_selesai) || $p->tanggal_mulai->gt($today);
        });

        // KONDISI UTAMA: Muncul HANYA jika pengguna BELUM membuatkan periode yang akan datang
        if ($hasUpcoming) {
            return null;
        }

        // Hitung sisa hari dari hari ini ke tanggal_selesai periode target:
        // Misal selesai 2026-11-01:
        // - Hari ini 2026-10-31: diff = 1 (H-1)
        // - Hari ini 2026-11-01: diff = 0 (H-0 / hari terakhir)
        // - Hari ini 2026-11-02: diff = -1 (sudah berakhir 1 hari yang lalu)
        if ($today->lte($targetPeriode->tanggal_selesai)) {
            $daysRemaining = (int) $today->diffInDays($targetPeriode->tanggal_selesai);
        } else {
            $daysRemaining = -((int) $targetPeriode->tanggal_selesai->diffInDays($today));
        }

        // KONDISI WAKTU: Mulai saat ketika masa periode sudah mau habis (h-1)
        // Jika sisa hari > 1 (misal H-2, H-3, dst), jangan munculkan
        if ($daysRemaining > 1) {
            return null;
        }

        $nextNomor = ((int) ($periodes->max('nomor_periode') ?? 0)) + 1;

        $tglMulaiIndo = $targetPeriode->tanggal_mulai
            ? $targetPeriode->tanggal_mulai->locale('id')->translatedFormat('d F Y')
            : '-';
        $tglSelesaiIndo = $targetPeriode->tanggal_selesai
            ? $targetPeriode->tanggal_selesai->locale('id')->translatedFormat('d F Y')
            : '-';

        return [
            'should_show'           => true,
            'periode_id'            => $targetPeriode->id,
            'nomor_periode'         => $targetPeriode->nomor_periode,
            'tanggal_mulai'         => $targetPeriode->tanggal_mulai?->format('Y-m-d'),
            'tanggal_selesai'       => $targetPeriode->tanggal_selesai?->format('Y-m-d'),
            'tanggal_mulai_indo'    => $tglMulaiIndo,
            'tanggal_selesai_indo'  => $tglSelesaiIndo,
            'days_remaining'        => $daysRemaining,
            'is_expired'            => $daysRemaining < 0,
            'is_last_day'           => $daysRemaining === 0,
            'is_h_minus_1'          => $daysRemaining === 1,
            'next_nomor_periode'    => $nextNomor,
        ];
    }
}
