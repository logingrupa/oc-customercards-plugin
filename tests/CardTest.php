<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Tests;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Logingrupa\CustomerCards\Classes\CardStore;
use Logingrupa\CustomerCards\Classes\Customer;
use Logingrupa\CustomerCards\Classes\CustomerProvider;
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
