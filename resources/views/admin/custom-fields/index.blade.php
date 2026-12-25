@extends('admin.layout')
@section('title', __('Custom fields'))
@section('content')
<div class="phead">
    <div>
        <div class="crumbs">Devliopay Ops / {{ __('Catalog') }}</div>
        <h1>{{ __('Custom fields') }}</h1>
        <p class="sub">{{ __('Extra product attributes shown on the storefront product page.') }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('admin.custom-fields.create') }}">{{ __('New custom field') }}</a>
    </div>
</div>
<div class="card flat">
<table>
    <thead><tr><th scope="col">{{ __('Label') }}</th><th scope="col">{{ __('Name') }}</th><th scope="col">{{ __('Type') }}</th><th scope="col">{{ __('Required') }}</th><th scope="col">{{ __('Status') }}</th><th scope="col"></th></tr></thead><tbody>
    @forelse($fields as $field)
        <tr>
            <td>{{ $field->label }}</td>
            <td class="mono mut">{{ $field->name }}</td>
            <td class="mono">{{ $field->type }}</td>
            <td>{{ $field->required ? __('Yes') : __('No') }}</td>
            <td><span class="badge {{ $field->active ? 'active' : 'closed' }}">{{ $field->active ? __('active') : __('inactive') }}</span></td>
            <td class="no-th">
                <a class="btn secondary sm" href="{{ route('admin.custom-fields.edit', $field) }}">{{ __('Configure') }}</a>
                <form class="inline" method="POST" action="{{ route('admin.custom-fields.destroy', $field) }}" data-confirm="{{ __('Delete this custom field and its stored values?') }}">@csrf @method('DELETE')<button class="btn danger sm" type="submit">{{ __('Delete') }}</button></form>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="mut">{{ __('No custom fields yet.') }}</td></tr>
    @endforelse
</tbody></table>
</div>
@endsection
