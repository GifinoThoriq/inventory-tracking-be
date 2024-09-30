<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class POLogs extends Model
{
    use HasFactory;

    protected $table = 'purchase_order_logs';

    protected $fillable = [
        'po_id',
        'message'
    ];

    public function po_inventory()
    {
        return $this->belongsTo(POInventory::class, 'po_id', 'id');
    }
}
