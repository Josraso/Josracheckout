# Changelog

## 1.12.2 — 2026-12-21
- Arreglado: en Configurar > Pago, al elegir una zona en «Orden para» a veces no pasaba nada. El navegador seguía usando el archivo JavaScript de la versión anterior. Ahora el cambio de zona no depende de ese archivo y los archivos de la configuración se cargan con la versión del módulo, así que se renuevan solos al actualizar.
- En el desplegable de zonas sale el id y cuántos países y provincias activos tiene cada una, para distinguir zonas con el mismo nombre.

## 1.12.1 — 2026-12-21
- Arreglado: a veces salía «No se ha podido completar el pedido» al pulsar «Pagar». Era el antispam: tiene un campo oculto que solo rellenan los robots, se llamaba «website», y el autocompletado de algunos navegadores (sobre todo en el móvil) lo rellenaba con una web guardada. Ahora tiene un nombre que los navegadores y gestores de contraseñas no tocan.
- Si aun así salta, el mensaje explica el motivo y queda anotado en Parámetros avanzados > Registros con lo que había escrito.

## 1.12.0 — 2026-12-21
- Nuevo (Configurar > Pago): **orden de los pagos por zona**. Con «Orden para» eliges una zona (península, Baleares, Canarias, Europa…) y le pones su propio orden y su pago marcado al entrar. Las zonas sin orden propio siguen el general, y «Usar el orden general» quita el de una zona. En el desplegable se ve qué zonas tienen orden propio.
- La zona sale de la misma dirección con la que se filtran los pagos (la de impuestos, normalmente la de factura), con su provincia: Baleares o Canarias cuentan aunque el país sea España. Al cambiar de dirección en el checkout, el orden y el pago marcado cambian solos.
- Nuevo: **«Formas de pago visibles de entrada»**. Se ven las primeras según el orden y el resto queda en «Ver más formas de pago (N)». Si solo sobraría una, se ven todas, y si la forma de pago marcada está entre las plegadas, se despliegan solas. Con 0 (lo que viene) se ven todas, como hasta ahora.

## 1.11.3 — 2026-12-21
- Las formas de pago se filtran por el país de la dirección de impuestos de la tienda (normalmente la de factura), como en el checkout de PrestaShop. Antes se usaba siempre la de entrega: un cliente con factura en España y entrega en Alemania veía los pagos permitidos para Alemania.

## 1.11.2 — 2026-12-11
- Arreglado: en «Crear cuenta», en algunas tiendas salía «Error de conexión» aunque la cuenta sí se creaba. Pasaba cuando otro módulo escribía algo, redirigía o fallaba justo al crear el cliente. Ahora, si la cuenta está creada, el cliente sigue adelante (a completar la dirección si faltaba, o adonde iba), y lo que hizo el otro módulo queda en Parámetros avanzados > Registros con su nombre y archivo.
- Lo mismo en las direcciones de «Mi cuenta».

## 1.11.1 — 2026-12-10
- Arreglado: la configuración daba error al abrirse («Cannot assign an empty string to a string offset») por los textos del transporte.

## 1.11.0 — 2026-12-10
- El transporte se puede ocultar por separado para clientes sin sesión y con sesión, cada uno con su texto (por idioma; vacío: «A determinar según destino»). Sale en la ventana de producto añadido, el carrito desplegable y la página del carrito, con cualquier importe, no solo cuando sale «Gratis». El total y los impuestos se muestran sin transporte. En el checkout se ve el precio real.
- Sustituye a la opción «A calcular según destino» de la 1.10.0: si la tenías activada, pasa a «Ocultar el transporte sin iniciar sesión».
- Explicaciones de la configuración más cortas.

## 1.10.0 — 2026-12-10
- Nuevo (Configurar > General): **«A calcular según destino» en el transporte**. Mientras el carrito no tiene dirección de entrega, el transporte ya no sale como «Gratis» por haber un transportista gratuito en el país por defecto: sale «A calcular según destino» en la ventana de producto añadido, el carrito desplegable, la página del carrito y el checkout. Con dirección sale el precio real, y con un cupón de envío gratis sigue saliendo «Gratis». Hace lo mismo que ekpshippinglabel, que ya se puede desinstalar, y también funciona en PrestaShop 8 y 9.
- Nuevo (Configurar > General): **Saltar la página del carrito**. Ir al carrito lleva directamente a la compra en un paso, y en el carrito desplegable desaparece el botón «Carrito» y queda solo el de tramitar pedido. Con el carrito vacío se sigue viendo la página del carrito. En el checkout se quita el enlace «editar carrito», porque las cantidades se cambian allí mismo.
- Las dos opciones vienen apagadas.

