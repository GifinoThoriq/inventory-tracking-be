<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Roles extends Model
{
    use HasFactory;

    protected $table = 'roles';

    protected $fillable = [
        'title',
        'slug',
        'status'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function roleMappings()
    {
        return $this->hasMany(RoleMapping::class, 'role_id', 'id');
    }

    public function actions()
    {
        return $this->hasManyThrough(
            RoleAction::class,    // Target model
            RoleMapping::class,   // Intermediate model
            'role_id',            // Foreign key on RoleMapping
            'slug',               // Foreign key on RoleAction (slug)
            'id',                 // Local key on Role
            'action_slug'         // Local key on RoleMapping
        );
    }

    public function employees()
    {
        return $this->hasMany(User::class, 'role_id', 'id');
    }

    public function division()
    {
        return $this->hasOneThrough(
            RoleDivision::class,         // Target model (RoleDivision)
            RoleDivisionMapping::class,  // Intermediate model (RoleDivisionMapping)
            'role_id',                   // Foreign key on RoleDivisionMapping
            'id',                        // Foreign key on RoleDivision
            'id',                        // Local key on Role
            'division_id'           // Local key on RoleDivisionMapping
        );
    }

}
