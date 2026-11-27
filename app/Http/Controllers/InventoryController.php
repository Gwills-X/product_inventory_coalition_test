<?php

namespace App\Http\Controllers;

use App\Services\ProductStorage;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    protected ProductStorage $storage;

    public function __construct()
    {
        $this->storage = new ProductStorage();
    }

    // Show the main inventory page
    public function index()
    {
        return view('inventory.index');
    }

    // GET /inventory/data  — returns all products as JSON for AJAX
    public function data()
    {
        return response()->json([
            'products'   => $this->storage->all(),
            'grandTotal' => $this->storage->grandTotal(),
        ]);
    }

    // POST /inventory  — add a product via AJAX
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'quantity' => 'required|integer|min:0',
            'price'    => 'required|numeric|min:0',
        ]);

        $product = $this->storage->add(
            $validated['name'],
            (int) $validated['quantity'],
            (float) $validated['price']
        );

        return response()->json([
            'success' => true,
            'message' => 'Product added.',
            'product' => $product,
        ]);
    }

    // PUT /inventory/{id}  — update a product via AJAX
    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'quantity' => 'required|integer|min:0',
            'price'    => 'required|numeric|min:0',
        ]);

        $product = $this->storage->update(
            $id,
            $validated['name'],
            (int) $validated['quantity'],
            (float) $validated['price']
        );

        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product updated.',
            'product' => $product,
        ]);
    }

    // DELETE /inventory/{id}  — delete a product via AJAX
    public function destroy(string $id)
    {
        $deleted = $this->storage->delete($id);

        if (!$deleted) {
            return response()->json(['success' => false, 'message' => 'Product not found.'], 404);
        }

        return response()->json(['success' => true, 'message' => 'Product deleted.']);
    }
}
