<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierContactPerson extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'supplier_contact_person';

    protected $fillable = [
        'name',
        'supplier_id',
        'email',
        'nik',
        'phone',
        'wa_phone',
        'address',
        'city',
        'province',
        'country',
        'postal_code',
        'is_pic_company'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function pic()
    {
        return $this->hasMany(SupplierContactPersonPIC::class, 'contact_person_id', 'id');
    }
}
