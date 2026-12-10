<?php

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppGateway;
use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gateway R3 (T-504, FR-09.2): pengiriman pesan WhatsApp otomatis lewat Meta WhatsApp Cloud API.
 *
 * Memenuhi kontrak WhatsAppGateway: tidak melempar pengecualian untuk kegagalan pengiriman,
 * melainkan mengembalikan WhatsAppDelivery berstatus Gagal beserta alasan singkat (tanpa data pribadi di log).
 */
class CloudApiWhatsApp implements WhatsAppGateway
{
    /**
     * @param  array<string, string>  $templateMap
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $phoneNumberId,
        private readonly string $accessToken,
        private readonly int $timeout = 10,
        private readonly bool $useTemplate = false,
        private readonly string $languageCode = 'id',
        private readonly array $templateMap = [],
    ) {}

    public static function fromConfig(): self
    {
        /** @var array<string, mixed> $cfg */
        $cfg = (array) config('whatsapp.cloud_api', []);

        return new self(
            baseUrl: rtrim((string) ($cfg['base_url'] ?? 'https://graph.facebook.com/v21.0'), '/'),
            phoneNumberId: trim((string) ($cfg['phone_number_id'] ?? '')),
            accessToken: trim((string) ($cfg['access_token'] ?? '')),
            timeout: max(1, (int) ($cfg['timeout'] ?? 10)),
            useTemplate: (bool) ($cfg['use_template'] ?? false),
            languageCode: (string) ($cfg['language_code'] ?? 'id'),
            templateMap: is_array($cfg['templates'] ?? null) ? $cfg['templates'] : [],
        );
    }

    public function channel(): MessageChannel
    {
        return MessageChannel::Api;
    }

    public function deliver(WhatsAppMessage $message): WhatsAppDelivery
    {
        if ($this->phoneNumberId === '' || $this->accessToken === '') {
            Log::warning('whatsapp.cloud_api_unconfigured', ['template' => $message->template]);

            return new WhatsAppDelivery(
                status: MessageStatus::Gagal,
                error: 'Konfigurasi WhatsApp Cloud API belum lengkap.',
            );
        }

        $endpoint = "{$this->baseUrl}/{$this->phoneNumberId}/messages";
        $payload = $this->buildPayload($message);

        try {
            $response = Http::withToken($this->accessToken)
                ->acceptJson()
                ->timeout($this->timeout)
                ->post($endpoint, $payload);

            if ($response->successful()) {
                $reference = $response->json('messages.0.id');

                return new WhatsAppDelivery(
                    status: MessageStatus::Terkirim,
                    reference: is_string($reference) ? $reference : null,
                );
            }

            $apiError = (string) ($response->json('error.message') ?? ('HTTP '.$response->status()));
            Log::warning('whatsapp.cloud_api_rejected', [
                'template' => $message->template,
                'http_status' => $response->status(),
                'error' => $apiError,
            ]);

            return new WhatsAppDelivery(
                status: MessageStatus::Gagal,
                error: $apiError,
            );
        } catch (Throwable $e) {
            Log::error('whatsapp.cloud_api_exception', [
                'template' => $message->template,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return new WhatsAppDelivery(
                status: MessageStatus::Gagal,
                error: 'Gagal menghubungi layanan WhatsApp.',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(WhatsAppMessage $message): array
    {
        $templateName = $this->templateMap[$message->template] ?? null;

        if ($this->useTemplate && is_string($templateName) && $templateName !== '') {
            $parameters = array_values(array_map(
                static fn (string $value): array => ['type' => 'text', 'text' => $value],
                $message->vars,
            ));

            return [
                'messaging_product' => 'whatsapp',
                'to' => $message->to,
                'type' => 'template',
                'template' => [
                    'name' => $templateName,
                    'language' => ['code' => $this->languageCode],
                    'components' => [
                        [
                            'type' => 'body',
                            'parameters' => $parameters,
                        ],
                    ],
                ],
            ];
        }

        return [
            'messaging_product' => 'whatsapp',
            'to' => $message->to,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $message->text,
            ],
        ];
    }
}
