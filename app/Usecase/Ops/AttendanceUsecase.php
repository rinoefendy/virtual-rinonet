<?php

namespace App\Usecase\Ops;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class AttendanceUsecase
{
    public function __construct(private readonly AuditUsecase $audit) {}

    public function getDashboardData(int $userId, ?string $date = null): array
    {
        $today = $date ?: now('Asia/Jakarta')->toDateString();
        $settings = DB::table('attendance_settings')->first();

        $myEmployee = DB::table('employees')
            ->where('user_id', $userId)
            ->selectRaw("employees.*, COALESCE(NULLIF(TRIM(nickname), ''), full_name) as full_name")
            ->first();
        $myLogToday = $myEmployee
            ? DB::table('attendance_logs')
                ->where('employee_id', $myEmployee->id)
                ->where('work_date', $today)
                ->first()
            : null;

        $activeEmployees = DB::table('employees as e')
            ->leftJoin('org_divisi as d', 'd.id', '=', 'e.divisi_id')
            ->leftJoin('org_jabatan as j', 'j.id', '=', 'e.jabatan_id')
            ->where('e.status', 'active')
            ->selectRaw("e.*, COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name) as full_name, d.name as divisi_name, j.name as jabatan_name")
            ->orderByDesc('e.is_technician')
            ->orderByRaw("COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name)")
            ->get();

        $logsToday = DB::table('attendance_logs')
            ->where('work_date', $today)
            ->get()
            ->keyBy('employee_id');

        $leavesToday = DB::table('leave_schedules')
            ->where('leave_date', $today)
            ->where('status', 'approved')
            ->get()
            ->keyBy('employee_id');

        $teamStatus = [];
        $summary = ['hadir' => 0, 'terlambat' => 0, 'libur_izin' => 0, 'belum_absen' => 0];

        foreach ($activeEmployees as $emp) {
            $log = $logsToday->get($emp->id);
            $leave = $leavesToday->get($emp->id);

            if ($log) {
                $state = $log->status;
                if ($state === 'terlambat') {
                    $summary['terlambat']++;
                } else {
                    $summary['hadir']++;
                }
            } elseif ($leave) {
                $state = $leave->type;
                $summary['libur_izin']++;
            } else {
                $state = $emp->needs_attendance ? 'belum_absen' : 'bebas_absen';
                if ($emp->needs_attendance) {
                    $summary['belum_absen']++;
                }
            }

            if (! $emp->needs_attendance) {
                continue;
            }

            $teamStatus[] = (object) [
                'employee' => $emp,
                'log' => $log,
                'leave' => $leave,
                'state' => $state,
            ];
        }

        // Coverage Alert for today + next 3 days (technicians available vs min_technicians_per_day)
        $minTech = (int) ($settings->min_technicians_per_day ?? 2);
        $totalTech = $activeEmployees->where('is_technician', true)->count();
        $techIds = $activeEmployees->where('is_technician', true)->pluck('id')->all();
        $coverageAlerts = [];

        if ($totalTech > 0) {
            for ($i = 0; $i < 4; $i++) {
                $checkDate = Carbon::parse($today)->addDays($i)->toDateString();
                $offCount = DB::table('leave_schedules')
                    ->where('leave_date', $checkDate)
                    ->where('status', 'approved')
                    ->whereIn('employee_id', $techIds)
                    ->count();
                $available = max(0, $totalTech - $offCount);
                if ($available < $minTech) {
                    $coverageAlerts[] = (object) [
                        'date' => $checkDate,
                        'available' => $available,
                        'total' => $totalTech,
                        'min_required' => $minTech,
                    ];
                }
            }
        }

        $announcements = DB::table('announcements')
            ->where('is_active', true)
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->all();

        // Monthly recap for selected date's month
        $monthStart = Carbon::parse($today)->startOfMonth()->toDateString();
        $monthEnd = Carbon::parse($today)->endOfMonth()->toDateString();

        $monthlyCounts = DB::table('attendance_logs')
            ->whereBetween('work_date', [$monthStart, $monthEnd])
            ->selectRaw("employee_id, COUNT(*) as total_days, SUM(CASE WHEN status = 'terlambat' THEN 1 ELSE 0 END) as late_days")
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $monthlyLeaves = DB::table('leave_schedules')
            ->whereBetween('leave_date', [$monthStart, $monthEnd])
            ->where('status', 'approved')
            ->selectRaw('employee_id, COUNT(*) as leave_days')
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        return [
            'today' => $today,
            'settings' => $settings,
            'myEmployee' => $myEmployee,
            'myLogToday' => $myLogToday,
            'teamStatus' => $teamStatus,
            'summary' => $summary,
            'coverageAlerts' => $coverageAlerts,
            'announcements' => $announcements,
            'activeEmployees' => $activeEmployees,
            'monthlyCounts' => $monthlyCounts,
            'monthlyLeaves' => $monthlyLeaves,
        ];
    }

