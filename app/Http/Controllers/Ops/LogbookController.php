<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Usecase\Ops\CentralAuthUsecase;
use App\Usecase\Ops\LogbookUsecase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LogbookController extends Controller
{
    public function __construct(private readonly LogbookUsecase $logbook) {}

    public function index(Request $request)
    {
        abort_unless(
            CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('finance.full_view'),
            403
        );

        $tab = $request->query('tab') === 'ambil_modem' ? 'ambil_modem' : 'logbook';
        $canManage = CentralAuthUsecase::can('logbook.manage');

        if ($tab === 'ambil_modem') {
            $data = $this->logbook->getAmbilModemData([
                'q' => $request->query('q'),
                'area_id' => $request->query('area_id'),
                'off_bulan' => $request->query('off_bulan'),
                'modem_status' => $request->query('modem_status'),
            ], (int) Auth::id());
            $data['month'] = 'all';
            $data['jobType'] = 'AMBIL_MODEM';
            $data['status'] = null;
            $data['technicianId'] = null;
            $data['sort'] = 'newest';
            $data['logs'] = [];
            $data['paginator'] = $data['modemPaginator'];
            $data['monthStats'] = null;
        } else {
            $data = $this->logbook->getIndexData([
                'month' => $request->query('month'),
                'job_type' => $request->query('job_type'),
                'status' => $request->query('status'),
                'area_id' => $request->query('area_id'),
                'technician_id' => $request->query('technician_id'),
                'sort' => $request->query('sort'),
                'q' => $request->query('q'),
            ], (int) Auth::id());
        }

        $data['activeTab'] = $tab;
        $data['activeTaskCount'] = DB::table('work_logs')
            ->where('job_type', '!=', 'AMBIL_MODEM')
            ->whereIn('status', ['open', 'in_progress'])
            ->count();
        $data['pendingModemCount'] = $this->logbook->getModemBadgeCount($canManage);

        $uid = (int) Auth::id();
        if ($tab === 'logbook') {
            $this->logbook->markLogbookSeen($uid);
            $data['newLogbookCount'] = 0;
        } else {
            $data['newLogbookCount'] = $this->logbook->getUnreadLogbookCount($uid);
        }

        $ann = $this->logbook->getAnnouncementsForUser($uid);
        $data['announcements'] = $ann['items'];
        $data['unreadNotifCount'] = $ann['unread_count'];

        return view('ops.logbook', $data);
    }

    public function store(Request $request)
    {
        // Hanya Admin / Owner yang dapat membuat tugas baru termasuk daftar Ambil Modem
        abort_unless(CentralAuthUsecase::can('logbook.manage'), 403);
        $selfPickup = false;

        $rules = [
            'work_date' => ['nullable', 'date'],
            'session' => ['nullable', 'in:pagi,siang,sore,malam'],
            'job_type' => ['nullable', 'in:INSTALASI,SCHEDULE,MAINTENANCE,STATUS_PELANGGAN,AMBIL_MODEM'],
            'sub_type' => ['nullable', 'string', 'max:60'],
            'off_bulan' => ['nullable', 'string', 'max:30'],
            'customer_name' => ['required', 'string', 'max:160'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'area_name' => ['nullable', 'string', 'max:120'],
            'gmaps_url' => ['nullable', 'string', 'max:500'],
            'whatsapp' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'completion_notes' => ['nullable', 'string', 'max:1500'],
            'technician_ids' => ['nullable', 'array'],
            'technician_ids.*' => ['integer', 'exists:employees,id'],
            'pic_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'has_maintenance_meta' => ['nullable', 'boolean'],
            'billing_status' => ['nullable', 'in:lunas,belum_lunas'],
            'billing_paid_date' => ['nullable', 'date'],
            'olt_status' => ['nullable', 'in:online,offline'],
            'olt_rx_raw' => ['nullable', 'string', 'max:20'],
            'traffic_normal' => ['nullable', 'boolean'],
            'ping_normal' => ['nullable', 'boolean'],
            'extra_note' => ['nullable', 'string', 'max:1000'],
            'chat_photos' => ['nullable', 'array', 'max:2'],
            'chat_photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];

        $resolvedCat = $request->filled('sub_type')
            ? LogbookUsecase::resolveCategoryFromSubType((string) $request->input('sub_type'), $request->input('job_type'))
            : (string) $request->input('job_type');

        if ($resolvedCat === 'INSTALASI') {
            $rules['gmaps_url'] = ['required', 'string', 'max:500'];
            $rules['whatsapp'] = ['required', 'string', 'min:8', 'max:120'];
        }

        $data = $request->validate($rules, [
            'gmaps_url.required' => 'Link Google Maps wajib diisi untuk pekerjaan INSTALASI.',
            'whatsapp.required' => 'Nomor WhatsApp pelanggan wajib diisi untuk pekerjaan INSTALASI.',
            'chat_photos.max' => 'Maksimal 2 foto screenshot percakapan.',
            'chat_photos.*.mimes' => 'Foto screenshot harus berformat JPG, PNG, atau WEBP.',
            'chat_photos.*.max' => 'Ukuran setiap foto screenshot maksimal 5 MB.',
        ]);

        if ($resolvedCat === 'INSTALASI' && ! preg_match('/https?:\/\/[^\s|]+/i', (string) ($data['gmaps_url'] ?? ''))) {
            return back()->withErrors(['gmaps_url' => 'Link Google Maps harus berisi URL http:// atau https:// yang valid.'])->withInput();
        }

        if ($selfPickup) {
            $data['job_type'] = 'AMBIL_MODEM';
        }

        $chatPhotos = $request->file('chat_photos', []);
        if (! is_array($chatPhotos)) {
            $chatPhotos = $chatPhotos ? [$chatPhotos] : [];
        }

        $this->logbook->createTask($data, (int) Auth::id(), $selfPickup, $chatPhotos);

        if ($resolvedCat === 'AMBIL_MODEM') {
            return redirect()->route('ops.logbook', ['tab' => 'ambil_modem'])->with('success', 'Tugas Ambil Modem berhasil ditambahkan.');
        }

        if (strtolower((string) ($data['sub_type'] ?? '')) === 'whatsapp') {
            return back()->with('success', 'Catatan Whatsapp selesai disimpan langsung ke Logbook.');
        }

        return back()->with('success', 'Tugas berhasil ditambahkan.');
    }

    public function modemVisit(Request $request, int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage'), 403);

        $data = $request->validate([
            'outcome' => ['required', 'in:berhasil,gagal,jadwal_ulang,konfirmasi_admin,bermasalah'],
            'note' => ['nullable', 'string', 'max:1000', 'required_if:outcome,bermasalah'],
        ], [
            'note.required_if' => 'Alasan wajib diisi jika modem tidak bisa diambil / bermasalah.',
        ]);

        $res = $this->logbook->recordModemVisit($id, $data['outcome'], $data['note'] ?? null, (int) Auth::id());

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function modemReview(Request $request, int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage'), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approve_done,approve_problem,return_available'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $res = $this->logbook->reviewModemTask($id, $data['decision'], $data['admin_note'] ?? null, (int) Auth::id());

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function arrive(int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.work'), 403);
        $res = $this->logbook->markArrived($id, (int) Auth::id());

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function cancelArrive(int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage'), 403);
        $res = $this->logbook->cancelArrival($id, (int) Auth::id());

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function customerLookup(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage'), 403);
        $q = trim((string) $request->query('q', ''));

        return response()->json([
            'customers' => $this->logbook->lookupCustomerDefaults($q),
        ]);
    }

    public function chatPhoto(int $id, int $slot)
    {
        abort_unless(
            CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('finance.full_view'),
            403
        );
        abort_unless(in_array($slot, [0, 1], true), 404);

        $row = DB::table('work_logs')->where('id', $id)->first(['maintenance_meta']);
        abort_if(! $row || ! $row->maintenance_meta, 404);

        $meta = is_string($row->maintenance_meta) ? json_decode($row->maintenance_meta, true) : (array) $row->maintenance_meta;
        $photos = is_array($meta['chat_photos'] ?? null) ? array_values($meta['chat_photos']) : [];
        $path = $photos[$slot] ?? null;

        abort_unless(is_string($path) && str_starts_with($path, 'worklogs/chat/') && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path));
    }

    public function complete(Request $request, int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.work'), 403);

        $data = $request->validate([
            'pic_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'technician_ids' => ['nullable', 'array'],
            'technician_ids.*' => ['integer', 'exists:employees,id'],
            'completion_notes' => ['required', 'string', 'max:1500'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'completion_notes.required' => 'Isi catatan hasil penanganan sebelum menyelesaikan pekerjaan.',
        ]);

        $res = $this->logbook->markCompleted($id, $data, (int) Auth::id(), $request->file('photo'));

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function customerHistory(Request $request)
    {
        abort_unless(CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('finance.full_view'), 403);
        $name = trim((string) $request->query('name', ''));

        return response()->json([
            'customer' => $name,
            'history' => $name !== '' ? $this->logbook->getCustomerHistory($name) : [],
        ]);
    }

    public function activeTasks()
    {
        abort_unless(CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage'), 403);

        $rows = DB::table('work_logs')
            ->where('job_type', '!=', 'AMBIL_MODEM')
            ->whereIn('status', ['open', 'in_progress'])
            ->orderByRaw("CASE status WHEN 'in_progress' THEN 0 ELSE 1 END")
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get(['id', 'customer_name', 'area_name', 'sub_type', 'job_type', 'status', 'notes'])
            ->map(function ($r) {
                $r->notes = LogbookUsecase::cleanDisplayNotes($r->notes);

                return $r;
            });

        return response()->json(['tasks' => $rows]);
    }

    public function update(Request $request, int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage'), 403);

        $data = $request->validate([
            'work_date' => ['required', 'date'],
            'session' => ['required', 'in:pagi,siang,sore,malam'],
            'job_type' => ['nullable', 'in:INSTALASI,SCHEDULE,MAINTENANCE,STATUS_PELANGGAN,AMBIL_MODEM'],
            'sub_type' => ['nullable', 'string', 'max:60'],
            'off_bulan' => ['nullable', 'string', 'max:30'],
            'customer_name' => ['required', 'string', 'max:160'],
            'area_id' => ['nullable', 'integer', 'exists:areas,id'],
            'gmaps_url' => ['nullable', 'url', 'max:500'],
            'whatsapp' => ['nullable', 'string', 'max:40'],
            'status' => ['required', 'in:open,in_progress,completed,cancelled'],
            'notes' => ['nullable', 'string', 'max:1500'],
            'completion_notes' => ['nullable', 'string', 'max:1500'],
            'technician_ids' => ['nullable', 'array'],
            'technician_ids.*' => ['integer', 'exists:employees,id'],
        ]);

        $res = $this->logbook->updateTask($id, $data);

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function destroy(int $id)
    {
        abort_unless(CentralAuthUsecase::can('logbook.manage'), 403);
        $this->logbook->deleteTask($id);

        return back()->with('success', 'Tugas logbook dihapus.');
    }
}
