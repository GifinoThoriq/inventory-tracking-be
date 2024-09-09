<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerCategory extends Model
{
    use HasFactory;

    protected $table = 'customer_category';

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
        return $this->hasMany(CustomerContactPerson::class, 'customer_category_id');
    }
}
