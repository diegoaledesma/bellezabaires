<?php

/**
 * Script para generar una clave secreta JWT segura
 * 
 * Uso: php scripts/generate-jwt-secret.php
 * 
 * Este script genera una clave secreta aleatoria segura de 64 caracteres
 * que puede ser usada para firmar tokens JWT.
 */

declare(strict_types=1);

echo "===========================================\n";
echo "Generador de Clave Secreta JWT\n";
echo "===========================================\n\n";

// Generar clave secreta aleatoria de 64 caracteres (512 bits)
$secretKey = bin2hex(random_bytes(32));

echo "Clave secreta generada:\n";
echo "-------------------------------------------\n";
echo $secretKey . "\n";
echo "-------------------------------------------\n\n";

echo "Longitud: " . strlen($secretKey) . " caracteres\n";
echo "Bits de entropía: " . (strlen($secretKey) * 4) . " bits\n\n";

echo "Para usar esta clave, copia el siguiente código en config/config.php:\n\n";
echo "define('JWT_SECRET_KEY', '" . $secretKey . "');\n\n";

echo "===========================================\n";
echo "IMPORTANTE:\n";
echo "- Guarda esta clave en un lugar seguro\n";
echo "- No la compartas públicamente\n";
echo "- Usa una clave diferente para producción\n";
echo "===========================================\n";

