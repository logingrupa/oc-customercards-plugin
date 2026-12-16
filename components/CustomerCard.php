<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Components;

use Cms\Classes\ComponentBase;
use Logingrupa\CustomerCards\Classes\CardStore;
use Logingrupa\CustomerCards\Classes\Code128;
use Logingrupa\CustomerCards\Classes\CustomerProvider;
use Logingrupa\CustomerCards\Classes\PrivateResponse;
use Logingrupa\CustomerCards\Classes\Settings;
use Logingrupa\CustomerCards\Classes\Wallet\ApplePass;
use Logingrupa\CustomerCards\Classes\Wallet\GooglePass;

final class CustomerCard extends ComponentBase
{
    public string $number = '';

    public string $brand = '';

    /** @var array<array-key,mixed> */
    public array $labels = [];

    /** @var array{width:int,path:string}|null */
    public ?array $barcode = null;

    public ?string $apple = null;

    public ?string $google = null;

    /** @return array<string,string> */
    public function componentDetails(): array
    {
        return ['name' => 'Customer card', 'description' => 'Show the signed-in customer their store card.'];
    }

    public function init(): void
    {
        request()->attributes->set(PrivateResponse::FLAG, true);
    }

    public function onRun(): void
    {
        $labels = trans('logingrupa.customercards::lang.card');
        $this->labels = is_array($labels) ? $labels : [];
        $card = app(CardStore::class)->current(app(CustomerProvider::class));
        if (! $card) {
            if (! Settings::usesLinkedCards()) {
                $this->labels['missing'] = $this->labels['verification'] ?? '';
            }

            return;
        }
        $this->number = $card->number;
        $this->barcode = Code128::draw($card);
        $this->brand = Settings::get('brand');
        $this->apple = app(ApplePass::class)->available() ? route('customercards.apple', [], false) : null;
        $this->google = app(GooglePass::class)->available() ? route('customercards.google', [], false) : null;
        $this->addCss('/plugins/logingrupa/customercards/assets/card.css');
        $this->addJs('/plugins/logingrupa/customercards/assets/card.js', ['defer' => true]);
    }
}
