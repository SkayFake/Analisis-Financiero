# Cartera de incobrables y recibos de pago

## Actualización

```bash
git pull origin main
php artisan migrate
php artisan optimize:clear
```

No requiere nuevos paquetes ni conexión con Hacienda. La migración crea `cuentas_incobrables` e incorpora los créditos que ya estén en estado incobrable. Para esos registros antiguos se indica que no están disponibles la fecha, el responsable y el motivo originales, sin inventarlos. Se conserva su saldo y plan. La reversión de la migración se bloquea cuando hay registros para evitar perder historial.

## Operación

- En el detalle del crédito, **Trasladar a incobrables** exige un motivo de 10 a 2000 caracteres. Admite créditos vigentes o vencidos con deuda pendiente. Es una decisión manual del responsable autorizado, sin un umbral automático de mora ni una exigencia legal de días incorporada.
- En **Cuentas incobrables** (menú lateral y acceso desde Cobros) se consultan cuentas abiertas, reactivadas o todo el historial. Permite buscar por cliente, DUI, código o crédito. Los importes son una fotografía al traslado: capital y total pendiente del plan más mora registrada; si el historial no tiene cuotas suficientes, se conserva como mínimo el capital pendiente.
- Cada traslado guarda estado anterior, motivo, responsable, fecha y saldos. No borra deuda ni modifica cuotas, pagos o factura de origen. No contabiliza una provisión, castigo ni condonación.
- Para volver a registrar pagos se usa **Reactivar cobro**, con motivo obligatorio. Se retoma el mismo saldo y plan: vencido si tiene cuotas impagas con vencimiento anterior a hoy; vigente en otro caso. No se regeneran cuotas, intereses ni recargos al reactivar. La mora posterior sigue el cálculo existente del sistema.
- La reactivación cierra el registro conservando motivo, fecha y responsable. Un nuevo traslado genera otro registro. La clasificación automática del cliente conserva D mientras tenga otro crédito incobrable.
- Las operaciones usan transacción y bloqueo del crédito, cliente y cuotas. El estado se vuelve a comprobar dentro de la transacción; una solicitud repetida no duplica el traslado ni la reactivación. La base impide dos registros abiertos para el mismo crédito.

Permisos existentes: `incobrables.view` consulta la cartera y su historial; `incobrables.classify` traslada; `incobrables.reactivate` reactiva. Para consultar el detalle completo del crédito y sus comprobantes se requiere `creditos.view`. Superadministradores tienen acceso. Se reutilizan los permisos que ya define el seeder; no es necesario volver a ejecutar el seeder de roles en una instalación existente.

## Venta definitiva y encargo de cobranza

En **Cartera de cuentas incobrables → Registrar venta o encargo**, selecciona los créditos completos de una página. Una venta parcial de la cartera selecciona solo parte de las cuentas abiertas. Cada lote admite hasta 100 créditos y un comprador. Registra su identificación y la referencia del instrumento formalizado. Conserva el contrato, la constancia de notificación o aceptación cuando corresponda y los soportes contables y fiscales en el expediente asociado a esas referencias.

