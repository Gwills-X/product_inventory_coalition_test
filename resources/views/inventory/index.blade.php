<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Product Inventory</title>

    {{-- Bootstrap 5 CDN --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        body { background: #f8f9fa; }

        .page-title {
            font-size: 1.4rem;
            font-weight: 600;
            color: #343a40;
        }

        /* Table edit inputs */
        .edit-input {
            width: 100%;
            padding: 2px 6px;
            border: 1px solid #86b7fe;
            border-radius: 4px;
            font-size: 0.875rem;
        }

        /* Grand total row */
        .grand-total td {
            font-weight: 700;
            background: #343a40;
            color: #fff;
        }

        /* Toast */
        #liveToast { min-width: 220px; }

        .btn-action { padding: 2px 10px; font-size: 0.8rem; }
    </style>
</head>
<body>

<div class="container py-4" style="max-width: 860px;">

    {{-- Header --}}
    <div class="d-flex align-items-center justify-content-between mb-3">
        <span class="page-title">📦 Product Inventory</span>
        <small class="text-muted">Data stored in JSON file</small>
    </div>

    {{-- Alert area --}}
    <div id="alertArea"></div>

    {{-- ===== ADD PRODUCT FORM ===== --}}
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-dark text-white fw-semibold">Add Product</div>
        <div class="card-body">
            <form id="addForm" novalidate>
                @csrf
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label small mb-1">Product Name</label>
                        <input type="text" id="f_name" class="form-control form-control-sm"
                               placeholder="e.g. Widget A" required>
                        <div class="invalid-feedback" id="err_name"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Quantity in Stock</label>
                        <input type="number" id="f_quantity" class="form-control form-control-sm"
                               placeholder="0" min="0" required>
                        <div class="invalid-feedback" id="err_quantity"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Price per Item ($)</label>
                        <input type="number" id="f_price" class="form-control form-control-sm"
                               placeholder="0.00" step="0.01" min="0" required>
                        <div class="invalid-feedback" id="err_price"></div>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-dark btn-sm w-100" id="addBtn">
                            Add Product
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- ===== PRODUCTS TABLE ===== --}}
    <div class="card shadow-sm">
        <div class="card-header bg-dark text-white fw-semibold d-flex justify-content-between align-items-center">
            <span>Submitted Products</span>
            <small id="recordCount" class="text-white-50"></small>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover table-sm mb-0" id="productTable">
                    <thead class="table-secondary">
                        <tr>
                            <th>#</th>
                            <th>Product Name</th>
                            <th>Quantity in Stock</th>
                            <th>Price per Item</th>
                            <th>Datetime Submitted</th>
                            <th>Total Value</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        <tr id="loadingRow">
                            <td colspan="7" class="text-center text-muted py-3">Loading...</td>
                        </tr>
                    </tbody>
                    <tfoot id="tableFoot"></tfoot>
                </table>
            </div>
        </div>
    </div>

</div>

{{-- Toast notification --}}
<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="liveToast" class="toast align-items-center border-0" role="alert">
        <div class="d-flex">
            <div class="toast-body" id="toastMsg">Done.</div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto"
                    data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const CSRF  = document.querySelector('meta[name="csrf-token"]').content;
const toast = new bootstrap.Toast(document.getElementById('liveToast'), { delay: 3000 });

// ── Helpers ──────────────────────────────────────────────────────────────────

function showToast(msg, type = 'success') {
    const el = document.getElementById('liveToast');
    el.className = `toast align-items-center text-bg-${type} border-0`;
    document.getElementById('toastMsg').textContent = msg;
    toast.show();
}

function showAlert(msg, type = 'danger') {
    document.getElementById('alertArea').innerHTML =
        `<div class="alert alert-${type} alert-dismissible fade show py-2" role="alert">
            ${msg}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>`;
}

function esc(str) {
    return String(str)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;')
        .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function fmt(num) {
    return parseFloat(num).toFixed(2);
}

// ── Load & Render Table ───────────────────────────────────────────────────────

function loadTable() {
    fetch('/inventory/data', {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    })
    .then(r => r.json())
    .then(data => renderTable(data.products, data.grandTotal))
    .catch(() => showAlert('Could not load products.'));
}

function renderTable(products, grandTotal) {
    const tbody = document.getElementById('tableBody');
    const tfoot = document.getElementById('tableFoot');
    const count = document.getElementById('recordCount');

    count.textContent = `${products.length} record${products.length !== 1 ? 's' : ''}`;

    if (!products.length) {
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No products yet. Add one above.</td></tr>';
        tfoot.innerHTML = '';
        return;
    }

    tbody.innerHTML = products.map((p, i) => `
        <tr id="row-${p.id}" data-id="${p.id}">
            <td class="text-muted">${i + 1}</td>
            <td>
                <span class="view-mode">${esc(p.name)}</span>
                <input class="edit-input edit-mode d-none" data-field="name" value="${esc(p.name)}">
            </td>
            <td>
                <span class="view-mode">${p.quantity}</span>
                <input class="edit-input edit-mode d-none" type="number" min="0" data-field="quantity" value="${p.quantity}">
            </td>
            <td>
                <span class="view-mode">$${fmt(p.price)}</span>
                <input class="edit-input edit-mode d-none" type="number" min="0" step="0.01" data-field="price" value="${fmt(p.price)}">
            </td>
            <td class="text-muted small">${p.submitted_at}</td>
            <td class="fw-semibold total-cell">$${fmt(p.total)}</td>
            <td style="white-space:nowrap;">
                <button class="btn btn-outline-secondary btn-action view-mode edit-btn" onclick="startEdit('${p.id}')">Edit</button>
                <button class="btn btn-success btn-action edit-mode d-none save-btn" onclick="saveEdit('${p.id}')">Save</button>
                <button class="btn btn-secondary btn-action edit-mode d-none cancel-btn" onclick="cancelEdit('${p.id}')">Cancel</button>
                <button class="btn btn-outline-danger btn-action view-mode del-btn" onclick="deleteProduct('${p.id}')">Delete</button>
            </td>
        </tr>
    `).join('');

    // Grand total footer row
    tfoot.innerHTML = `
        <tr class="grand-total">
            <td colspan="5" class="text-end pe-3">Grand Total</td>
            <td>$${fmt(grandTotal)}</td>
            <td></td>
        </tr>
    `;
}

// ── Add Product (AJAX) ────────────────────────────────────────────────────────

document.getElementById('addForm').addEventListener('submit', function (e) {
    e.preventDefault();
    clearFormErrors();

    const name     = document.getElementById('f_name').value.trim();
    const quantity = document.getElementById('f_quantity').value.trim();
    const price    = document.getElementById('f_price').value.trim();

    const btn = document.getElementById('addBtn');
    btn.disabled = true;
    btn.textContent = 'Adding...';

    fetch('/inventory', {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN':     CSRF,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept':           'application/json',
            'Content-Type':     'application/json',
        },
        body: JSON.stringify({ name, quantity, price })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message);
            document.getElementById('addForm').reset();
            loadTable();
        } else if (data.errors) {
            handleFormErrors(data.errors);
        } else {
            showAlert(data.message || 'Error adding product.');
        }
    })
    .catch(() => showAlert('Something went wrong.'))
    .finally(() => { btn.disabled = false; btn.textContent = 'Add Product'; });
});

