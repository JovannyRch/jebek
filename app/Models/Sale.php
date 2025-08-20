<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    protected $fillable = [
        'product_id',
        'user_id',
        'quantity',
        'total_price',
        'unit_price',
        'date',
        'profit',
        'folio'
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    //generate folio
    public static function generateFolio()
    {
        $lastSale = self::orderBy('created_at', 'desc')->first();
        if ($lastSale) {
            $lastFolio = $lastSale->folio;
            $newFolio = str_pad((int)$lastFolio + 1, 6, '0', STR_PAD_LEFT);
        } else {
            $newFolio = str_pad(1, 6, '0', STR_PAD_LEFT);
        }
        return $newFolio;
    }
}
