<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\ServiceMember;
use App\Models\User;
use Illuminate\Http\Request;

class ServiceMemberController extends Controller
{
    public function store(Request $request, Service $service)
    {
        abort_unless($service->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'exists:users,email'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:'.implode(',', ServiceMember::PERMISSIONS)],
        ]);

        $target = User::query()->where('email', strtolower(trim($data['email'])))->firstOrFail();

        if ($target->id === $service->user_id) {
            return back()->withErrors(['member' => __('You already own this service.')]);
        }

        $permissions = array_values(array_unique(array_merge(['view'], $data['permissions'] ?? [])));

        ServiceMember::query()->updateOrCreate(
            ['service_id' => $service->id, 'user_id' => $target->id],
            ['permissions' => $permissions]
        );

        return back()->with('status', __('Team member saved.'));
    }

    public function destroy(Request $request, Service $service, ServiceMember $member)
    {
        abort_unless($service->user_id === $request->user()->id, 403);
        abort_unless($member->service_id === $service->id, 404);

        $member->delete();

        return back()->with('status', __('Team member removed.'));
    }
}
