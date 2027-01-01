<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AmbilModemWorkflowTest extends TestCase
{
    public function test_ambil_modem_full_maker_checker_and_reschedule_workflow(): void
    {
        $admin = User::where('access_type', 1)->firstOrFail();
        $techEmp = DB::table('employees')->where('is_technician', true)->where('status', 'active')->whereNotNull('user_id')->first();
        $tech = $techEmp ? User::find($techEmp->user_id) : null;
        $this->assertNotNull($tech, 'Teknisi aktif harus tersedia untuk pengujian.');

        // 1. Teknisi dilarang membuat daftar Ambil Modem baru (403)
        $this->actingAs($tech)
            ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
            ->post('/ops/logbook', [
                'job_type' => 'AMBIL_MODEM',
                'sub_type' => 'Ambil Modem',
                'customer_name' => 'Pelanggan Ilegal Test',
            ])
            ->assertStatus(403);

        // 2. Admin membuat tugas Ambil Modem baru
        $this->actingAs($admin)
            ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
            ->post('/ops/logbook', [
                'job_type' => 'AMBIL_MODEM',
                'sub_type' => 'Ambil Modem',
                'customer_name' => 'Pelanggan Test Modem 99',
                'off_bulan' => 'Des 2026',
                'notes' => 'Putus langganan',
            ])
            ->assertRedirect('/ops/logbook?tab=ambil_modem');

        $log = DB::table('work_logs')->where('customer_name', 'Pelanggan Test Modem 99')->orderByDesc('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('Tersedia', $log->modem_status);
        $this->assertSame('Des 2026', $log->off_bulan);

        try {
            // 3. Halaman Ambil Modem tampil dengan Slanted Folder Tabs
            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->get('/ops/logbook?tab=ambil_modem')
                ->assertOk()
                ->assertSee('vr-folder-tabs')
                ->assertSee('Pelanggan Test Modem 99');

            // 4. Teknisi update kunjungan: Gagal -> tetap Tersedia + auto jadwal ulang 2 minggu (+14 hari)
            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->post("/ops/logbook/{$log->id}/modem-visit", [
                    'outcome' => 'gagal',
                    'note' => 'Rumah kosong, pagar terkunci',
                ])
                ->assertRedirect();

            $afterFail = DB::table('work_logs')->where('id', $log->id)->first();
            $this->assertSame('Tersedia', $afterFail->modem_status);
            $this->assertSame(now('Asia/Jakarta')->addDays(14)->toDateString(), $afterFail->next_visit_date);
            $this->assertSame(1, DB::table('modem_visit_notes')->where('work_log_id', $log->id)->count());

            // 5. Teknisi pilih Bermasalah tanpa alasan -> ditolak validasi
            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->post("/ops/logbook/{$log->id}/modem-visit", [
                    'outcome' => 'bermasalah',
                    'note' => '',
                ])
                ->assertSessionHasErrors('note');

            // 6. Teknisi pilih Berhasil Diambil -> Menunggu Konfirmasi Selesai (stok BELUM bertambah)
            $modemItem = DB::table('stock_items')
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->where('category', 'modem')
                        ->orWhereRaw('LOWER(name) LIKE ?', ['%modem%']);
                })
                ->orderBy('id')
                ->first();
            $stockBefore = $modemItem ? (float) $modemItem->tas_qty_bekas : null;

            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->post("/ops/logbook/{$log->id}/modem-visit", [
                    'outcome' => 'berhasil',
                    'note' => 'Modem ZTE lengkap adaptor',
                ])
                ->assertRedirect();

            $afterSuccess = DB::table('work_logs')->where('id', $log->id)->first();
            $this->assertSame('Menunggu Konfirmasi Selesai', $afterSuccess->modem_status);
            $this->assertNotSame('completed', $afterSuccess->status);
            if ($modemItem) {
                $this->assertEquals($stockBefore, (float) DB::table('stock_items')->where('id', $modemItem->id)->value('tas_qty_bekas'));
            }

            // 7. Teknisi tidak boleh ACC review (403)
            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->post("/ops/logbook/{$log->id}/modem-review", ['decision' => 'approve_done'])
                ->assertStatus(403);

            // 8. Admin klik Setujui Selesai -> status Selesai & stok +1 Modem Bekas
            $this->actingAs($admin)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->post("/ops/logbook/{$log->id}/modem-review", ['decision' => 'approve_done'])
                ->assertRedirect();

            $afterApprove = DB::table('work_logs')->where('id', $log->id)->first();
            $this->assertSame('Selesai', $afterApprove->modem_status);
            $this->assertSame('completed', $afterApprove->status);
            if ($modemItem) {
                $this->assertEquals($stockBefore + 1, (float) DB::table('stock_items')->where('id', $modemItem->id)->value('tas_qty_bekas'));
            }
        } finally {
            // Bersihkan data uji & kembalikan stok seperti semula
            if (isset($modemItem) && $modemItem) {
                DB::table('stock_transactions')->where('work_log_id', $log->id)->delete();
                DB::table('stock_items')->where('id', $modemItem->id)->update(['tas_qty_bekas' => $stockBefore]);
            }
            DB::table('work_logs')->where('id', $log->id)->delete();
        }
    }
}
