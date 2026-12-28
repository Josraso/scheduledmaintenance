<?php
/**
 * Dirección antigua de la tarea programada. Se mantiene para las que ya estén creadas en
 * PrestaShop 1.7 y 8. PrestaShop 9 bloquea los PHP sueltos de modules/: allí hay que usar la
 * dirección que sale en la configuración del módulo.
 *
 * @author josra
 */

$root = realpath(dirname(__FILE__) . '/../../');
if (!$root || !file_exists($root . '/config/config.inc.php')) {
    header('HTTP/1.1 500 Internal Server Error');
    exit("No se encuentra PrestaShop: falta config/config.inc.php.\n");
}
require_once $root . '/config/config.inc.php';

header('Content-Type: text/plain; charset=utf-8');

$module = Module::isEnabled('scheduledmaintenance') ? Module::getInstanceByName('scheduledmaintenance') : false;
if (!$module) {
    header('HTTP/1.1 403 Forbidden');
    exit("El módulo no está activo en esta tienda.\n");
}
if (!$module->isCronTokenValid(Tools::getValue('token'))) {
    header('HTTP/1.1 403 Forbidden');
    exit("Acceso denegado: el token de la dirección no es correcto.\n");
}

echo $module->runCron();
