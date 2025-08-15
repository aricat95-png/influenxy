<?php
/**
 * Script para limpiar sesión y forzar logout
 */

session_start();

echo "🔄 LIMPIANDO SESIÓN\n";
echo "==================\n\n";

echo "Sesión anterior:\n";
if (isset($_SESSION['user_id'])) {
    echo "- User ID: {$_SESSION['user_id']}\n";
} else {
    echo "- No había sesión activa\n";
}

// Limpiar completamente la sesión
session_unset();
session_destroy();

// Iniciar nueva sesión
session_start();

echo "\n✅ Sesión limpiada exitosamente\n";
echo "\n🔗 ACCIONES:\n";
echo "1. Ve a: https://influenxy.befamex.com/login\n";
echo "2. Loguéate nuevamente\n";
echo "3. Ve a: https://influenxy.befamex.com/auto-comments\n";
echo "4. Debería mostrar el panel completo\n";
?>
