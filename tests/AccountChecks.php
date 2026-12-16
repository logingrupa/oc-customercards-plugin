<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Tests;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Logingrupa\CustomerCards\Classes\Adapter\Shopaholic;
use Lovata\Toolbox\Classes\Helper\UserHelper;
use Lovata\Toolbox\Classes\Helper\Users\RainLabUserHelper;
use RainLab\User\Classes\AuthManager;
use RainLab\User\Models\User;
use ReflectionMethod;
use ReflectionProperty;

trait AccountChecks
{
    public function test_rainlab_requires_the_current_session_and_rejects_stale_credentials(): void
    {
        $helper = UserHelper::instance();
        $property = new ReflectionProperty($helper, 'obHelper');
        $original = $property->getValue($helper);
        try {
            $property->setValue($helper, new RainLabUserHelper);
            config(['auth.defaults.guard' => 'store', 'auth.guards.store' => ['driver' => 'session', 'provider' => 'cards'],
                'auth.providers.cards' => ['driver' => 'eloquent', 'model' => User::class]]);
            $auth = new AuthManager(app());
            app()->instance('auth', $auth);
            $session = app('session.store');
            request()->setLaravelSession($session);
            $user = new User;
            $user->setRawAttributes(['id' => 17, 'is_approved' => true, 'activated_at' => '2025-01-01 11:15:00',
                'persist_code' => 'test-session', 'password' => 'test-hash']);
            $guard = $auth->guard();
            $guard->loginQuietly($user);
            $adapter = new Shopaholic;
            self::assertSame(17, $adapter->current()?->id);
            $session->put('password_hash_store', 'changed');
            self::assertNull($adapter->current());
            $session->put('password_hash_store', 'test-hash');
            self::assertSame(17, $adapter->current()?->id);
            $session->put($guard->getImpersonateName(), 'NaN');
            self::assertNull($adapter->current());
            $session->forget($guard->getImpersonateName());
            $session->forget($guard->getPersistCodeName());
            self::assertNull($adapter->current());
        } finally {
            $property->setValue($helper, $original);
        }
    }

    public function test_buddies_checks_all_throttle_rows_and_activation(): void
    {
        Schema::create('lovata_buddies_throttle', static function ($table) {
            $table->integer('user_id');
            $table->boolean('is_banned');
            $table->boolean('is_suspended');
            $table->timestamp('suspended_at')->nullable();
        });
        $user = new class extends Model {};
        $user->setRawAttributes(['id' => 17, 'name' => 'Test', 'last_name' => 'Customer', 'is_activated' => true, 'email' => 'test@example.invalid', 'phone' => '12345678']);
        $map = new ReflectionMethod(Shopaholic::class, 'customer');
        $adapter = new Shopaholic;
        self::assertSame('Test', $map->invoke($adapter, $user)->firstName);
        $user->is_activated = false;
        self::assertNull($map->invoke($adapter, $user));
        $user->is_activated = true;
        DB::table('lovata_buddies_throttle')->insert(['user_id' => 17, 'is_banned' => false, 'is_suspended' => true, 'suspended_at' => now()->subMinutes(16)]);
        self::assertNotNull($map->invoke($adapter, $user));
        self::assertSame(1, DB::table('lovata_buddies_throttle')->where('is_suspended', true)->count());
        DB::table('lovata_buddies_throttle')->update(['suspended_at' => now()]);
        self::assertNull($map->invoke($adapter, $user));
        DB::table('lovata_buddies_throttle')->update(['is_suspended' => false]);
        DB::table('lovata_buddies_throttle')->insert([['user_id' => 17, 'is_banned' => false, 'is_suspended' => false], ['user_id' => 17, 'is_banned' => true, 'is_suspended' => false]]);
        self::assertNull($map->invoke($adapter, $user));
    }

    public function test_rainlab_rejects_unverified_and_restricted_accounts(): void
    {
        $map = new ReflectionMethod(Shopaholic::class, 'customer');
        $adapter = new Shopaholic;
        $user = new User;
        $fields = ['id' => 17, 'first_name' => 'Test', 'last_name' => 'Customer', 'activated_at' => '2025-01-01 11:15:00', 'is_approved' => true, 'is_guest' => false, 'email' => 'test@example.invalid', 'phone' => '12345678'];
        $user->setRawAttributes($fields);
        self::assertSame('Test', $map->invoke($adapter, $user)->firstName);
        foreach (['activated_at' => null, 'is_guest' => true, 'is_approved' => false, 'banned_at' => '2025-03-01 11:15:00', 'deleted_at' => '2025-02-01 11:15:00'] as $name => $value) {
            $user->setRawAttributes([$name => $value] + $fields);
            self::assertNull($map->invoke($adapter, $user));
        }
    }
}
