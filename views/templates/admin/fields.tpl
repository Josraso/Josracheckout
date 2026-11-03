{**
 * Josra Checkout - campos (ordenar arrastrando, activar, obligatorio, textos por idioma)
 *}
<form method="post" action="{$jco_action|escape:'html':'UTF-8'}" class="form-horizontal jco-fields-form">
  {foreach from=$jco_sections key=section item=title}
    <div class="panel">
      <div class="panel-heading"><i class="icon-list"></i> {$title|escape:'html':'UTF-8'}</div>
      <p class="help-block">
        {l s='Arrastra las filas para cambiar el orden. Los campos que PrestaShop exige siempre no se pueden desactivar ni hacer opcionales. Deja el texto vacío para usar el de PrestaShop.' mod='josracheckout'}
        {if $section == 'address'}{l s='«Fiscal» = solo sale en la factura de autónomo o empresa. Razón social, NIF/CIF y NIF-IVA los gestiona el tipo de factura (Direcciones).' mod='josracheckout'}{/if}
      </p>
      <input type="hidden" name="fields[{$section|escape:'html':'UTF-8'}][__order]" class="jco-order" value="">
      <table class="table jco-sortable-table" data-section="{$section|escape:'html':'UTF-8'}">
        <thead>
          <tr>
            <th class="fixed-width-xs"></th>
            <th>{l s='Campo' mod='josracheckout'}</th>
            <th class="text-center">{l s='Visible' mod='josracheckout'}</th>
            <th class="text-center">{l s='Obligatorio' mod='josracheckout'}</th>
            {if $section == 'address'}<th class="text-center">{l s='Fiscal' mod='josracheckout'}</th>{/if}
            <th>{l s='Texto' mod='josracheckout'}</th>
            <th>{l s='Ayuda' mod='josracheckout'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach from=$jco_fields[$section] key=name item=f}
            {assign var=core value=false}{if isset($jco_catalog[$section][$name].core) && $jco_catalog[$section][$name].core}{assign var=core value=true}{/if}
            <tr data-name="{$name|escape:'html':'UTF-8'}">
              <td class="jco-drag"><i class="icon-arrows"></i></td>
              <td>
                <strong>{if isset($jco_labels[$section][$name])}{$jco_labels[$section][$name]|escape:'html':'UTF-8'}{else}{$name|escape:'html':'UTF-8'}{/if}</strong>
                <br><code>{$name|escape:'html':'UTF-8'}</code>
                {if $core}<span class="label label-default">{l s='exigido por PrestaShop' mod='josracheckout'}</span>{/if}
                {if isset($jco_notes[$section][$name])}<p class="help-block">{$jco_notes[$section][$name]|escape:'html':'UTF-8'}</p>{/if}
              </td>
              <td class="text-center">
                <span class="switch prestashop-switch fixed-width-md{if $core} jco-locked{/if}">
                  <input type="radio" name="fields[{$section}][{$name}][active]" id="jco_{$section}_{$name}_active_on" value="1" {if $f.active || $core}checked="checked"{/if} {if $core}disabled{/if}>
                  <label for="jco_{$section}_{$name}_active_on">{l s='Sí' mod='josracheckout'}</label>
                  <input type="radio" name="fields[{$section}][{$name}][active]" id="jco_{$section}_{$name}_active_off" value="0" {if !$f.active && !$core}checked="checked"{/if} {if $core}disabled{/if}>
                  <label for="jco_{$section}_{$name}_active_off">{l s='No' mod='josracheckout'}</label>
                  <a class="slide-button btn"></a>
                </span>
              </td>
              <td class="text-center">
                <span class="switch prestashop-switch fixed-width-md{if $core} jco-locked{/if}">
                  <input type="radio" name="fields[{$section}][{$name}][required]" id="jco_{$section}_{$name}_req_on" value="1" {if $f.required || $core}checked="checked"{/if} {if $core}disabled{/if}>
                  <label for="jco_{$section}_{$name}_req_on">{l s='Sí' mod='josracheckout'}</label>
                  <input type="radio" name="fields[{$section}][{$name}][required]" id="jco_{$section}_{$name}_req_off" value="0" {if !$f.required && !$core}checked="checked"{/if} {if $core}disabled{/if}>
                  <label for="jco_{$section}_{$name}_req_off">{l s='No' mod='josracheckout'}</label>
                  <a class="slide-button btn"></a>
                </span>
              </td>
              {if $section == 'address'}
                <td class="text-center">
                  {if !$core}<input type="checkbox" name="fields[{$section}][{$name}][company]" value="1" {if $f.company}checked="checked"{/if}>{/if}
                </td>
              {/if}
              {foreach from=['label', 'help'] item=what}
                <td class="jco-lang-cell">
                  {foreach from=$jco_languages item=lang}
                    <div class="input-group jco-lang lang-{$lang.id_lang|intval}" {if $lang.id_lang != $jco_default_lang}style="display:none"{/if}>
                      <input type="text" class="form-control" name="fields[{$section}][{$name}][{$what}][{$lang.id_lang|intval}]"
                             value="{if isset($f[$what][$lang.id_lang])}{$f[$what][$lang.id_lang]|escape:'html':'UTF-8'}{/if}">
                      {if $jco_languages|count > 1}
                        <span class="input-group-btn">
                          <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" tabindex="-1">{$lang.iso_code|escape:'html':'UTF-8'} <i class="icon-caret-down"></i></button>
                          <ul class="dropdown-menu">
                            {foreach from=$jco_languages item=l2}<li><a href="#" class="jco-lang-switch" data-lang="{$l2.id_lang|intval}">{$l2.name|escape:'html':'UTF-8'}</a></li>{/foreach}
                          </ul>
                        </span>
                      {/if}
                    </div>
                  {/foreach}
                </td>
              {/foreach}
            </tr>
          {/foreach}
        </tbody>
      </table>
      <p class="help-block">{l s='Los campos que añaden otros módulos (RGPD, newsletter, recargo de equivalencia…) salen siempre, después de estos, tal como los define cada módulo.' mod='josracheckout'}</p>
      <div class="panel-footer">
        <button type="submit" name="submitJco" class="btn btn-default pull-right"><i class="process-icon-save"></i> {l s='Guardar' mod='josracheckout'}</button>
      </div>
    </div>
  {/foreach}
</form>
