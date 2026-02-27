<?php
/**
 * Scheduled Maintenance — Cron Job
 *
 * La URL y el token se muestran automáticamente en la página de configuración
 * del módulo en el backoffice. No necesitas editar nada aquí.
 *
 * Uso en crontab (cada minuto):
 *   wget:  * * * * * wget -q -O /dev/null "https://tutienda.com/modules/scheduledmaintenance/cron.php?token=TOKEN"
 *   curl:  * * * * * curl -s -o /dev/null "https://tutienda.com/modules/scheduledmaintenance/cron.php?token=TOKEN"
 */

// Cargar PrestaShop
$root = realpath(dirname(__FILE__) . '/../../');
if (!file_exists($root . '/config/config.inc.php')) {
    header('HTTP/1.0 500 Internal Server Error');
    die('Error: instalación de PrestaShop no encontrada.');
}
require_once $root . '/config/config.inc.php';

if (!defined('_PS_VERSION_')) {
    header('HTTP/1.0 500 Internal Server Error');
    die('Error al cargar PrestaShop.');
}

// Verificar token (leído de la BD, generado al instalar el módulo)
$tokenExpected = Configuration::get('SCHEDULED_MAINT_CRON_TOKEN');
$tokenReceived = isset($_GET['token']) ? $_GET['token'] : '';

if (empty($tokenExpected) || $tokenReceived !== $tokenExpected) {
    header('HTTP/1.0 403 Forbidden');
    die('Acceso denegado.');
}

// ── Lógica de mantenimiento ──────────────────────────────────────────────────

$enabled  = (int) Configuration::get('SCHEDULED_MAINT_ENABLED');
$startRaw = Configuration::get('SCHEDULED_MAINT_DATETIME');

if (!$enabled || empty($startRaw)) {
    echo date('d/m/Y H:i:s') . ' — Sin mantenimiento programado activo.' . PHP_EOL;
    exit;
}

$now         = time();
$start       = strtotime($startRaw);
$autoDisable = (int) Configuration::get('SCHEDULED_MAINT_AUTO_DISABLE');
$endRaw      = Configuration::get('SCHEDULED_MAINT_END_DATETIME');

if ($now >= $start) {
    // ¿Hay fecha de fin y ya pasó? → reabrir
    if ($autoDisable && !empty($endRaw) && $now >= strtotime($endRaw)) {
        if ((int) Configuration::get('PS_SHOP_ENABLE') == 0) {
            Configuration::updateValue('PS_SHOP_ENABLE', 1);
            Configuration::updateValue('SCHEDULED_MAINT_ENABLED', 0);
            echo date('d/m/Y H:i:s') . ' — Mantenimiento DESACTIVADO (fin de periodo).' . PHP_EOL;
        } else {
            echo date('d/m/Y H:i:s') . ' — Tienda ya abierta.' . PHP_EOL;
        }
    } else {
        // Activar mantenimiento
        if ((int) Configuration::get('PS_SHOP_ENABLE') == 1) {
            $ips = trim((string) Configuration::get('SCHEDULED_MAINT_IPS'));
            if ($ips !== '') {
                Configuration::updateValue('PS_MAINTENANCE_IP', $ips);
            }
            Configuration::updateValue('PS_SHOP_ENABLE', 0);
            echo date('d/m/Y H:i:s') . ' — Mantenimiento ACTIVADO.' . PHP_EOL;
        } else {
            echo date('d/m/Y H:i:s') . ' — Tienda ya en mantenimiento.' . PHP_EOL;
        }
    }
} else {
    $diff = $start - $now;
    $h = floor($diff / 3600);
    $m = floor(($diff % 3600) / 60);
    $s = $diff % 60;
    echo date('d/m/Y H:i:s') . ' — Mantenimiento en ' . sprintf('%02dh %02dm %02ds', $h, $m, $s) . PHP_EOL;
}
