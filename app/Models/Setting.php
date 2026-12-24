<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use Sealed;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];
}
