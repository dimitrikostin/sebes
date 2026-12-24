<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** payload: name, ips[], all_accounts, account_ids[], see_log */
class User extends Model
{
    use HasUlids, Sealed;

    protected $guarded = ['*'];

    protected $hidden = ['lookup', 'wrapped_dek', 'wrapped_amk', 'sealed_key', 'payload'];

    public function name(): string
    {
        return $this->data()['name'];
    }

    public function hasAdminKey(): bool
    {
        return $this->wrapped_amk !== null;
    }
}
