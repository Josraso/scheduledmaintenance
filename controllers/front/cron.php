<?php
/**
 * Tarea programada: cierra o abre la tienda a la hora indicada aunque no haya visitas.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ScheduledmaintenanceCronModuleFrontController extends ModuleFrontController
{
    /**
     * Responde aquí y termina: el init() normal mostraría la página de mantenimiento con la
     * tienda cerrada, y la tarea no podría volver a abrirla.
     */
    public function init()
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');

        if (!$this->module->isCronTokenValid(Tools::getValue('token'))) {
            header('HTTP/1.1 403 Forbidden');
            exit("Acceso denegado: el token de la dirección no es correcto. Copia la dirección que sale en la configuración del módulo.\n");
        }

        exit($this->module->runCron());
    }
}
