<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('Fase 3 Maker-Checker invoice, Barcode auto-gen & scan, Technician price/supplier hiding, and AMBIL_MODEM auto-stock', function () {
    $modem = DB::table('stock_items')
        ->where('is_serialized', true)
        ->where('is_active', true)
        ->whereRaw('LOWER(name) LIKE ?', ['%modem%'])
        ->orderBy('id')
        ->first();
    expect($modem)->not->toBeNull();

    $origSupplier = $modem->supplier;
    $origOfficeBaru = (float) $modem->office_qty_baru;
    $origTasBaru = (float) $modem->tas_qty_baru;
    $origTasBekas = (float) $modem->tas_qty_bekas;

    $createdSerials = [];
    $txIds = [];
    $pickupLogId = null;

    try {
        // 1. Admin (adinda) inputs stock-in (+2 serialized modems) with mandatory invoice photo -> auto-generates 2 barcodes
        $this->post('/login', ['email' => 'adinda', 'password' => '12312345'])->assertRedirect('/ops/home');

        $fakeInvoice = UploadedFile::fake()->create('nota-modem.jpg', 100, 'image/jpeg');
        $this->post('/ops/inventory/stock-in', [
            'item_id' => $modem->id,
            'qty' => 2,
            'condition' => 'baru',
            'supplier' => 'Supplier Rahasia Test',
            'total_nominal' => 370000,
            'invoice_photo' => $fakeInvoice,
            'notes' => 'Beli 2 modem uji',
        ])->assertRedirect('/ops/inventory?tab=gudang');

        $tx = DB::table('stock_transactions')->where('item_id', $modem->id)->where('tx_type', 'masuk')->orderByDesc('id')->first();
        expect($tx)->not->toBeNull();
        expect($tx->finance_status)->toBe('pending_finance');
        $txIds[] = $tx->id;

        $serials = DB::table('stock_serials')->where('item_id', $modem->id)->orderByDesc('id')->limit(2)->get();
        expect($serials)->toHaveCount(2);
        $createdSerials = $serials->pluck('id')->all();

        // 2. Maker-Checker: Admin CANNOT self-verify invoice (403)
        $this->post("/ops/inventory/invoices/{$tx->id}/verify", [
            'decision' => 'verified',
        ])->assertForbidden();

        // 3. Admin scans 1 barcode: office -> tas
        $sn = $serials->first()->serial_code;
        $this->post('/ops/inventory/barcode/scan', [
            'serial_code' => $sn,
            'target_location' => 'tas',
            'condition' => 'baru',
        ])->assertRedirect('/ops/inventory?tab=barcode');

        $movedSn = DB::table('stock_serials')->where('serial_code', $sn)->first();
        expect($movedSn->location)->toBe('tas');

        // 4. Finance (triyas) verifies the invoice (Checker)
        $this->post('/logout');
        $this->post('/login', ['email' => 'triyas', 'password' => '12312345'])->assertRedirect('/ops/home');
        $this->post("/ops/inventory/invoices/{$tx->id}/verify", [
            'decision' => 'verified',
            'finance_notes' => 'Cocok dengan mutasi bank',
        ])->assertRedirect('/ops/inventory?tab=verifikasi');

        expect(DB::table('stock_transactions')->where('id', $tx->id)->value('finance_status'))->toBe('verified');

        // 5. Technician (reza_teknisi) views Stok Kantor -> sees item name, NEVER sees supplier or price, blocked from scan/stock-in
        $this->post('/logout');
        $this->post('/login', ['email' => 'reza_teknisi', 'password' => '12312345'])->assertRedirect('/ops/home');
        $this->get('/ops/inventory?tab=kantor')
            ->assertOk()
            ->assertSee($modem->name)
            ->assertDontSee('Supplier Rahasia Test');

        $this->post('/ops/inventory/barcode/scan', [
            'serial_code' => $sn,
            'target_location' => 'office',
            'condition' => 'baru',
        ])->assertForbidden();

        // 6. Closed-loop: Admin creates AMBIL_MODEM task, Technician is blocked from creating it (403) but can complete it -> tas_qty_bekas auto +1
        $cust = 'Pelanggan Tarik '.substr(md5((string) microtime(true)), 0, 5);
        $this->post('/ops/logbook', [
            'self_pickup' => 1,
            'job_type' => 'AMBIL_MODEM',
            'customer_name' => $cust,
            'notes' => 'Tarik modem ZTE',
        ])->assertForbidden();

        $this->post('/logout');
        $this->post('/login', ['email' => 'adinda', 'password' => '12312345'])->assertRedirect('/ops/home');
        $this->post('/ops/logbook', [
            'sub_type' => 'Ambil Modem',
            'customer_name' => $cust,
            'notes' => 'Tarik modem ZTE',
        ])->assertRedirect('/ops/logbook');

        $pickupLogId = DB::table('work_logs')->where('customer_name', $cust)->value('id');
        $this->post('/logout');
        $this->post('/login', ['email' => 'reza_teknisi', 'password' => '12312345'])->assertRedirect('/ops/home');
        $this->post("/ops/logbook/{$pickupLogId}/arrive")->assertRedirect();
        $this->post("/ops/logbook/{$pickupLogId}/complete", [
            'completion_notes' => 'Modem berhasil ditarik.',
        ])->assertRedirect();

        $afterTasBekas = (float) DB::table('stock_items')->where('id', $modem->id)->value('tas_qty_bekas');
        expect($afterTasBekas)->toBe($origTasBekas + 1.0);
    } finally {
        if ($pickupLogId) {
            DB::table('stock_transactions')->where('work_log_id', $pickupLogId)->delete();
            DB::table('work_log_technicians')->where('work_log_id', $pickupLogId)->delete();
            DB::table('work_logs')->where('id', $pickupLogId)->delete();
        }
        if ($createdSerials !== []) {
            $codes = DB::table('stock_serials')->whereIn('id', $createdSerials)->pluck('serial_code')->all();
            DB::table('stock_transactions')->whereIn('serial_code', $codes)->delete();
            DB::table('stock_serials')->whereIn('id', $createdSerials)->delete();
        }
        if ($txIds !== []) {
            $paths = DB::table('stock_transactions')->whereIn('id', $txIds)->pluck('invoice_photo_path')->filter()->all();
            foreach ($paths as $p) {
                Storage::disk('local')->delete($p);
            }
            DB::table('stock_transactions')->whereIn('id', $txIds)->delete();
        }
        DB::table('stock_items')->where('id', $modem->id)->update([
            'supplier' => $origSupplier,
            'office_qty_baru' => $origOfficeBaru,
            'tas_qty_baru' => $origTasBaru,
            'tas_qty_bekas' => $origTasBekas,
        ]);
    }
});
