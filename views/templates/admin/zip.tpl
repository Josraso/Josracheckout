{**
 * Josra Checkout - códigos postales: países (listado) y enlace de regiones con provincias (país)
 *}
{if $jco_zip_mode == 'list'}
<div class="panel">
  <div class="panel-heading"><i class="icon-globe"></i> {l s='Países' mod='josracheckout'}</div>
  <p class="help-block">
    {l s='España va con reglas propias: la provincia (y en Baleares y Canarias, la isla) sale de las dos o tres primeras cifras del código postal, sin descargar nada.' mod='josracheckout'}
    {l s='Para la población, y para la provincia en el resto de países, descarga el listado de códigos postales de cada país (se guarda en la tienda; no depende de ningún servicio al comprar).' mod='josracheckout'}
  </p>
  <table class="table">
    <thead>
      <tr>
        <th>{l s='País' mod='josracheckout'}</th>
        <th class="text-right">{l s='Pedidos' mod='josracheckout'}</th>
        <th>{l s='Provincias' mod='josracheckout'}</th>
        <th>{l s='Zona' mod='josracheckout'}</th>
        <th>{l s='Listado de códigos postales' mod='josracheckout'}</th>
        <th>{l s='Regiones enlazadas' mod='josracheckout'}</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      {foreach from=$jco_zip_countries item=c}
        <tr{if !$c.active} class="text-muted"{/if}>
          <td><a href="{$c.url|escape:'html':'UTF-8'}"><strong>{$c.name|escape:'html':'UTF-8'}</strong></a> <code>{$c.iso|escape:'html':'UTF-8'}</code>{if !$c.active} <span class="label label-default">{l s='desactivado' mod='josracheckout'}</span>{/if}</td>
          <td class="text-right">{$c.orders|intval}</td>
          <td>
            {if $c.contains_states}
              <span class="label label-success">{l s='activadas' mod='josracheckout'}</span> {$c.states_on|intval}
              {if !$c.states}<span class="label label-danger">{l s='¡ninguna creada!' mod='josracheckout'}</span>{/if}
            {elseif $c.states}
              <span class="label label-warning">{l s='creadas sin activar' mod='josracheckout'}</span> {$c.states|intval}
            {else}
              <span class="text-muted">{l s='sin provincias' mod='josracheckout'}</span>
            {/if}
          </td>
          <td>{$c.zone|escape:'html':'UTF-8'}</td>
          <td>
            {if $c.rows}{$c.rows|intval} <span class="text-muted">({$c.date|escape:'html':'UTF-8'})</span>
            {elseif $c.missing}<span class="text-muted">{l s='GeoNames no tiene listado de este país' mod='josracheckout'}</span>
            {else}<span class="text-muted">{l s='sin descargar' mod='josracheckout'}</span>{/if}
            {if $c.rules}<br><small class="text-muted">{l s='Provincia: reglas propias' mod='josracheckout'}</small>{/if}
          </td>
          <td>{if $c.linked}{$c.linked|intval}{else}<span class="text-muted">—</span>{/if}</td>
          <td class="text-right" style="white-space:nowrap">
            <form method="post" action="{$jco_action|escape:'html':'UTF-8'}" style="display:inline" onsubmit="this.querySelector('button').disabled=true;">
              <input type="hidden" name="zip_country" value="{$c.id|intval}">
              <input type="hidden" name="submitJcoZipDownload" value="1">
              {if !$c.missing}<button type="submit" class="btn btn-default btn-xs"><i class="icon-download"></i> {if $c.rows}{l s='Actualizar listado' mod='josracheckout'}{else}{l s='Descargar listado' mod='josracheckout'}{/if}</button>{/if}
            </form>
            <a class="btn btn-default btn-xs" href="{$c.url|escape:'html':'UTF-8'}"><i class="icon-cogs"></i> {l s='Provincias' mod='josracheckout'}</a>
          </td>
        </tr>
      {/foreach}
    </tbody>
  </table>
  <p class="help-block">{l s='Listados de códigos postales: GeoNames (www.geonames.org), licencia Creative Commons Attribution 4.0. En Reino Unido, Países Bajos, Canadá, Irlanda, Malta, Chile y Argentina el listado gratuito solo trae la primera parte del código postal: ahí se rellena por esa parte.' mod='josracheckout'}</p>