    public function clockIn(int $employeeId, ?float $lat, ?float $lng, ?string $notes = null, ?UploadedFile $photo = null): array
    {
        $now = now('Asia/Jakarta');
        $today = $now->toDateString();
        $settings = DB::table('attendance_settings')->first();

        $existing = DB::table('attendance_logs')
            ->where('employee_id', $employeeId)
            ->where('work_date', $today)
            ->first();

        if ($existing && $existing->clock_in_at) {
            return ['ok' => false, 'message' => 'Anda sudah melakukan absen datang hari ini.'];
        }

        $distance = null;
        if ($settings && $settings->office_lat !== null && $settings->office_lng !== null && $lat !== null && $lng !== null) {
            $distance = $this->haversineMeters((float) $settings->office_lat, (float) $settings->office_lng, $lat, $lng);
            $radius = (int) ($settings->radius_meters ?: 150);
            if ($distance > $radius) {
                return [
                    'ok' => false,
                    'message' => "Lokasi Anda berjarak {$distance}m dari kantor (maksimal {$radius}m). Silakan mendekat ke area kantor atau hubungi HR untuk koreksi.",
                ];
            }
        }

        $photoPath = $photo ? $photo->store('attendance', 'local') : null;

        $workStart = $settings->work_start ?? '08:00';
        $tolerance = (int) ($settings->late_tolerance_minutes ?? 15);
        $deadline = Carbon::parse("{$today} {$workStart}", 'Asia/Jakarta')->addMinutes($tolerance);
        $status = $now->greaterThan($deadline) ? 'terlambat' : 'hadir';

        DB::table('attendance_logs')->updateOrInsert(
            ['employee_id' => $employeeId, 'work_date' => $today],
            [
                'clock_in_at' => $now,
                'clock_in_lat' => $lat,
                'clock_in_lng' => $lng,
                'clock_in_distance_m' => $distance,
                'photo_path' => $photoPath,
                'status' => $status,
                'is_manual' => false,
                'notes' => $notes ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        return ['ok' => true, 'message' => $status === 'terlambat' ? 'Absen datang tercatat (Terlambat).' : 'Absen datang berhasil dicatat.'];
    }

    public function clockOut(int $employeeId, ?float $lat, ?float $lng, ?string $notes = null): array
    {
        $now = now('Asia/Jakarta');
        $today = $now->toDateString();

        $existing = DB::table('attendance_logs')
            ->where('employee_id', $employeeId)
            ->where('work_date', $today)
            ->first();

        if (! $existing || ! $existing->clock_in_at) {
            return ['ok' => false, 'message' => 'Anda belum melakukan absen datang hari ini.'];
        }

        DB::table('attendance_logs')->where('id', $existing->id)->update([
            'clock_out_at' => $now,
            'clock_out_lat' => $lat,
            'clock_out_lng' => $lng,
            'notes' => $notes ? trim(($existing->notes ? $existing->notes.' | ' : '').$notes) : $existing->notes,
            'updated_at' => $now,
        ]);

        return ['ok' => true, 'message' => 'Absen pulang berhasil dicatat.'];
    }

    public function saveManualCorrection(array $data, int $actorId): void
    {
        $now = now('Asia/Jakarta');
        $date = $data['work_date'];
        $clockIn = ! empty($data['clock_in_time']) ? Carbon::parse("{$date} {$data['clock_in_time']}", 'Asia/Jakarta') : null;
        $clockOut = ! empty($data['clock_out_time']) ? Carbon::parse("{$date} {$data['clock_out_time']}", 'Asia/Jakarta') : null;

        DB::table('attendance_logs')->updateOrInsert(
            ['employee_id' => (int) $data['employee_id'], 'work_date' => $date],
            [
                'clock_in_at' => $clockIn,
                'clock_out_at' => $clockOut,
                'status' => $data['status'],
                'is_manual' => true,
                'notes' => $data['notes'] ?: 'Koreksi absen manual oleh HR/Admin',
                'updated_by' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $empName = DB::table('employees')->where('id', $data['employee_id'])->value('full_name');
        $this->audit->record('attendance_manual_correction', 'attendance_log', "{$empName} ({$date})", [
            'status' => $data['status'],
        ]);
    }

    public function getLeavesData(?string $month = null, ?int $myEmpId = null): array
    {
        $activeMonth = $month ?: now('Asia/Jakarta')->format('Y-m');
        $start = Carbon::parse("{$activeMonth}-01")->startOfMonth()->toDateString();
        $end = Carbon::parse("{$activeMonth}-01")->endOfMonth()->toDateString();

        $leaves = DB::table('leave_schedules as l')
            ->join('employees as e', 'e.id', '=', 'l.employee_id')
            ->whereBetween('l.leave_date', [$start, $end])
            ->selectRaw("l.*, COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name) as full_name, e.username, e.is_technician")
            ->orderByDesc('l.leave_date')
            ->orderByRaw("COALESCE(NULLIF(TRIM(e.nickname), ''), e.full_name)")
            ->get()
            ->all();

        $employees = DB::table('employees')
            ->where('status', 'active')
            ->selectRaw("employees.*, COALESCE(NULLIF(TRIM(nickname), ''), full_name) as full_name")
            ->orderByRaw("COALESCE(NULLIF(TRIM(nickname), ''), full_name)")
            ->get()
            ->all();

        [$pStart, $pEnd] = $this->leavePeriodBounds(now('Asia/Jakarta'));
        $myQuotaUsed = $myEmpId
            ? DB::table('leave_schedules')
                ->where('employee_id', $myEmpId)
                ->whereBetween('leave_date', [$pStart, $pEnd])
                ->whereIn('type', ['libur', 'tukar_libur'])
                ->whereIn('status', ['approved', 'pending'])
                ->count()
            : 0;

        return [
            'month' => $activeMonth,
            'leaves' => $leaves,
            'employees' => $employees,
            'myQuotaUsed' => $myQuotaUsed,
            'periodStart' => $pStart,
            'periodEnd' => $pEnd,
            'todayDate' => now('Asia/Jakarta')->toDateString(),
        ];
    }

    public function submitLeave(array $data, ?UploadedFile $skdFile, bool $isManagerOverride, int $actorId): array
    {
        $empId = (int) $data['employee_id'];
        $leaveDate = Carbon::parse($data['leave_date'], 'Asia/Jakarta');
        $type = $data['type'];
        $isLiburType = in_array($type, ['libur', 'tukar_libur'], true);

        $status = 'approved';
        $message = 'Jadwal berhasil dicatat.';

        if (! $isManagerOverride && $isLiburType) {
            [$pStart, $pEnd] = $this->leavePeriodBounds($leaveDate);

            $periodUsed = DB::table('leave_schedules')
                ->where('employee_id', $empId)
                ->whereBetween('leave_date', [$pStart, $pEnd])
                ->where('leave_date', '<>', $leaveDate->toDateString())
                ->whereIn('type', ['libur', 'tukar_libur'])
                ->whereIn('status', ['approved', 'pending'])
                ->count();

            if ($periodUsed >= 4) {
                return [
                    'ok' => false,
                    'message' => "Kuota libur periode {$pStart} s/d {$pEnd} (maks. 4 hari) sudah penuh. Hubungi Owner/Finance jika darurat.",
                ];
            }

            $weekStart = $leaveDate->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $weekEnd = $leaveDate->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();

            $weekUsed = DB::table('leave_schedules')
                ->where('employee_id', $empId)
                ->whereBetween('leave_date', [$weekStart, $weekEnd])
                ->where('leave_date', '<>', $leaveDate->toDateString())
                ->whereIn('type', ['libur', 'tukar_libur'])
                ->whereIn('status', ['approved', 'pending'])
                ->count();

            if ($weekUsed >= 1) {
                $status = 'pending';
                $message = 'Pengajuan libur ke-2 dalam minggu yang sama berhasil dikirim dan menunggu persetujuan Owner/Finance.';
            } else {
                $status = 'approved';
                $message = 'Tanggal libur langsung aktif (auto-sah, batas 1 libur/minggu).';
            }
        } elseif ($isManagerOverride) {
            $status = 'approved';
            $message = 'Jadwal libur/izin (darurat/pengelola) langsung dicatat & aktif.';
        } else {
            $status = 'approved';
            $message = 'Laporan izin/sakit berhasil dicatat.';
        }

        $skdPath = null;
        if ($skdFile) {
            $skdPath = $skdFile->store('skd', 'public');
        }

        $now = now();
        DB::table('leave_schedules')->updateOrInsert(
            ['employee_id' => $empId, 'leave_date' => $leaveDate->toDateString()],
            [
                'type' => $type,
                'status' => $status,
                'skd_path' => $skdPath,
                'notes' => ($data['notes'] ?? '') ?: null,
                'approved_by' => $status === 'approved' ? $actorId : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $empName = DB::table('employees')->where('id', $empId)->value('full_name');
        $this->audit->record('leave_submitted', 'leave_schedule', "{$empName} ({$leaveDate->toDateString()})", [
            'type' => $type,
            'status' => $status,
        ]);

        return ['ok' => true, 'message' => $message, 'status' => $status];
    }

    public function cancelLeave(int $id, int $actorUserId, bool $isManager): array
    {
        $leave = DB::table('leave_schedules')->where('id', $id)->first();
        if (! $leave) {
            return ['ok' => false, 'message' => 'Data jadwal tidak ditemukan.'];
        }

        if (! $isManager) {
            $myEmpId = DB::table('employees')->where('user_id', $actorUserId)->value('id');
            if ((int) $leave->employee_id !== (int) $myEmpId) {
                return ['ok' => false, 'message' => 'Anda hanya bisa membatalkan jadwal libur milik sendiri.'];
            }
            $today = now('Asia/Jakarta')->toDateString();
            if ($leave->leave_date <= $today) {
                return ['ok' => false, 'message' => 'Batal/tukar libur mandiri maksimal sampai 23:59 H-1 sebelum tanggal libur.'];
            }
        }

        DB::table('leave_schedules')->where('id', $id)->delete();
        $this->audit->record('leave_cancelled', 'leave_schedule', "Leave #{$id} ({$leave->leave_date})");

        return ['ok' => true, 'message' => 'Jadwal libur berhasil dibatalkan.'];
    }

    private function leavePeriodBounds(Carbon $ref): array
    {
        if ($ref->day >= 11) {
            $start = $ref->copy()->day(11);
            $end = $ref->copy()->addMonthNoOverflow()->day(10);
        } else {
            $start = $ref->copy()->subMonthNoOverflow()->day(11);
            $end = $ref->copy()->day(10);
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    public function updateLeaveStatus(int $id, string $status, int $actorId): void
    {
        $leave = DB::table('leave_schedules')->where('id', $id)->first();
        if (! $leave) {
            return;
        }
        DB::table('leave_schedules')->where('id', $id)->update([
            'status' => $status,
            'approved_by' => $actorId,
            'updated_at' => now(),
        ]);

        $this->audit->record('leave_status_updated', 'leave_schedule', "Leave #{$id} -> {$status}");
    }

    private function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round(2 * $earthRadius * asin(min(1, sqrt($a))));
    }
}
