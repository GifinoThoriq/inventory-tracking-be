<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleAction extends Model
{
    use HasFactory;

    protected $table = 'role_action';

    protected $fillable = [
        'title',
        'slug'
    ];

    protected $hidden = [
        'created_at',
        'updated_at'
    ];

    public function roles()
    {
        return $this->belongsToMany(Roles::class, 'role_mapping', 'role_action_id', 'role_id');
    }

    public function subCategory()
    {
        return $this->belongsTo(RoleSubCategory::class, 'sub_category_id');
    }
}
