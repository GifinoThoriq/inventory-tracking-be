<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierContactPersonPIC extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'supplier_cp_pic';

    protected $fillable = [
        'pic_id',
        'contact_person_id',
        'is_pic_head'
    ];

    public function contactPerson()
    {
        return $this->belongsTo(SupplierContactPerson::class, 'contact_person_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'pic_id', 'user_id');
    }
}
