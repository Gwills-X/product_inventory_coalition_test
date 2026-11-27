<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\SaleItem;

class Sale extends Model
{
    protected $fillable = [
        'customer_name',
        'total_amount',
        'payment_method',
        'payment_status',
    ];

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }
}

