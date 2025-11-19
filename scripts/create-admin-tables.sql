-- ============================================
-- TABLAS PARA ADMINISTRACIÓN DE DATOS MAESTROS
-- ============================================
-- Categorías, Subcategorías, Países y Provincias/Estados

-- ============================================
-- TABLA: bbp_categories
-- Categorías principales de servicios
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `sort_order` int(11) DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `is_active` (`is_active`),
  KEY `sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_subcategories
-- Subcategorías de servicios (relacionadas con categorías)
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_subcategories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `sort_order` int(11) DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `category_slug` (`category_id`, `slug`),
  KEY `category_id` (`category_id`),
  KEY `is_active` (`is_active`),
  CONSTRAINT `fk_subcategories_category` FOREIGN KEY (`category_id`) REFERENCES `bbp_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_countries
-- Países disponibles
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_countries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `code` varchar(3) NOT NULL COMMENT 'Código ISO 3166-1 alpha-3',
  `code2` varchar(2) NOT NULL COMMENT 'Código ISO 3166-1 alpha-2',
  `phone_code` varchar(10) DEFAULT NULL COMMENT 'Código telefónico internacional',
  `is_active` tinyint(1) DEFAULT 1,
  `sort_order` int(11) DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  UNIQUE KEY `code2` (`code2`),
  KEY `is_active` (`is_active`),
  KEY `sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TABLA: bbp_provinces
-- Provincias/Estados (relacionadas con países)
-- ============================================
CREATE TABLE IF NOT EXISTS `bbp_provinces` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `country_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `code` varchar(20) DEFAULT NULL COMMENT 'Código de provincia/estado',
  `is_active` tinyint(1) DEFAULT 1,
  `sort_order` int(11) DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `country_name` (`country_id`, `name`),
  KEY `country_id` (`country_id`),
  KEY `is_active` (`is_active`),
  CONSTRAINT `fk_provinces_country` FOREIGN KEY (`country_id`) REFERENCES `bbp_countries` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- DATOS INICIALES
-- ============================================

-- Insertar países principales
INSERT IGNORE INTO `bbp_countries` (`name`, `code`, `code2`, `phone_code`, `is_active`, `sort_order`) VALUES
('Argentina', 'ARG', 'AR', '+54', 1, 1),
('Brasil', 'BRA', 'BR', '+55', 1, 2),
('Chile', 'CHL', 'CL', '+56', 1, 3),
('Colombia', 'COL', 'CO', '+57', 1, 4),
('España', 'ESP', 'ES', '+34', 1, 5),
('México', 'MEX', 'MX', '+52', 1, 6),
('Perú', 'PER', 'PE', '+51', 1, 7),
('Uruguay', 'URY', 'UY', '+598', 1, 8),
('Estados Unidos', 'USA', 'US', '+1', 1, 9);

-- Insertar provincias de Argentina
INSERT IGNORE INTO `bbp_provinces` (`country_id`, `name`, `code`, `is_active`, `sort_order`) VALUES
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Buenos Aires', 'BA', 1, 1),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Catamarca', 'CT', 1, 2),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Chaco', 'CC', 1, 3),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Chubut', 'CH', 1, 4),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Córdoba', 'CB', 1, 5),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Corrientes', 'CR', 1, 6),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Entre Ríos', 'ER', 1, 7),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Formosa', 'FO', 1, 8),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Jujuy', 'JY', 1, 9),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'La Pampa', 'LP', 1, 10),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'La Rioja', 'LR', 1, 11),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Mendoza', 'MZ', 1, 12),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Misiones', 'MN', 1, 13),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Neuquén', 'NQ', 1, 14),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Río Negro', 'RN', 1, 15),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Salta', 'SA', 1, 16),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'San Juan', 'SJ', 1, 17),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'San Luis', 'SL', 1, 18),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Santa Cruz', 'SC', 1, 19),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Santa Fe', 'SF', 1, 20),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Santiago del Estero', 'SE', 1, 21),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Tierra del Fuego', 'TF', 1, 22),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Tucumán', 'TM', 1, 23),
((SELECT id FROM bbp_countries WHERE code2 = 'AR'), 'Ciudad Autónoma de Buenos Aires', 'CABA', 1, 24);

