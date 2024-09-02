<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryPhotos extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory_photos';

    protected $fillable = ['inventory_id', 'path', 'position'];

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }
}
