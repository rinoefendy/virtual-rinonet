<?php

namespace App\Usecase\Ops;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LogbookUsecase
{
    public const JOB_TYPES = [
        'INSTALASI' => 'Instalasi',
        'MAINTENANCE' => 'Maintenance',
        'SCHEDULE' => 'Schedule',
        'STATUS_PELANGGAN' => 'Status Pelanggan',
        'AMBIL_MODEM' => 'Ambil Modem',
    ];

    public const SUB_TYPE_GROUPS = [
        'INSTALASI' => ['CCTV', 'Pasang Baru', 'Pindah Posisi Modem', 'Pindah Rumah'],
        'MAINTENANCE' => ['Maintenance', 'STB', 'Whatsapp'],
        'SCHEDULE' => ['Pengerjaan ODP', 'Pengoptimalan Jalur', 'Unspec'],
        'STATUS_PELANGGAN' => ['Berhenti Berlangganan', 'Berhenti Sementara', 'Berlangganan Kembali'],
        'AMBIL_MODEM' => ['Ambil Modem'],
    ];

    public const MODEM_STATUSES = [
        'Tersedia',
        'Menunggu Konfirmasi Selesai',
        'Menunggu Konfirmasi Bermasalah',
        'Perlu Konfirmasi Admin',
        'Selesai',
        'Bermasalah',
    ];

    public function getModemBadgeCount(bool $canManage): int
    {
        $q = DB::table('work_logs')->where('job_type', 'AMBIL_MODEM');
        if ($canManage) {
            return $q->whereIn('modem_status', [
                'Menunggu Konfirmasi Selesai',
                'Menunggu Konfirmasi Bermasalah',
                'Perlu Konfirmasi Admin',
            ])->count();
        }

        return $q->where(function ($w) {
            $w->where('modem_status', 'Tersedia')
                ->orWhere(function ($w2) {
                    $w2->whereNull('modem_status')->whereIn('status', ['open', 'in_progress']);
                });
        })->count();
    }

