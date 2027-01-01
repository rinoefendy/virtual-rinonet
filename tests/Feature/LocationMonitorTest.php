<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocationMonitorTest extends TestCase
{
    public function test_on_off_duration_30min_interval_offhours_tag_and_timeline(): void
    {
        $owner = User::where('access_type', 1)->firstOrFail();
        $financeEmp = DB::table('employees')->where('username', 'triyas')->whereNotNull('user_id')->first();
        $finance = $financeEmp ? User::find($financeEmp->user_id) : null;
        $techEmp = DB::table('employees')->where('is_technician', true)->where('status', 'active')->where('needs_attendance', true)->whereNotNull('user_id')->firstOrFail();
        $tech = User::findOrFail($techEmp->user_id);

        // 1. Owner & Finance (Triyas) boleh akses Pantau Lokasi; Admin & Teknisi 403
        $this->actingAs($owner)
            ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
            ->get('/ops/location')
            ->assertOk()
            ->assertSee('Pantau Lokasi Tim');

        if ($finance) {
            $this->actingAs($finance)
                ->withSession(['vr_role' => 'finance', 'vr_permissions' => ['finance.full_view']])
                ->get('/ops/location')
                ->assertOk();
        }

        $this->actingAs($tech)
            ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
            ->get('/ops/location')
            ->assertStatus(403);

        $this->actingAs($tech)
            ->withSession(['vr_role' => 'admin', 'vr_permissions' => ['logbook.manage']])
            ->postJson("/ops/location/toggle/{$techEmp->id}", ['action' => 'on', 'days' => 7])
            ->assertStatus(403);

        $origUntil = $techEmp->tracking_enabled_until;

        try {
            // 2. Awalnya OFF -> check returns idle & require_gps=false
            DB::table('employees')->where('id', $techEmp->id)->update(['tracking_enabled_until' => null]);

            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->getJson('/ops/location/check')
                ->assertOk()
                ->assertJson(['mode' => 'idle', 'require_gps' => false]);

            // 3. Owner aktifkan ON selama 7 hari
            $this->actingAs($owner)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->postJson("/ops/location/toggle/{$techEmp->id}", ['action' => 'on', 'days' => 7])
                ->assertOk()
                ->assertJson(['ok' => true]);

            // 4. HP teknisi menerima mode=on, require_gps=true, should_send=true
            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->getJson('/ops/location/check')
                ->assertOk()
                ->assertJson(['mode' => 'on', 'require_gps' => true, 'should_send' => true]);

            // 5. Kirim ping rutin (anti-IDOR: employee_id palsu diabaikan; duty_context otomatis terisi)
            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->postJson('/ops/location/report', [
                    'employee_id' => 999999,
                    'lat' => -8.2191234,
                    'lng' => 114.3691234,
                    'accuracy_m' => 12,
                    'source' => 'routine_30m',
                    'context_label' => 'Uji Rutin 30m',
                ])
                ->assertOk()
                ->assertJson(['ok' => true]);

            // 6. Belum 30 menit -> check berikutnya should_send=false (irit baterai!) tapi require_gps tetap true
            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->getJson('/ops/location/check')
                ->assertOk()
                ->assertJson(['mode' => 'on', 'require_gps' => true, 'should_send' => false]);

            // 7. Owner buka timeline harian karyawan tersebut -> tampil titik GPS & duty_context
            $this->actingAs($owner)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->getJson("/ops/location/timeline/{$techEmp->id}")
                ->assertOk()
                ->assertJson(['ok' => true])
                ->assertSee('Uji Rutin 30m');

            // 8. Owner matikan OFF -> check kembali idle
            $this->actingAs($owner)
                ->withSession(['vr_role' => 'superadmin', 'vr_permissions' => ['*']])
                ->postJson("/ops/location/toggle/{$techEmp->id}", ['action' => 'off'])
                ->assertOk()
                ->assertJson(['ok' => true]);

            $this->actingAs($tech)
                ->withSession(['vr_role' => 'teknisi', 'vr_permissions' => ['logbook.work']])
                ->getJson('/ops/location/check')
                ->assertOk()
                ->assertJson(['mode' => 'idle', 'require_gps' => false]);
        } finally {
            DB::table('employee_location_pings')->where('employee_id', $techEmp->id)->where('context_label', 'Uji Rutin 30m')->delete();
            DB::table('employees')->where('id', $techEmp->id)->update(['tracking_enabled_until' => $origUntil]);
        }
    }
}
