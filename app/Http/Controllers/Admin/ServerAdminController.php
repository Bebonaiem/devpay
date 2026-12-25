<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ServerInstance;
use App\Models\Setting;
use App\Services\ServerManager;
use Illuminate\Http\Request;

class ServerAdminController extends Controller
{
    public function index(ServerManager $servers)
    {
        return view('admin.servers.index', [
            'servers' => $servers->all(),
            'instancesBySlug' => ServerInstance::query()->orderBy('name')->get()->groupBy('extension'),
        ]);
    }

    public function edit(ServerManager $servers, string $slug)
    {
        $meta = $servers->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        // Load the driver config definition (fields) from config.json.
        $json = json_decode((string) file_get_contents($meta['dir'].'/config.json'), true);

        $values = [];

        foreach ($json['fields'] ?? [] as $field) {
            $values[$field['name']] = Setting::get("server.{$slug}.".$field['name']);
        }

        $result = $this->runConnectionTest($servers, $slug);
        $test = $result ? ($result['ok'] ? $result['message'] : 'Error: '.$result['message']) : null;

        return view('admin.servers.edit', [
            'meta' => $meta,
            'fields' => $json['fields'] ?? [],
            'values' => $values,
            'slug' => $slug,
            'test' => $test,
        ]);
    }

    public function update(Request $request, ServerManager $servers, string $slug)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $meta = $servers->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        $json = json_decode((string) file_get_contents($meta['dir'].'/config.json'), true);

        $rules = ['enabled' => ['nullable', 'boolean']];

        foreach ($json['fields'] ?? [] as $field) {
            $rules[$field['name']] = ['nullable', 'string', 'max:2000'];
        }

        $data = $request->validate($rules);

        Setting::set("server.{$slug}.enabled", $request->boolean('enabled') ? '1' : '0');

        foreach ($json['fields'] ?? [] as $field) {
            $name = $field['name'];

            if (($field['type'] ?? '') === 'password' && empty($data[$name])) {
                continue;
            }

            Setting::set("server.{$slug}.{$name}", $data[$name] ?? null);
        }

        Setting::flushCache();
        ActivityLog::record('server.updated', null, ['server' => $slug]);

        // "Save & test": stay on the configure page and surface the
        // connection result right away (the Live check aside shows the
        // same message on load).
        $response = redirect()->route('admin.servers.edit', $slug)->with('status', __('Server saved.'));

        $result = $this->runConnectionTest($servers, $slug);

        if ($result && ! $result['ok']) {
            $response->with('gateway_error', $result['message']);
        }

        ActivityLog::record('server.tested', null, ['server' => $slug, 'ok' => $result['ok'] ?? false]);

