<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleDivision extends Model
{
    use HasFactory;

    protected $table = 'role_division';

    protected $fillable = [
        'name',
        'description'
    ];

    protected $hidden = [
        "created_at",
        "updated_at",
        'laravel_through_key'
    ];

    public function divisionMappings()
    {
        return $this->hasMany(RoleDivision::class, 'division_id', 'id');
    }

    public function roles()
    {
        return $this->hasManyThrough(
            Roles::class,
            RoleDivisionMapping::class,
            'division_id', // Foreign key on RoleDivisionMapping
            'id',               // Foreign key on Role
            'id',               // Local key on RoleDivision
            'role_id'           // Local key on RoleDivisionMapping
        );
    }
}
