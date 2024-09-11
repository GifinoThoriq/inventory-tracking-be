<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerFirm extends Model
{
    use HasFactory;

    protected $table = 'customer_firm';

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
        return $this->hasMany(Customer::class, 'customer_firm_id');
    }
}
