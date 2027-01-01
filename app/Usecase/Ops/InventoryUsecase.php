<?php

namespace App\Usecase\Ops;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class InventoryUsecase
{
    public function __construct(private readonly AuditUsecase $audit) {}

    public function getPageData(array $filters, int $userId, bool $canManage, bool $canSeeFinancials): array
    {
        $defaultTab = $canManage ? 'gudang' : ($canSeeFinancials ? 'verifikasi' : 'tas');
        $tab = $filters['tab'] ?: $defaultTab;
        if (! $canManage && ! $canSeeFinancials && ! in_array($tab, ['tas', 'kantor'], true)) {
            $tab = 'tas';
        }

        $search = trim((string) ($filters['q'] ?? '')) ?: null;
        $rackId = ! empty($filters['rack_id']) ? (int) $filters['rack_id'] : null;

        $itemQuery = DB::table('stock_items as i')
            ->leftJoin('stock_racks as r', 'r.id', '=', 'i.rack_id')
            ->where('i.is_active', true)
            ->select('i.*', 'r.name as rack_name')
            ->orderByRaw("CASE WHEN i.category = 'modem' THEN 0 ELSE 1 END")
            ->orderBy('i.name');

        if ($rackId) {
            $itemQuery->where('i.rack_id', $rackId);
        }
        if ($search) {
            $term = '%'.mb_strtolower($search).'%';
            $itemQuery->where(function ($q) use ($term, $canSeeFinancials) {
                $q->whereRaw('LOWER(i.name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(i.code) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(r.name, \'\')) LIKE ?', [$term]);
                if ($canSeeFinancials) {
                    $q->orWhereRaw('LOWER(COALESCE(i.supplier, \'\')) LIKE ?', [$term]);
                }
            });
        }

        $items = $itemQuery->get()->map(function ($it) use ($canSeeFinancials) {
            $it->office_total = (float) $it->office_qty_baru + (float) $it->office_qty_bekas + (float) $it->office_qty_rusak;
            $it->tas_total = (float) $it->tas_qty_baru + (float) $it->tas_qty_bekas + (float) $it->tas_qty_rusak;
            // Strictly strip supplier & price for technicians (non-financial viewers)
            if (! $canSeeFinancials) {
                $it->supplier = null;
                $it->unit_price = null;
            }

            return $it;
        })->all();

        $tasItems = array_values(array_filter($items, fn ($i) => $i->tas_total > 0));

        $reqQuery = DB::table('stock_requests as req')
            ->leftJoin('stock_items as i', 'i.id', '=', 'req.item_id')
            ->select('req.*', 'i.name as item_name', 'i.unit as item_unit')
            ->orderByRaw("CASE req.status WHEN 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('req.id');

        if (! $canManage && ! $canSeeFinancials) {
            $reqQuery->where('req.requested_by_user_id', $userId);
        }
        $requests = $reqQuery->limit(50)->get()->all();
        $pendingRequestsCount = DB::table('stock_requests')->where('status', 'pending')->count();

        $serials = ($canManage || $canSeeFinancials)
            ? DB::table('stock_serials as s')
                ->join('stock_items as i', 'i.id', '=', 's.item_id')
                ->select('s.*', 'i.name as item_name', 'i.code as item_code')
                ->orderByDesc('s.id')
                ->limit(100)
                ->get()
                ->all()
            : [];

        $txQuery = DB::table('stock_transactions as t')
            ->join('stock_items as i', 'i.id', '=', 't.item_id')
            ->select('t.*', 'i.name as item_name', 'i.unit as item_unit')
            ->orderByDesc('t.id');

        $transactions = ($canManage || $canSeeFinancials)
            ? $txQuery->limit(60)->get()->all()
            : [];

        $pendingInvoices = ($canManage || $canSeeFinancials)
            ? DB::table('stock_transactions as t')
                ->join('stock_items as i', 'i.id', '=', 't.item_id')
                ->where('t.tx_type', 'masuk')
                ->select('t.*', 'i.name as item_name', 'i.unit as item_unit')
                ->orderByRaw("CASE t.finance_status WHEN 'pending_finance' THEN 0 WHEN 'rejected' THEN 1 ELSE 2 END")
                ->orderByDesc('t.id')
                ->limit(50)
                ->get()
                ->all()
            : [];

        $pendingFinanceCount = DB::table('stock_transactions')->where('finance_status', 'pending_finance')->count();

        return [
            'tab' => $tab,
            'search' => $search,
            'rackId' => $rackId,
            'items' => $items,
            'tasItems' => $tasItems,
            'racks' => DB::table('stock_racks')->where('is_active', true)->orderBy('name')->get()->all(),
            'requests' => $requests,
            'pendingRequestsCount' => $pendingRequestsCount,
            'serials' => $serials,
            'transactions' => $transactions,
            'pendingInvoices' => $pendingInvoices,
            'pendingFinanceCount' => $pendingFinanceCount,
            'canManage' => $canManage,
            'canSeeFinancials' => $canSeeFinancials,
        ];
    }

    public function saveItem(array $data): int
    {
        $now = now();
        $code = strtoupper(trim($data['code']));
        $id = (int) DB::table('stock_items')->insertGetId([
            'code' => $code,
            'name' => trim($data['name']),
            'category' => $data['category'],
            'unit' => trim($data['unit']),
            'is_percent_unit' => $data['unit'] === '%',
            'is_serialized' => ! empty($data['is_serialized']),
            'rack_id' => ! empty($data['rack_id']) ? (int) $data['rack_id'] : null,
            'supplier' => ($data['supplier'] ?? '') ?: null,
            'unit_price' => isset($data['unit_price']) && $data['unit_price'] !== '' ? (int) $data['unit_price'] : null,
            'min_stock' => (float) ($data['min_stock'] ?? 0),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit->record('stock_item_created', 'stock_item', "{$code} - {$data['name']}");

        return $id;
    }

    public function saveRack(string $name, ?string $desc = null): void
    {
        $now = now();
        DB::table('stock_racks')->updateOrInsert(
            ['name' => trim($name)],
            ['description' => $desc ?: null, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]
        );
    }

    /**
     * Maker (Admin Gudang): records incoming goods WITH mandatory invoice photo.
     * Finance status is always set to pending_finance (never directly written to budgeting_rino).
     */
    public function recordStockIn(array $data, ?UploadedFile $invoicePhoto, int $actorId, string $actorName): array
    {
        $item = DB::table('stock_items')->where('id', $data['item_id'])->first();
        if (! $item) {
            return ['ok' => false, 'message' => 'Barang tidak ditemukan.'];
        }

        $qty = (float) $data['qty'];
        $cond = $data['condition'] ?? 'baru';
        $col = "office_qty_{$cond}";
        $invoicePath = $invoicePhoto ? $invoicePhoto->store('invoices', 'local') : null;
        $generatedSerials = [];

        DB::transaction(function () use ($item, $qty, $cond, $col, $data, $invoicePath, $actorId, $actorName, &$generatedSerials) {
            DB::table('stock_items')->where('id', $item->id)->increment($col, $qty);

            if (! empty($data['supplier'])) {
                DB::table('stock_items')->where('id', $item->id)->update(['supplier' => trim($data['supplier']), 'updated_at' => now()]);
            }

            if ($item->is_serialized && $qty >= 1) {
                $count = min((int) floor($qty), 50);
                $prefix = 'RN-'.preg_replace('/[^A-Z0-9]/', '', strtoupper($item->code)).'-'.now()->format('ym');
                $seqStart = DB::table('stock_serials')->where('item_id', $item->id)->count() + 1;
                for ($i = 0; $i < $count; $i++) {
                    $sn = sprintf('%s-%04d', $prefix, $seqStart + $i);
                    while (DB::table('stock_serials')->where('serial_code', $sn)->exists()) {
                        $seqStart++;
                        $sn = sprintf('%s-%04d', $prefix, $seqStart + $i);
                    }
                    DB::table('stock_serials')->insert([
                        'item_id' => $item->id,
                        'serial_code' => $sn,
                        'condition' => $cond,
                        'location' => 'office',
                        'notes' => 'Auto-generate saat stok masuk',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $generatedSerials[] = $sn;
                }
            }

            DB::table('stock_transactions')->insert([
                'item_id' => $item->id,
                'tx_type' => 'masuk',
                'qty' => $qty,
                'condition' => $cond,
                'serial_code' => $generatedSerials !== [] ? implode(', ', array_slice($generatedSerials, 0, 5)) : null,
                'supplier' => ($data['supplier'] ?? '') ?: $item->supplier,
                'total_nominal' => isset($data['total_nominal']) && $data['total_nominal'] !== '' ? (int) $data['total_nominal'] : null,
                'invoice_photo_path' => $invoicePath,
                'finance_status' => 'pending_finance',
                'actor_user_id' => $actorId,
                'actor_name' => $actorName,
                'notes' => ($data['notes'] ?? '') ?: null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->audit->record('stock_in_recorded', 'stock_item', "{$item->name} (+{$qty} {$item->unit})", [
            'finance_status' => 'pending_finance',
            'serials_generated' => count($generatedSerials),
        ]);

        $snMsg = $generatedSerials !== [] ? ' '.count($generatedSerials).' barcode seri otomatis dibuat.' : '';

        return ['ok' => true, 'message' => "Stok masuk {$item->name} (+{$qty}) dicatat (Menunggu Verifikasi Finance).{$snMsg}"];
    }

    /**
     * Checker (Finance triyas / Owner): verifies or rejects stock-in invoice.
     */
    public function verifyInvoice(int $txId, string $decision, ?string $notes, int $actorId): array
    {
        $tx = DB::table('stock_transactions')->where('id', $txId)->where('tx_type', 'masuk')->first();
        if (! $tx) {
            return ['ok' => false, 'message' => 'Transaksi nota masuk tidak ditemukan.'];
        }

        DB::table('stock_transactions')->where('id', $txId)->update([
            'finance_status' => $decision,
            'finance_notes' => $notes ?: null,
            'verified_by' => $actorId,
            'verified_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit->record("invoice_{$decision}", 'stock_transaction', "Tx #{$txId}", [
            'notes' => $notes,
        ]);

        return [
            'ok' => true,
            'message' => $decision === 'verified'
                ? "Nota #{$txId} ditandai Terverifikasi oleh Finance."
                : "Nota #{$txId} ditandai Ditolak / Perlu Revisi.",
        ];
    }

    public function transferOfficeToTas(int $itemId, float $qty, string $cond, ?string $notes, int $actorId, string $actorName): array
    {
        $item = DB::table('stock_items')->where('id', $itemId)->first();
        if (! $item) {
            return ['ok' => false, 'message' => 'Barang tidak ditemukan.'];
        }

        $offCol = "office_qty_{$cond}";
        $tasCol = "tas_qty_{$cond}";
        if ((float) $item->{$offCol} < $qty) {
            return ['ok' => false, 'message' => "Stok kantor ({$cond}) tidak cukup. Tersedia: {$item->{$offCol}} {$item->unit}."];
        }

        DB::transaction(function () use ($item, $qty, $cond, $offCol, $tasCol, $notes, $actorId, $actorName) {
            DB::table('stock_items')->where('id', $item->id)->decrement($offCol, $qty);
            DB::table('stock_items')->where('id', $item->id)->increment($tasCol, $qty);
            DB::table('stock_transactions')->insert([
                'item_id' => $item->id,
                'tx_type' => 'serah_tas',
                'qty' => $qty,
                'condition' => $cond,
                'actor_user_id' => $actorId,
                'actor_name' => $actorName,
                'notes' => $notes ?: 'Serah terima ke Tas Teknisi Virtual',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->audit->record('stock_serah_tas', 'stock_item', "{$item->name} ({$qty} {$item->unit})");

        return ['ok' => true, 'message' => "{$qty} {$item->unit} {$item->name} diserahkan ke Tas Teknisi."];
    }

    public function submitRequest(array $data, int $userId, string $userName): array
    {
        $reqType = $data['request_type'];
        $itemId = ! empty($data['item_id']) ? (int) $data['item_id'] : null;
        $qty = (float) $data['qty'];
        $cond = $data['condition'] ?? 'baru';

        // Direct Tas actions (pakai / kembali) can also be recorded immediately if item is in Tas
        if (in_array($reqType, ['pakai', 'kembali'], true) && $itemId) {
            $item = DB::table('stock_items')->where('id', $itemId)->first();
            $tasCol = "tas_qty_{$cond}";
            if (! $item || (float) $item->{$tasCol} < $qty) {
                return ['ok' => false, 'message' => "Stok di Tas ({$cond}) tidak mencukupi."];
            }

            DB::transaction(function () use ($item, $qty, $cond, $tasCol, $reqType, $data, $userId, $userName) {
                DB::table('stock_items')->where('id', $item->id)->decrement($tasCol, $qty);
                if ($reqType === 'kembali') {
                    DB::table('stock_items')->where('id', $item->id)->increment("office_qty_{$cond}", $qty);
                }
                DB::table('stock_transactions')->insert([
                    'item_id' => $item->id,
                    'tx_type' => $reqType === 'kembali' ? 'kembali_office' : 'pakai',
                    'qty' => $qty,
                    'condition' => $cond,
                    'customer_name' => ($data['notes'] ?? '') ?: null,
                    'actor_user_id' => $userId,
                    'actor_name' => $userName,
                    'notes' => ($data['notes'] ?? '') ?: null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

            return ['ok' => true, 'message' => $reqType === 'kembali' ? 'Pengembalian barang ke kantor berhasil dicatat.' : 'Pemakaian barang dari Tas Teknisi tercatat.'];
        }

        DB::table('stock_requests')->insert([
            'item_id' => $itemId,
            'custom_item_name' => ($data['custom_item_name'] ?? '') ?: null,
            'request_type' => $reqType,
            'qty' => $qty,
            'condition' => $cond,
            'status' => 'pending',
            'requested_by_user_id' => $userId,
            'requested_by_name' => $userName,
            'notes' => ($data['notes'] ?? '') ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['ok' => true, 'message' => 'Permintaan barang terkirim ke Admin Gudang.'];
    }

    public function processRequest(int $reqId, string $decision, int $actorId, string $actorName): array
    {
        $req = DB::table('stock_requests')->where('id', $reqId)->first();
        if (! $req || $req->status !== 'pending') {
            return ['ok' => false, 'message' => 'Permintaan tidak ditemukan atau sudah diproses.'];
        }

        if ($decision === 'approved' && $req->request_type === 'harian' && $req->item_id) {
            $move = $this->transferOfficeToTas(
                (int) $req->item_id,
                (float) $req->qty,
                $req->condition,
                "ACC Request Harian #{$req->id} oleh {$req->requested_by_name}",
                $actorId,
                $actorName
            );
            if (! $move['ok']) {
                return $move;
            }
        }

        DB::table('stock_requests')->where('id', $reqId)->update([
            'status' => $decision,
            'processed_by_user_id' => $actorId,
            'updated_at' => now(),
        ]);

        return ['ok' => true, 'message' => $decision === 'approved' ? 'Permintaan disetujui.' : 'Permintaan ditolak.'];
    }

    /**
     * Admin Gudang: scan barcode serial number to move serialized unit (office <-> tas <-> pelanggan <-> rma).
     */
    public function scanSerialMove(string $serialCode, string $targetLocation, string $condition, ?string $customerName, int $actorId, string $actorName): array
    {
        $code = strtoupper(trim($serialCode));
        $serial = DB::table('stock_serials')->whereRaw('UPPER(serial_code) = ?', [$code])->first();
        if (! $serial) {
            return ['ok' => false, 'message' => "Barcode '{$code}' tidak terdaftar di sistem."];
        }

        $oldLoc = $serial->location;
        $oldCond = $serial->condition;
        if ($oldLoc === $targetLocation && $oldCond === $condition) {
            return ['ok' => true, 'message' => "Unit {$code} sudah berada di lokasi {$targetLocation} ({$condition})."];
        }

        DB::transaction(function () use ($serial, $oldLoc, $oldCond, $targetLocation, $condition, $customerName, $actorId, $actorName) {
            // Adjust aggregate stock quantities when moving between office / tas / pelanggan / rma
            if (in_array($oldLoc, ['office', 'tas'], true)) {
                $decCol = "{$oldLoc}_qty_{$oldCond}";
                DB::table('stock_items')->where('id', $serial->item_id)->where($decCol, '>=', 1)->decrement($decCol, 1);
            }
            if (in_array($targetLocation, ['office', 'tas'], true)) {
                $incCol = "{$targetLocation}_qty_{$condition}";
                DB::table('stock_items')->where('id', $serial->item_id)->increment($incCol, 1);
            }

            DB::table('stock_serials')->where('id', $serial->id)->update([
                'location' => $targetLocation,
                'condition' => $condition,
                'customer_name' => $customerName ?: $serial->customer_name,
                'updated_at' => now(),
            ]);

            $txType = match ($targetLocation) {
                'tas' => 'serah_tas',
                'pelanggan' => 'pakai',
                'office' => 'kembali_office',
                default => 'keluar_rusak',
            };

            DB::table('stock_transactions')->insert([
                'item_id' => $serial->item_id,
                'tx_type' => $txType,
                'qty' => 1,
                'condition' => $condition,
                'serial_code' => $serial->serial_code,
                'customer_name' => $customerName ?: $serial->customer_name,
                'actor_user_id' => $actorId,
                'actor_name' => $actorName,
                'notes' => "Scan Barcode: {$oldLoc} -> {$targetLocation} ({$condition})",
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->audit->record('barcode_scanned', 'stock_serial', "{$serial->serial_code} ({$oldLoc} -> {$targetLocation})");

        return ['ok' => true, 'message' => "Barcode {$serial->serial_code} dipindahkan: {$oldLoc} -> {$targetLocation} ({$condition})."];
    }

    /**
     * Closed-loop hook called when Logbook AMBIL_MODEM is marked completed:
     * automatically credits +1 modem (bekas) into Tas Teknisi Virtual!
     */
    public function recordModemPickupFromLogbook(int $workLogId, string $customerName, int $actorId, string $actorName): void
    {
        $modemItem = DB::table('stock_items')
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('category', 'modem')
                    ->orWhereRaw('LOWER(name) LIKE ?', ['%modem%']);
            })
            ->orderBy('id')
            ->first();

        if (! $modemItem) {
            return;
        }

        DB::table('stock_items')->where('id', $modemItem->id)->increment('tas_qty_bekas', 1);
        DB::table('stock_transactions')->insert([
            'item_id' => $modemItem->id,
            'tx_type' => 'ambil_modem',
            'qty' => 1,
            'condition' => 'bekas',
            'work_log_id' => $workLogId,
            'customer_name' => $customerName,
            'actor_user_id' => $actorId,
            'actor_name' => $actorName,
            'notes' => "Otomatis dari Logbook Ambil Modem #{$workLogId} ({$customerName})",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
