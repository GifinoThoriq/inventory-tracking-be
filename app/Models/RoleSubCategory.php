<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleSubCategory extends Model
{
    use HasFactory;

    protected $table = 'role_sub_category';

    protected $fillable = [
        'category_id',
        'name'
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
    ];

    public function category()
    {
        return $this->belongsTo(RoleCategory::class, 'category_id');
    }

    public function actions()
    {
        return $this->hasMany(RoleAction::class, 'sub_category_id');
    }
}
