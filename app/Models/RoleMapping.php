<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleMapping extends Model
{
    use HasFactory;

    protected $table = 'role_mapping';

    protected $fillable = [
        'role_id',
        'role_action_id',
    ];
}
