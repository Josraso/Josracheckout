{**
 * Josra Checkout - orden de los métodos de pago
 *}
<form method="post" action="{$jco_action|escape:'html':'UTF-8'}" class="form-horizontal" enctype="multipart/form-data">
  <div class="panel">
    <div class="panel-heading"><i class="icon-credit-card"></i> {l s='Pago' mod='josracheckout'}</div>
    <div class="form-group">
      <label class="control-label col-lg-4">{l s='Orden para' mod='josracheckout'}</label>
      <div class="col-lg-5">
        <select class="form-control" data-jco-pzone onchange="var o=this.options[this.selectedIndex];if(o&&o.getAttribute('data-url'))window.location.href=o.getAttribute('data-url');">
          {foreach from=$jco_zones item=z}
            <option value="{$z.id|intval}" data-url="{$z.url|escape:'html':'UTF-8'}" {if $z.id == $jco_pzone}selected{/if}>{$z.name|escape:'html':'UTF-8'}{if $z.id} (id {$z.id|intval} · {$z.countries|intval} {l s='países' mod='josracheckout'}, {$z.states|intval} {l s='provincias' mod='josracheckout'}){/if}{if $z.own} · {l s='orden propio' mod='josracheckout'}{/if}</option>
          {/foreach}
        </select>
        <p class="help-block">{l s='Cada zona puede tener su orden y su pago marcado al entrar. Las zonas sin orden propio usan el general. La zona sale de la dirección con la que se calculan los impuestos (la de factura, normalmente), con su provincia: Baleares o Canarias cuentan aunque el país sea España.' mod='josracheckout'}</p>
      </div>
    </div>
    {if $jco_pzone}
      {if $jco_pzone_own}
        <div class="alert alert-info">{l s='Esta zona tiene su propio orden.' mod='josracheckout'} <button type="submit" name="submitJco" value="pzone_reset" class="btn btn-default btn-sm" style="margin-left:8px">{l s='Usar el orden general' mod='josracheckout'}</button></div>
      {else}
        <div class="alert alert-info">{l s='Esta zona usa ahora el orden general. Si cambias aquí el orden o el pago marcado y guardas, pasa a tener el suyo.' mod='josracheckout'}</div>
      {/if}
    {/if}
    <p class="help-block">{l s='Arrastra para ordenar los módulos de pago. Si un módulo ofrece varias opciones (p. ej. tarjeta y Bizum), salen juntas en su orden.' mod='josracheckout'}</p>
    <input type="hidden" name="payment_order" class="jco-order" value="">
    <table class="table jco-sortable-table">
      <thead><tr><th class="fixed-width-xs"></th><th>{l s='Módulo' mod='josracheckout'}</th><th></th></tr></thead>
      <tbody>
        {foreach from=$jco_items item=it}
          <tr data-name="{$it.id|escape:'html':'UTF-8'}"><td class="jco-drag"><i class="icon-arrows"></i></td><td><strong>{$it.name|escape:'html':'UTF-8'}</strong> <code>{$it.module|escape:'html':'UTF-8'}</code></td><td>{if !$it.active}<span class="label label-default">{l s='desactivado' mod='josracheckout'}</span>{/if}</td></tr>
        {/foreach}
      </tbody>
    </table>
    <div class="form-group" style="margin-top:15px">
      <label class="control-label col-lg-4">{l s='Medio de pago marcado al entrar' mod='josracheckout'}</label>
      <div class="col-lg-5">
        <select name="PAYMENT_DEFAULT" class="form-control">
          <option value="" {if $jco_default == ''}selected{/if}>{l s='Ninguno (el cliente elige)' mod='josracheckout'}</option>
          <option value="__first" {if $jco_default == '__first'}selected{/if}>{l s='El primero de la lista (según el orden de arriba)' mod='josracheckout'}</option>
          {foreach from=$jco_items item=it}
            <option value="{$it.id|escape:'html':'UTF-8'}" {if $jco_default == $it.id}selected{/if}>{$it.name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
        <p class="help-block">{l s='Si ese módulo no se ofrece para el pedido (por importe, país...), se marca el primero. Si tiene varias opciones (tarjeta y Bizum), se marca la primera.' mod='josracheckout'}</p>
      </div>
    </div>
    <div class="form-group" style="margin-top:15px">
      <label class="control-label col-lg-4">{l s='Formas de pago visibles de entrada' mod='josracheckout'}</label>
      <div class="col-lg-5">
        <input type="number" name="PAYMENT_VISIBLE" min="0" max="20" step="1" class="form-control fixed-width-sm" value="{$jco_pay_visible|intval}">
        <p class="help-block">{l s='Las primeras según el orden se ven siempre; el resto queda en «Ver más formas de pago». Si solo sobraría una, se ven todas. 0: se ven todas. Vale para todas las zonas.' mod='josracheckout'}</p>
      </div>
    </div>
    <div class="form-group" style="margin-top:15px">
      <label class="control-label col-lg-4">{l s='Ocultar CaixaBank cuando no esté operativo' mod='josracheckout'}</label>
      <div class="col-lg-5">
        <span class="switch prestashop-switch fixed-width-lg">
          <input type="radio" name="CCF_AUTOHIDE" id="CCF_AUTOHIDE_on" value="1"{if $jco_ccf.on} checked="checked"{/if}>
          <label for="CCF_AUTOHIDE_on">{l s='Sí' mod='josracheckout'}</label>
          <input type="radio" name="CCF_AUTOHIDE" id="CCF_AUTOHIDE_off" value="0"{if !$jco_ccf.on} checked="checked"{/if}>
          <label for="CCF_AUTOHIDE_off">{l s='No' mod='josracheckout'}</label>
          <a class="slide-button btn"></a>
        </span>
        <p class="help-block">
          {if $jco_ccf.installed}
            {l s='CaixaBank no tiene horario fijo: a ratos su servicio no responde. Activado, mientras no esté operativo su forma de pago no se ofrece (si estaba marcada, el cliente elige otra). Lo detecta Josra Ficha de producto al pedir tarifas, o este checkout cada 15 minutos como mucho.' mod='josracheckout'}
            {if $jco_ccf.down}<br><strong>{l s='Ahora: NO operativo desde el' mod='josracheckout'} {$jco_ccf.since|escape:'html':'UTF-8'}.</strong>{else}<br>{l s='Ahora: operativo.' mod='josracheckout'}{/if}
          {else}
            {l s='El módulo caixabankconsumerfinance no está instalado: esta opción no hace nada.' mod='josracheckout'}
          {/if}
        </p>
      </div>
    </div>
    {if $jco_paypal_ctx}
      <div class="alert alert-warning">{l s='PayPal está en modo «En contexto» (ventana emergente). Ese modo necesita el JavaScript de PayPal del checkout normal y en esta página no funciona: en PayPal > Configurar el módulo, pon «Proceso de pago de PayPal» en «Redirección» y guarda.' mod='josracheckout'}</div>
    {/if}
    <h4 style="margin-top:25px"><i class="icon-picture"></i> {l s='Logos de los métodos de pago' mod='josracheckout'}</h4>
    {if $jco_pay_options}
      <p class="help-block">{l s='Sube un logo para las opciones que no traen o cuyo logo no te gusta (png, jpg, gif o webp, recomendado unos 180 x 52 px con fondo transparente). «Usar siempre» lo pone aunque el módulo traiga el suyo. Cada opción sale aquí después de haberse ofrecido una vez en el checkout.' mod='josracheckout'}</p>
      <table class="table">
        <thead><tr><th>{l s='Módulo' mod='josracheckout'}</th><th>{l s='Opción' mod='josracheckout'}</th><th>{l s='Logo propio' mod='josracheckout'}</th><th>{l s='Subir' mod='josracheckout'}</th><th class="text-center">{l s='Usar siempre' mod='josracheckout'}</th><th class="text-center">{l s='Quitar' mod='josracheckout'}</th></tr></thead>
        <tbody>
          {foreach from=$jco_pay_options item=po}
            <tr>
              <td>{$po.module|escape:'html':'UTF-8'}</td>
              <td><strong>{$po.label|escape:'html':'UTF-8'}</strong></td>
              <td>{if $po.logo}<img src="{$po.logo|escape:'html':'UTF-8'}" alt="" style="max-height:30px;max-width:110px;background:#f4f4f4;padding:3px;border-radius:4px">{else}<span class="text-muted">—</span>{/if}</td>
              <td><input type="file" name="logo[{$po.key|escape:'html':'UTF-8'}]" accept="image/png,image/jpeg,image/gif,image/webp"></td>
              <td class="text-center"><input type="checkbox" name="logo_force[{$po.key|escape:'html':'UTF-8'}]" value="1" {if $po.force}checked="checked"{/if}></td>
              <td class="text-center">{if $po.logo}<input type="checkbox" name="logo_del[{$po.key|escape:'html':'UTF-8'}]" value="1">{/if}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <div class="alert alert-info">{l s='Abre una vez el checkout con algo en el carrito: aquí saldrán las opciones de pago de tu tienda para ponerles logo.' mod='josracheckout'}</div>
    {/if}
    <div class="panel-footer"><button type="submit" name="submitJco" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Guardar' mod='josracheckout'}</button></div>
  </div>
</form>
