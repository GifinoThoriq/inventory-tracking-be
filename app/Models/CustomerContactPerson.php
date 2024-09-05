<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerContactPerson extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'customer_contact_person';

    protected $fillable = [
        'name',
        'customer_id',
        'customer_category_id',
        'email',
        'nik',
        'phone',
        'address',
        'is_pic_company'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function customerCategory()
    {
        return $this->belongsTo(CustomerCategory::class, 'customer_category_id', 'id');
    }
}
