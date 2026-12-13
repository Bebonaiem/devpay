<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceResource;
use App\Models\OAuthClient;
use App\Models\Service;
use App\Models\User;
use App\Services\Pterodactyl\PterodactylClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ServiceController extends Controller
{
    /** The human whose data is being acted on (client tokens act for their owner). */
    protected function actingUser(Request $request): User
    {
        $actor = $request->user();

        return $actor instanceof OAuthClient ? $actor->user : $actor;
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->tokenCan('services:read'), 403);

        return ServiceResource::collection(
            $this->actingUser($request)->services()->with('product')->latest()->paginate(20)
        );
    }

    public function show(Request $request, Service $service)
    {
        abort_unless($request->user()->tokenCan('services:read'), 403);
        abort_unless($service->user_id === $this->actingUser($request)->id, 403);

        return new ServiceResource($service->load('product'));
    }

    public function reinstall(Request $request, Service $service)
    {
        abort_unless($request->user()->tokenCan('services:reinstall'), 403);
        abort_unless($service->user_id === $this->actingUser($request)->id && $service->ptero_server_id, 403);

        try {
            (new PterodactylClient)->reinstall((int) $service->ptero_server_id);
        } catch (\Throwable $e) {
            Log::warning('API reinstall failed', ['service' => $service->id, 'error' => $e->getMessage()]);

            return response()->json(['message' => 'Reinstall failed. Please try again later.'], 422);
        }

        return response()->json(['ok' => true]);
    }
}
