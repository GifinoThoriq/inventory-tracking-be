<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleCategory extends Model
{
    use HasFactory;

    protected $table = 'role_category';

    protected $fillable = [
        'nav_name'
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function subCategories()
    {
        return $this->hasMany(RoleSubCategory::class, 'category_id');
    }
    
}
