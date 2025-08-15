<?php
/**
 * Routes configuration for Influenxy application
 * 
 * Defines all application routes with proper MVC structure
 */

$f3 = \Base::instance();

// Health endpoints
$f3->route('GET /healthz', 'App\Controllers\HealthController->healthz');
$f3->route('GET /selftest', 'App\Controllers\HealthController->selftest');

// Authentication routes
$f3->route('GET|POST /login', 'App\Controllers\AuthController->login');
$f3->route('GET|POST /signup', 'App\Controllers\AuthController->signup');
$f3->route('GET /logout', 'App\Controllers\AuthController->logout');
$f3->route('GET|POST /password/reset', 'App\Controllers\AuthController->resetPassword');
$f3->route('GET|POST /password/reset/@token', 'App\Controllers\AuthController->resetPasswordConfirm');

// Dashboard and profile
$f3->route('GET /', 'App\Controllers\DashboardController->index');
$f3->route('GET /dashboard', 'App\Controllers\DashboardController->index');
$f3->route('GET /dashboard/quick-action/@action', 'App\Controllers\DashboardController->quickAction');
$f3->route('GET /profile', 'App\Controllers\ProfileController->index');
$f3->route('POST /profile/update', 'App\Controllers\ProfileController->update');
$f3->route('POST /profile/avatar', 'App\Controllers\ProfileController->uploadAvatar');
$f3->route('POST /profile/password', 'App\Controllers\ProfileController->changePassword');
$f3->route('POST /profile/delete', 'App\Controllers\ProfileController->deleteAccount');
$f3->route('GET /profile/export', 'App\Controllers\ProfileController->exportData');

// Instagram integration
$f3->route('GET|POST /ig/connect', 'App\Controllers\InstagramController->connect');
$f3->route('POST /ig/disconnect', 'App\Controllers\InstagramController->disconnect');
$f3->route('POST /ig/refresh', 'App\Controllers\InstagramController->refresh');
$f3->route('GET /ig/refresh', 'App\Controllers\InstagramController->refresh');
$f3->route('POST /ig/refresh-profile', 'App\Controllers\InstagramController->refreshProfile');
$f3->route('GET /ig/status', 'App\Controllers\InstagramController->status');
$f3->route('POST /ig/test', 'App\Controllers\InstagramController->test');

// Reports and analytics
$f3->route('GET /reports', 'App\Controllers\ReportsController->index');
$f3->route('GET /reports/export', 'App\Controllers\ReportsController->export');

// Comment Tasks (Hybrid System)
$f3->route('GET /comment-tasks', 'App\Controllers\CommentTaskController->index');
$f3->route('POST /comment-tasks/@id/complete', 'App\Controllers\CommentTaskController->complete');
$f3->route('POST /comment-tasks/@id/skip', 'App\Controllers\CommentTaskController->skip');
$f3->route('GET /comment-tasks/@id/comment-url', 'App\Controllers\CommentTaskController->getCommentUrl');

// Auto Comment System (Automated Exchange)
$f3->route('GET /auto-comments', 'App\Controllers\AutoCommentController->index');
$f3->route('POST /auto-comments/toggle', 'App\Controllers\AutoCommentController->toggle');
$f3->route('POST /auto-comments/settings', 'App\Controllers\AutoCommentController->updateSettings');
$f3->route('POST /auto-comments/process', 'App\Controllers\AutoCommentController->processNow');
$f3->route('GET /api/auto-comments/stats', 'App\Controllers\AutoCommentController->apiStats');

// Notifications API
$f3->route('GET /api/notifications', 'App\Controllers\NotificationController->index');
$f3->route('POST /api/notifications/@id/read', 'App\Controllers\NotificationController->markAsRead');
$f3->route('POST /api/notifications/@id/resolve', 'App\Controllers\NotificationController->markAsResolved');
$f3->route('GET /api/notifications/stats', 'App\Controllers\NotificationController->stats');

// Admin routes (for role=admin users)
$f3->route('GET /admin', 'App\Controllers\AdminController->index');
$f3->route('GET /admin/users', 'App\Controllers\AdminController->users');
$f3->route('GET /admin/settings', 'App\Controllers\AdminController->settings');

// Campaigns
$f3->route('GET /campaigns', 'App\Controllers\CampaignController->index');
$f3->route('GET /campaigns/@id', 'App\Controllers\CampaignController->show');
$f3->route('POST /campaigns/apply', 'App\Controllers\CampaignController->apply');
$f3->route('GET /campaigns/@id/apply', 'App\Controllers\CampaignController->applyForm');

