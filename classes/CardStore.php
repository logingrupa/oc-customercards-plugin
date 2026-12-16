<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;

final class CardStore
{
    private const TABLE = 'logingrupa_customercards_cards';

    public function current(CustomerProvider $customers): ?Card
    {
        $customer = $customers->current();
        if (! $customer) {
            return null;
        }
        if (Settings::get('mode') === 'account') {
            return AccountCard::generate($customer, Settings::get('prefix'));
        }
        if (! Settings::usesLinkedCards() || ! Schema::hasTable(self::TABLE)) {
            return null;
        }
        $row = DB::table(self::TABLE)->where('provider', $customer->provider)->where('user_id', $customer->id)->first(['serial', 'number']);

        return $row && is_string($row->serial) && is_string($row->number) ? new Card($row->serial, $row->number) : null;
    }

    public function link(Customer $customer, string $number): void
    {
        if (! Settings::usesLinkedCards()) {
            throw new LogicException('Card linking is disabled.');
        }
        $card = new Card(Str::uuid()->toString(), $number);
        DB::table(self::TABLE)->insert(['serial' => $card->serial, 'number' => $card->number, 'provider' => $customer->provider, 'user_id' => $customer->id, 'created_at' => now()]);
    }
}
