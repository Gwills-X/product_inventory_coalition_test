@extends('layouts.app')
@section('title', 'Edit Product')

@section('content')

<div class="card" style="max-width: 480px; margin: 0 auto;">
    <h2>Edit Product</h2>

    @if($errors->any())
        <div class="alert alert-danger">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form action="{{ route('items.update', $item->id) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="form-group" style="margin-bottom:12px;">
            <label for="name">Product Name</label>
            <input type="text" id="name" name="name" value="{{ old('name', $item->name) }}" required>
        </div>

        <div class="form-group" style="margin-bottom:12px;">
            <label for="quantity">Quantity</label>
            <input type="number" id="quantity" name="quantity" value="{{ old('quantity', $item->quantity) }}" min="0" required>
        </div>

        <div class="form-group" style="margin-bottom:16px;">
            <label for="price">Unit Price ($)</label>
            <input type="number" id="price" name="price" value="{{ old('price', $item->price) }}" step="0.01" min="0" required>
        </div>

        <div style="display:flex; gap:8px;">
            <button type="submit" class="btn btn-primary">Save Changes</button>
            <a href="{{ route('items.index') }}" class="btn" style="background:#95a5a6;color:#fff;">Cancel</a>
        </div>
    </form>
</div>

@endsection