// Company campaigns management
$f3->route('GET /company/campaigns', 'App\Controllers\Company\CampaignController->index');
$f3->route('GET|POST /company/campaigns/create', 'App\Controllers\Company\CampaignController->create');
$f3->route('GET /company/campaigns/@id', 'App\Controllers\Company\CampaignController->show');
$f3->route('GET|POST /company/campaigns/@id/edit', 'App\Controllers\Company\CampaignController->edit');
$f3->route('POST /company/campaigns/@id/applications/@app_id/accept', 'App\Controllers\Company\CampaignController->acceptApplication');
$f3->route('POST /company/campaigns/@id/applications/@app_id/reject', 'App\Controllers\Company\CampaignController->rejectApplication');

// Subscriptions and payments (PayPal)
$f3->route('GET /subscription', 'App\Controllers\SubscriptionController->index');
$f3->route('GET /billing', 'App\Controllers\SubscriptionController->index'); // Alias for billing
$f3->route('GET /premium', 'App\Controllers\SubscriptionController->index'); // Alternative alias
$f3->route('POST /subscription/paypal/@plan', 'App\Controllers\SubscriptionController->paypalCheckout');
$f3->route('GET /subscription/paypal/success', 'App\Controllers\SubscriptionController->paypalSuccess');
$f3->route('POST /subscription/cancel', 'App\Controllers\SubscriptionController->cancel');
$f3->route('POST /subscription/refund/@orderId', 'App\Controllers\SubscriptionController->refund');
$f3->route('POST /webhooks/paypal', 'App\Controllers\SubscriptionController->webhook');

// Reports and analytics (Fixed controller name)
$f3->route('GET /reports', 'App\Controllers\ReportsController->index');
$f3->route('GET /reports/activity', 'App\Controllers\ReportsController->activity');
$f3->route('GET /reports/earnings', 'App\Controllers\ReportsController->earnings');

// Earnings and withdrawals
$f3->route('GET /earnings', 'App\Controllers\EarningsController->index');
$f3->route('POST /earnings/withdraw', 'App\Controllers\EarningsController->withdraw');

// API endpoints
$f3->route('GET /api/stats', 'App\Controllers\Api\StatsController->index');
$f3->route('GET /api/campaigns', 'App\Controllers\Api\CampaignController->index');
$f3->route('GET /api/activity', 'App\Controllers\Api\ActivityController->index');

// Company authentication and management
$f3->route('GET|POST /company/register', 'App\Controllers\CompanyController->register');
$f3->route('POST /company/register', 'App\Controllers\CompanyController->processRegister');
$f3->route('GET /company/pending', 'App\Controllers\CompanyController->pending');
$f3->route('GET|POST /company/login', 'App\Controllers\CompanyController->login');
$f3->route('GET /company/dashboard', 'App\Controllers\CompanyController->dashboard');
$f3->route('GET|POST /company/campaigns/create', 'App\Controllers\CompanyController->createCampaign');
$f3->route('POST /company/pay-influencer', 'App\Controllers\CompanyController->payInfluencer');

// Admin routes (protected)
$f3->route('GET /admin', 'App\Controllers\Admin\DashboardController->index');
$f3->route('GET /admin/users', 'App\Controllers\Admin\UserController->index');
$f3->route('GET /admin/campaigns', 'App\Controllers\Admin\CampaignController->index');
$f3->route('GET /admin/system', 'App\Controllers\Admin\SystemController->index');

// Static assets
$f3->route('GET /assets/@type/@file', function($f3, $args) {
    $file = 'public/assets/' . $args['type'] . '/' . $args['file'];
    if (file_exists($file)) {
        $f3->set('file', $file);
        echo \View::instance()->render($file);
    } else {
        $f3->error(404);
    }
});

// Error handling
$f3->set('ONERROR', function($f3) {
    $error = $f3->get('ERROR');
    $logger = $f3->get('logger');
    
    if ($logger) {
        $logger->error('Application error: ' . $error['text'], [
            'code' => $error['code'],
            'file' => $error['trace'][0]['file'] ?? 'unknown',
            'line' => $error['trace'][0]['line'] ?? 'unknown'
        ]);
    }
    
    // API responses
    if (strpos($f3->get('PATH'), '/api/') === 0) {
        header('Content-Type: application/json');
        echo json_encode([
            'error' => true,
            'message' => $f3->get('DEBUG') ? $error['text'] : 'Internal server error',
            'code' => $error['code']
        ]);
        return;
    }
    
    // Web responses
    $f3->set('error', $error);
    
    switch ($error['code']) {
        case 404:
            echo \View::instance()->render('errors/404.twig');
            break;
        case 403:
            echo \View::instance()->render('errors/403.twig');
            break;
        default:
            echo \View::instance()->render('errors/500.twig');
            break;
    }
});
