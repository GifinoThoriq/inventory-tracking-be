<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssemblyAdditionalItems extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'assembly_additional_items';

    protected $fillable = [
        'assembly_id',
        'product_description',
        'qty',
        'unit_id',
        'price_list',
        'discount_type',
        'discount',
        'discount_price',
        'total_product_cost',
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }
}