## 1.9.1 — 2026-12-07
- PayPal (módulo oficial) ya sale como forma de pago. PayPal no ofrece nada hasta que el cliente existe, y en este checkout el cliente se crea al pulsar «Pagar»: ahora sale «Pagar con PayPal» desde el principio y, al pagar, se cambia sola por la opción de verdad de PayPal. Solo sale si PayPal está permitido para la moneda, el país, el grupo y el transportista en Pago > Preferencias.
- PayPal tiene que estar en modo «Redirección». En «En contexto» (ventana emergente) no funciona fuera del checkout normal; la pestaña Pago lo avisa.
- Al pagar se comprueba que la forma de pago elegida sigue disponible: si ha desaparecido, se avisa y no se paga con otra.
- Al repintar los pagos (cambio de dirección, transporte…) se vuelve a marcar la misma opción aunque cambie la lista.
- La tabla de logos explica que cada opción aparece después de ofrecerse una vez en el checkout.

## 1.9.0 — 2026-11-29
- Nuevo: peso en «Tu pedido». En Configurar > General hay dos interruptores, «Peso en cada producto» y «Peso total del pedido», que se pueden activar por separado, los dos o ninguno (vienen apagados).
- Peso en cada producto: debajo del nombre sale el peso de la línea y, si lleva más de una unidad, el de cada una («Peso: 3 kg (1,5 kg/ud.)»). Cuenta el peso de la combinación. Los productos sin peso no muestran nada.
- Peso total: una línea «Peso total» encima del total, la misma suma que usa PrestaShop para calcular el transporte. Se actualiza sola al cambiar cantidades o regalos.

## 1.8.0 — 2026-11-25
- Clientes que ya tienen direcciones guardadas: al editar una («Editar») o al añadir otra («+ Nueva dirección») sale el botón «Guardar cambios» / «Guardar dirección». La guarda ya en su cuenta, la deja elegida para este pedido y recalcula transporte, pagos y totales, sin esperar al botón de pago. Si algo falta o está mal, se marca el campo como al pagar.
- Si la dirección editada ya tiene pedidos, se guarda como copia (como hace PrestaShop) y los pedidos antiguos no cambian.
- En el móvil el botón va a todo el ancho, y al guardar la pantalla vuelve a la dirección con el aviso «Dirección guardada en tu cuenta».
- Si el cliente no pulsa «Guardar» y paga, se guarda al pagar como hasta ahora. La primera compra y los invitados siguen igual.

## 1.7.0 — 2026-11-24
- Regalos: el checkout ya no da a elegir regalos con reglas de carrito. Los regalos a elegir por tramos se configuran en «Producto de regalo automático» (josra_giftproduct 2.1.0) y el checkout los muestra en el resumen: se eligen ahí, con su combinación, y el transporte y los totales se recalculan solos.
- Fuera la pestaña «Regalos». Si quedaban reglas de carrito de regalo activas que usaba el checkout, la configuración las lista para que las desactives (las que no tienen código PrestaShop las aplicaría solas a todos los carritos).
- Deshecho el cambio de la 1.6.1: las provincias que se crean desde «Códigos postales» vuelven a llevar el código con el país delante, como en la 1.6.0 (FR-75, IT-AG…).

## 1.6.1 — 2026-11-24
- Las provincias que se crean desde «Códigos postales» llevan el código como las de PrestaShop (AG, 75, 2A…), sin el país delante. Ese código es el que MBE manda en cada presupuesto de envío.

## 1.6.0 — 2026-11-24
- Nuevo: al escribir el código postal se rellenan la provincia y la población. Si al código postal le corresponden varias poblaciones, sale la lista para elegir. La población se puede escribir siempre a mano. Funciona en el checkout, en «Crear cuenta» y en las direcciones de «Mi cuenta» del módulo.
- Nuevo: no deja guardar una dirección cuya provincia no es la de su código postal y dice cuál es («El código postal 07860 es de Baleares, Isla de Formentera…»). Vale también para el checkout y «Mi cuenta» de PrestaShop.
- España va con reglas propias, sin descargar nada: la provincia sale del código postal, y en Baleares y Canarias, la isla.
- Nueva pestaña «Códigos postales». Para cada país muestra los pedidos, cómo tiene las provincias, su zona y su listado. Desde ahí se puede:
  - descargar el listado de códigos postales del país (GeoNames, gratuito);
  - revisar con qué provincia de la tienda va cada región;
  - crear las provincias que faltan con la zona que elijas;
  - activarlas en el país;
  - poner la provincia, por su código postal, a las direcciones antiguas que no la tienen.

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
