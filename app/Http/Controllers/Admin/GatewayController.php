<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\GatewayManager;
use Illuminate\Http\Request;

class GatewayController extends Controller
{
    public function index(GatewayManager $gateways)
    {
        return view('admin.gateways.index', ['gateways' => $gateways->all()]);
    }

    public function edit(GatewayManager $gateways, string $slug)
    {
        $meta = $gateways->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        $values = [];

        foreach ($meta['fields'] as $field) {
            $values[$field['name']] = Setting::get("gateway.{$slug}.".$field['name']);
        }

        $extra = null;
        $driver = $gateways->find($slug);

        if ($driver && method_exists($driver, 'webhookStatus')) {
            $extra = [
                'webhook_url' => $driver::webhookUrl(),
                'events' => $driver::requiredEvents(),
                'status' => $driver->webhookStatus(),
            ];
        }

        return view('admin.gateways.edit', compact('meta', 'values', 'slug', 'extra'));
    }

    public function update(Request $request, GatewayManager $gateways, string $slug)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $meta = $gateways->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        $rules = ['enabled' => ['nullable', 'boolean']];

        foreach ($meta['fields'] as $field) {
            $rule = [$field['type'] === 'url' ? 'url' : 'string', 'nullable', 'max:2000'];

            if (! empty($field['required']) && $request->boolean('enabled')) {
                // A blank password field means "keep the stored secret" —
                // only require it when nothing is stored yet (first setup).
                $keepingStored = ($field['type'] ?? '') === 'password'
                    && empty($request->input($field['name']))
                    && ! empty(Setting::get("gateway.{$slug}.".$field['name']));

                if (! $keepingStored) {
                    $rule[] = 'required';
                }
            }

            $rules[$field['name']] = $rule;
        }

        $data = $request->validate($rules);

        Setting::set("gateway.{$slug}.enabled", $request->boolean('enabled') ? '1' : '0');

        foreach ($meta['fields'] as $field) {
            $name = $field['name'];

            // Keep the old secret when the password field is left blank.
            if (($field['type'] ?? '') === 'password' && empty($data[$name])) {
                continue;
            }

            Setting::set("gateway.{$slug}.{$name}", $data[$name] ?? null);
        }

        Setting::flushCache();
        ActivityLog::record('gateway.updated', null, ['gateway' => $slug]);

        return redirect()->route('admin.gateways.index')->with('status', __('Gateway saved.'));
    }

    /**
     * Optional gateway actions (e.g. Stripe's test-connection / auto-webhook).
     * Gateways expose them by simply defining the method — no core changes.
     */
    public function test(GatewayManager $gateways, string $slug)
    {
        $driver = $gateways->find($slug);
        abort_if(! $driver || ! method_exists($driver, 'testConnection'), 404);

        $result = $driver->testConnection();
        ActivityLog::record('gateway.tested', null, ['gateway' => $slug, 'ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'gateway_error', $result['message']);
    }

    public function autoWebhook(GatewayManager $gateways, string $slug)
    {
        $driver = $gateways->find($slug);
        abort_if(! $driver || ! method_exists($driver, 'autoConfigureWebhook'), 404);

        $result = $driver->autoConfigureWebhook();
        ActivityLog::record('gateway.webhook_auto', null, ['gateway' => $slug, 'ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'gateway_error', $result['message']);
    }
}
