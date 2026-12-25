<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AnnouncementController extends Controller
{
    public function index()
    {
        $announcements = Announcement::query()->withCount('dismissedBy')->latest()->paginate(20);

        return view('admin.announcements.index', compact('announcements'));
    }

    public function create()
    {
        return view('admin.announcements.form', [
            'announcement' => new Announcement,
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $trans = $this->normalizeTrans($request);
        $data['title'] = $trans['title'];
        $data['body'] = $trans['body'];

        Announcement::query()->create($data);

        return redirect()->route('admin.announcements.index')->with('status', __('Announcement created.'));
    }

    public function edit(Announcement $announcement)
    {
        return view('admin.announcements.form', [
            'announcement' => $announcement,
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
        ]);
    }

    public function update(Request $request, Announcement $announcement)
    {
        $data = $this->validated($request);
        $trans = $this->normalizeTrans($request);

        // Keep content of locales that are currently disabled (not submitted).
        $disabled = array_flip(Locales::codes());
        $trans['title'] += array_diff_key((array) ($announcement->title ?? []), $disabled);
        $trans['body'] += array_diff_key((array) ($announcement->body ?? []), $disabled);
        $data['title'] = $trans['title'];
        $data['body'] = $trans['body'];

        $announcement->update($data);

        return redirect()->route('admin.announcements.index')->with('status', __('Announcement updated.'));
    }

    public function destroy(Announcement $announcement)
    {
        $announcement->delete();

        return redirect()->route('admin.announcements.index');
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.title' => ['nullable', 'string', 'max:255'],
            'trans.*.body' => ['nullable', 'string'],
            'type' => ['required', 'in:info,warning,danger'],
            'audience' => ['nullable', 'in:all,clients,staff'],
            'active' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
        ]);

        unset($data['trans']);

        $data['audience'] ??= 'all';
        $data['active'] = $request->boolean('active');

        return $data;
    }

    /** @return array{title: array, body: array} */
    protected function normalizeTrans(Request $request): array
    {
        $default = Locales::defaultContentLocale();
        $allowed = Locales::codes();
        $out = ['title' => [], 'body' => []];

        foreach ((array) $request->input('trans', []) as $locale => $row) {
            if (! in_array($locale, $allowed, true) || ! is_array($row)) {
                continue;
            }

            foreach (['title', 'body'] as $field) {
                $value = trim((string) ($row[$field] ?? ''));

                if ($value !== '') {
                    $out[$field][$locale] = $value;
                }
            }
        }

        if (empty($out['title'][$default])) {
            throw ValidationException::withMessages([
                "trans.{$default}.title" => __('The title in the default language is required.'),
            ]);
        }

        return $out;
    }
}
