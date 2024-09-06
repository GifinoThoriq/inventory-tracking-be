<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierPIC extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'supplier_pic';

    protected $fillable = [
        'pic_id',
        'supplier_id',
        'is_pic_internal'
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'pic_id', 'user_id');
    }
}
