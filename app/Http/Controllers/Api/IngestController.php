<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IngestRequest;
use App\Services\ReadingIngester;
use Illuminate\Http\JsonResponse;

/** POST /api/v1/readings: one batch from the ESP32 logger. */
class IngestController extends Controller
{
    public function __invoke(IngestRequest $request, ReadingIngester $ingester): JsonResponse
    {
        return response()->json($ingester->ingest($request->all()), 201);
    }
}
