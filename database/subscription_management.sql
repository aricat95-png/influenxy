-- Sistema de Gestión Automática de Suscripciones
-- Creado: 2025-01-13

-- 1. Tabla de logs de notificaciones
CREATE TABLE IF NOT EXISTS `notification_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `type` varchar(50) NOT NULL COMMENT 'Tipo de notificación (subscription_expiring, etc)',
  `message` text NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `delivered` tinyint(1) DEFAULT 0,
  `email_sent` tinyint(1) DEFAULT 0,
  `sms_sent` tinyint(1) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_notifications` (`user_id`, `type`),
  KEY `idx_created_date` (`created_at`),
  CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Actualizar tabla de suscripciones con más estados
ALTER TABLE `subscriptions` 
MODIFY COLUMN `status` enum('active','cancelled','expired','past_due','pending') DEFAULT 'pending';

-- 3. Trigger para actualizar automáticamente el estado del usuario
DELIMITER ;;

CREATE TRIGGER update_user_subscription_status
AFTER UPDATE ON subscriptions
FOR EACH ROW
BEGIN
    -- Si la suscripción cambia a activa
    IF NEW.status = 'active' AND OLD.status != 'active' THEN
        UPDATE users 
        SET subscription_status = 'active',
            subscription_plan = NEW.plan,
            updated_at = NOW()
        WHERE id = NEW.user_id;
    END IF;
    
    -- Si la suscripción expira o se cancela
    IF NEW.status IN ('expired', 'cancelled', 'past_due') AND OLD.status = 'active' THEN
        UPDATE users 
        SET subscription_status = 'inactive',
            updated_at = NOW()
        WHERE id = NEW.user_id;
    END IF;
END;;

DELIMITER ;

-- 4. Vista para dashboard de suscripciones
CREATE OR REPLACE VIEW subscription_dashboard AS
SELECT 
    s.id as subscription_id,
    s.plan,
    s.amount,
    s.status as subscription_status,
    s.current_period_start,
    s.current_period_end,
    s.paypal_order_id,
    s.created_at as subscription_created,
    u.id as user_id,
    u.name as user_name,
    u.email as user_email,
    u.ig_username,
    u.subscription_status as user_status,
    DATEDIFF(s.current_period_end, NOW()) as days_remaining,
    CASE 
        WHEN s.current_period_end < NOW() THEN 'Expirada'
        WHEN DATEDIFF(s.current_period_end, NOW()) <= 3 THEN 'Por vencer'
        WHEN s.status = 'active' THEN 'Activa'
        ELSE 'Inactiva'
    END as status_label,
    (SELECT COUNT(*) FROM auto_comment_jobs WHERE commenter_user_id = u.id AND status = 'completed') as comments_given,
    (SELECT COUNT(*) FROM auto_comment_jobs WHERE target_user_id = u.id AND status = 'completed') as comments_received
FROM subscriptions s
INNER JOIN users u ON s.user_id = u.id
WHERE s.status IN ('active', 'expired', 'past_due')
ORDER BY s.current_period_end ASC;

-- 5. Procedimiento para obtener estadísticas de renovación
DELIMITER ;;
CREATE PROCEDURE GetRenewalStats()
BEGIN
    SELECT 
        DATE_FORMAT(current_period_end, '%Y-%m') as month,
        COUNT(*) as total_renewals,
        COUNT(CASE WHEN plan = 'basic' THEN 1 END) as basic_renewals,
        COUNT(CASE WHEN plan = 'pro' THEN 1 END) as pro_renewals,
        COUNT(CASE WHEN plan = 'vip' THEN 1 END) as vip_renewals,
        SUM(amount) as renewal_revenue
    FROM subscriptions
    WHERE status = 'active'
    AND current_period_end >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(current_period_end, '%Y-%m')
    ORDER BY month DESC;
END;;
DELIMITER ;

-- 6. Función para calcular días restantes
DELIMITER ;;
CREATE FUNCTION GetDaysRemaining(subscription_id INT) RETURNS INT
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE days_left INT DEFAULT 0;
    
    SELECT GREATEST(0, DATEDIFF(current_period_end, NOW()))
    INTO days_left
    FROM subscriptions 
    WHERE id = subscription_id AND status = 'active';
    
    RETURN days_left;
END;;
DELIMITER ;

-- 7. Evento programado para marcar suscripciones expiradas automáticamente
SET GLOBAL event_scheduler = ON;

CREATE EVENT IF NOT EXISTS auto_expire_subscriptions
ON SCHEDULE EVERY 1 HOUR
STARTS CURRENT_TIMESTAMP
DO
BEGIN
    -- Marcar suscripciones expiradas
    UPDATE subscriptions s
    INNER JOIN users u ON s.user_id = u.id
    SET s.status = 'expired',
        s.updated_at = NOW(),
        u.subscription_status = 'inactive',
        u.updated_at = NOW()
    WHERE s.status = 'active' 
    AND s.current_period_end < NOW();
    
    -- Cancelar trabajos de comentarios automáticos para usuarios expirados
    UPDATE auto_comment_jobs acj
    INNER JOIN users u ON acj.commenter_user_id = u.id
    SET acj.status = 'cancelled',
        acj.updated_at = NOW()
    WHERE acj.status IN ('scheduled', 'processing')
    AND u.subscription_status != 'active';
END;

-- 8. Índices para optimización
CREATE INDEX idx_subscriptions_status_end ON subscriptions(status, current_period_end);
CREATE INDEX idx_users_subscription_status ON users(subscription_status, ig_connected);
CREATE INDEX idx_notifications_user_type_date ON notification_logs(user_id, type, created_at);

-- 9. Datos de ejemplo para testing
INSERT IGNORE INTO `notification_logs` 
(`user_id`, `type`, `message`, `sent_at`, `delivered`) 
VALUES
(1, 'subscription_expiring', 'Tu suscripción Pro vence en 3 días', NOW(), 1);

-- 10. Consultas útiles para administración

-- Ver suscripciones que vencen hoy
-- SELECT * FROM subscription_dashboard WHERE days_remaining = 0;

-- Ver suscripciones que vencen en los próximos 7 días
-- SELECT * FROM subscription_dashboard WHERE days_remaining BETWEEN 0 AND 7 ORDER BY days_remaining;

-- Ver estadísticas de renovación por mes
-- CALL GetRenewalStats();

-- Ver usuarios con más comentarios dados/recibidos
-- SELECT * FROM subscription_dashboard ORDER BY comments_given DESC LIMIT 10;
