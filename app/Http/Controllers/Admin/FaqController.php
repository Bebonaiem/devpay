<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Faq;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class FaqController extends Controller
{
    public function index()
    {
        $faqs = Faq::query()->orderBy('sort')->paginate(20);

        return view('admin.faqs.index', compact('faqs'));
    }

    public function create()
    {
        return view('admin.faqs.form', $this->formData(new Faq));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.question' => ['nullable', 'string', 'max:500'],
            'trans.*.answer' => ['nullable', 'string'],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ]);

        $trans = $this->normalize($request);

        Faq::query()->create([
            'question' => $trans['question'],
            'answer' => $trans['answer'],
            'active' => $request->boolean('active', true),
            'sort' => $data['sort'] ?? 0,
        ]);

        return redirect()->route('admin.faqs.index')->with('status', __('FAQ created.'));
    }

    public function edit(Faq $faq)
    {
        return view('admin.faqs.form', $this->formData($faq));
    }

    public function update(Request $request, Faq $faq)
    {
        $data = $request->validate([
            'trans' => ['required', 'array'],
            'trans.*.question' => ['nullable', 'string', 'max:500'],
            'trans.*.answer' => ['nullable', 'string'],
            'active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer'],
        ]);

        $trans = $this->normalize($request);
        $disabled = array_flip(Locales::codes());
        $trans['question'] += array_diff_key((array) ($faq->question ?? []), $disabled);
        $trans['answer'] += array_diff_key((array) ($faq->answer ?? []), $disabled);

        $faq->update([
            'question' => $trans['question'],
            'answer' => $trans['answer'],
            'active' => $request->boolean('active'),
            'sort' => $data['sort'] ?? 0,
        ]);

        return redirect()->route('admin.faqs.index')->with('status', __('FAQ updated.'));
    }

    public function destroy(Faq $faq)
    {
        $faq->delete();
        ActivityLog::record('faq.deleted', $faq);

        return redirect()->route('admin.faqs.index');
    }

    /** @return array<string, mixed> */
    protected function formData(Faq $faq): array
    {
        $values = [];

        foreach (array_unique(array_merge(array_keys($faq->question ?? []), array_keys($faq->answer ?? []))) as $lc) {
            $values[$lc] = [
                'question' => ($faq->question ?? [])[$lc] ?? '',
                'answer' => ($faq->answer ?? [])[$lc] ?? '',
            ];
        }

        return [
            'faq' => $faq,
            'locales' => Locales::all(),
            'extras' => Locales::availableExtras(),
            'defaultLocale' => Locales::defaultContentLocale(),
            'transValues' => $values,
        ];
    }

    /** @return array{question: array, answer: array} */
    protected function normalize(Request $request): array
    {
        $default = Locales::defaultContentLocale();
        $out = ['question' => [], 'answer' => []];

        foreach ((array) $request->input('trans', []) as $locale => $row) {
            if (! in_array($locale, Locales::codes(), true) || ! is_array($row)) {
                continue;
            }

            foreach (['question', 'answer'] as $field) {
                $value = trim((string) ($row[$field] ?? ''));

                if ($value !== '') {
                    $out[$field][$locale] = $value;
                }
            }
        }

        if (empty($out['question'][$default])) {
            throw ValidationException::withMessages([
                "trans.{$default}.question" => __('The question in the default language is required.'),
            ]);
        }

        return $out;
    }
}
