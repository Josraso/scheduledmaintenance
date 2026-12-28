<div class="panel">
  <div class="panel-heading"><i class="icon-time"></i> {l s='Tarea programada (opcional, recomendada)' mod='scheduledmaintenance'}</div>
  <p>{l s='Sin tarea programada, la tienda se cierra o se abre con la primera visita que llegue después de la hora. Para que sea puntual aunque no entre nadie, crea en tu servidor una tarea que abra esta dirección cada minuto:' mod='scheduledmaintenance'}</p>
  <pre>{$sm_cron_url|escape:'html':'UTF-8'}</pre>
  <p>{l s='Si tu servidor te pide un comando, usa uno de estos dos:' mod='scheduledmaintenance'}</p>
  <pre>wget -q -O /dev/null "{$sm_cron_url|escape:'html':'UTF-8'}"</pre>
  <pre>curl -s -o /dev/null "{$sm_cron_url|escape:'html':'UTF-8'}"</pre>
  <p>{l s='Si ya tenías una tarea con la dirección antigua (modules/scheduledmaintenance/cron.php), sigue funcionando en PrestaShop 1.7 y 8. PrestaShop 9 la bloquea: cámbiala por la de arriba.' mod='scheduledmaintenance'}</p>
</div>
