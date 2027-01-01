<?php

namespace App\Usecase\Ops;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class SupabaseLegacySyncUsecase
{
    private const SOURCE = 'supabase';

    private string $baseUrl;

    private string $apiKey;

    private array $mapCache = [];

    public function __construct()
    {
        $this->baseUrl = rtrim((string) env('LEGACY_SUPABASE_URL', ''), '/');
        $this->apiKey = trim((string) env('LEGACY_SUPABASE_SERVICE_ROLE_KEY', ''));
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '' && $this->apiKey !== '';
    }

    /**
     * Tarik data 1 arah (read-only) dari Supabase ke PostgreSQL virtual_rinonet.
     * Idempotent: aman dijalankan berulang kali selama masa transisi tanpa mendobelkan data.
     */
    public function syncAll(bool $cleanDummy = false): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('LEGACY_SUPABASE_URL atau LEGACY_SUPABASE_SERVICE_ROLE_KEY belum diisi di .env.');
        }

        $stats = [];

        if ($cleanDummy) {
            $stats['dummy_cleaned'] = $this->cleanDummyData();
        }

        $stats['org_divisi'] = $this->syncDivisi();
        $stats['org_jabatan'] = $this->syncJabatan();
        $stats['employees'] = $this->syncUsersAndEmployees();
        $stats['attendance_settings'] = $this->syncAttendanceSettings();
        $stats['attendance_logs'] = $this->syncAttendanceLogs();
        $stats['leave_schedules'] = $this->syncLeaves();
        $stats['areas'] = $this->syncAreas();
        $stats['ambil_modem'] = $this->syncAmbilModem();
        $stats['stock_racks'] = $this->syncStockRacks();
        $stats['stock_items'] = $this->syncStockItems();
        $stats['stock_transactions'] = $this->syncStockTransactions();
        $stats['stock_requests'] = $this->syncStockRequests();
        $stats['announcements'] = $this->syncAnnouncements();
        $stats['archive_tables'] = $this->syncPhase4Archive();

        return $stats;
    }

    /**
     * Mode auto-mirroring ringan (H-3): hanya menarik perubahan 3 hari terakhir (~50 KB/tarik)
     * agar sangat irit bandwidth egress Supabase (~4% dari kuota 5 GB gratis/bulan).
     */
    public function syncRecent(int $days = 0): array
    {
        if (! $this->isConfigured()) {
            return ['skipped' => true];
        }

        $d = max(0, $days);
        $cutoffDate = now('Asia/Jakarta')->subDays($d)->toDateString();
        $cutoffIso = now('Asia/Jakarta')->subDays($d)->startOfDay()->toIso8601String();

        return [
            'cutoff_date' => $cutoffDate,
            'attendance_logs' => $this->syncAttendanceLogs($cutoffIso),
            'leave_schedules' => $this->syncLeaves($cutoffDate),
            'ambil_modem' => $this->syncAmbilModem(),
            'stock_transactions' => $this->syncStockTransactions($cutoffDate),
            'stock_requests' => $this->syncStockRequests($cutoffIso),
            'announcements' => $this->syncAnnouncements(),
        ];
    }

    private function cleanDummyData(): array
    {
        $dummyUsernames = ['adminvr', 'teknisivr', 'tek_7c5c0af'];
        $empDeleted = DB::table('employees')->whereIn('username', $dummyUsernames)->delete();

        $ca = DB::connection('central_auth');
        $dummyCaIds = $ca->table('users')->whereIn('username', $dummyUsernames)->whereNull('deleted_at')->pluck('id')->all();
        if (! empty($dummyCaIds)) {
            $ca->table('user_app_access')->whereIn('user_id', $dummyCaIds)->update(['is_active' => false, 'updated_at' => now()]);
            $ca->table('users')->whereIn('id', $dummyCaIds)->update(['is_active' => false, 'deleted_at' => now(), 'updated_at' => now()]);
        }

        DB::table('users')->whereIn('email', [
            'adminvr@rinonet.id', 'teknisivr@rinonet.id', 'tek_7c5c0af@rinonet.test',
        ])->delete();

        // Hapus barang dummy bawaan seeder (yang tidak berasal dari legacy_sync_map dan tanpa transaksi)
        $mappedItemIds = DB::table('legacy_sync_map')
            ->where('source', self::SOURCE)
            ->where('entity', 'stok_barang')
            ->pluck('local_id')
            ->all();

        $txItemIds = DB::table('stock_transactions')->distinct()->pluck('item_id')->all();
        $protectedIds = array_unique(array_merge($mappedItemIds, $txItemIds));

        $itemQuery = DB::table('stock_items');
        if (! empty($protectedIds)) {
            $itemQuery->whereNotIn('id', $protectedIds);
        }
        $itemsDeleted = $itemQuery->delete();

        // Kosongkan foto absensi dummy jika ada
        $photos = DB::table('attendance_logs')->whereNotNull('photo_path')->pluck('photo_path')->all();
        foreach ($photos as $p) {
            Storage::disk('public')->delete($p);
        }
        DB::table('attendance_logs')->whereNotNull('photo_path')->update(['photo_path' => null]);

        return [
            'dummy_employees_removed' => $empDeleted,
            'dummy_central_users_removed' => count($dummyCaIds),
            'dummy_items_removed' => $itemsDeleted,
        ];
    }

    private function syncDivisi(): int
    {
        $rows = $this->fetchAll('org_divisi', 'id,nama,aktif');
        $count = 0;

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            $name = trim((string) ($r['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $localId = $this->getMappedId('org_divisi', $legacyId);
            if (! $localId) {
                $existing = DB::table('org_divisi')->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
                if ($existing) {
                    $localId = (int) $existing->id;
                } else {
                    $localId = DB::table('org_divisi')->insertGetId([
                        'name' => $name,
                        'is_active' => (bool) ($r['aktif'] ?? true),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $this->setMappedId('org_divisi', $legacyId, $localId);
            } else {
                DB::table('org_divisi')->where('id', $localId)->update([
                    'name' => $name,
                    'is_active' => (bool) ($r['aktif'] ?? true),
                    'updated_at' => now(),
                ]);
            }
            $count++;
        }

        return $count;
    }

    private function syncJabatan(): int
    {
        $rows = $this->fetchAll('org_jabatan', 'id,divisi_id,nama,aktif');
        $count = 0;

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            $name = trim((string) ($r['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $divisiId = $r['divisi_id'] ? $this->getMappedId('org_divisi', (string) $r['divisi_id']) : null;
            $lower = strtolower($name);
            $isTech = str_contains($lower, 'teknisi');
            $needsAtt = ! str_contains($lower, 'owner') && ! str_contains($lower, 'keuangan');
            $defaultRole = str_contains($lower, 'owner') ? 'superadmin'
                : (str_contains($lower, 'keuangan') ? 'finance'
                : (str_contains($lower, 'admin') || str_contains($lower, 'manager') ? 'admin' : 'teknisi'));

            $localId = $this->getMappedId('org_jabatan', $legacyId);
            if (! $localId) {
                $existing = DB::table('org_jabatan')->whereRaw('LOWER(name) = ?', [$lower])->first();
                if ($existing) {
                    $localId = (int) $existing->id;
                } else {
                    $localId = DB::table('org_jabatan')->insertGetId([
                        'divisi_id' => $divisiId,
                        'name' => $name,
                        'is_technician' => $isTech,
                        'needs_attendance' => $needsAtt,
                        'default_central_role' => $defaultRole,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $this->setMappedId('org_jabatan', $legacyId, $localId);
            } else {
                DB::table('org_jabatan')->where('id', $localId)->update([
                    'divisi_id' => $divisiId,
                    'name' => $name,
                    'is_technician' => $isTech,
                    'needs_attendance' => $needsAtt,
                    'default_central_role' => $defaultRole,
                    'updated_at' => now(),
                ]);
            }
            $count++;
        }

        return $count;
    }

    private function syncUsersAndEmployees(): array
    {
        $rows = $this->fetchAll('app_users', 'id,username,nama_lengkap,role,divisi,jabatan,no_hp,aktif,status,created_at');
        $ca = DB::connection('central_auth');
        $vrAppId = (int) $ca->table('apps')->where('code', 'virtual_rinonet')->value('id');

        $synced = 0;
        $caCreated = 0;
        $defaultPasswordHash = Hash::make('12312345');

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            $rawUsername = trim((string) ($r['username'] ?? ''));
            if ($rawUsername === '') {
                continue;
            }

            $lowerUser = strtolower($rawUsername);
            // Pemetaan khusus akun yang sudah menyatu di central_auth
            $canonicalUsername = match ($lowerUser) {
                'rinoefendy' => 'RinoEfendy',
                'triyas_accounting' => 'triyas',
                default => $rawUsername,
            };

            $isActive = (bool) ($r['aktif'] ?? false);
            $fullName = trim((string) ($r['nama_lengkap'] ?? $canonicalUsername));
            $divName = trim((string) ($r['divisi'] ?? ''));
            $jabName = trim((string) ($r['jabatan'] ?? ''));
            $rawRole = strtolower((string) ($r['role'] ?? 'teknisi'));

            $vrRole = match (true) {
                $canonicalUsername === 'RinoEfendy' => 'superadmin',
                $canonicalUsername === 'triyas' => 'finance',
                $rawRole === 'admin' => 'admin',
                $rawRole === 'superadmin' => 'finance',
                default => 'teknisi',
            };

            // 1. Pastikan user ada di central_auth (tanpa pernah menyentuh password Superadmin atau user lama)
            $caUser = $ca->table('users')
                ->whereRaw('LOWER(username) = ?', [strtolower($canonicalUsername)])
                ->whereNull('deleted_at')
                ->first();

            if (! $caUser) {
                $email = strtolower($canonicalUsername) . '@rinonet.id';
                if ($ca->table('users')->whereRaw('LOWER(email) = ?', [$email])->exists()) {
                    $email = strtolower($canonicalUsername) . '.vr@rinonet.id';
                }

                $caUserId = $ca->table('users')->insertGetId([
                    'username' => $canonicalUsername,
                    'name' => $fullName,
                    'email' => $email,
                    'password' => $defaultPasswordHash,
                    'access_type' => 2,
                    'is_active' => $isActive,
                    'must_change_password' => $isActive,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $caCreated++;
                $caUser = $ca->table('users')->where('id', $caUserId)->first();
            } elseif ($canonicalUsername !== 'RinoEfendy' && $canonicalUsername !== 'triyas') {
                // Jangan nonaktifkan akun lintas-app (seperti triyas); hanya sync status aktif karyawan VR
                $ca->table('users')->where('id', $caUser->id)->update([
                    'name' => $fullName,
                    'is_active' => $isActive,
                    'updated_at' => now(),
                ]);
            }

            // 2. Pastikan akses aplikasi virtual_rinonet terdaftar di central_auth.user_app_access
            if ($vrAppId > 0) {
                $access = $ca->table('user_app_access')
                    ->where('user_id', $caUser->id)
                    ->where('app_id', $vrAppId)
                    ->first();

                if (! $access) {
                    $ca->table('user_app_access')->insert([
                        'user_id' => $caUser->id,
                        'app_id' => $vrAppId,
                        'role' => $vrRole,
                        'is_active' => $isActive,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } elseif ($canonicalUsername !== 'RinoEfendy') {
                    $ca->table('user_app_access')->where('id', $access->id)->update([
                        'role' => $vrRole,
                        'is_active' => $isActive,
                        'updated_at' => now(),
                    ]);
                }
            }

            // 3. Sinkronkan shadow user lokal (zero real password hash)
            $shadowUser = DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower((string) $caUser->email)])->first();
            $shadowHash = '!central_auth_only!:' . substr(hash('sha256', (string) $caUser->id . ':' . $caUser->username), 0, 16);
            if (! $shadowUser) {
                $localUserId = DB::table('users')->insertGetId([
                    'name' => $fullName,
                    'email' => $caUser->email,
                    'password' => $shadowHash,
                    'access_type' => $canonicalUsername === 'RinoEfendy' ? 1 : 2,
                    'is_active' => $isActive,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $localUserId = (int) $shadowUser->id;
                DB::table('users')->where('id', $localUserId)->update([
                    'name' => $fullName,
                    'is_active' => $isActive,
                    'updated_at' => now(),
                ]);
            }

            // 4. Sinkronkan ke virtual_rinonet.employees
            $divisiId = $divName !== '' ? DB::table('org_divisi')->whereRaw('LOWER(name) = ?', [strtolower($divName)])->value('id') : null;
            $jabatanId = $jabName !== '' ? DB::table('org_jabatan')->whereRaw('LOWER(name) = ?', [strtolower($jabName)])->value('id') : null;
            $isTech = str_contains(strtolower($jabName), 'teknisi') || str_contains(strtolower($divName), 'teknisi');
            $needsAtt = $canonicalUsername !== 'RinoEfendy' && $canonicalUsername !== 'triyas';

            $empId = $this->getMappedId('app_users', $legacyId);
            if (! $empId) {
                $existingEmp = DB::table('employees')->whereRaw('LOWER(username) = ?', [strtolower($canonicalUsername)])->first();
                if ($existingEmp) {
                    $empId = (int) $existingEmp->id;
                }
            }

            $empPayload = [
                'user_id' => $localUserId,
                'username' => $canonicalUsername,
                'full_name' => $fullName,
                'email' => $caUser->email,
                'phone' => $r['no_hp'] ?? null,
                'divisi_id' => $divisiId,
                'jabatan_id' => $jabatanId,
                'needs_attendance' => $needsAtt,
                'is_technician' => $isTech,
                'status' => $isActive ? 'active' : 'resigned',
                'join_date' => ! empty($r['created_at']) ? Carbon::parse($r['created_at'])->timezone('Asia/Jakarta')->toDateString() : null,
                'updated_at' => now(),
            ];

            if (! $empId) {
                $empPayload['created_at'] = now();
                $empId = DB::table('employees')->insertGetId($empPayload);
            } else {
                DB::table('employees')->where('id', $empId)->update($empPayload);
            }

            $this->setMappedId('app_users', $legacyId, $empId);
            $synced++;
        }

        return ['synced' => $synced, 'central_auth_created' => $caCreated];
    }

    private function syncAttendanceSettings(): int
    {
        $rows = $this->fetchAll('attendance_settings', 'id,jam_masuk,jam_pulang,toleransi_menit,kantor_nama,kantor_lat,kantor_lng,kantor_radius_m');
        if (empty($rows)) {
            return 0;
        }
        $s = $rows[0];
        $payload = [
            'office_name' => $s['kantor_nama'] ?: 'Kantor RinoNet',
            'office_lat' => (float) ($s['kantor_lat'] ?? -8.130667),
            'office_lng' => (float) ($s['kantor_lng'] ?? 114.393722),
            'radius_meters' => max(20, (int) ($s['kantor_radius_m'] ?? 50)),
            'work_start' => substr((string) ($s['jam_masuk'] ?? '08:00:00'), 0, 5),
            'work_end' => substr((string) ($s['jam_pulang'] ?? '17:00:00'), 0, 5),
            'late_tolerance_minutes' => (int) ($s['toleransi_menit'] ?? 10),
            'updated_at' => now(),
        ];

        $existing = DB::table('attendance_settings')->first();
        if ($existing) {
            DB::table('attendance_settings')->where('id', $existing->id)->update($payload);
        } else {
            $payload['created_at'] = now();
            DB::table('attendance_settings')->insert($payload);
        }

        return 1;
    }

    private function syncAttendanceLogs(?string $sinceIso = null): array
    {
        // Tanpa foto_base64 agar cepat & ringan; data jam, GPS, telat, dan status tetap 100% utuh
        $extra = $sinceIso ? ['created_at' => "gte.{$sinceIso}"] : [];
        $rows = $this->fetchAll(
            'attendance_logs',
            'id,user_id,jenis_absen,created_at,lat,lng,jarak_m,is_telat,menit_telat,is_manual,keterangan',
            'created_at.asc',
            $extra
        );

        $grouped = [];
        foreach ($rows as $r) {
            $empId = $this->getMappedId('app_users', (string) ($r['user_id'] ?? ''));
            if (! $empId || empty($r['created_at'])) {
                continue;
            }
            $ts = Carbon::parse($r['created_at'])->timezone('Asia/Jakarta');
            $workDate = $ts->toDateString();
            $key = "{$empId}|{$workDate}";

            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'employee_id' => $empId,
                    'work_date' => $workDate,
                    'clock_in_at' => null,
                    'clock_out_at' => null,
                    'clock_in_lat' => null,
                    'clock_in_lng' => null,
                    'clock_in_distance_m' => null,
                    'clock_out_lat' => null,
                    'clock_out_lng' => null,
                    'status' => 'present',
                    'is_manual' => false,
                    'notes' => [],
                ];
            }

            $jenis = strtolower((string) ($r['jenis_absen'] ?? ''));
            if ($jenis === 'datang' || ($grouped[$key]['clock_in_at'] === null && ! str_contains($jenis, 'pulang'))) {
                if ($grouped[$key]['clock_in_at'] === null) {
                    $grouped[$key]['clock_in_at'] = $ts->toDateTimeString();
                    $grouped[$key]['clock_in_lat'] = $r['lat'] !== null ? (float) $r['lat'] : null;
                    $grouped[$key]['clock_in_lng'] = $r['lng'] !== null ? (float) $r['lng'] : null;
                    $grouped[$key]['clock_in_distance_m'] = $r['jarak_m'] !== null ? (int) round((float) $r['jarak_m']) : null;
                }
                if (! empty($r['is_telat'])) {
                    $grouped[$key]['status'] = 'late';
                }
            } elseif ($jenis === 'pulang') {
                $grouped[$key]['clock_out_at'] = $ts->toDateTimeString();
                $grouped[$key]['clock_out_lat'] = $r['lat'] !== null ? (float) $r['lat'] : null;
                $grouped[$key]['clock_out_lng'] = $r['lng'] !== null ? (float) $r['lng'] : null;
            }

            if (! empty($r['is_manual'])) {
                $grouped[$key]['is_manual'] = true;
            }
            if (! empty($r['keterangan'])) {
                $grouped[$key]['notes'][] = trim((string) $r['keterangan']);
            }
        }

        $upserted = 0;
        foreach ($grouped as $g) {
            $notes = ! empty($g['notes']) ? implode(' | ', array_unique($g['notes'])) : null;
            $existing = DB::table('attendance_logs')
                ->where('employee_id', $g['employee_id'])
                ->where('work_date', $g['work_date'])
                ->first();

            $payload = [
                'clock_in_at' => $g['clock_in_at'],
                'clock_out_at' => $g['clock_out_at'],
                'clock_in_lat' => $g['clock_in_lat'],
                'clock_in_lng' => $g['clock_in_lng'],
                'clock_in_distance_m' => $g['clock_in_distance_m'],
                'clock_out_lat' => $g['clock_out_lat'],
                'clock_out_lng' => $g['clock_out_lng'],
                'status' => $g['status'],
                'is_manual' => $g['is_manual'],
                'notes' => $notes ? mb_substr($notes, 0, 500) : null,
                'updated_at' => now(),
            ];

            if ($existing) {
                DB::table('attendance_logs')->where('id', $existing->id)->update($payload);
            } else {
                $payload['employee_id'] = $g['employee_id'];
                $payload['work_date'] = $g['work_date'];
                $payload['created_at'] = now();
                DB::table('attendance_logs')->insert($payload);
            }
            $upserted++;
        }

        return ['source_events' => count($rows), 'daily_records' => $upserted];
    }

    private function syncLeaves(?string $sinceDate = null): int
    {
        $count = 0;
        $extra = $sinceDate ? ['work_date' => "gte.{$sinceDate}"] : [];

        // 1. leave_schedules
        $leaves = $this->fetchAll('leave_schedules', 'id,user_id,work_date,status,pull_reason', null, $extra);
        foreach ($leaves as $r) {
            $empId = $this->getMappedId('app_users', (string) ($r['user_id'] ?? ''));
            if (! $empId || empty($r['work_date'])) {
                continue;
            }
            $status = ($r['status'] ?? 'scheduled') === 'pulled' ? 'cancelled' : 'approved';
            $this->upsertLeave($empId, (string) $r['work_date'], 'libur', $status, $r['pull_reason'] ?? null);
            $count++;
        }

        // 2. attendance_day_status (tanpa foto_bukti base64)
        $statuses = $this->fetchAll('attendance_day_status', 'id,user_id,work_date,status,keterangan', null, $extra);
        foreach ($statuses as $r) {
            $empId = $this->getMappedId('app_users', (string) ($r['user_id'] ?? ''));
            if (! $empId || empty($r['work_date'])) {
                continue;
            }
            $rawSt = strtolower((string) ($r['status'] ?? 'izin'));
            $type = match (true) {
                str_contains($rawSt, 'sakit') => 'sakit',
                str_contains($rawSt, 'libur') => 'libur',
                default => 'izin',
            };
            $this->upsertLeave($empId, (string) $r['work_date'], $type, 'approved', $r['keterangan'] ?? null);
            $count++;
        }

        return $count;
    }

    private function upsertLeave(int $empId, string $date, string $type, string $status, ?string $notes): void
    {
        $existing = DB::table('leave_schedules')
            ->where('employee_id', $empId)
            ->where('leave_date', $date)
            ->first();

        $payload = [
            'type' => $type,
            'status' => $status,
            'notes' => $notes ? mb_substr(trim($notes), 0, 500) : null,
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('leave_schedules')->where('id', $existing->id)->update($payload);
        } else {
            $payload['employee_id'] = $empId;
            $payload['leave_date'] = $date;
            $payload['created_at'] = now();
            DB::table('leave_schedules')->insert($payload);
        }
    }

    private function syncAreas(): int
    {
        $rows = $this->fetchAll('ambil_modem_areas', 'id,nama');
        $count = 0;

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            $name = trim((string) ($r['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $localId = $this->getMappedId('ambil_modem_areas', $legacyId);
            if (! $localId) {
                $existing = DB::table('areas')->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
                if ($existing) {
                    $localId = (int) $existing->id;
                } else {
                    $localId = DB::table('areas')->insertGetId([
                        'name' => $name,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $this->setMappedId('ambil_modem_areas', $legacyId, $localId);
            } else {
                DB::table('areas')->where('id', $localId)->update(['name' => $name, 'updated_at' => now()]);
            }
            $count++;
        }

        return $count;
    }

    private function syncAmbilModem(): int
    {
        $tugas = $this->fetchAll('ambil_modem_tugas', 'id,nama,area_id,off_bulan,status,created_at,completed_at');
        $catatanRows = $this->fetchAll('ambil_modem_catatan', 'id,tugas_id,isi,status_label,urutan,created_at', 'urutan.asc');

        $notesByTugas = [];
        $rawNotesByTugas = [];
        foreach ($catatanRows as $c) {
            $tid = (string) ($c['tugas_id'] ?? '');
            $txt = trim((string) ($c['isi'] ?? ''));
            if ($tid !== '' && $txt !== '') {
                $prefix = ! empty($c['status_label']) ? '[' . $c['status_label'] . '] ' : '';
                $notesByTugas[$tid][] = $prefix . $txt;
                $rawNotesByTugas[$tid][] = $c;
            }
        }

        $areaNames = DB::table('areas')->pluck('name', 'id')->all();
        $count = 0;

        foreach ($tugas as $r) {
            $legacyId = (string) $r['id'];
            $cust = trim((string) ($r['nama'] ?? ''));
            if ($cust === '') {
                continue;
            }

            $areaId = ! empty($r['area_id']) ? $this->getMappedId('ambil_modem_areas', (string) $r['area_id']) : null;
            $areaName = $areaId ? ($areaNames[$areaId] ?? null) : null;
            $rawStOriginal = trim((string) ($r['status'] ?? ''));
            $rawSt = strtolower($rawStOriginal);

            $modemStatus = match (true) {
                str_contains($rawSt, 'menunggu konfirmasi selesai') => 'Menunggu Konfirmasi Selesai',
                str_contains($rawSt, 'menunggu konfirmasi bermasalah') => 'Menunggu Konfirmasi Bermasalah',
                str_contains($rawSt, 'perlu konfirmasi admin') => 'Perlu Konfirmasi Admin',
                str_contains($rawSt, 'bermasalah') || str_contains($rawSt, 'tidak bisa') => 'Bermasalah',
                str_contains($rawSt, 'selesai') || str_contains($rawSt, 'diambil') || ! empty($r['completed_at']) => 'Selesai',
                default => 'Tersedia',
            };

            $status = match ($modemStatus) {
                'Selesai' => 'completed',
                'Bermasalah' => 'cancelled',
                'Menunggu Konfirmasi Selesai', 'Menunggu Konfirmasi Bermasalah', 'Perlu Konfirmasi Admin' => 'in_progress',
                default => 'open',
            };

            $createdAt = ! empty($r['created_at']) ? Carbon::parse($r['created_at'])->timezone('Asia/Jakarta') : now();
            $completedAt = ! empty($r['completed_at']) ? Carbon::parse($r['completed_at'])->timezone('Asia/Jakarta')->toDateTimeString() : null;
            $offBulan = ! empty($r['off_bulan']) ? mb_substr(trim((string) $r['off_bulan']), 0, 30) : null;

            $noteParts = [];
            if ($offBulan) {
                $noteParts[] = 'Off bulan: ' . $offBulan;
            }
            if (! empty($notesByTugas[$legacyId])) {
                $noteParts[] = implode(' | ', $notesByTugas[$legacyId]);
            }

            $payload = [
                'work_date' => $createdAt->toDateString(),
                'session' => 'pagi',
                'job_type' => 'AMBIL_MODEM',
                'sub_type' => 'Ambil Modem',
                'off_bulan' => $offBulan,
                'customer_name' => mb_substr($cust, 0, 150),
                'area_id' => $areaId,
                'area_name' => $areaName,
                'status' => $status,
                'modem_status' => $modemStatus,
                'is_self_initiated' => false,
                'reported_at' => $createdAt->toDateTimeString(),
                'completed_at' => $completedAt,
                'notes' => ! empty($noteParts) ? mb_substr(implode(' | ', $noteParts), 0, 1000) : null,
                'updated_at' => now(),
            ];

            $localId = $this->getMappedId('ambil_modem_tugas', $legacyId);
            if (! $localId) {
                $payload['created_at'] = $createdAt->toDateTimeString();
                $localId = DB::table('work_logs')->insertGetId($payload);
                $this->setMappedId('ambil_modem_tugas', $legacyId, $localId);
            } else {
                DB::table('work_logs')->where('id', $localId)->update($payload);
            }

            // Sinkronisasi riwayat catatan kunjungan (idempotent via legacy_sync_map)
            foreach ($rawNotesByTugas[$legacyId] ?? [] as $c) {
                $noteLegacyId = (string) ($c['id'] ?? ($legacyId . '_' . ($c['urutan'] ?? 0)));
                if ($this->getMappedId('ambil_modem_catatan', $noteLegacyId)) {
                    continue;
                }
                $noteCreated = ! empty($c['created_at'])
                    ? Carbon::parse($c['created_at'])->timezone('Asia/Jakarta')->toDateTimeString()
                    : $createdAt->toDateTimeString();

                $noteLocalId = DB::table('modem_visit_notes')->insertGetId([
                    'work_log_id' => $localId,
                    'status_label' => ! empty($c['status_label']) ? mb_substr(trim((string) $c['status_label']), 0, 60) : 'Catatan',
                    'note' => trim((string) $c['isi']),
                    'actor_name' => 'Tim Lapangan',
                    'created_at' => $noteCreated,
                ]);
                $this->setMappedId('ambil_modem_catatan', $noteLegacyId, $noteLocalId);
            }
            $count++;
        }

        return $count;
    }

    private function syncStockRacks(): int
    {
        $rows = $this->fetchAll('stok_tempat', 'id,nama');
        $count = 0;

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            $name = trim((string) ($r['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $localId = $this->getMappedId('stok_tempat', $legacyId);
            if (! $localId) {
                $existing = DB::table('stock_racks')->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
                if ($existing) {
                    $localId = (int) $existing->id;
                } else {
                    $localId = DB::table('stock_racks')->insertGetId([
                        'name' => mb_substr($name, 0, 100),
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $this->setMappedId('stok_tempat', $legacyId, $localId);
            } else {
                DB::table('stock_racks')->where('id', $localId)->update(['name' => mb_substr($name, 0, 100), 'updated_at' => now()]);
            }
            $count++;
        }

        return $count;
    }

    private function syncStockItems(): int
    {
        $rows = $this->fetchAll('stok_barang', 'id,nama,tipe_barang,satuan,tempat_id,stok_minimal,stok_awal,harga,supplier_link,is_archived');
        $count = 0;

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            $name = trim((string) ($r['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $rackId = ! empty($r['tempat_id']) ? $this->getMappedId('stok_tempat', (string) $r['tempat_id']) : null;
            $unit = trim((string) ($r['satuan'] ?? 'Pcs')) ?: 'Pcs';
            $isPercent = str_contains(strtolower($unit), '%') || str_contains(strtolower($unit), 'persen');
            $lowerName = strtolower($name);
            $isSerialized = str_contains($lowerName, 'modem') || str_contains($lowerName, 'ont') || str_contains($lowerName, 'router') || str_contains($lowerName, 'stb');

            $category = match ((string) ($r['tipe_barang'] ?? '')) {
                'alat_pinjam' => 'Alat Kerja',
                'habis_pakai' => 'Habis Pakai',
                default => ($r['tipe_barang'] ? mb_substr((string) $r['tipe_barang'], 0, 60) : 'Umum'),
            };

            $localId = $this->getMappedId('stok_barang', $legacyId);
            $payload = [
                'name' => mb_substr($name, 0, 150),
                'category' => $category,
                'unit' => mb_substr($unit, 0, 30),
                'is_percent_unit' => $isPercent,
                'is_serialized' => $isSerialized,
                'rack_id' => $rackId,
                'supplier' => ! empty($r['supplier_link']) ? mb_substr((string) $r['supplier_link'], 0, 200) : null,
                'unit_price' => max(0, (int) round((float) ($r['harga'] ?? 0))),
                'min_stock' => max(0, (int) ($r['stok_minimal'] ?? 0)),
                'is_active' => empty($r['is_archived']),
                'updated_at' => now(),
            ];

            if (! $localId) {
                $payload['code'] = 'SB-' . strtoupper(substr(str_replace('-', '', $legacyId), 0, 8));
                $payload['office_qty_baru'] = max(0, (int) ($r['stok_awal'] ?? 0));
                $payload['office_qty_bekas'] = 0;
                $payload['office_qty_rusak'] = 0;
                $payload['tas_qty_baru'] = 0;
                $payload['tas_qty_bekas'] = 0;
                $payload['tas_qty_rusak'] = 0;
                $payload['created_at'] = now();
                $localId = DB::table('stock_items')->insertGetId($payload);
                $this->setMappedId('stok_barang', $legacyId, $localId);
            } else {
                DB::table('stock_items')->where('id', $localId)->update($payload);
            }
            $count++;
        }

        return $count;
    }

    private function syncStockTransactions(?string $sinceDate = null): array
    {
        $extra = $sinceDate ? ['tanggal' => "gte.{$sinceDate}"] : [];
        $masuk = $this->fetchAll('stok_masuk', 'id,barang_id,jumlah,kondisi,keterangan,operator,tujuan,kode_barang,tanggal', 'tanggal.asc', $extra);
        $keluar = $this->fetchAll('stok_keluar', 'id,barang_id,jumlah,kondisi,tujuan,keterangan,operator,teknisi,sumber_penempatan,kode_barang,tanggal', 'tanggal.asc', $extra);
        $mutasi = $this->fetchAll('stok_mutasi', 'id,barang_id,jumlah,jenis,kondisi,kondisi_dari,kondisi_ke,penempatan,operator,teknisi,keterangan,dibatalkan,tanggal', 'tanggal.asc', $extra);

        $inserted = 0;

        foreach ($masuk as $r) {
            if ($this->insertTxIfNew('stok_masuk', (string) $r['id'], [
                'barang_id' => (string) ($r['barang_id'] ?? ''),
                'tx_type' => 'in',
                'qty' => (int) ($r['jumlah'] ?? 0),
                'condition' => $this->mapCondition($r['kondisi'] ?? 'baru'),
                'serial_code' => $r['kode_barang'] ?? null,
                'customer_name' => $r['tujuan'] ?? null,
                'actor_name' => $r['operator'] ?? 'Legacy',
                'notes' => $r['keterangan'] ?? null,
                'tanggal' => $r['tanggal'] ?? null,
            ])) {
                $inserted++;
            }
        }

        foreach ($keluar as $r) {
            $sumber = strtolower((string) ($r['sumber_penempatan'] ?? ''));
            $txType = str_contains($sumber, 'tas') ? 'pakai_lapangan' : 'out';
            if ($this->insertTxIfNew('stok_keluar', (string) $r['id'], [
                'barang_id' => (string) ($r['barang_id'] ?? ''),
                'tx_type' => $txType,
                'qty' => (int) ($r['jumlah'] ?? 0),
                'condition' => $this->mapCondition($r['kondisi'] ?? 'baru'),
                'serial_code' => $r['kode_barang'] ?? null,
                'customer_name' => $r['tujuan'] ?? $r['teknisi'] ?? null,
                'actor_name' => $r['operator'] ?? $r['teknisi'] ?? 'Legacy',
                'notes' => $r['keterangan'] ?? null,
                'tanggal' => $r['tanggal'] ?? null,
            ])) {
                $inserted++;
            }
        }

        foreach ($mutasi as $r) {
            if (! empty($r['dibatalkan'])) {
                continue;
            }
            $jenis = strtolower((string) ($r['jenis'] ?? ''));
            $txType = match (true) {
                str_contains($jenis, 'serah') => 'serah_tas',
                str_contains($jenis, 'kembali') || str_contains($jenis, 'retur') => 'retur_tas',
                default => 'mutasi',
            };
            if ($this->insertTxIfNew('stok_mutasi', (string) $r['id'], [
                'barang_id' => (string) ($r['barang_id'] ?? ''),
                'tx_type' => $txType,
                'qty' => (int) ($r['jumlah'] ?? 0),
                'condition' => $this->mapCondition($r['kondisi'] ?? $r['kondisi_ke'] ?? 'baru'),
                'serial_code' => null,
                'customer_name' => $r['teknisi'] ?? null,
                'actor_name' => $r['operator'] ?? 'Legacy',
                'notes' => trim(($r['jenis'] ?? '') . ' ' . ($r['keterangan'] ?? '')),
                'tanggal' => $r['tanggal'] ?? null,
            ])) {
                $inserted++;
            }
        }

        // Hitung ulang saldo aktual hanya saat full sync atau ada transaksi baru masuk
        if ($sinceDate === null || $inserted > 0) {
            $this->recalculateStockBalances();
        }

        return [
            'source_total' => count($masuk) + count($keluar) + count($mutasi),
            'newly_inserted' => $inserted,
        ];
    }

    private function insertTxIfNew(string $entity, string $legacyId, array $data): bool
    {
        if ($this->getMappedId($entity, $legacyId)) {
            return false;
        }
        $itemId = $this->getMappedId('stok_barang', $data['barang_id']);
        if (! $itemId || $data['qty'] <= 0) {
            return false;
        }

        $ts = ! empty($data['tanggal'])
            ? Carbon::parse($data['tanggal'])->timezone('Asia/Jakarta')->toDateTimeString()
            : now()->toDateTimeString();

        $txId = DB::table('stock_transactions')->insertGetId([
            'item_id' => $itemId,
            'tx_type' => $data['tx_type'],
            'qty' => $data['qty'],
            'condition' => $data['condition'],
            'serial_code' => $data['serial_code'] ? mb_substr((string) $data['serial_code'], 0, 80) : null,
            'finance_status' => 'verified',
            'customer_name' => $data['customer_name'] ? mb_substr((string) $data['customer_name'], 0, 150) : null,
            'actor_name' => mb_substr((string) ($data['actor_name'] ?: 'Legacy'), 0, 100),
            'notes' => $data['notes'] ? mb_substr(trim((string) $data['notes']), 0, 500) : null,
            'created_at' => $ts,
            'updated_at' => $ts,
        ]);

        $this->setMappedId($entity, $legacyId, $txId);

        return true;
    }

    private function recalculateStockBalances(): void
    {
        $barangRows = $this->fetchAll('stok_barang', 'id,stok_awal');
        $balances = [];

        foreach ($barangRows as $b) {
            $itemId = $this->getMappedId('stok_barang', (string) $b['id']);
            if (! $itemId) {
                continue;
            }
            $balances[$itemId] = [
                'office_qty_baru' => max(0, (int) ($b['stok_awal'] ?? 0)),
                'office_qty_bekas' => 0,
                'office_qty_rusak' => 0,
                'tas_qty_baru' => 0,
                'tas_qty_bekas' => 0,
                'tas_qty_rusak' => 0,
            ];
        }

        $txs = DB::table('stock_transactions')
            ->select('item_id', 'tx_type', 'qty', 'condition')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($txs as $tx) {
            $id = (int) $tx->item_id;
            if (! isset($balances[$id])) {
                continue;
            }
            $c = in_array($tx->condition, ['baru', 'bekas', 'rusak'], true) ? $tx->condition : 'baru';
            $q = (int) $tx->qty;

            switch ($tx->tx_type) {
                case 'in':
                    $balances[$id]["office_qty_{$c}"] += $q;
                    break;
                case 'out':
                    $balances[$id]["office_qty_{$c}"] = max(0, $balances[$id]["office_qty_{$c}"] - $q);
                    break;
                case 'serah_tas':
                    $balances[$id]["office_qty_{$c}"] = max(0, $balances[$id]["office_qty_{$c}"] - $q);
                    $balances[$id]["tas_qty_{$c}"] += $q;
                    break;
                case 'retur_tas':
                    $balances[$id]["tas_qty_{$c}"] = max(0, $balances[$id]["tas_qty_{$c}"] - $q);
                    $balances[$id]["office_qty_{$c}"] += $q;
                    break;
                case 'pakai_lapangan':
                    $balances[$id]["tas_qty_{$c}"] = max(0, $balances[$id]["tas_qty_{$c}"] - $q);
                    break;
            }
        }

        foreach ($balances as $itemId => $bal) {
            DB::table('stock_items')->where('id', $itemId)->update($bal);
        }
    }

    private function syncStockRequests(?string $sinceIso = null): int
    {
        $extra = $sinceIso ? ['created_at' => "gte.{$sinceIso}"] : [];
        $rows = $this->fetchAll('stok_permintaan', 'id,barang_id,teknisi,jenis,status,jumlah_minta,kondisi,keterangan,created_at', null, $extra);
        $inserted = 0;

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            if ($this->getMappedId('stok_permintaan', $legacyId)) {
                continue;
            }
            $itemId = ! empty($r['barang_id']) ? $this->getMappedId('stok_barang', (string) $r['barang_id']) : null;
            $rawSt = strtolower((string) ($r['status'] ?? 'pending'));
            $status = match (true) {
                str_contains($rawSt, 'selesai') || str_contains($rawSt, 'setuju') || str_contains($rawSt, 'approved') => 'approved',
                str_contains($rawSt, 'tolak') || str_contains($rawSt, 'batal') => 'rejected',
                default => 'pending',
            };
            $ts = ! empty($r['created_at']) ? Carbon::parse($r['created_at'])->timezone('Asia/Jakarta')->toDateTimeString() : now()->toDateTimeString();

            $reqId = DB::table('stock_requests')->insertGetId([
                'item_id' => $itemId,
                'request_type' => mb_substr((string) ($r['jenis'] ?? 'harian'), 0, 30),
                'qty' => max(1, (int) ($r['jumlah_minta'] ?? 1)),
                'condition' => $this->mapCondition($r['kondisi'] ?? 'baru'),
                'status' => $status,
                'requested_by_name' => mb_substr((string) ($r['teknisi'] ?: 'Teknisi'), 0, 100),
                'notes' => ! empty($r['keterangan']) ? mb_substr((string) $r['keterangan'], 0, 500) : null,
                'created_at' => $ts,
                'updated_at' => $ts,
            ]);
            $this->setMappedId('stok_permintaan', $legacyId, $reqId);
            $inserted++;
        }

        return $inserted;
    }

    private function syncAnnouncements(): int
    {
        $rows = $this->fetchAll('team_messages', 'id,title,body,archived_at,created_at');
        $count = 0;

        foreach ($rows as $r) {
            $legacyId = (string) $r['id'];
            $title = trim((string) ($r['title'] ?? 'Pengumuman Tim'));
            $body = trim((string) ($r['body'] ?? ''));
            if ($body === '') {
                continue;
            }

            $localId = $this->getMappedId('team_messages', $legacyId);
            $payload = [
                'title' => mb_substr($title, 0, 150),
                'body' => $body,
                'slot' => 'home',
                'is_active' => empty($r['archived_at']),
                'updated_at' => now(),
            ];

            if (! $localId) {
                $payload['created_at'] = ! empty($r['created_at']) ? Carbon::parse($r['created_at'])->timezone('Asia/Jakarta')->toDateTimeString() : now();
                $localId = DB::table('announcements')->insertGetId($payload);
                $this->setMappedId('team_messages', $legacyId, $localId);
            } else {
                DB::table('announcements')->where('id', $localId)->update($payload);
            }
            $count++;
        }

        return $count;
    }

    private function syncPhase4Archive(): int
    {
        $tables = [
            'slip_gaji_karyawan',
            'slip_gaji_isian',
            'slip_gaji_karyawan_manual',
            'slip_gaji_pengaturan',
            'catatan',
            'catatan_kategori',
            'catatan_komentar',
            'jurnal_buku',
            'jurnal_topik',
            'coverage_alerts',
        ];

        $saved = 0;
        foreach ($tables as $t) {
            $rows = $this->fetchAll($t, '*');
            DB::table('legacy_archive')->updateOrInsert(
                ['source' => self::SOURCE, 'table_name' => $t],
                [
                    'row_count' => count($rows),
                    'payload' => json_encode($rows, JSON_UNESCAPED_UNICODE),
                    'synced_at' => now(),
                ]
            );
            $saved++;
        }

        return $saved;
    }

    private function mapCondition(?string $raw): string
    {
        $v = strtolower(trim((string) $raw));

        return match (true) {
            str_contains($v, 'rusak') => 'rusak',
            str_contains($v, 'bekas') || str_contains($v, 'tarikan') || str_contains($v, 'second') => 'bekas',
            default => 'baru',
        };
    }

    private function getMappedId(string $entity, string $legacyId): ?int
    {
        $cacheKey = "{$entity}|{$legacyId}";
        if (array_key_exists($cacheKey, $this->mapCache)) {
            return $this->mapCache[$cacheKey];
        }

        $id = DB::table('legacy_sync_map')
            ->where('source', self::SOURCE)
            ->where('entity', $entity)
            ->where('legacy_id', $legacyId)
            ->value('local_id');

        $val = $id !== null ? (int) $id : null;
        $this->mapCache[$cacheKey] = $val;

        return $val;
    }

    private function setMappedId(string $entity, string $legacyId, int $localId): void
    {
        DB::table('legacy_sync_map')->updateOrInsert(
            ['source' => self::SOURCE, 'entity' => $entity, 'legacy_id' => $legacyId],
            ['local_id' => $localId, 'synced_at' => now()]
        );
        $this->mapCache["{$entity}|{$legacyId}"] = $localId;
    }

    /**
     * Ambil seluruh baris tabel Supabase secara read-only dengan paginasi 1.000 baris per request.
     */
    private function fetchAll(string $table, string $select = '*', ?string $order = null, array $extraQuery = []): array
    {
        $all = [];
        $pageSize = 1000;
        $offset = 0;

        while (true) {
            $query = array_merge(['select' => $select], $extraQuery);
            if ($order) {
                $query['order'] = $order;
            }
            $url = $this->baseUrl . '/rest/v1/' . rawurlencode($table) . '?' . http_build_query($query);
            $end = $offset + $pageSize - 1;

            $headers = [
                'apikey: ' . $this->apiKey,
                'Accept: application/json',
                "Range: {$offset}-{$end}",
            ];
            if (! str_starts_with($this->apiKey, 'sb_secret_')) {
                $headers[] = 'Authorization: Bearer ' . $this->apiKey;
            }

            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 30,
            ];
            $caPath = 'C:\\xampp\\php\\extras\\extras\\ssl\\cacert-merged.pem';
            if (is_file($caPath)) {
                $opts[CURLOPT_CAINFO] = $caPath;
            }
            curl_setopt_array($ch, $opts);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($code < 200 || $code >= 300) {
                throw new RuntimeException("Gagal baca tabel Supabase '{$table}' (HTTP {$code}): " . ($err ?: substr((string) $body, 0, 200)));
            }

            $chunk = json_decode((string) $body, true);
            if (! is_array($chunk) || empty($chunk)) {
                break;
            }

            foreach ($chunk as $row) {
                $all[] = $row;
            }

            if (count($chunk) < $pageSize) {
                break;
            }
            $offset += $pageSize;
        }

        return $all;
    }
}
