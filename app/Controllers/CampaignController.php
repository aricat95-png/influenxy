<?php

namespace App\Controllers;

use App\Models\User;
use App\Models\Campaign;
use App\Models\CampaignApplication;

/**
 * Campaign Controller
 * 
 * Handles campaign browsing and applications for influencers
 */
class CampaignController extends BaseController
{
    private User $userModel;
    private Campaign $campaignModel;
    private CampaignApplication $campaignApplicationModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
        $this->campaignModel = new Campaign();
        $this->campaignApplicationModel = new CampaignApplication();
    }

    /**
     * List all available campaigns
     * GET /campaigns
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        try {
            // Get filter parameters
            $filters = [
                'min_budget' => $f3->get('GET.min_budget'),
                'max_budget' => $f3->get('GET.max_budget'),
                'niche' => $f3->get('GET.niche'),
                'country' => $f3->get('GET.country'),
                'search' => $f3->get('GET.search')
            ];

            // Remove empty filters
            $filters = array_filter($filters);

            // Get campaigns
            if (isset($filters['search'])) {
                $campaigns = $this->campaignModel->searchCampaigns($filters['search'], $filters);
            } else {
                $campaigns = $this->campaignModel->getCampaignsWithCompany($filters, 20);
            }

            // Check which campaigns user has applied to
            $userApplications = $this->campaignApplicationModel->getUserApplicationsWithCampaigns($user['id']);

            $applicationStatus = [];
            foreach ($userApplications as $app) {
                $applicationStatus[$app['campaign_id']] = $app['status'];
            }

            // Add application status to campaigns
            foreach ($campaigns as &$campaign) {
                $campaign['user_application_status'] = $applicationStatus[$campaign['id']] ?? null;
                $campaign['can_apply'] = $this->canUserApplyToCampaign($user, $campaign);
            }

            echo $this->render('campaigns/index.twig', [
                'title' => 'Browse Campaigns - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'campaigns' => $campaigns,
                'filters' => $filters,
                'available_niches' => $this->getAvailableNiches(),
                'available_countries' => $this->getAvailableCountries()
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Campaign listing failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            echo $this->render('campaigns/index.twig', [
                'title' => 'Browse Campaigns - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'campaigns' => [],
                'error' => 'Unable to load campaigns. Please try again.'
            ]);
        }
    }

    /**
     * Show campaign details
     * GET /campaigns/@id
     */
    public function show(\Base $f3, array $params): void
    {
        $user = $this->requireAuth();
        $campaignId = (int) $params['id'];

        try {
            $campaign = $this->campaignModel->find($campaignId);
            if (!$campaign) {
                $this->error(404, 'Campaign not found');
                return;
            }

            // Get company information
            $db = $f3->get('DB');
            $company = $db->exec(
                'SELECT name, company_name, logo, description, website FROM companies WHERE id = ?',
                [$campaign['company_id']]
            );

            if (!$company) {
                $this->error(404, 'Company not found');
                return;
            }

            $campaign['company'] = $company[0];

            // Check user's application status
            $userApplication = $db->exec(
                'SELECT * FROM campaign_applications WHERE campaign_id = ? AND user_id = ?',
                [$campaignId, $user['id']]
            );

            $campaign['user_application'] = $userApplication ? $userApplication[0] : null;
            $campaign['can_apply'] = $this->canUserApplyToCampaign($user, $campaign);

            // Get campaign statistics
            $stats = $this->campaignModel->getCampaignStats($campaignId);
            $campaign['stats'] = $stats;

            echo $this->render('campaigns/show.twig', [
                'title' => $campaign['title'] . ' - ' . $_ENV['APP_NAME'],
                'user' => $user,
                'campaign' => $campaign
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Campaign details failed: ' . $e->getMessage(), [
                'user_id' => $user['id'],
                'campaign_id' => $campaignId
            ]);

            $this->error(500, 'Unable to load campaign details');
        }
    }

    /**
     * Show application form
     * GET /campaigns/@id/apply
     */
    public function applyForm(\Base $f3, array $params): void
    {
        $user = $this->requireAuth();
        $campaignId = (int) $params['id'];

        $campaign = $this->campaignModel->find($campaignId);
        if (!$campaign) {
            $this->error(404, 'Campaign not found');
            return;
        }

        if (!$this->canUserApplyToCampaign($user, $campaign)) {
            $this->error(403, 'You cannot apply to this campaign');
            return;
        }

        echo $this->render('campaigns/apply.twig', [
            'title' => 'Apply to ' . $campaign['title'] . ' - ' . $_ENV['APP_NAME'],
            'user' => $user,
            'campaign' => $campaign
        ]);
    }

    /**
     * Submit campaign application
     * POST /campaigns/apply
     */
    public function apply(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            $data = $this->getParams();
            $this->validateCSRF();

            $campaignId = (int) ($data['campaign_id'] ?? 0);
            $agreedFee = (float) ($data['agreed_fee'] ?? 0);
            $message = trim($data['application_message'] ?? '');

            if (!$campaignId || !$agreedFee || !$message) {
                throw new \RuntimeException('All fields are required');
            }

            $campaign = $this->campaignModel->find($campaignId);
            if (!$campaign || $campaign['status'] !== 'open') {
                throw new \RuntimeException('Campaign is not available for applications');
            }

            if (!$this->canUserApplyToCampaign($user, $campaign)) {
                throw new \RuntimeException('You do not meet the requirements for this campaign');
            }

            // Check if user already applied
            $db = $f3->get('DB');
            $existingApplication = $db->exec(
                'SELECT id FROM campaign_applications WHERE campaign_id = ? AND user_id = ?',
                [$campaignId, $user['id']]
            );

            if ($existingApplication) {
                throw new \RuntimeException('You have already applied to this campaign');
            }

            // Check campaign capacity
            if (!$this->campaignModel->canAcceptApplications($campaignId)) {
                throw new \RuntimeException('This campaign is no longer accepting applications');
            }

            // Validate fee range (should be reasonable based on budget)
            $maxReasonableFee = $campaign['budget'] * 0.8; // Max 80% of budget
            if ($agreedFee > $maxReasonableFee) {
                throw new \RuntimeException("Agreed fee is too high. Maximum reasonable fee: $" . number_format($maxReasonableFee, 2));
            }

            // Create application
            $db->exec(
                'INSERT INTO campaign_applications (campaign_id, user_id, agreed_fee, application_message, status) 
                 VALUES (?, ?, ?, ?, ?)',
                [$campaignId, $user['id'], $agreedFee, $message, 'pending']
            );

            // Update campaign applications count
            $this->campaignModel->updateApplicationsCount($campaignId);

            $this->logger->info('Campaign application submitted', [
                'user_id' => $user['id'],
                'campaign_id' => $campaignId,
                'agreed_fee' => $agreedFee
            ]);

            $this->json([
                'success' => true,
                'message' => 'Application submitted successfully! You will be notified when the company reviews your application.',
                'redirect' => "/campaigns/{$campaignId}"
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Campaign application failed: ' . $e->getMessage(), [
                'user_id' => $user['id'],
                'campaign_id' => $campaignId ?? 'unknown'
            ]);

            $this->json(['success' => false, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * Check if user can apply to campaign
     */
    private function canUserApplyToCampaign(array $user, array $campaign): bool
    {
        // Check if campaign is open
        if ($campaign['status'] !== 'open') {
            return false;
        }

        // Check if campaign can accept more applications
        if (!$this->campaignModel->canAcceptApplications($campaign['id'])) {
            return false;
        }

        // Check user has Instagram connected
        if (!$user['ig_connected']) {
            return false;
        }

        // Check follower requirements
        $userFollowers = $user['followers_count'] ?? 0;
        if ($userFollowers < $campaign['min_followers']) {
            return false;
        }

        if ($campaign['max_followers'] && $userFollowers > $campaign['max_followers']) {
            return false;
        }

        // Check if user already applied
        $db = \Base::instance()->get('DB');
        $existingApplication = $db->exec(
            'SELECT id FROM campaign_applications WHERE campaign_id = ? AND user_id = ?',
            [$campaign['id'], $user['id']]
        );

        return empty($existingApplication);
    }

    /**
     * Get available niches for filtering
     */
    private function getAvailableNiches(): array
    {
        return [
            'fitness' => 'Fitness & Health',
            'beauty' => 'Beauty & Cosmetics',
            'fashion' => 'Fashion & Style',
            'food' => 'Food & Cooking',
            'travel' => 'Travel & Adventure',
            'lifestyle' => 'Lifestyle',
            'technology' => 'Technology',
            'automotive' => 'Automotive',
            'sports' => 'Sports',
            'gaming' => 'Gaming',
            'music' => 'Music',
            'art' => 'Art & Design',
            'business' => 'Business & Finance',
            'education' => 'Education',
            'pets' => 'Pets & Animals'
        ];
    }

    /**
     * Get available countries for filtering
     */
    private function getAvailableCountries(): array
    {
        return [
            'United States',
            'Canada',
            'United Kingdom',
            'Australia',
            'Germany',
            'France',
            'Spain',
            'Italy',
            'Brazil',
            'Mexico',
            'Netherlands',
            'Sweden',
            'Norway',
            'Denmark',
            'Japan',
            'South Korea',
            'India',
            'Singapore'
        ];
    }
}