</div>
{else}
{assign var=c value=$jco_zip_c}
<div class="panel">
  <div class="panel-heading"><i class="icon-globe"></i> {$c.name|escape:'html':'UTF-8'} <code>{$c.iso|escape:'html':'UTF-8'}</code>
    <span class="panel-heading-action"><a class="btn btn-default btn-xs" href="{$jco_zip_back|escape:'html':'UTF-8'}"><i class="icon-arrow-left"></i> {l s='Volver a países' mod='josracheckout'}</a></span>
  </div>
  <div class="row">
    <div class="col-md-4">
      <h4>{l s='Provincias del país' mod='josracheckout'}</h4>
      <p>
        {if $c.contains_states}<span class="label label-success">{l s='Activadas' mod='josracheckout'}</span> {l s='La provincia es obligatoria en sus direcciones.' mod='josracheckout'}
        {else}<span class="label label-default">{l s='Sin activar' mod='josracheckout'}</span> {l s='Sus direcciones no piden provincia.' mod='josracheckout'}{/if}
      </p>
      <p>{l s='Provincias creadas:' mod='josracheckout'} <strong>{$jco_zip_n_states|intval}</strong> · {l s='Zona del país:' mod='josracheckout'} <strong>{$c.zone|escape:'html':'UTF-8'}</strong></p>
      <form method="post" action="{$jco_zip_action|escape:'html':'UTF-8'}"
            onsubmit="return confirm('{if $c.contains_states}{l s='¿Desactivar las provincias de este país? Sus direcciones dejarán de pedirla.' mod='josracheckout' js=1}{else}{l s='¿Activar las provincias? Desde ahora la provincia será obligatoria en todas las direcciones de este país (checkout, Mi cuenta y back-office).' mod='josracheckout' js=1}{/if}');">
        <input type="hidden" name="zip_country" value="{$c.id|intval}">
        <input type="hidden" name="contains_states" value="{if $c.contains_states}0{else}1{/if}">
        <button type="submit" name="submitJcoZipStates" class="btn btn-default">{if $c.contains_states}{l s='Desactivar provincias' mod='josracheckout'}{else}<i class="icon-check"></i> {l s='Activar provincias en el país' mod='josracheckout'}{/if}</button>
      </form>
    </div>
    <div class="col-md-4">
      <h4>{l s='Listado de códigos postales' mod='josracheckout'}</h4>
      {if $c.rows}
        <p>{$c.rows|intval} {l s='códigos postales con su población, descargado el' mod='josracheckout'} {$c.date|escape:'html':'UTF-8'}.</p>
      {elseif $c.missing}
        <p class="text-muted">{l s='GeoNames no tiene listado de este país: la población se escribe a mano.' mod='josracheckout'}{if !$c.rules} {l s='Tampoco se puede poner la provincia por el código postal.' mod='josracheckout'}{/if}</p>
      {else}
        <p class="text-muted">{l s='Sin descargar.' mod='josracheckout'}{if $c.rules} {l s='La provincia va igualmente por reglas; el listado sirve para la población.' mod='josracheckout'}{/if}</p>
      {/if}
      <form method="post" action="{$jco_zip_action|escape:'html':'UTF-8'}" style="display:inline" onsubmit="this.querySelector('button').disabled=true;">
        <input type="hidden" name="zip_country" value="{$c.id|intval}">
        <input type="hidden" name="submitJcoZipDownload" value="1">
        <button type="submit" class="btn btn-default"><i class="icon-download"></i> {if $c.rows}{l s='Actualizar listado' mod='josracheckout'}{else}{l s='Descargar listado' mod='josracheckout'}{/if}</button>
      </form>
      {if $c.rows}
        <form method="post" action="{$jco_zip_action|escape:'html':'UTF-8'}" style="display:inline" onsubmit="return confirm('{l s='¿Borrar el listado de este país?' mod='josracheckout' js=1}');">
          <input type="hidden" name="zip_country" value="{$c.id|intval}">
          <button type="submit" name="submitJcoZipDelete" class="btn btn-default"><i class="icon-trash"></i> {l s='Borrar' mod='josracheckout'}</button>
        </form>
      {/if}
    </div>
    <div class="col-md-4">
      <h4>{l s='Direcciones sin provincia' mod='josracheckout'}</h4>
      {if $jco_zip_addr.total}
        <p>{$jco_zip_addr.total|intval} {l s='direcciones de este país no tienen provincia.' mod='josracheckout'}
          {if $jco_zip_addr.fixable}{l s='A' mod='josracheckout'} <strong>{$jco_zip_addr.fixable|intval}</strong> {l s='se les puede poner por su código postal.' mod='josracheckout'}{else}{l s='Ninguna se puede completar todavía por su código postal (enlaza antes las regiones).' mod='josracheckout'}{/if}</p>
        {if $jco_zip_addr.fixable}
          <form method="post" action="{$jco_zip_action|escape:'html':'UTF-8'}" onsubmit="return confirm('{l s='Se pondrá la provincia a esas direcciones (solo a las que no tienen ninguna). ¿Seguir?' mod='josracheckout' js=1}');">
            <input type="hidden" name="zip_country" value="{$c.id|intval}">
            <button type="submit" name="submitJcoZipFill" class="btn btn-default"><i class="icon-magic"></i> {l s='Poner la provincia por el código postal' mod='josracheckout'}</button>
          </form>
        {/if}
      {else}
        <p class="text-muted">{l s='Todas tienen provincia.' mod='josracheckout'}</p>
      {/if}
    </div>
  </div>
</div>

