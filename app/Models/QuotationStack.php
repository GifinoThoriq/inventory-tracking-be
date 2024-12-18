<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationStack extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_stack';

    protected $fillable = [
        'quotation_id',
        'stack_slug',
        'name',
        'is_active'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];
}
