<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GenerateSeed extends Command
{
    protected $signature = 'sebes:key';

    protected $description = 'Сгенерировать начальный ключ для команды sebes:admin';

    public function handle(): int
    {
        $this->line('seed_'.bin2hex(random_bytes(32)));

        return self::SUCCESS;
    }
}
