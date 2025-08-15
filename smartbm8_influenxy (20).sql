-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost:3306
-- Tiempo de generación: 14-08-2025 a las 21:19:38
-- Versión del servidor: 5.7.23-23
-- Versión de PHP: 8.1.33

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `smartbm8_influenxy`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `job_id` int(11) DEFAULT NULL,
  `action` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('success','failed','pending') COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `details` json DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `auth_attempt_logs`
--

CREATE TABLE `auth_attempt_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `platform` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'instagram',
  `action` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('success','failed','error') COLLATE utf8mb4_unicode_ci NOT NULL,
  `error_code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `auto_comment_jobs`
--

CREATE TABLE `auto_comment_jobs` (
  `id` int(11) NOT NULL,
  `post_id` int(11) NOT NULL,
  `post_shortcode` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `post_permalink` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_user_id` int(11) NOT NULL COMMENT 'Usuario que recibe el comentario',
  `commenter_user_id` int(11) NOT NULL COMMENT 'Usuario que hace el comentario',
  `comment_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `scheduled_at` datetime NOT NULL,
  `executed_at` datetime DEFAULT NULL,
  `status` enum('scheduled','processing','completed','failed','cancelled') COLLATE utf8mb4_unicode_ci DEFAULT 'scheduled',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `retry_count` int(11) DEFAULT '0',
  `max_retries` int(11) DEFAULT '3',
  `matching_score` decimal(5,2) DEFAULT NULL COMMENT 'Score de compatibilidad',
  `instagram_comment_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `auto_comment_jobs`
--

INSERT INTO `auto_comment_jobs` (`id`, `post_id`, `post_shortcode`, `post_permalink`, `target_user_id`, `commenter_user_id`, `comment_text`, `scheduled_at`, `executed_at`, `status`, `error_message`, `retry_count`, `max_retries`, `matching_score`, `instagram_comment_id`, `created_at`, `updated_at`) VALUES
(1, 5, 'DGQcjdpP0aK', NULL, 1, 1, '¡Qué increíble! Me encanta tu contenido 🔥', '2025-08-13 17:23:33', NULL, 'cancelled', NULL, 0, 3, 0.85, NULL, '2025-08-13 23:18:33', '2025-08-13 23:23:08'),
(2, 27, 'DNWv6u8M02O', 'https://www.instagram.com/p/DNWv6u8M02O', 2, 1, 'Tu honestidad es lo que más admiro 👏', '2025-08-14 21:25:08', NULL, 'scheduled', NULL, 0, 3, 0.57, NULL, '2025-08-15 03:15:51', '2025-08-15 03:15:51');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `auto_comment_settings`
--

CREATE TABLE `auto_comment_settings` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `auto_comment_enabled` tinyint(1) DEFAULT '1' COMMENT 'Si el usuario participa en intercambio automático',
  `max_comments_per_day` int(11) DEFAULT '50' COMMENT 'Máximo comentarios por día',
  `preferred_niches` json DEFAULT NULL COMMENT 'Nichos preferidos para comentar',
  `avoid_users` json DEFAULT NULL COMMENT 'IDs de usuarios a evitar',
  `custom_templates` json DEFAULT NULL COMMENT 'Plantillas personalizadas de comentarios',
  `active_hours_start` time DEFAULT '08:00:00',
  `active_hours_end` time DEFAULT '23:00:00',
  `timezone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'America/Mexico_City',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `auto_comment_settings`
--

INSERT INTO `auto_comment_settings` (`id`, `user_id`, `auto_comment_enabled`, `max_comments_per_day`, `preferred_niches`, `avoid_users`, `custom_templates`, `active_hours_start`, `active_hours_end`, `timezone`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 25, NULL, NULL, NULL, '08:00:00', '23:00:00', 'America/Mexico_City', '2025-08-13 23:18:33', '2025-08-14 03:06:28'),
(10, 2, 1, 25, NULL, NULL, NULL, '08:00:00', '23:00:00', 'America/Mexico_City', '2025-08-15 02:50:34', '2025-08-15 02:50:34');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `campaigns`
--

CREATE TABLE `campaigns` (
  `id` int(11) NOT NULL,
  `company_id` int(11) NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `budget` decimal(10,2) NOT NULL,
  `fee_percent` tinyint(4) NOT NULL DEFAULT '10',
  `requirements` json DEFAULT NULL,
  `deliverables` text COLLATE utf8mb4_unicode_ci,
  `deadline` date DEFAULT NULL,
  `status` enum('draft','open','closed','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `max_applications` int(11) DEFAULT NULL,
  `applications_count` int(11) DEFAULT '0',
  `image` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `campaign_applications`
--

CREATE TABLE `campaign_applications` (
  `id` int(11) NOT NULL,
  `campaign_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `agreed_fee` decimal(10,2) NOT NULL,
  `status` enum('pending','accepted','rejected','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `application_message` text COLLATE utf8mb4_unicode_ci,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci,
  `completion_proof` text COLLATE utf8mb4_unicode_ci,
  `completion_date` timestamp NULL DEFAULT NULL,
  `payment_status` enum('pending','paid','failed') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `paid_at` timestamp NULL DEFAULT NULL,
  `applied_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `comment_exchange_history`
--

CREATE TABLE `comment_exchange_history` (
  `id` int(11) NOT NULL,
  `giver_user_id` int(11) NOT NULL,
  `receiver_user_id` int(11) NOT NULL,
  `post_id` int(11) NOT NULL,
  `comment_job_id` int(11) NOT NULL,
  `comment_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `instagram_comment_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `matching_score` decimal(5,2) DEFAULT NULL,
  `execution_time` datetime NOT NULL,
  `response_received` tinyint(1) DEFAULT '0' COMMENT 'Si hubo respuesta del receptor',
  `engagement_boost` decimal(8,2) DEFAULT NULL COMMENT 'Aumento en engagement del post',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `comment_jobs`
--

CREATE TABLE `comment_jobs` (
  `id` int(11) NOT NULL,
  `post_id` int(11) NOT NULL,
  `commenter_user_id` int(11) NOT NULL,
  `target_user_id` int(11) NOT NULL,
  `comment_text` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `scheduled_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `executed_at` timestamp NULL DEFAULT NULL,
  `status` enum('pending','processing','completed','failed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `retry_count` tinyint(4) DEFAULT '0',
  `max_retries` tinyint(4) DEFAULT '3',
  `priority` tinyint(4) DEFAULT '5',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `comment_stats`
--

CREATE TABLE `comment_stats` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `comments_given` int(11) DEFAULT '0' COMMENT 'Comentarios que ha dado',
  `comments_received` int(11) DEFAULT '0' COMMENT 'Comentarios que ha recibido',
  `pending_to_give` int(11) DEFAULT '0' COMMENT 'Comentarios pendientes por dar',
  `pending_to_receive` int(11) DEFAULT '0' COMMENT 'Comentarios pendientes por recibir',
  `total_credits` int(11) DEFAULT '0' COMMENT 'Créditos totales acumulados',
  `last_comment_given` datetime DEFAULT NULL,
  `last_comment_received` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `comment_stats`
--

INSERT INTO `comment_stats` (`id`, `user_id`, `comments_given`, `comments_received`, `pending_to_give`, `pending_to_receive`, `total_credits`, `last_comment_given`, `last_comment_received`, `created_at`, `updated_at`) VALUES
(1, 1, 0, 0, 1, 0, 0, NULL, NULL, '2025-08-13 23:18:33', '2025-08-15 03:15:51'),
(4, 2, 0, 0, 0, 1, 0, NULL, NULL, '2025-08-15 03:15:51', '2025-08-15 03:15:51');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `companies`
--

CREATE TABLE `companies` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `company_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `industry` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `website` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `company_size` enum('startup','small','medium','large','enterprise') COLLATE utf8mb4_unicode_ci DEFAULT 'startup',
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `logo` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','active','inactive','suspended','rejected') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ig_posts`
--

CREATE TABLE `ig_posts` (
  `id` int(11) NOT NULL,
  `author_user_id` int(11) NOT NULL,
  `media_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `shortcode` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `permalink` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `caption` text COLLATE utf8mb4_unicode_ci,
  `media_type` enum('image','video','carousel') COLLATE utf8mb4_unicode_ci DEFAULT 'image',
  `likes_count` int(11) DEFAULT '0',
  `comments_count` int(11) DEFAULT '0',
  `posted_at` timestamp NULL DEFAULT NULL,
  `fetched_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `last_commented_at` timestamp NULL DEFAULT NULL,
  `comment_jobs_created` tinyint(1) DEFAULT '0',
  `media_url` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `ig_posts`
--

INSERT INTO `ig_posts` (`id`, `author_user_id`, `media_id`, `shortcode`, `permalink`, `caption`, `media_type`, `likes_count`, `comments_count`, `posted_at`, `fetched_at`, `last_commented_at`, `comment_jobs_created`, `media_url`) VALUES
(5, 1, '3571480086819325578_43013450602', 'DGQcjdpP0aK', 'https://www.instagram.com/p/DGQcjdpP0aK/', '', 'video', 0, 0, '2025-02-19 14:00:52', '2025-08-14 22:30:08', '2025-08-15 00:49:23', 1, 'https://scontent-ams4-1.cdninstagram.com/o1/v/t2/f2/m367/AQPJyiQBDhm3f_tip_jzTdqUeM_EaqZ47xSlOaq12S6WqW2T2eFhpu-0O4du_a2HvSgoh4I8BT_YnqXTWT4KsZFxswX79pd1E2KLyTY.mp4?_nc_cat=103&_nc_sid=5e9851&_nc_ht=scontent-ams4-1.cdninstagram.com&_nc_ohc=8dftpfGXkikQ7kNvwHyxsVR&efg=eyJ2ZW5jb2RlX3RhZyI6Inhwdl9wcm9ncmVzc2l2ZS5JTlNUQUdSQU0uQ0xJUFMuQzMuNzIwLmRhc2hfYmFzZWxpbmVfMV92MSIsInhwdl9hc3NldF9pZCI6NjQ2ODEwNTc3ODM3MTkyLCJ2aV91c2VjYXNlX2lkIjoxMDA5OSwiZHVyYXRpb25fcyI6MzMsInVybGdlbl9zb3VyY2UiOiJ3d3cifQ%3D%3D&ccb=17-1&vs=e4f9a96770075f17&_nc_vs=HBksFQIYQGlnX2VwaGVtZXJhbC82MDQzRTVBRTc2MzE0MDE2MTQwRjA4OEIyOTZCOTZBQl92aWRlb19kYXNoaW5pdC5tcDQVAALIARIAFQIYOnBhc3N0aHJvdWdoX2V2ZXJzdG9yZS9HTEE3b3h3SVZjRlYxQ3NDQUZEcHY1N0NzME05YnFfRUFBQUYVAgLIARIAKAAYABsCiAd1c2Vfb2lsATEScHJvZ3Jlc3NpdmVfcmVjaXBlATEVAAAmkPLUq6qRpgIVAigCQzMsF0BAwAAAAAAAGBJkYXNoX2Jhc2VsaW5lXzFfdjERAHX-B2XmnQEA&_nc_gid=u7c9tfznZwRQFkwRhRSy3g&_nc_zt=28&oh=00_AfVxDarbalT3sfma0GZ0dVuHDAsUTs3EjFBkhDfbe8Md1g&oe=68A44898'),
(6, 1, '3570755291010611123_43013450602', 'DGN3wS8iLez', 'https://www.instagram.com/p/DGN3wS8iLez/', 'The Secret Behind Businesses That Sell More 🛒\n📢 It’s not luck—it’s strategy. The businesses making the most money follow these 3 powerful principles. Do you? 🔥📊\n\n🔹 1. Visibility = Sales 🚀\nIf people don’t know you exist, they can’t buy from you! Successful businesses show up consistently on social media, Google, and local directories to stay top-of-mind.\n\n🔹 2. Trust Converts Browsers Into Buyers 💳\nPeople buy from brands they trust. How do you build trust? ✅ Professional branding ✅ Consistent content ✅ Positive customer reviews ✅ A well-designed website that makes it easy to buy.\n\n🔹 3. Marketing Isn’t an Expense—It’s an Investment 📈\nThe businesses making the most money invest in marketing because they know that every dollar spent wisely brings in more customers. Ads, SEO, and strategic content creation all work together to bring real sales, not just likes.\n\n✨ Want to make your business stand out and sell more? Let’s talk!\n\n📞 305-464-2246\n🌎 FlameFoxStudio.com\n\n#SmallBusinessSuccess #MarketingStrategy #SellMore #FlameFoxStudio', 'image', 0, 0, '2025-02-18 14:00:24', '2025-08-14 22:30:08', '2025-08-15 00:49:25', 1, 'https://scontent-ams4-1.cdninstagram.com/v/t39.30808-6/488656947_1419626519008945_6754886100951871141_n.jpg?stp=dst-jpg_e35_tt6&efg=eyJ2ZW5jb2RlX3RhZyI6IkZFRUQuaW1hZ2VfdXJsZ2VuLjEwODB4MTM1MC5zZHIuZjMwODA4LmRlZmF1bHRfaW1hZ2UuYzIifQ&_nc_ht=scontent-ams4-1.cdninstagram.com&_nc_cat=101&_nc_oc=Q6cZ2QFn-OwsPby_zaT2ldhG8Lx9ww32CW87SITdudcZ-9PQtZ3NSIuDR8gugnEdxFdPnJE&_nc_ohc=ydEdCfSymY8Q7kNvwHqM2Cn&_nc_gid=u7c9tfznZwRQFkwRhRSy3g&edm=AP4sbd4AAAAA&ccb=7-5&ig_cache_key=MzU3MDc1NTI5MTAxMDYxMTEyMw%3D%3D.3-ccb7-5&oh=00_AfVCRDNvwa0CuBlX-9oHx5T6PifZZmqb6rWMagZ9whzYEQ&oe=68A42524&_nc_sid=7a9f4b'),
(27, 2, '3699354888249232782_58347459845', 'DNWv6u8M02O', 'https://www.instagram.com/p/DNWv6u8M02O', '💕 Perfume de My Melody', 'image', 0, 0, '2025-08-15 00:24:49', '2025-08-15 01:07:53', '2025-08-15 01:07:53', 1, 'https://scontent-ams2-1.cdninstagram.com/v/t51.2885-15/531510946_17968278431947846_1445956411969843495_n.jpg?stp=dst-jpg_e35_tt6&efg=eyJ2ZW5jb2RlX3RhZyI6IkZFRUQuaW1hZ2VfdXJsZ2VuLjczNng3MzYuc2RyLmY4Mjc4Ny5kZWZhdWx0X2ltYWdlLmMyIn0&_nc_ht=scontent-ams2-1.cdninstagram.com&_nc_cat=110&_nc_oc=Q6cZ2QEWUxsqxFXcF-4womVxVFg7Ewd-xZ-uvvMB0kaIXnkp1DvzWf2AjAEiY6CDSpRBWc0&_nc_ohc=qv5X6y6AHWQQ7kNvwG2CTLA&_nc_gid=cGiFPfULU6EGVM1Ui3wZNQ&edm=AP4sbd4BAAAA&ccb=7-5&ig_cache_key=MzY5OTM1NDg4ODI0OTIzMjc4Mg%3D%3D.3-ccb7-5&oh=00_AfXSX2GK6IAiBGptbDUrGS4eB5vMGWYvReQ2JZj3Wck0BA&oe=68A45D0E&_nc_sid=7a9f4b'),
(32, 1, '3699430252728163558_43013450602', 'DNXBDblMhzm', 'https://www.instagram.com/p/DNXBDblMhzm', 'Proximamentes grandes sorpresas vienen para potenciar sus negocios.', 'image', 1, 0, '2025-08-15 08:54:33', '2025-08-15 02:55:47', '2025-08-15 03:02:03', 1, 'https://scontent-ams4-1.cdninstagram.com/v/t51.2885-15/534796271_18055128842434603_4821574509110363440_n.webp?efg=eyJ2ZW5jb2RlX3RhZyI6IkZFRUQuaW1hZ2VfdXJsZ2VuLjE0NDB4MTQ0MC5zZHIuZjgyNzg3LmRlZmF1bHRfaW1hZ2UuYzIifQ&_nc_ht=scontent-ams4-1.cdninstagram.com&_nc_cat=107&_nc_oc=Q6cZ2QGGbt49I_ODSZqzdXhpxjvOGt7XcogNOgbDOXyrj_6SmcgsqxDM708hVzK6c0960-0&_nc_ohc=ysidIW0OeocQ7kNvwHI7pRe&_nc_gid=zYQYknKz3d4qH_n1lNEcKQ&edm=AP4sbd4BAAAA&ccb=7-5&ig_cache_key=MzY5OTQzMDI1MjcyODE2MzU1OA%3D%3D.3-ccb7-5&oh=00_AfX_e8OAigH3mdvzEWMN5FkOjX0Jck-UqoTY1a2XhO_0HA&oe=68A47EFB&_nc_sid=7a9f4b'),
(37, 1, '3568581031353902753_43013450602', 'DGGJYp2C-ah', 'https://www.instagram.com/p/DGGJYp2C-ah', 'Want More Customers? 🚀\n📢 Posting isn’t enough. If you want your business to grow, you need the right strategy. Here’s how to attract more customers—without breaking the bank! 💰📲\n\n🔹 Optimize Your Social Media Profiles – Make sure your bio, links, and branding clearly tell people who you are and what you offer. First impressions matter!\n\n🔹 Post With Purpose – Random posts don’t drive sales. Share content that solves problems, answers questions, or shows how your product/service changes lives.\n\n🔹 Engage With Your Audience – Don’t just post and disappear! Reply to comments, ask questions, and build connections. Customers buy from businesses they trust.\n\n🔹 Use High-Quality Visuals – Eye-catching images and videos stop the scroll and get people to pay attention.\n\n🔹 Leverage Customer Reviews & Testimonials – Nothing builds trust faster than happy customers sharing their experiences!\n\n🔹 Make Your Website Work For You – Your website should be easy to navigate, mobile-friendly, and designed to convert visitors into buyers.\n\n🔹 Run Strategic Promotions – Offer limited-time deals, freebies, or exclusive content to encourage engagement and attract new customers.\n\n🚀 Let’s create a marketing strategy that actually brings results!\n\n📞 305-464-2246\n🌎 FlameFoxStudio.com\n\n#MarketingTips #SmallBusinessGrowth #GetMoreCustomers #FlameFoxStudio', 'image', 0, 0, '2025-02-15 14:00:32', '2025-08-15 03:02:13', '2025-08-15 03:16:49', 1, 'https://scontent-ams2-1.cdninstagram.com/v/t39.30808-6/488701893_1419616655676598_825336622586133500_n.jpg?stp=dst-jpg_e35_tt6&efg=eyJ2ZW5jb2RlX3RhZyI6IkZFRUQuaW1hZ2VfdXJsZ2VuLjEwODB4MTM1MC5zZHIuZjMwODA4LmRlZmF1bHRfaW1hZ2UuYzIifQ&_nc_ht=scontent-ams2-1.cdninstagram.com&_nc_cat=110&_nc_oc=Q6cZ2QGGbt49I_ODSZqzdXhpxjvOGt7XcogNOgbDOXyrj_6SmcgsqxDM708hVzK6c0960-0&_nc_ohc=W-sEZ_uJ70IQ7kNvwG3YOru&_nc_gid=zYQYknKz3d4qH_n1lNEcKQ&edm=AP4sbd4AAAAA&ccb=7-5&ig_cache_key=MzU2ODU4MTAzMTM1MzkwMjc1Mw%3D%3D.3-ccb7-5&oh=00_AfXQ89_NVABMgY0aUeAzgsV1hM2lkmsYB1Hvolhf5d-xpA&oe=68A47564&_nc_sid=7a9f4b'),
(38, 1, '3567846003210669194_43013450602', 'DGDiQliq0yK', 'https://www.instagram.com/p/DGDiQliq0yK', 'Is a Website Still Worth It in 2025? 🌐\n\n📢 Social media comes and goes… but your website is YOURS. Don’t rely on unpredictable algorithms to sell for you. Here’s why your website is your best salesperson, working for you 24/7. 📲💰\n\n🔹 Full Control Over Your Brand – Unlike social media, you own your website and control how your business is presented. No sudden changes in reach or visibility.\n\n🔹 24/7 Sales Machine – Your website never sleeps! Customers can find, learn about, and purchase from you at any time.\n\n🔹 Credibility & Trust – A professional website makes your business look reliable and legitimate, increasing customer confidence.\n\n🔹 Better Customer Experience – Provide clear info, easy navigation, and a seamless checkout process to convert visitors into buyers.\n\n🔹 SEO = More Traffic – With the right strategy, your website can rank on Google and bring in organic (free!) visitors daily.\n\n🔹 One-Time Investment, Long-Term Gains – Unlike paid ads or social posts, a well-built website keeps bringing in customers without ongoing costs.\n\n🚀 Need a website that works FOR you? Let’s build it!\n\n📞 305-464-2246\n🌎 FlameFoxStudio.com\n\n#WebDesign #BusinessGrowth #Marketing2025 #OnlineSuccess #FlameFoxStudio', 'image', 0, 0, '2025-02-14 13:40:09', '2025-08-15 03:16:49', NULL, 0, 'https://scontent-ams2-1.cdninstagram.com/v/t39.30808-6/488657464_1419614722343458_3438414165400650969_n.jpg?stp=dst-jpg_e35_tt6&efg=eyJ2ZW5jb2RlX3RhZyI6IkZFRUQuaW1hZ2VfdXJsZ2VuLjEwODB4MTM1MC5zZHIuZjMwODA4LmRlZmF1bHRfaW1hZ2UuYzIifQ&_nc_ht=scontent-ams2-1.cdninstagram.com&_nc_cat=110&_nc_oc=Q6cZ2QEalhcxG8K7Faov8meHxQFh6_E1Mq7yWaDLENwS2gcE9dKLTwR4gsMzrky7ewdu6nQ&_nc_ohc=tBXMDILzvrUQ7kNvwFICZ4k&_nc_gid=quBR-cpm2JRWkmP4eb9T-A&edm=AP4sbd4AAAAA&ccb=7-5&ig_cache_key=MzU2Nzg0NjAwMzIxMDY2OTE5NA%3D%3D.3-ccb7-5&oh=00_AfVyuwb0cQVWMDIMRdkSFObPIUXVxV_k7qDu_KtixtGXUQ&oe=68A460E2&_nc_sid=7a9f4b');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `influencer_payments`
--

CREATE TABLE `influencer_payments` (
  `id` int(11) NOT NULL,
  `application_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `paypal_payout_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('PENDING','SUCCESS','FAILED','CANCELLED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PENDING',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `data` json DEFAULT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notification_logs`
--

CREATE TABLE `notification_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Tipo de notificación (subscription_expiring, etc)',
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `delivered` tinyint(1) DEFAULT '0',
  `email_sent` tinyint(1) DEFAULT '0',
  `sms_sent` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `notification_logs`
--

INSERT INTO `notification_logs` (`id`, `user_id`, `type`, `message`, `sent_at`, `delivered`, `email_sent`, `sms_sent`, `created_at`) VALUES
(1, 1, 'subscription_expiring', 'Tu suscripción Pro vence en 3 días', '2025-08-13 17:18:33', 1, 0, 0, '2025-08-13 23:18:33');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `id` int(11) NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `paypal_orders`
--

CREATE TABLE `paypal_orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `order_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `plan` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `type` enum('subscription','campaign_payment') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'subscription',
  `amount` decimal(10,2) NOT NULL,
  `status` enum('created','completed','cancelled','refunded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'created',
  `capture_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `refund_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `refunded_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `subscriptions`
--

CREATE TABLE `subscriptions` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `plan` enum('basic','pro','vip') COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('active','inactive','cancelled','past_due','refunded','expired','pending') COLLATE utf8mb4_unicode_ci DEFAULT 'inactive',
  `paypal_order_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `current_period_start` timestamp NULL DEFAULT NULL,
  `current_period_end` timestamp NULL DEFAULT NULL,
  `cancelled_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `subscriptions`
--

INSERT INTO `subscriptions` (`id`, `user_id`, `plan`, `amount`, `status`, `paypal_order_id`, `current_period_start`, `current_period_end`, `cancelled_at`, `created_at`, `updated_at`) VALUES
(1, 1, 'pro', 0.00, 'active', NULL, '2025-08-14 01:15:25', '2025-09-14 01:15:25', NULL, '2025-08-14 01:15:25', '2025-08-14 01:15:25'),
(2, 1, 'pro', 29.99, 'active', NULL, '2025-08-14 01:17:39', '2025-09-14 01:17:39', NULL, '2025-08-14 01:17:39', '2025-08-14 01:17:39'),
(3, 2, 'pro', 29.99, 'active', NULL, '2025-08-15 01:07:30', '2025-09-15 01:07:30', NULL, '2025-08-15 01:07:30', '2025-08-15 01:07:30');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `system_settings`
--

CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL,
  `key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text COLLATE utf8mb4_unicode_ci,
  `type` enum('string','integer','boolean','json') COLLATE utf8mb4_unicode_ci DEFAULT 'string',
  `description` text COLLATE utf8mb4_unicode_ci,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `system_settings`
--

INSERT INTO `system_settings` (`id`, `key`, `value`, `type`, `description`, `updated_at`) VALUES
(1, 'app_name', 'Influenxy', 'string', 'Nombre de la aplicación', '2025-08-12 16:50:14'),
(2, 'maintenance_mode', 'false', 'boolean', 'Modo de mantenimiento', '2025-08-12 16:50:14'),
(3, 'max_comments_per_hour', '10', 'integer', 'Máximo comentarios por hora', '2025-08-12 16:50:14'),
(4, 'max_comments_per_day', '100', 'integer', 'Máximo comentarios por día', '2025-08-12 16:50:14'),
(5, 'comment_delay_min', '30', 'integer', 'Retraso mínimo entre comentarios (minutos)', '2025-08-12 16:50:14'),
(6, 'comment_delay_max', '360', 'integer', 'Retraso máximo entre comentarios (minutos)', '2025-08-12 16:50:14'),
(7, 'supported_languages', '[\"es\", \"en\"]', 'json', 'Idiomas soportados', '2025-08-12 16:50:14'),
(8, 'instagram_api_enabled', 'true', 'boolean', 'Instagram API habilitada', '2025-08-12 16:50:14'),
(9, 'paypal_enabled', 'true', 'boolean', 'PayPal habilitado', '2025-08-12 16:50:14'),
(10, 'registrations_enabled', 'true', 'boolean', 'Registro de usuarios habilitado', '2025-08-12 16:50:14'),
(11, 'company_registrations_enabled', 'true', 'boolean', 'Registro de empresas habilitado', '2025-08-12 16:50:14');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_type` enum('influencer','company') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'influencer',
  `role` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'user',
  `avatar` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bio` text COLLATE utf8mb4_unicode_ci,
  `website` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gender` enum('male','female','other','prefer_not_to_say') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `language` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT 'es',
  `ig_username` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ig_pass_enc` text COLLATE utf8mb4_unicode_ci,
  `ig_bio` text COLLATE utf8mb4_unicode_ci,
  `ig_website` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ig_connected` tinyint(1) DEFAULT '0',
  `followers_count` int(11) DEFAULT '0',
  `following_count` int(11) DEFAULT '0',
  `posts_count` int(11) DEFAULT '0',
  `paypal_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `subscription_status` enum('inactive','active','cancelled','past_due') COLLATE utf8mb4_unicode_ci DEFAULT 'inactive',
  `subscription_plan` enum('basic','pro','vip') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','inactive','suspended','pending','rejected','deleted') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `last_activity` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `ig_status` enum('connected','disconnected','error','private','suspended') COLLATE utf8mb4_unicode_ci DEFAULT 'disconnected',
  `ig_auth_error_count` int(11) DEFAULT '0',
  `ig_last_auth_success` timestamp NULL DEFAULT NULL,
  `ig_last_auth_attempt` timestamp NULL DEFAULT NULL,
  `ig_error_message` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password`, `user_type`, `role`, `avatar`, `bio`, `website`, `location`, `birthdate`, `phone`, `gender`, `country`, `language`, `ig_username`, `ig_pass_enc`, `ig_bio`, `ig_website`, `ig_connected`, `followers_count`, `following_count`, `posts_count`, `paypal_email`, `subscription_status`, `subscription_plan`, `status`, `email_verified_at`, `last_activity`, `deleted_at`, `created_at`, `updated_at`, `ig_status`, `ig_auth_error_count`, `ig_last_auth_success`, `ig_last_auth_attempt`, `ig_error_message`) VALUES
(1, 'Administrador', 'admin@influenxy.com', '$2y$10$/0uog/0NRQc9lkgjak.1huBMtFZGcrtxIPoOsbkGNqMDJDw5WBXOO', 'influencer', 'user', 'uploads/avatars/user_1_flamefoxstudio_1755107470.jpg', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'es', 'flamefoxstudio', '8XR0VOgwIyYwlI1bJrBLyNmBtt1WPHZCkpMjMc4eMESbUDDiQimajiKQEzLR0NNuYWzmgXxcxOC3CXQpZo2YGy06xumZIuCCGATdRX/afLSF4XKZRf0w0lHaHaVZFpbH2cedJcChb0cqLGtqOl1Mwd3w1jw=', 'Affordable Web Design & Digital Marketing Solutions\nHelping small & medium businesses grow online 🚀\n📞 Call us: 305-464-2246', 'https://flamefoxstudio.com/', 1, 14, 8, 11, NULL, 'active', 'pro', 'active', NULL, '2025-08-15 02:55:28', NULL, '2025-08-13 01:27:42', '2025-08-15 02:55:41', 'disconnected', 0, NULL, NULL, NULL),
(2, 'Eduardo', 'aesggg@gmail.com', '$2y$10$dXvyLYYO19q6L4./ZiYFiOOwIRtwv1DJoQjmqVysCTtcFIEU8QXd2', 'influencer', 'user', 'uploads/avatars/user_2_______woonbin8_1755217213.jpg', NULL, NULL, NULL, NULL, '+50512345678', 'male', NULL, 'es', '______woonbin8', 'VAU8kFyHyAnRvsdE3wKWvfCLOWwNPtzbHgeuomu/TIOWu/2Oqb4sWlIQLVDBiDLx61QOdRUa5RQGXjLlhskkCvexmvIV87P4CobfYViQ2KfRF7wEMOugKbhCXDdojvKpdWsn5/7aJP5Pbg==', '', '', 1, 2, 243, 1, NULL, 'active', 'pro', 'active', '2025-08-15 03:39:38', '2025-08-15 01:54:22', NULL, '2025-08-14 21:39:38', '2025-08-15 01:54:22', 'disconnected', 0, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `user_notifications`
--

CREATE TABLE `user_notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `severity` enum('low','medium','high','critical') COLLATE utf8mb4_unicode_ci DEFAULT 'medium',
  `data` json DEFAULT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `is_resolved` tinyint(1) DEFAULT '0',
  `resolved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `user_notifications`
--

INSERT INTO `user_notifications` (`id`, `user_id`, `type`, `title`, `message`, `severity`, `data`, `is_read`, `is_resolved`, `resolved_at`, `created_at`, `updated_at`) VALUES
(1, 2, 'system_test', 'System Test Notification', 'This is a test notification to verify the system is working correctly.', 'medium', '{\"test\": true, \"created_by\": \"fix_script\"}', 0, 0, NULL, '2025-08-15 00:40:16', '2025-08-15 00:40:16'),
(2, 2, 'account_private', 'Instagram Account is Private', 'Your Instagram account is set to private. For the comment exchange system to work properly, your account needs to be public so other users can view and comment on your posts.', 'high', '{\"solution\": \"Change your Instagram account to public in your privacy settings\", \"action_required\": true, \"instagram_username\": \"______woonbin8\"}', 0, 1, '2025-08-15 01:08:14', '2025-08-15 00:48:37', '2025-08-15 01:08:14'),
(3, 2, 'account_private', 'Instagram Account is Private', 'Your Instagram account is set to private. For the comment exchange system to work properly, your account needs to be public so other users can view and comment on your posts. Please change your account to public in your Instagram settings.', 'high', '{\"solution\": \"Change your Instagram account to public in your privacy settings\", \"action_url\": \"/ig/status\", \"action_required\": true, \"instagram_username\": \"______woonbin8\"}', 0, 1, '2025-08-15 02:41:51', '2025-08-15 02:36:31', '2025-08-15 02:41:51');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `user_rate_limits`
--

CREATE TABLE `user_rate_limits` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `action_type` enum('comment','post_fetch','login_attempt') COLLATE utf8mb4_unicode_ci NOT NULL,
  `count` int(11) NOT NULL DEFAULT '1',
  `window_start` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` timestamp NOT NULL DEFAULT '0000-00-00 00:00:00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `user_rate_limits`
--

INSERT INTO `user_rate_limits` (`id`, `user_id`, `action_type`, `count`, `window_start`, `expires_at`) VALUES
(11, 2, 'login_attempt', 1, '2025-08-14 23:20:03', '2025-08-15 06:20:03'),
(12, 1, 'login_attempt', 1, '2025-08-14 23:20:37', '2025-08-15 06:20:37'),
(13, 1, 'login_attempt', 1, '2025-08-14 23:32:30', '2025-08-15 06:32:30'),
(14, 2, 'login_attempt', 1, '2025-08-14 23:33:14', '2025-08-15 06:33:14'),
(15, 2, 'login_attempt', 1, '2025-08-15 00:17:14', '2025-08-15 07:17:14'),
(16, 2, 'post_fetch', 1, '2025-08-15 01:08:13', '2025-08-15 08:08:13'),
(17, 2, 'post_fetch', 1, '2025-08-15 01:08:49', '2025-08-15 08:08:49'),
(18, 2, 'post_fetch', 1, '2025-08-15 01:09:10', '2025-08-15 08:09:10'),
(19, 2, 'post_fetch', 1, '2025-08-15 01:19:26', '2025-08-15 08:19:26'),
(20, 2, 'post_fetch', 1, '2025-08-15 01:21:11', '2025-08-15 08:21:11'),
(21, 2, 'post_fetch', 1, '2025-08-15 01:53:00', '2025-08-15 08:53:00'),
(22, 2, 'post_fetch', 1, '2025-08-15 01:53:33', '2025-08-15 08:53:33'),
(23, 2, 'post_fetch', 1, '2025-08-15 01:53:39', '2025-08-15 08:53:39'),
(24, 2, 'login_attempt', 1, '2025-08-15 01:54:22', '2025-08-15 08:54:22'),
(25, 2, 'post_fetch', 1, '2025-08-15 01:54:30', '2025-08-15 08:54:30'),
(26, 2, 'post_fetch', 1, '2025-08-15 01:55:17', '2025-08-15 08:55:17'),
(27, 2, 'post_fetch', 1, '2025-08-15 02:21:49', '2025-08-15 09:21:49'),
(28, 2, 'post_fetch', 1, '2025-08-15 02:29:52', '2025-08-15 09:29:52'),
(29, 2, 'post_fetch', 1, '2025-08-15 02:29:59', '2025-08-15 09:29:59'),
(30, 2, 'post_fetch', 1, '2025-08-15 02:31:01', '2025-08-15 09:31:01'),
(31, 2, 'post_fetch', 1, '2025-08-15 02:36:30', '2025-08-15 09:36:30'),
(32, 2, 'post_fetch', 1, '2025-08-15 02:41:48', '2025-08-15 09:41:48'),
(33, 1, 'login_attempt', 1, '2025-08-15 02:55:28', '2025-08-15 09:55:28'),
(34, 1, 'post_fetch', 1, '2025-08-15 02:55:38', '2025-08-15 09:55:38');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indices de la tabla `auth_attempt_logs`
--
ALTER TABLE `auth_attempt_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_attempts` (`user_id`,`platform`,`status`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indices de la tabla `auto_comment_jobs`
--
ALTER TABLE `auto_comment_jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_scheduled` (`status`,`scheduled_at`),
  ADD KEY `idx_post` (`post_id`),
  ADD KEY `idx_commenter` (`commenter_user_id`),
  ADD KEY `idx_target` (`target_user_id`),
  ADD KEY `idx_shortcode` (`post_shortcode`),
  ADD KEY `idx_auto_jobs_execution` (`status`,`scheduled_at`);

--
-- Indices de la tabla `auto_comment_settings`
--
ALTER TABLE `auto_comment_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_user_settings` (`user_id`);

--
-- Indices de la tabla `campaigns`
--
ALTER TABLE `campaigns`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_company_id` (`company_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_budget` (`budget`);

--
-- Indices de la tabla `campaign_applications`
--
ALTER TABLE `campaign_applications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_campaign_user` (`campaign_id`,`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_payment_status` (`payment_status`),
  ADD KEY `user_id` (`user_id`);

--
-- Indices de la tabla `comment_exchange_history`
--
ALTER TABLE `comment_exchange_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_giver` (`giver_user_id`),
  ADD KEY `idx_receiver` (`receiver_user_id`),
  ADD KEY `idx_post_exchange` (`post_id`),
  ADD KEY `idx_execution_time` (`execution_time`),
  ADD KEY `fk_exchange_job` (`comment_job_id`);

--
-- Indices de la tabla `comment_jobs`
--
ALTER TABLE `comment_jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_post_id` (`post_id`),
  ADD KEY `idx_commenter_user` (`commenter_user_id`),
  ADD KEY `idx_target_user` (`target_user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_scheduled_at` (`scheduled_at`);

--
-- Indices de la tabla `comment_stats`
--
ALTER TABLE `comment_stats`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `idx_user` (`user_id`),
  ADD KEY `idx_stats_balance` (`comments_given`,`comments_received`);

--
-- Indices de la tabla `companies`
--
ALTER TABLE `companies`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `company_name` (`company_name`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indices de la tabla `ig_posts`
--
ALTER TABLE `ig_posts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `media_id` (`media_id`),
  ADD KEY `idx_author_user` (`author_user_id`),
  ADD KEY `idx_posted_at` (`posted_at`);

--
-- Indices de la tabla `influencer_payments`
--
ALTER TABLE `influencer_payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `application_id` (`application_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indices de la tabla `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_type` (`type`),
  ADD KEY `idx_read_at` (`read_at`);

--
-- Indices de la tabla `notification_logs`
--
ALTER TABLE `notification_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_notifications` (`user_id`,`type`),
  ADD KEY `idx_created_date` (`created_at`),
  ADD KEY `idx_notifications_user_type_date` (`user_id`,`type`,`created_at`);

--
-- Indices de la tabla `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_token` (`token`),
  ADD KEY `idx_expires_at` (`expires_at`);

--
-- Indices de la tabla `paypal_orders`
--
ALTER TABLE `paypal_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_id` (`order_id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_type` (`type`);

--
-- Indices de la tabla `subscriptions`
--
ALTER TABLE `subscriptions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_paypal_order` (`paypal_order_id`),
  ADD KEY `idx_subscriptions_status_end` (`status`,`current_period_end`);

--
-- Indices de la tabla `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `key` (`key`);

--
-- Indices de la tabla `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `ig_username` (`ig_username`),
  ADD KEY `idx_user_type` (`user_type`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_subscription` (`subscription_status`),
  ADD KEY `idx_users_subscription_status` (`subscription_status`,`ig_connected`);

--
-- Indices de la tabla `user_notifications`
--
ALTER TABLE `user_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_notifications` (`user_id`,`is_read`),
  ADD KEY `idx_type_severity` (`type`,`severity`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indices de la tabla `user_rate_limits`
--
ALTER TABLE `user_rate_limits`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_user_action_window` (`user_id`,`action_type`,`window_start`),
  ADD KEY `idx_expires_at` (`expires_at`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `auth_attempt_logs`
--
ALTER TABLE `auth_attempt_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `auto_comment_jobs`
--
ALTER TABLE `auto_comment_jobs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `auto_comment_settings`
--
ALTER TABLE `auto_comment_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT de la tabla `campaigns`
--
ALTER TABLE `campaigns`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `campaign_applications`
--
ALTER TABLE `campaign_applications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `comment_exchange_history`
--
ALTER TABLE `comment_exchange_history`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `comment_jobs`
--
ALTER TABLE `comment_jobs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `comment_stats`
--
ALTER TABLE `comment_stats`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `companies`
--
ALTER TABLE `companies`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `ig_posts`
--
ALTER TABLE `ig_posts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=39;

--
-- AUTO_INCREMENT de la tabla `influencer_payments`
--
ALTER TABLE `influencer_payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `notification_logs`
--
ALTER TABLE `notification_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `paypal_orders`
--
ALTER TABLE `paypal_orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `subscriptions`
--
ALTER TABLE `subscriptions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT de la tabla `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `user_notifications`
--
ALTER TABLE `user_notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `user_rate_limits`
--
ALTER TABLE `user_rate_limits`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `auth_attempt_logs`
--
ALTER TABLE `auth_attempt_logs`
  ADD CONSTRAINT `fk_auth_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `auto_comment_jobs`
--
ALTER TABLE `auto_comment_jobs`
  ADD CONSTRAINT `fk_auto_comment_commenter` FOREIGN KEY (`commenter_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_auto_comment_post` FOREIGN KEY (`post_id`) REFERENCES `ig_posts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_auto_comment_target` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `auto_comment_settings`
--
ALTER TABLE `auto_comment_settings`
  ADD CONSTRAINT `fk_auto_settings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `campaigns`
--
ALTER TABLE `campaigns`
  ADD CONSTRAINT `campaigns_ibfk_1` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `campaign_applications`
--
ALTER TABLE `campaign_applications`
  ADD CONSTRAINT `campaign_applications_ibfk_1` FOREIGN KEY (`campaign_id`) REFERENCES `campaigns` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `campaign_applications_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `comment_exchange_history`
--
ALTER TABLE `comment_exchange_history`
  ADD CONSTRAINT `fk_exchange_giver` FOREIGN KEY (`giver_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_exchange_job` FOREIGN KEY (`comment_job_id`) REFERENCES `auto_comment_jobs` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_exchange_post` FOREIGN KEY (`post_id`) REFERENCES `ig_posts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_exchange_receiver` FOREIGN KEY (`receiver_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `comment_jobs`
--
ALTER TABLE `comment_jobs`
  ADD CONSTRAINT `comment_jobs_ibfk_1` FOREIGN KEY (`post_id`) REFERENCES `ig_posts` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `comment_jobs_ibfk_2` FOREIGN KEY (`commenter_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `comment_jobs_ibfk_3` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `comment_stats`
--
ALTER TABLE `comment_stats`
  ADD CONSTRAINT `fk_comment_stats_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `companies`
--
ALTER TABLE `companies`
  ADD CONSTRAINT `companies_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `ig_posts`
--
ALTER TABLE `ig_posts`
  ADD CONSTRAINT `ig_posts_ibfk_1` FOREIGN KEY (`author_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `influencer_payments`
--
ALTER TABLE `influencer_payments`
  ADD CONSTRAINT `influencer_payments_ibfk_1` FOREIGN KEY (`application_id`) REFERENCES `campaign_applications` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `notification_logs`
--
ALTER TABLE `notification_logs`
  ADD CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `paypal_orders`
--
ALTER TABLE `paypal_orders`
  ADD CONSTRAINT `paypal_orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `subscriptions`
--
ALTER TABLE `subscriptions`
  ADD CONSTRAINT `subscriptions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `user_notifications`
--
ALTER TABLE `user_notifications`
  ADD CONSTRAINT `fk_user_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `user_rate_limits`
--
ALTER TABLE `user_rate_limits`
  ADD CONSTRAINT `user_rate_limits_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