        return $response;
    }

    /**
     * Test the saved connection without changing any settings —
     * the same affordance gateways have (admin.gateways.test).
     */
    public function test(ServerManager $servers, string $slug)
    {
        $result = $this->runConnectionTest($servers, $slug);
        abort_if(! $result, 404);

        ActivityLog::record('server.tested', null, ['server' => $slug, 'ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'gateway_error', $result['message']);
    }

    // ---------- additional instances (same extension, own settings) ----------

    public function instanceCreate(ServerManager $servers, string $slug)
    {
        $meta = $this->findMeta($servers, $slug);

        return view('admin.servers.instance-form', [
            'meta' => $meta,
            'fields' => $this->fieldsOf($meta),
            'slug' => $slug,
            'instance' => new ServerInstance(['extension' => $slug, 'enabled' => true, 'settings' => []]),
            'values' => [],
        ]);
    }

    public function instanceStore(Request $request, ServerManager $servers, string $slug)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $meta = $this->findMeta($servers, $slug);
        $data = $request->validate($this->instanceRules($meta, $request, null));

        $instance = ServerInstance::query()->create([
            'extension' => $slug,
            'name' => $data['name'],
            'enabled' => $request->boolean('enabled'),
            'settings' => $this->collectSettings($meta, $data, []),
        ]);

        ActivityLog::record('server_instance.created', null, ['server' => $slug, 'instance' => $instance->id]);

        return redirect()->route('admin.servers.index')->with('status', __('Server instance created.'));
    }

    public function instanceEdit(ServerManager $servers, string $slug, int $instance)
    {
        $meta = $this->findMeta($servers, $slug);
        $row = $this->findInstance($slug, $instance);

        $result = $this->runConnectionTest($servers, $slug, $row->id);

        return view('admin.servers.instance-form', [
            'meta' => $meta,
            'fields' => $this->fieldsOf($meta),
            'slug' => $slug,
            'instance' => $row,
            'values' => $row->settings ?? [],
            'test' => $result ? ($result['ok'] ? $result['message'] : 'Error: '.$result['message']) : null,
        ]);
    }

    public function instanceUpdate(Request $request, ServerManager $servers, string $slug, int $instance)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $meta = $this->findMeta($servers, $slug);
        $row = $this->findInstance($slug, $instance);
        $data = $request->validate($this->instanceRules($meta, $request, $row));

        $row->update([
            'name' => $data['name'],
            'enabled' => $request->boolean('enabled'),
            'settings' => $this->collectSettings($meta, $data, $row->settings ?? []),
        ]);

        ActivityLog::record('server_instance.updated', null, ['server' => $slug, 'instance' => $row->id]);

        $response = redirect()->route('admin.servers.instances.edit', [$slug, $row->id])->with('status', __('Server instance saved.'));

        $result = $this->runConnectionTest($servers, $slug, $row->id);

        if ($result && ! $result['ok']) {
            $response->with('gateway_error', $result['message']);
        }

        return $response;
    }

    public function instanceDestroy(ServerManager $servers, string $slug, int $instance)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $this->findMeta($servers, $slug);
        $this->findInstance($slug, $instance)->delete();

        ActivityLog::record('server_instance.deleted', null, ['server' => $slug, 'instance' => $instance]);

        return redirect()->route('admin.servers.index')->with('status', __('Server instance deleted.'));
    }

    public function instanceTest(ServerManager $servers, string $slug, int $instance)
    {
        $result = $this->runConnectionTest($servers, $slug, $instance);
        abort_if(! $result, 404);

        ActivityLog::record('server.tested', null, ['server' => $slug, 'instance' => $instance, 'ok' => $result['ok']]);

        return back()->with($result['ok'] ? 'status' : 'gateway_error', $result['message']);
    }

    /** @return array<string, mixed> */
    protected function findMeta(ServerManager $servers, string $slug): array
    {
        $meta = $servers->all()->firstWhere('slug', $slug);
        abort_if(! $meta, 404);

        return $meta;
    }

    /** @return array<int, array<string, mixed>> */
    protected function fieldsOf(array $meta): array
    {
        $json = json_decode((string) file_get_contents($meta['dir'].'/config.json'), true);

        return $json['fields'] ?? [];
    }

    protected function findInstance(string $slug, int $instance): ServerInstance
    {
        $row = ServerInstance::query()->where('extension', $slug)->find($instance);
        abort_if(! $row, 404);

        return $row;
    }

    /** @return array<string, mixed> */
    protected function instanceRules(array $meta, Request $request, ?ServerInstance $existing): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'enabled' => ['nullable', 'boolean'],
        ];

        foreach ($this->fieldsOf($meta) as $field) {
            $name = $field['name'];
            $rule = [$field['type'] === 'url' ? 'url' : 'string', 'nullable', 'string', 'max:2000'];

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

        foreach ($this->fieldsOf($meta) as $field) {
            $name = $field['name'];

            if (($field['type'] ?? '') === 'password' && empty($data[$name])) {
                continue;
            }

            $settings[$name] = $data[$name] ?? null;
        }

        return $settings;
    }

    /** @return array{ok: bool, message: string}|null */
    protected function runConnectionTest(ServerManager $servers, string $slug, ?int $instanceId = null): ?array
    {
        $driver = $servers->find($slug, false, $instanceId);

        if (! $driver || ! method_exists($driver, 'testConnection')) {
            return null;
        }

        try {
            return $driver->testConnection();
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
