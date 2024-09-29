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
        'po_number',
        'description',
        'total_price',
        'additional_cost',
        'date',
        'supplier_id',
        'status'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function pic()
    {
        return $this->hasMany(POInventoryPIC::class, 'po_id', 'id');
    }

    public function po_items()
    {
        return $this->hasMany(POItems::class, 'po_id', 'id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function logs()
    {
        return $this->hasMany(POLogs::class, 'po_id', 'id');
    }
}
