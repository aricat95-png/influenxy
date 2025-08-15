-- Script para limpiar la base de datos y empezar fresco
-- Basado en smartbm8_influenxy (4).sql pero sin datos dummy

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- Desactivar foreign key checks temporalmente
SET FOREIGN_KEY_CHECKS = 0;

-- Limpiar todas las tablas (mantener estructura, eliminar datos)
TRUNCATE TABLE `user_rate_limits`;
TRUNCATE TABLE `influencer_payments`;
TRUNCATE TABLE `campaign_applications`;
TRUNCATE TABLE `comment_jobs`;
TRUNCATE TABLE `ig_posts`;
TRUNCATE TABLE `activity_logs`;
TRUNCATE TABLE `campaigns`;
TRUNCATE TABLE `companies`;
TRUNCATE TABLE `subscriptions`;
TRUNCATE TABLE `paypal_orders`;
TRUNCATE TABLE `notifications`;
TRUNCATE TABLE `password_reset_tokens`;
TRUNCATE TABLE `users`;

-- Reactivar foreign key checks
SET FOREIGN_KEY_CHECKS = 1;

-- Insertar solo el usuario administrador
INSERT INTO `users` (`id`, `name`, `email`, `password`, `user_type`, `role`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Administrador', 'admin@influenxy.com', '$2y$10$/0uog/0NRQc9lkgjak.1huBMtFZGcrtxIPoOsbkGNqMDJDw5WBXOO', 'influencer', 'admin', 'active', NOW(), NOW());

-- Mantener configuraciones del sistema
UPDATE `system_settings` SET `value` = 'true' WHERE `key` = 'instagram_api_enabled';
UPDATE `system_settings` SET `value` = 'true' WHERE `key` = 'registrations_enabled';

-- Reset AUTO_INCREMENT para todas las tablas
ALTER TABLE `activity_logs` AUTO_INCREMENT = 1;
ALTER TABLE `campaigns` AUTO_INCREMENT = 1;
ALTER TABLE `campaign_applications` AUTO_INCREMENT = 1;
ALTER TABLE `comment_jobs` AUTO_INCREMENT = 1;
ALTER TABLE `companies` AUTO_INCREMENT = 1;
ALTER TABLE `ig_posts` AUTO_INCREMENT = 1;
ALTER TABLE `influencer_payments` AUTO_INCREMENT = 1;
ALTER TABLE `notifications` AUTO_INCREMENT = 1;
ALTER TABLE `password_reset_tokens` AUTO_INCREMENT = 1;
ALTER TABLE `paypal_orders` AUTO_INCREMENT = 1;
ALTER TABLE `subscriptions` AUTO_INCREMENT = 1;
ALTER TABLE `users` AUTO_INCREMENT = 2;
ALTER TABLE `user_rate_limits` AUTO_INCREMENT = 1;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- Mensaje de confirmación
SELECT 'Base de datos limpia exitosamente. Solo queda el usuario admin.' as 'Estado';
