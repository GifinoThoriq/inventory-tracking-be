<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerAttachment extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = ['attachment_path', 'type'];

    public function attachable() {
        return $this->morphTo();
    }
}
