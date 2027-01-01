<?php

namespace App\Usecase\Ops;

use Illuminate\Support\Facades\DB;

class OrganizationUsecase
{
    public function __construct(
        private readonly CentralAuthUsecase $centralAuth,
        private readonly AuditUsecase $audit
    ) {}

    public function getTeamPageData(): array
    {
        return [
            'employees' => DB::table('employees as e')
                ->leftJoin('org_divisi as d', 'd.id', '=', 'e.divisi_id')
                ->leftJoin('org_jabatan as j', 'j.id', '=', 'e.jabatan_id')
                ->select('e.*', 'd.name as divisi_name', 'j.name as jabatan_name')
                ->orderByRaw("CASE WHEN e.status = 'active' THEN 0 ELSE 1 END")
                ->orderBy('e.full_name')
                ->get()
                ->all(),
            'divisi' => DB::table('org_divisi')->orderBy('name')->get()->all(),
            'jabatan' => DB::table('org_jabatan as j')
                ->leftJoin('org_divisi as d', 'd.id', '=', 'j.divisi_id')
                ->select('j.*', 'd.name as divisi_name')
                ->orderBy('d.name')
                ->orderBy('j.name')
                ->get()
                ->all(),
            'areas' => DB::table('areas')->orderBy('name')->get()->all(),
            'settings' => DB::table('attendance_settings')->first(),
            'centralRoles' => $this->centralAuth->getAppRoles(),
            'announcements' => DB::table('announcements')->orderByDesc('id')->limit(15)->get()->all(),
            'auditLogs' => $this->audit->recent(30),
        ];
    }

    public function createEmployee(array $data): array
    {
        $jabatan = ! empty($data['jabatan_id'])
            ? DB::table('org_jabatan')->where('id', $data['jabatan_id'])->first()
            : null;

        $roleCode = ($data['central_role'] ?? '') ?: ($jabatan->default_central_role ?? 'teknisi');
        $synced = $this->centralAuth->writeThroughEmployee(
            username: $data['username'],
            fullName: $data['full_name'],
            email: $data['email'],
            roleCode: $roleCode,
            plainPassword: ($data['password'] ?? '') ?: null
        );

        $now = now();
        DB::table('employees')->updateOrInsert(
            ['username' => $synced['username']],
            [
                'user_id' => $synced['local_user_id'],
                'full_name' => trim($data['full_name']),
                'nickname' => ! empty($data['nickname']) ? trim((string) $data['nickname']) : null,
                'email' => $synced['email'],
                'phone' => ($data['phone'] ?? '') ?: null,
                'divisi_id' => ! empty($data['divisi_id']) ? (int) $data['divisi_id'] : ($jabatan->divisi_id ?? null),
                'jabatan_id' => $jabatan?->id,
                'needs_attendance' => isset($data['needs_attendance']) ? (bool) $data['needs_attendance'] : (bool) ($jabatan->needs_attendance ?? true),
                'is_technician' => isset($data['is_technician']) ? (bool) $data['is_technician'] : (bool) ($jabatan->is_technician ?? false),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $this->audit->record('employee_created', 'employee', $synced['username'], [
            'role' => $roleCode,
            'attached_existing' => $synced['attached_existing'],
        ]);

        return $synced;
    }

    public function toggleEmployeeStatus(int $id): string
    {
        $emp = DB::table('employees')->where('id', $id)->first();
        if (! $emp) {
            return 'Karyawan tidak ditemukan.';
        }

        $nextStatus = $emp->status === 'active' ? 'resigned' : 'active';
        DB::table('employees')->where('id', $id)->update([
            'status' => $nextStatus,
            'updated_at' => now(),
        ]);

        if ($emp->user_id) {
            DB::table('users')->where('id', $emp->user_id)->update([
                'is_active' => $nextStatus === 'active',
                'updated_at' => now(),
            ]);
        }

        $this->centralAuth->setAppAccessActive($emp->username, (string) $emp->email, $nextStatus === 'active');
        $this->audit->record('employee_status_changed', 'employee', $emp->username, ['status' => $nextStatus]);

        return $nextStatus === 'active'
            ? "Karyawan {$emp->full_name} diaktifkan kembali."
            : "Karyawan {$emp->full_name} ditandai resign dan akses Virtual RinoNet dicabut.";
    }

    public function updateEmployeeNickname(int $id, ?string $nickname): string
    {
        $emp = DB::table('employees')->where('id', $id)->first();
        if (! $emp) {
            return 'Karyawan tidak ditemukan.';
        }

        $clean = trim((string) $nickname) ?: null;
        DB::table('employees')->where('id', $id)->update([
            'nickname' => $clean,
            'updated_at' => now(),
        ]);

        $this->audit->record('employee_nickname_updated', 'employee', $emp->username, ['nickname' => $clean]);

        return $clean
            ? "Nickname {$emp->full_name} diperbarui menjadi {$clean}."
            : "Nickname {$emp->full_name} dikosongkan.";
    }

    public function saveArea(string $name, ?string $region = null): void
    {
        $now = now();
        DB::table('areas')->updateOrInsert(
            ['name' => trim($name)],
            ['region' => $region ? trim($region) : null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]
        );
        $this->audit->record('area_saved', 'area', trim($name));
    }

    public function deleteArea(int $id): void
    {
        DB::table('areas')->where('id', $id)->delete();
    }

    public function saveDivisi(string $name, ?string $description = null): void
    {
        $now = now();
        DB::table('org_divisi')->updateOrInsert(
            ['name' => trim($name)],
            ['description' => $description ?: null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]
        );
    }

    public function saveSettings(array $data): void
    {
        $settings = DB::table('attendance_settings')->first();
        $payload = [
            'office_name' => trim($data['office_name']),
            'office_lat' => $data['office_lat'] !== '' && $data['office_lat'] !== null ? (float) $data['office_lat'] : null,
            'office_lng' => $data['office_lng'] !== '' && $data['office_lng'] !== null ? (float) $data['office_lng'] : null,
            'radius_meters' => (int) $data['radius_meters'],
            'work_start' => $data['work_start'],
            'work_end' => $data['work_end'],
            'late_tolerance_minutes' => (int) $data['late_tolerance_minutes'],
            'min_technicians_per_day' => (int) $data['min_technicians_per_day'],
            'cutoff_day' => (int) $data['cutoff_day'],
            'updated_at' => now(),
        ];

        if ($settings) {
            DB::table('attendance_settings')->where('id', $settings->id)->update($payload);
        } else {
            $payload['created_at'] = now();
            DB::table('attendance_settings')->insert($payload);
        }

        $this->audit->record('attendance_settings_updated', 'attendance_settings', $payload['office_name']);
    }

    public function createAnnouncement(array $data, int $actorId): void
    {
        DB::table('announcements')->insert([
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'slot' => $data['slot'] ?: 'umum',
            'is_active' => true,
            'created_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->audit->record('announcement_created', 'announcement', trim($data['title']));
    }

    public function toggleAnnouncement(int $id): void
    {
        $row = DB::table('announcements')->where('id', $id)->first();
        if ($row) {
            DB::table('announcements')->where('id', $id)->update(['is_active' => ! $row->is_active, 'updated_at' => now()]);
        }
    }
}
