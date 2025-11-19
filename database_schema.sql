-- ============================================
-- ESQUEMA DE BASE DE DATOS - BELLEZA BAIRES
-- ============================================
-- Este script crea todas las tablas necesarias para el proyecto
-- Ejecutar este script en la base de datos antes de usar la aplicación

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================
-- TABLA: bbp_users
-- Almacena información de usuarios (clientes, profesionales, admins)
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('cliente','profesional','admin') NOT NULL DEFAULT 'cliente',
  `email_verification_token` varchar(64) DEFAULT NULL,
  `email_verified_at` datetime DEFAULT NULL,
  `verification_status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`),
  KEY `role` (`role`),
  KEY `verification_status` (`verification_status`),
  KEY `email_verification_token` (`email_verification_token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_profiles_clients
-- Perfiles de clientes
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_profiles_clients` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `birth_date` date DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `dni` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `dni` (`dni`),
  CONSTRAINT `fk_clients_user` FOREIGN KEY (`user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_profiles_professionals
-- Perfiles de profesionales
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_profiles_professionals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `birth_date` date DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `dni` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `profile_image` varchar(255) DEFAULT NULL,
  `bio` text DEFAULT NULL,
  `specialties` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `dni` (`dni`),
  CONSTRAINT `fk_professionals_user` FOREIGN KEY (`user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_addresses
-- Direcciones de usuarios
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_addresses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `street` varchar(255) DEFAULT NULL,
  `number` varchar(20) DEFAULT NULL,
  `city` varchar(100) DEFAULT NULL,
  `state` varchar(100) DEFAULT NULL,
  `postal_code` varchar(20) DEFAULT NULL,
  `country` varchar(100) DEFAULT NULL,
  `is_primary` tinyint(1) DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `fk_addresses_user` FOREIGN KEY (`user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_verification_docs
-- Documentos de verificación de usuarios
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_verification_docs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `document_type` enum('dni_front','dni_back','other') NOT NULL,
  `document_path` varchar(255) NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`),
  CONSTRAINT `fk_verification_docs_user` FOREIGN KEY (`user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_professionals
-- Configuración adicional de profesionales
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_professionals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `country` varchar(100) DEFAULT 'AR',
  `currency` varchar(10) DEFAULT 'ARS',
  `payment_methods` text DEFAULT NULL,
  `work_zone_city` varchar(100) DEFAULT NULL,
  `work_zone_neighborhood` varchar(100) DEFAULT NULL,
  `work_radius` int(11) DEFAULT 10,
  `modality` enum('local','remote','both') DEFAULT 'local',
  `global_reminder` int(11) DEFAULT 24,
  `availability_json` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  CONSTRAINT `fk_professionals_config_user` FOREIGN KEY (`user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_service_types
-- Tipos de servicios disponibles
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_service_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `service_type` varchar(100) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `service_type` (`service_type`),
  KEY `is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_services
-- Servicios ofrecidos por profesionales
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_services` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `professional_user_id` int(11) NOT NULL,
  `service_type` varchar(100) NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(10,2) DEFAULT NULL,
  `duration` int(11) DEFAULT NULL,
  `image_gallery` text DEFAULT NULL,
  `modalities` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `professional_user_id` (`professional_user_id`),
  KEY `service_type` (`service_type`),
  KEY `is_active` (`is_active`),
  CONSTRAINT `fk_services_professional` FOREIGN KEY (`professional_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_bookings
-- Reservas/Turnos de clientes
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_bookings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_user_id` int(11) NOT NULL,
  `professional_user_id` int(11) NOT NULL,
  `service_id` int(11) DEFAULT NULL,
  `booking_time` datetime NOT NULL,
  `status` enum('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending',
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `client_user_id` (`client_user_id`),
  KEY `professional_user_id` (`professional_user_id`),
  KEY `service_id` (`service_id`),
  KEY `booking_time` (`booking_time`),
  KEY `status` (`status`),
  CONSTRAINT `fk_bookings_client` FOREIGN KEY (`client_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_professional` FOREIGN KEY (`professional_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_bookings_service` FOREIGN KEY (`service_id`) REFERENCES `bbp_services` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_personal_appointments
-- Citas personales de profesionales
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_personal_appointments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `professional_user_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `client_name` varchar(255) DEFAULT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `details` text DEFAULT NULL,
  `reminder_hours` int(11) DEFAULT 24,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `professional_user_id` (`professional_user_id`),
  KEY `start_datetime` (`start_datetime`),
  CONSTRAINT `fk_personal_appointments_professional` FOREIGN KEY (`professional_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_blocks
-- Bloques de tiempo no disponibles
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_blocks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `professional_user_id` int(11) NOT NULL,
  `start_datetime` datetime NOT NULL,
  `end_datetime` datetime NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `professional_user_id` (`professional_user_id`),
  KEY `start_datetime` (`start_datetime`),
  CONSTRAINT `fk_blocks_professional` FOREIGN KEY (`professional_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_favoritos
-- Favoritos de clientes
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_favoritos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_user_id` int(11) NOT NULL,
  `professional_user_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `client_professional` (`client_user_id`, `professional_user_id`),
  KEY `client_user_id` (`client_user_id`),
  KEY `professional_user_id` (`professional_user_id`),
  CONSTRAINT `fk_favoritos_client` FOREIGN KEY (`client_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_favoritos_professional` FOREIGN KEY (`professional_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_payments
-- Transacciones de pagos con MercadoPago
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_payments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `client_user_id` int(11) NOT NULL,
  `professional_user_id` int(11) NOT NULL,
  `service_id` int(11) DEFAULT NULL,
  `booking_id` int(11) DEFAULT NULL,
  `mp_preference_id` varchar(255) DEFAULT NULL,
  `mp_payment_id` varchar(255) DEFAULT NULL,
  `mp_external_reference` varchar(255) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `currency` varchar(3) DEFAULT 'ARS',
  `status` enum('pending','approved','rejected','cancelled','refunded','charged_back') NOT NULL DEFAULT 'pending',
  `payment_method` varchar(50) DEFAULT NULL,
  `payment_type` varchar(50) DEFAULT NULL,
  `mp_status` varchar(50) DEFAULT NULL,
  `mp_status_detail` varchar(100) DEFAULT NULL,
  `mp_response_data` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `mp_payment_id` (`mp_payment_id`),
  KEY `client_user_id` (`client_user_id`),
  KEY `professional_user_id` (`professional_user_id`),
  KEY `service_id` (`service_id`),
  KEY `booking_id` (`booking_id`),
  KEY `mp_preference_id` (`mp_preference_id`),
  KEY `status` (`status`),
  KEY `created_at` (`created_at`),
  CONSTRAINT `fk_payments_client` FOREIGN KEY (`client_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_professional` FOREIGN KEY (`professional_user_id`) REFERENCES `bbp_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payments_service` FOREIGN KEY (`service_id`) REFERENCES `bbp_services` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bbp_bookings` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================
-- DATOS INICIALES
-- ============================================

-- Insertar tipos de servicios básicos
INSERT IGNORE INTO `bbp_service_types` (`service_type`, `is_active`) VALUES
('Corte de pelo', 1),
('Coloración', 1),
('Peinado', 1),
('Manicura', 1),
('Pedicura', 1),
('Maquillaje', 1),
('Depilación', 1),
('Masajes', 1),
('Tratamientos faciales', 1),
('Tratamientos corporales', 1);

-- ============================================
-- NOTAS
-- ============================================
-- 1. Todas las tablas usan utf8mb4 para soportar emojis y caracteres especiales
-- 2. Las foreign keys están configuradas con ON DELETE CASCADE para mantener integridad
-- 3. Los índices están optimizados para las consultas más comunes
-- 4. Los timestamps se actualizan automáticamente con ON UPDATE CURRENT_TIMESTAMP
