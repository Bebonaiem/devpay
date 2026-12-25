@extends('admin.layout')
@section('title', __('Importer'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Importer (Paymenter / WHMCS)') }}</h1>
        <p class="sub">{{ __('Migrate clients or products from Paymenter or WHMCS CSV/JSON exports safely with dry-run preview.') }}</p>
    </div>
</div>

@if(session('import_result'))
    @php($res = session('import_result'))
    <div class="card" style="border-color:rgba(61,220,132,.45)">
        <h2>{{ !empty($res['dry_run']) ? __('Dry-run preview result') : __('Import summary') }}</h2>
        <p class="mut" style="margin:0 0 8px">
            {{ strtoupper($res['source']) }} · {{ __($res['entity']) }} —
            <b>{{ $res['created'] }}</b> {{ !empty($res['dry_run']) ? __('would be created') : __('created') }},
            <b>{{ $res['skipped'] }}</b> {{ __('skipped') }}.
        </p>
        @if(!empty($res['errors']))
            <pre class="mono" style="margin:0;color:var(--bad);font-size:.78rem;white-space:pre-wrap">{{ implode("\n", $res['errors']) }}</pre>
        @endif
    </div>
@endif

<div class="card" style="max-width:740px">
    <h2>{{ __('Upload export file') }}</h2>
    <form method="POST" action="{{ route('admin.importer.import') }}" enctype="multipart/form-data" data-submit-loading>
        @csrf
        <div class="grid2">
            <div>
                <label for="imp-source">{{ __('Source platform') }}</label>
                <select id="imp-source" name="source">
                    <option value="paymenter">Paymenter</option>
                    <option value="whmcs">WHMCS</option>
                </select>
            </div>
            <div>
                <label for="imp-entity">{{ __('Data type') }}</label>
                <select id="imp-entity" name="entity">
                    <option value="users">{{ __('Customers') }}</option>
                    <option value="products">{{ __('Products') }}</option>
                </select>
            </div>
        </div>
        <label for="imp-file">{{ __('Export file (.csv or .json)') }}</label>
        <input id="imp-file" type="file" name="file" accept=".csv,.json,.txt" required>
        <label><input type="checkbox" name="dry_run" value="1" checked> {{ __('Dry-run preview first (do not write to database)') }}</label>
        <p class="mut" style="font-size:.82rem;margin:0 0 14px">{{ __('Duplicate emails/slugs are skipped automatically. Imported customers receive random passwords and can use Forgot Password to sign in.') }}</p>
        <button class="btn" type="submit">{{ __('Run importer') }}</button>
    </form>
</div>

<div class="card flat">
    <h2>{{ __('Import history') }}</h2>
    <table>
        <thead><tr><th scope="col">{{ __('Date') }}</th><th scope="col">{{ __('Source') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Created / Skipped') }}</th><th scope="col">{{ __('By') }}</th></tr></thead>
        <tbody>
            @forelse($history as $log)
                @php($meta = (array) ($log->meta ?? []))
                <tr>
                    <td class="mono mut">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                    <td><span class="badge">{{ strtoupper($meta['source'] ?? '—') }}</span></td>
                    <td>{{ __($meta['entity'] ?? '—') }}</td>
                    <td class="mono">{{ $meta['created'] ?? 0 }} / {{ $meta['skipped'] ?? 0 }}</td>
                    <td>{{ $log->actor?->name ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty">{{ __('No imports completed yet.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
