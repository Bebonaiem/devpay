<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CustomProperty;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomFieldController extends Controller
{
    public function index()
    {
        $fields = CustomProperty::query()->where('target', 'product')->orderBy('sort')->orderBy('label')->get();

        return view('admin.custom-fields.index', compact('fields'));
    }

    public function create()
    {
        return view('admin.custom-fields.form', [
            'field' => new CustomProperty(['target' => 'product', 'type' => 'text', 'sort' => 0, 'active' => true]),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $data = $this->validated($request);
        $field = CustomProperty::query()->create($data);

        ActivityLog::record('custom_field.created', $field);

        return redirect()->route('admin.custom-fields.index')->with('status', __('Custom field saved.'));
    }

    public function edit(CustomProperty $customField)
    {
        return view('admin.custom-fields.form', ['field' => $customField]);
    }

    public function update(Request $request, CustomProperty $customField)
    {
        abort_unless($request->user()->hasRole('admin'), 403);

        $customField->update($this->validated($request, $customField));

        ActivityLog::record('custom_field.updated', $customField);

        return redirect()->route('admin.custom-fields.index')->with('status', __('Custom field saved.'));
    }

    public function destroy(CustomProperty $customField)
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $customField->delete();
        ActivityLog::record('custom_field.deleted', $customField);

        return redirect()->route('admin.custom-fields.index')->with('status', __('Custom field deleted.'));
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, ?CustomProperty $existing = null): array
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100', 'alpha_dash',
                Rule::unique('custom_properties', 'name')
                    ->where('target', 'product')
                    ->ignore($existing?->id),
            ],
            'label' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:text,number,select,checkbox,textarea'],
            'options_text' => ['nullable', 'string', 'max:4000'],
            'required' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0'],
        ]);

        $options = null;

        if (($data['type'] ?? null) === 'select') {
            $options = array_values(array_filter(array_map(
                fn ($line) => trim((string) $line),
                explode("\n", (string) ($data['options_text'] ?? ''))
            ), fn ($line) => $line !== ''));
        }

        return [
            'target' => 'product',
            'name' => $data['name'],
            'label' => $data['label'],
            'type' => $data['type'],
            'options' => $options,
            'required' => $request->boolean('required'),
            'active' => $existing ? $request->boolean('active') : ($request->has('active') ? $request->boolean('active') : true),
            'sort' => (int) ($data['sort'] ?? 0),
        ];
    }
}
