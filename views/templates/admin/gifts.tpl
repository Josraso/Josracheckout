{**
 * Josra Checkout - regalos a elegir (reglas de carrito con producto de regalo)
 *}
<form method="post" action="{$jco_action|escape:'html':'UTF-8'}" class="form-horizontal">
  <div class="panel">
    <div class="panel-heading"><i class="icon-gift"></i> {l s='Regalos a elegir' mod='josracheckout'}</div>
    <div class="alert alert-info">
      <p>{l s='Cada regalo es una regla de carrito de PrestaShop con la acción «Regalar un producto» y las condiciones que quieras (importe mínimo, categoría, marca, cliente, fechas…).' mod='josracheckout'}</p>
      <p><strong>{l s='Ponle un código a la regla' mod='josracheckout'}</strong> {l s='(el que sea; el cliente no lo verá): sin código PrestaShop la aplica sola y no se podría elegir.' mod='josracheckout'}</p>
      <p><a href="{$jco_new_rule|escape:'html':'UTF-8'}" target="_blank" class="btn btn-default"><i class="icon-plus"></i> {l s='Nueva regla de carrito' mod='josracheckout'}</a></p>
    </div>
    {if $jco_rules|count}
      <table class="table">
        <thead><tr><th class="fixed-width-xs"></th><th>{l s='Regla' mod='josracheckout'}</th><th>{l s='Producto de regalo' mod='josracheckout'}</th><th>{l s='Código' mod='josracheckout'}</th><th>{l s='Compra mínima' mod='josracheckout'}</th><th></th></tr></thead>
        <tbody>
          {foreach from=$jco_rules item=r}
            <tr>
              <td><input type="checkbox" name="gift_rules[]" value="{$r.id_cart_rule|intval}" {if $r.selected}checked{/if}></td>
              <td><strong>{$r.name|escape:'html':'UTF-8'}</strong> {if !$r.active}<span class="label label-default">{l s='desactivada' mod='josracheckout'}</span>{/if}{if $r.expired}<span class="label label-warning">{l s='caducada' mod='josracheckout'}</span>{/if}</td>
              <td>{$r.product|escape:'html':'UTF-8'}</td>
              <td>{if $r.code}<code>{$r.code|escape:'html':'UTF-8'}</code>{else}<span class="label label-danger">{l s='sin código: se aplica sola' mod='josracheckout'}</span>{/if}</td>
              <td>{if $r.minimum_amount > 0}{$r.minimum_amount|floatval}{/if}</td>
              <td class="text-right"><a href="{$r.edit|escape:'html':'UTF-8'}" target="_blank" class="btn btn-default btn-xs"><i class="icon-pencil"></i></a></td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {else}
      <p class="alert alert-warning">{l s='No hay reglas de carrito con producto de regalo.' mod='josracheckout'}</p>
    {/if}
    <div class="form-group" style="margin-top:15px">
      <label class="control-label col-lg-4">{l s='Se puede elegir' mod='josracheckout'}</label>
      <div class="col-lg-5">
        <span class="switch prestashop-switch fixed-width-xxl">
          <input type="radio" name="GIFT_MULTI" id="GIFT_MULTI_on" value="1" {if $jco_multi}checked{/if}><label for="GIFT_MULTI_on">{l s='Varios' mod='josracheckout'}</label>
          <input type="radio" name="GIFT_MULTI" id="GIFT_MULTI_off" value="0" {if !$jco_multi}checked{/if}><label for="GIFT_MULTI_off">{l s='Solo uno' mod='josracheckout'}</label>
          <a class="slide-button btn"></a>
        </span>
        <p class="help-block">{l s='Con «Varios», el cliente puede quedarse con todos los regalos cuyas condiciones cumpla.' mod='josracheckout'}</p>
      </div>
    </div>
    <div class="panel-footer"><button type="submit" name="submitJco" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Guardar' mod='josracheckout'}</button></div>
  </div>
</form>
