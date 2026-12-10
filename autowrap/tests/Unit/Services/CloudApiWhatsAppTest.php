<?php

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Services\WhatsApp\CloudApiWhatsApp;
use App\Services\WhatsApp\WhatsAppMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

it('mengembalikan saluran Api pada CloudApiWhatsApp', function () {
    $gateway = new CloudApiWhatsApp(
        baseUrl: 'https://graph.facebook.com/v21.0',
        phoneNumberId: '1234567890',
        accessToken: 'secret-token',
    );

    expect($gateway->channel())->toBe(MessageChannel::Api);
});

it('mengirim pesan teks ke Meta Cloud API dan mengembalikan Terkirim beserta referensi wamid (T-504)', function () {
    Http::fake([
        'https://graph.facebook.com/v21.0/998877/messages' => Http::response([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => 'wamid.HBgNNjI4MTIz']],
        ], 200),
    ]);

    $gateway = new CloudApiWhatsApp(
        baseUrl: 'https://graph.facebook.com/v21.0',
        phoneNumberId: '998877',
        accessToken: 'token-valid',
    );

    $delivery = $gateway->deliver(new WhatsAppMessage(
        to: '6281234567890',
        template: 'selesai',
        vars: ['name' => 'Budi', 'plate' => 'D 1234 ABC', 'link' => 'http://localhost/status/abc'],
        text: 'Halo Budi, mobil D 1234 ABC sudah selesai.',
    ));

    expect($delivery->status)->toBe(MessageStatus::Terkirim)
        ->and($delivery->reference)->toBe('wamid.HBgNNjI4MTIz')
        ->and($delivery->link)->toBeNull()
        ->and($delivery->error)->toBeNull();

    Http::assertSent(function ($request): bool {
        return $request->url() === 'https://graph.facebook.com/v21.0/998877/messages'
            && $request->hasHeader('Authorization', 'Bearer token-valid')
            && $request['messaging_product'] === 'whatsapp'
            && $request['to'] === '6281234567890'
            && $request['type'] === 'text';
    });
});

it('mendukung payload templat terstruktur saat useTemplate aktif', function () {
    Http::fake([
        'https://graph.facebook.com/v21.0/998877/messages' => Http::response([
            'messages' => [['id' => 'wamid.TPL1']],
        ], 200),
    ]);

    $gateway = new CloudApiWhatsApp(
        baseUrl: 'https://graph.facebook.com/v21.0',
        phoneNumberId: '998877',
        accessToken: 'token-valid',
        useTemplate: true,
        languageCode: 'id',
        templateMap: ['selesai' => 'mobil_selesai'],
    );

    $delivery = $gateway->deliver(new WhatsAppMessage(
        to: '6281234567890',
        template: 'selesai',
        vars: ['plate' => 'D 1234 ABC', 'link' => 'http://localhost/status/abc'],
        text: 'Halo Budi',
    ));

    expect($delivery->status)->toBe(MessageStatus::Terkirim);

    Http::assertSent(fn ($request): bool => $request['type'] === 'template'
        && $request['template']['name'] === 'mobil_selesai'
        && $request['template']['language']['code'] === 'id'
        && count($request['template']['components'][0]['parameters']) === 2);
});

it('mengembalikan Gagal tanpa melempar pengecualian saat kredensial kosong, API menolak, atau koneksi putus', function () {
    $unconfigured = new CloudApiWhatsApp('https://graph.facebook.com/v21.0', '', '');
    $msg = new WhatsAppMessage('6281234567890', 'selesai', [], 'Halo');

    expect($unconfigured->deliver($msg)->status)->toBe(MessageStatus::Gagal);

    Http::fake([
        'https://graph.facebook.com/v21.0/111/messages' => Http::response([
            'error' => ['message' => 'Invalid OAuth access token'],
        ], 401),
        'https://graph.facebook.com/v21.0/222/messages' => fn () => throw new ConnectionException('Timeout'),
    ]);

    $rejected = (new CloudApiWhatsApp('https://graph.facebook.com/v21.0', '111', 'bad'))->deliver($msg);
    expect($rejected->status)->toBe(MessageStatus::Gagal)
        ->and($rejected->error)->toContain('Invalid OAuth');

    $networkFail = (new CloudApiWhatsApp('https://graph.facebook.com/v21.0', '222', 'tok'))->deliver($msg);
    expect($networkFail->status)->toBe(MessageStatus::Gagal)
        ->and($networkFail->error)->not->toBeNull();
});
