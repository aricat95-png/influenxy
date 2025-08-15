-- Sistema de Comentarios Automáticos usando usuarios registrados
-- Creado: 2025-01-13

-- 1. Tabla de trabajos de comentarios automáticos
CREATE TABLE IF NOT EXISTS `auto_comment_jobs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `post_id` int(11) NOT NULL,
  `post_shortcode` varchar(50) NOT NULL,
  `post_permalink` varchar(255) DEFAULT NULL,
  `target_user_id` int(11) NOT NULL COMMENT 'Usuario que recibe el comentario',
  `commenter_user_id` int(11) NOT NULL COMMENT 'Usuario que hace el comentario',
  `comment_text` text NOT NULL,
  `scheduled_at` datetime NOT NULL,
  `executed_at` datetime DEFAULT NULL,
  `status` enum('scheduled','processing','completed','failed','cancelled') DEFAULT 'scheduled',
  `error_message` text DEFAULT NULL,
  `retry_count` int(11) DEFAULT 0,
  `max_retries` int(11) DEFAULT 3,
  `matching_score` decimal(5,2) DEFAULT NULL COMMENT 'Score de compatibilidad',
  `instagram_comment_id` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_scheduled` (`status`, `scheduled_at`),
  KEY `idx_post` (`post_id`),
  KEY `idx_commenter` (`commenter_user_id`),
  KEY `idx_target` (`target_user_id`),
  KEY `idx_shortcode` (`post_shortcode`),
  CONSTRAINT `fk_auto_comment_post` FOREIGN KEY (`post_id`) REFERENCES `ig_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_auto_comment_commenter` FOREIGN KEY (`commenter_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_auto_comment_target` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabla de estadísticas de comentarios por usuario
CREATE TABLE IF NOT EXISTS `comment_stats` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `comments_given` int(11) DEFAULT 0 COMMENT 'Comentarios que ha dado',
  `comments_received` int(11) DEFAULT 0 COMMENT 'Comentarios que ha recibido',
  `pending_to_give` int(11) DEFAULT 0 COMMENT 'Comentarios pendientes por dar',
  `pending_to_receive` int(11) DEFAULT 0 COMMENT 'Comentarios pendientes por recibir',
  `total_credits` int(11) DEFAULT 0 COMMENT 'Créditos totales acumulados',
  `last_comment_given` datetime DEFAULT NULL,
  `last_comment_received` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_user` (`user_id`),
  CONSTRAINT `fk_comment_stats_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabla de configuraciones del sistema automático
CREATE TABLE IF NOT EXISTS `auto_comment_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `auto_comment_enabled` tinyint(1) DEFAULT 1 COMMENT 'Si el usuario participa en intercambio automático',
  `max_comments_per_day` int(11) DEFAULT 50 COMMENT 'Máximo comentarios por día',
  `preferred_niches` json DEFAULT NULL COMMENT 'Nichos preferidos para comentar',
  `avoid_users` json DEFAULT NULL COMMENT 'IDs de usuarios a evitar',
  `custom_templates` json DEFAULT NULL COMMENT 'Plantillas personalizadas de comentarios',
  `active_hours_start` time DEFAULT '08:00:00',
  `active_hours_end` time DEFAULT '23:00:00',
  `timezone` varchar(50) DEFAULT 'America/Mexico_City',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_user_settings` (`user_id`),
  CONSTRAINT `fk_auto_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabla de historial de intercambios
CREATE TABLE IF NOT EXISTS `comment_exchange_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `giver_user_id` int(11) NOT NULL,
  `receiver_user_id` int(11) NOT NULL,
  `post_id` int(11) NOT NULL,
  `comment_job_id` int(11) NOT NULL,
  `comment_text` text NOT NULL,
  `instagram_comment_id` varchar(100) DEFAULT NULL,
  `matching_score` decimal(5,2) DEFAULT NULL,
  `execution_time` datetime NOT NULL,
  `response_received` tinyint(1) DEFAULT 0 COMMENT 'Si hubo respuesta del receptor',
  `engagement_boost` decimal(8,2) DEFAULT NULL COMMENT 'Aumento en engagement del post',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_giver` (`giver_user_id`),
  KEY `idx_receiver` (`receiver_user_id`),
  KEY `idx_post_exchange` (`post_id`),
  KEY `idx_execution_time` (`execution_time`),
  CONSTRAINT `fk_exchange_giver` FOREIGN KEY (`giver_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exchange_receiver` FOREIGN KEY (`receiver_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exchange_post` FOREIGN KEY (`post_id`) REFERENCES `ig_posts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_exchange_job` FOREIGN KEY (`comment_job_id`) REFERENCES `auto_comment_jobs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Índices adicionales para optimización
CREATE INDEX idx_auto_jobs_today ON auto_comment_jobs(commenter_user_id, DATE(created_at));
CREATE INDEX idx_auto_jobs_execution ON auto_comment_jobs(status, scheduled_at);
CREATE INDEX idx_stats_balance ON comment_stats(comments_given, comments_received);

-- 6. Insertar configuraciones por defecto para usuarios existentes
INSERT IGNORE INTO comment_stats (user_id) 
SELECT id FROM users WHERE ig_connected = 1 AND status = 'active';

INSERT IGNORE INTO auto_comment_settings (user_id)
SELECT id FROM users WHERE ig_connected = 1 AND status = 'active';

-- 7. Triggers para mantener estadísticas actualizadas
DELIMITER ;;

-- Trigger cuando se completa un comentario
CREATE TRIGGER update_stats_on_comment_complete
AFTER UPDATE ON auto_comment_jobs
FOR EACH ROW
BEGIN
    IF NEW.status = 'completed' AND OLD.status != 'completed' THEN
        -- Actualizar stats del que da comentario
        INSERT INTO comment_stats (user_id, comments_given, last_comment_given)
        VALUES (NEW.commenter_user_id, 1, NEW.executed_at)
        ON DUPLICATE KEY UPDATE 
            comments_given = comments_given + 1,
            last_comment_given = NEW.executed_at;
            
        -- Actualizar stats del que recibe comentario
        INSERT INTO comment_stats (user_id, comments_received, last_comment_received)
        VALUES (NEW.target_user_id, 1, NEW.executed_at)
        ON DUPLICATE KEY UPDATE 
            comments_received = comments_received + 1,
            last_comment_received = NEW.executed_at;
            
        -- Insertar en historial
        INSERT INTO comment_exchange_history 
        (giver_user_id, receiver_user_id, post_id, comment_job_id, comment_text, 
         instagram_comment_id, matching_score, execution_time)
        VALUES 
        (NEW.commenter_user_id, NEW.target_user_id, NEW.post_id, NEW.id, 
         NEW.comment_text, NEW.instagram_comment_id, NEW.matching_score, NEW.executed_at);
    END IF;
END;;

-- Trigger cuando se programa un comentario
CREATE TRIGGER update_pending_on_schedule
AFTER INSERT ON auto_comment_jobs
FOR EACH ROW
BEGIN
    -- Actualizar comentarios pendientes por dar
    INSERT INTO comment_stats (user_id, pending_to_give)
    VALUES (NEW.commenter_user_id, 1)
    ON DUPLICATE KEY UPDATE pending_to_give = pending_to_give + 1;
    
    -- Actualizar comentarios pendientes por recibir
    INSERT INTO comment_stats (user_id, pending_to_receive)
    VALUES (NEW.target_user_id, 1)
    ON DUPLICATE KEY UPDATE pending_to_receive = pending_to_receive + 1;
END;;

DELIMITER ;

-- 8. Vista para estadísticas rápidas
CREATE OR REPLACE VIEW user_comment_dashboard AS
SELECT 
    u.id,
    u.name,
    u.ig_username,
    u.followers_count,
    COALESCE(cs.comments_given, 0) as comments_given,
    COALESCE(cs.comments_received, 0) as comments_received,
    COALESCE(cs.pending_to_give, 0) as pending_to_give,
    COALESCE(cs.pending_to_receive, 0) as pending_to_receive,
    (COALESCE(cs.comments_given, 0) - COALESCE(cs.comments_received, 0)) as balance,
    COALESCE(cs.total_credits, 0) as total_credits,
    acs.auto_comment_enabled,
    acs.max_comments_per_day,
    u.subscription_status,
    u.last_activity
FROM users u
LEFT JOIN comment_stats cs ON u.id = cs.user_id
LEFT JOIN auto_comment_settings acs ON u.id = acs.user_id
WHERE u.ig_connected = 1 AND u.status = 'active';

-- 9. Procedimiento para obtener usuarios elegibles para comentar
DELIMITER ;;
CREATE PROCEDURE GetEligibleCommenters(IN target_user_id INT, IN post_id INT, IN limit_count INT)
BEGIN
    SELECT 
        u.*,
        cs.comments_given,
        cs.comments_received,
        (cs.comments_given - cs.comments_received) as balance,
        acs.auto_comment_enabled,
        acs.max_comments_per_day,
        COUNT(today_comments.id) as today_comment_count
    FROM users u
    INNER JOIN comment_stats cs ON u.id = cs.user_id
    INNER JOIN auto_comment_settings acs ON u.id = acs.user_id
    LEFT JOIN auto_comment_jobs today_comments ON u.id = today_comments.commenter_user_id 
        AND DATE(today_comments.created_at) = CURDATE()
    WHERE u.id != target_user_id  -- No comentar en posts propios
    AND u.ig_connected = 1
    AND u.status = 'active'
    AND u.subscription_status = 'active'
    AND acs.auto_comment_enabled = 1
    AND u.ig_username IS NOT NULL
    AND u.ig_pass_enc IS NOT NULL
    AND NOT EXISTS (
        SELECT 1 FROM auto_comment_jobs existing 
        WHERE existing.commenter_user_id = u.id 
        AND existing.post_id = post_id
    )
    GROUP BY u.id
    HAVING today_comment_count < acs.max_comments_per_day
    AND (balance > -10 OR cs.comments_given < 5)  -- Permitir nuevos usuarios
    ORDER BY balance DESC, cs.comments_given ASC, RAND()
    LIMIT limit_count;
END;;
DELIMITER ;

-- 10. Eventos programados para limpieza automática
SET GLOBAL event_scheduler = ON;

-- Limpiar trabajos antiguos completados (más de 30 días)
CREATE EVENT IF NOT EXISTS cleanup_old_comment_jobs
ON SCHEDULE EVERY 1 DAY
STARTS CURRENT_TIMESTAMP
DO
DELETE FROM auto_comment_jobs 
WHERE status IN ('completed', 'failed') 
AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY);

-- Limpiar historial muy antiguo (más de 90 días)
CREATE EVENT IF NOT EXISTS cleanup_old_exchange_history
ON SCHEDULE EVERY 1 WEEK
STARTS CURRENT_TIMESTAMP
DO
DELETE FROM comment_exchange_history 
WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);

-- Comentarios de ejemplo para testing
INSERT INTO `auto_comment_jobs` 
(`post_id`, `post_shortcode`, `target_user_id`, `commenter_user_id`, `comment_text`, `scheduled_at`, `status`, `matching_score`) 
VALUES
(1, 'DGQcjdpP0aK', 1, 2, '¡Qué increíble! Me encanta tu contenido 🔥', DATE_ADD(NOW(), INTERVAL 5 MINUTE), 'scheduled', 0.85),
(1, 'DGQcjdpP0aK', 1, 3, 'Brutal! Eres toda una inspiración ✨', DATE_ADD(NOW(), INTERVAL 10 MINUTE), 'scheduled', 0.72);
