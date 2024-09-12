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
        'wa_phone',
        'address',
        'city',
        'province',
        'country',
        'postal_code',
        'is_pic_company',
        'loyal_customer_program_id'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function pic()
    {
        return $this->hasMany(CustomerContactPersonPIC::class, 'contact_person_id', 'id');
    }

    public function customerCategory()
    {
        return $this->belongsTo(CustomerCategory::class, 'customer_category_id', 'id');
    }

    public function loyalCustomer()
    {
        return $this->belongsTo(LoyalCustomerProgram::class, 'loyal_customer_program_id', 'id');
    }
}
