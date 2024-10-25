<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UnitOfReport extends Model
{
    use HasFactory;

    protected $table = 'unit_of_report';

    protected $fillable = [
        'name',
        'description',
        'code',
        'value',
        'unit_of_measurement_id',
        'dimension'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_of_measurement_id', 'id');
    }
}
