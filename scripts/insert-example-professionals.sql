-- ============================================
-- Script para insertar profesionales de ejemplo
-- Basado en los perfiles mostrados en index.php
-- ============================================

-- Desactivar verificaciones de claves foráneas temporalmente
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================
-- 1. LUCÍA MARTÍNEZ - Peluquera - CABA
-- ============================================
INSERT INTO `bbp_users` (`id`, `email`, `password_hash`, `role`, `email_verified_at`, `verification_status`, `created_at`, `updated_at`) 
VALUES 
(1, 'lucia.martinez@bellezabaires.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'profesional', NOW(), 'verified', NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    email = VALUES(email),
    role = VALUES(role),
    verification_status = VALUES(verification_status);

INSERT INTO `bbp_profiles_professionals` 
(`user_id`, `first_name`, `last_name`, `display_name`, `company_name`, `phone_number`, `dni`, `birth_date`, `phone`, `country`, `city`, `zone`, `locality`, `province`, `profile_image_url`, `logo_url`, `bio`, `service_types`, `service_modalities`, `created_at`, `updated_at`) 
VALUES 
(1, 'Lucía', 'Martínez', 'Lucía Martínez', 'Salón de Belleza Lucía', '1156789012', '12345678', '1985-05-15', '1156789012', 'Argentina', 'Buenos Aires', 'CABA', 'Palermo', 'CABA', 'assets/uploads/profiles/pof-1.jpg', NULL, 
'Profesional en peluquería con más de 10 años de experiencia. Especializada en cortes modernos, colorimetría y tratamientos capilares. Mi objetivo es realzar tu belleza natural con técnicas profesionales y productos de alta calidad.', 
'["Peluquería", "Colorimetría", "Tratamientos Capilares"]', 
'En mi Local, A Domicilio', 
NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    first_name = VALUES(first_name),
    last_name = VALUES(last_name),
    display_name = VALUES(display_name),
    company_name = VALUES(company_name),
    phone_number = VALUES(phone_number),
    zone = VALUES(zone),
    locality = VALUES(locality),
    province = VALUES(province),
    bio = VALUES(bio),
    service_types = VALUES(service_types),
    service_modalities = VALUES(service_modalities);

INSERT INTO `bbp_services` 
(`professional_user_id`, `service_type`, `title`, `description`, `price`, `duration`, `modalities`, `is_active`, `created_at`, `updated_at`) 
VALUES 
(1, 'Peluquería', 'Corte de Cabello', 'Corte moderno y personalizado según tu estilo y tipo de cabello. Incluye lavado, corte y peinado.', 12000.00, 60, '["En mi Local", "A Domicilio"]', 1, NOW(), NOW()),
(1, 'Peluquería', 'Colorimetría Completa', 'Técnica profesional de coloración capilar con productos de alta calidad. Consulta previa incluida.', 25000.00, 120, '["En mi Local"]', 1, NOW(), NOW()),
(1, 'Peluquería', 'Tratamiento Capilar', 'Tratamiento reparador y nutritivo para cabellos dañados. Incluye masaje capilar.', 15000.00, 90, '["En mi Local", "A Domicilio"]', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    title = VALUES(title),
    description = VALUES(description),
    price = VALUES(price),
    duration = VALUES(duration);

-- ============================================
-- 2. MARTINA GÓMEZ - Masajista - Palermo
-- ============================================
INSERT INTO `bbp_users` (`id`, `email`, `password_hash`, `role`, `email_verified_at`, `verification_status`, `created_at`, `updated_at`) 
VALUES 
(2, 'martina.gomez@bellezabaires.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'profesional', NOW(), 'verified', NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    email = VALUES(email),
    role = VALUES(role),
    verification_status = VALUES(verification_status);

INSERT INTO `bbp_profiles_professionals` 
(`user_id`, `first_name`, `last_name`, `display_name`, `company_name`, `phone_number`, `dni`, `birth_date`, `phone`, `country`, `city`, `zone`, `locality`, `province`, `profile_image_url`, `logo_url`, `bio`, `service_types`, `service_modalities`, `created_at`, `updated_at`) 
VALUES 
(2, 'Martina', 'Gómez', 'Martina Gómez', 'Espacio de Masajes Martina', '1156789013', '23456789', '1990-08-22', '1156789013', 'Argentina', 'Buenos Aires', 'Palermo', 'Palermo', 'CABA', 'assets/uploads/profiles/pof-2.jpg', NULL, 
'Masajista profesional certificada con especialización en masajes terapéuticos, relajantes y descontracturantes. Más de 8 años de experiencia ayudando a las personas a encontrar equilibrio y bienestar a través del tacto profesional.', 
'["Masajes", "Masajes Terapéuticos", "Masajes Relajantes"]', 
'En mi Local, A Domicilio', 
NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    first_name = VALUES(first_name),
    last_name = VALUES(last_name),
    display_name = VALUES(display_name),
    company_name = VALUES(company_name),
    phone_number = VALUES(phone_number),
    zone = VALUES(zone),
    locality = VALUES(locality),
    province = VALUES(province),
    bio = VALUES(bio),
    service_types = VALUES(service_types),
    service_modalities = VALUES(service_modalities);

INSERT INTO `bbp_services` 
(`professional_user_id`, `service_type`, `title`, `description`, `price`, `duration`, `modalities`, `is_active`, `created_at`, `updated_at`) 
VALUES 
(2, 'Masajes', 'Masaje Relajante', 'Masaje completo de cuerpo para aliviar tensiones y promover la relajación profunda. Incluye aromaterapia.', 15000.00, 90, '["En mi Local", "A Domicilio"]', 1, NOW(), NOW()),
(2, 'Masajes', 'Masaje Descontracturante', 'Masaje terapéutico focalizado en zonas de tensión y contracturas musculares. Ideal para aliviar dolores.', 18000.00, 75, '["En mi Local", "A Domicilio"]', 1, NOW(), NOW()),
(2, 'Masajes', 'Masaje Deportivo', 'Masaje especializado para deportistas. Ayuda a prevenir lesiones y mejorar el rendimiento.', 20000.00, 90, '["En mi Local", "A Domicilio"]', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    title = VALUES(title),
    description = VALUES(description),
    price = VALUES(price),
    duration = VALUES(duration);

-- ============================================
-- 3. CARLA RUIZ - Reiki Master - Belgrano
-- ============================================
INSERT INTO `bbp_users` (`id`, `email`, `password_hash`, `role`, `email_verified_at`, `verification_status`, `created_at`, `updated_at`) 
VALUES 
(3, 'carla.ruiz@bellezabaires.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'profesional', NOW(), 'verified', NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    email = VALUES(email),
    role = VALUES(role),
    verification_status = VALUES(verification_status);

INSERT INTO `bbp_profiles_professionals` 
(`user_id`, `first_name`, `last_name`, `display_name`, `company_name`, `phone_number`, `dni`, `birth_date`, `phone`, `country`, `city`, `zone`, `locality`, `province`, `profile_image_url`, `logo_url`, `bio`, `service_types`, `service_modalities`, `created_at`, `updated_at`) 
VALUES 
(3, 'Carla', 'Ruiz', 'Carla Ruiz', 'Centro de Reiki y Sanación', '1156789014', '34567890', '1988-03-10', '1156789014', 'Argentina', 'Buenos Aires', 'Belgrano', 'Belgrano', 'CABA', 'assets/uploads/profiles/pof-3.jpg', NULL, 
'Maestra de Reiki certificada con más de 12 años de experiencia. Especializada en sanación energética, equilibrio de chakras y terapias holísticas. Ayudo a las personas a encontrar paz interior y equilibrio emocional.', 
'["Reiki", "Sanación Energética", "Terapias Holísticas"]', 
'En mi Local, Virtual / On-Line', 
NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    first_name = VALUES(first_name),
    last_name = VALUES(last_name),
    display_name = VALUES(display_name),
    company_name = VALUES(company_name),
    phone_number = VALUES(phone_number),
    zone = VALUES(zone),
    locality = VALUES(locality),
    province = VALUES(province),
    bio = VALUES(bio),
    service_types = VALUES(service_types),
    service_modalities = VALUES(service_modalities);

INSERT INTO `bbp_services` 
(`professional_user_id`, `service_type`, `title`, `description`, `price`, `duration`, `modalities`, `is_active`, `created_at`, `updated_at`) 
VALUES 
(3, 'Reiki', 'Sesión de Reiki', 'Sesión completa de Reiki para equilibrio energético y sanación. Incluye limpieza de chakras y armonización.', 18000.00, 60, '["En mi Local", "Virtual / On-Line"]', 1, NOW(), NOW()),
(3, 'Reiki', 'Reiki a Distancia', 'Sesión de Reiki realizada de forma remota. Ideal para quienes no pueden desplazarse.', 15000.00, 45, '["Virtual / On-Line"]', 1, NOW(), NOW()),
(3, 'Reiki', 'Iniciación Reiki Nivel 1', 'Curso de iniciación en Reiki nivel 1. Incluye manual y certificado.', 35000.00, 180, '["En mi Local", "Virtual / On-Line"]', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    title = VALUES(title),
    description = VALUES(description),
    price = VALUES(price),
    duration = VALUES(duration);

-- ============================================
-- 4. VALERIA SOTO - Aromaterapia - Recoleta
-- ============================================
INSERT INTO `bbp_users` (`id`, `email`, `password_hash`, `role`, `email_verified_at`, `verification_status`, `created_at`, `updated_at`) 
VALUES 
(4, 'valeria.soto@bellezabaires.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'profesional', NOW(), 'verified', NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    email = VALUES(email),
    role = VALUES(role),
    verification_status = VALUES(verification_status);

INSERT INTO `bbp_profiles_professionals` 
(`user_id`, `first_name`, `last_name`, `display_name`, `company_name`, `phone_number`, `dni`, `birth_date`, `phone`, `country`, `city`, `zone`, `locality`, `province`, `profile_image_url`, `logo_url`, `bio`, `service_types`, `service_modalities`, `created_at`, `updated_at`) 
VALUES 
(4, 'Valeria', 'Soto', 'Valeria Soto', 'Aromaterapia Valeria', '1156789015', '45678901', '1992-11-30', '1156789015', 'Argentina', 'Buenos Aires', 'Recoleta', 'Recoleta', 'CABA', 'assets/uploads/profiles/pof-4.jpg', NULL, 
'Aromaterapeuta certificada especializada en el uso terapéutico de aceites esenciales. Más de 6 años de experiencia creando mezclas personalizadas para bienestar físico y emocional. Combino conocimientos científicos con técnicas tradicionales.', 
'["Aromaterapia", "Terapias con Aceites Esenciales", "Bienestar Holístico"]', 
'En mi Local, A Domicilio, Virtual / On-Line', 
NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    first_name = VALUES(first_name),
    last_name = VALUES(last_name),
    display_name = VALUES(display_name),
    company_name = VALUES(company_name),
    phone_number = VALUES(phone_number),
    zone = VALUES(zone),
    locality = VALUES(locality),
    province = VALUES(province),
    bio = VALUES(bio),
    service_types = VALUES(service_types),
    service_modalities = VALUES(service_modalities);

INSERT INTO `bbp_services` 
(`professional_user_id`, `service_type`, `title`, `description`, `price`, `duration`, `modalities`, `is_active`, `created_at`, `updated_at`) 
VALUES 
(4, 'Aromaterapia', 'Consulta de Aromaterapia', 'Consulta personalizada para identificar tus necesidades y crear mezclas de aceites esenciales específicas para ti.', 14500.00, 60, '["En mi Local", "Virtual / On-Line"]', 1, NOW(), NOW()),
(4, 'Aromaterapia', 'Masaje con Aceites Esenciales', 'Masaje relajante combinado con aceites esenciales personalizados según tus necesidades.', 20000.00, 90, '["En mi Local", "A Domicilio"]', 1, NOW(), NOW()),
(4, 'Aromaterapia', 'Kit de Aceites Personalizado', 'Kit de aceites esenciales personalizado creado especialmente para ti. Incluye consulta previa.', 25000.00, 30, '["En mi Local", "A Domicilio"]', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE 
    title = VALUES(title),
    description = VALUES(description),
    price = VALUES(price),
    duration = VALUES(duration);

-- Reactivar verificaciones de claves foráneas
SET FOREIGN_KEY_CHECKS = 1;

-- Verificar que se insertaron correctamente
SELECT 
    u.id,
    u.email,
    u.verification_status,
    pp.display_name,
    pp.company_name,
    pp.locality,
    COUNT(s.id) as servicios_count
FROM bbp_users u
INNER JOIN bbp_profiles_professionals pp ON u.id = pp.user_id
LEFT JOIN bbp_services s ON s.professional_user_id = u.id AND s.is_active = 1
WHERE u.id IN (1, 2, 3, 4)
GROUP BY u.id, u.email, u.verification_status, pp.display_name, pp.company_name, pp.locality;

