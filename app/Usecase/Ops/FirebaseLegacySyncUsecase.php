<?php

namespace App\Usecase\Ops;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FirebaseLegacySyncUsecase
{
    private const SOURCE = 'firebase';

    private const APP_ID = 'default-app-id';

    private string $keyPath;

    private array $mapCache = [];

    public function __construct()
    {
        $this->keyPath = storage_path('app/private/firebase-service-account.json');
    }

    public function isConfigured(): bool
    {
        return is_file($this->keyPath);
    }

    /**
     * Tarik data 1 arah (read-only) dari Firestore (AdminRinoNet) ke virtual_rinonet.
     * Idempotent: aman dijalankan berulang kali selama masa transisi tanpa mendobelkan data.
     */
    public function syncAll(): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('File firebase-service-account.json tidak ditemukan di storage/app/private/.');
        }

        $sa = json_decode((string) file_get_contents($this->keyPath), true);
        if (! is_array($sa) || empty($sa['project_id']) || empty($sa['client_email']) || empty($sa['private_key'])) {
            throw new RuntimeException('Format firebase-service-account.json tidak valid.');
        }

        $token = $this->fetchAccessToken($sa);
        $base = "https://firestore.googleapis.com/v1/projects/{$sa['project_id']}/databases/(default)/documents/artifacts/" . self::APP_ID;

        // 1. Sync options (ambil master areas + arsipkan)
        $optionsDocs = $this->listCollection("{$base}/options", $token);
        $areasAdded = $this->syncOptionsAndAreas($optionsDocs);

        // 2. Sync dailyWorkLog -> work_logs + work_log_technicians
        $logDocs = $this->listCollection("{$base}/dailyWorkLog", $token);
        $logStats = $this->syncDailyWorkLogs($logDocs);

        // 3. Arsipkan tvCustomers & broadcastHistory untuk PR berikutnya (0 data hilang)
        $tvDocs = $this->listCollection("{$base}/tvCustomers", $token);
        $this->saveArchive('tvCustomers', $tvDocs);

        $bcDocs = $this->listCollection("{$base}/broadcastHistory", $token);
        $this->saveArchive('broadcastHistory', $bcDocs);

        return [
            'areas_added_from_options' => $areasAdded,
            'daily_work_logs' => $logStats,
            'archived_tv_customers' => count($tvDocs),
            'archived_broadcast_history' => count($bcDocs),
        ];
    }

    /**
     * Mode auto-mirroring ringan (H-3): hanya menarik dokumen dailyWorkLog 3 hari terakhir
     * agar pemakaian reads Firestore sangat hemat (~30-50 reads per sync, jauh di bawah 50.000/hari).
     */
    public function syncRecent(int $days = 0): array
    {
        if (! $this->isConfigured()) {
            return ['skipped' => true];
        }

        $sa = json_decode((string) file_get_contents($this->keyPath), true);
        if (! is_array($sa) || empty($sa['project_id']) || empty($sa['client_email']) || empty($sa['private_key'])) {
            throw new RuntimeException('Format firebase-service-account.json tidak valid.');
        }

        $token = $this->fetchAccessToken($sa);
        $cutoffDate = now('Asia/Jakarta')->subDays(max(0, $days))->toDateString();
        $parent = "https://firestore.googleapis.com/v1/projects/{$sa['project_id']}/databases/(default)/documents/artifacts/" . self::APP_ID;

        $docs = $this->queryDailyWorkLogsSince($parent, $token, $cutoffDate);
        $logStats = $this->syncDailyWorkLogs($docs);

        if (($logStats['newly_inserted'] ?? 0) > 0 || ($logStats['updated'] ?? 0) > 0) {
            LogbookUsecase::forgetGrowthCache();
        }

        return [
            'cutoff_date' => $cutoffDate,
            'docs_fetched' => count($docs),
            'daily_work_logs' => $logStats,
        ];
    }

    private function syncOptionsAndAreas(array $docs): int
    {
        $this->saveArchive('options', $docs);
        $added = 0;

        foreach ($docs as $doc) {
            $data = $this->decodeFields($doc['fields'] ?? []);
            $areas = $data['areas'] ?? $data['area'] ?? [];
            if (! is_array($areas)) {
                continue;
            }
            foreach ($areas as $name) {
                $clean = trim((string) $name);
                if ($clean === '') {
                    continue;
                }
                $exists = DB::table('areas')->whereRaw('LOWER(name) = ?', [strtolower($clean)])->exists();
                if (! $exists) {
                    DB::table('areas')->insert([
                        'name' => mb_substr($clean, 0, 120),
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $added++;
                }
            }
        }

        return $added;
    }

    private function syncDailyWorkLogs(array $docs): array
    {
        // Preload areas & employees ke memori agar sync 2.938 baris tetap cepat (< 5 detik)
        $areaMap = [];
        foreach (DB::table('areas')->select('id', 'name')->get() as $a) {
            $areaMap[strtolower(trim($a->name))] = (int) $a->id;
        }

        $employees = DB::table('employees')->select('id', 'username', 'full_name')->get()->all();
        $existingMaps = DB::table('legacy_sync_map')
            ->where('source', self::SOURCE)
            ->where('entity', 'dailyWorkLog')
            ->pluck('local_id', 'legacy_id')
            ->all();

        $inserted = 0;
        $updated = 0;

        foreach ($docs as $doc) {
            $legacyId = basename((string) ($doc['name'] ?? ''));
            if ($legacyId === '') {
                continue;
            }

            $d = $this->decodeFields($doc['fields'] ?? []);
            $str = static fn ($v): string => is_array($v) ? implode(', ', array_filter(array_map('strval', $v))) : trim((string) ($v ?? ''));

            $customer = $str($d['customer'] ?? '');
            if ($customer === '') {
                $customer = 'Pelanggan #' . substr($legacyId, 0, 6);
            }

            $rawDate = $str($d['date'] ?? '');
            $ts = $this->parseFirestoreTimestamp($d['timestamp'] ?? null, $doc['createTime'] ?? null);
            $workDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) ? $rawDate : $ts->toDateString();

            $rawSession = strtolower($str($d['session'] ?? 'pagi'));
            $session = match (true) {
                str_contains($rawSession, 'siang') => 'siang',
                str_contains($rawSession, 'sore') => 'sore',
                str_contains($rawSession, 'malam') => 'malam',
                default => 'pagi',
            };

            $rawJob = $str($d['jobType'] ?? 'Maintenance');
            $subToCat = [
                'cctv' => 'INSTALASI',
                'pasang baru' => 'INSTALASI',
                'pindah posisi modem' => 'INSTALASI',
                'pindah rumah' => 'INSTALASI',
                'maintenance' => 'MAINTENANCE',
                'stb' => 'MAINTENANCE',
                'whatsapp' => 'MAINTENANCE',
                'pengerjaan odp' => 'SCHEDULE',
                'pengoptimalan jalur' => 'SCHEDULE',
                'unspec' => 'SCHEDULE',
                'berhenti berlangganan' => 'STATUS_PELANGGAN',
                'berhenti sementara' => 'STATUS_PELANGGAN',
                'berlangganan kembali' => 'STATUS_PELANGGAN',
            ];
            $lowerJob = strtolower($rawJob);
            $jobType = $subToCat[$lowerJob] ?? match (true) {
                str_contains($lowerJob, 'instal') || str_contains($lowerJob, 'psb') || str_contains($lowerJob, 'pasang') => 'INSTALASI',
                str_contains($lowerJob, 'modem') => 'AMBIL_MODEM',
                str_contains($lowerJob, 'sched') || str_contains($lowerJob, 'jadwal') => 'SCHEDULE',
                str_contains($lowerJob, 'berhenti') || str_contains($lowerJob, 'kembali') => 'STATUS_PELANGGAN',
                default => 'MAINTENANCE',
            };
            $subType = $rawJob !== '' ? mb_substr($rawJob, 0, 60) : 'Maintenance';

            $areaName = $str($d['area'] ?? '');
            $areaId = null;
            if ($areaName !== '') {
                $lk = strtolower($areaName);
                if (! isset($areaMap[$lk])) {
                    $areaMap[$lk] = DB::table('areas')->insertGetId([
                        'name' => mb_substr($areaName, 0, 120),
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $areaId = $areaMap[$lk];
            }

            $notes = $str($d['notes'] ?? '');
            $gmapsUrl = null;
            $whatsapp = null;
            if (preg_match('/https?:\/\/(?:maps\.app\.goo\.gl|goo\.gl\/maps|www\.google\.com\/maps|maps\.google\.com)[^\s|]+/i', $notes, $m)) {
                $gmapsUrl = mb_substr($m[0], 0, 500);
            }
            if (preg_match('/(?:https?:\/\/wa\.me\/)?(\+?62[0-9]{8,14}|08[0-9]{8,13})/i', $notes, $m)) {
                $whatsapp = mb_substr($m[1], 0, 40);
            }

            // Cocokkan nama teknisi (bisa dipisah koma, mis. "Ari, Rizal") ke employees lokal
            $techRaw = $str($d['technician'] ?? '');
            $matchedEmpIds = $this->matchTechnicians($techRaw, $employees);
            $picId = $matchedEmpIds[0] ?? null;

            $techSuffix = ($techRaw !== '' && empty($matchedEmpIds)) ? " | Teknisi: {$techRaw}" : '';
            $fullNotes = trim($notes . $techSuffix);

            // Di TeamRinoNet lama, tugas yang belum dikerjakan tidak punya teknisi & catatan belum berisi tanda '-' (penanganan)
            $isPendingLegacy = ($techRaw === '')
                && ! str_contains($notes, '-')
                && $jobType !== 'STATUS_PELANGGAN'
                && $workDate >= now('Asia/Jakarta')->subDays(7)->toDateString();

            $payload = [
                'work_date' => $workDate,
                'session' => $session,
                'job_type' => $jobType,
                'sub_type' => $subType,
                'customer_name' => mb_substr($customer, 0, 150),
                'area_id' => $areaId,
                'area_name' => $areaName !== '' ? mb_substr($areaName, 0, 120) : null,
                'gmaps_url' => $gmapsUrl,
                'whatsapp' => $whatsapp,
                'status' => $isPendingLegacy ? 'open' : 'completed',
                'is_self_initiated' => false,
                'pic_employee_id' => $picId,
                'reported_at' => $ts->toDateTimeString(),
                'completed_at' => $isPendingLegacy ? null : $ts->toDateTimeString(),
                'notes' => $fullNotes !== '' ? mb_substr($fullNotes, 0, 1000) : null,
                'updated_at' => now(),
            ];

            $localId = isset($existingMaps[$legacyId]) ? (int) $existingMaps[$legacyId] : null;
            $existingLocal = $localId !== null
                ? DB::table('work_logs')->where('id', $localId)->first(['id', 'status'])
                : null;

            if ($existingLocal) {
                // Proteksi masa transisi: jangan timpa tugas yang sudah dikerjakan/selesai di aplikasi baru kembali menjadi 'open'
                if ($isPendingLegacy && in_array($existingLocal->status, ['in_progress', 'completed'], true)) {
                    unset(
                        $payload['status'],
                        $payload['completed_at'],
                        $payload['pic_employee_id']
                    );
                }
                DB::table('work_logs')->where('id', $localId)->update($payload);
                $updated++;
            } else {
                $payload['created_at'] = $ts->toDateTimeString();
                $localId = DB::table('work_logs')->insertGetId($payload);
                DB::table('legacy_sync_map')->updateOrInsert(
                    ['source' => self::SOURCE, 'entity' => 'dailyWorkLog', 'legacy_id' => $legacyId],
                    ['local_id' => $localId, 'synced_at' => now()]
                );
                $existingMaps[$legacyId] = $localId;
                $inserted++;
            }

            if (! empty($matchedEmpIds)) {
                foreach ($matchedEmpIds as $idx => $empId) {
                    DB::table('work_log_technicians')->updateOrInsert(
                        ['work_log_id' => $localId, 'employee_id' => $empId],
                        ['is_pic' => $idx === 0, 'created_at' => now(), 'updated_at' => now()]
                    );
                }
            }
        }

        return [
            'source_total' => count($docs),
            'newly_inserted' => $inserted,
            'updated' => $updated,
        ];
    }

    private function parseFirestoreTimestamp(mixed $tsRaw, ?string $fallback): Carbon
    {
        try {
            if (is_array($tsRaw)) {
                $sec = $tsRaw['seconds'] ?? $tsRaw['_seconds'] ?? null;
                if (is_numeric($sec)) {
                    return Carbon::createFromTimestamp((int) $sec, 'Asia/Jakarta');
                }
            } elseif (is_numeric($tsRaw)) {
                $num = (int) $tsRaw;

                return Carbon::createFromTimestamp($num > 20000000000 ? intdiv($num, 1000) : $num, 'Asia/Jakarta');
            } elseif (is_string($tsRaw) && trim($tsRaw) !== '') {
                return Carbon::parse($tsRaw)->timezone('Asia/Jakarta');
            }
            if ($fallback) {
                return Carbon::parse($fallback)->timezone('Asia/Jakarta');
            }
        } catch (\Throwable) {
        }

        return now('Asia/Jakarta');
    }

    private function matchTechnicians(string $raw, array $employees): array
    {
        if ($raw === '') {
            return [];
        }

        $parts = preg_split('/[,&\/+]+/', $raw) ?: [];
        $ids = [];

        foreach ($parts as $p) {
            $needle = strtolower(trim($p));
            if (strlen($needle) < 2) {
                continue;
            }
            // Normalisasi ejaan panggilan lapangan yang umum
            $aliases = [$needle];
            if ($needle === 'rizal') {
                $aliases[] = 'rijal';
            }
            if ($needle === 'faisal') {
                $aliases[] = 'faizal';
            }

            foreach ($employees as $emp) {
                $u = strtolower((string) $emp->username);
                $f = strtolower((string) $emp->full_name);
                foreach ($aliases as $a) {
                    if ($u === $a || str_contains($u, $a) || str_contains($f, $a)) {
                        $ids[] = (int) $emp->id;
                        break 2;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    private function saveArchive(string $tableName, array $docs): void
    {
        $clean = [];
        foreach ($docs as $doc) {
            $clean[] = array_merge(
                ['id' => basename((string) ($doc['name'] ?? ''))],
                $this->decodeFields($doc['fields'] ?? [])
            );
        }

        DB::table('legacy_archive')->updateOrInsert(
            ['source' => self::SOURCE, 'table_name' => $tableName],
            [
                'row_count' => count($clean),
                'payload' => json_encode($clean, JSON_UNESCAPED_UNICODE),
                'synced_at' => now(),
            ]
        );
    }

    private function decodeFields(array $fields): array
    {
        $out = [];
        foreach ($fields as $k => $v) {
            $out[$k] = $this->decodeValue($v);
        }

        return $out;
    }

    private function decodeValue(array $v): mixed
    {
        if (array_key_exists('stringValue', $v)) {
            return $v['stringValue'];
        }
        if (array_key_exists('integerValue', $v)) {
            return (int) $v['integerValue'];
        }
        if (array_key_exists('doubleValue', $v)) {
            return (float) $v['doubleValue'];
        }
        if (array_key_exists('booleanValue', $v)) {
            return (bool) $v['booleanValue'];
        }
        if (array_key_exists('timestampValue', $v)) {
            return $v['timestampValue'];
        }
        if (array_key_exists('nullValue', $v)) {
            return null;
        }
        if (isset($v['arrayValue']['values']) && is_array($v['arrayValue']['values'])) {
            return array_map(fn ($item) => $this->decodeValue($item), $v['arrayValue']['values']);
        }
        if (isset($v['mapValue']['fields']) && is_array($v['mapValue']['fields'])) {
            return $this->decodeFields($v['mapValue']['fields']);
        }

        return null;
    }

    private function fetchAccessToken(array $sa): string
    {
        $now = time();
        $b64u = fn (string $d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $header = $b64u(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = $b64u(json_encode([
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/datastore',
            'aud' => $sa['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $sig = '';
        if (! openssl_sign("{$header}.{$claim}", $sig, $sa['private_key'], 'sha256WithRSAEncryption')) {
            throw new RuntimeException('Gagal menandatangani JWT Service Account Firebase.');
        }

        $ch = curl_init($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => "{$header}.{$claim}." . $b64u($sig),
            ]),
            CURLOPT_TIMEOUT => 20,
        ];
        $caPath = 'C:\\xampp\\php\\extras\\extras\\ssl\\cacert-merged.pem';
        if (is_file($caPath)) {
            $opts[CURLOPT_CAINFO] = $caPath;
        }
        curl_setopt_array($ch, $opts);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        $resp = json_decode($raw, true);
        if ($code < 200 || $code >= 300 || empty($resp['access_token'])) {
            throw new RuntimeException("Gagal ambil OAuth2 token Firebase (HTTP {$code}): " . ($err ?: substr($raw, 0, 200)));
        }

        return (string) $resp['access_token'];
    }

    private function listCollection(string $url, string $token): array
    {
        $docs = [];
        $pageToken = null;
        $caPath = 'C:\\xampp\\php\\extras\\extras\\ssl\\cacert-merged.pem';

        do {
            $u = $url . '?pageSize=300' . ($pageToken ? '&pageToken=' . urlencode($pageToken) : '');
            $ch = curl_init($u);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ["Authorization: Bearer {$token}"],
                CURLOPT_TIMEOUT => 30,
            ];
            if (is_file($caPath)) {
                $opts[CURLOPT_CAINFO] = $caPath;
            }
            curl_setopt_array($ch, $opts);
            $raw = (string) curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($code < 200 || $code >= 300) {
                throw new RuntimeException("Gagal baca koleksi Firestore (HTTP {$code}): " . ($err ?: substr($raw, 0, 200)));
            }

            $res = json_decode($raw, true);
            foreach ($res['documents'] ?? [] as $d) {
                $docs[] = $d;
            }
            $pageToken = $res['nextPageToken'] ?? null;
        } while ($pageToken);

        return $docs;
    }

    private function queryDailyWorkLogsSince(string $parentDocUrl, string $token, string $cutoffDate): array
    {
        $url = "{$parentDocUrl}:runQuery";
        $payload = [
            'structuredQuery' => [
                'from' => [['collectionId' => 'dailyWorkLog']],
                'where' => [
                    'fieldFilter' => [
                        'field' => ['fieldPath' => 'date'],
                        'op' => 'GREATER_THAN_OR_EQUAL',
                        'value' => ['stringValue' => $cutoffDate],
                    ],
                ],
                'limit' => 500,
            ],
        ];

        $caPath = 'C:\\xampp\\php\\extras\\extras\\ssl\\cacert-merged.pem';
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer {$token}",
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 30,
        ];
        if (is_file($caPath)) {
            $opts[CURLOPT_CAINFO] = $caPath;
        }
        curl_setopt_array($ch, $opts);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($code < 200 || $code >= 300) {
            throw new RuntimeException("Gagal query incremental Firestore (HTTP {$code}): " . ($err ?: substr($raw, 0, 200)));
        }

        $rows = json_decode($raw, true);
        $docs = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! empty($row['document'])) {
                    $docs[] = $row['document'];
                }
            }
        }

        return $docs;
    }
}
