<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use HasFactory;

    protected $table = 'unit_of_measurement';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active'
    ];
}
