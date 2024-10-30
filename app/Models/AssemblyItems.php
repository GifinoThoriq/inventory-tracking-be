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
        'total_qty',
        'type',
        'each_product_cost',
        'total_product_cost'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    // Relationship when type is 'inventory'
    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }

    // Relationship when type is 'assembly'
    public function assemblyInventory()
    {
        return $this->belongsTo(AssemblyInventory::class, 'inventory_id', 'id');
    }

    // Accessor to return the appropriate relationship based on type
    public function getRelatedInventoryAttribute()
    {
        if ($this->type === 'inventory') {
            return $this->inventory;
        } elseif ($this->type === 'assembly') {
            return $this->assemblyInventory;
        }
        return null;
    }
}
