@extends('admin.layouts.app')

@section('title', 'Add Product')
@section('page-title', 'Add New Product')
@section('page-subtitle', 'Create a new product for the QR shop ordering menu')

@section('content')
<form method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data">
    @csrf
    @include('admin.products._form', [
        'cardTitle' => 'Add New Product',
        'submitLabel' => 'Save Product',
    ])
</form>
@endsection
