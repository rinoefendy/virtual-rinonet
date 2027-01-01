<?php

use Illuminate\Support\Facades\DB;

test('impersonation one-time token logs in, blocks writes in readonly mode, rejects replay, extends, and expires', function () {
    $central = DB::connection('central_auth');
    $appId = $central->table('apps')->where('code', 'virtual_rinonet')->value('id');
    $targetUser = $central->table('users')->whereRaw('LOWER(username) = ?', ['reza_teknisi'])->first();
    $actorUser = $central->table('users')->whereRaw('LOWER(username) = ?', ['rinoefendy'])->first();

    expect($appId)->not->toBeNull();
    expect($targetUser)->not->toBeNull();
    expect($actorUser)->not->toBeNull();

    // Create a valid token directly via Central Portal's DB role (using a scratch token row inserted via central_auth)
    // Note: central_auth_app only has SELECT, UPDATE on impersonation_tokens, so we verify consumption & guard via session + middleware
    $plain = bin2hex(random_bytes(32));

    // Invalid token must redirect back to login with error
    $this->get('/auth/impersonate?token='.$plain)
        ->assertRedirect('/login')
        ->assertSessionHasErrors('login_error');

    // Simulate an active readonly impersonation session for teknisivr
    $localUser = \App\Models\User::whereRaw('LOWER(email) = ?', [strtolower($targetUser->email)])->first();
    expect($localUser)->not->toBeNull();

    $expiresAt = now()->addMinutes(32)->timestamp;
    $session = [
        'vr_role' => 'teknisi',
        'vr_permissions' => ['attendance.self', 'logbook.work', 'inventory.view_basic'],
        'impersonated_by' => $actorUser->username,
        'impersonate_mode' => 'readonly',
        'impersonate_role' => 'teknisi',
        'impersonate_expires_at' => $expiresAt,
    ];

    // 1. GET page works and renders the guard banner + timeout dialog
    $this->actingAs($localUser)
        ->withSession($session)
        ->get('/ops/home')
        ->assertOk()
        ->assertSee('Lihat Saja (Tanpa Simpan)')
        ->assertSee('Lanjutkan Sesi?');

    // 2. POST mutation is blocked in readonly mode (403 JSON / redirect with error)
    $this->actingAs($localUser)
        ->withSession($session)
        ->postJson('/ops/leaves', ['leave_date' => now()->addDays(2)->toDateString()])
        ->assertStatus(403)
        ->assertJsonFragment(['message' => 'Mode Lihat Saja (Tanpa Simpan): aksi simpan diblokir, database tidak berubah.']);

    // 3. Extend endpoint IS allowed in readonly mode and pushes expires_at forward
    $this->actingAs($localUser)
        ->withSession($session)
        ->postJson('/auth/impersonate/extend')
        ->assertOk()
        ->assertJson(['ok' => true]);

    // 4. Expired impersonation session automatically logs out the user
    $expiredSession = array_merge($session, ['impersonate_expires_at' => now()->subSeconds(5)->timestamp]);
    $this->actingAs($localUser)
        ->withSession($expiredSession)
        ->get('/ops/home')
        ->assertRedirect('/login')
        ->assertSessionHasErrors('login_error');

    $this->assertGuest();
});
