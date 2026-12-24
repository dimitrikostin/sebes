<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Security\IpList;
use App\Services\Users;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateFirstAdmin extends Command
{
    protected $signature = 'sebes:admin
        {key? : Начальный ключ из sebes:key. Можно передать в переменной SEBES_SEED_KEY или ввести по запросу}
        {--name=admin : Имя админа}
        {--ip=* : Разрешённый IP или подсеть, можно указать несколько раз}
        {--out= : Записать ключ доступа в этот файл (права 0600), не выводя на экран}
        {--if-missing : Не считать ошибкой, если админ уже создан}';

    protected $description = 'Создать первого админа и выдать его ключ доступа';

    public function handle(Users $users): int
    {
        if (User::query()->exists()) {
            if ($this->option('if-missing')) {
                $this->info('Админ уже создан, ничего не изменено.');

                return self::SUCCESS;
            }
            $this->error('Админ уже создан. Остальных пользователей добавляют в самой админке.');

            return self::FAILURE;
        }

        $seed = $this->argument('key') ?: getenv('SEBES_SEED_KEY');
        if (! $seed && $this->input->isInteractive()) {
            $seed = $this->secret('Начальный ключ (php artisan sebes:key)');
        }
        if (! is_string($seed) || strlen(trim($seed)) < 32) {
            $this->error('Нужен начальный ключ не короче 32 символов. Создайте его: php artisan sebes:key');

            return self::FAILURE;
        }

        // Файл создаём до записи в базу: иначе при ошибке ключ был бы потерян.
        $handle = null;
        if ($out = $this->option('out')) {
            $mask = umask(0077);
            $handle = @fopen($out, 'x');
            umask($mask);
            if (! $handle) {
                $this->error("Не удалось создать файл $out (возможно, он уже есть).");

                return self::FAILURE;
            }
        }

        try {
            $key = $users->bootstrap(
                $this->option('name'), trim($seed), IpList::parse(implode("\n", $this->option('ip')))
            )->reveal();
        } catch (\Throwable $e) {
            if ($handle) {
                fclose($handle);
                unlink($out);
            }
            if ($e instanceof ValidationException) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            throw $e;
        }

        if ($handle) {
            fwrite($handle, $key.PHP_EOL);
            fclose($handle);
            $this->info("Админ создан. Ключ доступа записан в $out");
        } else {
            $this->info('Админ создан. Ключ доступа:');
            $this->newLine();
            $this->line($key);
            $this->newLine();
        }
        $this->warn('Сохраните ключ в надёжном месте. Восстановить его нельзя, поэтому сразу заведите второго админа.');

        return self::SUCCESS;
    }
}
