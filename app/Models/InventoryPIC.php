<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryPIC extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory_pic_internal';

    protected $fillable = [
        'pic_id',
        'inventory_id',
        'is_pic_internal'
    ];

    public function inventory()
    {
        return $this->belongsTo(Inventory::class, 'inventory_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'pic_id', 'user_id');
    }
}
