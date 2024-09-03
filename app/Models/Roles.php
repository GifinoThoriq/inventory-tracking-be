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
        'slug'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function actions()
    {
        return $this->belongsToMany(RoleAction::class, 'role_mapping', 'role_id', 'role_action_id');
    }

    public function subCategories()
    {
        return $this->hasManyThrough(
            RoleSubCategory::class,
            RoleAction::class,
            'id', // Foreign key on RoleAction table
            'id', // Foreign key on RoleSubCategory table
            'id', // Local key on Role table
            'sub_category_id'
        );
    }

    public function categories()
    {
        return $this->hasManyThrough(
            RoleCategory::class,
            RoleSubCategory::class,
            'id', // Foreign key on RoleSubCategory table
            'id', // Foreign key on RoleCategory table
            'id', // Local key on Role table
            'category_id' // Local key on RoleSubCategory table
        );
    }
}
