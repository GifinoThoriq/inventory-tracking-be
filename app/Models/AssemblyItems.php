<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssemblyItems extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'assembly_items';

    protected $fillable = [
        'assembly_id',
        'inventory_id',
        'qty',
        'total_product_cost'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }
}
