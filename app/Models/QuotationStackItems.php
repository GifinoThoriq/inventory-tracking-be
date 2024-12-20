<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationStackItems extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_stack_items';

    protected $fillable = [
        'quotation_stack_bom_id',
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

    public function quotation_stack_bom()
    {
        return $this->belongsTo(QuotationStackBOM::class, 'quotation_stack_bom_id', 'id');
    }

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }
}
