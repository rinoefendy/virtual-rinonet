<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Usecase\Ops\LocationMonitorUsecase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LocationController extends Controller
{
    public function __construct(private readonly LocationMonitorUsecase $monitor) {}

    public function index()
    {
        abort_unless(LocationMonitorUsecase::canMonitor(), 403);

        return view('ops.location', [
            'dashboard' => $this->monitor->getMonitorDashboard(),
        ]);
    }

    public function feed()
    {
        abort_unless(LocationMonitorUsecase::canMonitor(), 403);

        return response()->json($this->monitor->getMonitorDashboard());
    }

    public function toggle(Request $request, int $employeeId)
    {
        abort_unless(LocationMonitorUsecase::canMonitor(), 403);

        $data = $request->validate([
            'action' => ['required', 'in:on,off'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $res = $this->monitor->toggleTracking($employeeId, $data['action'], $data['days'] ?? null, (int) Auth::id());

        if ($request->expectsJson()) {
            return response()->json($res, $res['ok'] ? 200 : 422);
        }

        return back()->with($res['ok'] ? 'success' : 'error', $res['message']);
    }

    public function timeline(Request $request, int $employeeId)
    {
        abort_unless(LocationMonitorUsecase::canMonitor(), 403);

        $date = $request->query('date');
        $res = $this->monitor->getEmployeeTimeline($employeeId, is_string($date) ? $date : null);

        return response()->json($res, $res['ok'] ? 200 : 404);
    }

    public function check()
    {
        return response()->json($this->monitor->checkMyTrackingMode((int) Auth::id()));
    }

    public function report(Request $request)
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'integer', 'min:0', 'max:50000'],
            'source' => ['nullable', 'in:action_stamp,routine_30m'],
            'context_label' => ['nullable', 'string', 'max:120'],
        ]);

        $res = $this->monitor->recordPing(
            (int) Auth::id(),
            (float) $data['lat'],
            (float) $data['lng'],
            isset($data['accuracy_m']) ? (int) $data['accuracy_m'] : null,
            (string) ($data['source'] ?? 'routine_30m'),
            $data['context_label'] ?? null
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }
}
