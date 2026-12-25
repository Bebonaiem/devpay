@extends('admin.layout')
@section('title', __('Active sessions'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('Active sessions') }}</h1>
        <p class="sub">{{ __('View and revoke active browser sessions across staff and client accounts.') }}</p>
    </div>
</div>

@if($driver !== 'database')
    <div class="card">
        <p class="mut" style="margin:0">{{ __('Session driver is currently :driver. Switch SESSION_DRIVER=database in .env to manage individual sessions here.', ['driver' => $driver]) }}</p>
    </div>
@else
    <div class="kpis">
        <div class="kpi brand"><div class="lbl">{{ __('Total sessions') }}</div><div class="val">{{ $total }}</div></div>
        <div class="kpi ok"><div class="lbl">{{ __('Session driver') }}</div><div class="val" style="font-size:1.3rem">{{ $driver }}</div></div>
    </div>

    <div class="card flat">
        <div class="toolbar" style="padding:16px 20px 0">
            <form class="search" method="GET" action="{{ route('admin.sessions.index') }}">
                <input name="q" value="{{ request('q') }}" placeholder="{{ __('Search user, email, IP, or browser…') }}" aria-label="{{ __('Search sessions') }}">
                <button class="btn secondary" type="submit">{{ __('Search') }}</button>
            </form>
        </div>
        <table>
            <thead>
                <tr>
                    <th scope="col">{{ __('User') }}</th>
                    <th scope="col">{{ __('IP') }}</th>
                    <th scope="col">{{ __('Browser / Agent') }}</th>
                    <th scope="col">{{ __('Last active') }}</th>
                    <th scope="col">{{ __('Actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse($sessions as $s)
                    <tr>
                        <td>
                            @if($s->user_id)
                                <a href="{{ route('admin.users.show', $s->user_id) }}"><b>{{ $s->user_name }}</b></a>
                                <div class="mut mono" style="font-size:.76rem">{{ $s->user_email }}</div>
                            @else
                                <span class="mut">{{ __('Guest') }}</span>
                            @endif
                            @if($s->id === $currentId)
                                <span class="badge active" style="margin-top:4px">{{ __('current') }}</span>
                            @endif
                        </td>
                        <td class="mono mut">{{ $s->ip_address ?? '—' }}</td>
                        <td class="mut" style="font-size:.8rem;max-width:340px;overflow-wrap:anywhere">{{ \Illuminate\Support\Str::limit((string) $s->user_agent, 120) ?: '—' }}</td>
                        <td class="mono mut">{{ $s->last_active->format('Y-m-d H:i') }}</td>
                        <td>
                            @if($s->id !== $currentId)
                                <form class="inline" method="POST" action="{{ route('admin.sessions.destroy', $s->id) }}" data-confirm="{{ __('Terminate this session?') }}">
                                    @csrf @method('DELETE')
                                    <button class="btn danger" type="submit">{{ __('Revoke') }}</button>
                                </form>
                            @else
                                <span class="mut">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty">{{ __('No active sessions found.') }}</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $sessions->links() }}
@endif
@endsection
