<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LoyalCustomerProgram extends Model
{
    use HasFactory;

    protected $table = 'loyal_customer_program';

    protected $fillable = [
        'name',
        'description'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function customers()
    {
        return $this->hasMany(Customer::class, 'loyal_customer_program_id');
    }

    public function customerContactPerson()
    {
        return $this->hasMany(CustomerContactPerson::class, 'loyal_customer_program_id');
    }
}
