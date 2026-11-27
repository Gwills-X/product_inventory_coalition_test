<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Model;

use App\Models\Item;  // <-- import Item model
use App\Models\Sale;  // <-- import Sale model

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'item_id',
        'quantity',
        'price'
    ];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
}
