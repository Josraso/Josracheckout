{**
 * Tipo de factura y direcciones
 * - el formulario «delivery» es siempre la entrega y «invoice» la facturación
 * - una sola dirección: «delivery» vale para las dos y lleva los datos fiscales
 * - autónomo o empresa con entrega en otro sitio: primero el domicilio fiscal («invoice») y luego la entrega
 *}
{assign var=a value=$jco.addresses}

{if count($a.types) > 1}
  <div class="jco-itype">
    <span class="jco-itype__label">{l s='¿A nombre de quién es la factura?' mod='josracheckout'}</span>
    <div class="jco-seg" role="radiogroup">
      {foreach from=$a.types item=t}
        <label class="jco-seg__opt">
          <input type="radio" name="jco[invoice_type]" value="{$t.id}" data-jco-itype {if $t.id == $a.type}checked{/if}>
          <span>{$t.name}</span>
        </label>
      {/foreach}
    </div>
    {if $a.type_note}<p class="jco-itype__note">{$a.type_note}</p>{/if}
  </div>
{else}
  <input type="hidden" name="jco[invoice_type]" value="{$a.type}">
{/if}

<div class="jco-addrs{if $a.main == 'invoice'} is-fiscal-first{/if}">

  <div class="jco-addrs__delivery">
    <h3 class="jco-h jco-h--sub">
      {if $a.invoice_other}
        {l s='Dirección de entrega' mod='josracheckout'}
      {elseif $a.biz}
        {l s='Domicilio fiscal y de entrega' mod='josracheckout'}
      {else}
        {l s='Dirección de entrega y facturación' mod='josracheckout'}
      {/if}
    </h3>
    {if $a.invoice_other}<p class="jco-sub">{l s='Dónde quieres recibir el pedido. Si es otra persona, cambia el nombre.' mod='josracheckout'}</p>{/if}

    {if $a.saved}
      <input type="hidden" name="jco[delivery_mode]" value="{$a.delivery_mode}" data-jco-mode="delivery">
      {include file='module:josracheckout/views/templates/front/partials/addr-picker.tpl' which='delivery' selected=$a.delivery_selected}
    {else}
      <input type="hidden" name="jco[delivery_mode]" value="new">
    {/if}

    <div class="jco-addr-form" data-jco-addr="delivery" {if $a.main == 'delivery'}data-jco-main{/if} {if $a.delivery_mode != 'new'}hidden{/if} {if $a.photon}data-jco-photon{/if}>
      <input type="hidden" name="jco[delivery_edit]" value="{$a.delivery_edit|intval}" data-jco-edit="delivery">
      {if $a.delivery_edit}
        <div class="jco-editbar">
          <span>{l s='Editando «%s»' sprintf=[$a.delivery_edit_alias] mod='josracheckout'}<small>{l s='Pulsa «Guardar cambios» para usarlos en este pedido.' mod='josracheckout'}</small></span>
          <button type="button" class="jco-chip" data-jco-edit-cancel="delivery" data-id="{$a.delivery_edit|intval}">{l s='Cancelar' mod='josracheckout'}</button>
        </div>
      {/if}
      {foreach from=$a.delivery_fields item=field}
        {include file='module:josracheckout/views/templates/front/partials/field.tpl' field=$field}
      {/foreach}
      {if $a.saved}
        <div class="jco-addr-save">
          <button type="button" class="jco-btn jco-addr-save__btn" data-jco-addr-save="delivery">{if $a.delivery_edit}{l s='Guardar cambios' mod='josracheckout'}{else}{l s='Guardar dirección' mod='josracheckout'}{/if}</button>
          {if $a.delivery_edit}<button type="button" class="jco-chip" data-jco-edit-cancel="delivery" data-id="{$a.delivery_edit|intval}">{l s='Cancelar' mod='josracheckout'}</button>{/if}
        </div>
      {/if}
    </div>
  </div>

  <div class="jco-switches">
    <label class="jco-switch">
      <input type="checkbox" name="jco[invoice_other]" value="1" data-jco-invoice-other {if $a.invoice_other}checked{/if}>
      <span class="jco-switch__ui"></span>
      {if $a.biz}
        <span>{l s='Entregar en otra dirección' mod='josracheckout'}<small>{l s='Si el pedido no va al domicilio fiscal (almacén, obra, otra persona…).' mod='josracheckout'}</small></span>
      {else}
        <span>{l s='Facturar a otra dirección' mod='josracheckout'}<small>{l s='Si la factura va a otro nombre o a otra dirección.' mod='josracheckout'}</small></span>
      {/if}
    </label>
  </div>

  <div class="jco-invoice jco-addrs__invoice" data-jco-invoice {if !$a.invoice_other}hidden{/if}>
    <h3 class="jco-h jco-h--sub">{if $a.biz}{l s='Domicilio fiscal' mod='josracheckout'}{else}{l s='Dirección de facturación' mod='josracheckout'}{/if}</h3>
    {if $a.biz}<p class="jco-sub">{l s='Los datos que saldrán en la factura.' mod='josracheckout'}</p>{/if}
    {if $a.saved}
      <input type="hidden" name="jco[invoice_mode]" value="{$a.invoice_mode}" data-jco-mode="invoice">
      {include file='module:josracheckout/views/templates/front/partials/addr-picker.tpl' which='invoice' selected=$a.invoice_selected}
    {else}
      <input type="hidden" name="jco[invoice_mode]" value="new">
    {/if}
    <div class="jco-addr-form" data-jco-addr="invoice" {if $a.main == 'invoice'}data-jco-main{/if} {if $a.saved && $a.invoice_mode != 'new'}hidden{/if} {if $a.photon}data-jco-photon{/if}>
      <input type="hidden" name="jco[invoice_edit]" value="{$a.invoice_edit|intval}" data-jco-edit="invoice">
      {if $a.invoice_edit}
        <div class="jco-editbar">
          <span>{l s='Editando «%s»' sprintf=[$a.invoice_edit_alias] mod='josracheckout'}<small>{l s='Pulsa «Guardar cambios» para usarlos en este pedido.' mod='josracheckout'}</small></span>
          <button type="button" class="jco-chip" data-jco-edit-cancel="invoice" data-id="{$a.invoice_edit|intval}">{l s='Cancelar' mod='josracheckout'}</button>
        </div>
      {/if}
      {foreach from=$a.invoice_fields item=field}
        {include file='module:josracheckout/views/templates/front/partials/field.tpl' field=$field}
      {/foreach}
      {if $a.saved}
        <div class="jco-addr-save">
          <button type="button" class="jco-btn jco-addr-save__btn" data-jco-addr-save="invoice">{if $a.invoice_edit}{l s='Guardar cambios' mod='josracheckout'}{else}{l s='Guardar dirección' mod='josracheckout'}{/if}</button>
          {if $a.invoice_edit}<button type="button" class="jco-chip" data-jco-edit-cancel="invoice" data-id="{$a.invoice_edit|intval}">{l s='Cancelar' mod='josracheckout'}</button>{/if}
        </div>
      {/if}
    </div>
  </div>

</div>

{if $a.saved}<script type="application/json" data-jco-addr-data>{$a.saved_json nofilter}</script>{/if}
