@extends('admin.layouts.app')

@section('title', 'Add Stall Handler / User')
@section('page-title', 'Create Stall Handler / Admin User')
@section('page-subtitle', 'Create a stall handler or administrator account')

@section('content')
<form method="POST" action="{{ route('admin.users.store') }}" id="userAccountForm" novalidate>
    @csrf
    @include('admin.users._form', [
        'submitLabel' => 'Create User',
        'cancelUrl' => route('admin.users.index'),
    ])
</form>
@endsection
