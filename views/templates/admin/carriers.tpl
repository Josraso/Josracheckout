{**
 * Josra Checkout - orden de los transportistas
 *}
<form method="post" action="{$jco_action|escape:'html':'UTF-8'}" class="form-horizontal">
  <div class="panel">
    <div class="panel-heading"><i class="icon-truck"></i> {l s='Transporte' mod='josracheckout'}</div>
    <p class="help-block">{l s='Arrastra para ordenar cómo se muestran en el checkout. Los nuevos salen al final.' mod='josracheckout'}</p>
    <input type="hidden" name="carrier_order" class="jco-order" value="">
    <table class="table jco-sortable-table">
      <thead><tr><th class="fixed-width-xs"></th><th>{l s='Transportista' mod='josracheckout'}</th><th>{l s='Plazo' mod='josracheckout'}</th><th>{l s='Módulo' mod='josracheckout'}</th></tr></thead>
      <tbody>
        {foreach from=$jco_items item=it}
          <tr data-name="{$it.id|intval}"><td class="jco-drag"><i class="icon-arrows"></i></td><td><strong>{$it.name|escape:'html':'UTF-8'}</strong></td><td>{$it.delay|escape:'html':'UTF-8'}</td><td>{if $it.module}<code>{$it.module|escape:'html':'UTF-8'}</code>{/if}</td></tr>
        {/foreach}
      </tbody>
    </table>
    <div class="form-group" style="margin-top:15px">
      <label class="control-label col-lg-4">{l s='Transportistas que no llegan a la zona del cliente' mod='josracheckout'}</label>
      <div class="col-lg-5">
        <select name="UNAVAILABLE" class="form-control">
          <option value="show" {if $jco_unavailable == 'show'}selected{/if}>{l s='Mostrar en gris: «No disponible para tu zona»' mod='josracheckout'}</option>
          <option value="hide" {if $jco_unavailable == 'hide'}selected{/if}>{l s='Ocultar' mod='josracheckout'}</option>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="control-label col-lg-4">{l s='Transportista marcado al entrar' mod='josracheckout'}</label>
      <div class="col-lg-5">
        <select name="CARRIER_DEFAULT" class="form-control">
          <option value="ps" {if $jco_default == 'ps'}selected{/if}>{l s='El de PrestaShop (transportista predeterminado de la tienda)' mod='josracheckout'}</option>
          <option value="first" {if $jco_default == 'first'}selected{/if}>{l s='El primero de la lista (según el orden de arriba)' mod='josracheckout'}</option>
          <option value="cheapest" {if $jco_default == 'cheapest'}selected{/if}>{l s='El más barato' mod='josracheckout'}</option>
          {foreach from=$jco_items item=it}
            <option value="{$it.id|intval}" {if $jco_default == $it.id}selected{/if}>{$it.name|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
        <p class="help-block">{l s='Si el elegido no llega a la zona del cliente, se marca el primero que sí llegue. Cuando el cliente elige otro, se respeta el suyo.' mod='josracheckout'}</p>
      </div>
    </div>
    <div class="panel-footer"><button type="submit" name="submitJco" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Guardar' mod='josracheckout'}</button></div>
  </div>
</form>
