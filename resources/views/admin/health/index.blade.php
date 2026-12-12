@extends('admin.layout')
@section('title', __('System health'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('System') }}</div>
        <h1>{{ __('System health') }} @if($ok)<span class="badge active">{{ __('all good') }}</span>@else<span class="badge overdue">{{ __('attention needed') }}</span>@endif</h1>
        <p class="sub">{{ __('Checked just now — reload to re-run.') }}</p>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">{{ __('Check') }}</th><th scope="col">{{ __('Result') }}</th><th scope="col">{{ __('Detail') }}</th></tr></thead><tbody>
    @foreach($checks as $check)
        <tr>
            <td><b>{{ $check['name'] }}</b></td>
            <td><span class="badge {{ $check['ok'] ? 'active' : 'overdue' }}">{{ $check['ok'] ? __('pass') : __('fail') }}</span></td>
            <td class="mono mut">{{ $check['detail'] }}</td>
        </tr>
    @endforeach
</tbody></table>
</div>
@endsection
