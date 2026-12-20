<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Infrastructure;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Envoi automatique de messages par l'API WhatsApp Business de Meta (Cloud API).
 *
 * WhatsApp n'autorise un premier message d'une entreprise vers un client qu'avec un modèle
 * (« template ») approuvé par Meta. Le modèle attendu a deux variables dans son corps :
 * {{1}} = nom du produit, {{2}} = lien vers la fiche produit. Voir config/services.php
 * (whatsapp_cloud) et deploy/README.md.
 *
 * Non configuré (jeton ou identifiant du numéro absent) : les alertes sont envoyées à la main
 * depuis l'admin (Ventes → Alertes stock).
 */
class WhatsAppCloudClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.whatsapp_cloud.token'))
            && filled(config('services.whatsapp_cloud.phone_number_id'))
            && filled(config('services.whatsapp_cloud.stock_alert_template'));
    }

    /**
     * @param  list<string>  $bodyParameters
     * @return string identifiant du message chez WhatsApp
     *
     * @throws RuntimeException si l'envoi est refusé
     */
    public function sendTemplate(string $to, string $template, string $language, array $bodyParameters): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('API WhatsApp Cloud non configurée.');
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            config('services.whatsapp_cloud.api_version', 'v23.0'),
            config('services.whatsapp_cloud.phone_number_id'),
        );

        $response = Http::withToken((string) config('services.whatsapp_cloud.token'))
            ->acceptJson()
            ->timeout(15)
            ->post($url, [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => $language],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(
                            fn (string $text) => ['type' => 'text', 'text' => $text],
                            $bodyParameters,
                        ),
                    ]],
                ],
            ]);

        if ($response->failed()) {
            $error = $response->json('error.message') ?? $response->body();
            throw new RuntimeException(sprintf('WhatsApp Cloud API (%d) : %s', $response->status(), mb_substr((string) $error, 0, 300)));
        }

        return (string) $response->json('messages.0.id', '');
    }
}
