<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerSector extends Model
{
    use HasFactory;

    protected $table = 'customer_sector';

    protected $fillable = [
        'name',
        'description',
        'level'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function customers()
    {
        return $this->hasMany(Customer::class, 'customer_sector_id');
    }
}
