<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierSource extends Model
{
    use HasFactory;

    protected $table = 'supplier_source';

    protected $fillable = [
        'name',
        'description'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function suppliers()
    {
        return $this->hasMany(Supplier::class, 'supplier_source_id');
    }
}
