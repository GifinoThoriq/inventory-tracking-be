<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BillingAddress extends Model
{
    use HasFactory;

    protected $table = 'billing_address';

    protected $fillable = [
        'name',
        'description',
        'address',
        'city',
        'province',
        'country',
        'postal_code',
        'maps_url'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];
}
