<?php

namespace App\Controllers;

/**
 * Earnings Controller
 * 
 * Gestiona las ganancias y retiros de los influencers
 */
class EarningsController extends BaseController
{
    /**
     * Dashboard de ganancias
     * GET /earnings
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            $db = $f3->get('DB');
            
            // 1. Obtener ganancias de campañas
            $campaignEarnings = $db->exec(
                "SELECT 
                    c.title as campaign_title,
                    ca.agreed_fee,
                    ca.status,
                    ca.payment_status,
                    ca.completion_date,
                    ca.paid_at,
                    comp.company_name
                FROM campaign_applications ca
                INNER JOIN campaigns c ON ca.campaign_id = c.id
                INNER JOIN companies comp ON c.company_id = comp.id
                WHERE ca.user_id = ?
                ORDER BY ca.applied_at DESC",
                [$user['id']]
            );
            
            // 2. Calcular totales
            $totalEarned = 0;
            $totalPaid = 0;
            $totalPending = 0;
            
            foreach ($campaignEarnings as $earning) {
                if ($earning['status'] === 'completed') {
                    $totalEarned += $earning['agreed_fee'];
                    
                    if ($earning['payment_status'] === 'paid') {
                        $totalPaid += $earning['agreed_fee'];
                    } else {
                        $totalPending += $earning['agreed_fee'];
                    }
                }
            }
            
            // 3. Historial de pagos
            $paymentHistory = $db->exec(
                "SELECT 
                    ip.*,
                    c.title as campaign_title,
                    comp.company_name
                FROM influencer_payments ip
                INNER JOIN campaign_applications ca ON ip.application_id = ca.id
                INNER JOIN campaigns c ON ca.campaign_id = c.id
                INNER JOIN companies comp ON c.company_id = comp.id
                WHERE ca.user_id = ?
                ORDER BY ip.created_at DESC",
                [$user['id']]
            );
            
            // 4. Estadísticas mensuales
            $monthlyStats = $db->exec(
                "SELECT 
                    YEAR(ca.completion_date) as year,
                    MONTH(ca.completion_date) as month,
                    COUNT(*) as campaigns_completed,
                    SUM(ca.agreed_fee) as total_earned
                FROM campaign_applications ca
                WHERE ca.user_id = ? 
                AND ca.status = 'completed'
                AND ca.completion_date >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
                GROUP BY YEAR(ca.completion_date), MONTH(ca.completion_date)
                ORDER BY year DESC, month DESC",
                [$user['id']]
            );
            
            echo $this->render('earnings/index.twig', [
                'title' => 'Mis Ganancias - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'campaign_earnings' => $campaignEarnings,
                'payment_history' => $paymentHistory,
                'monthly_stats' => $monthlyStats,
                'totals' => [
                    'earned' => $totalEarned,
                    'paid' => $totalPaid,
                    'pending' => $totalPending
                ]
            ]);
            
        } catch (\Exception $e) {
            error_log("Earnings error: " . $e->getMessage());
            $f3->reroute('/dashboard');
        }
    }
    
    /**
     * Solicitar retiro
     * POST /earnings/withdraw
     */
    public function requestWithdraw(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $f3->reroute('/earnings');
            return;
        }
        
        try {
            $amount = (float) $f3->get('POST.amount');
            $paypalEmail = trim($f3->get('POST.paypal_email'));
            
            if ($amount < 10) {
                $f3->set('error', 'El monto mínimo de retiro es $10.00');
                $f3->reroute('/earnings');
                return;
            }
            
            if (empty($paypalEmail) || !filter_var($paypalEmail, FILTER_VALIDATE_EMAIL)) {
                $f3->set('error', 'Email de PayPal inválido');
                $f3->reroute('/earnings');
                return;
            }
            
            $db = $f3->get('DB');
            
            // Verificar saldo disponible
            $availableBalance = $db->exec(
                "SELECT 
                    COALESCE(SUM(CASE WHEN ca.status = 'completed' AND ca.payment_status = 'pending' THEN ca.agreed_fee ELSE 0 END), 0) as available
                FROM campaign_applications ca
                WHERE ca.user_id = ?",
                [$user['id']]
            )[0]['available'];
            
            if ($amount > $availableBalance) {
                $f3->set('error', 'Saldo insuficiente para el retiro solicitado');
                $f3->reroute('/earnings');
                return;
            }
            
            // Crear solicitud de retiro (placeholder - aquí iría la integración con PayPal Payouts)
            $db->exec(
                "INSERT INTO withdrawal_requests (user_id, amount, paypal_email, status, created_at) 
                VALUES (?, ?, ?, 'pending', NOW())",
                [$user['id'], $amount, $paypalEmail]
            );
            
            $f3->set('success', 'Solicitud de retiro enviada correctamente. Se procesará en 24-48 horas.');
            $f3->reroute('/earnings');
            
        } catch (\Exception $e) {
            error_log("Withdraw error: " . $e->getMessage());
            $f3->set('error', 'Error al procesar la solicitud de retiro');
            $f3->reroute('/earnings');
        }
    }
}
?>
