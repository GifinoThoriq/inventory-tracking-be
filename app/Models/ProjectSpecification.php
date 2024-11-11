<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectSpecification extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'project_specification';

    protected $fillable = [
        'project_id',
        'specification'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id', 'id');
    }
}
