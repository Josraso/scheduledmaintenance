# Cambios

## 1.4.0 — 2026-12-28

Se arregla:
- La tienda ahora se reabre sola a la hora de fin aunque no haya tarea programada. Antes, en PrestaShop 1.7 y 8, se quedaba cerrada.
- Si abres la tienda a mano durante un mantenimiento, ya no se vuelve a cerrar con la siguiente visita.
- La tarea programada funciona en PrestaShop 9, que bloqueaba la dirección anterior. En PrestaShop 9 hay que cambiarla por la nueva, que sale en la configuración.
- Las IP permitidas se añaden a las que ya tenías en PrestaShop. Antes las sustituían.
- Al llegar la hora ya no se corta a medias un pedido o un pago que se esté enviando.
- El reloj y la cuenta atrás muestran la hora de la tienda, no la del ordenador.
- Se avisa si falta la hora de fin, si una hora ya ha pasado o si una IP no es válida.
- En multitienda, cada tienda guarda y aplica su propia programación.

Cambia:
- Configuración con el aspecto nativo de PrestaShop y sin cargar nada de webs externas.
- La barra del back-office avisa también mientras dura el mantenimiento y dice cuándo se reabre la tienda.
- Cada cierre y apertura automáticos quedan anotados en los registros de PrestaShop.
- Actualizaciones desde la propia tienda.

## 1.3.0

- Mantenimiento programado con fecha y hora de inicio y fin, IP permitidas y cuenta atrás.
