<div class="form-inline" id="{$sm_field|escape:'html':'UTF-8'}_row">
  <input type="text" name="{$sm_field|escape:'html':'UTF-8'}_date" id="{$sm_field|escape:'html':'UTF-8'}_date" class="form-control fixed-width-md sm-date" value="{$sm_field_date|escape:'html':'UTF-8'}" placeholder="dd/mm/aaaa" autocomplete="off">
  <input type="time" name="{$sm_field|escape:'html':'UTF-8'}_time" id="{$sm_field|escape:'html':'UTF-8'}_time" class="form-control fixed-width-md" value="{$sm_field_time|escape:'html':'UTF-8'}">
</div>
{if $sm_field == 'sm_end'}
<script>
{literal}
document.addEventListener('DOMContentLoaded', function () {
  var $ = window.jQuery;
  if (!$) { return; }
  if ($.fn.datepicker) {
    $('.sm-date').datepicker({
      dateFormat: 'dd/mm/yy',
      firstDay: 1,
      prevText: '',
      nextText: '',
      dayNamesMin: ['D', 'L', 'M', 'X', 'J', 'V', 'S'],
      monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
    });
  }
  function toggleEnd() {
    $('#sm_end_row').closest('.form-group').toggle($('input[name="SCHEDULED_MAINT_AUTO_DISABLE"]:checked').val() === '1');
  }
  $('input[name="SCHEDULED_MAINT_AUTO_DISABLE"]').on('change', toggleEnd);
  toggleEnd();
});
{/literal}
</script>
{/if}
