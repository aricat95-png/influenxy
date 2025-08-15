<?php

namespace App\Controllers;

use App\Models\User;
use App\Models\Campaign;
use App\Services\PayPalService;

/**
 * Company Controller
 * 
 * Maneja el registro y gestión de empresas/marcas en el marketplace
 */
class CompanyController extends BaseController
{
    private User $userModel;
    private Campaign $campaignModel;
    private PayPalService $paypal;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
        $this->campaignModel = new Campaign();
        
        try {
            $this->paypal = new PayPalService();
        } catch (\Exception $e) {
            $this->logger->error('PayPal service initialization failed: ' . $e->getMessage());
            $this->paypal = null;
        }
    }

    /**
     * Mostrar formulario de registro para empresas
     * GET /company/register
     */
    public function register(\Base $f3): void
    {
        echo $this->render('company/register.twig', [
            'title' => 'Registro de Empresas - ' . $_ENV['APP_NAME'],
            'industries' => $this->getIndustries(),
            'company_sizes' => $this->getCompanySizes()
        ]);
    }

    /**
     * Procesar registro de empresa
     * POST /company/register
     */
    public function processRegister(\Base $f3): void
    {
        try {
            $data = $this->getParams();
            $this->validateCSRF();

            // Validaciones básicas
            $required = ['name', 'email', 'password', 'company_name', 'industry', 'website'];
            foreach ($required as $field) {
                if (empty($data[$field])) {
                    throw new \RuntimeException("El campo {$field} es obligatorio");
                }
            }

            $email = strtolower(trim($data['email']));
            $password = $data['password'];
            $confirmPassword = $data['confirm_password'] ?? '';

            // Validaciones específicas
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Email inválido');
            }

            if (strlen($password) < 8) {
                throw new \RuntimeException('La contraseña debe tener al menos 8 caracteres');
            }

            if ($password !== $confirmPassword) {
                throw new \RuntimeException('Las contraseñas no coinciden');
            }

            if (!filter_var($data['website'], FILTER_VALIDATE_URL)) {
                throw new \RuntimeException('La URL del sitio web no es válida');
            }

            // Verificar si el email ya existe
            $db = $f3->get('DB');
            $existingUser = $db->exec('SELECT id FROM users WHERE email = ?', [$email]);
            if ($existingUser) {
                throw new \RuntimeException('Ya existe una cuenta con este email');
            }

            // Verificar si el nombre de empresa ya existe
            $existingCompany = $db->exec('SELECT id FROM companies WHERE company_name = ?', [$data['company_name']]);
            if ($existingCompany) {
                throw new \RuntimeException('Ya existe una empresa registrada con este nombre');
            }

            $db->begin();

            try {
                // Crear usuario empresarial
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $db->exec(
                    'INSERT INTO users (name, email, password, user_type, status, created_at) 
                     VALUES (?, ?, ?, "company", "pending", NOW())',
                    [$data['name'], $email, $hashedPassword]
                );

                $userId = $db->lastInsertId();

                // Crear perfil de empresa
                $db->exec(
                    'INSERT INTO companies (user_id, company_name, industry, website, description, company_size, phone, country, logo, status, created_at) 
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "pending", NOW())',
                    [
                        $userId,
                        $data['company_name'],
                        $data['industry'],
                        $data['website'],
                        $data['description'] ?? '',
                        $data['company_size'] ?? 'startup',
                        $data['phone'] ?? '',
                        $data['country'] ?? '',
                        null, // logo se subirá después
                    ]
                );

                $this->logActivity($userId, 'company_registered', 'success', null, [
                    'company_name' => $data['company_name'],
                    'industry' => $data['industry']
                ]);

                $db->commit();

                $this->json([
                    'success' => true,
                    'message' => '¡Registro exitoso! Tu cuenta está siendo revisada. Te notificaremos cuando esté aprobada.',
                    'redirect' => '/company/pending'
                ]);

            } catch (\Exception $e) {
                $db->rollback();
                throw $e;
            }

        } catch (\Exception $e) {
            $this->logger->error('Company registration failed: ' . $e->getMessage(), [
                'email' => $email ?? 'unknown',
                'company_name' => $data['company_name'] ?? 'unknown'
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Página de espera para empresas pendientes
     * GET /company/pending
     */
    public function pending(\Base $f3): void
    {
        echo $this->render('company/pending.twig', [
            'title' => 'Cuenta en Revisión - ' . $_ENV['APP_NAME']
        ]);
    }

    /**
     * Login específico para empresas
     * GET|POST /company/login
     */
    public function login(\Base $f3): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            echo $this->render('company/login.twig', [
                'title' => 'Acceso Empresas - ' . $_ENV['APP_NAME']
            ]);
            return;
        }

        try {
            $data = $this->getParams();
            $this->validateCSRF();

            $email = strtolower(trim($data['email'] ?? ''));
            $password = $data['password'] ?? '';

            if (!$email || !$password) {
                throw new \RuntimeException('Email y contraseña son obligatorios');
            }

            $db = $f3->get('DB');
            $user = $db->exec('SELECT * FROM users WHERE email = ? AND user_type = "company"', [$email]);

            if (!$user || !password_verify($password, $user[0]['password'])) {
                throw new \RuntimeException('Credenciales inválidas');
            }

            $userData = $user[0];

            if ($userData['status'] === 'pending') {
                throw new \RuntimeException('Tu cuenta aún está en revisión. Te notificaremos cuando esté aprobada.');
            }

            if ($userData['status'] === 'rejected') {
                throw new \RuntimeException('Tu cuenta ha sido rechazada. Contacta soporte para más información.');
            }

            if ($userData['status'] !== 'active') {
                throw new \RuntimeException('Tu cuenta no está activa. Contacta soporte.');
            }

            // Iniciar sesión
            session_start();
            $_SESSION['user_id'] = $userData['id'];
            $_SESSION['user_type'] = 'company';

            $this->logActivity($userData['id'], 'company_login', 'success');

            $this->json([
                'success' => true,
                'message' => '¡Bienvenida de vuelta!',
                'redirect' => '/company/dashboard'
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Company login failed: ' . $e->getMessage(), [
                'email' => $email ?? 'unknown'
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Dashboard de empresa
     * GET /company/dashboard
     */
    public function dashboard(\Base $f3): void
    {
        $user = $this->requireCompanyAuth();

        try {
            $db = $f3->get('DB');

            // Obtener información de la empresa
            $company = $db->exec('SELECT * FROM companies WHERE user_id = ?', [$user['id']]);
            if (!$company) {
                $this->error(404, 'Información de empresa no encontrada');
                return;
            }

            $companyData = $company[0];

            // Estadísticas de campañas
            $campaignStats = $db->exec(
                'SELECT 
                    COUNT(*) as total_campaigns,
                    SUM(CASE WHEN status = "open" THEN 1 ELSE 0 END) as active_campaigns,
                    SUM(CASE WHEN status = "completed" THEN 1 ELSE 0 END) as completed_campaigns,
                    SUM(budget) as total_budget,
                    SUM(CASE WHEN status = "completed" THEN budget ELSE 0 END) as spent_budget
                 FROM campaigns WHERE company_id = ?',
                [$companyData['id']]
            );

            // Aplicaciones recientes
            $recentApplications = $db->exec(
                'SELECT ca.*, c.title as campaign_title, u.name as influencer_name, u.ig_username, u.followers_count
                 FROM campaign_applications ca
                 JOIN campaigns c ON ca.campaign_id = c.id
                 JOIN users u ON ca.user_id = u.id
                 WHERE c.company_id = ?
                 ORDER BY ca.created_at DESC
                 LIMIT 10',
                [$companyData['id']]
            );

            echo $this->render('company/dashboard.twig', [
                'title' => 'Dashboard Empresarial - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'company' => $companyData,
                'stats' => $campaignStats[0] ?? [],
                'recent_applications' => $recentApplications
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Company dashboard error: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            echo $this->render('company/dashboard.twig', [
                'title' => 'Dashboard Empresarial - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'error' => 'No se pudo cargar la información del dashboard'
            ]);
        }
    }

    /**
     * Crear nueva campaña
     * GET|POST /company/campaigns/create
     */
    public function createCampaign(\Base $f3): void
    {
        $user = $this->requireCompanyAuth();

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            echo $this->render('company/campaigns/create.twig', [
                'title' => 'Crear Campaña - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'niches' => $this->getNiches(),
                'countries' => $this->getCountries()
            ]);
            return;
        }

        try {
            $data = $this->getParams();
            $this->validateCSRF();

            // Obtener información de la empresa
            $db = $f3->get('DB');
            $company = $db->exec('SELECT * FROM companies WHERE user_id = ?', [$user['id']]);
            if (!$company) {
                throw new \RuntimeException('Información de empresa no encontrada');
            }

            $companyData = $company[0];

            // Validaciones
            $required = ['title', 'description', 'budget', 'requirements'];
            foreach ($required as $field) {
                if (empty($data[$field])) {
                    throw new \RuntimeException("El campo {$field} es obligatorio");
                }
            }

            $budget = floatval($data['budget']);
            if ($budget < 50) {
                throw new \RuntimeException('El presupuesto mínimo es $50 USD');
            }

            $feePercent = floatval($data['fee_percent'] ?? 10);
            if ($feePercent < 5 || $feePercent > 30) {
                throw new \RuntimeException('La comisión debe estar entre 5% y 30%');
            }

            // Procesar requisitos
            $requirements = [
                'min_followers' => intval($data['min_followers'] ?? 1000),
                'max_followers' => intval($data['max_followers'] ?? 0) ?: null,
                'niches' => array_filter(explode(',', $data['niches'] ?? '')),
                'countries' => array_filter(explode(',', $data['countries'] ?? '')),
                'age_min' => intval($data['age_min'] ?? 18),
                'age_max' => intval($data['age_max'] ?? 65),
                'engagement_rate_min' => floatval($data['engagement_rate_min'] ?? 0)
            ];

            // Crear campaña
            $db->exec(
                'INSERT INTO campaigns (company_id, title, description, budget, fee_percent, requirements, deliverables, deadline, status, created_at) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, "open", NOW())',
                [
                    $companyData['id'],
                    $data['title'],
                    $data['description'],
                    $budget,
                    $feePercent,
                    json_encode($requirements),
                    $data['deliverables'] ?? '',
                    $data['deadline'] ?? null
                ]
            );

            $campaignId = $db->lastInsertId();

            $this->logActivity($user['id'], 'campaign_created', 'success', null, [
                'campaign_id' => $campaignId,
                'title' => $data['title'],
                'budget' => $budget
            ]);

            $this->json([
                'success' => true,
                'message' => 'Campaña creada exitosamente',
                'redirect' => '/company/campaigns/' . $campaignId
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Campaign creation failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Procesar pago a influencer
     * POST /company/pay-influencer
     */
    public function payInfluencer(\Base $f3): void
    {
        $user = $this->requireCompanyAuth();

        try {
            $data = $this->getParams();
            $this->validateCSRF();

            $applicationId = intval($data['application_id']);
            if (!$applicationId) {
                throw new \RuntimeException('ID de aplicación inválido');
            }

            $db = $f3->get('DB');

            // Verificar que la aplicación pertenece a una campaña de esta empresa
            $application = $db->exec(
                'SELECT ca.*, c.company_id, c.title as campaign_title, u.name as influencer_name, u.email as influencer_email, u.paypal_email
                 FROM campaign_applications ca
                 JOIN campaigns c ON ca.campaign_id = c.id
                 JOIN users u ON ca.user_id = u.id
                 JOIN companies comp ON c.company_id = comp.id
                 WHERE ca.id = ? AND comp.user_id = ? AND ca.status = "completed"',
                [$applicationId, $user['id']]
            );

            if (!$application) {
                throw new \RuntimeException('Aplicación no encontrada o no válida');
            }

            $appData = $application[0];

            // Verificar que no se haya pagado ya
            $existingPayment = $db->exec(
                'SELECT id FROM influencer_payments WHERE application_id = ?',
                [$applicationId]
            );

            if ($existingPayment) {
                throw new \RuntimeException('Esta aplicación ya ha sido pagada');
            }

            if (!$this->paypal) {
                throw new \RuntimeException('PayPal no disponible');
            }

            // Crear pago
            $paymentResult = $this->paypal->sendPayoutToInfluencer(
                $appData['paypal_email'] ?: $appData['influencer_email'],
                floatval($appData['agreed_fee']),
                "Pago por campaña: {$appData['campaign_title']}"
            );

            if (!$paymentResult['success']) {
                throw new \RuntimeException($paymentResult['error'] ?? 'Error al procesar el pago');
            }

            // Registrar el pago
            $db->exec(
                'INSERT INTO influencer_payments (application_id, amount, paypal_payout_id, status, created_at) 
                 VALUES (?, ?, ?, ?, NOW())',
                [$applicationId, $appData['agreed_fee'], $paymentResult['payout_id'], $paymentResult['status']]
            );

            // Actualizar estado de la aplicación
            $db->exec(
                'UPDATE campaign_applications SET payment_status = "paid", paid_at = NOW() WHERE id = ?',
                [$applicationId]
            );

            $this->logActivity($user['id'], 'influencer_paid', 'success', null, [
                'application_id' => $applicationId,
                'amount' => $appData['agreed_fee'],
                'influencer' => $appData['influencer_name']
            ]);

            $this->json([
                'success' => true,
                'message' => "Pago enviado a {$appData['influencer_name']} exitosamente",
                'payout_id' => $paymentResult['payout_id']
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Influencer payment failed: ' . $e->getMessage(), [
                'user_id' => $user['id'],
                'application_id' => $applicationId ?? 'unknown'
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Requerir autenticación de empresa
     */
    private function requireCompanyAuth(): array
    {
        $user = $this->requireAuth();

        if ($user['user_type'] !== 'company') {
            $this->error(403, 'Acceso solo para empresas');
        }

        if ($user['status'] !== 'active') {
            $this->error(403, 'Cuenta de empresa no activa');
        }

        return $user;
    }

    /**
     * Obtener lista de industrias
     */
    private function getIndustries(): array
    {
        return [
            'fashion' => 'Moda y Belleza',
            'fitness' => 'Fitness y Salud',
            'food' => 'Comida y Bebidas',
            'travel' => 'Viajes y Turismo',
            'technology' => 'Tecnología',
            'automotive' => 'Automotriz',
            'finance' => 'Finanzas',
            'education' => 'Educación',
            'entertainment' => 'Entretenimiento',
            'retail' => 'Retail y E-commerce',
            'healthcare' => 'Salud y Medicina',
            'sports' => 'Deportes',
            'other' => 'Otro'
        ];
    }

    /**
     * Obtener tamaños de empresa
     */
    private function getCompanySizes(): array
    {
        return [
            'startup' => 'Startup (1-10 empleados)',
            'small' => 'Pequeña (11-50 empleados)',
            'medium' => 'Mediana (51-200 empleados)',
            'large' => 'Grande (201-1000 empleados)',
            'enterprise' => 'Corporación (1000+ empleados)'
        ];
    }

    /**
     * Obtener nichos disponibles
     */
    private function getNiches(): array
    {
        return [
            'lifestyle' => 'Lifestyle',
            'fashion' => 'Moda',
            'beauty' => 'Belleza',
            'fitness' => 'Fitness',
            'food' => 'Comida',
            'travel' => 'Viajes',
            'technology' => 'Tecnología',
            'gaming' => 'Gaming',
            'music' => 'Música',
            'art' => 'Arte',
            'business' => 'Negocios',
            'education' => 'Educación'
        ];
    }

    /**
     * Obtener países disponibles
     */
    private function getCountries(): array
    {
        return [
            'Mexico', 'Colombia', 'Argentina', 'Chile', 'Peru', 'Venezuela',
            'Ecuador', 'Guatemala', 'Bolivia', 'Honduras', 'Paraguay',
            'El Salvador', 'Nicaragua', 'Costa Rica', 'Panama', 'Uruguay',
            'Dominican Republic', 'Puerto Rico', 'Cuba', 'Spain',
            'United States', 'Canada'
        ];
    }
}
