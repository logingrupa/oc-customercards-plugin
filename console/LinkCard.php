<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Console;

use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Logingrupa\CustomerCards\Classes\CardStore;
use Logingrupa\CustomerCards\Classes\CustomerProvider;
use Logingrupa\CustomerCards\Classes\OneCClient;
use Logingrupa\CustomerCards\Classes\Settings;
use Throwable;

final class LinkCard extends Command
{
    protected $signature = 'cards:link {user : Verified store user ID} {--apply : Save after staff verification}';

    protected $description = 'Preview a verified customer match from a private 1C gateway';

    protected $help = <<<'HELP'
Add [customerCard] to a CMS account page and render {% component 'customerCard' %}.
For RainLab User v3 include its session component and supply a phone attribute.
Bind CustomerProvider in the container to replace the Shopaholic adapter.

Linked mode uses stored cards. To generate identifiers for verified accounts,
set logingrupa.customercards::mode to account and ::prefix to one digit.
Keep the prefix stable and unique per shop. These numbers identify accounts
and cannot prove ownership. Account mode disables linking and 1C lookup.

Set CUSTOMER_CARDS_LOOKUP_URL to the complete HTTPS lookup endpoint.
CUSTOMER_CARDS_TOKEN_FILE points to a private file outside the application
containing a 256-bit bearer token in hex or unpadded base64url.
The gateway receives POST JSON with firstName, lastName, email and phone strings.
Require all fields to match one active card. Respond with 200 {"number":"000123456"}
or 404 for no unique match. Return 503 on failure. Preserve leading zeros.
Check the account and card at the counter before running again with --apply.

Set CUSTOMER_CARDS_BRAND for display. Configure optional wallet providers
using the CUSTOMER_CARDS_ prefix and private files outside the application.
Apple needs PASS_ID, TEAM, CONTACT, CERT (PEM), KEY (PEM), WWDR (PEM) and ICON (PNG).
Google needs GOOGLE_CLASS (issuer.class) and GOOGLE_CREDENTIALS (service account JSON).
HELP;

    public function handle(CustomerProvider $customers, OneCClient $client, CardStore $store): int
    {
        if (! Settings::usesLinkedCards()) {
            $this->error('Card linking is disabled.');

            return self::FAILURE;
        }
        $id = filter_var($this->argument('user'), FILTER_VALIDATE_INT);
        if (! $id || $id < 1) {
            return self::INVALID;
        }
        try {
            $customer = $customers->find($id);
            $number = $customer ? $client->lookup($customer) : null;
            if (! $customer || ! $number) {
                $this->error('No unique verified match.');

                return self::FAILURE;
            }
            if (! $this->option('apply')) {
                $this->info('Preview only. Card ending in '.substr($number, -3));

                return self::SUCCESS;
            }
            if ($customers->find($id) != $customer) {
                $this->error('Account changed. Check again.');

                return self::FAILURE;
            }
            $store->link($customer, $number);
            $this->info('Card linked.');

            return self::SUCCESS;
        } catch (UniqueConstraintViolationException) {
            $this->error('Card or account already linked.');
        } catch (Throwable) {
            $this->error('Link failed. Check gateway and database settings.');
        }

        return self::FAILURE;
    }
}
