<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Tests;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Logingrupa\CustomerCards\Classes\CardStore;
use Symfony\Component\Process\Process;
use ZipArchive;

trait WalletChecks
{
    public function test_both_wallets_sign_the_current_card(): void
    {
        $dir = sys_get_temp_dir().'/wallet-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        try {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            $root = openssl_pkey_new(['private_key_bits' => 2048]);
            $issuer = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test issuer'], $root), null, $root, 1);
            $certificate = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test pass'], $key), $issuer, $root, 1, serial: 3);
            openssl_pkey_export($key, $pem);
            openssl_x509_export_to_file($certificate, $dir.'/cert.pem');
            openssl_x509_export_to_file($issuer, $dir.'/chain.pem');
            file_put_contents($dir.'/key.pem', $pem);
            file_put_contents($dir.'/icon.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M/wHwAF/gL+AVtZ1AAAAABJRU5ErkJggg=='));
            file_put_contents($dir.'/test.json', json_encode(['client_email' => 'issuer@example.invalid', 'private_key' => $pem]));
            config(['logingrupa.customercards::brand' => 'Shop', 'logingrupa.customercards::apple' => ['pass_id' => 'pass.example.test', 'team' => 'ABCDEFGHIJ', 'contact' => 'help@example.invalid', 'certificate' => $dir.'/cert.pem', 'key' => $dir.'/key.pem', 'chain' => $dir.'/chain.pem', 'icon' => $dir.'/icon.png'], 'logingrupa.customercards::google' => ['class_id' => '1234.demo', 'credentials' => $dir.'/test.json']]);
            (new CardStore)->link($this->customer, '000123456');
            $response = $this->get('/customer-cards/google?number=222222222');
            $response->assertStatus(302);
            $url = $response->headers->get('Location');
            self::assertStringStartsWith('https://pay.google.com/gp/v/save/', $url);
            $claims = JWT::decode(basename($url), new Key(openssl_pkey_get_details($key)['key'], 'RS256'));
            $object = $claims->payload->loyaltyObjects[0];
            self::assertSame('000123456', $object->barcode->value);
            self::assertSame('1234.demo', $object->classId);
            $response = $this->get('/customer-cards/apple');
            $response->assertOk()->assertHeader('Content-Type', 'application/vnd.apple.pkpass');
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            file_put_contents($dir.'/test.pkpass', $response->getContent());
            $zip = new ZipArchive;
            self::assertTrue($zip->open($dir.'/test.pkpass'));
            $manifest = $zip->getFromName('manifest.json');
            foreach (json_decode($manifest, true) as $entry => $digest) {
                self::assertSame($digest, sha1($zip->getFromName($entry)));
            }
            $pass = json_decode($zip->getFromName('pass.json'), true);
            self::assertSame('000123456', $pass['barcodes'][0]['message']);
            self::assertSame('1234.'.$pass['serialNumber'], $object->id);
            file_put_contents($dir.'/manifest', $manifest);
            file_put_contents($dir.'/signature', $zip->getFromName('signature'));
            $zip->close();
            $process = new Process(['openssl', 'cms', '-verify', '-binary', '-inform', 'DER', '-in', 'signature', '-content', 'manifest', '-noverify'], $dir);
            $process->mustRun();
            self::assertSame($manifest, $process->getOutput());
        } finally {
            foreach (glob($dir.'/*') as $path) {
                unlink($path);
            }
            rmdir($dir);
        }
    }
}
