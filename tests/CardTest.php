<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Tests;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Logingrupa\CustomerCards\Classes\CardStore;
use Logingrupa\CustomerCards\Classes\Customer;
use Logingrupa\CustomerCards\Classes\CustomerProvider;
use Logingrupa\CustomerCards\Classes\OneCClient;
use Logingrupa\CustomerCards\Classes\PrivateResponse;
use Logingrupa\CustomerCards\Components\CustomerCard;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require_once __DIR__.'/WalletChecks.php';
require_once __DIR__.'/AccountChecks.php';
final class CardTest extends \PluginTestCase
{
    use AccountChecks;
    use WalletChecks;

    protected $autoMigrate = false;

    protected $autoRegister = false;

    private Customer $customer;

    private CustomerProvider $provider;

    public function createApplication()
    {
        $app = parent::createApplication();
        if ($app['db']->getDefaultConnection() !== 'sqlite' || $app['db']->connection()->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('Expected in-memory SQLite');
        }
        $app['system.sites']->resetCache();
        $this->app = $app;
        $this->migrateModules();

        return $app;
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->loadPlugin('Logingrupa.CustomerCards');
        config(['logingrupa.customercards::mode' => 'linked']);
        (require __DIR__.'/../updates/create_cards_table.php')->up();
        $this->customer = new Customer('store', 12, 'Test', 'Customer', 'test@example.invalid', '+123456789');
        $this->provider = new class($this->customer) implements CustomerProvider
        {
            public function __construct(public ?Customer $customer) {}

            public function current(): ?Customer
            {
                return $this->customer;
            }

            public function find(int $id): ?Customer
            {
                return $this->customer?->id === $id ? $this->customer : null;
            }
        };
        app()->instance(CustomerProvider::class, $this->provider);
        require __DIR__.'/../routes.php';
    }

    public function tearDown(): void
    {
        (require __DIR__.'/../updates/create_cards_table.php')->down();
        DB::disconnect();
        parent::tearDown();
    }

    public function test_standalone_configuration_defaults_to_linked_cards(): void
    {
        $config = require __DIR__.'/../config/config.php';
        self::assertSame('linked', $config['mode']);
    }