-- Insertar categorías iniciales
INSERT IGNORE INTO `bbp_categories` (`name`, `slug`, `description`, `is_active`, `sort_order`) VALUES
('Belleza Capilar', 'belleza-capilar', 'Servicios relacionados con el cabello', 1, 1),
('Estética Facial', 'estetica-facial', 'Tratamientos y cuidados faciales', 1, 2),
('Estética Corporal', 'estetica-corporal', 'Tratamientos corporales y depilación', 1, 3),
('Manicura y Pedicura', 'manicura-pedicura', 'Cuidado de uñas de manos y pies', 1, 4),
('Maquillaje', 'maquillaje', 'Servicios de maquillaje profesional', 1, 5),
('Masajes y Relajación', 'masajes-relajacion', 'Masajes terapéuticos y relajantes', 1, 6);

-- Insertar subcategorías iniciales
INSERT IGNORE INTO `bbp_subcategories` (`category_id`, `name`, `slug`, `is_active`, `sort_order`) VALUES
((SELECT id FROM bbp_categories WHERE slug = 'belleza-capilar'), 'Corte de pelo', 'corte-pelo', 1, 1),
((SELECT id FROM bbp_categories WHERE slug = 'belleza-capilar'), 'Coloración', 'coloracion', 1, 2),
((SELECT id FROM bbp_categories WHERE slug = 'belleza-capilar'), 'Peinado', 'peinado', 1, 3),
((SELECT id FROM bbp_categories WHERE slug = 'belleza-capilar'), 'Tratamientos capilares', 'tratamientos-capilares', 1, 4),
((SELECT id FROM bbp_categories WHERE slug = 'estetica-facial'), 'Limpieza facial', 'limpieza-facial', 1, 1),
((SELECT id FROM bbp_categories WHERE slug = 'estetica-facial'), 'Hidratación facial', 'hidratacion-facial', 1, 2),
((SELECT id FROM bbp_categories WHERE slug = 'estetica-facial'), 'Anti-edad', 'anti-edad', 1, 3),
((SELECT id FROM bbp_categories WHERE slug = 'estetica-corporal'), 'Depilación láser', 'depilacion-laser', 1, 1),
((SELECT id FROM bbp_categories WHERE slug = 'estetica-corporal'), 'Depilación tradicional', 'depilacion-tradicional', 1, 2),
((SELECT id FROM bbp_categories WHERE slug = 'estetica-corporal'), 'Tratamientos reductores', 'tratamientos-reductores', 1, 3),
((SELECT id FROM bbp_categories WHERE slug = 'manicura-pedicura'), 'Manicura clásica', 'manicura-clasica', 1, 1),
((SELECT id FROM bbp_categories WHERE slug = 'manicura-pedicura'), 'Pedicura clásica', 'pedicura-clasica', 1, 2),
((SELECT id FROM bbp_categories WHERE slug = 'manicura-pedicura'), 'Esmaltado semipermanente', 'esmaltado-semipermanente', 1, 3),
((SELECT id FROM bbp_categories WHERE slug = 'maquillaje'), 'Maquillaje social', 'maquillaje-social', 1, 1),
((SELECT id FROM bbp_categories WHERE slug = 'maquillaje'), 'Maquillaje de novia', 'maquillaje-novia', 1, 2),
((SELECT id FROM bbp_categories WHERE slug = 'maquillaje'), 'Maquillaje artístico', 'maquillaje-artistico', 1, 3),
((SELECT id FROM bbp_categories WHERE slug = 'masajes-relajacion'), 'Masaje relajante', 'masaje-relajante', 1, 1),
((SELECT id FROM bbp_categories WHERE slug = 'masajes-relajacion'), 'Masaje descontracturante', 'masaje-descontracturante', 1, 2),
((SELECT id FROM bbp_categories WHERE slug = 'masajes-relajacion'), 'Drenaje linfático', 'drenaje-linfatico', 1, 3);

