<?php

namespace App\Usecase\Ops;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LocationMonitorUsecase
{
    public const MIN_ROUTINE_INTERVAL_SEC = 1800; // 30 menit

    public function __construct(private readonly AuditUsecase $audit) {}

    /**
     * Akses ketat khusus Owner (superadmin) dan Triyas (finance).
     * Admin dan Teknisi selalu ditolak (403) dan tidak melihat menu ini.
     */
    public static function canMonitor(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }
        $role = (string) session('vr_role', $user->access_type === 1 ? 'superadmin' : '');

        return (int) $user->access_type === 1
            || $role === 'superadmin'
            || $role === 'finance'
            || CentralAuthUsecase::can('finance.full_view');
    }

    /**
     * Tentukan konteks saat ini: 'libur', 'jam_kerja', atau 'luar_jam_kerja'.
     */
    public function resolveDutyContext(int $employeeId): string
    {
        $today = now('Asia/Jakarta')->toDateString();

        $onLeave = DB::table('leave_schedules')
            ->where('employee_id', $employeeId)
            ->where('leave_date', $today)
            ->where('status', 'approved')
            ->exists();

        if ($onLeave) {
            return 'libur';
        }

        $att = DB::table('attendance_logs')
            ->where('employee_id', $employeeId)
            ->where('work_date', $today)
            ->first(['clock_in_at', 'clock_out_at']);

        if ($att && $att->clock_in_at && ! $att->clock_out_at) {
            return 'jam_kerja';
        }

        return 'luar_jam_kerja';
    }

    public function getMonitorDashboard(): array
    {
        $now = now('Asia/Jakarta');
        $today = $now->toDateString();

        $employees = DB::table('employees')
            ->where('status', 'active')
            ->where('needs_attendance', true)
            ->orderByDesc('is_technician')
            ->orderByRaw("COALESCE(NULLIF(TRIM(nickname), ''), full_name)")
            ->selectRaw("id, user_id, COALESCE(NULLIF(TRIM(nickname), ''), full_name) as full_name, username, is_technician, tracking_enabled_until")
            ->get();

        $empIds = $employees->pluck('id')->all();

        $attByEmp = $empIds !== []
            ? DB::table('attendance_logs')
                ->where('work_date', $today)
                ->whereIn('employee_id', $empIds)
                ->get(['employee_id', 'clock_in_at', 'clock_out_at', 'clock_in_lat', 'clock_in_lng', 'status'])
                ->keyBy('employee_id')
            : collect();

        $leaveByEmp = $empIds !== []
            ? DB::table('leave_schedules')
                ->where('leave_date', $today)
                ->where('status', 'approved')
                ->whereIn('employee_id', $empIds)
                ->pluck('type', 'employee_id')
                ->all()
            : [];

        $latestPings = $empIds !== []
            ? collect(DB::select(
                'SELECT DISTINCT ON (employee_id) id, employee_id, lat, lng, accuracy_m, source, duty_context, context_label, captured_at
                 FROM employee_location_pings
                 WHERE employee_id = ANY(?)
                 ORDER BY employee_id, captured_at DESC, id DESC',
                ['{'.implode(',', array_map('intval', $empIds)).'}']
            ))->keyBy('employee_id')
            : collect();

        $todayPingCounts = $empIds !== []
            ? DB::table('employee_location_pings')
                ->whereIn('employee_id', $empIds)
                ->whereDate('captured_at', $today)
                ->selectRaw('employee_id, COUNT(*) as cnt')
                ->groupBy('employee_id')
                ->pluck('cnt', 'employee_id')
                ->all()
            : [];

        $activeTasks = $empIds !== []
            ? DB::table('work_log_technicians as wt')
                ->join('work_logs as wl', 'wl.id', '=', 'wt.work_log_id')
                ->whereIn('wt.employee_id', $empIds)
                ->where('wl.status', 'in_progress')
                ->select('wt.employee_id', 'wl.customer_name', 'wl.area_name', 'wl.sub_type')
                ->orderByDesc('wl.updated_at')
                ->get()
                ->groupBy('employee_id')
                ->map(fn ($g) => $g->first())
            : collect();

        $office = DB::table('attendance_settings')->first(['office_lat', 'office_lng', 'office_name']);

        $items = $employees->map(function ($emp) use ($attByEmp, $leaveByEmp, $latestPings, $todayPingCounts, $activeTasks, $now) {
            $att = $attByEmp->get($emp->id);
            $leave = $leaveByEmp[$emp->id] ?? null;
            $onDuty = $att && $att->clock_in_at && ! $att->clock_out_at && ! $leave;

            $dutyLabel = match (true) {
                $leave !== null => ucfirst($leave),
                $att && $att->clock_out_at => 'Sudah Pulang',
                $onDuty => 'Bertugas · Masuk '.Carbon::parse($att->clock_in_at)->timezone('Asia/Jakarta')->format('H:i'),
                default => 'Belum Absen',
            };

            $until = $emp->tracking_enabled_until ? Carbon::parse($emp->tracking_enabled_until)->timezone('Asia/Jakarta') : null;
            $isTrackingOn = $until !== null && $until->greaterThan($now);
            $remainingDays = $isTrackingOn ? max(1, (int) ceil($now->diffInSeconds($until) / 86400)) : 0;

            $ping = $latestPings->get($emp->id);
            $lat = $ping ? (float) $ping->lat : ($att && $att->clock_in_lat ? (float) $att->clock_in_lat : null);
            $lng = $ping ? (float) $ping->lng : ($att && $att->clock_in_lng ? (float) $att->clock_in_lng : null);
            $capturedAt = $ping
                ? Carbon::parse($ping->captured_at)->timezone('Asia/Jakarta')
                : ($att && $att->clock_in_lat && $att->clock_in_at ? Carbon::parse($att->clock_in_at)->timezone('Asia/Jakarta') : null);

            $ageMinutes = $capturedAt ? max(0, (int) $capturedAt->diffInMinutes($now)) : null;
            $isFresh = $ageMinutes !== null && $ageMinutes <= 35;
            $dutyContext = $ping ? ($ping->duty_context ?? 'jam_kerja') : 'jam_kerja';

            $task = $activeTasks->get($emp->id);

            return [
                'employee_id' => (int) $emp->id,
                'full_name' => $emp->full_name,
                'is_technician' => (bool) $emp->is_technician,
                'on_duty' => $onDuty,
                'duty_label' => $dutyLabel,
                'tracking_on' => $isTrackingOn,
                'tracking_remaining_days' => $remainingDays,
                'tracking_until_label' => $isTrackingOn ? $until->locale('id')->translatedFormat('j M Y') : null,
                'today_pings' => (int) ($todayPingCounts[$emp->id] ?? 0),
                'active_task' => $task ? trim(($task->sub_type ?: 'Tugas').': '.$task->customer_name.($task->area_name ? ' ('.$task->area_name.')' : '')) : null,
                'lat' => $lat,
                'lng' => $lng,
                'accuracy_m' => $ping && $ping->accuracy_m !== null ? (int) $ping->accuracy_m : null,
                'duty_context' => $dutyContext,
                'context_label' => $ping ? $ping->context_label : ($att && $att->clock_in_lat ? 'Absen Masuk' : null),
                'captured_time' => $capturedAt ? $capturedAt->format('H:i') : null,
                'ago_label' => $capturedAt ? $capturedAt->locale('id')->diffForHumans() : 'Belum ada titik GPS',
                'is_fresh' => $isFresh,
            ];
        })->values()->all();

        return [
            'items' => $items,
            'today' => $today,
            'office' => [
                'lat' => $office && $office->office_lat ? (float) $office->office_lat : -8.2192,
                'lng' => $office && $office->office_lng ? (float) $office->office_lng : 114.3691,
                'name' => $office->office_name ?? 'Kantor RinoNet',
            ],
            'server_time' => $now->format('H:i:s'),
        ];
    }

    /**
     * Saklar ON (berdurasi X hari) atau OFF per karyawan (Owner & Triyas).
     */
    public function toggleTracking(int $employeeId, string $action, ?int $days, int $actorUserId): array
    {
        $emp = DB::table('employees')->where('id', $employeeId)->where('status', 'active')->first(['id', 'full_name']);
        if (! $emp) {
            return ['ok' => false, 'message' => 'Karyawan tidak ditemukan.'];
        }

        $now = now('Asia/Jakarta');

        if ($action === 'off') {
            DB::table('employees')->where('id', $employeeId)->update([
                'tracking_enabled_until' => null,
                'updated_at' => $now,
            ]);
            $this->audit->record('location_tracking_off', 'employee', $emp->full_name);

            return ['ok' => true, 'message' => "Pemantauan lokasi {$emp->full_name} dimatikan (OFF)."];
        }

        $durDays = max(1, min(365, (int) ($days ?: 7)));
        $until = $now->copy()->addDays($durDays)->endOfDay();

        DB::table('employees')->where('id', $employeeId)->update([
            'tracking_enabled_until' => $until,
            'updated_at' => $now,
        ]);

        $this->audit->record('location_tracking_on', 'employee', "{$emp->full_name} ({$durDays} hari, sampai {$until->toDateString()})");

        return [
            'ok' => true,
            'message' => "Pemantauan lokasi {$emp->full_name} aktif (ON) selama {$durDays} hari (s/d ".$until->locale('id')->translatedFormat('j M Y').').',
        ];
    }

    /**
     * Timeline lokasi + kegiatan kerja (±30 menit) untuk 1 karyawan pada tanggal tertentu.
     */
    public function getEmployeeTimeline(int $employeeId, ?string $date = null): array
    {
        $emp = DB::table('employees')->where('id', $employeeId)->first(['id', 'full_name', 'nickname', 'username']);
        if (! $emp) {
            return ['ok' => false, 'message' => 'Karyawan tidak ditemukan.'];
        }
        $displayName = trim((string) ($emp->nickname ?? '')) !== '' ? trim((string) $emp->nickname) : $emp->full_name;

        $targetDate = ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date))
            ? $date
            : now('Asia/Jakarta')->toDateString();

        $startOfDay = Carbon::parse($targetDate, 'Asia/Jakarta')->startOfDay();
        $endOfDay = Carbon::parse($targetDate, 'Asia/Jakarta')->endOfDay();

        // 1. Kumpulkan semua titik GPS hari itu
        $pings = DB::table('employee_location_pings')
            ->where('employee_id', $employeeId)
            ->whereBetween('captured_at', [$startOfDay, $endOfDay])
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->get();

        // Sertakan absen masuk jika punya GPS dan belum tercatat di pings
        $att = DB::table('attendance_logs')
            ->where('employee_id', $employeeId)
            ->where('work_date', $targetDate)
            ->first(['clock_in_at', 'clock_out_at', 'clock_in_lat', 'clock_in_lng', 'status']);

        $leave = DB::table('leave_schedules')
            ->where('employee_id', $employeeId)
            ->where('leave_date', $targetDate)
            ->where('status', 'approved')
            ->value('type');

        // 2. Kumpulkan seluruh kegiatan kerja karyawan pada tanggal tersebut
        $activities = [];

        if ($att && $att->clock_in_at) {
            $t = Carbon::parse($att->clock_in_at)->timezone('Asia/Jakarta');
            $activities[] = [
                'ts' => $t->timestamp,
                'time' => $t->format('H:i'),
                'kind' => 'Absen Masuk',
                'title' => 'Absen Masuk ('.ucfirst((string) $att->status).')',
                'area' => null,
                'detail' => null,
            ];
        }
        if ($att && $att->clock_out_at) {
            $t = Carbon::parse($att->clock_out_at)->timezone('Asia/Jakarta');
            $activities[] = [
                'ts' => $t->timestamp,
                'time' => $t->format('H:i'),
                'kind' => 'Absen Pulang',
                'title' => 'Absen Pulang',
                'area' => null,
                'detail' => null,
            ];
        }

        // Work logs (tugas diterima / diselesaikan)
        $workLogs = DB::table('work_logs as wl')
            ->where(function ($q) use ($employeeId) {
                $q->where('wl.pic_employee_id', $employeeId)
                    ->orWhereExists(function ($sub) use ($employeeId) {
                        $sub->select(DB::raw(1))
                            ->from('work_log_technicians as wt')
                            ->whereColumn('wt.work_log_id', 'wl.id')
                            ->where('wt.employee_id', $employeeId);
                    });
            })
            ->where(function ($q) use ($targetDate, $startOfDay, $endOfDay) {
                $q->where('wl.work_date', $targetDate)
                    ->orWhereBetween('wl.arrived_at', [$startOfDay, $endOfDay])
                    ->orWhereBetween('wl.completed_at', [$startOfDay, $endOfDay]);
            })
            ->select('wl.id', 'wl.customer_name', 'wl.area_name', 'wl.sub_type', 'wl.job_type', 'wl.arrived_at', 'wl.completed_at', 'wl.completion_notes', 'wl.notes')
            ->get();

        foreach ($workLogs as $wl) {
            $label = $wl->sub_type ?: $wl->job_type;
            if ($wl->arrived_at) {
                $t = Carbon::parse($wl->arrived_at)->timezone('Asia/Jakarta');
                if ($t->toDateString() === $targetDate) {
                    $activities[] = [
                        'ts' => $t->timestamp,
                        'time' => $t->format('H:i'),
                        'kind' => 'Proses Tugas',
                        'title' => "{$label}: {$wl->customer_name}",
                        'area' => $wl->area_name,
                        'detail' => $wl->notes,
                    ];
                }
            }
            if ($wl->completed_at) {
                $t = Carbon::parse($wl->completed_at)->timezone('Asia/Jakarta');
                if ($t->toDateString() === $targetDate) {
                    $activities[] = [
                        'ts' => $t->timestamp,
                        'time' => $t->format('H:i'),
                        'kind' => 'Selesai Tugas',
                        'title' => "{$label}: {$wl->customer_name}",
                        'area' => $wl->area_name,
                        'detail' => $wl->completion_notes,
                    ];
                }
            }
        }

        // Modem visit notes oleh karyawan pada hari tersebut (cocokkan nickname maupun full_name)
        $matchNames = array_values(array_unique(array_filter([
            mb_strtolower(trim($emp->full_name)),
            mb_strtolower(trim($displayName)),
        ])));
        $modemNotes = DB::table('modem_visit_notes as mn')
            ->join('work_logs as wl', 'wl.id', '=', 'mn.work_log_id')
            ->whereIn(DB::raw('LOWER(TRIM(mn.actor_name))'), $matchNames)
            ->whereBetween('mn.created_at', [$startOfDay, $endOfDay])
            ->select('mn.created_at', 'mn.status_label', 'mn.note', 'wl.customer_name', 'wl.area_name')
            ->get();

        foreach ($modemNotes as $mn) {
            $t = Carbon::parse($mn->created_at)->timezone('Asia/Jakarta');
            $activities[] = [
                'ts' => $t->timestamp,
                'time' => $t->format('H:i'),
                'kind' => 'Ambil Modem',
                'title' => ($mn->status_label ?: 'Kunjungan').": {$mn->customer_name}",
                'area' => $mn->area_name,
                'detail' => $mn->note,
            ];
        }

        usort($activities, fn ($a, $b) => $b['ts'] <=> $a['ts']);

        // 3. Pasangkan setiap titik GPS dengan kegiatan dalam rentang ±30 menit (1800 detik)
        $timeline = [];
        foreach ($pings as $p) {
            $t = Carbon::parse($p->captured_at)->timezone('Asia/Jakarta');
            $nearby = array_values(array_filter($activities, fn ($act) => abs($act['ts'] - $t->timestamp) <= 1800));

            $timeline[] = [
                'time' => $t->format('H:i'),
                'lat' => (float) $p->lat,
                'lng' => (float) $p->lng,
                'accuracy_m' => $p->accuracy_m !== null ? (int) $p->accuracy_m : null,
                'source' => $p->source,
                'duty_context' => $p->duty_context ?? 'jam_kerja',
                'context_label' => $p->context_label ?: 'Lokasi Rutin',
                'nearby_activities' => $nearby,
            ];
        }

        // Jika belum ada ping di employee_location_pings tapi ada GPS absen masuk, tampilkan 1 baris absen masuk
        if ($timeline === [] && $att && $att->clock_in_at && $att->clock_in_lat && $att->clock_in_lng) {
            $t = Carbon::parse($att->clock_in_at)->timezone('Asia/Jakarta');
            $nearby = array_values(array_filter($activities, fn ($act) => abs($act['ts'] - $t->timestamp) <= 1800));
            $timeline[] = [
                'time' => $t->format('H:i'),
                'lat' => (float) $att->clock_in_lat,
                'lng' => (float) $att->clock_in_lng,
                'accuracy_m' => null,
                'source' => 'absen_masuk',
                'duty_context' => 'jam_kerja',
                'context_label' => 'Absen Masuk',
                'nearby_activities' => $nearby,
            ];
        }

        return [
            'ok' => true,
            'employee' => ['id' => (int) $emp->id, 'full_name' => $displayName],
            'date' => $targetDate,
            'date_label' => Carbon::parse($targetDate)->locale('id')->translatedFormat('l, j F Y'),
            'day_status' => $leave ? 'Libur / '.ucfirst($leave) : ($att && $att->clock_in_at ? 'Masuk '.Carbon::parse($att->clock_in_at)->timezone('Asia/Jakarta')->format('H:i') : 'Tidak / Belum Absen'),
            'timeline' => $timeline,
            'all_activities' => $activities,
        ];
    }

    /**
     * Cek apakah karyawan ini sedang ON tracking (berlaku jam kerja maupun luar jam kerja/libur).
     * Otomatis nonaktif saat impersonasi.
     */
    public function checkMyTrackingMode(int $userId): array
    {
        if (session()->has('impersonation')) {
            return ['mode' => 'idle', 'require_gps' => false, 'should_send' => false];
        }

        $now = now('Asia/Jakarta');
        $emp = DB::table('employees')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->where('needs_attendance', true)
            ->first(['id', 'tracking_enabled_until']);

        if (! $emp || ! $emp->tracking_enabled_until) {
            return ['mode' => 'idle', 'require_gps' => false, 'should_send' => false];
        }

        $until = Carbon::parse($emp->tracking_enabled_until)->timezone('Asia/Jakarta');
        if ($until->lessThanOrEqualTo($now)) {
            return ['mode' => 'idle', 'require_gps' => false, 'should_send' => false];
        }

        $lastPing = DB::table('employee_location_pings')
            ->where('employee_id', $emp->id)
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->value('captured_at');

        $shouldSend = true;
        if ($lastPing) {
            $elapsed = abs($now->diffInSeconds(Carbon::parse($lastPing)->timezone('Asia/Jakarta')));
            $shouldSend = $elapsed >= self::MIN_ROUTINE_INTERVAL_SEC;
        }

        return [
            'mode' => 'on',
            'require_gps' => true, // Opsi 2 (Ketat): GPS wajib aktif kapan pun saklar ON
            'should_send' => $shouldSend,
            'duty_context' => $this->resolveDutyContext((int) $emp->id),
        ];
    }

    public function recordPing(int $userId, float $lat, float $lng, ?int $accuracyM, string $source, ?string $contextLabel): array
    {
        if (session()->has('impersonation')) {
            return ['ok' => false, 'message' => 'Tidak mencatat lokasi saat mode impersonasi.'];
        }

        // Anti-IDOR: employee_id selalu diambil dari sesi login user sendiri
        $emp = DB::table('employees')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first(['id', 'tracking_enabled_until']);

        if (! $emp) {
            return ['ok' => false, 'message' => 'Profil karyawan tidak ditemukan.'];
        }

        $now = now('Asia/Jakarta');
        $isTrackingOn = $emp->tracking_enabled_until && Carbon::parse($emp->tracking_enabled_until)->timezone('Asia/Jakarta')->greaterThan($now);

        if ($source !== 'action_stamp' && ! $isTrackingOn) {
            return ['ok' => false, 'message' => 'Pemantauan lokasi sedang OFF.'];
        }

        // Server-side dedupe untuk routine_30m: abaikan jika belum 25 menit sejak ping rutin terakhir
        if ($source === 'routine_30m') {
            $lastRoutine = DB::table('employee_location_pings')
                ->where('employee_id', $emp->id)
                ->where('source', 'routine_30m')
                ->orderByDesc('captured_at')
                ->value('captured_at');
            if ($lastRoutine && abs($now->diffInSeconds(Carbon::parse($lastRoutine)->timezone('Asia/Jakarta'))) < 1500) {
                return ['ok' => true, 'skipped' => true, 'captured_at' => $now->format('H:i:s')];
            }
        }

        $dutyContext = $this->resolveDutyContext((int) $emp->id);
        $cleanLabel = $contextLabel ? mb_substr(trim($contextLabel), 0, 120) : match ($source) {
            'routine_30m' => 'Lokasi Rutin',
            default => 'Aktivitas Kerja',
        };

        DB::table('employee_location_pings')->insert([
            'employee_id' => $emp->id,
            'lat' => $lat,
            'lng' => $lng,
            'accuracy_m' => $accuracyM,
            'source' => $source,
            'duty_context' => $dutyContext,
            'context_label' => $cleanLabel,
            'captured_at' => $now,
        ]);

        return ['ok' => true, 'duty_context' => $dutyContext, 'captured_at' => $now->format('H:i:s')];
    }
}
