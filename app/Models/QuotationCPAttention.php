<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationCPAttention extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_cp_attention';

    protected $fillable = [
        'quotation_id',
        'cp_id',
        'is_attention'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

}
