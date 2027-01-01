<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Usecase\Ops\AttendanceUsecase;
use App\Usecase\Ops\CentralAuthUsecase;
use App\Usecase\Ops\LogbookUsecase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceUsecase $attendance,
        private readonly LogbookUsecase $logbook
    ) {}

    /**
     * Work-First Mobile Home: prioritizes field tasks & fast documentation,
     * with a compact 1-line attendance status strip linking to dedicated Attendance page.
     */
    public function home(Request $request)
    {
        $attData = $this->attendance->getDashboardData((int) Auth::id());
        $search = trim((string) $request->query('q', ''));

        if ($search !== '') {
            $logData = $this->logbook->getIndexData(['q' => $search, 'month' => 'all'], (int) Auth::id());
            $taskLogs = array_slice($logData['logs'], 0, 30);
        } else {
            $logData = $this->logbook->getIndexData(['status' => 'active', 'month' => 'all'], (int) Auth::id());
            // Tab Tugas fokus ke pekerjaan selain Ambil Modem (Ambil Modem punya tab sendiri)
            $taskLogs = array_values(array_filter($logData['logs'], fn ($l) => $l->job_type !== 'AMBIL_MODEM'));
        }

        $activeTaskCount = DB::table('work_logs')
            ->where('job_type', '!=', 'AMBIL_MODEM')
            ->whereIn('status', ['open', 'in_progress'])
            ->count();
        $pendingModemCount = $this->logbook->getModemBadgeCount(CentralAuthUsecase::can('logbook.manage'));

        $uid = (int) Auth::id();
        $ann = $this->logbook->getAnnouncementsForUser($uid);

        return view('ops.home', array_merge($attData, [
            'search' => $search,
            'activeLogs' => $taskLogs,
            'activeLogCount' => $activeTaskCount,
            'newLogbookCount' => $this->logbook->getUnreadLogbookCount($uid),
            'pendingModemCount' => $pendingModemCount,
            'announcements' => $ann['items'],
            'unreadNotifCount' => $ann['unread_count'],
            'growth' => $this->logbook->getCustomerGrowthStats(),
            'technicians' => $logData['technicians'],
            'areas' => $logData['areas'],
            'jobTypes' => $logData['jobTypes'],
            'subTypeGroups' => $logData['subTypeGroups'],
            'myEmployeeId' => $logData['myEmployeeId'],
        ]));
    }

    public function markAnnouncementRead(int $id)
    {
        $exists = DB::table('announcements')->where('id', $id)->where('is_active', true)->exists();
        abort_unless($exists, 404);

        $uid = (int) Auth::id();
        DB::table('announcement_reads')->updateOrInsert(
            ['announcement_id' => $id, 'user_id' => $uid],
            ['read_at' => now('Asia/Jakarta')]
        );

        $ann = $this->logbook->getAnnouncementsForUser($uid);

        return response()->json([
            'ok' => true,
            'unread_count' => $ann['unread_count'],
        ]);
    }

    public function index(Request $request)
    {
        $date = $request->query('date');
        $isSuperadmin = (int) (Auth::user()?->access_type ?? 2) === 1;

        return view('ops.attendance', array_merge(
            $this->attendance->getDashboardData((int) Auth::id(), $date),
            ['isSuperadmin' => $isSuperadmin]
        ));
    }

    public function media(string $type, int $id)
    {
        if ($type === 'attendance') {
            $row = DB::table('attendance_logs')->where('id', $id)->first();
            abort_if(! $row || ! $row->photo_path, 404);

            $myEmpId = DB::table('employees')->where('user_id', Auth::id())->value('id');
            $allowed = CentralAuthUsecase::can('attendance.manage') || ((int) $row->employee_id === (int) $myEmpId);
            abort_unless($allowed, 403);

            $path = $row->photo_path;
        } elseif ($type === 'invoice') {
            abort_unless(CentralAuthUsecase::can('inventory.manage') || CentralAuthUsecase::can('finance.full_view'), 403);
            $row = DB::table('stock_transactions')->where('id', $id)->first();
            abort_if(! $row || ! $row->invoice_photo_path, 404);
            $path = $row->invoice_photo_path;
        } else {
            $row = DB::table('work_logs')->where('id', $id)->first();
            abort_if(! $row || ! $row->photo_path, 404);
            abort_unless(CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('finance.full_view'), 403);

            $path = $row->photo_path;
        }

        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }

    public function clockIn(Request $request)
    {
        $empId = DB::table('employees')->where('user_id', Auth::id())->value('id');
        if (! $empId) {
            return back()->with('error', 'Profil karyawan belum tertaut dengan akun Anda.');
        }

        $data = $request->validate([
            'lat' => ['nullable', 'numeric'],
            'lng' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string', 'max:300'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ]);

        $res = $this->attendance->clockIn(
            (int) $empId,
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
            $data['notes'] ?? null,
            $request->file('photo')
        );

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function clockOut(Request $request)
    {
        $empId = DB::table('employees')->where('user_id', Auth::id())->value('id');
        if (! $empId) {
            return back()->with('error', 'Profil karyawan belum tertaut dengan akun Anda.');
        }

        $data = $request->validate([
            'lat' => ['nullable', 'numeric'],
            'lng' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $res = $this->attendance->clockOut(
            (int) $empId,
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null,
            $data['notes'] ?? null
        );

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function manualCorrection(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('attendance.manage'), 403);

        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'work_date' => ['required', 'date'],
            'clock_in_time' => ['nullable', 'date_format:H:i'],
            'clock_out_time' => ['nullable', 'date_format:H:i'],
            'status' => ['required', 'in:hadir,terlambat,setengah_hari,manual'],
            'notes' => ['nullable', 'string', 'max:400'],
        ]);

        $this->attendance->saveManualCorrection($data, (int) Auth::id());

        return back()->with('success', 'Koreksi absensi manual berhasil disimpan.');
    }

    public function leaves(Request $request)
    {
        $month = $request->query('month');
        $myEmpId = DB::table('employees')->where('user_id', Auth::id())->value('id');

        return view('ops.leaves', array_merge(
            $this->attendance->getLeavesData($month, $myEmpId ? (int) $myEmpId : null),
            ['myEmpId' => $myEmpId]
        ));
    }

    public function storeLeave(Request $request)
    {
        $canManage = CentralAuthUsecase::can('attendance.manage');
        $myEmpId = DB::table('employees')->where('user_id', Auth::id())->value('id');

        $data = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'leave_date' => ['required', 'date'],
            'type' => ['required', 'in:libur,izin,sakit,cuti,tukar_libur'],
            'notes' => ['nullable', 'string', 'max:400'],
            'skd_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:4096'],
        ]);

        $isManagerOverride = $canManage && ! empty($data['employee_id']) && (int) $data['employee_id'] !== (int) $myEmpId;
        $data['employee_id'] = $canManage && ! empty($data['employee_id']) ? (int) $data['employee_id'] : (int) $myEmpId;
        if (! $data['employee_id']) {
            return back()->with('error', 'Karyawan tidak ditemukan.');
        }

        $res = $this->attendance->submitLeave($data, $request->file('skd_file'), $isManagerOverride || $canManage, (int) Auth::id());

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function cancelLeave(int $id)
    {
        $res = $this->attendance->cancelLeave($id, (int) Auth::id(), CentralAuthUsecase::can('attendance.manage'));

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function updateLeaveStatus(Request $request, int $id)
    {
        abort_unless(CentralAuthUsecase::can('attendance.manage'), 403);

        $data = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ]);

        $this->attendance->updateLeaveStatus($id, $data['status'], (int) Auth::id());

        return back()->with('success', 'Status pengajuan libur/izin diperbarui.');
    }
}