    public function getAmbilModemData(array $filters, int $userId): array
    {
        $search = trim((string) ($filters['q'] ?? '')) ?: null;
        $areaId = ! empty($filters['area_id']) ? (int) $filters['area_id'] : null;
        $offBulan = trim((string) ($filters['off_bulan'] ?? '')) ?: null;
        $modemStatus = trim((string) ($filters['modem_status'] ?? '')) ?: null;
        $today = now('Asia/Jakarta')->toDateString();
        $curMonthStart = now('Asia/Jakarta')->startOfMonth()->toDateString();
        $curMonthEnd = now('Asia/Jakarta')->endOfMonth()->toDateString();

        $query = DB::table('work_logs as wl')
            ->where('wl.job_type', 'AMBIL_MODEM')
            ->select('wl.*');

        if ($areaId) {
            $query->where('wl.area_id', $areaId);
        }
        if ($offBulan) {
            $query->where('wl.off_bulan', $offBulan);
        }
        if ($modemStatus === 'menunggu_konfirmasi') {
            $query->whereIn('wl.modem_status', [
                'Menunggu Konfirmasi Selesai',
                'Menunggu Konfirmasi Bermasalah',
                'Perlu Konfirmasi Admin',
            ]);
        } elseif ($modemStatus === 'jatuh_tempo') {
            $query->where('wl.modem_status', 'Tersedia')
                ->whereNotNull('wl.next_visit_date')
                ->where('wl.next_visit_date', '<=', $today);
        } elseif ($modemStatus && in_array($modemStatus, self::MODEM_STATUSES, true)) {
            $query->where('wl.modem_status', $modemStatus);
        }

        if ($search) {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(wl.customer_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(wl.area_name, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(wl.off_bulan, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(wl.notes, \'\')) LIKE ?', [$term]);
            });
        }

        // Urutan prioritas: Menunggu Konfirmasi -> Jatuh Tempo Jadwal Ulang -> Tersedia Baru -> Tersedia Menunggu 2 Minggu -> Selesai -> Bermasalah
        $query->orderByRaw("
            CASE
                WHEN wl.modem_status IN ('Menunggu Konfirmasi Selesai','Menunggu Konfirmasi Bermasalah','Perlu Konfirmasi Admin') THEN 0
                WHEN COALESCE(wl.modem_status, 'Tersedia') = 'Tersedia' AND wl.next_visit_date IS NOT NULL AND wl.next_visit_date <= ? THEN 1
                WHEN COALESCE(wl.modem_status, 'Tersedia') = 'Tersedia' AND wl.next_visit_date IS NULL THEN 2
                WHEN COALESCE(wl.modem_status, 'Tersedia') = 'Tersedia' THEN 3
                WHEN wl.modem_status = 'Selesai' THEN 4
                ELSE 5
            END ASC
        ", [$today])
            ->orderByDesc('wl.work_date')
            ->orderByDesc('wl.id');

        $paginator = $query->paginate(25)->withQueryString();
        $pageItems = collect($paginator->items());
        $logIds = $pageItems->pluck('id')->all();

        $notesByLog = $logIds !== []
            ? DB::table('modem_visit_notes')
                ->whereIn('work_log_id', $logIds)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->map(function ($n) {
                    $dt = Carbon::parse($n->created_at)->timezone('Asia/Jakarta')->locale('id');
                    $n->date_label = $dt->translatedFormat('j M Y · H:i');
                    // Bersihkan prefix status berulang dari data arsip lama (mis. "(Memerlukan Konfirmasi Admin) ...")
                    $cleaned = preg_replace('/^\s*[\(\[]\s*(?:memerlukan|perlu|menunggu)?\s*konfirmasi\s*admin[^)\]]*[\)\]]\s*/i', '', (string) $n->note);
                    $n->note_clean = trim((string) $cleaned) ?: trim((string) $n->note);

                    return $n;
                })
                ->groupBy('work_log_id')
            : collect();

        $modemLogs = $pageItems->map(function ($log) use ($notesByLog, $today) {
            $log->modem_status = $log->modem_status ?: ($log->status === 'completed' ? 'Selesai' : ($log->status === 'cancelled' ? 'Bermasalah' : 'Tersedia'));
            $log->visit_notes = ($notesByLog->get($log->id) ?? collect())->values()->all();
            $log->is_due = $log->modem_status === 'Tersedia' && $log->next_visit_date && $log->next_visit_date <= $today;
            $log->next_visit_label = $log->next_visit_date
                ? Carbon::parse($log->next_visit_date)->locale('id')->translatedFormat('j M Y')
                : null;
            $log->wa_clean = $log->whatsapp ? preg_replace('/[^0-9]/', '', (string) $log->whatsapp) : null;
            if ($log->wa_clean && str_starts_with($log->wa_clean, '0')) {
                $log->wa_clean = '62'.substr($log->wa_clean, 1);
            }
            $log->safe_gmaps = $this->sanitizeUrl($log->gmaps_url);

            return $log;
        })->all();

        $modemStats = DB::table('work_logs')
            ->where('job_type', 'AMBIL_MODEM')
            ->selectRaw("
                SUM(CASE WHEN COALESCE(modem_status, 'Tersedia') = 'Tersedia' THEN 1 ELSE 0 END) as tersedia,
                SUM(CASE WHEN modem_status IN ('Menunggu Konfirmasi Selesai','Menunggu Konfirmasi Bermasalah','Perlu Konfirmasi Admin') THEN 1 ELSE 0 END) as menunggu_konfirmasi,
                SUM(CASE WHEN modem_status = 'Selesai' AND COALESCE(completed_at::date, work_date) BETWEEN ? AND ? THEN 1 ELSE 0 END) as selesai_bulan_ini,
                SUM(CASE WHEN modem_status = 'Selesai' THEN 1 ELSE 0 END) as selesai_total,
                SUM(CASE WHEN modem_status = 'Bermasalah' THEN 1 ELSE 0 END) as bermasalah,
                SUM(CASE WHEN COALESCE(modem_status, 'Tersedia') = 'Tersedia' AND next_visit_date IS NOT NULL AND next_visit_date <= ? THEN 1 ELSE 0 END) as jatuh_tempo
            ", [$curMonthStart, $curMonthEnd, $today])
            ->first();

        $offBulanOptions = DB::table('work_logs')
            ->where('job_type', 'AMBIL_MODEM')
            ->whereNotNull('off_bulan')
            ->where('off_bulan', '!=', '')
            ->distinct()
            ->orderBy('off_bulan')
            ->pluck('off_bulan')
            ->all();

        $modemAreaIds = DB::table('work_logs')
            ->where('job_type', 'AMBIL_MODEM')
            ->whereNotNull('area_id')
            ->distinct()
            ->pluck('area_id')
            ->all();

        $allActiveAreas = DB::table('areas')->where('is_active', true)->orderBy('name')->get()->all();
        $modemAreas = $modemAreaIds !== []
            ? DB::table('areas')->whereIn('id', $modemAreaIds)->where('is_active', true)->orderBy('name')->get()->all()
            : $allActiveAreas;

        return [
            'modemLogs' => $modemLogs,
            'modemPaginator' => $paginator,
            'modemStats' => $modemStats,
            'modemStatusFilter' => $modemStatus,
            'offBulanFilter' => $offBulan,
            'offBulanOptions' => $offBulanOptions,
            'areaId' => $areaId,
            'search' => $search,
            'areas' => $allActiveAreas,
            'modemAreas' => $modemAreas,
            'technicians' => DB::table('employees')->where('status', 'active')->selectRaw("employees.*, COALESCE(NULLIF(TRIM(nickname), ''), full_name) as full_name")->orderByDesc('is_technician')->orderByRaw("COALESCE(NULLIF(TRIM(nickname), ''), full_name)")->get()->all(),
            'allEmployees' => DB::table('employees')->selectRaw("employees.*, COALESCE(NULLIF(TRIM(nickname), ''), full_name) as full_name")->orderByDesc('status')->orderByRaw("COALESCE(NULLIF(TRIM(nickname), ''), full_name)")->get()->all(),
            'jobTypes' => self::JOB_TYPES,
            'subTypeGroups' => self::SUB_TYPE_GROUPS,
            'myEmployeeId' => DB::table('employees')->where('user_id', $userId)->value('id'),
        ];
    }

    public function recordModemVisit(int $logId, string $outcome, ?string $note, int $actorUserId): array
    {
        $log = DB::table('work_logs')->where('id', $logId)->where('job_type', 'AMBIL_MODEM')->first();
        if (! $log) {
            return ['ok' => false, 'message' => 'Data tugas ambil modem tidak ditemukan.'];
        }
        if (in_array($log->modem_status, ['Selesai', 'Bermasalah'], true)) {
            return ['ok' => false, 'message' => 'Tugas ambil modem ini sudah ditutup.'];
        }

        $cleanNote = trim((string) $note);
        if ($outcome === 'bermasalah' && $cleanNote === '') {
            return ['ok' => false, 'message' => 'Alasan wajib diisi jika modem tidak bisa diambil / bermasalah.'];
        }

        $now = now('Asia/Jakarta');
        $nextTwoWeeks = $now->copy()->addDays(14)->toDateString();

        [$statusLabel, $newModemStatus, $newWorkStatus, $nextVisitDate, $msg] = match ($outcome) {
            'berhasil' => [
                'Berhasil Diambil',
                'Menunggu Konfirmasi Selesai',
                'in_progress',
                null,
                "Modem {$log->customer_name} ditandai Berhasil Diambil. Menunggu konfirmasi Admin untuk penambahan stok.",
            ],
            'gagal' => [
                'Kunjungan Gagal (Tidak Bertemu)',
                'Tersedia',
                'open',
                $nextTwoWeeks,
                "Kunjungan {$log->customer_name} dicatat gagal. Otomatis dijadwalkan ulang 2 minggu lagi (".$now->copy()->addDays(14)->locale('id')->translatedFormat('j M Y').').',
            ],
            'jadwal_ulang' => [
                'Dijadwalkan Ulang',
                'Tersedia',
                'open',
                $nextTwoWeeks,
                "Kunjungan {$log->customer_name} dijadwalkan ulang otomatis 2 minggu lagi (".$now->copy()->addDays(14)->locale('id')->translatedFormat('j M Y').').',
            ],
            'konfirmasi_admin' => [
                'Perlu Konfirmasi Admin',
                'Perlu Konfirmasi Admin',
                'in_progress',
                null,
                "Tugas {$log->customer_name} ditandai Perlu Konfirmasi Admin.",
            ],
            'bermasalah' => [
                'Tidak Bisa Diambil / Bermasalah',
                'Menunggu Konfirmasi Bermasalah',
                'in_progress',
                null,
                "Laporan tidak bisa diambil untuk {$log->customer_name} dikirim ke Admin untuk ditinjau.",
            ],
            default => [null, null, null, null, 'Pilihan kunjungan tidak valid.'],
        };

        if (! $statusLabel) {
            return ['ok' => false, 'message' => $msg];
        }

        $emp = DB::table('employees')->where('user_id', $actorUserId)->first(['id', 'full_name', 'nickname']);
        $actorName = ($emp && trim((string) ($emp->nickname ?? '')) !== '') ? trim((string) $emp->nickname) : ($emp?->full_name ?: (string) (DB::table('users')->where('id', $actorUserId)->value('name') ?: 'Teknisi'));

        DB::transaction(function () use ($log, $logId, $statusLabel, $cleanNote, $actorName, $newModemStatus, $newWorkStatus, $nextVisitDate, $now, $emp) {
            DB::table('modem_visit_notes')->insert([
                'work_log_id' => $logId,
                'status_label' => $statusLabel,
                'note' => $cleanNote !== '' ? $cleanNote : $statusLabel,
                'actor_name' => $actorName,
                'created_at' => $now,
            ]);

            DB::table('work_logs')->where('id', $logId)->update([
                'modem_status' => $newModemStatus,
                'status' => $newWorkStatus,
                'next_visit_date' => $nextVisitDate,
                'arrived_at' => $log->arrived_at ?: $now,
                'pic_employee_id' => $log->pic_employee_id ?: ($emp ? (int) $emp->id : null),
                'updated_at' => $now,
            ]);
        });

        $this->audit->record('modem_visit_updated', 'work_log', "#{$logId} {$log->customer_name} -> {$newModemStatus}");

        return ['ok' => true, 'message' => $msg];
    }

    public function reviewModemTask(int $logId, string $decision, ?string $adminNote, int $actorUserId): array
    {
        $log = DB::table('work_logs')->where('id', $logId)->where('job_type', 'AMBIL_MODEM')->first();
        if (! $log) {
            return ['ok' => false, 'message' => 'Data tugas ambil modem tidak ditemukan.'];
        }

        $now = now('Asia/Jakarta');
        $actorEmp = DB::table('employees')->where('user_id', $actorUserId)->first(['full_name', 'nickname']);
        $actorName = ($actorEmp && trim((string) ($actorEmp->nickname ?? '')) !== '')
            ? trim((string) $actorEmp->nickname)
            : (string) ($actorEmp?->full_name ?: DB::table('users')->where('id', $actorUserId)->value('name') ?: 'Admin');
        $cleanNote = trim((string) $adminNote);

        if ($decision === 'approve_done') {
            $wasCompleted = $log->status === 'completed' && $log->modem_status === 'Selesai';
            DB::transaction(function () use ($logId, $now, $actorName, $cleanNote) {
                DB::table('work_logs')->where('id', $logId)->update([
                    'modem_status' => 'Selesai',
                    'status' => 'completed',
                    'completed_at' => $now,
                    'next_visit_date' => null,
                    'updated_at' => $now,
                ]);
                DB::table('modem_visit_notes')->insert([
                    'work_log_id' => $logId,
                    'status_label' => 'Disetujui Selesai (Admin)',
                    'note' => $cleanNote !== '' ? $cleanNote : 'Modem fisik diterima kantor, stok +1 Modem Bekas dicatat.',
                    'actor_name' => $actorName,
                    'created_at' => $now,
                ]);
            });

            if (! $wasCompleted) {
                $this->inventory->recordModemPickupFromLogbook($logId, (string) $log->customer_name, $actorUserId, $actorName);
            }

            $this->audit->record('modem_review_approved_done', 'work_log', "#{$logId} {$log->customer_name}");

            return ['ok' => true, 'message' => "Pengambilan modem {$log->customer_name} disetujui selesai (+1 Modem Bekas masuk stok)."];
        }

        if ($decision === 'approve_problem') {
            DB::transaction(function () use ($logId, $now, $actorName, $cleanNote) {
                DB::table('work_logs')->where('id', $logId)->update([
                    'modem_status' => 'Bermasalah',
                    'status' => 'cancelled',
                    'next_visit_date' => null,
                    'updated_at' => $now,
                ]);
                DB::table('modem_visit_notes')->insert([
                    'work_log_id' => $logId,
                    'status_label' => 'Ditutup: Tidak Bisa Diambil',
                    'note' => $cleanNote !== '' ? $cleanNote : 'Disetujui Admin bahwa modem tidak memungkinkan untuk diambil.',
                    'actor_name' => $actorName,
                    'created_at' => $now,
                ]);
            });

            $this->audit->record('modem_review_approved_problem', 'work_log', "#{$logId} {$log->customer_name}");

            return ['ok' => true, 'message' => "Tugas {$log->customer_name} ditutup permanen sebagai Tidak Bisa Diambil (tidak dijadwalkan ulang)."];
        }

        if ($decision === 'return_available') {
            DB::transaction(function () use ($logId, $now, $actorName, $cleanNote) {
                DB::table('work_logs')->where('id', $logId)->update([
                    'modem_status' => 'Tersedia',
                    'status' => 'open',
                    'next_visit_date' => null,
                    'updated_at' => $now,
                ]);
                DB::table('modem_visit_notes')->insert([
                    'work_log_id' => $logId,
                    'status_label' => 'Dikembalikan ke Tersedia',
                    'note' => $cleanNote !== '' ? $cleanNote : 'Dikembalikan oleh Admin agar bisa dikunjungi kembali.',
                    'actor_name' => $actorName,
                    'created_at' => $now,
                ]);
            });

            $this->audit->record('modem_review_returned', 'work_log', "#{$logId} {$log->customer_name}");

            return ['ok' => true, 'message' => "Tugas {$log->customer_name} dikembalikan ke status Tersedia."];
        }

        return ['ok' => false, 'message' => 'Keputusan review tidak valid.'];
    }

    public static function resolveCategoryFromSubType(string $subType, ?string $fallback = null): string
    {
        $needle = strtolower(trim($subType));
        foreach (self::SUB_TYPE_GROUPS as $cat => $items) {
            foreach ($items as $item) {
                if (strtolower($item) === $needle) {
                    return $cat;
                }
            }
        }

        return $fallback && isset(self::JOB_TYPES[$fallback]) ? $fallback : 'MAINTENANCE';
    }

    public function __construct(
        private readonly AuditUsecase $audit,
        private readonly InventoryUsecase $inventory
    ) {}

    public function getIndexData(array $filters, int $userId): array
    {
        $rawMonth = trim((string) ($filters['month'] ?? ''));
        $search = trim((string) ($filters['q'] ?? '')) ?: null;
        // Jika sedang mencari teks dan user tidak mengunci bulan tertentu, cari lintas semua bulan
        if ($rawMonth === 'all' || ($rawMonth === '' && $search !== null)) {
            $month = 'all';
        } elseif (preg_match('/^\d{4}-\d{2}$/', $rawMonth)) {
            $month = $rawMonth;
        } else {
            $month = now('Asia/Jakarta')->format('Y-m');
        }

        $jobType = ($filters['job_type'] ?? null) ?: null;
        $status = ($filters['status'] ?? null) ?: null;
        $areaId = ! empty($filters['area_id']) ? (int) $filters['area_id'] : null;
        $technicianId = ! empty($filters['technician_id']) ? (int) $filters['technician_id'] : null;
        $sort = in_array(($filters['sort'] ?? ''), ['newest', 'oldest', 'customer', 'history_desc', 'history_asc'], true) ? $filters['sort'] : 'newest';

        $start = null;
        $end = null;
        if ($month !== 'all') {
            $start = Carbon::parse("{$month}-01")->startOfMonth()->toDateString();
            $end = Carbon::parse("{$month}-01")->endOfMonth()->toDateString();
        }

        $query = DB::table('work_logs as wl')->select('wl.*');

        if ($start && $end) {
            $query->whereBetween('wl.work_date', [$start, $end]);
        }

        if ($jobType && isset(self::JOB_TYPES[$jobType])) {
            $query->where('wl.job_type', $jobType);
        }

        if ($status === 'active') {
            $query->whereIn('wl.status', ['open', 'in_progress']);
        } elseif (in_array($status, ['open', 'in_progress', 'completed', 'cancelled'], true)) {
            $query->where('wl.status', $status);
        }

        if ($areaId) {
            $query->where('wl.area_id', $areaId);
        }

        if ($technicianId) {
            $query->whereExists(function ($sub) use ($technicianId) {
                $sub->select(DB::raw(1))
                    ->from('work_log_technicians as wt_f')
                    ->whereColumn('wt_f.work_log_id', 'wl.id')
                    ->where('wt_f.employee_id', $technicianId);
            });
        }

        if ($search) {
            $term = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($term) {
                $q->whereRaw('LOWER(wl.customer_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(wl.area_name, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(wl.notes, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(wl.completion_notes, \'\')) LIKE ?', [$term])
                    ->orWhereExists(function ($sub) use ($term) {
                        $sub->select(DB::raw(1))
                            ->from('work_log_technicians as wt_s')
                            ->join('employees as e_s', 'e_s.id', '=', 'wt_s.employee_id')
                            ->whereColumn('wt_s.work_log_id', 'wl.id')
                            ->where(function ($eq) use ($term) {
                                $eq->whereRaw('LOWER(e_s.full_name) LIKE ?', [$term])
                                    ->orWhereRaw("LOWER(COALESCE(e_s.nickname, '')) LIKE ?", [$term])
                                    ->orWhereRaw('LOWER(e_s.username) LIKE ?', [$term]);
                            });
                    });
            });
        }

        if ($sort === 'oldest') {
            $query->orderBy('wl.work_date')->orderBy('wl.id');
        } elseif ($sort === 'customer') {
            $query->orderByRaw('LOWER(wl.customer_name) ASC')->orderByDesc('wl.work_date');
        } elseif ($sort === 'history_desc' || $sort === 'history_asc') {
            $dir = $sort === 'history_desc' ? 'DESC' : 'ASC';
            $query->orderByRaw("(SELECT COUNT(*) FROM work_logs wl2 WHERE LOWER(TRIM(wl2.customer_name)) = LOWER(TRIM(wl.customer_name))) {$dir}")
                ->orderByRaw('LOWER(wl.customer_name) ASC')
                ->orderByDesc('wl.work_date');
        } else {
            $query->orderByRaw("CASE wl.status WHEN 'in_progress' THEN 0 WHEN 'open' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END")
                ->orderByDesc('wl.work_date')
                ->orderByDesc('wl.id');
        }

        $paginator = $query->paginate(25)->withQueryString();
        $pageItems = collect($paginator->items());
        $logIds = $pageItems->pluck('id')->all();

        $techRows = $logIds !== []
            ? DB::table('work_log_technicians as wt')
                ->join('employees as e', 'e.id', '=', 'wt.employee_id')
                ->whereIn('wt.work_log_id', $logIds)
                ->selectRaw("wt.work_log_id, wt.employee_id, wt.is_pic, COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name) as full_name, e.username")
                ->orderByDesc('wt.is_pic')
                ->orderByRaw("COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name)")
                ->get()
                ->groupBy('work_log_id')
            : collect();

        // Hitung total riwayat & gangguan 30 hari terakhir per pelanggan (1 query)
        $custKeys = $pageItems->map(fn ($l) => mb_strtolower(trim((string) $l->customer_name)))->unique()->values()->all();
        $since30d = now('Asia/Jakarta')->subDays(30)->toDateString();
        $historyAgg = $custKeys !== []
            ? DB::table('work_logs')
                ->selectRaw('LOWER(TRIM(customer_name)) as k, COUNT(*) as cnt, SUM(CASE WHEN work_date >= ? THEN 1 ELSE 0 END) as cnt_30d', [$since30d])
                ->whereIn(DB::raw('LOWER(TRIM(customer_name))'), $custKeys)
                ->groupBy(DB::raw('LOWER(TRIM(customer_name))'))
                ->get()
                ->keyBy('k')
                ->all()
            : [];

        $logs = $pageItems->map(function ($log) use ($techRows, $historyAgg) {
            $log->technicians = ($techRows->get($log->id) ?? collect())->values()->all();
            $log->wa_clean = $this->normalizeWhatsapp($log->whatsapp);
            $log->safe_gmaps = $this->sanitizeUrl($log->gmaps_url);
            $log->display_notes = self::cleanDisplayNotes($log->notes);
            $log->maintenance_info = $this->formatMaintenanceMeta((int) $log->id, $log->maintenance_meta ?? null);
            $ck = mb_strtolower(trim((string) $log->customer_name));
            $agg = $historyAgg[$ck] ?? null;
            $log->history_count = (int) ($agg->cnt ?? 1);
            $log->recent_30d_count = (int) ($agg->cnt_30d ?? 0);

            return $log;
        })->all();

        // Technicians list enriched with today's attendance status
        $today = now('Asia/Jakarta')->toDateString();
        $attToday = DB::table('attendance_logs')->where('work_date', $today)->pluck('status', 'employee_id')->all();
        $leaveToday = DB::table('leave_schedules')->where('leave_date', $today)->where('status', 'approved')->pluck('type', 'employee_id')->all();

        $technicians = DB::table('employees')
            ->where('status', 'active')
            ->selectRaw("employees.*, COALESCE(NULLIF(TRIM(nickname), ''), full_name) as full_name")
            ->orderByDesc('is_technician')
            ->orderByRaw("COALESCE(NULLIF(TRIM(nickname), ''), full_name)")
            ->get()
            ->map(function ($emp) use ($attToday, $leaveToday) {
                if (isset($attToday[$emp->id])) {
                    $emp->today_badge = ucfirst($attToday[$emp->id]);
                } elseif (isset($leaveToday[$emp->id])) {
                    $emp->today_badge = ucfirst(str_replace('_', ' ', $leaveToday[$emp->id]));
                } else {
                    $emp->today_badge = $emp->needs_attendance ? 'Belum Absen' : 'Aktif';
                }

                return $emp;
            })
            ->all();

        // Monthly / All KPI summary
        $kpiQuery = DB::table('work_logs');
        if ($start && $end) {
            $kpiQuery->whereBetween('work_date', [$start, $end]);
        }
        $monthStats = $kpiQuery->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status IN ('open','in_progress') THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count,
                AVG(response_minutes) as avg_response,
                AVG(execution_minutes) as avg_execution
            ")
            ->first();

        $myEmployeeId = DB::table('employees')->where('user_id', $userId)->value('id');

        return [
            'month' => $month,
            'jobType' => $jobType,
            'status' => $status,
            'areaId' => $areaId,
            'technicianId' => $technicianId,
            'sort' => $sort,
            'search' => $search,
            'logs' => $logs,
            'paginator' => $paginator,
            'technicians' => $technicians,
            'allEmployees' => DB::table('employees')
                ->selectRaw("employees.*, COALESCE(NULLIF(TRIM(nickname), ''), full_name) as full_name")
                ->orderByDesc('status')
                ->orderByRaw("COALESCE(NULLIF(TRIM(nickname), ''), full_name)")
                ->get()
                ->all(),
            'areas' => DB::table('areas')->where('is_active', true)->orderBy('name')->get()->all(),
            'jobTypes' => self::JOB_TYPES,
            'subTypeGroups' => self::SUB_TYPE_GROUPS,
            'monthStats' => $monthStats,
            'myEmployeeId' => $myEmployeeId,
        ];
    }

    /**
     * Statistik pertumbuhan pelanggan untuk Beranda Teknisi:
     * - Bulan kemarin: jumlah terpasang (Pasang Baru + Berlangganan Kembali)
     * - Bulan ini: terpasang (+) vs berhenti (Berhenti Berlangganan + Berhenti Sementara) -> net (+/-)
     */
    public function getCustomerGrowthStats(): array
    {
        return Cache::remember('vr_customer_growth_stats_v1', 60, function () {
            $now = now('Asia/Jakarta');
            $curStart = $now->copy()->startOfMonth()->toDateString();
            $curEnd = $now->copy()->endOfMonth()->toDateString();
            $prevStart = $now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
            $prevEnd = $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString();

            $installSubs = ['pasang baru', 'berlangganan kembali'];
            $stopSubs = ['berhenti berlangganan', 'berhenti sementara'];

            // Baseline pelanggan aktif awal 2026 = 990 (sama dengan TeamRinoNet)
            $agg2026 = DB::table('work_logs')
                ->where('work_date', '>=', '2026-01-01')
                ->selectRaw("
                    SUM(CASE WHEN LOWER(COALESCE(sub_type, '')) IN ('pasang baru','berlangganan kembali') THEN 1 ELSE 0 END) as adds_2026,
                    SUM(CASE WHEN LOWER(COALESCE(sub_type, '')) IN ('berhenti berlangganan','berhenti sementara') THEN 1 ELSE 0 END) as subs_2026,
                    SUM(CASE WHEN work_date BETWEEN ? AND ? AND LOWER(COALESCE(sub_type, '')) IN ('pasang baru','berlangganan kembali') THEN 1 ELSE 0 END) as prev_inst,
                    SUM(CASE WHEN work_date BETWEEN ? AND ? AND LOWER(COALESCE(sub_type, '')) IN ('berhenti berlangganan','berhenti sementara') THEN 1 ELSE 0 END) as prev_stop
                ", [$prevStart, $prevEnd, $prevStart, $prevEnd])
                ->first();

            $curRows = DB::table('work_logs')
                ->whereBetween('work_date', [$curStart, $curEnd])
                ->whereIn(DB::raw('LOWER(COALESCE(sub_type, \'\'))'), array_merge($installSubs, $stopSubs))
                ->orderByDesc('work_date')
                ->orderByDesc('id')
                ->select('id', 'work_date', 'customer_name', 'sub_type', 'area_name', 'notes')
                ->get();

            $curInstalledRows = $curRows->filter(fn ($r) => in_array(strtolower((string) $r->sub_type), $installSubs, true))->values()->all();
            $curStoppedRows = $curRows->filter(fn ($r) => in_array(strtolower((string) $r->sub_type), $stopSubs, true))->values()->all();

            $curInstalled = count($curInstalledRows);
            $curStopped = count($curStoppedRows);
            $prevInstalled = (int) ($agg2026->prev_inst ?? 0);
            $prevStopped = (int) ($agg2026->prev_stop ?? 0);

            return [
                'live_total' => 990 + (int) ($agg2026->adds_2026 ?? 0) - (int) ($agg2026->subs_2026 ?? 0),
                'prev_month_label' => $now->copy()->subMonthNoOverflow()->locale('id')->translatedFormat('M Y'),
                'cur_month_label' => $now->copy()->locale('id')->translatedFormat('M Y'),
                'prev_installed' => $prevInstalled,
                'prev_stopped' => $prevStopped,
                'prev_net' => $prevInstalled - $prevStopped,
                'cur_installed' => $curInstalled,
                'cur_stopped' => $curStopped,
                'cur_net' => $curInstalled - $curStopped,
                'installed_list' => $curInstalledRows,
                'stopped_list' => $curStoppedRows,
            ];
        });
    }

    public static function forgetGrowthCache(): void
    {
        Cache::forget('vr_customer_growth_stats_v1');
    }

    public function createTask(array $data, int $actorUserId, bool $selfInitiated = false, array $chatPhotos = []): int
    {
        $now = now('Asia/Jakarta');
        $areaName = null;
        if (! empty($data['area_id'])) {
            $areaName = DB::table('areas')->where('id', $data['area_id'])->value('name');
        } elseif (! empty($data['area_name'])) {
            $areaName = trim((string) $data['area_name']);
        }

        $techIds = array_values(array_unique(array_map('intval', $data['technician_ids'] ?? [])));
        $picId = ! empty($data['pic_employee_id']) ? (int) $data['pic_employee_id'] : ($techIds[0] ?? null);

        $subType = trim((string) ($data['sub_type'] ?? '')) ?: null;
        $jobType = $subType
            ? self::resolveCategoryFromSubType($subType, $data['job_type'] ?? null)
            : ($data['job_type'] ?? 'MAINTENANCE');
        if (! $subType) {
            $subType = $jobType === 'AMBIL_MODEM' ? 'Ambil Modem' : (self::JOB_TYPES[$jobType] ?? $jobType);
        }

        // Khusus jenis Whatsapp: keluhan selesai via WA oleh Admin -> langsung 'completed' ke Logbook (tidak muncul di Tab Tugas teknisi)
        $isWhatsappResolved = strtolower($subType) === 'whatsapp';

        if ($selfInitiated || $isWhatsappResolved) {
            $myEmpId = DB::table('employees')->where('user_id', $actorUserId)->value('id');
            if ($myEmpId) {
                $picId = (int) $myEmpId;
                if (! in_array($picId, $techIds, true)) {
                    array_unshift($techIds, $picId);
                }
            }
        }

        $status = $isWhatsappResolved ? 'completed' : ($selfInitiated ? 'in_progress' : 'open');
        $arrivedAt = ($selfInitiated || $isWhatsappResolved) ? $now : null;
        $completedAt = $isWhatsappResolved ? $now : null;
        $completionNotes = $isWhatsappResolved && ! empty($data['completion_notes'])
            ? trim((string) $data['completion_notes'])
            : null;

        $extracted = $this->extractLinksFromInput(
            $data['notes'] ?? null,
            $data['gmaps_url'] ?? null,
            $data['whatsapp'] ?? null
        );

        $maintenanceMeta = null;
        if ($jobType === 'MAINTENANCE' && ! $isWhatsappResolved && ! empty($data['has_maintenance_meta'])) {
            $maintenanceMeta = $this->buildMaintenanceMeta($data, $chatPhotos);
        }

        $id = DB::transaction(function () use ($data, $now, $areaName, $picId, $techIds, $status, $arrivedAt, $completedAt, $completionNotes, $selfInitiated, $isWhatsappResolved, $actorUserId, $jobType, $subType, $extracted, $maintenanceMeta) {
            $logId = (int) DB::table('work_logs')->insertGetId([
                'work_date' => $data['work_date'] ?? $now->toDateString(),
                'session' => $data['session'] ?? ($now->hour < 12 ? 'pagi' : 'siang'),
                'job_type' => $jobType,
                'sub_type' => $subType,
                'off_bulan' => ! empty($data['off_bulan']) ? mb_substr(trim((string) $data['off_bulan']), 0, 30) : null,
                'customer_name' => trim($data['customer_name']),
                'area_id' => ! empty($data['area_id']) ? (int) $data['area_id'] : null,
                'area_name' => $areaName,
                'gmaps_url' => $extracted['gmaps_url'],
                'whatsapp' => $extracted['whatsapp'],
                'status' => $status,
                'modem_status' => $jobType === 'AMBIL_MODEM' ? 'Tersedia' : null,
                'is_self_initiated' => $selfInitiated,
                'pic_employee_id' => $picId,
                'reported_at' => $now,
                'arrived_at' => $arrivedAt,
                'completed_at' => $completedAt,
                'response_minutes' => ($selfInitiated || $isWhatsappResolved) ? 0 : null,
                'execution_minutes' => $isWhatsappResolved ? 0 : null,
                'total_minutes' => $isWhatsappResolved ? 0 : null,
                'notes' => $extracted['notes'],
                'completion_notes' => $completionNotes,
                'maintenance_meta' => $maintenanceMeta !== null ? json_encode($maintenanceMeta, JSON_UNESCAPED_UNICODE) : null,
                'created_by' => $actorUserId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->syncTechnicians($logId, $picId, $techIds);

            return $logId;
        });

        $this->audit->record(
            $selfInitiated ? 'logbook_self_pickup_modem' : 'logbook_created',
            'work_log',
            "{$subType} - {$data['customer_name']}"
        );

        self::forgetGrowthCache();

        return $id;
    }

    public function cancelArrival(int $logId, int $actorUserId): array
    {
        $log = DB::table('work_logs')->where('id', $logId)->first();
        if (! $log) {
            return ['ok' => false, 'message' => 'Tugas tidak ditemukan.'];
        }
        if ($log->status !== 'in_progress') {
            return ['ok' => false, 'message' => 'Hanya tugas yang sedang dikerjakan yang bisa dibatalkan pengambilannya.'];
        }

        $now = now('Asia/Jakarta');
        DB::transaction(function () use ($logId, $now) {
            DB::table('work_logs')->where('id', $logId)->update([
                'status' => 'open',
                'arrived_at' => null,
                'response_minutes' => null,
                'pic_employee_id' => null,
                'updated_at' => $now,
            ]);
            DB::table('work_log_technicians')->where('work_log_id', $logId)->delete();
        });

        $this->audit->record('logbook_arrival_cancelled', 'work_log', "#{$logId} {$log->customer_name}");

        return ['ok' => true, 'message' => "Pengambilan tugas {$log->customer_name} dibatalkan dan kembali ke status Baru."];
    }

    public function lookupCustomerDefaults(string $query): array
    {
        $q = trim($query);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $term = '%'.mb_strtolower($q).'%';
        $rows = DB::table('work_logs')
            ->whereRaw('LOWER(customer_name) LIKE ?', [$term])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(40)
            ->get(['customer_name', 'area_id', 'area_name', 'gmaps_url', 'whatsapp']);

        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            $key = mb_strtolower(trim((string) $r->customer_name));
            if ($key === '') {
                continue;
            }
            if (! isset($seen[$key])) {
                $seen[$key] = count($out);
                $out[] = [
                    'customer_name' => trim((string) $r->customer_name),
                    'area_id' => $r->area_id ? (int) $r->area_id : null,
                    'area_name' => $r->area_name ?: null,
                    'gmaps_url' => $this->sanitizeUrl($r->gmaps_url),
                    'whatsapp' => $r->whatsapp ?: null,
                ];
            } else {
                // Lengkapi Maps/WA/Area dari riwayat lebih lama jika record terakhir kosong
                $idx = $seen[$key];
                if (! $out[$idx]['area_id'] && $r->area_id) {
                    $out[$idx]['area_id'] = (int) $r->area_id;
                    $out[$idx]['area_name'] = $r->area_name ?: $out[$idx]['area_name'];
                }
                if (! $out[$idx]['gmaps_url'] && $r->gmaps_url) {
                    $out[$idx]['gmaps_url'] = $this->sanitizeUrl($r->gmaps_url);
                }
                if (! $out[$idx]['whatsapp'] && $r->whatsapp) {
                    $out[$idx]['whatsapp'] = $r->whatsapp;
                }
            }
            if (count($out) >= 8) {
                break;
            }
        }

        return $out;
    }

    public function markLogbookSeen(int $userId): void
    {
        $now = now('Asia/Jakarta');
        DB::table('user_view_states')->updateOrInsert(
            ['user_id' => $userId],
            ['logbook_seen_at' => $now, 'updated_at' => $now]
        );
    }

    public function getUnreadLogbookCount(int $userId): int
    {
        $lastSeen = DB::table('user_view_states')->where('user_id', $userId)->value('logbook_seen_at');
        $since = $lastSeen
            ? Carbon::parse($lastSeen)
            : now('Asia/Jakarta')->startOfDay();

        return DB::table('work_logs')
            ->where('job_type', '!=', 'AMBIL_MODEM')
            ->where(function ($q) use ($since) {
                $q->where('completed_at', '>', $since)
                    ->orWhere('created_at', '>', $since);
            })
            ->count();
    }

    public function getAnnouncementsForUser(int $userId): array
    {
        $rows = DB::table('announcements')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $ids = $rows->pluck('id')->all();
        $readMap = $ids !== []
            ? DB::table('announcement_reads')
                ->where('user_id', $userId)
                ->whereIn('announcement_id', $ids)
                ->pluck('read_at', 'announcement_id')
                ->all()
            : [];

        $unread = 0;
        $items = $rows->map(function ($a) use ($readMap, &$unread) {
            $a->is_read = isset($readMap[$a->id]);
            if (! $a->is_read) {
                $unread++;
            }
            $plain = trim(preg_replace('/\s+/', ' ', (string) ($a->body ?? '')) ?? '');
            $a->snippet = mb_strlen($plain) > 105 ? rtrim(mb_substr($plain, 0, 102)).'...' : $plain;

            return $a;
        })->all();

        return ['items' => $items, 'unread_count' => $unread];
    }

    public function pruneMaintenanceChatPhotos(int $days = 40): array
    {
        $cutoff = now('Asia/Jakarta')->subDays(max(1, $days));
        $rows = DB::table('work_logs')
            ->where('job_type', 'MAINTENANCE')
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->where('completed_at', '<=', $cutoff)
            ->whereNotNull('maintenance_meta')
            ->get(['id', 'maintenance_meta']);

        $filesDeleted = 0;
        $tasksPruned = 0;
        foreach ($rows as $row) {
            $meta = is_string($row->maintenance_meta) ? json_decode($row->maintenance_meta, true) : (array) $row->maintenance_meta;
            if (! is_array($meta) || empty($meta['chat_photos']) || ! is_array($meta['chat_photos'])) {
                continue;
            }
            foreach ($meta['chat_photos'] as $path) {
                if (is_string($path) && $path !== '' && Storage::disk('local')->exists($path)) {
                    Storage::disk('local')->delete($path);
                    $filesDeleted++;
                }
            }
            $meta['chat_photos'] = [];
            $meta['chat_photos_pruned_at'] = now('Asia/Jakarta')->toDateString();
            DB::table('work_logs')->where('id', $row->id)->update([
                'maintenance_meta' => json_encode($meta, JSON_UNESCAPED_UNICODE),
            ]);
            $tasksPruned++;
        }

        return ['files_deleted' => $filesDeleted, 'tasks_pruned' => $tasksPruned];
    }

    public function markArrived(int $logId, int $actorUserId): array
    {
        $log = DB::table('work_logs')->where('id', $logId)->first();
        if (! $log) {
            return ['ok' => false, 'message' => 'Tugas tidak ditemukan.'];
        }
        if ($log->status === 'completed') {
            return ['ok' => false, 'message' => 'Tugas ini sudah selesai.'];
        }

        $now = now('Asia/Jakarta');
        $reported = Carbon::parse($log->reported_at);
        $responseMin = max(0, (int) $reported->diffInMinutes($now));

        $myEmpId = DB::table('employees')->where('user_id', $actorUserId)->value('id');
        $picId = $log->pic_employee_id ?: ($myEmpId ? (int) $myEmpId : null);

        DB::transaction(function () use ($logId, $now, $responseMin, $picId) {
            DB::table('work_logs')->where('id', $logId)->update([
                'status' => 'in_progress',
                'arrived_at' => $now,
                'response_minutes' => $responseMin,
                'pic_employee_id' => $picId,
                'updated_at' => $now,
            ]);

            if ($picId) {
                $existingIds = DB::table('work_log_technicians')->where('work_log_id', $logId)->pluck('employee_id')->all();
                if (! in_array($picId, $existingIds, true)) {
                    $existingIds[] = $picId;
                }
                $this->syncTechnicians($logId, $picId, $existingIds);
            }
        });

        $this->audit->record('logbook_arrived', 'work_log', "#{$logId} {$log->customer_name}", [
            'response_minutes' => $responseMin,
        ]);

        return ['ok' => true, 'message' => "Status diubah ke Sedang Dikerjakan (waktu respon {$responseMin} menit)."];
    }

    public function markCompleted(int $logId, array $data, int $actorUserId, ?UploadedFile $photo = null): array
    {
        $log = DB::table('work_logs')->where('id', $logId)->first();
        if (! $log) {
            return ['ok' => false, 'message' => 'Tugas tidak ditemukan.'];
        }

        $now = now('Asia/Jakarta');
        $reported = Carbon::parse($log->reported_at);
        $arrived = $log->arrived_at ? Carbon::parse($log->arrived_at) : $now;

        $responseMin = $log->response_minutes ?? max(0, (int) $reported->diffInMinutes($arrived));
        $execMin = max(0, (int) $arrived->diffInMinutes($now));
        $totalMin = max(0, (int) $reported->diffInMinutes($now));

        $myEmpId = DB::table('employees')->where('user_id', $actorUserId)->value('id');
        $picId = ! empty($data['pic_employee_id'])
            ? (int) $data['pic_employee_id']
            : ($log->pic_employee_id ?: ($myEmpId ? (int) $myEmpId : null));

        $techIds = array_values(array_unique(array_map('intval', $data['technician_ids'] ?? [])));
        if ($picId && ! in_array($picId, $techIds, true)) {
            array_unshift($techIds, $picId);
        }

        $photoPath = $photo ? $photo->store('worklogs', 'local') : $log->photo_path;

        DB::transaction(function () use ($logId, $now, $arrived, $responseMin, $execMin, $totalMin, $picId, $techIds, $data, $photoPath) {
            DB::table('work_logs')->where('id', $logId)->update([
                'status' => 'completed',
                'arrived_at' => $arrived,
                'completed_at' => $now,
                'response_minutes' => $responseMin,
                'execution_minutes' => $execMin,
                'total_minutes' => $totalMin,
                'pic_employee_id' => $picId,
                'completion_notes' => ! empty($data['completion_notes']) ? trim((string) $data['completion_notes']) : null,
                'photo_path' => $photoPath,
                'updated_at' => $now,
            ]);

            if ($techIds !== []) {
                $this->syncTechnicians($logId, $picId, $techIds);
            }
        });

        // Closed-loop: completing AMBIL_MODEM automatically adds +1 modem (bekas) to Tas Teknisi
        if ($log->job_type === 'AMBIL_MODEM' && $log->status !== 'completed') {
            $actorName = (string) (DB::table('users')->where('id', $actorUserId)->value('name') ?: 'Teknisi');
            $this->inventory->recordModemPickupFromLogbook($logId, (string) $log->customer_name, $actorUserId, $actorName);
        }

        $this->audit->record('logbook_completed', 'work_log', "#{$logId} {$log->customer_name}", [
            'execution_minutes' => $execMin,
            'total_minutes' => $totalMin,
            'team_count' => count($techIds),
        ]);

        return ['ok' => true, 'message' => "Pekerjaan {$log->customer_name} selesai (eksekusi {$execMin} mnt, total {$totalMin} mnt)."];
    }

    public function getCustomerHistory(string $customerName): array
    {
        $clean = trim($customerName);
        $logs = DB::table('work_logs')
            ->whereRaw('LOWER(customer_name) = ?', [mb_strtolower($clean)])
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $ids = $logs->pluck('id')->all();
        $techs = $ids !== []
            ? DB::table('work_log_technicians as wt')
                ->join('employees as e', 'e.id', '=', 'wt.employee_id')
                ->whereIn('wt.work_log_id', $ids)
                ->selectRaw("wt.work_log_id, wt.is_pic, COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name) as full_name")
                ->orderByDesc('wt.is_pic')
                ->orderByRaw("COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name)")
                ->get()
                ->groupBy('work_log_id')
            : collect();

        $creatorIds = $logs->pluck('created_by')->filter()->unique()->values()->all();
        $creators = $creatorIds !== []
            ? DB::table('users')->whereIn('id', $creatorIds)->pluck('name', 'id')->all()
            : [];

        $since30d = now('Asia/Jakarta')->subDays(30)->toDateString();

        return $logs->map(function ($l) use ($techs, $creators, $since30d) {
            $l->technicians = ($techs->get($l->id) ?? collect())->values()->all();
            $l->job_type_label = $l->sub_type ?: (self::JOB_TYPES[$l->job_type] ?? $l->job_type);
            $dt = Carbon::parse($l->work_date)->locale('id');
            $l->date_formatted = $dt->translatedFormat('j F Y');
            $l->month_key = $dt->format('Y-m');
            $l->month_label = $dt->translatedFormat('F Y');
            $l->day_num = (int) $dt->format('j');
            $l->is_recent_30d = $l->work_date >= $since30d;
            $l->creator_name = $l->created_by ? ($creators[$l->created_by] ?? 'Admin') : 'Admin';
            $l->reported_time = $l->reported_at ? Carbon::parse($l->reported_at)->timezone('Asia/Jakarta')->format('H:i') : null;
            $l->arrived_time = $l->arrived_at ? Carbon::parse($l->arrived_at)->timezone('Asia/Jakarta')->format('H:i') : null;
            $l->completed_time = $l->completed_at ? Carbon::parse($l->completed_at)->timezone('Asia/Jakarta')->format('H:i') : null;

            // Arsip Firebase lama hanya menyimpan 1 jam tanpa jam ambil/proses (arrived_at null & reported_at == completed_at)
            $l->is_legacy_archive = $l->arrived_at === null
                && $l->reported_at !== null
                && $l->completed_at !== null
                && $l->reported_at === $l->completed_at
                && $l->response_minutes === null;

            // Hitung jarak durasi jika kolom cache belum terisi tapi timestamp lengkap
            if (! $l->is_legacy_archive) {
                if ($l->response_minutes === null && $l->reported_at && $l->arrived_at) {
                    $l->response_minutes = max(0, (int) Carbon::parse($l->reported_at)->diffInMinutes(Carbon::parse($l->arrived_at)));
                }
                if ($l->execution_minutes === null && $l->arrived_at && $l->completed_at) {
                    $l->execution_minutes = max(0, (int) Carbon::parse($l->arrived_at)->diffInMinutes(Carbon::parse($l->completed_at)));
                }
                if ($l->total_minutes === null && $l->reported_at && $l->completed_at) {
                    $l->total_minutes = max(0, (int) Carbon::parse($l->reported_at)->diffInMinutes(Carbon::parse($l->completed_at)));
                }
            }

            // Pisahkan Keterangan vs Penanganan secara aman (hanya pecah pada ' - ' pertama) dan bersihkan URL Maps/WA
            $rawNotes = self::cleanDisplayNotes($l->notes) ?? '';
            $cleanNotes = preg_replace('/^ket\s*:\s*/i', '', $rawNotes) ?? $rawNotes;
            $cleanNotes = trim($cleanNotes);
            $comp = trim((string) ($l->completion_notes ?? ''));

            if ($comp !== '') {
                $l->keterangan = $cleanNotes !== '' ? $cleanNotes : null;
                $l->penanganan = $comp;
            } elseif ($cleanNotes !== '' && str_contains($cleanNotes, ' - ')) {
                [$left, $right] = explode(' - ', $cleanNotes, 2);
                $l->keterangan = trim($left) ?: null;
                $l->penanganan = trim($right) ?: null;
            } else {
                $l->keterangan = $cleanNotes !== '' ? $cleanNotes : null;
                $l->penanganan = null;
            }

            $l->maintenance_info = $this->formatMaintenanceMeta((int) $l->id, $l->maintenance_meta ?? null);

            return $l;
        })->all();
    }

    public function updateTask(int $logId, array $data): array
    {
        $log = DB::table('work_logs')->where('id', $logId)->first();
        if (! $log) {
            return ['ok' => false, 'message' => 'Data logbook tidak ditemukan.'];
        }

        $areaId = ! empty($data['area_id']) ? (int) $data['area_id'] : null;
        $areaName = $areaId
            ? DB::table('areas')->where('id', $areaId)->value('name')
            : (trim((string) ($data['area_name'] ?? '')) ?: null);

        $techIds = array_values(array_unique(array_map('intval', $data['technician_ids'] ?? [])));
        $picId = $techIds[0] ?? $log->pic_employee_id;

        $subType = trim((string) ($data['sub_type'] ?? '')) ?: $log->sub_type;
        $jobType = ! empty($data['sub_type'])
            ? self::resolveCategoryFromSubType($subType, $data['job_type'] ?? $log->job_type)
            : ($data['job_type'] ?? $log->job_type);

        DB::table('work_logs')->where('id', $logId)->update([
            'work_date' => $data['work_date'] ?: $log->work_date,
            'session' => $data['session'] ?: $log->session,
            'job_type' => $jobType,
            'sub_type' => $subType,
            'customer_name' => trim((string) $data['customer_name']),
            'area_id' => $areaId,
            'area_name' => $areaName,
            'gmaps_url' => $this->sanitizeUrl($data['gmaps_url'] ?? null),
            'whatsapp' => trim((string) ($data['whatsapp'] ?? '')) ?: null,
            'status' => $data['status'] ?: $log->status,
            'pic_employee_id' => $picId,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'completion_notes' => trim((string) ($data['completion_notes'] ?? '')) ?: null,
            'updated_at' => now(),
        ]);

        if (array_key_exists('technician_ids', $data)) {
            $this->syncTechnicians($logId, $picId, $techIds);
        }

        $this->audit->record('logbook_updated', 'work_log', "#{$logId} {$data['customer_name']}");
        self::forgetGrowthCache();

        return ['ok' => true, 'message' => "Logbook {$data['customer_name']} berhasil diperbarui."];
    }

    public function deleteTask(int $logId): void
    {
        $log = DB::table('work_logs')->where('id', $logId)->first();
        if (! $log) {
            return;
        }
        DB::table('work_logs')->where('id', $logId)->delete();
        self::forgetGrowthCache();
        $this->audit->record('logbook_deleted', 'work_log', "#{$logId} {$log->customer_name}");
    }

    private function syncTechnicians(int $logId, ?int $picId, array $techIds): void
    {
        DB::table('work_log_technicians')->where('work_log_id', $logId)->delete();
        $now = now();
        $rows = [];
        foreach (array_unique($techIds) as $empId) {
            if ($empId <= 0) {
                continue;
            }
            $rows[] = [
                'work_log_id' => $logId,
                'employee_id' => $empId,
                'is_pic' => $picId !== null && $empId === $picId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            DB::table('work_log_technicians')->insert($rows);
        }
    }

    public static function cleanDisplayNotes(?string $notes): ?string
    {
        $text = trim((string) $notes);
        if ($text === '') {
            return null;
        }

        // Pecah segmen dipisah '|' (format umum Firebase: "Admin/Free | Alamat: https://maps... | Kontak: https://wa.me/...")
        $segments = preg_split('/\s*\|\s*/', $text) ?: [$text];
        $kept = [];
        foreach ($segments as $seg) {
            $s = trim($seg);
            if ($s === '') {
                continue;
            }
            // Hapus segmen khusus Alamat jika isinya URL Google Maps
            if (preg_match('/^alamat\s*:\s*https?:\/\/(?:maps\.app\.goo\.gl|goo\.gl\/maps|www\.google\.com\/maps|maps\.google\.com)\S*$/i', $s)) {
                continue;
            }
            // Hapus segmen khusus Kontak jika isinya link WA atau nomor telepon
            if (preg_match('/^(?:kontak|wa|whatsapp|hp|no\.?\s*wa)\s*:\s*(?:https?:\/\/wa\.me\/\S+|\+?62[0-9\-\s]{7,18}|08[0-9\-\s]{7,16})$/i', $s)) {
                continue;
            }
            // Bersihkan URL Maps/WA mentah yang menyempil di dalam segmen teks biasa
            $s = preg_replace('/(?:alamat\s*:\s*)?https?:\/\/(?:maps\.app\.goo\.gl|goo\.gl\/maps|www\.google\.com\/maps|maps\.google\.com)[^\s|]+/i', '', $s) ?? $s;
            $s = preg_replace('/(?:kontak\s*:\s*)?https?:\/\/wa\.me\/[^\s|]+/i', '', $s) ?? $s;
            $s = trim(preg_replace('/\s{2,}/', ' ', $s) ?? $s, " \t\n\r\0\x0B|-");
            if ($s !== '') {
                $kept[] = $s;
            }
        }

        $result = trim(implode(' | ', $kept));

        return $result !== '' ? $result : null;
    }

    private function extractLinksFromInput(?string $notes, ?string $gmapsInput, ?string $waInput): array
    {
        $rawNotes = trim((string) $notes);
        $rawMaps = trim((string) $gmapsInput);
        $rawWa = trim((string) $waInput);

        // Ekstrak URL Google Maps dari input paste bebas (bisa berisi teks dari Share Google Maps) atau dari catatan
        $mapsUrl = null;
        if ($rawMaps !== '' && preg_match('/https?:\/\/[^\s|]+/i', $rawMaps, $m)) {
            $mapsUrl = $this->sanitizeUrl($m[0]);
        }
        if (! $mapsUrl && $rawNotes !== '' && preg_match('/https?:\/\/(?:maps\.app\.goo\.gl|goo\.gl\/maps|www\.google\.com\/maps|maps\.google\.com)[^\s|]+/i', $rawNotes, $m)) {
            $mapsUrl = $this->sanitizeUrl($m[0]);
        }

        // Ekstrak & normalisasi nomor WA dari input bebas (08..., +62..., https://wa.me/62...) atau dari catatan
        $waClean = $this->normalizeWhatsapp($rawWa);
        if (! $waClean && $rawNotes !== '' && preg_match('/(?:https?:\/\/wa\.me\/)?(\+?62[0-9]{8,14}|08[0-9]{8,13})/i', $rawNotes, $m)) {
            $waClean = $this->normalizeWhatsapp($m[1]);
        }

        $cleanNotes = self::cleanDisplayNotes($rawNotes);

        return [
            'gmaps_url' => $mapsUrl ? mb_substr($mapsUrl, 0, 500) : null,
            'whatsapp' => $waClean ? mb_substr($waClean, 0, 40) : null,
            'notes' => $cleanNotes ? mb_substr($cleanNotes, 0, 1500) : null,
        ];
    }

    private function normalizeWhatsapp(?string $raw): ?string
    {
        $s = trim((string) $raw);
        if ($s === '') {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $s);
        if (! $digits || strlen($digits) < 8) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return $digits;
    }

    private function buildMaintenanceMeta(array $data, array $uploadedPhotos = []): array
    {
        $billingStatus = in_array(($data['billing_status'] ?? ''), ['lunas', 'belum_lunas'], true)
            ? $data['billing_status']
            : null;
        $billingPaidDate = ($billingStatus === 'lunas' && ! empty($data['billing_paid_date']))
            ? trim((string) $data['billing_paid_date'])
            : null;

        $oltStatus = in_array(($data['olt_status'] ?? ''), ['online', 'offline'], true)
            ? $data['olt_status']
            : null;

        // Normalisasi angka redaman: ketik 10 -> -10, ketik 23,5 -> -23.5, ketik -25 -> -25
        $oltRxDbm = null;
        $rawRx = str_replace(',', '.', trim((string) ($data['olt_rx_raw'] ?? '')));
        if ($rawRx !== '' && preg_match('/^-?\d+(?:\.\d+)?$/', $rawRx)) {
            $num = abs((float) $rawRx);
            $oltRxDbm = $num > 0 ? -1 * round($num, 2) : 0.0;
        }

        $photoPaths = [];
        foreach (array_slice($uploadedPhotos, 0, 2) as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $photoPaths[] = $file->store('worklogs/chat', 'local');
            }
        }

        $extraNote = trim((string) ($data['extra_note'] ?? ''));

        return [
            'billing_status' => $billingStatus,
            'billing_paid_date' => $billingPaidDate,
            'olt_status' => $oltStatus,
            'olt_rx_dbm' => $oltRxDbm,
            'traffic_normal' => ! empty($data['traffic_normal']),
            'ping_normal' => ! empty($data['ping_normal']),
            'extra_note' => $extraNote !== '' ? mb_substr($extraNote, 0, 1000) : null,
            'chat_photos' => $photoPaths,
            'chat_photos_pruned_at' => null,
        ];
    }

    public function formatMaintenanceMeta(int $logId, mixed $rawMeta): ?array
    {
        if (empty($rawMeta)) {
            return null;
        }
        $meta = is_string($rawMeta) ? json_decode($rawMeta, true) : (array) $rawMeta;
        if (! is_array($meta) || $meta === []) {
            return null;
        }

        $billingStatus = $meta['billing_status'] ?? null;
        $billingPaidDate = $meta['billing_paid_date'] ?? null;
        $billingPaidLabel = null;
        if ($billingStatus === 'lunas' && $billingPaidDate) {
            try {
                $billingPaidLabel = Carbon::parse($billingPaidDate)->locale('id')->translatedFormat('j M Y');
            } catch (\Throwable) {
                $billingPaidLabel = $billingPaidDate;
            }
        }

        $oltStatus = $meta['olt_status'] ?? null;
        $oltRx = isset($meta['olt_rx_dbm']) && is_numeric($meta['olt_rx_dbm']) ? (float) $meta['olt_rx_dbm'] : null;
        $oltRxFormatted = null;
        if ($oltRx !== null) {
            $oltRxFormatted = (fmod($oltRx, 1.0) === 0.0 ? (string) ((int) $oltRx) : rtrim(rtrim(number_format($oltRx, 2, '.', ''), '0'), '.')).' dBm';
        }

        $photoPaths = is_array($meta['chat_photos'] ?? null) ? array_values($meta['chat_photos']) : [];
        $photoUrls = [];
        foreach ($photoPaths as $idx => $p) {
            if (is_string($p) && $p !== '') {
                $photoUrls[] = route('ops.logbook.chat_photo', ['id' => $logId, 'slot' => $idx]);
            }
        }

        $trafficNormal = (bool) ($meta['traffic_normal'] ?? false);
        $pingNormal = (bool) ($meta['ping_normal'] ?? false);

        return [
            'billing_status' => $billingStatus,
            'billing_label' => $billingStatus === 'lunas'
                ? ('Lunas'.($billingPaidLabel ? " ({$billingPaidLabel})" : ''))
                : ($billingStatus === 'belum_lunas' ? 'Belum Lunas' : null),
            'billing_paid_date' => $billingPaidDate,
            'billing_paid_label' => $billingPaidLabel,
            'olt_status' => $oltStatus,
            'olt_label' => $oltStatus === 'online' ? 'OLT Online' : ($oltStatus === 'offline' ? 'OLT Offline' : null),
            'olt_rx_dbm' => $oltRx,
            'olt_rx_label' => $oltRxFormatted,
            'olt_rx_warning' => $oltRx !== null && $oltRx <= -27.0,
            'traffic_normal' => $trafficNormal,
            'traffic_label' => $trafficNormal ? 'Traffic Normal' : 'Traffic Tidak Normal',
            'ping_normal' => $pingNormal,
            'ping_label' => $pingNormal ? 'Ping Normal' : 'Ping Tidak Normal',
            'extra_note' => $meta['extra_note'] ?? null,
            'chat_photo_urls' => $photoUrls,
            'chat_photo_count' => count($photoUrls),
            'chat_photos_pruned_at' => $meta['chat_photos_pruned_at'] ?? null,
        ];
    }

    private function sanitizeUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        return preg_match('/^https?:\/\//i', $url) ? $url : null;
    }
}
