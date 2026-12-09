@extends('admin.layouts.app')

@section('title', 'Edit User')
@section('page-title', 'Edit User Details')
@section('page-subtitle', $user->name . ' (' . $user->email . ')')

@section('content')
@php($fromShow = request()->query('redirect') === 'show')
@php($backUrl = $fromShow ? route('admin.users.show', $user) : route('admin.users.index'))

<form method="POST" action="{{ route('admin.users.update', $user) }}" id="userAccountForm" novalidate>
    @csrf
    @method('PUT')
    @if ($fromShow)
        <input type="hidden" name="_redirect_to" value="show">
    @endif

    @include('admin.users._form', [
        'submitLabel' => 'Save Changes',
        'cancelUrl' => $backUrl,
    ])
</form>
@endsection
