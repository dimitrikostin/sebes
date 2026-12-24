<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** payload: type, user, at и подробности события */
class LogEntry extends Model
{
    use HasUlids, Sealed;

    public const UPDATED_AT = null;

    protected $table = 'logs';

    protected $guarded = ['*'];
}
