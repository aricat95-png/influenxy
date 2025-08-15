<?php

namespace App\Controllers;

use App\Models\User;
use App\Services\PayPalService;

/**
 * Subscription Controller
 * 
 * Maneja las suscripciones y pagos con PayPal
 */
class SubscriptionController extends BaseController
{
    private User $userModel;
    private PayPalService $paypal;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
        
        try {
            $this->paypal = new PayPalService();
        } catch (\Exception $e) {
            $this->logger->error('PayPal service initialization failed: ' . $e->getMessage());
            $this->paypal = null;
        }
    }

    /**
     * Mostrar planes de suscripción
     * GET /subscription
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            // Obtener información de la suscripción actual
            $subscription = null;
            $db = $f3->get('DB');
            
            $subscriptionData = $db->exec(
                'SELECT * FROM subscriptions WHERE user_id = ? AND status = "active" ORDER BY created_at DESC LIMIT 1',
                [$user['id']]
            );
            $subscription = $subscriptionData[0] ?? null;

            // Obtener planes desde PayPal service
            $plans = $this->paypal ? $this->paypal->getSubscriptionPlans() : [];

            // Agregar información de diseño
            $plans['basic']['color'] = 'gradient-menta';
            $plans['basic']['popular'] = false;
            $plans['pro']['color'] = 'gradient-rosa';
            $plans['pro']['popular'] = true;
            $plans['vip']['color'] = 'gradient-lavanda';
            $plans['vip']['popular'] = false;

            echo $this->render('subscription/index.twig', [
                'title' => 'Planes Premium - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'subscription' => $subscription,
                'plans' => $plans,
                'paypal_enabled' => $this->paypal && $this->paypal->isConfigured(),
                'paypal_info' => $this->paypal ? $this->paypal->getEnvironmentInfo() : null
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Subscription page error: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            echo $this->render('subscription/index.twig', [
                'title' => 'Planes Premium - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'error' => 'No se pudo cargar la información de suscripción',
                'plans' => [],
                'paypal_enabled' => false
            ]);
        }
    }

    /**
     * Crear orden de PayPal para suscripción
     * POST /subscription/paypal/@plan
     */
    public function paypalCheckout(\Base $f3, array $params): void
    {
        $user = $this->requireAuth();
        $plan = $params['plan'];

        try {
            if (!$this->paypal || !$this->paypal->isConfigured()) {
                throw new \RuntimeException('PayPal no está configurado');
            }

            $this->validateCSRF();

            // Validar plan
            $validPlans = ['basic', 'pro', 'vip'];
            if (!in_array($plan, $validPlans)) {
                throw new \RuntimeException('Plan inválido');
            }

            // Verificar si el usuario ya tiene una suscripción activa
            $db = $f3->get('DB');
            $existingSubscription = $db->exec(
                'SELECT * FROM subscriptions WHERE user_id = ? AND status = "active"',
                [$user['id']]
            );

            if ($existingSubscription) {
                throw new \RuntimeException('Ya tienes una suscripción activa');
            }

            // Obtener precio del plan
            $plans = $this->paypal->getSubscriptionPlans();
            $planInfo = $plans[$plan] ?? null;
            
            if (!$planInfo) {
                throw new \RuntimeException('Plan no encontrado');
            }

            // Crear orden en PayPal
            $result = $this->paypal->createSubscriptionOrder($plan, $planInfo['price'], [
                'user_id' => $user['id'],
                'plan' => $plan,
                'type' => 'subscription'
            ]);

            if (!$result['success']) {
                throw new \RuntimeException($result['error'] ?? 'Error al crear la orden');
            }

            // Guardar orden temporal
            $db->exec(
                'INSERT INTO paypal_orders (user_id, order_id, plan, amount, status, type, created_at) 
                 VALUES (?, ?, ?, ?, "created", "subscription", NOW())',
                [$user['id'], $result['order_id'], $plan, $planInfo['price']]
            );

            $this->logActivity($user['id'], 'paypal_order_created', 'success', null, [
                'plan' => $plan,
                'order_id' => $result['order_id'],
                'amount' => $planInfo['price']
            ]);

            $this->json([
                'success' => true,
                'order_id' => $result['order_id'],
                'approval_url' => $result['approval_url']
            ]);

        } catch (\Exception $e) {
            $this->logger->error('PayPal checkout creation failed: ' . $e->getMessage(), [
                'user_id' => $user['id'],
                'plan' => $plan
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Página de éxito después del pago con PayPal
     * GET /subscription/paypal/success
     */
    public function paypalSuccess(\Base $f3): void
    {
        $user = $this->requireAuth();
        $orderId = $f3->get('GET.token'); // PayPal usa 'token' como order ID

        try {
            if (!$orderId || !$this->paypal) {
                throw new \RuntimeException('Orden ID inválido');
            }

            // Capturar el pago
            $captureResult = $this->paypal->captureOrder($orderId);
            
            if (!$captureResult['success']) {
                throw new \RuntimeException($captureResult['error'] ?? 'Error al capturar el pago');
            }

            $order = $captureResult['order'];
            $customData = json_decode($order->purchase_units[0]->custom_id ?? '{}', true);

            // Verificar que la orden pertenece al usuario
            if (($customData['user_id'] ?? null) != $user['id']) {
                throw new \RuntimeException('Orden no válida para este usuario');
            }

            $db = $f3->get('DB');

            // Actualizar orden en base de datos
            $db->exec(
                'UPDATE paypal_orders SET 
                 status = "completed", 
                 capture_id = ?, 
                 completed_at = NOW() 
                 WHERE order_id = ? AND user_id = ?',
                [$captureResult['capture_id'], $orderId, $user['id']]
            );

            // Crear o actualizar suscripción
            $plan = $customData['plan'] ?? 'basic';
            $amount = floatval($captureResult['amount']['value'] ?? 0);

            // Cancelar suscripciones anteriores
            $db->exec(
                'UPDATE subscriptions SET status = "cancelled", cancelled_at = NOW() WHERE user_id = ? AND status = "active"',
                [$user['id']]
            );

            // Crear nueva suscripción
            $endDate = date('Y-m-d H:i:s', strtotime('+1 month'));
            $db->exec(
                'INSERT INTO subscriptions (user_id, plan, status, amount, paypal_order_id, current_period_start, current_period_end, created_at) 
                 VALUES (?, ?, "active", ?, ?, NOW(), ?, NOW())',
                [$user['id'], $plan, $amount, $orderId, $endDate]
            );

            // Actualizar usuario
            $db->exec(
                'UPDATE users SET subscription_status = "active", subscription_plan = ? WHERE id = ?',
                [$plan, $user['id']]
            );

            $this->logActivity($user['id'], 'subscription_activated', 'success', null, [
                'plan' => $plan,
                'amount' => $amount,
                'order_id' => $orderId
            ]);

            echo $this->render('subscription/success.twig', [
                'title' => '¡Bienvenida al Club Premium! - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'plan' => $plan,
                'amount' => $amount,
                'order' => $order
            ]);

        } catch (\Exception $e) {
            $this->logger->error('PayPal success processing failed: ' . $e->getMessage(), [
                'user_id' => $user['id'],
                'order_id' => $orderId
            ]);

            echo $this->render('subscription/success.twig', [
                'title' => 'Error en el Pago - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'error' => 'No se pudo verificar el pago. Contacta soporte si el dinero fue descontado.'
            ]);
        }
    }

    /**
     * Cancelar suscripción
     * POST /subscription/cancel
     */
    public function cancel(\Base $f3): void
    {
        $user = $this->requireSubscription();

        try {
            $this->validateCSRF();

            $db = $f3->get('DB');
            $subscription = $db->exec(
                'SELECT * FROM subscriptions WHERE user_id = ? AND status = "active"',
                [$user['id']]
            );

            if (!$subscription) {
                throw new \RuntimeException('No tienes una suscripción activa');
            }

            $sub = $subscription[0];

            // Actualizar suscripción para que se cancele al final del período
            $db->exec(
                'UPDATE subscriptions SET 
                 status = "cancelled",
                 cancelled_at = NOW(),
                 updated_at = NOW()
                 WHERE id = ?',
                [$sub['id']]
            );

            // Actualizar usuario
            $db->exec(
                'UPDATE users SET subscription_status = "cancelled" WHERE id = ?',
                [$user['id']]
            );

            $this->logActivity($user['id'], 'subscription_cancelled', 'success');

            $this->json([
                'success' => true,
                'message' => 'Suscripción cancelada. Seguirás teniendo acceso hasta ' . date('d/m/Y', strtotime($sub['current_period_end'])),
                'redirect' => '/subscription'
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Subscription cancellation failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Webhook de PayPal
     * POST /webhooks/paypal
     */
    public function webhook(\Base $f3): void
    {
        try {
            $payload = @file_get_contents('php://input');
            $headers = getallheaders();

            if (!$this->paypal) {
                http_response_code(500);
                echo 'PayPal service not available';
                return;
            }

            // Verificar webhook (simplificado para desarrollo)
            if (!$this->paypal->verifyWebhook($headers, $payload)) {
                http_response_code(400);
                echo 'Invalid webhook signature';
                return;
            }

            $event = json_decode($payload, true);
            
            $this->logger->info('PayPal webhook received', [
                'event_type' => $event['event_type'] ?? 'unknown',
                'resource_type' => $event['resource_type'] ?? 'unknown'
            ]);

            // Procesar eventos según el tipo
            switch ($event['event_type']) {
                case 'PAYMENT.CAPTURE.COMPLETED':
                    $this->handlePaymentCompleted($event['resource']);
                    break;

                case 'PAYMENT.CAPTURE.DENIED':
                case 'PAYMENT.CAPTURE.FAILED':
                    $this->handlePaymentFailed($event['resource']);
                    break;

                default:
                    $this->logger->info('Unhandled PayPal webhook event: ' . $event['event_type']);
            }

            http_response_code(200);
            echo 'OK';

        } catch (\Exception $e) {
            $this->logger->error('PayPal webhook error: ' . $e->getMessage());
            http_response_code(400);
            echo $e->getMessage();
        }
    }

    /**
     * Procesar reembolso
     * POST /subscription/refund/@orderId
     */
    public function refund(\Base $f3, array $params): void
    {
        $user = $this->requireAuth();
        $orderId = $params['orderId'];

        try {
            $this->validateCSRF();

            $db = $f3->get('DB');
            
            // Verificar que la orden pertenece al usuario
            $order = $db->exec(
                'SELECT * FROM paypal_orders WHERE order_id = ? AND user_id = ? AND status = "completed"',
                [$orderId, $user['id']]
            );

            if (!$order) {
                throw new \RuntimeException('Orden no encontrada o no válida');
            }

            $orderData = $order[0];

            if (!$this->paypal) {
                throw new \RuntimeException('PayPal no disponible');
            }

            // Procesar reembolso
            $refundResult = $this->paypal->refundPayment(
                $orderData['capture_id'], 
                floatval($orderData['amount']),
                'Reembolso solicitado por el usuario'
            );

            if (!$refundResult['success']) {
                throw new \RuntimeException($refundResult['error'] ?? 'Error al procesar reembolso');
            }

            // Actualizar orden
            $db->exec(
                'UPDATE paypal_orders SET status = "refunded", refund_id = ?, refunded_at = NOW() WHERE id = ?',
                [$refundResult['refund']['id'], $orderData['id']]
            );

            // Cancelar suscripción si existe
            $db->exec(
                'UPDATE subscriptions SET status = "refunded", cancelled_at = NOW() WHERE paypal_order_id = ?',
                [$orderId]
            );

            $this->logActivity($user['id'], 'subscription_refunded', 'success', null, [
                'order_id' => $orderId,
                'refund_id' => $refundResult['refund']['id']
            ]);

            $this->json([
                'success' => true,
                'message' => 'Reembolso procesado exitosamente',
                'refund_id' => $refundResult['refund']['id']
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Refund processing failed: ' . $e->getMessage(), [
                'user_id' => $user['id'],
                'order_id' => $orderId
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Manejar pago completado
     */
    private function handlePaymentCompleted(array $payment): void
    {
        $this->logger->info('PayPal payment completed', [
            'capture_id' => $payment['id'] ?? 'unknown'
        ]);

        // Aquí puedes agregar lógica adicional para pagos completados
    }

    /**
     * Manejar pago fallido
     */
    private function handlePaymentFailed(array $payment): void
    {
        $this->logger->warning('PayPal payment failed', [
            'capture_id' => $payment['id'] ?? 'unknown',
            'status' => $payment['status'] ?? 'unknown'
        ]);

        // Aquí puedes agregar lógica para notificar al usuario
    }
}