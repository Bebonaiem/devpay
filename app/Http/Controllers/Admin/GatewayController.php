<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\GatewayInstance;
use App\Models\Setting;
use App\Services\GatewayManager;
use Illuminate\Http\Request;

class GatewayController extends Controller
{
    public function index(GatewayManager $gateways)
    {
        return view('admin.gateways.index', [
            'gateways' => $gateways->all(),
            'instancesBySlug' => GatewayInstance::query()->orderBy('name')->get()->groupBy('extension'),
        ]);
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

    // ---------- additional instances (same extension, own settings) ----------

    public function instanceCreate(GatewayManager $gateways, string $slug)
    {
        $meta = $gateways->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        return view('admin.gateways.instance-form', [
            'meta' => $meta,
            'slug' => $slug,
            'instance' => new GatewayInstance(['extension' => $slug, 'enabled' => true, 'settings' => []]),
            'values' => [],
        ]);
    }

    public function instanceStore(Request $request, GatewayManager $gateways, string $slug)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $meta = $gateways->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        $data = $request->validate($this->instanceRules($meta, $request, true));

        $instance = GatewayInstance::query()->create([
            'extension' => $slug,
            'name' => $data['name'],
            'enabled' => $request->boolean('enabled'),
            'settings' => $this->collectSettings($meta, $data, []),
        ]);

        ActivityLog::record('gateway_instance.created', null, ['gateway' => $slug, 'instance' => $instance->id]);

        return redirect()->route('admin.gateways.index')->with('status', __('Gateway instance created.'));
    }

    public function instanceEdit(GatewayManager $gateways, string $slug, int $instance)
    {
        $meta = $gateways->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        $row = $this->findInstance($slug, $instance);

        $extra = null;
        $driver = $gateways->find($slug, false, $row->id);

        if ($driver && method_exists($driver, 'webhookStatus')) {
            $extra = [
                'webhook_url' => $driver::webhookUrl($row->id),
                'events' => $driver::requiredEvents(),
                'status' => $driver->webhookStatus(),
            ];
        }

        return view('admin.gateways.instance-form', [
            'meta' => $meta,
            'slug' => $slug,
            'instance' => $row,
            'values' => $row->settings ?? [],
            'extra' => $extra,
        ]);
    }

    public function instanceUpdate(Request $request, GatewayManager $gateways, string $slug, int $instance)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $meta = $gateways->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        $row = $this->findInstance($slug, $instance);
        $data = $request->validate($this->instanceRules($meta, $request, false, $row));

        $row->update([
            'name' => $data['name'],
            'enabled' => $request->boolean('enabled'),
            'settings' => $this->collectSettings($meta, $data, $row->settings ?? []),
        ]);

        ActivityLog::record('gateway_instance.updated', null, ['gateway' => $slug, 'instance' => $row->id]);

        return redirect()->route('admin.gateways.index')->with('status', __('Gateway instance saved.'));
    }

    public function instanceDestroy(GatewayManager $gateways, string $slug, int $instance)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $gateways->all()->firstWhere('slug', $slug) ?: abort(404);
        $row = $this->findInstance($slug, $instance);
        $row->delete();

        ActivityLog::record('gateway_instance.deleted', null, ['gateway' => $slug, 'instance' => $instance]);

        return redirect()->route('admin.gateways.index')->with('status', __('Gateway instance deleted.'));
    }

    public function instanceTest(GatewayManager $gateways, string $slug, int $instance)
    {
        $driver = $gateways->find($slug, false, $instance);
        abort_if(! $driver || ! method_exists($driver, 'testConnection'), 404);

        $result = $driver->testConnection();
        ActivityLog::record('gateway.tested', null, ['gateway' => $slug, 'instance' => $instance, 'ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'gateway_error', $result['message']);
    }

    public function instanceAutoWebhook(GatewayManager $gateways, string $slug, int $instance)
    {
        $driver = $gateways->find($slug, false, $instance);
        abort_if(! $driver || ! method_exists($driver, 'autoConfigureWebhook'), 404);

        $result = $driver->autoConfigureWebhook();
        ActivityLog::record('gateway.webhook_auto', null, ['gateway' => $slug, 'instance' => $instance, 'ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'gateway_error', $result['message']);
    }

    protected function findInstance(string $slug, int $instance): GatewayInstance
    {
        $row = GatewayInstance::query()->where('extension', $slug)->find($instance);
        abort_if(! $row, 404);

        return $row;
    }

    /** @return array<string, mixed> */
    protected function instanceRules(array $meta, Request $request, bool $creating, ?GatewayInstance $existing = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'enabled' => ['nullable', 'boolean'],
        ];

        foreach ($meta['fields'] ?? [] as $field) {
            $name = $field['name'];
            $rule = [$field['type'] === 'url' ? 'url' : 'string', 'nullable', 'max:4000'];

            if (($field['type'] ?? '') === 'select' && ! empty($field['options'])) {
                $rule[] = 'in:'.implode(',', array_keys($field['options']));
            }

            if (! empty($field['required']) && $request->boolean('enabled')) {
                $keepingStored = ($field['type'] ?? '') === 'password'
                    && empty($request->input($name))
                    && ! empty($existing?->settings[$name] ?? null);

                if (! $keepingStored) {
                    $rule[] = 'required';
                }
            }

            $rules[$name] = $rule;
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    protected function collectSettings(array $meta, array $data, array $current): array
    {
        $settings = $current;

        foreach ($meta['fields'] ?? [] as $field) {
            $name = $field['name'];

            if (($field['type'] ?? '') === 'password' && empty($data[$name])) {
                continue;
            }

            $settings[$name] = $data[$name] ?? null;
        }

        return $settings;
    }
}
