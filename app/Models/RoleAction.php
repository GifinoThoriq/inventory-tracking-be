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
        'updated_at',
        'laravel_through_key'
    ];

    public function roleMappings()
    {
        return $this->hasMany(RoleMapping::class, 'action_slug', 'slug');
    }

}
