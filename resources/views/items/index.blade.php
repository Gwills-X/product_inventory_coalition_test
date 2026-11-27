@extends('layouts.app')
@section('title', 'Product Inventory')

@section('content')

{{-- ADD PRODUCT FORM --}}
<div class="card">
    <h2>Add Product</h2>

    <form id="addForm">
        @csrf
        <div class="form-row">
            <div class="form-group">
                <label for="name">Product Name</label>
                <input type="text" id="name" name="name" placeholder="e.g. Widget A" required>
                <span class="error-msg" id="err-name"></span>
            </div>
            <div class="form-group">
                <label for="quantity">Quantity</label>
                <input type="number" id="quantity" name="quantity" placeholder="0" min="0" required>
                <span class="error-msg" id="err-quantity"></span>
            </div>
            <div class="form-group">
                <label for="price">Unit Price ($)</label>
                <input type="number" id="price" name="price" placeholder="0.00" step="0.01" min="0" required>
                <span class="error-msg" id="err-price"></span>
            </div>
            <div class="form-group" style="flex:0; min-width:auto;">
                <label>&nbsp;</label>
                <button type="submit" class="btn btn-primary" id="addBtn">Add Product</button>
            </div>
        </div>
        <div id="spinner">Saving...</div>
    </form>
</div>

{{-- INVENTORY TABLE --}}
<div class="card">
    <h2>Product Inventory</h2>

    <div class="search-row">
        <input type="text" id="searchInput" placeholder="Search by name...">
        <button class="btn btn-primary btn-sm" onclick="loadItems()">Search</button>
        <button class="btn btn-sm" style="background:#95a5a6;color:#fff;" onclick="document.getElementById('searchInput').value='';loadItems()">Clear</button>
    </div>

    <div id="tableWrap">
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Product Name</th>
                    <th>Quantity</th>
                    <th>Unit Price</th>
                    <th>Total Value</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="itemsBody">
                <tr><td colspan="6" style="text-align:center;color:#aaa;padding:20px;">Loading...</td></tr>
            </tbody>
            <tfoot id="tableFooter"></tfoot>
        </table>
    </div>
</div>

@endsection

@section('scripts')
<script>
const CSRF  = document.querySelector('meta[name="csrf-token"]').content;
const toast = document.getElementById('toast');

function showToast(msg, isError = false) {
    toast.textContent = msg;
    toast.className = isError ? 'error' : '';
    toast.style.display = 'block';
    setTimeout(() => toast.style.display = 'none', 3000);
}

function loadItems() {
    const search = document.getElementById('searchInput').value.trim();
    fetch(`/items/list?search=${encodeURIComponent(search)}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(r => r.json())
    .then(data => renderTable(data.items, data.grandTotal))
    .catch(() => showToast('Could not load products.', true));
}

function renderTable(items, grandTotal) {
    const tbody  = document.getElementById('itemsBody');
    const tfoot  = document.getElementById('tableFooter');

    if (!items.length) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#aaa;padding:20px;">No products yet. Add one above.</td></tr>';
        tfoot.innerHTML = '';
        return;
    }

    tbody.innerHTML = items.map((item, i) => `
        <tr id="row-${item.id}">
            <td>${i + 1}</td>
            <td>${escHtml(item.name)}</td>
            <td>${item.quantity}</td>
            <td>$${parseFloat(item.price).toFixed(2)}</td>
            <td>$${(item.quantity * item.price).toFixed(2)}</td>
            <td>
                <a href="/items/${item.id}/edit" class="btn btn-warning btn-sm">Edit</a>
                <button onclick="deleteItem(${item.id})" class="btn btn-danger btn-sm">Delete</button>
            </td>
        </tr>
    `).join('');

    tfoot.innerHTML = `
        <tr class="grand-total-row">
            <td colspan="4">Grand Total</td>
            <td>$${parseFloat(grandTotal).toFixed(2)}</td>
            <td></td>
        </tr>
    `;
}

function escHtml(str) {
    return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function deleteItem(id) {
    if (!confirm('Remove this product?')) return;
    fetch(`/items/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }
    })
    .then(r => {
        if (r.ok || r.status === 302) {
            showToast('Product removed.');
            loadItems();
        } else {
            r.json().then(d => showToast(d.message || 'Error.', true)).catch(() => showToast('Error.', true));
        }
    })
    .catch(() => showToast('Error deleting product.', true));
}

// AJAX form submit
document.getElementById('addForm').addEventListener('submit', function(e) {
    e.preventDefault();
    clearErrors();

    const spinner = document.getElementById('spinner');
    const btn     = document.getElementById('addBtn');
    spinner.style.display = 'block';
    btn.disabled = true;

    const body = new URLSearchParams({
        _token:   CSRF,
        name:     document.getElementById('name').value,
        quantity: document.getElementById('quantity').value,
        price:    document.getElementById('price').value,
    });

    fetch('/items', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: body.toString()
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message);
            document.getElementById('addForm').reset();
            loadItems();
        } else if (data.errors) {
            handleErrors(data.errors);
        } else {
            showToast(data.message || 'Error.', true);
        }
    })
    .catch(() => showToast('Something went wrong.', true))
    .finally(() => { spinner.style.display = 'none'; btn.disabled = false; });
});

function clearErrors() {
    ['name','quantity','price'].forEach(f => {
        document.getElementById('err-' + f).textContent = '';
        document.getElementById(f).style.borderColor = '#ccc';
    });
}

function handleErrors(errors) {
    Object.keys(errors).forEach(key => {
        const el  = document.getElementById('err-' + key);
        const inp = document.getElementById(key);
        if (el) el.textContent = errors[key][0];
        if (inp) inp.style.borderColor = '#e74c3c';
    });
}

// Live search on Enter
document.getElementById('searchInput').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') loadItems();
});

// Initial load
loadItems();
</script>
@endsection
