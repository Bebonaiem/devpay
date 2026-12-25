<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class ImporterController extends Controller
{
    public function index()
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);

        $history = ActivityLog::query()
            ->with('actor')
            ->where('action', 'importer.completed')
            ->latest()
            ->limit(15)
            ->get();

        return view('admin.importer.index', compact('history'));
    }

    public function import(Request $request)
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $data = $request->validate([
            'source' => ['required', 'string', 'in:paymenter,whmcs'],
            'entity' => ['required', 'string', 'in:users,products'],
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,json'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $dryRun = $request->boolean('dry_run');
        $rows = $this->parseFile($request->file('file')->getRealPath(), strtolower($request->file('file')->getClientOriginalExtension()));

        if ($rows === []) {
            return back()->withErrors(['file' => __('No readable records found in the uploaded file.')]);
        }

        $result = $data['entity'] === 'users'
            ? $this->importUsers($rows, $data['source'], $dryRun)
            : $this->importProducts($rows, $data['source'], $dryRun);

        if (! $dryRun) {
            ActivityLog::record('importer.completed', null, [
                'source' => $data['source'],
                'entity' => $data['entity'],
                'created' => $result['created'],
                'skipped' => $result['skipped'],
                'errors' => count($result['errors']),
            ]);
        }

        return back()
            ->with('import_result', $result + [
                'source' => $data['source'],
                'entity' => $data['entity'],
                'dry_run' => $dryRun,
            ])
            ->with('status', $dryRun
                ? __('Preview ready: :created would be imported, :skipped skipped.', ['created' => $result['created'], 'skipped' => $result['skipped']])
                : __('Import finished: :created created, :skipped skipped.', ['created' => $result['created'], 'skipped' => $result['skipped']]));
    }

    /** @return array<int, array<string, mixed>> */
    protected function parseFile(string $path, string $ext): array
    {
        $content = (string) file_get_contents($path);

        if ($ext === 'json') {
            $decoded = json_decode($content, true);
            if (! is_array($decoded)) {
                return [];
            }

            // Support {"clients": [...]} / {"data": [...]} / bare list
            foreach (['data', 'clients', 'users', 'products', 'items'] as $key) {
                if (isset($decoded[$key]) && is_array($decoded[$key])) {
                    $decoded = $decoded[$key];
                    break;
                }
            }

            return array_values(array_filter($decoded, fn ($r) => is_array($r)));
        }

        $lines = preg_split('/\R/', trim($content)) ?: [];
        if (count($lines) < 2) {
            return [];
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines)));
        $rows = [];

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $values = str_getcsv($line);
            $row = [];
            foreach ($headers as $i => $h) {
                if ($h !== '') {
                    $row[$h] = isset($values[$i]) ? trim((string) $values[$i]) : '';
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int, skipped: int, errors: array<int, string>}
     */
    protected function importUsers(array $rows, string $source, bool $dryRun): array
    {
        Role::findOrCreate('client');
        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $idx => $row) {
            $r = array_change_key_case($row, CASE_LOWER);
            $email = strtolower(trim((string) ($r['email'] ?? '')));

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Row '.($idx + 1).': invalid or missing email.';
                $skipped++;

                continue;
            }

            if (User::query()->where('email', $email)->exists()) {
                $skipped++;

                continue;
            }

            $first = trim((string) ($r['first_name'] ?? $r['firstname'] ?? ''));
            $last = trim((string) ($r['last_name'] ?? $r['lastname'] ?? ''));
            $name = trim((string) ($r['name'] ?? trim($first.' '.$last)));
            if ($name === '') {
                $name = Str::before($email, '@');
            }
            $country = strtoupper(trim((string) ($r['country'] ?? '')));
            if (! array_key_exists($country, config('devliopay.countries', []))) {
                $country = null;
            }

            if (! $dryRun) {
                $user = User::query()->create([
                    'name' => mb_substr($name, 0, 255),
                    'first_name' => $first !== '' ? mb_substr($first, 0, 100) : null,
                    'last_name' => $last !== '' ? mb_substr($last, 0, 100) : null,
                    'email' => $email,
                    'password' => Str::random(32),
                    'country' => $country,
                    'lang' => in_array(strtolower((string) ($r['lang'] ?? $r['language'] ?? '')), ['ar', 'en'], true)
                        ? strtolower((string) ($r['lang'] ?? $r['language']))
                        : 'en',
                    'referral_code' => strtoupper(Str::random(8)),
                    'password_set_by_user' => false,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->assignRole('client');
            }

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped, 'errors' => array_slice($errors, 0, 20)];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{created: int, skipped: int, errors: array<int, string>}
     */
    protected function importProducts(array $rows, string $source, bool $dryRun): array
    {
        $created = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $idx => $row) {
            $r = array_change_key_case($row, CASE_LOWER);
            $rawName = $r['name'] ?? '';
            $name = is_array($rawName) ? (string) ($rawName['en'] ?? reset($rawName) ?: '') : trim((string) $rawName);

            if ($name === '') {
                $errors[] = 'Row '.($idx + 1).': missing product name.';
                $skipped++;

                continue;
            }

            $baseSlug = Str::slug((string) ($r['slug'] ?? $name));
            if ($baseSlug === '') {
                $baseSlug = 'imported-'.($idx + 1);
            }

            if (Product::query()->where('slug', $baseSlug)->exists()) {
                $skipped++;

                continue;
            }

            $desc = $r['description'] ?? '';
            $descText = is_array($desc) ? (string) ($desc['en'] ?? reset($desc) ?: '') : trim((string) $desc);
            $price = (float) ($r['price'] ?? $r['monthly'] ?? 0);
            $cycle = strtolower(trim((string) ($r['cycle'] ?? 'monthly')));
            if (! array_key_exists($cycle, config('devliopay.cycles', []))) {
                $cycle = 'monthly';
            }

            if (! $dryRun) {
                $product = Product::query()->create([
                    'slug' => $baseSlug,
                    'name' => ['en' => $name, 'ar' => is_array($rawName) ? (string) ($rawName['ar'] ?? $name) : $name],
                    'description' => $descText !== '' ? ['en' => $descText, 'ar' => is_array($desc) ? (string) ($desc['ar'] ?? $descText) : $descText] : [],
                    'server_type' => 'none',
                    'setup_fee' => max(0, (float) ($r['setup_fee'] ?? 0)),
                    'active' => false,
                ]);

                if ($price > 0) {
                    ProductPrice::query()->create([
                        'product_id' => $product->id,
                        'cycle' => $cycle,
                        'price' => $price,
                    ]);
                }
            }

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped, 'errors' => array_slice($errors, 0, 20)];
    }
}
