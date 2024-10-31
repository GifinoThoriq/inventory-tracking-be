<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssemblyInventory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'assembly_inventory';

    protected $fillable = [
        'no_ref',
        'date',
        'description',
        'qty',
        'total_price_per_assembly',
        'total_price',
        'total_inventory_price',
        'total_inventory_price_per_assembly',
        'total_additional_items_price',
        'status'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function pic()
    {
        return $this->hasMany(AssemblyPIC::class, 'assembly_id', 'id');
    }

    public function assembly_items()
    {
        return $this->hasMany(AssemblyItems::class, 'assembly_id', 'id');
    }

    public function assembly_additional_items()
    {
        return $this->hasMany(AssemblyAdditionalItems::class, 'assembly_id', 'id');
    }

}
