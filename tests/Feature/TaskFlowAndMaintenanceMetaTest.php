<?php

namespace Tests\Feature;

use App\Models\User;
use App\Usecase\Ops\LogbookUsecase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskFlowAndMaintenanceMetaTest extends TestCase
{
    public function test_clean_display_notes_strips_maps_and_wa_links_but_keeps_text(): void
    {
        $raw = 'Admin/Free | Alamat: https://maps.app.goo.gl/QCd7nJzkv5PhcKW1A?g_st=awb | Kontak: https://wa.me/6283894455806';
        $this->assertSame('Admin/Free', LogbookUsecase::cleanDisplayNotes($raw));

        $raw2 = 'LOS merah | Sebelah Masjid Al-Huda | Kontak: 081234567890';
        $this->assertSame('LOS merah | Sebelah Masjid Al-Huda', LogbookUsecase::cleanDisplayNotes($raw2));
    }

    public function test_admin_maintenance_meta_photos_prune_and_tech_cancel_arrive(): void
    {
        $owner = User::where('access_type', 1)->firstOrFail();
        $techEmp = DB::table('employees')->where('is_technician', true)->where('status', 'active')->first();
        $this->assertNotNull($techEmp);
        $techUser = User::findOrFail($techEmp->user_id);

        $createdIds = [];
        try {
            $img1 = UploadedFile::fake()->image('chat1.png', 200, 200);
            $img2 = UploadedFile::fake()->image('chat2.jpg', 200, 200);

            // 1. Admin/Owner creates a Maintenance task with full diagnostic meta & 2 private chat screenshots
            $resp = $this->actingAs($owner)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->post(route('ops.logbook.store'), [
                    'sub_type' => 'Maintenance',
                    'work_date' => now('Asia/Jakarta')->toDateString(),
                    'session' => 'pagi',
                    'customer_name' => 'Pelanggan Uji Maint 99',
                    'gmaps_url' => 'Lokasi rumah https://maps.app.goo.gl/TestMap123',
                    'whatsapp' => 'https://wa.me/628123456789',
                    'notes' => 'LOS merah | Alamat: https://maps.app.goo.gl/TestMap123',
                    'has_maintenance_meta' => '1',
                    'billing_status' => 'lunas',
                    'billing_paid_date' => '2026-12-18',
                    'olt_status' => 'online',
                    'olt_rx_raw' => '23,5',
                    'ping_normal' => '1',
                    // traffic_normal sengaja tidak dicentang -> harus jadi Traffic Tidak Normal
                    'extra_note' => 'Datang sore setelah jam 15:00',
                    'chat_photos' => [$img1, $img2],
                ]);

            $resp->assertRedirect();
            $resp->assertSessionHasNoErrors();

            $row = DB::table('work_logs')->where('customer_name', 'Pelanggan Uji Maint 99')->orderByDesc('id')->first();
            $this->assertNotNull($row);
            $createdIds[] = (int) $row->id;

            $this->assertSame('open', $row->status);
            $this->assertSame('LOS merah', $row->notes);
            $this->assertSame('https://maps.app.goo.gl/TestMap123', $row->gmaps_url);
            $this->assertSame('628123456789', $row->whatsapp);

            $meta = json_decode((string) $row->maintenance_meta, true);
            $this->assertSame('lunas', $meta['billing_status']);
            $this->assertSame('2026-12-18', $meta['billing_paid_date']);
            $this->assertSame('online', $meta['olt_status']);
            $this->assertEquals(-23.5, $meta['olt_rx_dbm']);
            $this->assertFalse($meta['traffic_normal']);
            $this->assertTrue($meta['ping_normal']);
            $this->assertCount(2, $meta['chat_photos']);
            $this->assertTrue(Storage::disk('local')->exists($meta['chat_photos'][0]));
            $this->assertTrue(Storage::disk('local')->exists($meta['chat_photos'][1]));

            // 2. Technician can view auth-gated chat photos, and receives formatted labels
            $this->actingAs($techUser)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->get(route('ops.logbook.chat_photo', ['id' => $row->id, 'slot' => 0]))
                ->assertOk();

            // 3. Technician cannot access admin customer-lookup (403), Owner can (200)
            $this->actingAs($techUser)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->get(route('ops.logbook.customer_lookup', ['q' => 'Pelanggan Uji']))
                ->assertForbidden();

            $this->actingAs($owner)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->get(route('ops.logbook.customer_lookup', ['q' => 'Pelanggan Uji']))
                ->assertOk()
                ->assertJsonPath('customers.0.customer_name', 'Pelanggan Uji Maint 99');

            // 4. Technician takes task (Terima) -> in_progress -> Batal Ambil -> back to open
            $this->actingAs($techUser)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->post(route('ops.logbook.arrive', $row->id))
                ->assertRedirect();

            $afterArrive = DB::table('work_logs')->where('id', $row->id)->first();
            $this->assertSame('in_progress', $afterArrive->status);
            $this->assertNotNull($afterArrive->arrived_at);

            $this->actingAs($techUser)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->post(route('ops.logbook.cancel_arrive', $row->id))
                ->assertRedirect();

            $afterCancel = DB::table('work_logs')->where('id', $row->id)->first();
            $this->assertSame('open', $afterCancel->status);
            $this->assertNull($afterCancel->arrived_at);
            $this->assertNull($afterCancel->pic_employee_id);

            // 5. Simulate completed > 40 days ago -> auto-prune deletes chat photos but preserves text & meta
            DB::table('work_logs')->where('id', $row->id)->update([
                'status' => 'completed',
                'completed_at' => now('Asia/Jakarta')->subDays(41),
            ]);

            $usecase = app(LogbookUsecase::class);
            $pruned = $usecase->pruneMaintenanceChatPhotos(40);
            $this->assertGreaterThanOrEqual(2, $pruned['files_deleted']);
            $this->assertFalse(Storage::disk('local')->exists($meta['chat_photos'][0]));
            $this->assertFalse(Storage::disk('local')->exists($meta['chat_photos'][1]));

            $afterPrune = DB::table('work_logs')->where('id', $row->id)->first();
            $metaAfter = json_decode((string) $afterPrune->maintenance_meta, true);
            $this->assertSame([], $metaAfter['chat_photos']);
            $this->assertNotNull($metaAfter['chat_photos_pruned_at']);
            $this->assertSame('Datang sore setelah jam 15:00', $metaAfter['extra_note']);
        } finally {
            foreach ($createdIds as $cid) {
                $r = DB::table('work_logs')->where('id', $cid)->first(['maintenance_meta']);
                if ($r && $r->maintenance_meta) {
                    $m = json_decode((string) $r->maintenance_meta, true);
                    foreach ($m['chat_photos'] ?? [] as $p) {
                        if (is_string($p) && Storage::disk('local')->exists($p)) {
                            Storage::disk('local')->delete($p);
                        }
                    }
                }
                DB::table('work_log_technicians')->where('work_log_id', $cid)->delete();
                DB::table('work_logs')->where('id', $cid)->delete();
            }
        }
    }

    public function test_whatsapp_auto_completes_optional_links_and_logbook_badge_clears(): void
    {
        $owner = User::where('access_type', 1)->firstOrFail();
        $techEmp = DB::table('employees')->where('is_technician', true)->where('status', 'active')->first();
        $this->assertNotNull($techEmp);
        $techUser = User::findOrFail($techEmp->user_id);

        $createdId = null;
        $usecase = app(LogbookUsecase::class);
        try {
            // Set technician's last seen slightly in the past
            DB::table('user_view_states')->updateOrInsert(
                ['user_id' => $techUser->id],
                ['logbook_seen_at' => now('Asia/Jakarta')->subSeconds(5), 'updated_at' => now('Asia/Jakarta')]
            );

            $resp = $this->actingAs($owner)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->post(route('ops.logbook.store'), [
                    'sub_type' => 'Whatsapp',
                    'work_date' => now('Asia/Jakarta')->toDateString(),
                    'session' => 'pagi',
                    'customer_name' => 'Pelanggan WA Selesai 88',
                    'notes' => 'WiFi lemot tanya via WA',
                    'completion_notes' => 'Pandu restart modem via WA, normal',
                ]);

            $resp->assertRedirect();
            $resp->assertSessionHasNoErrors();

            $row = DB::table('work_logs')->where('customer_name', 'Pelanggan WA Selesai 88')->orderByDesc('id')->first();
            $this->assertNotNull($row);
            $createdId = (int) $row->id;

            $this->assertSame('completed', $row->status);
            $this->assertNull($row->gmaps_url);
            $this->assertNull($row->whatsapp);
            $this->assertNull($row->maintenance_meta);
            $this->assertSame('Pandu restart modem via WA, normal', $row->completion_notes);

            // Technician sees unread logbook count >= 1 before visiting Logbook tab
            $this->assertGreaterThanOrEqual(1, $usecase->getUnreadLogbookCount((int) $techUser->id));

            // Visiting Logbook tab clears unread badge to 0
            $this->actingAs($techUser)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->get(route('ops.logbook'))
                ->assertOk();

            $this->assertSame(0, $usecase->getUnreadLogbookCount((int) $techUser->id));
        } finally {
            if ($createdId) {
                DB::table('work_log_technicians')->where('work_log_id', $createdId)->delete();
                DB::table('work_logs')->where('id', $createdId)->delete();
            }
            DB::table('user_view_states')->where('user_id', $techUser->id)->delete();
        }
    }

    public function test_announcement_mark_as_read_persists_per_user(): void
    {
        $owner = User::where('access_type', 1)->firstOrFail();
        $ann = DB::table('announcements')->where('is_active', true)->orderByDesc('id')->first();
        if (! $ann) {
            $this->markTestSkipped('Tidak ada pengumuman aktif.');
        }

        $hadRead = DB::table('announcement_reads')
            ->where('announcement_id', $ann->id)
            ->where('user_id', $owner->id)
            ->exists();

        try {
            DB::table('announcement_reads')
                ->where('announcement_id', $ann->id)
                ->where('user_id', $owner->id)
                ->delete();

            $usecase = app(LogbookUsecase::class);
            $before = $usecase->getAnnouncementsForUser((int) $owner->id)['unread_count'];
            $this->assertGreaterThanOrEqual(1, $before);

            $this->actingAs($owner)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->post(route('ops.announcements.read', $ann->id))
                ->assertOk()
                ->assertJson(['ok' => true, 'unread_count' => $before - 1]);
        } finally {
            if (! $hadRead) {
                DB::table('announcement_reads')
                    ->where('announcement_id', $ann->id)
                    ->where('user_id', $owner->id)
                    ->delete();
            }
        }
    }
}
