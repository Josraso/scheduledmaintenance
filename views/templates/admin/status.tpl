<form method="post" action="{$sm_action|escape:'html':'UTF-8'}">
  <div class="panel">
    <div class="panel-heading"><i class="icon-power-off"></i> {l s='Estado de la tienda' mod='scheduledmaintenance'}</div>
    {if $sm_open}
      <div class="alert alert-success">{l s='La tienda está abierta.' mod='scheduledmaintenance'}</div>
    {else}
      <div class="alert alert-danger">{l s='La tienda está en mantenimiento.' mod='scheduledmaintenance'}</div>
    {/if}
    {if $sm_target}
      <p>
        {if $sm_running}{l s='Se reabre sola el' mod='scheduledmaintenance'}{else}{l s='Próximo mantenimiento:' mod='scheduledmaintenance'}{/if}
        <strong>{$sm_target_text|escape:'html':'UTF-8'}</strong>
        ({l s='faltan' mod='scheduledmaintenance'} <strong id="sm_countdown">&hellip;</strong>).
        {if $sm_end_text}{l s='La tienda se reabrirá el' mod='scheduledmaintenance'} <strong>{$sm_end_text|escape:'html':'UTF-8'}</strong>.{/if}
      </p>
    {else}
      <p>{l s='No hay ningún mantenimiento programado.' mod='scheduledmaintenance'}</p>
    {/if}
    <p>
      {l s='Hora de la tienda:' mod='scheduledmaintenance'} <strong id="sm_clock">{$sm_now_text|escape:'html':'UTF-8'}</strong>
      ({$sm_timezone|escape:'html':'UTF-8'})
    </p>
    <div class="panel-footer">
      {if $sm_open}
        <button type="submit" name="submitSmClose" value="1" class="btn btn-danger" onclick="return confirm('{l s='¿Cerrar la tienda ahora?' mod='scheduledmaintenance' js=1}');"><i class="icon-lock"></i> {l s='Activar mantenimiento ahora' mod='scheduledmaintenance'}</button>
      {else}
        <button type="submit" name="submitSmOpen" value="1" class="btn btn-success" onclick="return confirm('{l s='¿Abrir la tienda ahora?' mod='scheduledmaintenance' js=1}');"><i class="icon-unlock"></i> {l s='Abrir la tienda ahora' mod='scheduledmaintenance'}</button>
      {/if}
    </div>
  </div>
</form>
<script>
var smNow = {$sm_now|intval}, smOffset = {$sm_offset|intval}, smTarget = {$sm_target|intval};
{literal}
(function () {
  var loaded = new Date().getTime();
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function tick() {
    var now = smNow + Math.floor((new Date().getTime() - loaded) / 1000);
    // Se suma el desfase de la tienda y se lee en UTC: así no depende de la hora del navegador
    var d = new Date((now + smOffset) * 1000);
    document.getElementById('sm_clock').textContent = pad(d.getUTCDate()) + '/' + pad(d.getUTCMonth() + 1) + '/' + d.getUTCFullYear()
      + ' ' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes()) + ':' + pad(d.getUTCSeconds());
    var el = document.getElementById('sm_countdown');
    if (el) {
      var left = Math.max(0, smTarget - now), days = Math.floor(left / 86400);
      el.textContent = (days ? days + ' d ' : '') + pad(Math.floor(left % 86400 / 3600)) + ' h ' + pad(Math.floor(left % 3600 / 60)) + ' min ' + pad(left % 60) + ' s';
    }
  }
  tick();
  setInterval(tick, 1000);
})();
{/literal}
</script>
