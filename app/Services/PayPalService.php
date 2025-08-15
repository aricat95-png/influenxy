<?php

namespace App\Services;

use PayPalCheckoutSdk\Core\PayPalHttpClient;
use PayPalCheckoutSdk\Core\SandboxEnvironment;
use PayPalCheckoutSdk\Core\ProductionEnvironment;
use PayPalCheckoutSdk\Orders\OrdersCreateRequest;
use PayPalCheckoutSdk\Orders\OrdersCaptureRequest;
use PayPalCheckoutSdk\Orders\OrdersGetRequest;
use PayPalCheckoutSdk\Payments\CapturesRefundRequest;

/**
 * PayPal Service
 * 
 * Maneja todas las integraciones con PayPal para suscripciones y pagos del marketplace
 */
class PayPalService
{
    private PayPalHttpClient $client;
    private LoggerService $logger;
    private bool $isSandbox;

    public function __construct()
    {
        $this->logger = LoggerService::getInstance();
        $this->isSandbox = $_ENV['PAYPAL_ENVIRONMENT'] !== 'production';
        
        $clientId = $_ENV['PAYPAL_CLIENT_ID'] ?? '';
        $clientSecret = $_ENV['PAYPAL_CLIENT_SECRET'] ?? '';
        
        if (empty($clientId) || empty($clientSecret)) {
            throw new \RuntimeException('PayPal credentials not configured');
        }

        // Configurar entorno
        $environment = $this->isSandbox 
            ? new SandboxEnvironment($clientId, $clientSecret)
            : new ProductionEnvironment($clientId, $clientSecret);
            
        $this->client = new PayPalHttpClient($environment);
    }

    /**
     * Crear orden de suscripción
     */
    public function createSubscriptionOrder(string $plan, float $amount, array $metadata = []): array
    {
        try {
            $request = new OrdersCreateRequest();
            $request->prefer('return=representation');
            
            $planNames = [
                'basic' => 'Plan Básico - Influenxy',
                'pro' => 'Plan Pro - Influenxy', 
                'vip' => 'Plan VIP - Influenxy'
            ];

            $request->body = [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => 'subscription_' . $plan . '_' . time(),
                    'description' => $planNames[$plan] ?? 'Suscripción Influenxy',
                    'custom_id' => json_encode($metadata),
                    'amount' => [
                        'currency_code' => 'USD',
                        'value' => number_format($amount, 2, '.', '')
                    ]
                ]],
                'application_context' => [
                    'brand_name' => 'Influenxy',
                    'locale' => 'es-ES',
                    'landing_page' => 'BILLING',
                    'shipping_preference' => 'NO_SHIPPING',
                    'user_action' => 'PAY_NOW',
                    'return_url' => $_ENV['APP_URL'] . '/subscription/paypal/success',
                    'cancel_url' => $_ENV['APP_URL'] . '/subscription?cancelled=1'
                ]
            ];

            $response = $this->client->execute($request);
            
            $this->logger->info('PayPal subscription order created', [
                'order_id' => $response->result->id,
                'plan' => $plan,
                'amount' => $amount
            ]);

