<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /api/v1/devices/{name}/alerts?active=1&limit=50 — newest first. */
class AlertController extends Controller
{
    public function __invoke(Request $request, Device $device): JsonResponse
    {
        $data = $request->validate([
            'active' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'between:1,500'],
        ]);
        $query = $device->alerts()->shown()->orderByDesc('started_at')->limit($data['limit'] ?? 50);
        if ($request->boolean('active')) {
            $query->whereNull('ended_at');
        }

        return response()->json(['alerts' => $query->get()]);
    }
}
