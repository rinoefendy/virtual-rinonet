<?php

namespace App\Providers;

use App\Usecase\Ops\CentralAuthUsecase;
use App\Usecase\Ops\LogbookUsecase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        if (! app()->runningInConsole()) {
            $host = request()->getHost();
            $isHttpsProxy = request()->header('X-Forwarded-Proto') === 'https'
                || str_contains((string) request()->header('CF-Visitor'), 'https')
                || ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true);

            if ($isHttpsProxy) {
                URL::forceScheme('https');
            }
        }

        // Data ringan untuk tombol & dialog "+ Tugas" global di header (khusus Admin/Owner)
        View::composer('ops.layout', function ($view) {
            if (! auth()->check() || ! CentralAuthUsecase::can('logbook.manage')) {
                return;
            }
            $view->with('globalTaskAreas', DB::table('areas')->where('is_active', true)->orderBy('name')->get(['id', 'name'])->all());
            $view->with('globalSubTypeGroups', LogbookUsecase::SUB_TYPE_GROUPS);
        });
    }
}
