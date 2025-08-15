-- ==============================================
-- NOTIFICATION SYSTEM FOR CREDENTIAL ERRORS
-- ==============================================

-- Create notifications table
CREATE TABLE IF NOT EXISTS `user_notifications` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `user_id` int(11) NOT NULL,
    `type` enum('credential_error','auth_failed','connection_lost','system_alert','success') NOT NULL,
    `title` varchar(255) NOT NULL,
    `message` text NOT NULL,
    `data` json NULL,
    `is_read` tinyint(1) DEFAULT 0,
    `is_resolved` tinyint(1) DEFAULT 0,
    `severity` enum('low','medium','high','critical') DEFAULT 'medium',
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `read_at` timestamp NULL DEFAULT NULL,
    `resolved_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_user_notifications_user_id` (`user_id`),
    KEY `idx_user_notifications_type` (`type`),
    KEY `idx_user_notifications_unread` (`user_id`, `is_read`),
    KEY `idx_user_notifications_created` (`created_at`),
    CONSTRAINT `fk_user_notifications_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create authentication logs table
CREATE TABLE IF NOT EXISTS `auth_attempt_logs` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `user_id` int(11) NOT NULL,
    `service` enum('instagram','facebook','twitter') NOT NULL DEFAULT 'instagram',
    `attempt_type` enum('login','comment','post','story','profile_fetch') NOT NULL,
    `status` enum('success','failed','error','timeout') NOT NULL,
    `error_code` varchar(50) NULL,
    `error_message` text NULL,
    `response_data` json NULL,
    `ip_address` varchar(45) NULL,
    `user_agent` varchar(500) NULL,
    `attempted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_auth_logs_user_id` (`user_id`),
    KEY `idx_auth_logs_status` (`status`),
    KEY `idx_auth_logs_service` (`service`),
    KEY `idx_auth_logs_attempted` (`attempted_at`),
    KEY `idx_auth_logs_user_status` (`user_id`, `status`, `attempted_at`),
    CONSTRAINT `fk_auth_logs_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add Instagram connection status fields to users table
ALTER TABLE `users` 
ADD COLUMN IF NOT EXISTS `ig_last_auth_attempt` timestamp NULL DEFAULT NULL,
ADD COLUMN IF NOT EXISTS `ig_last_auth_success` timestamp NULL DEFAULT NULL,
ADD COLUMN IF NOT EXISTS `ig_auth_error_count` int(11) DEFAULT 0,
ADD COLUMN IF NOT EXISTS `ig_status` enum('connected','error','disconnected','suspended') DEFAULT 'disconnected',
ADD COLUMN IF NOT EXISTS `ig_error_message` text NULL;

-- Create index for Instagram status
ALTER TABLE `users` 
ADD INDEX IF NOT EXISTS `idx_users_ig_status` (`ig_status`, `ig_connected`);

-- Insert sample notifications for testing (optional)
INSERT IGNORE INTO `user_notifications` (`user_id`, `type`, `title`, `message`, `severity`) VALUES
(1, 'credential_error', 'Instagram Connection Issue', 'Unable to authenticate with your Instagram account. Please check your credentials and reconnect.', 'high');
