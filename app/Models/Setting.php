<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value',
        'group',
        'is_encrypted',
        'is_sensitive',
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
        'is_sensitive' => 'boolean',
    ];
}
