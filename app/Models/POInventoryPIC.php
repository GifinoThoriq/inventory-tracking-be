<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class POInventoryPIC extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'purchase_order_pic_internal';

    protected $fillable = [
        'pic_id',
        'po_id',
        'is_pic_internal'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function po_inventory()
    {
        return $this->belongsTo(POInventory::class, 'po_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'pic_id', 'user_id');
    }
}
