<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\ServerManager;
use Illuminate\Http\Request;

class ServerAdminController extends Controller
{
    public function index(ServerManager $servers)
    {
        return view('admin.servers.index', ['servers' => $servers->all()]);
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

    /** @return array{ok: bool, message: string}|null */
    protected function runConnectionTest(ServerManager $servers, string $slug): ?array
    {
        $driver = $servers->find($slug);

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
