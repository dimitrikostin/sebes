<?php

namespace App\Models;

use App\Support\Amount;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** payload: name, direction (in|out), rate, owner, group (id или null) */
class Account extends Model
{
    use HasUlids, Sealed, SoftDeletes;

    protected $guarded = ['*'];

    protected $hidden = ['payload'];

    public function name(): string
    {
        return $this->data()['name'];
    }

    public function direction(): string
    {
        return $this->data()['direction'];
    }

    public function rate(): string
    {
        return $this->data()['rate'];
    }

    public function owner(): string
    {
        return $this->data()['owner'];
    }

    public function groupId(): ?string
    {
        // У счетов, созданных до появления групп, этого поля нет.
        return $this->data()['group'] ?? null;
    }

    /** @param array{in: string, out: string} $costs */
    public function result(array $costs): ?string
    {
        return Amount::result($costs[$this->direction()], $this->rate());
    }
}
