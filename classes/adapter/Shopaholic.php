<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes\Adapter;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Logingrupa\CustomerCards\Classes\Customer;
use Logingrupa\CustomerCards\Classes\CustomerProvider;
use Lovata\Toolbox\Classes\Helper\UserHelper;
use RainLab\User\Classes\SessionGuard;
use RainLab\User\Models\User;

final class Shopaholic implements CustomerProvider
{
    private const BUDDIES = 'Lovata\Buddies\Models\User';

    private function model(): ?string
    {
        if (! class_exists(UserHelper::class)) {
            return null;
        }
        $helper = UserHelper::instance();
        if (! $helper instanceof UserHelper) {
            return null;
        }
        $model = $helper->getUserModel();

        return in_array($model, [User::class, self::BUDDIES], true) && class_exists($model) ? $model : null;
    }

    public function current(): ?Customer
    {
        $model = $this->model();
        if (! $model || ! request()->hasSession() || request()->bearerToken() !== null) {
            return null;
        }
        if ($model === User::class) {
            $auth = app()->make('auth');
            $guard = $auth->guard();
            if (! $guard instanceof SessionGuard || $guard->isImpersonator() || $guard->viaBearerToken() || ! $guard->check()) {
                return null;
            }
            $user = $guard->user();
            if (! $user) {
                return null;
            }
            $session = request()->session();
            $hashKey = 'password_hash_'.$auth->getDefaultDriver();
            if ($session->exists($hashKey) && ! $this->matches($user->getAuthPassword(), $session->get($hashKey))) {
                return null;
            }
            if ($session->get($guard->getName()) !== $user->getAuthIdentifier()) {
                return null;
            }
            $key = $guard->getPersistCodeName();
            if (! is_string($key) || ! $this->matches($user->getAttribute('persist_code'), $session->get($key))) {
                return null;
            }
        } else {
            $session = request()->session();
            $pair = $session->get('buddies_user_auth');
            if ($session->has('buddies_user_auth_impersonate') || ! is_array($pair) || count($pair) !== 2
                || ! is_int($pair[0] ?? null) || $pair[0] < 1 || ! is_string($pair[1] ?? null)
                || $pair[1] === '' || ! is_subclass_of($model, Model::class)) {
                return null;
            }
            $user = $model::query()->find($pair[0]);
            if (! $this->matches($user?->getAttribute('persist_code'), $pair[1])) {
                return null;
            }
        }

        return $user instanceof $model ? $this->customer($user) : null;
    }

    private function matches(mixed $expected, mixed $actual): bool
    {
        return is_string($expected) && $expected !== '' && is_string($actual) && hash_equals($expected, $actual);
    }

    public function find(int $id): ?Customer
    {
        $model = $this->model();
        if (! $model || ! is_subclass_of($model, Model::class)) {
            return null;
        }
        $user = $model::query()->find($id);

        return $user ? $this->customer($user) : null;
    }

    private function customer(Model $user): ?Customer
    {
        $id = filter_var($user->getKey(), FILTER_VALIDATE_INT);
        if (! $id || $id < 1 || $user->getAttribute('deleted_at') !== null) {
            return null;
        }
        if ($user instanceof User) {
            if ($user->is_guest || ! $user->hasVerifiedEmail() || $user->is_approved !== true || $user->getAttribute('banned_at') !== null) {
                return null;
            }
            $provider = 'rainlab.user';
            $first = 'first_name';
        } else {
            if (! $user->getAttribute('is_activated') || $this->restricted($id)) {
                return null;
            }
            $provider = 'lovata.buddies';
            $first = 'name';
        }
        $read = static function (string $key) use ($user): string {
            $value = $user->getAttribute($key);

            return is_string($value) ? trim($value) : '';
        };

        return new Customer($provider, $id, $read($first), $read('last_name'), $read('email'), $read('phone'));
    }

    private function restricted(int $id): bool
    {
        return DB::table('lovata_buddies_throttle')->where('user_id', $id)
            ->where(fn (Builder $query) => $query->where('is_banned', true)
                ->orWhere(fn (Builder $row) => $row->where('is_suspended', true)
                    ->where(fn (Builder $time) => $time->whereNull('suspended_at')
                        ->orWhere('suspended_at', '>', now()->subMinutes(15)))))
            ->exists();
    }
}
