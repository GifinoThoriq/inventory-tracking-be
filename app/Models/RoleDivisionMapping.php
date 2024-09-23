<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleDivisionMapping extends Model
{
    use HasFactory;

    protected $table = 'role_division_mapping';

    protected $fillable = [
        'division_id',
        'role_id'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function role()
    {
        return $this->belongsTo(Roles::class, 'role_id');
    }

    public function roleDivision()
    {
        return $this->belongsTo(RoleDivision::class, 'role_division_id');
    }
}
