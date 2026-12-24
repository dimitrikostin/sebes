<?php

namespace App\Services;

use App\Models\LogEntry;
use App\Security\Vault;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class Journal
{
    public const PER_PAGE = 50;

    public function __construct(private readonly Vault $vault) {}

    /**
     * @param  list<string>  $accountIds  счета, которых касается запись
     * @param  bool  $global  показывать всем, у кого открыт журнал
     */
    public function write(string $type, array $details = [], array $accountIds = [], bool $global = false): void
    {
        $entry = new LogEntry;
        $entry->id = $entry->newUniqueId();
        $entry->is_global = $global;
        $entry->put([
            'type' => $type,
            'user' => $this->vault->user()->name(),
            'at' => now()->timestamp,
            ...$details,
        ])->save();

        foreach (array_chunk(array_unique($accountIds), 500) as $chunk) {
            DB::table('log_accounts')->insert(
                array_map(fn ($id) => ['log_id' => $entry->id, 'account_id' => $id], $chunk)
            );
        }
    }

    public function canSee(): bool
    {
        return $this->vault->isAdmin() || $this->vault->user()->data()['see_log'];
    }

    /** @return LengthAwarePaginator<int, array> */
    public function page(Ledger $ledger): LengthAwarePaginator
    {
        abort_unless($this->canSee(), 403);

        $query = LogEntry::query()->orderByDesc('seq');
        $visible = null;

        if (! $ledger->seesEverything()) {
            // Чужие счета скрыты и в журнале: и сами записи, и упоминания внутри общих записей.
            $visible = $ledger->accounts()->modelKeys();
            $query->where(fn ($q) => $q
                ->where('is_global', true)
                ->orWhereIn('id', DB::table('log_accounts')->select('log_id')->whereIn('account_id', $visible)));
        }

        return $query->paginate(self::PER_PAGE)->through(function (LogEntry $entry) use ($visible) {
            $data = $entry->data();

            if ($visible !== null && isset($data['accounts'])) {
                $data['accounts'] = array_values(array_filter(
                    $data['accounts'], fn ($a) => in_array($a['id'], $visible, true)
                ));
            }

            return ['id' => $entry->id, ...$data];
        });
    }
}