- **Encargo de cobranza.** El saldo y las cuotas siguen en la cartera abierta. Un encargo activo por crédito impide otro encargo, una venta o la reactivación del cobro interno hasta que se registre un cierre con motivo, fecha y usuario.
- **Venta definitiva.** Registra operaciones formalizadas que respalden la baja contable. El nominal se obtiene del mayor entre capital pendiente y saldo pendiente en el plan al último movimiento registrado. El sistema verifica la fecha de la operación y la conciliación del capital con los recibos. Las cuentas se marcan como cedidas y salen de los saldos abiertos y de la cobranza. Los pagos, las cuotas y la factura original se conservan como historial.
- **Asiento auxiliar.** Captura el precio y el saldo bruto y la reserva conciliados por crédito. El resultado es el precio menos el valor neto en libros (bruto menos reserva). Por ejemplo, un saldo bruto de USD 100, una reserva de USD 25 y un precio de USD 60 producen una pérdida de USD 15. El asiento debita 60 a bancos o a la cuenta por cobrar al comprador, 25 a la reserva y 15 a la pérdida. Acredita 100 a las cuentas cedidas. Con bruto cero para una cuenta ya castigada, el precio se registra como ganancia en el auxiliar. La elección de bancos o cuenta por cobrar se refiere a la contraprestación completa al registrar la venta. El asiento usa cuentas descriptivas para conciliar con el libro mayor y el catálogo contable externo. El auxiliar del cliente muestra la baja nominal como un movimiento distinto del recibo.
- **Ajuste fiscal.** Captura por separado el monto pendiente de reintegro que corresponda a deducciones efectivamente reclamadas por incobrables o por reservas, según el régimen aplicable del art. 31 LISR. Si el importe es positivo se exige su referencia fiscal. El importe se conserva como ajuste de renta gravada para la conciliación del período de transferencia. El resultado contable y el ajuste fiscal se muestran por separado. La emisión de comprobantes fiscales, el IVA, el ISR a pagar y las comunicaciones a terceros se gestionan fuera de este registro.
- **Auditoría y permisos.** Consulta y registro de cesiones requieren `incobrables.view` e `incobrables.ceder`. La migración asigna el nuevo permiso a los roles administrativos y de gerencia de cobranza previstos. El historial de cesiones conserva contraparte, responsables, fechas, referencias, saldos, mora, cuotas y estado previo, con protección de escritura en PostgreSQL. Toda la baja, clasificación, bitácora y asiento se confirman en la misma transacción.

Referencias de El Salvador y reconocimiento contable.

- [Ley de Impuesto sobre la Renta, art. 31](https://sitio.aduana.gob.sv/wp-content/uploads/download-manager-files/LEY-DE-IMPUESTO-SOBRE-LA-RENTA-ACTUALIZADA-CON-EL-D.-O.-N%C2%B0-79-T.-447-30-DE-ABRIL-DE-2025.pdf#page=34)
- [Código Tributario, art. 139](https://www.asamblea.gob.sv/sites/default/files/documents/decretos/9EE0FE0B-EB70-4943-9641-0242A2658A52.pdf#page=80)
- [Código Civil, arts. 672 y 1691–1693](https://www.mag.gob.sv/wp-content/uploads/2021/06/41codigo-civil.pdf#page=171)
- [Fundación IFRS, NIIF para las PYMES, material de apoyo de la sección 11](https://www.ifrs.org/content/dam/ifrs/supporting-implementation/smes/module-11.pdf#page=83)

## Comprobante por pago

En **Historial de Pagos → Imprimir recibo** se abre un PDF en otra pestaña. Desde el visor PDF del navegador puede imprimirse o guardarse. Funciona también después de liquidar un crédito o de trasladarlo a incobrables.

El recibo muestra número, fecha, cliente, crédito, factura de origen, forma de pago, referencia, responsable, capital, interés, mora, total y aplicación a cada cuota. El saldo es el capital guardado después de ese pago, aunque posteriormente se hayan registrado más abonos. Las observaciones se escapan como texto. La consulta no escribe ni concilia datos.

Si un pago histórico no tiene aplicaciones conciliadas, el PDF conserva sus importes e indica que falta ese detalle. Muestra la cuota original cuando existe y no inventa una asignación. No imprime los demás pagos ni permite acceder a un pago de otro crédito mediante una URL alterada.

Es un recibo interno del proyecto académico **sin autorización fiscal**. No genera una nueva factura de venta, no duplica el IVA ni transmite datos a Hacienda, incluso si se activa la integración DTE en el futuro.

## Validación

Pruebas de integración en PostgreSQL: traslado con abonos anteriores, estados y motivos inválidos, permisos separados, duplicados, reactivación, varios créditos del mismo cliente, historial de varios ciclos, incorporación de registros antiguos, búsqueda y filtros, clientes archivados, generación real de PDF, pago ajeno, reimpresión histórica y ausencia de llamadas externas. Se ejecutan junto con la suite existente.
