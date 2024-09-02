<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class POInventory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory_purchase_order';

    protected $fillable = [
        'inventory_id',
        'po_number',
        'po_description',
        'quantity',
        'pic'
    ];
}
