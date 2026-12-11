<?php

namespace App\Models;

use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    use SerializesToCamelCase;

    protected $fillable = [
        'cart_id',
        'product_id',
        'quantity',
    ];

    /** cart_id is redundant (already nested under its cart) — never read by the app. */
    protected $hidden = ['cart_id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function cart()
    {
        return $this->belongsTo(Cart::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
