<?php

namespace App\Models;

use App\Security\Vault;

/** Модель, содержимое которой лежит в зашифрованном столбце payload. */
trait Sealed
{
    private ?array $opened = null;

    public function sealContext(): string
    {
        return $this->getTable().':'.$this->getKey();
    }

    public function data(): array
    {
        return $this->opened ??= app(Vault::class)->open($this->payload, $this->sealContext());
    }

    public function put(array $data): static
    {
        $this->opened = [...($this->payload === null ? [] : $this->data()), ...$data];
        $this->payload = app(Vault::class)->seal($this->opened, $this->sealContext());

        return $this;
    }
}