function clearFormErrors() {
    ['f_name','f_quantity','f_price'].forEach(id => {
        document.getElementById(id).classList.remove('is-invalid');
    });
}

function handleFormErrors(errors) {
    const map = { name: 'f_name', quantity: 'f_quantity', price: 'f_price' };
    Object.keys(errors).forEach(key => {
        const inp = document.getElementById(map[key]);
        const err = document.getElementById('err_' + key);
        if (inp) inp.classList.add('is-invalid');
        if (err) err.textContent = errors[key][0];
    });
}

// ── Edit ──────────────────────────────────────────────────────────────────────

function startEdit(id) {
    const row = document.getElementById('row-' + id);
    row.querySelectorAll('.view-mode').forEach(el => el.classList.add('d-none'));
    row.querySelectorAll('.edit-mode').forEach(el => el.classList.remove('d-none'));
}

function cancelEdit(id) {
    const row = document.getElementById('row-' + id);
    row.querySelectorAll('.edit-mode').forEach(el => el.classList.add('d-none'));
    row.querySelectorAll('.view-mode').forEach(el => el.classList.remove('d-none'));
}

function saveEdit(id) {
    const row  = document.getElementById('row-' + id);
    const name     = row.querySelector('[data-field="name"]').value.trim();
    const quantity = row.querySelector('[data-field="quantity"]').value.trim();
    const price    = row.querySelector('[data-field="price"]').value.trim();

    const saveBtn = row.querySelector('.save-btn');
    saveBtn.disabled = true;
    saveBtn.textContent = 'Saving...';

    fetch(`/inventory/${id}`, {
        method: 'PUT',
        headers: {
            'X-CSRF-TOKEN':     CSRF,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept':           'application/json',
            'Content-Type':     'application/json',
        },
        body: JSON.stringify({ name, quantity, price })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message);
            loadTable();
        } else {
            showAlert(data.message || 'Error updating product.');
            cancelEdit(id);
        }
    })
    .catch(() => { showAlert('Something went wrong.'); cancelEdit(id); })
    .finally(() => { saveBtn.disabled = false; saveBtn.textContent = 'Save'; });
}

// ── Delete ────────────────────────────────────────────────────────────────────

function deleteProduct(id) {
    if (!confirm('Delete this product?')) return;

    fetch(`/inventory/${id}`, {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN':     CSRF,
            'X-Requested-With': 'XMLHttpRequest',
            'Accept':           'application/json',
        }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            showToast(data.message, 'danger');
            loadTable();
        } else {
            showAlert(data.message || 'Error deleting product.');
        }
    })
    .catch(() => showAlert('Something went wrong.'));
}

// ── Init ──────────────────────────────────────────────────────────────────────
loadTable();
</script>

</body>
</html>
