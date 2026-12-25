@extends('admin.layout')
@section('title', __('Backups'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Backups') }}</h1>
        <p class="sub">{{ __('Create, download, delete, or safely restore database and file backups from storage/app/private/backups/.') }}</p>
    </div>
    <div class="actions">
        <form class="inline" method="POST" action="{{ route('admin.backups.store') }}" data-submit-loading>
            @csrf
            <button class="btn secondary" type="submit">{{ __('Backup database') }}</button>
        </form>
        <form class="inline" method="POST" action="{{ route('admin.backups.store') }}" data-submit-loading>
            @csrf
            <input type="hidden" name="files" value="1">
            <button class="btn" type="submit">{{ __('Backup DB + files') }}</button>
        </form>
    </div>
</div>

<div class="kpis">
    <div class="kpi brand"><div class="lbl">{{ __('Total backups') }}</div><div class="val">{{ $backups->count() }}</div></div>
    <div class="kpi ok"><div class="lbl">{{ __('Database driver') }}</div><div class="val" style="font-size:1.3rem">{{ $driver }}</div></div>
    <div class="kpi"><div class="lbl">{{ __('Total size') }}</div><div class="val" style="font-size:1.3rem">{{ number_format($backups->sum('size') / 1048576, 2) }} MB</div></div>
</div>

<div class="card flat">
    <table>
        <thead>
            <tr>
                <th scope="col">{{ __('File') }}</th>
                <th scope="col">{{ __('Type') }}</th>
                <th scope="col">{{ __('Size') }}</th>
                <th scope="col">{{ __('Created') }}</th>
                <th scope="col">{{ __('Actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($backups as $b)
                <tr>
                    <td class="mono"><b>{{ $b['name'] }}</b></td>
                    <td><span class="badge {{ $b['type'] === 'database' ? 'active' : 'answered' }}">{{ __($b['type']) }}</span></td>
                    <td class="mono mut">{{ number_format($b['size'] / 1024, 1) }} KB</td>
                    <td class="mono mut">{{ \Illuminate\Support\Carbon::createFromTimestamp($b['modified_at'])->format('Y-m-d H:i') }}</td>
                    <td style="white-space:nowrap">
                        <a class="btn secondary" href="{{ route('admin.backups.download', $b['name']) }}">{{ __('Download') }}</a>
                        @if($b['type'] === 'database' && (($driver === 'sqlite' && $b['ext'] === 'sqlite') || (in_array($driver, ['mysql', 'mariadb'], true) && $b['ext'] === 'sql')))
                            <form class="inline" method="POST" action="{{ route('admin.backups.restore', $b['name']) }}" data-confirm="{{ __('Restore database from :file? A safety backup of the current database will be created first.', ['file' => $b['name']]) }}" data-submit-loading>
                                @csrf
                                <button class="btn ok" type="submit">{{ __('Restore') }}</button>
                            </form>
                        @endif
                        <form class="inline" method="POST" action="{{ route('admin.backups.destroy', $b['name']) }}" data-confirm="{{ __('Delete this backup file?') }}">
                            @csrf @method('DELETE')
                            <button class="btn danger" type="submit">{{ __('Delete') }}</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty">{{ __('No backups found yet. Click Backup database to create one.') }}</div></td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
