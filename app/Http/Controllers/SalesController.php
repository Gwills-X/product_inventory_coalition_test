<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Item;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Facades\DB;

class SalesController extends Controller
{
    public function index()
    {
        $sales = Sale::with('items.item')->latest()->get();
        return view('sales.index', compact('sales'));
    }

    public function create()
    {
        $items = Item::where('quantity', '>', 0)->get();
        return view('sales.create', compact('items'));
    }

    public function store(Request $request)
{
    $items = collect($request->items)
        ->filter(fn ($item) => isset($item['selected']));

    if ($items->isEmpty()) {
        return back()->withErrors([
            'items' => 'Please select at least one product.'
        ])->withInput();
    }

    DB::transaction(function () use ($items) {

        $sale = Sale::create([
            'customer_name'   => request('customer_name'),
            'payment_method'  => request('payment_method'),
            'total_amount'    => 0,
        ]);

        $total = 0;

        foreach ($items as $itemId => $data) {

            $quantity = (int) $data['quantity'];

            if ($quantity < 1) {
                continue; // skip invalid quantities silently
            }

            $item = Item::findOrFail($itemId);

            if ($item->quantity < $quantity) {
                throw new \Exception("Low stock for {$item->name}");
            }

            $item->decrement('quantity', $quantity);

            $subtotal = $item->price * $quantity;
            $total += $subtotal;

            SaleItem::create([
                'sale_id' => $sale->id,
                'item_id' => $item->id,
                'quantity'=> $quantity,
                'price'   => $item->price,
            ]);
        }

        $sale->update(['total_amount' => $total]);
    });

    return redirect()->route('sales.index')
        ->with('success', 'Sale completed successfully');
}


}
