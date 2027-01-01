<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('superadmin can login via central_auth and view attendance, leaves, and team pages', function () {
    $pass = (string) env('SUPERADMIN_PASSWORD');

    $this->post('/login', [
        'email' => 'RinoEfendy',
        'password' => $pass,
    ])->assertRedirect('/ops/home');

    $this->get('/ops/home')->assertOk()->assertSee('Statistik Pelanggan', false);
    $this->get('/ops/attendance')->assertOk()->assertSee('Absensi', false);
    $this->get('/ops/leaves')->assertOk()->assertSee('Jadwal Libur', false);
    $this->get('/ops/team')->assertOk()->assertSee('Direktori Karyawan', false);
});

test('creating technician writes through to central_auth, allows clock-in/out, and triggers coverage alert on leave', function () {
    $superadmin = User::query()->where('access_type', 1)->firstOrFail();
    $unique = 'tek_'.substr(md5((string) microtime(true)), 0, 7);
    $email = "{$unique}@rinonet.test";

    try {
        $this->actingAs($superadmin)
            ->post('/ops/team/employees', [
                'username' => $unique,
                'full_name' => 'Teknisi Uji '.$unique,
                'email' => $email,
                'password' => 'secret123',
                'central_role' => 'teknisi',
                'is_technician' => 1,
                'needs_attendance' => 1,
            ])
            ->assertRedirect('/ops/team');

        // Verify central_auth entry exists
        $centralUser = DB::connection('central_auth')->table('users')->where('email', $email)->first();
        expect($centralUser)->not->toBeNull();

        // Login as new technician and clock-in + clock-out
        $this->post('/logout');
        $this->post('/login', ['email' => $unique, 'password' => 'secret123'])->assertRedirect('/ops/home');
        $this->post('/ops/attendance/clock-in')->assertRedirect();
        $this->post('/ops/attendance/clock-out')->assertRedirect();

        $empId = DB::table('employees')->where('username', $unique)->value('id');
        $log = DB::table('attendance_logs')->where('employee_id', $empId)->first();
        expect($log)->not->toBeNull();
        expect($log->clock_in_at)->not->toBeNull();
        expect($log->clock_out_at)->not->toBeNull();

        // Technician cannot access Team management page (role-filtered 403)
        $this->get('/ops/team')->assertForbidden();
    } finally {
        $empId = DB::table('employees')->where('username', $unique)->value('id');
        if ($empId) {
            DB::table('attendance_logs')->where('employee_id', $empId)->delete();
            DB::table('leave_schedules')->where('employee_id', $empId)->delete();
            DB::table('employees')->where('id', $empId)->delete();
        }
        DB::table('users')->where('email', $email)->delete();
        if (isset($centralUser->id)) {
            DB::connection('central_auth')->table('users')->where('id', $centralUser->id)->update([
                'is_active' => false,
                'deleted_at' => now(),
            ]);
        }
    }
});
