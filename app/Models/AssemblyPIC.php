<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssemblyPIC extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'assembly_pic';

    protected $fillable = [
        'pic_id',
        'assembly_id',
        'is_pic_internal'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function assembly()
    {
        return $this->belongsTo(AssemblyInventory::class, 'assembly_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'pic_id', 'user_id');
    }
}
