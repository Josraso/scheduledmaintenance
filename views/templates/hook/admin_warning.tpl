<style>
{literal}
#sm_bo_bar { position: fixed; bottom: 0; left: 0; right: 0; z-index: 99999; display: flex; align-items: center; gap: 12px; padding: 7px 20px; background: #fff3cd; border-top: 3px solid #ffc107; color: #856404; font-size: 13px; }
#sm_bo_bar a { color: #533f03; font-weight: 700; text-decoration: underline; }
#sm_bo_bar button { margin-left: auto; padding: 0; background: none; border: 0; color: #856404; font-size: 20px; line-height: 1; cursor: pointer; }
{/literal}
</style>
<div id="sm_bo_bar">
  <span>
    {if $sm_running}
      {l s='La tienda está en mantenimiento. Se reabre sola el' mod='scheduledmaintenance'}
    {else}
      {l s='Mantenimiento programado para el' mod='scheduledmaintenance'}
    {/if}
    <strong>{$sm_date|escape:'html':'UTF-8'}</strong>
  </span>
  <a href="{$sm_url|escape:'html':'UTF-8'}">{l s='Cambiar' mod='scheduledmaintenance'}</a>
  <button type="button" onclick="this.parentNode.parentNode.removeChild(this.parentNode)" title="{l s='Cerrar' mod='scheduledmaintenance'}">&times;</button>
</div>
