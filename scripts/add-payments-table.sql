-- ============================================
-- Script para agregar tabla bbp_payments
-- Ejecutar este script si la base de datos ya existe
-- ============================================

SET FOREIGN_KEY_CHECKS = 0;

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

