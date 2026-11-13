# Changelog

## 1.5.1 — 2026-11-13
- Crear cuenta y direcciones de «Mi cuenta»: el formulario ocupa 7 de 12 columnas, centrado, en vez de todo el ancho. En tablet y móvil sigue a todo el ancho.

## 1.5.0 — 2026-11-13
- Nuevo: **Crear cuenta con tipo y dirección** (Configurar > Direcciones). La página «Crear cuenta» pide primero Particular / Autónomo / Empresa y, a la vez, los datos de la cuenta y la dirección de facturación, con los mismos campos y comprobaciones que el checkout (NIF/CIF, razón social, validardni, vatchecker, recargo de equivalencia…). La dirección es obligatoria para todos.
- Nuevo: **Direcciones de «Mi cuenta» con tipo**. Añadir y editar direcciones con el mismo selector; al editar, la dirección se abre con su tipo (empresa si tiene razón social, autónomo si tiene NIF-IVA). Borrar sigue siendo de PrestaShop.
- Las dos opciones vienen apagadas y funcionan aunque la compra en un paso esté desactivada. Con ?native=1 se puede abrir la página de PrestaShop.
- Antispam en el registro: campo trampa, tiempo mínimo y pmcaptcha (Turnstile) si lo tienes activo para el registro.
- Compatible con PrestaShop 1.7 (Crear cuenta de la página de identificación) y 8/9 (página de registro).

## 1.4.5
- El cartel de licencia con el botón sale desde la primera vez.

## 1.4.4
- La licencia la decide el panel del servidor de actualizaciones.

## 1.4.3
- Actualizador nuevo (mudanza del servidor y preparado para licencias, desactivadas).

## 1.4.2
- Comprobación de actualizaciones al abrir el gestor de módulos y aviso cada 6 horas.

## 1.4.1
- Clave propia en el servidor de actualizaciones, aviso de desinstalación y resultado de la actualización.

## 1.4.0
- Conectado al servidor de actualizaciones.

## 1.3.1
- Textos «sin impuestos» en transportes y total cuando el destino no paga impuestos.

## 1.3.0
- Ocultar CaixaBank cuando no esté operativo y arreglo del JS del tema.

## 1.2.9
- Seguro para que ningún pedido quede sin dirección de facturación.

## 1.2.8
- Impuestos del resumen siempre con las direcciones nuevas.

## 1.2.7
- El tipo de factura recalcula impuestos, desglose siempre cuadrado y diagnóstico.

## 1.2.6
- Impuestos bien refrescados al cambiar de dirección.

## 1.2.5
- Lo elegido se mantiene al recargar la página.

## 1.2.4
- La dirección de facturación elegida se aplica al carrito al momento.
