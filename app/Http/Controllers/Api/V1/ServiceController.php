<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Services\Pterodactyl\PterodactylClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ServiceController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->tokenCan('services:read'), 403);

        return ServiceResource::collection(
            $request->user()->services()->with('product')->latest()->paginate(20)
        );
    }

    public function show(Request $request, Service $service)
    {
        abort_unless($request->user()->tokenCan('services:read'), 403);
        abort_unless($service->user_id === $request->user()->id, 403);

        return new ServiceResource($service->load('product'));
    }

    public function reinstall(Request $request, Service $service)
    {
        abort_unless($request->user()->tokenCan('services:reinstall'), 403);
        abort_unless($service->user_id === $request->user()->id && $service->ptero_server_id, 403);

        try {
            (new PterodactylClient)->reinstall((int) $service->ptero_server_id);
        } catch (\Throwable $e) {
            Log::warning('API reinstall failed', ['service' => $service->id, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Reinstall failed. Please try again later.'], 422);
        }

        return response()->json(['ok' => true]);
    }
}
