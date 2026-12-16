<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards;

use Cms\Classes\CmsController;
use Logingrupa\CustomerCards\Classes\Adapter\Shopaholic;
use Logingrupa\CustomerCards\Classes\CustomerProvider;
use Logingrupa\CustomerCards\Classes\PrivateResponse;
use Logingrupa\CustomerCards\Components\CustomerCard;
use Logingrupa\CustomerCards\Console\LinkCard;
use System\Classes\PluginBase;

final class Plugin extends PluginBase
{
    /** @return array<string,string> */
    public function pluginDetails(): array
    {
        return ['name' => 'Customer Cards', 'description' => 'Digital store cards for customer accounts.', 'author' => 'Logingrupa', 'icon' => 'icon-credit-card'];
    }

    public function register(): void
    {
        app()->bindIf(CustomerProvider::class, Shopaholic::class);
        $this->registerConsoleCommand('customercards.link', LinkCard::class);
    }

    public function boot(): void
    {
        CmsController::extend(static function (CmsController $controller): void {
            $controller->middleware(PrivateResponse::class);
        });
    }

    /** @return array<class-string,string> */
    public function registerComponents(): array
    {
        return [CustomerCard::class => 'customerCard'];
    }
}
