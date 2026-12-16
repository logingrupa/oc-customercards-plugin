<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Classes\Wallet;

use Logingrupa\CustomerCards\Classes\Card;
use Logingrupa\CustomerCards\Classes\Settings;
use RuntimeException;
use ZipArchive;

final class ApplePass
{
    public function available(): bool
    {
        foreach (['certificate', 'key', 'chain', 'icon'] as $name) {
            if (! Settings::file('apple.'.$name)) {
                return false;
            }
        }

        return str_starts_with(Settings::get('apple.pass_id'), 'pass.') && Settings::get('apple.team') !== '' && Settings::get('apple.contact') !== '';
    }

    public function issue(Card $card): string
    {
        if (! $this->available()) {
            throw new RuntimeException('Incomplete signing settings');
        }
        $icon = Settings::read('apple.icon');
        if (! str_starts_with($icon, "\x89PNG\r\n\x1a\n")) {
            throw new RuntimeException('Invalid icon');
        }
        $files = ['pass.json' => $this->payload($card), 'icon.png' => $icon, 'icon@2x.png' => $icon, 'icon@3x.png' => $icon];
        $files['manifest.json'] = json_encode(array_map('sha1', $files), JSON_THROW_ON_ERROR);
        $folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.bin2hex(random_bytes(16));
        if (! mkdir($folder, 0700)) {
            throw new RuntimeException('Temporary folder unavailable');
        }
        $manifest = $folder.'/manifest';
        $signature = $folder.'/signature';
        $archive = $folder.'/card.pkpass';
        try {
            if (! file_put_contents($manifest, $files['manifest.json']) || ! openssl_cms_sign($manifest, $signature, Settings::read('apple.certificate'), Settings::read('apple.key'), null, OPENSSL_CMS_BINARY | OPENSSL_CMS_DETACHED, OPENSSL_ENCODING_DER, Settings::file('apple.chain'))) {
                throw new RuntimeException('Signing failed');
            }
            $files['signature'] = file_get_contents($signature) ?: throw new RuntimeException('Missing signature');
            $zip = new ZipArchive;
            if ($zip->open($archive, ZipArchive::CREATE) !== true) {
                throw new RuntimeException('Cannot open archive');
            }
            try {
                foreach ($files as $name => $content) {
                    if (! $zip->addFromString($name, $content)) {
                        throw new RuntimeException('Packaging failed');
                    }
                }
            } finally {
                $zip->close();
            }

            return file_get_contents($archive) ?: throw new RuntimeException('Missing pass');
        } finally {
            foreach ([$archive, $signature, $manifest] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($folder);
        }
    }

    private function payload(Card $card): string
    {
        $codes = [];
        foreach (['PKBarcodeFormatCode128', 'PKBarcodeFormatQR'] as $format) {
            $codes[] = ['format' => $format, 'message' => $card->number, 'messageEncoding' => 'iso-8859-1', 'altText' => $card->number];
        }

        return json_encode(['formatVersion' => 1, 'passTypeIdentifier' => Settings::get('apple.pass_id'), 'teamIdentifier' => Settings::get('apple.team'), 'serialNumber' => $card->serial,
            'organizationName' => Settings::get('brand'), 'logoText' => Settings::get('brand'), 'description' => Settings::get('brand').' membership',
            'backgroundColor' => 'rgb(16, 20, 16)', 'foregroundColor' => 'rgb(255, 255, 255)', 'labelColor' => 'rgb(188, 227, 140)',
            'sharingProhibited' => true, 'barcodes' => $codes, 'storeCard' => ['secondaryFields' => [['key' => 'number', 'label' => 'ID', 'value' => $card->number]], 'backFields' => [['key' => 'support', 'label' => 'Contact', 'value' => Settings::get('apple.contact')]]]], JSON_THROW_ON_ERROR);
    }
}
