<?php
/**
 * Scheduled Maintenance v1.3.0
 * Compatible PrestaShop 1.7, 8, 9
 * Sin overrides. Sin cron.
 *
 * Mecanismo: hook actionFrontControllerSetMedia — se ejecuta en CADA petición
 * al frontend (incluso mantenimiento, incluso AJAX). Cuando llega la hora,
 * escribe PS_SHOP_ENABLE = 0 y hace redirect para que PS aplique mantenimiento.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class ScheduledMaintenance extends Module
{
    public function __construct()
    {
        $this->name          = 'scheduledmaintenance';
        $this->tab           = 'administration';
        $this->version       = '1.3.0';
        $this->author        = 'Custom';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap     = true;

        parent::__construct();

        $this->displayName   = $this->l('Mantenimiento Programado');
        $this->description   = $this->l('Activa el modo mantenimiento en la fecha y hora exactas indicadas.');
        $this->confirmUninstall = $this->l('¿Seguro que quieres desinstalar este módulo?');
    }

    // ─────────────────────────────────────────────────────────────
    // INSTALL / UNINSTALL
    // ─────────────────────────────────────────────────────────────

    public function install()
    {
        // Generar token único fijo en la instalación
        $token = bin2hex(random_bytes(16));

        return parent::install()
            && $this->registerHook('actionFrontControllerSetMedia')
            && $this->registerHook('displayBackOfficeHeader')
            && Configuration::updateValue('SCHEDULED_MAINT_ENABLED',      0)
            && Configuration::updateValue('SCHEDULED_MAINT_DATETIME',     '')
            && Configuration::updateValue('SCHEDULED_MAINT_END_DATETIME', '')
            && Configuration::updateValue('SCHEDULED_MAINT_AUTO_DISABLE', 0)
            && Configuration::updateValue('SCHEDULED_MAINT_IPS',          '')
            && Configuration::updateValue('SCHEDULED_MAINT_CRON_TOKEN',   $token);
    }

    public function uninstall()
    {
        Configuration::deleteByName('SCHEDULED_MAINT_ENABLED');
        Configuration::deleteByName('SCHEDULED_MAINT_DATETIME');
        Configuration::deleteByName('SCHEDULED_MAINT_END_DATETIME');
        Configuration::deleteByName('SCHEDULED_MAINT_AUTO_DISABLE');
        Configuration::deleteByName('SCHEDULED_MAINT_IPS');
        Configuration::deleteByName('SCHEDULED_MAINT_CRON_TOKEN');

        return parent::uninstall();
    }

    // ─────────────────────────────────────────────────────────────
    // HOOK FRONTEND — se dispara en CADA petición al frontend
    // ─────────────────────────────────────────────────────────────

    public function hookActionFrontControllerSetMedia($params)
    {
        if (!(int) Configuration::get('SCHEDULED_MAINT_ENABLED')) {
            return;
        }

        $startRaw = Configuration::get('SCHEDULED_MAINT_DATETIME');
        if (empty($startRaw)) {
            return;
        }

        $now         = time();
        $start       = strtotime($startRaw);
        $autoDisable = (int) Configuration::get('SCHEDULED_MAINT_AUTO_DISABLE');
        $endRaw      = Configuration::get('SCHEDULED_MAINT_END_DATETIME');

        // ── Aún no ha llegado la hora → no hacer nada ──
        if ($now < $start) {
            return;
        }

        // ── Ha llegado o pasado la hora de inicio ──

        // Sub-caso: hay hora de fin y ya pasó → reabrir tienda
        if ($autoDisable && !empty($endRaw) && $now >= strtotime($endRaw)) {
            if ((int) Configuration::get('PS_SHOP_ENABLE') == 0) {
                Configuration::updateValue('PS_SHOP_ENABLE', 1);
                Configuration::updateValue('SCHEDULED_MAINT_ENABLED', 0);
            }
            return;
        }

        // Sub-caso normal: activar mantenimiento
        if ((int) Configuration::get('PS_SHOP_ENABLE') == 1) {
            // Guardar IPs si se configuraron
            $ips = trim((string) Configuration::get('SCHEDULED_MAINT_IPS'));
            if ($ips !== '') {
                Configuration::updateValue('PS_MAINTENANCE_IP', $ips);
            }

            // Activar mantenimiento en BD
            Configuration::updateValue('PS_SHOP_ENABLE', 0);

            // Redirigir para que PrestaShop lea el nuevo valor y muestre la página de mantenimiento
            header('Location: ' . Tools::getShopDomainSsl(true) . __PS_BASE_URI__);
            exit;
        }
    }

    // ─────────────────────────────────────────────────────────────
    // HOOK BACKOFFICE — barra fija inferior, no rompe layout
    // ─────────────────────────────────────────────────────────────

    public function hookDisplayBackOfficeHeader($params)
    {
        $enabled = (int) Configuration::get('SCHEDULED_MAINT_ENABLED');
        $start   = Configuration::get('SCHEDULED_MAINT_DATETIME');

        if (!$enabled || empty($start) || strtotime($start) <= time()) {
            return '';
        }

        $startEs   = date('d/m/Y \a \l\a\s H:i', strtotime($start));
        $moduleUrl = htmlspecialchars(
            $this->context->link->getAdminLink('AdminModules', true) . '&configure=' . $this->name
        );

        return '
        <style>
            #sm_bo_bar {
                position: fixed; bottom: 0; left: 0; right: 0; z-index: 99999;
                background: #fff3cd; border-top: 3px solid #ffc107;
                color: #856404; font-size: 13px; font-family: sans-serif;
                padding: 7px 20px; display: flex; align-items: center; gap: 12px;
                box-shadow: 0 -2px 8px rgba(0,0,0,.12);
            }
            #sm_bo_bar a { color: #533f03; font-weight: 700; text-decoration: underline; }
            #sm_bo_bar button {
                margin-left: auto; background: none; border: none;
                font-size: 20px; cursor: pointer; color: #856404; line-height: 1; padding: 0;
            }
        </style>
        <div id="sm_bo_bar">
            ⚠️ <strong>Mantenimiento programado</strong> para el
            <strong>' . htmlspecialchars($startEs) . '</strong>
            <a href="' . $moduleUrl . '">Cambiar →</a>
            <button onclick="this.parentNode.remove()" title="Cerrar">×</button>
        </div>';
    }

    // ─────────────────────────────────────────────────────────────
    // CONFIGURACIÓN
    // ─────────────────────────────────────────────────────────────

    public function getContent()
    {
        $output = '';

        // Toggle rápido manual
        if (Tools::getValue('toggle_maintenance')) {
            $current = (int) Configuration::get('PS_SHOP_ENABLE');
            Configuration::updateValue('PS_SHOP_ENABLE', $current ? 0 : 1);
            Tools::redirectAdmin(
                $this->context->link->getAdminLink('AdminModules', true) . '&configure=' . $this->name
            );
        }

        if (Tools::isSubmit('submitScheduledMaintenance')) {
            $output .= $this->postProcess();
        }

        return $output . $this->renderConfigPage();
    }

    protected function postProcess()
    {
        $errors = [];

        $schedEnabled = (int)    Tools::getValue('SCHEDULED_MAINT_ENABLED');
        $startRaw     = (string) Tools::getValue('SCHEDULED_MAINT_DATETIME_HIDDEN');
        $endRaw       = (string) Tools::getValue('SCHEDULED_MAINT_END_DATETIME_HIDDEN');
        $autoDisable  = (int)    Tools::getValue('SCHEDULED_MAINT_AUTO_DISABLE');
        $ips          = (string) Tools::getValue('SCHEDULED_MAINT_IPS');

        $startTs = $this->parseSpanishDatetime($startRaw);
        $endTs   = $this->parseSpanishDatetime($endRaw);

        if ($schedEnabled && !$startTs) {
            $errors[] = $this->l('Debes indicar una fecha y hora de inicio válida.');
        }
        if ($schedEnabled && $autoDisable && $endTs && $startTs && $endTs <= $startTs) {
            $errors[] = $this->l('La fecha de fin debe ser posterior a la de inicio.');
        }

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }

        Configuration::updateValue('SCHEDULED_MAINT_ENABLED',      $schedEnabled);
        Configuration::updateValue('SCHEDULED_MAINT_DATETIME',      $startTs ? date('Y-m-d H:i:s', $startTs) : '');
        Configuration::updateValue('SCHEDULED_MAINT_END_DATETIME',  $endTs   ? date('Y-m-d H:i:s', $endTs)   : '');
        Configuration::updateValue('SCHEDULED_MAINT_AUTO_DISABLE',  $autoDisable);
        Configuration::updateValue('SCHEDULED_MAINT_IPS',           pSQL(trim($ips)));

        return $this->displayConfirmation($this->l('Configuración guardada correctamente.'));
    }

    // ─────────────────────────────────────────────────────────────
    // HELPER: parseo fecha española DD/MM/YYYY HH:MM
    // ─────────────────────────────────────────────────────────────

    protected function parseSpanishDatetime($str)
    {
        $str = trim((string) $str);
        if ($str === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})\s+(\d{1,2}):(\d{2})$/', $str, $m)) {
            $ts = mktime((int)$m[4], (int)$m[5], 0, (int)$m[2], (int)$m[1], (int)$m[3]);
            return $ts ?: null;
        }
        $ts = strtotime($str);
        return $ts ?: null;
    }

    // ─────────────────────────────────────────────────────────────
    // RENDER PÁGINA DE CONFIGURACIÓN
    // ─────────────────────────────────────────────────────────────

    protected function renderConfigPage()
    {
        $shopEnabled = (int) Configuration::get('PS_SHOP_ENABLE');
        $startRaw    = Configuration::get('SCHEDULED_MAINT_DATETIME');
        $endRaw      = Configuration::get('SCHEDULED_MAINT_END_DATETIME');
        $enabled     = (int) Configuration::get('SCHEDULED_MAINT_ENABLED');
        $autoDisable = (int) Configuration::get('SCHEDULED_MAINT_AUTO_DISABLE');
        $ips         = (string) Configuration::get('SCHEDULED_MAINT_IPS');

        $startEs = $startRaw ? date('d/m/Y H:i', strtotime($startRaw)) : '';
        $endEs   = $endRaw   ? date('d/m/Y H:i', strtotime($endRaw))   : '';

        // Hora servidor en zona Madrid
        $tz         = new DateTimeZone('Europe/Madrid');
        $srvNow     = new DateTime('now', $tz);
        $srvTimeStr = $srvNow->format('d/m/Y H:i:s');
        $srvOffset  = $srvNow->format('P');
        $srvTsMs    = $srvNow->getTimestamp() * 1000;

        $hasCountdown = ($enabled && $startRaw && strtotime($startRaw) > time());
        $countdownMs  = $hasCountdown ? strtotime($startRaw) * 1000 : 0;

        $formAction = htmlspecialchars(
            $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name
        );
        $token     = Tools::getAdminTokenLite('AdminModules');
        $toggleUrl = htmlspecialchars(
            $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . $this->name . '&toggle_maintenance=1'
        );

        if ($shopEnabled) {
            $sBg = '#d4edda'; $sBorder = '#c3e6cb'; $sColor = '#155724';
            $sText = '✓  Tienda ABIERTA';
            $tClass = 'btn-danger'; $tText = '🔒  Activar mantenimiento AHORA';
        } else {
            $sBg = '#f8d7da'; $sBorder = '#f5c6cb'; $sColor = '#721c24';
            $sText = '✗  Tienda en MANTENIMIENTO';
            $tClass = 'btn-success'; $tText = '🔓  Desactivar mantenimiento AHORA';
        }

        $chkEnabled = $enabled     ? 'checked' : '';
        $chkAuto    = $autoDisable ? 'checked' : '';
        $endStyle   = $autoDisable ? '' : 'display:none';

        ob_start(); ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<style>
.sm-wrap{max-width:780px;margin:0 auto}
.sm-panel{background:#fff;border:1px solid #dde1e6;border-radius:10px;padding:26px 28px;margin-bottom:20px;box-shadow:0 2px 10px rgba(0,0,0,.06)}
.sm-panel h3{margin:0 0 18px;font-size:15px;font-weight:700;color:#2c3e50;border-bottom:2px solid #f0f2f5;padding-bottom:11px}
.sm-clock{background:linear-gradient(135deg,#1a1a2e,#0f3460);color:#fff;border-radius:10px;padding:18px 24px;margin-bottom:18px;display:flex;align-items:center;gap:20px}
.sm-clock-emoji{font-size:38px;line-height:1}
.sm-clock-lbl{font-size:11px;text-transform:uppercase;letter-spacing:1.5px;opacity:.6;margin-bottom:3px}
.sm-clock-time{font-size:28px;font-weight:800;letter-spacing:2px;font-family:monospace;color:#e0f7ff}
.sm-clock-tz{font-size:12px;opacity:.55;margin-top:3px}
.sm-status{display:flex;align-items:center;gap:14px;padding:13px 18px;border-radius:8px;margin-bottom:16px;flex-wrap:wrap;background:<?php echo $sBg ?>;border:1px solid <?php echo $sBorder ?>}
.sm-status-text{font-size:15px;font-weight:800;color:<?php echo $sColor ?>}
.sm-cd{background:#fffbea;border:1px solid #ffe08a;border-radius:8px;padding:10px 16px;margin-bottom:16px;font-size:13px;display:flex;align-items:center;gap:10px}
.sm-cd-val{font-family:monospace;font-size:15px;font-weight:800;color:#7d5a00}
.sm-row{margin-bottom:18px}
.sm-row>label{display:block;font-weight:700;font-size:13px;color:#444;margin-bottom:7px}
.sm-help{font-size:12px;color:#999;margin-top:4px}
.sm-picker-wrap{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.sm-picker-input{width:210px;padding:9px 12px;border:2px solid #dde1e6;border-radius:7px;font-size:14px;font-family:monospace;letter-spacing:.5px;background:#fff;cursor:pointer;transition:border-color .2s}
.sm-picker-input:focus{border-color:#25b9d7;outline:none}
.sm-picker-input::placeholder{color:#bbb;font-family:inherit;letter-spacing:0}
.sm-sw-row{display:flex;align-items:center;gap:12px;margin-bottom:6px}
.sm-toggle{position:relative;display:inline-block;width:50px;height:26px;flex-shrink:0}
.sm-toggle input{opacity:0;width:0;height:0}
.sm-slider{position:absolute;cursor:pointer;inset:0;background:#ccc;border-radius:26px;transition:.3s}
.sm-slider:before{content:"";position:absolute;height:20px;width:20px;left:3px;bottom:3px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 4px rgba(0,0,0,.2)}
.sm-toggle input:checked+.sm-slider{background:#25b9d7}
.sm-toggle input:checked+.sm-slider:before{transform:translateX(24px)}
.sm-sw-label{font-weight:700;font-size:13px;color:#444}
.sm-textarea{width:100%;max-width:400px;padding:9px 12px;border:2px solid #dde1e6;border-radius:7px;font-size:13px;resize:vertical}
.sm-textarea:focus{border-color:#25b9d7;outline:none}
.flatpickr-calendar{border-radius:10px!important;box-shadow:0 8px 30px rgba(0,0,0,.18)!important}
.flatpickr-time input{font-size:20px!important;font-weight:700}
</style>

<div class="sm-wrap">

    <div class="sm-clock">
        <span class="sm-clock-emoji">🖥️</span>
        <div>
            <div class="sm-clock-lbl">Hora actual del servidor</div>
            <div class="sm-clock-time" id="sm_srv_clock"><?php echo htmlspecialchars($srvTimeStr) ?></div>
            <div class="sm-clock-tz">Europe/Madrid &nbsp;·&nbsp; UTC<?php echo htmlspecialchars($srvOffset) ?></div>
        </div>
    </div>

    <div class="sm-status">
        <span class="sm-status-text"><?php echo htmlspecialchars($sText) ?></span>
        <a href="<?php echo $toggleUrl ?>" class="btn <?php echo $tClass ?> btn-sm"
           onclick="return confirm('¿Confirmas el cambio de estado?')">
            <?php echo htmlspecialchars($tText) ?>
        </a>
    </div>

    <?php if ($hasCountdown): ?>
    <div class="sm-cd">⏳ Próximo mantenimiento en: <span class="sm-cd-val" id="sm_cd_val">…</span></div>
    <?php endif ?>

    <form method="post" action="<?php echo $formAction ?>&token=<?php echo $token ?>">
        <input type="hidden" name="token" value="<?php echo $token ?>">

        <div class="sm-panel">
            <h3>⚙️ Programar mantenimiento automático</h3>

            <div class="sm-row">
                <div class="sm-sw-row">
                    <label class="sm-toggle">
                        <input type="checkbox" name="SCHEDULED_MAINT_ENABLED" value="1" <?php echo $chkEnabled ?>>
                        <span class="sm-slider"></span>
                    </label>
                    <span class="sm-sw-label">Activar programación automática</span>
                </div>
                <div class="sm-help">Si está desactivado, no se realizará ninguna acción automática.</div>
            </div>

            <div class="sm-row">
                <label>📅 Fecha y hora de <strong>inicio</strong></label>
                <div class="sm-picker-wrap">
                    <input type="text" id="sm_start_vis" class="sm-picker-input"
                           placeholder="DD/MM/AAAA HH:MM"
                           value="<?php echo htmlspecialchars($startEs) ?>"
                           autocomplete="off" readonly>
                    <input type="hidden" name="SCHEDULED_MAINT_DATETIME_HIDDEN"
                           id="sm_start_hid" value="<?php echo htmlspecialchars($startEs) ?>">
                    <button type="button" class="btn btn-default btn-sm"
                            onclick="smClear('sm_start_vis','sm_start_hid')">✕ Borrar</button>
                </div>
                <div class="sm-help">La tienda entrará en mantenimiento exactamente a esta hora.</div>
            </div>

            <div class="sm-row">
                <div class="sm-sw-row">
                    <label class="sm-toggle">
                        <input type="checkbox" name="SCHEDULED_MAINT_AUTO_DISABLE" value="1"
                               id="sm_auto_chk" <?php echo $chkAuto ?>>
                        <span class="sm-slider"></span>
                    </label>
                    <span class="sm-sw-label">Reabrir la tienda automáticamente al terminar</span>
                </div>
                <div class="sm-help">Si está activo, la tienda se reabrirá sola en la fecha de fin.</div>
            </div>

            <div class="sm-row" id="sm_end_row" style="<?php echo $endStyle ?>">
                <label>📅 Fecha y hora de <strong>fin</strong></label>
                <div class="sm-picker-wrap">
                    <input type="text" id="sm_end_vis" class="sm-picker-input"
                           placeholder="DD/MM/AAAA HH:MM"
                           value="<?php echo htmlspecialchars($endEs) ?>"
                           autocomplete="off" readonly>
                    <input type="hidden" name="SCHEDULED_MAINT_END_DATETIME_HIDDEN"
                           id="sm_end_hid" value="<?php echo htmlspecialchars($endEs) ?>">
                    <button type="button" class="btn btn-default btn-sm"
                            onclick="smClear('sm_end_vis','sm_end_hid')">✕ Borrar</button>
                </div>
                <div class="sm-help">La tienda se reabrirá automáticamente a esta hora.</div>
            </div>

            <div class="sm-row">
                <label>🔐 IPs permitidas durante el mantenimiento</label>
                <textarea name="SCHEDULED_MAINT_IPS" class="sm-textarea" rows="3"
                          placeholder="192.168.1.1, 10.0.0.1"><?php echo htmlspecialchars($ips) ?></textarea>
                <div class="sm-help">Separadas por comas. Vacío = no modificar configuración actual de PrestaShop.</div>
            </div>

            <div style="padding-top:6px">
                <button type="submit" name="submitScheduledMaintenance" class="btn btn-primary btn-lg">
                    💾 Guardar
                </button>
            </div>
        </div>

        <?php
        $cronToken = Configuration::get('SCHEDULED_MAINT_CRON_TOKEN');
        if (empty($cronToken)) {
            $cronToken = bin2hex(random_bytes(16));
            Configuration::updateValue('SCHEDULED_MAINT_CRON_TOKEN', $cronToken);
        }
        $baseUrl = Tools::getShopDomainSsl(true) . __PS_BASE_URI__;
        $cronUrl = $baseUrl . 'modules/scheduledmaintenance/cron.php?token=' . $cronToken;
        ?>
        <div class="sm-panel" style="background:#f8f9fa;font-size:13px;color:#666;line-height:1.7">
            <h3>ℹ️ Cron job (opcional pero recomendado)</h3>
            <p>
                El módulo funciona <strong>sin cron</strong>: se activa en la primera visita al frontend
                cuando se cumple la hora programada.<br>
                Si la tienda no tiene visitas a esa hora exacta (ej: mantenimiento a las 3:00 AM),
                el cron garantiza la activación puntual.
            </p>

            <p style="margin-bottom:6px"><strong>URL del cron (token ya configurado):</strong></p>
            <code style="display:block;background:#fff;border:1px solid #ddd;padding:9px 13px;border-radius:6px;word-break:break-all;font-size:12px;margin-bottom:14px">
                <?php echo htmlspecialchars($cronUrl) ?>
            </code>

            <p style="margin-bottom:6px"><strong>Configurar en crontab — cada minuto, con wget:</strong></p>
            <code style="display:block;background:#fff;border:1px solid #ddd;padding:9px 13px;border-radius:6px;word-break:break-all;font-size:12px;margin-bottom:14px">
                * * * * * wget -q -O /dev/null "<?php echo htmlspecialchars($cronUrl) ?>"
            </code>

            <p style="margin-bottom:6px"><strong>Alternativa con curl:</strong></p>
            <code style="display:block;background:#fff;border:1px solid #ddd;padding:9px 13px;border-radius:6px;word-break:break-all;font-size:12px">
                * * * * * curl -s -o /dev/null "<?php echo htmlspecialchars($cronUrl) ?>"
            </code>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/es.js"></script>
<script>
(function(){
    var cfg = {
        locale:'es', enableTime:true, dateFormat:'d/m/Y H:i',
        time_24hr:true, minuteIncrement:1, allowInput:false, disableMobile:true,
        onClose:function(s,str,inst){
            document.getElementById(inst.element.id==='sm_start_vis'?'sm_start_hid':'sm_end_hid').value=str;
        }
    };
    flatpickr('#sm_start_vis',cfg);
    flatpickr('#sm_end_vis',cfg);

    document.getElementById('sm_auto_chk').addEventListener('change',function(){
        document.getElementById('sm_end_row').style.display=this.checked?'':'none';
    });

    window.smClear=function(v,h){
        var fp=document.getElementById(v)._flatpickr;
        if(fp)fp.clear();
        document.getElementById(v).value='';
        document.getElementById(h).value='';
    };

    // Reloj servidor sincronizado
    var base=<?php echo (int)$srvTsMs ?>, ref=Date.now();
    function tick(){
        var now=new Date(base+(Date.now()-ref));
        var p=function(n){return String(n).padStart(2,'0')};
        document.getElementById('sm_srv_clock').textContent=
            p(now.getDate())+'/'+p(now.getMonth()+1)+'/'+now.getFullYear()+
            ' '+p(now.getHours())+':'+p(now.getMinutes())+':'+p(now.getSeconds());
    }
    setInterval(tick,1000); tick();

    <?php if($hasCountdown): ?>
    var tgt=<?php echo (int)$countdownMs ?>;
    function cd(){
        var diff=Math.floor((tgt-(base+(Date.now()-ref)))/1000);
        var el=document.getElementById('sm_cd_val'); if(!el)return;
        if(diff<=0){el.textContent='¡Activando mantenimiento!';return;}
        var d=Math.floor(diff/86400),h=Math.floor(diff%86400/3600),
            m=Math.floor(diff%3600/60),s=diff%60;
        var p=function(n){return String(n).padStart(2,'0')};
        el.textContent=(d?d+'d ':'')+p(h)+'h '+p(m)+'m '+p(s)+'s';
    }
    setInterval(cd,1000); cd();
    <?php endif ?>
})();
</script>
<?php
        return ob_get_clean();
    }
}
