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

        $test = null;

        try {
            $result = $servers->find($slug)?->testConnection();
            $test = $result ? ($result['ok'] ? $result['message'] : 'Error: '.$result['message']) : null;
        } catch (\Throwable $e) {
            $test = 'Error: '.$e->getMessage();
        }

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

        return redirect()->route('admin.servers.index')->with('status', __('Server saved.'));
    }
}
