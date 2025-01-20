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
        'quotation_revision_id',
        'inventory_id',
        'dn_1',
        'dn_2',
        'qty',
        'discount',
        'discount_installation',
        'gross_margin',
        'total_price_per_product',
        'total_price_per_product_after_discount',
        'total_price_list_per_product',
        'total_price_list_per_product_after_discount',
        'unit_installation_price_after_discount',
        'total_installation_price',
        'total_installation_price_after_discount',
        'installation_gross_margin'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function quotation_revision()
    {
        return $this->belongsTo(QuotationRevision::class, 'quotation_revision_id', 'id');
    }

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }
}
