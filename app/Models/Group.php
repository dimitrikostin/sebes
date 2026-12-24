<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** payload: name, owner */
class Group extends Model
{
    use HasUlids, Sealed;

    protected $guarded = ['*'];

    protected $hidden = ['payload'];

    public function name(): string
    {
        return $this->data()['name'];
    }

    public function owner(): string
    {
        return $this->data()['owner'];
    }
}
