<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ItemController extends Controller
{
    public function index(Request $request)
    {
        $query = Item::query();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where('name', 'LIKE', "%{$search}%");
        }

        $items      = $query->paginate(10)->appends($request->all());
        $grandTotal = Item::sum(DB::raw('quantity * price'));

        return view('items.index', compact('items', 'grandTotal'));
    }

    // AJAX endpoint — returns all items as JSON
    public function list(Request $request)
    {
        $query = Item::query();

        if ($request->filled('search')) {
            $query->where('name', 'LIKE', '%' . $request->search . '%');
        }

        $items      = $query->get();
        $grandTotal = $items->sum(fn($i) => $i->quantity * $i->price);

        return response()->json([
            'items'      => $items,
            'grandTotal' => $grandTotal,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name'     => 'required|string|unique:items,name',
            'quantity' => 'required|integer|min:0',
            'price'    => 'required|numeric|min:0',
        ]);

        Item::create([
            'name'     => $request->name,
            'quantity' => (int) $request->quantity,
            'price'    => round((float) $request->price, 2),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Product added successfully.']);
        }

        return redirect()->route('items.index')->with('success', 'Product added successfully.');
    }

    public function edit(string $id)
    {
        $item = Item::findOrFail($id);
        return view('items.edit', compact('item'));
    }

    public function update(Request $request, string $id)
    {
        $request->validate([
            'name'     => 'required|string|unique:items,name,' . $id,
            'quantity' => 'required|integer|min:0',
            'price'    => 'required|numeric|min:0',
        ]);

        $item = Item::findOrFail($id);
        $item->update([
            'name'     => $request->name,
            'quantity' => (int) $request->quantity,
            'price'    => round((float) $request->price, 2),
        ]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Product updated successfully.']);
        }

        return redirect()->route('items.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(string $id)
    {
        $item = Item::findOrFail($id);
        $item->delete();

        if (request()->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Product removed.']);
        }

        return redirect()->route('items.index')->with('success', 'Product removed.');
    }
}
