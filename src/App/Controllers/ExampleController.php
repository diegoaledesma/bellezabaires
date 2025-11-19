<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Utils\Database;
use App\Utils\Helper;

/**
 * Ejemplo de Controlador siguiendo estándares PSR
 * 
 * Este es un ejemplo de cómo deberían estructurarse los controladores
 * siguiendo los estándares PSR-1, PSR-4 y PSR-12
 * 
 * @package App\Controllers
 */
class ExampleController
{
    /**
     * Ejemplo de método que usa Database y Helper
     * 
     * @return void
     */
    public function exampleMethod(): void
    {
        $db = Database::getInstance();
        
        // Ejemplo de consulta
        $stmt = $db->prepare("SELECT * FROM bbp_users WHERE id = ?");
        $id = 1;
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();
        
        // Ejemplo de redirección
        if (!$user) {
            Helper::redirect('login.php');
        }
    }
}

