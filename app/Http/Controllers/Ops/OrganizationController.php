<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Usecase\Ops\CentralAuthUsecase;
use App\Usecase\Ops\FirebaseLegacySyncUsecase;
use App\Usecase\Ops\OrganizationUsecase;
use App\Usecase\Ops\SupabaseLegacySyncUsecase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationUsecase $org) {}

    public function index()
    {
        abort_unless(
            CentralAuthUsecase::can('payroll.manage') || CentralAuthUsecase::can('attendance.manage') || CentralAuthUsecase::can('logbook.manage'),
            403
        );

        $sbEnabled = app(SupabaseLegacySyncUsecase::class)->isConfigured();
        $fbEnabled = app(FirebaseLegacySyncUsecase::class)->isConfigured();

        return view('ops.team', array_merge($this->org->getTeamPageData(), [
            'legacySyncEnabled' => $sbEnabled || $fbEnabled,
        ]));
    }

    public function syncLegacy(SupabaseLegacySyncUsecase $sbSync, FirebaseLegacySyncUsecase $fbSync)
    {
        abort_unless((int) Auth::user()?->access_type === 1, 403);
        if (! $sbSync->isConfigured() && ! $fbSync->isConfigured()) {
            return redirect()->route('ops.team')->with('error', 'Koneksi transisi sudah dimatikan (key sudah dihapus).');
        }

        $parts = [];
        if ($sbSync->isConfigured()) {
            $s = $sbSync->syncAll(false);
            $parts[] = sprintf(
                'Supabase: %d karyawan, %d absen harian, %d barang (%d tx baru)',
                (int) ($s['employees']['synced'] ?? 0),
                (int) ($s['attendance_logs']['daily_records'] ?? 0),
                (int) ($s['stock_items'] ?? 0),
                (int) ($s['stock_transactions']['newly_inserted'] ?? 0)
            );
        }
        if ($fbSync->isConfigured()) {
            $f = $fbSync->syncAll();
            $parts[] = sprintf(
                'Firebase: %d logbook baru (%d diperbarui)',
                (int) ($f['daily_work_logs']['newly_inserted'] ?? 0),
                (int) ($f['daily_work_logs']['updated'] ?? 0)
            );
        }

        return redirect()->route('ops.team')->with('success', 'Sync selesai. ' . implode(' | ', $parts));
    }

    public function storeEmployee(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('payroll.manage') || CentralAuthUsecase::can('attendance.manage'), 403);

        $data = $request->validate([
            'username' => ['required', 'string', 'max:80', 'alpha_dash'],
            'full_name' => ['required', 'string', 'max:160'],
            'nickname' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'divisi_id' => ['nullable', 'integer', 'exists:org_divisi,id'],
            'jabatan_id' => ['nullable', 'integer', 'exists:org_jabatan,id'],
            'central_role' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', 'min:6'],
            'needs_attendance' => ['nullable', 'boolean'],
            'is_technician' => ['nullable', 'boolean'],
        ]);

        $res = $this->org->createEmployee($data);

        return redirect()->route('ops.team')->with(
            'success',
            $res['attached_existing']
                ? "Karyawan {$data['full_name']} tertaut ke akun Central Auth yang sudah ada (password tetap sama)."
                : "Karyawan {$data['full_name']} berhasil dibuat & langsung terdaftar di Central Auth."
        );
    }

    public function toggleEmployeeStatus(int $id)
    {
        abort_unless(CentralAuthUsecase::can('payroll.manage') || CentralAuthUsecase::can('attendance.manage'), 403);

        return redirect()->route('ops.team')->with('success', $this->org->toggleEmployeeStatus($id));
    }

    public function updateEmployeeNickname(Request $request, int $id)
    {
        abort_unless(CentralAuthUsecase::can('payroll.manage') || CentralAuthUsecase::can('attendance.manage'), 403);

        $data = $request->validate([
            'nickname' => ['nullable', 'string', 'max:60'],
        ]);

        return redirect()->route('ops.team')->with('success', $this->org->updateEmployeeNickname($id, $data['nickname'] ?? null));
    }

    public function storeArea(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('payroll.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:80'],
        ]);
        $this->org->saveArea($data['name'], $data['region'] ?? null);

        return redirect()->route('ops.team')->with('success', 'Area layanan berhasil disimpan.');
    }

    public function destroyArea(int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('payroll.manage'), 403);
        $this->org->deleteArea($id);

        return redirect()->route('ops.team')->with('success', 'Area dihapus.');
    }

    public function storeDivisi(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('payroll.manage') || CentralAuthUsecase::can('attendance.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);
        $this->org->saveDivisi($data['name'], $data['description'] ?? null);

        return redirect()->route('ops.team')->with('success', 'Divisi berhasil disimpan.');
    }

    public function saveSettings(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('attendance.manage') || CentralAuthUsecase::can('payroll.manage'), 403);
        $data = $request->validate([
            'office_name' => ['required', 'string', 'max:120'],
            'office_lat' => ['nullable', 'numeric'],
            'office_lng' => ['nullable', 'numeric'],
            'radius_meters' => ['required', 'integer', 'min:20', 'max:5000'],
            'work_start' => ['required', 'date_format:H:i'],
            'work_end' => ['required', 'date_format:H:i'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'min_technicians_per_day' => ['required', 'integer', 'min:1', 'max:50'],
            'cutoff_day' => ['required', 'integer', 'min:1', 'max:31'],
        ]);

        $this->org->saveSettings($data);

        return redirect()->route('ops.team')->with('success', 'Pengaturan absensi & coverage kantor diperbarui.');
    }

    public function storeAnnouncement(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('attendance.manage') || CentralAuthUsecase::can('payroll.manage'), 403);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:2000'],
            'slot' => ['required', 'in:pagi,siang,umum'],
        ]);
        $this->org->createAnnouncement($data, (int) Auth::id());

        return redirect()->route('ops.team')->with('success', 'Pengumuman berhasil diterbitkan.');
    }

    public function toggleAnnouncement(int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('attendance.manage') || CentralAuthUsecase::can('payroll.manage'), 403);
        $this->org->toggleAnnouncement($id);

        return redirect()->route('ops.team')->with('success', 'Status pengumuman diperbarui.');
    }
}
