<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationItems extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_items';

    protected $fillable = [
        'quotation_id',
        'inventory_id',
        'dn_1',
        'dn_2',
        'qty',
        'total_price_per_product'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id', 'id');
    }

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }
}
