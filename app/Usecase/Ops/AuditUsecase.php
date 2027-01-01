<?php

namespace App\Usecase\Ops;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuditUsecase
{
    public function record(string $action, string $targetType, string $targetLabel, array $details = []): void
    {
        $user = Auth::user();
        DB::table('audit_logs')->insert([
            'actor_user_id' => $user?->id,
            'actor_name' => $user ? $user->name : 'system',
            'action' => $action,
            'target_type' => $targetType,
            'target_label' => $targetLabel,
            'details' => $details !== [] ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'created_at' => now(),
        ]);
    }

    public function recent(int $limit = 40): array
    {
        return DB::table('audit_logs')->orderByDesc('id')->limit($limit)->get()->all();
    }
}
