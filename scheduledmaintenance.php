<?php
/**
 * Mantenimiento programado: cierra la tienda a la fecha y hora indicadas y, si se quiere,
 * la vuelve a abrir sola. Compatible con PrestaShop 1.7, 8 y 9. Sin overrides.
 *
 * La programación se comprueba en cada página de la tienda (actionFrontControllerSetMedia),
 * en la propia página de mantenimiento (displayMaintenance), en cada página del back-office
 * (displayBackOfficeHeader) y, si está configurada, en la tarea programada.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/ScheduledmaintenanceUpdater.php';

class Scheduledmaintenance extends Module
{
    /** El mantenimiento actual lo ha puesto (o asumido) la programación */
    const STATE_RUNNING = 'running';

    public function __construct()
    {
        $this->name = 'scheduledmaintenance';
        $this->tab = 'administration';
        $this->version = '1.4.0';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = array('min' => '1.7.0.0', 'max' => _PS_VERSION_);
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Mantenimiento Programado');
        $this->description = $this->l('Activa el modo mantenimiento en la fecha y hora indicadas y reabre la tienda al terminar.');
        $this->confirmUninstall = $this->l('¿Seguro que quieres desinstalar este módulo?');
    }

    /* ------------------------------------------------------------------ */
    /* Instalación                                                         */
    /* ------------------------------------------------------------------ */

    public function install()
    {
        return parent::install()
            && $this->registerModuleHooks()
            && $this->getUpdater()->registerHooks()
            && Configuration::updateValue('SCHEDULED_MAINT_ENABLED', 0)
            && Configuration::updateValue('SCHEDULED_MAINT_DATETIME', '')
            && Configuration::updateValue('SCHEDULED_MAINT_END_DATETIME', '')
            && Configuration::updateValue('SCHEDULED_MAINT_AUTO_DISABLE', 0)
            && Configuration::updateValue('SCHEDULED_MAINT_IPS', '')
            && Configuration::updateValue('SCHEDULED_MAINT_STATE', '')
            && $this->getCronToken() !== '';
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        $keys = array(
            'SCHEDULED_MAINT_ENABLED',
            'SCHEDULED_MAINT_DATETIME',
            'SCHEDULED_MAINT_END_DATETIME',
            'SCHEDULED_MAINT_AUTO_DISABLE',
            'SCHEDULED_MAINT_IPS',
            'SCHEDULED_MAINT_STATE',
            'SCHEDULED_MAINT_CRON_TOKEN',
            'SCHEDULEDMAINTENANCE_UPD_TS',
            'SCHEDULEDMAINTENANCE_UPD_INFO',
            'SCHEDULEDMAINTENANCE_UPD_SU',
            'SCHEDULEDMAINTENANCE_UPD_LT',
        );
        foreach ($keys as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    /**
     * Registra los hooks que falten (instalación, actualización y archivos subidos por FTP).
     */
    public function registerModuleHooks()
    {
        $ok = true;
        foreach (array('actionFrontControllerSetMedia', 'displayMaintenance', 'displayBackOfficeHeader') as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $ok = $this->registerHook($hook) && $ok;
            }
        }

        return $ok;
    }

    public function getUpdater()
    {
        return new ScheduledmaintenanceUpdater($this);
    }

    /* ------------------------------------------------------------------ */
    /* Programación                                                        */
    /* ------------------------------------------------------------------ */

    /**
     * Aplica la programación de una tienda (null si no hay multitienda).
     *
     * @return string 'closed' o 'opened' si ha cambiado el estado de la tienda; '' si no
     */
    protected function applySchedule($idShop = null)
    {
        if (!(int) $this->getConf('SCHEDULED_MAINT_ENABLED', $idShop)) {
            return '';
        }

        $now = time();
        $start = $this->getTimestamp('SCHEDULED_MAINT_DATETIME', $idShop);
        if (!$start || $now < $start) {
            return '';
        }

        $end = $this->getEndTimestamp($idShop);
        $isOpen = (int) $this->getConf('PS_SHOP_ENABLE', $idShop) === 1;

        // Ha terminado: se reabre y la programación queda consumida
        if ($end && $now >= $end) {
            $this->finishSchedule($idShop);
            if ($isOpen) {
                return '';
            }
            $this->setConf('PS_SHOP_ENABLE', 1, $idShop);
            $this->log('Tienda reabierta: ha terminado el mantenimiento programado.', $idShop);

            return 'opened';
        }

        // Ya se aplicó: si alguien ha reabierto la tienda a mano, no se vuelve a cerrar
        if ($this->getConf('SCHEDULED_MAINT_STATE', $idShop) === self::STATE_RUNNING) {
            return '';
        }

        if ($end) {
            $this->setConf('SCHEDULED_MAINT_STATE', self::STATE_RUNNING, $idShop);
        } else {
            // Sin hora de fin no queda nada pendiente después de cerrar
            $this->finishSchedule($idShop);
        }

        $this->allowIps($idShop);
        if (!$isOpen) {
            return '';
        }
        $this->setConf('PS_SHOP_ENABLE', 0, $idShop);
        $this->log('Tienda en mantenimiento: ha llegado la hora programada.', $idShop);

        return 'closed';
    }

    /**
     * Tarea programada: aplica la programación de todas las tiendas y devuelve una línea por tienda.
     */
    public function runCron()
    {
        $lines = array();
        foreach ($this->getActiveShops() as $idShop) {
            $result = $this->applySchedule($idShop);
            if ($result === 'closed') {
                $text = 'mantenimiento ACTIVADO.';
            } elseif ($result === 'opened') {
                $text = 'mantenimiento terminado, tienda ABIERTA.';
            } elseif (!(int) $this->getConf('SCHEDULED_MAINT_ENABLED', $idShop)) {
                $text = 'no hay ningún mantenimiento programado.';
            } elseif ($this->getConf('SCHEDULED_MAINT_STATE', $idShop) === self::STATE_RUNNING) {
                $text = 'mantenimiento en curso hasta el ' . $this->formatDate($this->getEndTimestamp($idShop)) . '.';
            } else {
                $text = 'mantenimiento programado para el ' . $this->formatDate($this->getTimestamp('SCHEDULED_MAINT_DATETIME', $idShop)) . '.';
            }
            $lines[] = date('d/m/Y H:i:s') . ($idShop ? ' - Tienda ' . (int) $idShop : '') . ' - ' . $text;
        }

        return implode("\n", $lines) . "\n";
    }

    public function isCronTokenValid($token)
    {
        return is_string($token) && hash_equals($this->getCronToken(), $token);
    }

    protected function getCronToken()
    {
        $token = (string) Configuration::getGlobalValue('SCHEDULED_MAINT_CRON_TOKEN');
        if ($token === '') {
            // Versiones anteriores podían guardarlo por tienda: se conserva para no romper las tareas ya creadas
            $token = (string) Configuration::get('SCHEDULED_MAINT_CRON_TOKEN');
            if ($token === '') {
                $token = Tools::strtolower(Tools::passwdGen(32, 'RANDOM'));
                $token = Tools::substr(hash('sha256', $token . uniqid('', true) . _COOKIE_KEY_), 0, 32);
            }
            Configuration::updateGlobalValue('SCHEDULED_MAINT_CRON_TOKEN', $token);
        }

        return $token;
    }

    /** La programación ya no tiene nada pendiente */
    protected function finishSchedule($idShop)
    {
        $this->setConf('SCHEDULED_MAINT_ENABLED', 0, $idShop);
        $this->setConf('SCHEDULED_MAINT_STATE', '', $idShop);
    }

    /**
     * Añade las IP del módulo a las que ya tiene permitidas PrestaShop (sin quitar ninguna).
     */
    protected function allowIps($idShop)
    {
        $own = $this->splitIps($this->getConf('SCHEDULED_MAINT_IPS', $idShop));
        if (!$own) {
            return;
        }
        $current = $this->splitIps($this->getConf('PS_MAINTENANCE_IP', $idShop));
        $this->setConf('PS_MAINTENANCE_IP', implode(',', array_values(array_unique(array_merge($current, $own)))), $idShop);
    }

    protected function log($message, $idShop)
    {
        PrestaShopLogger::addLog($this->name . ': ' . $message . ($idShop ? ' (tienda ' . (int) $idShop . ')' : ''), 1, null, 'Module', (int) $this->id, true);
    }

    /* ------------------------------------------------------------------ */
    /* Configuración por tienda                                            */
    /* ------------------------------------------------------------------ */

    protected function getConf($key, $idShop = null)
    {
        if (!$idShop) {
            return Configuration::get($key);
        }

        return Configuration::get($key, null, (int) Shop::getGroupFromShop($idShop), (int) $idShop);
    }

    protected function setConf($key, $value, $idShop = null)
    {
        if (!$idShop) {
            return Configuration::updateValue($key, $value);
        }

        return Configuration::updateValue($key, $value, false, (int) Shop::getGroupFromShop($idShop), (int) $idShop);
    }

    /** Tiendas que se están configurando: array(null) si no hay multitienda */
    protected function getContextShops()
    {
        if (!Shop::isFeatureActive()) {
            return array(null);
        }
        $shops = array_values(array_map('intval', Shop::getContextListShopID()));

        return $shops ? $shops : array((int) $this->context->shop->id);
    }

    /** Tiendas en las que el módulo está activo: array(null) si no hay multitienda */
    protected function getActiveShops()
    {
        if (!Shop::isFeatureActive()) {
            return array(null);
        }
        $shops = array();
        $rows = Db::getInstance()->executeS('SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'module_shop` WHERE `id_module` = ' . (int) $this->id);
        $existing = Shop::getShops(true, null, true);
        foreach ($rows ? $rows : array() as $row) {
            if (in_array((int) $row['id_shop'], array_map('intval', $existing), true)) {
                $shops[] = (int) $row['id_shop'];
            }
        }

        return $shops;
    }

    protected function getTimestamp($key, $idShop = null)
    {
        $raw = (string) $this->getConf($key, $idShop);

        return $raw !== '' ? (int) strtotime($raw) : 0;
    }

    /** Hora de reapertura, o 0 si no se reabre sola */
    protected function getEndTimestamp($idShop = null)
    {
        return (int) $this->getConf('SCHEDULED_MAINT_AUTO_DISABLE', $idShop) ? $this->getTimestamp('SCHEDULED_MAINT_END_DATETIME', $idShop) : 0;
    }

    protected function formatDate($timestamp)
    {
        return $timestamp ? date('d/m/Y H:i', $timestamp) : '';
    }

    protected function splitIps($value)
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY)));
    }

    /** IP suelta o rango (1.2.3.0/24), v4 o v6 */
    protected function isValidIp($value)
    {
        $parts = explode('/', $value);
        if (count($parts) > 2 || !filter_var($parts[0], FILTER_VALIDATE_IP)) {
            return false;
        }
        if (!isset($parts[1])) {
            return true;
        }

        return ctype_digit($parts[1]) && (int) $parts[1] >= 1 && (int) $parts[1] <= (strpos($parts[0], ':') !== false ? 128 : 32);
    }

    /* ------------------------------------------------------------------ */
    /* Hooks                                                               */
    /* ------------------------------------------------------------------ */

    /** Cada página de la tienda */
    public function hookActionFrontControllerSetMedia($params)
    {
        $this->applyInFront();
    }

    /** Página de mantenimiento: con la tienda cerrada es lo único que PrestaShop ejecuta en 1.7 y 8 */
    public function hookDisplayMaintenance($params)
    {
        $this->applyInFront();

        return '';
    }

    protected function applyInFront()
    {
        $changed = $this->applySchedule(Shop::isFeatureActive() ? (int) $this->context->shop->id : null);
        if ($changed === '') {
            return;
        }

        // Se recarga la misma página para que PrestaShop la sirva con el estado nuevo. Un envío
        // de datos (un pedido, el aviso de un banco) o una llamada AJAX no se cortan a medias.
        $isGet = isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'GET';
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || Tools::getValue('ajax');
        if ($isGet && !$isAjax && !headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Location: ' . Tools::getShopDomainSsl(true) . $_SERVER['REQUEST_URI'], true, 302);
            exit;
        }
    }

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /** Barra inferior del back-office con el mantenimiento pendiente o en curso */
    public function hookDisplayBackOfficeHeader($params)
    {
        foreach ($this->getActiveShops() as $idShop) {
            $this->applySchedule($idShop);
        }

        $shops = $this->getContextShops();
        $idShop = $shops[0];
        if (!(int) $this->getConf('SCHEDULED_MAINT_ENABLED', $idShop)) {
            return '';
        }
        $start = $this->getTimestamp('SCHEDULED_MAINT_DATETIME', $idShop);
        $running = $start && $start <= time();
        if (!$start || ($running && (int) $this->getConf('PS_SHOP_ENABLE', $idShop) === 1)) {
            return '';
        }

        $this->context->smarty->assign(array(
            'sm_running' => $running,
            'sm_date' => $this->formatDate($running ? $this->getEndTimestamp($idShop) : $start),
            'sm_url' => $this->getModuleUrl(),
        ));

        return $this->display(__FILE__, 'views/templates/hook/admin_warning.tpl');
    }

    /* ------------------------------------------------------------------ */
    /* Configuración                                                       */
    /* ------------------------------------------------------------------ */

    /**
     * URL completa de la configuración. En PS 9 es una ruta de Symfony; en 1.7 y 8, la clásica.
     */
    protected function getModuleUrl()
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            $url = $this->context->link->getAdminLink('AdminModules', true, array(
                'route' => 'admin_module_configure_action',
                'module_name' => $this->name,
            ));
            if (strpos($url, $this->name) !== false) {
                return $url;
            }
        }

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_)
            . '/index.php?controller=AdminModules&configure=' . $this->name
            . '&token=' . Tools::getAdminTokenLite('AdminModules');
    }

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        // Por si el módulo se ha actualizado subiendo los archivos por FTP
        $this->registerModuleHooks();

        $values = null;
        if (Tools::isSubmit('submitSmClose')) {
            $output .= $this->setShopOpen(false);
        } elseif (Tools::isSubmit('submitSmOpen')) {
            $output .= $this->setShopOpen(true);
        } elseif (Tools::isSubmit('submitScheduledMaintenance')) {
            $values = $this->getSubmittedValues();
            $errors = $this->saveValues($values);
            if ($errors) {
                $output .= $this->displayError(implode('<br>', $errors));
            } else {
                $output .= $this->displayConfirmation($this->l('Configuración guardada correctamente.'));
                $values = null;
            }
        }

        foreach ($this->getActiveShops() as $idShop) {
            $this->applySchedule($idShop);
        }

        $shops = $this->getContextShops();
        if (count($shops) > 1) {
            $output .= $this->displayWarning($this->l('Estás configurando varias tiendas a la vez: lo que guardes se aplicará a todas. Los datos que ves son los de la primera.'));
        }

        $content = $this->renderStatus($shops[0])
            . $this->renderForm($values === null ? $this->getStoredValues($shops[0]) : $values)
            . $this->renderCron();

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $content
            : $output . $content . $panel;
    }

    /** Botones "ahora": abrir o cerrar la tienda a mano */
    protected function setShopOpen($open)
    {
        foreach ($this->getContextShops() as $idShop) {
            if ($open) {
                // Abrir a mano durante un mantenimiento programado lo da por terminado
                if ($this->getConf('SCHEDULED_MAINT_STATE', $idShop) === self::STATE_RUNNING) {
                    $this->finishSchedule($idShop);
                }
            } else {
                $this->allowIps($idShop);
            }
            $this->setConf('PS_SHOP_ENABLE', $open ? 1 : 0, $idShop);
        }

        return $this->displayConfirmation($open
            ? $this->l('La tienda está abierta.')
            : $this->l('La tienda está en mantenimiento.'));
    }

    protected function getStoredValues($idShop)
    {
        $start = $this->getTimestamp('SCHEDULED_MAINT_DATETIME', $idShop);
        $end = $this->getTimestamp('SCHEDULED_MAINT_END_DATETIME', $idShop);

        return array(
            'SCHEDULED_MAINT_ENABLED' => (int) $this->getConf('SCHEDULED_MAINT_ENABLED', $idShop),
            'SCHEDULED_MAINT_AUTO_DISABLE' => (int) $this->getConf('SCHEDULED_MAINT_AUTO_DISABLE', $idShop),
            'SCHEDULED_MAINT_IPS' => implode(', ', $this->splitIps($this->getConf('SCHEDULED_MAINT_IPS', $idShop))),
            'start_date' => $start ? date('d/m/Y', $start) : '',
            'start_time' => $start ? date('H:i', $start) : '',
            'end_date' => $end ? date('d/m/Y', $end) : '',
            'end_time' => $end ? date('H:i', $end) : '',
        );
    }

    protected function getSubmittedValues()
    {
        return array(
            'SCHEDULED_MAINT_ENABLED' => (int) Tools::getValue('SCHEDULED_MAINT_ENABLED'),
            'SCHEDULED_MAINT_AUTO_DISABLE' => (int) Tools::getValue('SCHEDULED_MAINT_AUTO_DISABLE'),
            'SCHEDULED_MAINT_IPS' => trim((string) Tools::getValue('SCHEDULED_MAINT_IPS')),
            'start_date' => trim((string) Tools::getValue('sm_start_date')),
            'start_time' => trim((string) Tools::getValue('sm_start_time')),
            'end_date' => trim((string) Tools::getValue('sm_end_date')),
            'end_time' => trim((string) Tools::getValue('sm_end_time')),
        );
    }

    /**
     * @return array errores; vacío si se ha guardado
     */
    protected function saveValues(array $values)
    {
        $errors = array();
        $now = time();
        $enabled = $values['SCHEDULED_MAINT_ENABLED'];
        $auto = $values['SCHEDULED_MAINT_AUTO_DISABLE'];
        $start = $this->parseDate($values['start_date'], $values['start_time']);
        $end = $this->parseDate($values['end_date'], $values['end_time']);
        $shops = $this->getContextShops();

        if ($start === false) {
            $errors[] = $this->l('La fecha u hora de inicio no es válida. Usa el formato dd/mm/aaaa y una hora entre 00:00 y 23:59.');
        }
        if ($end === false) {
            $errors[] = $this->l('La fecha u hora de fin no es válida. Usa el formato dd/mm/aaaa y una hora entre 00:00 y 23:59.');
        }

        $running = $start ? $this->isRunningSince($start, $shops) : false;
        if ($enabled && !$errors) {
            if (!$start) {
                $errors[] = $this->l('Has activado la programación, pero falta la fecha y hora de inicio.');
            } elseif ($start <= $now && !$running) {
                $errors[] = $this->l('La hora de inicio ya ha pasado. Pon una futura o, para cerrar la tienda ya, usa el botón «Activar mantenimiento ahora».');
            }
            if ($auto && !$end) {
                $errors[] = $this->l('Has pedido que la tienda se reabra sola, pero falta la fecha y hora de fin.');
            } elseif ($auto && $start && $end <= $start) {
                $errors[] = $this->l('La hora de fin debe ser posterior a la de inicio.');
            } elseif ($auto && $end <= $now) {
                $errors[] = $this->l('La hora de fin ya ha pasado. Para abrir la tienda ya, usa el botón «Abrir la tienda ahora».');
            }
        }

        $ips = $this->splitIps($values['SCHEDULED_MAINT_IPS']);
        $wrong = array();
        foreach ($ips as $ip) {
            if (!$this->isValidIp($ip)) {
                $wrong[] = Tools::safeOutput($ip);
            }
        }
        if ($wrong) {
            $errors[] = $this->l('Estas IP no son válidas:') . ' ' . implode(', ', $wrong);
        }
        if ($errors) {
            return $errors;
        }

        // En curso y ya sin hora de fin: la tienda se queda cerrada y no hay nada más que hacer
        if ($running && !$auto) {
            $enabled = 0;
        }
        foreach ($shops as $idShop) {
            $this->setConf('SCHEDULED_MAINT_DATETIME', $start ? date('Y-m-d H:i:s', $start) : '', $idShop);
            $this->setConf('SCHEDULED_MAINT_END_DATETIME', $end ? date('Y-m-d H:i:s', $end) : '', $idShop);
            $this->setConf('SCHEDULED_MAINT_AUTO_DISABLE', $auto, $idShop);
            $this->setConf('SCHEDULED_MAINT_IPS', implode(',', $ips), $idShop);
            $this->setConf('SCHEDULED_MAINT_STATE', $enabled && $running ? self::STATE_RUNNING : '', $idShop);
            $this->setConf('SCHEDULED_MAINT_ENABLED', $enabled, $idShop);
            if ($running) {
                $this->allowIps($idShop);
            }
        }

        return array();
    }

    /** ¿Está en curso en todas estas tiendas el mantenimiento que empezó a esa hora? */
    protected function isRunningSince($start, array $shops)
    {
        foreach ($shops as $idShop) {
            if ($this->getConf('SCHEDULED_MAINT_STATE', $idShop) !== self::STATE_RUNNING
                || date('Y-m-d H:i', $this->getTimestamp('SCHEDULED_MAINT_DATETIME', $idShop)) !== date('Y-m-d H:i', $start)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return int|false marca de tiempo, 0 si está vacía o false si no es válida
     */
    protected function parseDate($date, $time)
    {
        if ($date === '' && $time === '') {
            return 0;
        }
        if (!preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $date, $d) || !checkdate((int) $d[2], (int) $d[1], (int) $d[3])) {
            return false;
        }
        if (!preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $time, $t) || (int) $t[1] > 23 || (int) $t[2] > 59) {
            return false;
        }

        return mktime((int) $t[1], (int) $t[2], 0, (int) $d[2], (int) $d[1], (int) $d[3]);
    }

    /* ------------------------------------------------------------------ */
    /* Pantallas                                                           */
    /* ------------------------------------------------------------------ */

    protected function renderStatus($idShop)
    {
        $now = time();
        $enabled = (int) $this->getConf('SCHEDULED_MAINT_ENABLED', $idShop);
        $isOpen = (int) $this->getConf('PS_SHOP_ENABLE', $idShop) === 1;
        $start = $this->getTimestamp('SCHEDULED_MAINT_DATETIME', $idShop);
        $end = $this->getEndTimestamp($idShop);

        $target = 0;
        $running = false;
        if ($enabled && $start > $now) {
            $target = $start;
        } elseif ($enabled && !$isOpen && $end > $now) {
            $target = $end;
            $running = true;
        }

        $this->context->smarty->assign(array(
            'sm_action' => $this->getModuleUrl(),
            'sm_open' => $isOpen,
            'sm_running' => $running,
            'sm_target' => $target,
            'sm_target_text' => $this->formatDate($target),
            'sm_end_text' => $enabled && !$running ? $this->formatDate($end) : '',
            'sm_now' => $now,
            'sm_now_text' => date('d/m/Y H:i:s', $now),
            'sm_offset' => (int) date('Z', $now),
            'sm_timezone' => date_default_timezone_get(),
        ));

        return $this->display(__FILE__, 'views/templates/admin/status.tpl');
    }

    protected function renderDateField($name, $date, $time)
    {
        $this->context->smarty->assign(array(
            'sm_field' => $name,
            'sm_field_date' => $date,
            'sm_field_time' => $time,
        ));

        return $this->display(__FILE__, 'views/templates/admin/date_field.tpl');
    }

    protected function renderForm(array $values)
    {
        $this->context->controller->addJqueryUI('ui.datepicker');

        $switch = array(
            array('id' => 'on', 'value' => 1, 'label' => $this->l('Sí')),
            array('id' => 'off', 'value' => 0, 'label' => $this->l('No')),
        );
        $form = array('form' => array(
            'legend' => array('title' => $this->l('Programar mantenimiento'), 'icon' => 'icon-calendar'),
            'input' => array(
                array(
                    'type' => 'switch',
                    'label' => $this->l('Activar la programación'),
                    'name' => 'SCHEDULED_MAINT_ENABLED',
                    'is_bool' => true,
                    'values' => $switch,
                    'desc' => $this->l('Si está en No, la tienda no se cierra ni se abre sola.'),
                ),
                array(
                    'type' => 'html',
                    'label' => $this->l('Inicio'),
                    'name' => 'sm_start',
                    'html_content' => $this->renderDateField('sm_start', $values['start_date'], $values['start_time']),
                    'desc' => $this->l('La tienda entra en mantenimiento a esta hora.'),
                ),
                array(
                    'type' => 'switch',
                    'label' => $this->l('Reabrir la tienda al terminar'),
                    'name' => 'SCHEDULED_MAINT_AUTO_DISABLE',
                    'is_bool' => true,
                    'values' => $switch,
                    'desc' => $this->l('Si está en No, tendrás que abrir la tienda a mano.'),
                ),
                array(
                    'type' => 'html',
                    'label' => $this->l('Fin'),
                    'name' => 'sm_end',
                    'html_content' => $this->renderDateField('sm_end', $values['end_date'], $values['end_time']),
                    'desc' => $this->l('La tienda se reabre a esta hora.'),
                ),
                array(
                    'type' => 'textarea',
                    'label' => $this->l('IP que pueden entrar durante el mantenimiento'),
                    'name' => 'SCHEDULED_MAINT_IPS',
                    'rows' => 3,
                    'desc' => $this->l('Separadas por comas. Se añaden a las que ya tengas permitidas en PrestaShop, sin quitar ninguna.')
                        . ' ' . $this->l('Tu IP actual es') . ' ' . Tools::safeOutput(Tools::getRemoteAddr()) . '.',
                ),
            ),
            'submit' => array('title' => $this->l('Guardar'), 'name' => 'submitScheduledMaintenance'),
        ));

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->currentIndex = $this->getModuleUrl();
        $helper->token = '';
        $helper->show_toolbar = false;
        $helper->submit_action = 'submitScheduledMaintenance';
        $helper->default_form_language = (int) $this->context->language->id;
        $helper->fields_value = array(
            'SCHEDULED_MAINT_ENABLED' => $values['SCHEDULED_MAINT_ENABLED'],
            'SCHEDULED_MAINT_AUTO_DISABLE' => $values['SCHEDULED_MAINT_AUTO_DISABLE'],
            'SCHEDULED_MAINT_IPS' => $values['SCHEDULED_MAINT_IPS'],
            'sm_start' => '',
            'sm_end' => '',
        );

        return $helper->generateForm(array($form));
    }

    protected function renderCron()
    {
        $this->context->smarty->assign('sm_cron_url', $this->context->link->getModuleLink($this->name, 'cron', array('token' => $this->getCronToken()), true));

        return $this->display(__FILE__, 'views/templates/admin/cron.tpl');
    }
}