{if $jco_zip_regions}
<form method="post" action="{$jco_zip_action|escape:'html':'UTF-8'}">
  <input type="hidden" name="zip_country" value="{$c.id|intval}">
  <div class="panel">
    <div class="panel-heading"><i class="icon-link"></i> {l s='Regiones del código postal y provincias de la tienda' mod='josracheckout'}
      <span class="badge">{$jco_zip_n_regions|intval}</span>
      {if $jco_zip_unlinked}<span class="label label-warning">{$jco_zip_unlinked|intval} {l s='sin enlazar' mod='josracheckout'}</span>{/if}
    </div>
    {if $c.level}
      <div class="form-inline" style="margin-bottom:12px">
        {l s='Qué hace de provincia:' mod='josracheckout'}
        <select name="zip_level" class="form-control">
          <option value="1"{if $c.level == 1} selected{/if}>{l s='Región (primer nivel)' mod='josracheckout'}{if isset($c.levels[1])} — {$c.levels[1]|intval}{/if}</option>
          <option value="2"{if $c.level == 2} selected{/if}>{l s='Provincia o departamento (segundo nivel)' mod='josracheckout'}{if isset($c.levels[2])} — {$c.levels[2]|intval}{/if}</option>
        </select>
        <button type="submit" name="submitJcoZipLevel" class="btn btn-default">{l s='Cambiar' mod='josracheckout'}</button>
      </div>
    {/if}
    <p class="help-block">{l s='Cada región del código postal tiene que apuntar a la provincia de la tienda que le corresponde: con eso se pone sola y se comprueba. Se enlazan solas por código o por nombre; revisa las que salgan sin enlazar.' mod='josracheckout'}</p>
    <table class="table">
      <thead><tr><th>{l s='Región' mod='josracheckout'}</th><th>{l s='Código' mod='josracheckout'}</th><th class="text-right">{l s='Códigos postales' mod='josracheckout'}</th><th>{l s='Provincia de la tienda' mod='josracheckout'}</th></tr></thead>
      <tbody>
        {foreach from=$jco_zip_regions item=r}
          <tr{if !$r.id_state} class="warning"{/if}>
            <td>{$r.name|escape:'html':'UTF-8'}</td>
            <td><code>{$r.code|escape:'html':'UTF-8'}</code></td>
            <td class="text-right">{if $r.zips}{$r.zips|intval}{else}<span class="text-muted">—</span>{/if}</td>
            <td>
              <select name="link[{$r.rkey|escape:'html':'UTF-8'}]" class="form-control">
                <option value="0">— {l s='sin enlazar' mod='josracheckout'} —</option>
                {foreach from=$jco_zip_states item=s}
                  <option value="{$s.id_state|intval}"{if $s.id_state == $r.id_state} selected{/if}>{$s.name|escape:'html':'UTF-8'}{if !$s.active} ({l s='desactivada' mod='josracheckout'}){/if}</option>
                {/foreach}
              </select>
            </td>
          </tr>
        {/foreach}
      </tbody>
    </table>
    {if $jco_zip_orphans}
      <p class="help-block">{l s='Provincias de la tienda que no tiene ninguna región:' mod='josracheckout'} {$jco_zip_orphans|escape:'html':'UTF-8'}</p>
    {/if}
    <div class="panel-footer">
      <button type="submit" name="submitJcoZipLinks" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Guardar enlaces' mod='josracheckout'}</button>
      <button type="submit" name="submitJcoZipAuto" class="btn btn-default"><i class="icon-magic"></i> {l s='Enlazar solas las que faltan' mod='josracheckout'}</button>
    </div>
  </div>
</form>

{if $jco_zip_unlinked && !$c.rules}
<form method="post" action="{$jco_zip_action|escape:'html':'UTF-8'}" class="form-inline"
      onsubmit="return confirm('{l s='Se crearán en la tienda las provincias de las regiones sin enlazar, con la zona elegida, y quedarán enlazadas. ¿Seguir?' mod='josracheckout' js=1}');">
  <input type="hidden" name="zip_country" value="{$c.id|intval}">
  <div class="panel">
    <div class="panel-heading"><i class="icon-plus"></i> {l s='Crear las provincias que faltan' mod='josracheckout'} <span class="badge">{$jco_zip_unlinked|intval}</span></div>
    <p>{l s='Se crean con el nombre de la región y la zona que elijas (la del país, salvo que quieras otra). Luego puedes cambiar la zona de cada una en Internacional > Provincias.' mod='josracheckout'}</p>
    <select name="zip_zone" class="form-control">
      {foreach from=$jco_zip_zones item=z}
        <option value="{$z.id_zone|intval}"{if $z.id_zone == $c.id_zone} selected{/if}>{$z.name|escape:'html':'UTF-8'}</option>
      {/foreach}
    </select>
    <button type="submit" name="submitJcoZipCreate" class="btn btn-primary"><i class="icon-plus"></i> {l s='Crear provincias' mod='josracheckout'} ({$jco_zip_unlinked|intval})</button>
    {if !$c.contains_states}<p class="help-block">{l s='Después, activa las provincias en el país (arriba) para que se pidan en las direcciones.' mod='josracheckout'}</p>{/if}
  </div>
</form>
{/if}
{elseif !$c.rules}
  <div class="alert alert-info">{l s='Descarga el listado de códigos postales para ver sus regiones y enlazarlas con las provincias de la tienda (o crearlas).' mod='josracheckout'}</div>
{/if}
{/if}
