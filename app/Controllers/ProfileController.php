<?php

namespace App\Controllers;

use App\Models\User;
use App\Services\AvatarService;

/**
 * Profile Controller
 * 
 * Handles user profile management
 */
class ProfileController extends BaseController
{
    private User $userModel;

    public function __construct()
    {
        parent::__construct();
        $this->userModel = new User();
    }

    /**
     * Show user profile
     * GET /profile
     */
    public function index(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        // Get fresh user data
        $freshUser = $this->userModel->find($user['id']);
        
        // Get subscription info
        $subscription = $this->userModel->getSubscription($user['id']);
        $hasActiveSubscription = $this->userModel->hasActiveSubscription($user['id']);

            echo $this->render('profile/index.twig', [
            'title' => 'Profile - ' . $_ENV['APP_NAME'],
            'user' => $freshUser,
            'subscription' => $subscription,
            'has_active_subscription' => $hasActiveSubscription
        ]);
    }

    /**
     * Update user profile
     * POST /profile/update
     */
    public function update(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/profile');
        }

        try {
            $data = $this->getParams();
            $this->validateCSRF();

            // Validate and sanitize data
            $updateData = [];
            
            if (!empty($data['name'])) {
                $updateData['name'] = trim($data['name']);
            }
            
            if (!empty($data['email'])) {
                $email = trim($data['email']);
                if ($this->validateEmail($email)) {
                    // Check if email is already taken by another user
                    $existingUser = $this->userModel->findByEmail($email);
                    if (!$existingUser || $existingUser['id'] === $user['id']) {
                        $updateData['email'] = $email;
                    } else {
                        throw new \RuntimeException('This email is already in use by another account');
                    }
                } else {
                    throw new \RuntimeException('Invalid email format');
                }
            }
            
            if (isset($data['bio'])) {
                $updateData['bio'] = trim($data['bio']);
            }
            
            if (!empty($data['website'])) {
                $updateData['website'] = trim($data['website']);
            }
            
            if (!empty($data['location'])) {
                $updateData['location'] = trim($data['location']);
            }
            
            if (!empty($data['phone'])) {
                $updateData['phone'] = trim($data['phone']);
            }

            if (!empty($updateData)) {
                $this->userModel->update($user['id'], $updateData);
                
                $this->logActivity($user['id'], 'profile_update', 'success', null, [
                    'fields_updated' => array_keys($updateData)
                ]);

                $_SESSION['success'] = 'Profile updated successfully!';
            } else {
                $_SESSION['errors'] = ['No changes were made'];
            }

        } catch (\Exception $e) {
            $this->logger->error('Profile update failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $_SESSION['errors'] = [$e->getMessage()];
        }

        $this->redirect('/profile');
    }

    /**
     * Upload avatar
     * POST /profile/avatar
     */
    public function uploadAvatar(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            $this->validateCSRF();

            if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                throw new \RuntimeException('No file uploaded or upload error');
            }

            $file = $_FILES['avatar'];
            $avatarPath = AvatarService::uploadAvatar($file, $user['id']);
            
            if ($avatarPath) {
                $this->userModel->updateAvatar($user['id'], $avatarPath);
                
                $this->logActivity($user['id'], 'avatar_upload', 'success');
                
                $_SESSION['success'] = 'Avatar updated successfully!';
                } else {
                throw new \RuntimeException('Failed to upload avatar');
            }

        } catch (\Exception $e) {
            $this->logger->error('Avatar upload failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $_SESSION['errors'] = [$e->getMessage()];
        }

        $this->redirect('/profile');
    }

    /**
     * Change password
     * POST /profile/password
     */
    public function changePassword(\Base $f3): void
    {
        $user = $this->requireAuth();
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'message' => 'Invalid request method'], 405);
            return;
        }

        try {
            $data = $this->getParams();
            $this->validateCSRF();

            $currentPassword = $data['current_password'] ?? '';
            $newPassword = $data['new_password'] ?? '';
            $confirmPassword = $data['confirm_password'] ?? '';

            // Validate current password
            if (!$this->userModel->verifyPassword($user['id'], $currentPassword)) {
                throw new \RuntimeException('Current password is incorrect');
            }

            // Validate new password
            if (empty($newPassword)) {
                throw new \RuntimeException('New password is required');
            }

            if ($newPassword !== $confirmPassword) {
                throw new \RuntimeException('New passwords do not match');
            }

            $passwordErrors = $this->validatePassword($newPassword);
            if (!empty($passwordErrors)) {
                throw new \RuntimeException(implode(', ', $passwordErrors));
            }

            // Update password
            if ($this->userModel->updatePassword($user['id'], $newPassword)) {
                $this->logActivity($user['id'], 'password_change', 'success');

                $this->json([
                    'success' => true,
                    'message' => 'Password changed successfully!'
                ]);
            } else {
                throw new \RuntimeException('Failed to update password');
            }

        } catch (\Exception $e) {
            $this->logger->error('Password change failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $this->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Delete account
     * POST /profile/delete
     */
    public function deleteAccount(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            $data = $this->getParams();
            $this->validateCSRF();

            $password = $data['password'] ?? '';
            
            if (!$this->userModel->verifyPassword($user['id'], $password)) {
                throw new \RuntimeException('Password is incorrect');
            }

            // Soft delete - mark as deleted
            $this->userModel->update($user['id'], [
                'status' => 'deleted',
                'deleted_at' => date('Y-m-d H:i:s')
            ]);

            $this->logActivity($user['id'], 'account_deletion', 'success');

            // Logout user
                session_destroy();

            $_SESSION['success'] = 'Your account has been deleted successfully';
            $this->redirect('/login');

        } catch (\Exception $e) {
            $this->logger->error('Account deletion failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $_SESSION['errors'] = [$e->getMessage()];
            $this->redirect('/profile');
        }
    }

    /**
     * Export user data
     * GET /profile/export
     */
    public function exportData(\Base $f3): void
    {
        $user = $this->requireAuth();

        try {
            // Get user data
            $userData = $this->userModel->find($user['id']);
            
            // Remove sensitive data
            unset($userData['password'], $userData['ig_pass_enc']);
            
            // Get additional data
            $subscription = $this->userModel->getSubscription($user['id']);
            
            $exportData = [
                'user' => $userData,
                'subscription' => $subscription,
                'exported_at' => date('Y-m-d H:i:s')
            ];

            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="influenxy_data_' . date('Y-m-d') . '.json"');

            echo json_encode($exportData, JSON_PRETTY_PRINT);

        } catch (\Exception $e) {
            $this->logger->error('Data export failed: ' . $e->getMessage(), [
                'user_id' => $user['id']
            ]);

            $_SESSION['errors'] = ['Failed to export data'];
            $this->redirect('/profile');
        }
    }
}
