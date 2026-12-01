<?php

namespace App\Models;

class StoredImage extends Model
{
    protected $fillable = [
        'path',
        'mime',
        'size',
        'data',
    ];

    protected $hidden = [
        'data',
    ];
}
