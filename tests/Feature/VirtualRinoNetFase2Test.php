<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

test('logbook enforces Maps & WA for INSTALASI, tracks 3-timestamp durations, multi-technician PIC+tag, and customer history', function () {
    $superadmin = User::query()->where('access_type', 1)->firstOrFail();
    $customer = 'Pelanggan Uji '.substr(md5((string) microtime(true)), 0, 6);
    $empId = DB::table('employees')->where('user_id', $superadmin->id)->value('id');

    try {
        // 1. INSTALASI without Maps/WA must fail validation
        $this->actingAs($superadmin)
            ->post('/ops/logbook', [
                'job_type' => 'INSTALASI',
                'customer_name' => $customer,
            ])
            ->assertSessionHasErrors(['gmaps_url', 'whatsapp']);

        // 2. INSTALASI with Maps & WA succeeds
        $this->actingAs($superadmin)
            ->post('/ops/logbook', [
                'job_type' => 'INSTALASI',
                'customer_name' => $customer,
                'gmaps_url' => 'https://maps.app.goo.gl/test123',
                'whatsapp' => '081234567890',
                'notes' => 'Pasang baru paket 20Mbps',
                'technician_ids' => [$empId],
            ])
            ->assertRedirect('/ops/logbook');

        $log = DB::table('work_logs')->where('customer_name', $customer)->first();
        expect($log)->not->toBeNull();
        expect($log->status)->toBe('open');

        // 3. Technician arrives on site -> in_progress + response_minutes recorded
        $this->actingAs($superadmin)
            ->post("/ops/logbook/{$log->id}/arrive")
            ->assertRedirect();

        $logArrived = DB::table('work_logs')->where('id', $log->id)->first();
        expect($logArrived->status)->toBe('in_progress');
        expect($logArrived->arrived_at)->not->toBeNull();
        expect($logArrived->response_minutes)->not->toBeNull();

        // 4. Complete with notes & tagged technicians -> completed + execution & total minutes
        $this->actingAs($superadmin)
            ->post("/ops/logbook/{$log->id}/complete", [
                'technician_ids' => [$empId],
                'completion_notes' => 'Instalasi selesai, redaman -19 dBm.',
            ])
            ->assertRedirect();

        $logDone = DB::table('work_logs')->where('id', $log->id)->first();
        expect($logDone->status)->toBe('completed');
        expect($logDone->execution_minutes)->not->toBeNull();
        expect($logDone->total_minutes)->not->toBeNull();

        // 5. Self-initiated AMBIL_MODEM by field technician
        $this->actingAs($superadmin)
            ->post('/ops/logbook', [
                'self_pickup' => 1,
                'job_type' => 'AMBIL_MODEM',
                'customer_name' => $customer,
                'notes' => 'Tarik modem ZTE lengkap adaptor',
            ])
            ->assertRedirect('/ops/logbook');

        $pickup = DB::table('work_logs')
            ->where('customer_name', $customer)
            ->where('job_type', 'AMBIL_MODEM')
            ->first();
        expect($pickup)->not->toBeNull();
        expect((bool) $pickup->is_self_initiated)->toBeTrue();
        expect($pickup->status)->toBe('in_progress');

        // 6. Customer history endpoint returns both jobs with team info
        $this->actingAs($superadmin)
            ->getJson('/ops/logbook/customer-history?name='.urlencode($customer))
            ->assertOk()
            ->assertJsonCount(2, 'history');
    } finally {
        $ids = DB::table('work_logs')->where('customer_name', $customer)->pluck('id')->all();
        if ($ids !== []) {
            DB::table('work_log_technicians')->whereIn('work_log_id', $ids)->delete();
            DB::table('work_logs')->whereIn('id', $ids)->delete();
        }
        DB::table('audit_logs')->where('target_label', 'like', "%{$customer}%")->delete();
    }
});

test('4-role RBAC & hybrid self-service leave: 1/week auto-approved, >1/week pending for triyas finance', function () {
    $tekEmpId = DB::table('employees')->where('username', 'reza_teknisi')->value('id');
    expect($tekEmpId)->not->toBeNull();

    // Pick Monday & Tuesday of next week so H-1 cancel & week rules are deterministic
    $mon = now('Asia/Jakarta')->next(\Carbon\Carbon::MONDAY)->toDateString();
    $tue = \Carbon\Carbon::parse($mon)->addDay()->toDateString();

    try {
        // 1. Teknisi login -> blocked from creating INSTALASI dispatch (403)
        $this->post('/login', ['email' => 'reza_teknisi', 'password' => '12312345'])->assertRedirect('/ops/home');
        $this->post('/ops/logbook', [
            'job_type' => 'INSTALASI',
            'customer_name' => 'Blocked Dispatch Test',
            'gmaps_url' => 'https://maps.google.com/?q=1,1',
            'whatsapp' => '08123456789',
        ])->assertForbidden();

        // 2. Teknisi picks 1st leave in a week -> auto approved
        $this->post('/ops/leaves', ['leave_date' => $mon, 'type' => 'libur'])->assertRedirect();
        $first = DB::table('leave_schedules')->where('employee_id', $tekEmpId)->where('leave_date', $mon)->first();
        expect($first?->status)->toBe('approved');

        // 3. Teknisi picks 2nd leave in SAME week -> pending (needs Owner/Finance approval)
        $this->post('/ops/leaves', ['leave_date' => $tue, 'type' => 'libur'])->assertRedirect();
        $second = DB::table('leave_schedules')->where('employee_id', $tekEmpId)->where('leave_date', $tue)->first();
        expect($second?->status)->toBe('pending');

        // 4. Triyas (finance) logs in, sees full logbook, and approves the 2nd leave
        $this->post('/logout');
        $this->post('/login', ['email' => 'triyas', 'password' => '12312345'])->assertRedirect('/ops/home');
        $this->get('/ops/logbook')->assertOk();
        $this->post("/ops/leaves/{$second->id}/status", ['status' => 'approved'])->assertRedirect();

        $approved = DB::table('leave_schedules')->where('id', $second->id)->value('status');
        expect($approved)->toBe('approved');
    } finally {
        DB::table('leave_schedules')->where('employee_id', $tekEmpId)->whereIn('leave_date', [$mon, $tue])->delete();
        DB::table('audit_logs')->where('target_label', 'like', "%{$mon}%")->orWhere('target_label', 'like', "%{$tue}%")->delete();
    }
});