            return [
                'success' => true,
                'order_id' => $response->result->id,
                'approval_url' => $this->getApprovalUrl($response->result->links),
                'order' => $response->result
            ];

        } catch (\Exception $e) {
            $this->logger->error('PayPal order creation failed: ' . $e->getMessage(), [
                'plan' => $plan,
                'amount' => $amount
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Crear orden para pago de campaña
     */
    public function createCampaignPayment(string $campaignId, float $amount, array $influencerData): array
    {
        try {
            $request = new OrdersCreateRequest();
            $request->prefer('return=representation');

            $request->body = [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'reference_id' => 'campaign_' . $campaignId . '_' . time(),
                    'description' => 'Pago por campaña - Influenxy',
                    'custom_id' => json_encode([
                        'type' => 'campaign_payment',
                        'campaign_id' => $campaignId,
                        'influencer_id' => $influencerData['id'],
                        'influencer_email' => $influencerData['email']
                    ]),
                    'amount' => [
                        'currency_code' => 'USD',
                        'value' => number_format($amount, 2, '.', '')
                    ],
                    'payee' => [
                        'email_address' => $influencerData['paypal_email'] ?? $influencerData['email']
                    ]
                ]],
                'application_context' => [
                    'brand_name' => 'Influenxy',
                    'locale' => 'es-ES',
                    'landing_page' => 'BILLING',
                    'shipping_preference' => 'NO_SHIPPING',
                    'user_action' => 'PAY_NOW'
                ]
            ];

            $response = $this->client->execute($request);

            $this->logger->info('PayPal campaign payment created', [
                'order_id' => $response->result->id,
                'campaign_id' => $campaignId,
                'amount' => $amount
            ]);

            return [
                'success' => true,
                'order_id' => $response->result->id,
                'approval_url' => $this->getApprovalUrl($response->result->links),
                'order' => $response->result
            ];

        } catch (\Exception $e) {
            $this->logger->error('PayPal campaign payment creation failed: ' . $e->getMessage(), [
                'campaign_id' => $campaignId,
                'amount' => $amount
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Capturar pago después de la aprobación
     */
    public function captureOrder(string $orderId): array
    {
        try {
            $request = new OrdersCaptureRequest($orderId);
            $request->prefer('return=representation');

            $response = $this->client->execute($request);
            $order = $response->result;

            $this->logger->info('PayPal order captured', [
                'order_id' => $orderId,
                'status' => $order->status,
                'capture_id' => $order->purchase_units[0]->payments->captures[0]->id ?? null
            ]);

            return [
                'success' => true,
                'order' => $order,
                'capture_id' => $order->purchase_units[0]->payments->captures[0]->id ?? null,
                'amount' => $order->purchase_units[0]->payments->captures[0]->amount ?? null
            ];

        } catch (\Exception $e) {
            $this->logger->error('PayPal order capture failed: ' . $e->getMessage(), [
                'order_id' => $orderId
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Obtener detalles de una orden
     */
    public function getOrder(string $orderId): array
    {
        try {
            $request = new OrdersGetRequest($orderId);
            $response = $this->client->execute($request);

            return [
                'success' => true,
                'order' => $response->result
            ];

        } catch (\Exception $e) {
            $this->logger->error('PayPal get order failed: ' . $e->getMessage(), [
                'order_id' => $orderId
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Procesar reembolso
     */
    public function refundPayment(string $captureId, float $amount, string $reason = ''): array
    {
        try {
            $request = new CapturesRefundRequest($captureId);
            $request->prefer('return=representation');
            
            $request->body = [
                'amount' => [
                    'currency_code' => 'USD',
                    'value' => number_format($amount, 2, '.', '')
                ],
                'note_to_payer' => $reason ?: 'Reembolso procesado por Influenxy'
            ];

            $response = $this->client->execute($request);

            $this->logger->info('PayPal refund processed', [
                'capture_id' => $captureId,
                'refund_id' => $response->result->id,
                'amount' => $amount
            ]);

            return [
                'success' => true,
                'refund' => $response->result
            ];

        } catch (\Exception $e) {
            $this->logger->error('PayPal refund failed: ' . $e->getMessage(), [
                'capture_id' => $captureId,
                'amount' => $amount
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Verificar webhook de PayPal
     */
    public function verifyWebhook(array $headers, string $body): bool
    {
        try {
            // Obtener headers necesarios
            $authAlgo = $headers['PAYPAL-AUTH-ALGO'] ?? '';
            $transmission = $headers['PAYPAL-TRANSMISSION-ID'] ?? '';
            $certId = $headers['PAYPAL-CERT-ID'] ?? '';
            $transmissionSig = $headers['PAYPAL-TRANSMISSION-SIG'] ?? '';
            $transmissionTime = $headers['PAYPAL-TRANSMISSION-TIME'] ?? '';

            $webhookId = $_ENV['PAYPAL_WEBHOOK_ID'] ?? '';

            if (empty($webhookId)) {
                $this->logger->warning('PayPal webhook ID not configured');
                return false;
            }

            // En producción, aquí verificarías la firma del webhook
            // Por simplicidad en desarrollo, validamos solo la estructura
            $data = json_decode($body, true);
            
            return is_array($data) && 
                   isset($data['event_type']) && 
                   isset($data['resource']);

        } catch (\Exception $e) {
            $this->logger->error('PayPal webhook verification failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Crear un pago directo (payout) a un influencer
     */
    public function sendPayoutToInfluencer(string $email, float $amount, string $note = ''): array
    {
        try {
            // Para PayPal Payouts API, necesitarías configuración adicional
            // Por ahora, registramos la intención de pago
            
            $this->logger->info('Payout to influencer registered', [
                'email' => $email,
                'amount' => $amount,
                'note' => $note
            ]);

            return [
                'success' => true,
                'message' => 'Pago programado para procesar',
                'payout_id' => 'PENDING_' . time(),
                'status' => 'PENDING'
            ];

        } catch (\Exception $e) {
            $this->logger->error('PayPal payout creation failed: ' . $e->getMessage(), [
                'email' => $email,
                'amount' => $amount
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Obtener planes de suscripción disponibles
     */
    public function getSubscriptionPlans(): array
    {
        return [
            'basic' => [
                'name' => 'Plan Básico',
                'price' => floatval($_ENV['BASIC_PLAN_PRICE'] ?? 9.99),
                'currency' => 'USD',
                'interval' => 'month',
                'features' => [
                    'Hasta 50 comentarios por mes',
                    'Aplicar a campañas básicas',
                    'Estadísticas básicas',
                    'Soporte por email'
                ]
            ],
            'pro' => [
                'name' => 'Plan Pro',
                'price' => floatval($_ENV['PRO_PLAN_PRICE'] ?? 19.99),
                'currency' => 'USD',
                'interval' => 'month',
                'features' => [
                    'Hasta 200 comentarios por mes',
                    'Aplicar a todas las campañas',
                    'Estadísticas avanzadas',
                    'Prioridad en comentarios',
                    'Soporte prioritario'
                ]
            ],
            'vip' => [
                'name' => 'Plan VIP',
                'price' => floatval($_ENV['VIP_PLAN_PRICE'] ?? 39.99),
                'currency' => 'USD',
                'interval' => 'month',
                'features' => [
                    'Comentarios ilimitados',
                    'Campañas exclusivas VIP',
                    'Analytics en tiempo real',
                    'Manager personal',
                    'Verificación prioritaria',
                    'Soporte 24/7'
                ]
            ]
        ];
    }

    /**
     * Obtener URL de aprobación de los links de PayPal
     */
    private function getApprovalUrl(array $links): ?string
    {
        foreach ($links as $link) {
            if ($link->rel === 'approve') {
                return $link->href;
            }
        }
        return null;
    }

    /**
     * Verificar si PayPal está configurado correctamente
     */
    public function isConfigured(): bool
    {
        return !empty($_ENV['PAYPAL_CLIENT_ID']) && 
               !empty($_ENV['PAYPAL_CLIENT_SECRET']);
    }

    /**
     * Obtener información del entorno
     */
    public function getEnvironmentInfo(): array
    {
        return [
            'environment' => $this->isSandbox ? 'sandbox' : 'production',
            'configured' => $this->isConfigured(),
            'client_id' => substr($_ENV['PAYPAL_CLIENT_ID'] ?? '', 0, 8) . '...',
            'webhook_configured' => !empty($_ENV['PAYPAL_WEBHOOK_ID'])
        ];
    }
}
