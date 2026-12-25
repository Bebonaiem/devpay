<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Testimonial;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TestimonialController extends Controller
{
    public function index()
    {
        $testimonials = Testimonial::query()->orderBy('sort')->paginate(20);

        return view('admin.testimonials.index', compact('testimonials'));
    }

    public function create()
    {
        return view('admin.testimonials.form', $this->formData(new Testimonial));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $avatar = $data['avatar'] ?? null;

        if ($request->hasFile('avatar_file')) {
            $avatar = $request->file('avatar_file')->store('testimonials', 'public');
        }

        Testimonial::query()->create([
            'name' => $data['name'],
            'avatar' => $avatar,
            'text' => $this->normalize($request),
            'rating' => $data['rating'] ?? 5,
            'active' => $request->boolean('active', true),
            'sort' => $data['sort'] ?? 0,
        ]);

        return redirect()->route('admin.testimonials.index')->with('status', __('Testimonial created.'));
    }

    public function edit(Testimonial $testimonial)
    {
        return view('admin.testimonials.form', $this->formData($testimonial));
    }

    public function update(Request $request, Testimonial $testimonial)
    {
        $data = $this->validated($request);

        $text = $this->normalize($request);
        $text += array_diff_key((array) ($testimonial->text ?? []), array_flip(Locales::codes()));

        $avatar = $data['avatar'] ?? null;
        $oldUploaded = str_starts_with((string) ($testimonial->avatar ?? ''), 'testimonials/');

        if ($request->hasFile('avatar_file')) {
            if ($oldUploaded) {
                Storage::disk('public')->delete((string) $testimonial->avatar);
            }
            $avatar = $request->file('avatar_file')->store('testimonials', 'public');
        } elseif ($request->boolean('remove_avatar')) {
            if ($oldUploaded) {
                Storage::disk('public')->delete((string) $testimonial->avatar);
            }
            $avatar = null;
        } elseif ($avatar === null && $oldUploaded) {
            $avatar = $testimonial->avatar;
        }

        $testimonial->update([
            'name' => $data['name'],
            'avatar' => $avatar,
            'text' => $text,
            'rating' => $data['rating'] ?? 5,
            'active' => $request->boolean('active'),
            'sort' => $data['sort'] ?? 0,
        ]);

        return redirect()->route('admin.testimonials.index')->with('status', __('Testimonial updated.'));
    }

    public function destroy(Testimonial $testimonial)
    {
        if (str_starts_with((string) ($testimonial->avatar ?? ''), 'testimonials/')) {
            Storage::disk('public')->delete((string) $testimonial->avatar);
        }

        $testimonial->delete();
        ActivityLog::record('testimonial.deleted', $testimonial);

        return redirect()->route('admin.testimonials.index');
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.text' => ['nullable', 'string'],
            'name' => ['required', 'string', 'max:255'],
            'avatar' => ['nullable', 'string', 'max:500', 'regex:/^(\/|https?:\/\/).+/'],
            'avatar_file' => ['nullable', 'image', 'max:2048'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ]);

        unset($data['trans'], $data['avatar_file']);

        return $data;
    }

    /** @return array<string, mixed> */
    protected function formData(Testimonial $testimonial): array
    {
        $values = [];

        foreach (array_keys($testimonial->text ?? []) as $lc) {
            $values[$lc] = ['text' => ($testimonial->text ?? [])[$lc] ?? ''];
        }

        return [
            'testimonial' => $testimonial,
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
            'transValues' => $values,
        ];
    }

    /** @return array<string, string> */
    protected function normalize(Request $request): array
    {
        $default = Locales::defaultContentLocale();
        $out = [];

        foreach ((array) $request->input('trans', []) as $locale => $row) {
            if (! in_array($locale, Locales::codes(), true) || ! is_array($row)) {
                continue;
            }

            $value = trim((string) ($row['text'] ?? ''));

            if ($value !== '') {
                $out[$locale] = $value;
            }
        }

        if (empty($out[$default])) {
            throw ValidationException::withMessages([
                "trans.{$default}.text" => __('The text in the default language is required.'),
            ]);
        }

        return $out;
    }
}