    public function test_account_numbers_are_stable_and_distinct_without_storage_or_lookup(): void
    {
        config(['logingrupa.customercards::mode' => 'account']);
        Http::fake();
        $store = new CardStore;
        DB::enableQueryLog();
        try {
            foreach ([
                ['3', 'rainlab.user', 1, '310047938706'],
                ['3', 'rainlab.user', 12, '310218283199'],
                ['3', 'rainlab.user', 13, '310233769062'],
                ['3', 'lovata.buddies', 12, '320218283199'],
                ['4', 'rainlab.user', 12, '410218283199'],
                ['4', 'rainlab.user', 9999999999, '410016966980'],
            ] as [$prefix, $provider, $id, $expected]) {
                config(['logingrupa.customercards::prefix' => $prefix]);
                $this->provider->customer = new Customer($provider, $id, '', '', '', '');
                $card = $store->current($this->provider);
                self::assertSame($expected, $card?->number);
                self::assertEquals($card, $store->current($this->provider));
                $serials[] = $card->serial;
            }
            self::assertCount(6, array_unique($serials));
            self::assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $this->provider->customer = null;
        self::assertNull($store->current($this->provider));
        Http::assertNothingSent();
    }

    public function test_unsupported_accounts_and_settings_hide_cards_and_deny_wallet_access(): void
    {
        foreach ([
            ['account', '3', 'other', 12],
            ['account', '3', 'rainlab.user', 0],
            ['account', '3', 'rainlab.user', 10000000000],
            ['account', '34', 'rainlab.user', 12],
            ['account', 'x', 'rainlab.user', 12],
            ['disabled', '3', 'rainlab.user', 12],
            ['unknown', '3', 'rainlab.user', 12],
        ] as [$mode, $prefix, $provider, $id]) {
            config(['logingrupa.customercards::mode' => $mode, 'logingrupa.customercards::prefix' => $prefix]);
            $this->provider->customer = new Customer($provider, $id, '', '', '', '');
            $component = new CustomerCard;
            $component->onRun();
            self::assertNull($component->barcode);
            self::assertNotEmpty($component->labels['missing']);
            self::assertSame($component->labels['verification'], $component->labels['missing']);
            foreach (['apple', 'google'] as $wallet) {
                $this->get('/customer-cards/'.$wallet)->assertForbidden();
            }
        }
    }

    public function test_account_mode_disables_linking_and_lookup(): void
    {
        config(['logingrupa.customercards::mode' => 'account', 'logingrupa.customercards::prefix' => '3']);
        Http::fake();
        foreach ([false, true] as $apply) {
            $this->artisan('cards:link', ['user' => '12', '--apply' => $apply])
                ->expectsOutput('Card linking is disabled.')->assertFailed();
        }
        self::assertNull((new OneCClient)->lookup($this->customer));
        Http::assertNothingSent();
        $this->expectException(\LogicException::class);
        (new CardStore)->link($this->customer, '000123456');
    }

    public function test_card_is_unique_and_scoped_to_the_current_provider_and_user(): void
    {
        $store = new CardStore;
        $store->link($this->customer, '000123456');
        self::assertSame('000123456', $store->current($this->provider)->number);
        foreach ([['other', 12], ['store', 13]] as [$provider,$id]) {
            $this->provider->customer = new Customer($provider, $id, '', '', '', '');
            self::assertNull($store->current($this->provider));
        }
        $this->expectException(UniqueConstraintViolationException::class);
        $store->link($this->provider->customer, '000123456');
    }

    public function test_page_headers_and_guest_protection(): void
    {
        $middleware = new PrivateResponse;
        $request = request();
        $next = fn () => new Response('', 200, ['Vary' => 'User-Agent']);
        $plain = $middleware->handle($request, $next);
        self::assertFalse($plain->headers->hasCacheControlDirective('no-store'));
        $component = new CustomerCard;
        $component->init();
        $private = $middleware->handle($request, $next);
        self::assertTrue($private->headers->hasCacheControlDirective('no-store'));
        self::assertSame(['User-Agent', 'Cookie'], $private->getVary());
        $component->onRun();
        self::assertNull($component->barcode);
        self::assertNotEmpty($component->labels['missing']);
    }

    public function test_wallet_routes_never_accept_another_accounts_id(): void
    {
        (new CardStore)->link($this->customer, '000123456');
        $this->provider->customer = null;
        foreach (['apple', 'google'] as $name) {
            $response = $this->get('/customer-cards/'.$name.'?user=12');
            $response->assertForbidden()->assertHeader('Vary', 'Cookie');
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $response->assertDontSee('000123456');
        }
    }

    public function test_link_is_preview_only_until_applied(): void
    {
        $token = tempnam(sys_get_temp_dir(), 'token');
        try {
            file_put_contents($token, bin2hex(random_bytes(32)));
            config(['logingrupa.customercards::lookup_url' => 'https://example.invalid/v1/card/lookup', 'logingrupa.customercards::token_file' => $token]);
            Http::preventStrayRequests();
            Http::fake(['example.invalid/*' => Http::response(['number' => '000123456'])]);
            $this->artisan('cards:link', ['user' => '12'])->expectsOutput('Preview only. Card ending in 456')->assertSuccessful();
            self::assertSame(0, DB::table('logingrupa_customercards_cards')->count());
            $this->artisan('cards:link', ['user' => '12', '--apply' => true])->assertSuccessful();
            $this->artisan('cards:link', ['user' => '12', '--apply' => true])->assertFailed();
            self::assertSame('000123456', (new CardStore)->current($this->provider)->number);
            Http::assertSent(fn ($request) => $request->data() === ['firstName' => 'Test', 'lastName' => 'Customer', 'email' => 'test@example.invalid', 'phone' => '123456789']);
        } finally {
            unlink($token);
        }
    }

    public function test_component_prints_the_exact_number_and_hides_unconfigured_wallets(): void
    {
        (new CardStore)->link($this->customer, '000123456');
        config(['logingrupa.customercards::apple' => [], 'logingrupa.customercards::google' => []]);
        $component = new CustomerCard;
        $component->onRun();
        $twig = new Environment(new FilesystemLoader(__DIR__.'/../components/customercard'), ['strict_variables' => true]);
        $component->setProperty('cardLogo', '/images/brand.svg');
        $html = $twig->render('default.htm', ['__SELF__' => $component]);
        self::assertStringContainsString('/images/brand.svg', $html);
        self::assertStringContainsString('000123456', $html);
        self::assertStringContainsString('data-code', $html);
        self::assertStringNotContainsString('href=', $html);
        self::assertLessThan(8000, filesize(__DIR__.'/../assets/card.css'));
        self::assertLessThan(1500, strlen(gzencode(file_get_contents(__DIR__.'/../assets/card.js'))));
    }
}
