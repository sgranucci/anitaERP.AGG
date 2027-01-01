# Auditor deuda vs ficha — delta conjunto clientes (AGG)

Bitácora del control diario `ventas:auditar-deuda-ficha-cliente`  
Empresas **1 Biyemas, 2 Kandiko, 3 Rebisco** · expresión **origen** · tabla `cliente_deuda_mayor_delta`

El número que se controla es el **delta conjunto** = delta clientes + delta anticipos (COA)  
(`mayor − deuda` por cuenta, en pesos, signo del mayor).

En AGG deudores y anticipos usan el mismo código **114020008 OTROS CREDITOS**.  
En Biyemas esa cuenta es id **148** (deuda y mayor juntos). En Kandiko y Rebisco el maestro de clientes apunta al id **148** (deuda) y el mayor vive en el id de la empresa (**1092** Kandiko, **2027** Rebisco). El conjunto suma las dos filas.

---

## Base vigente (aceptada)

Corte **30/12/2026** · compensación Easy Game (NDB) · **aceptada como base verdadera** para Biyemas, Kandiko y Rebisco.  
Ficha deuda vs ficha cuadrada en las tres (0 diferencias).  
A partir del 31/12 el auditor compara contra esta base. Si el conjunto no se mueve más de ±1,00, el mail queda en verde.  
El 31/12 el conjunto no se movió en las tres empresas. La reescritura de las NDB Easy Game de ese día (IVA a 211010001) no tocó cuentas de clientes. La base del 30/12 sigue vigente.

Misma compensación aceptada el mismo día en proveedores: `docs/compras/auditor-deuda-ficha-delta-conjunto-agg.md`.

| Empresa | Delta clientes | Delta anticipos | **Delta conjunto** |
|---|---:|---:|---:|
| Biyemas | −2.348.671,99 | 12.154.501,38 | **9.805.829,39** |
| Kandiko | 11.932.743,99 | −11.088.943,03 | **843.800,96** |
| Rebisco | 32.564.932,02 | −18.321.743,66 | **14.243.188,36** |

### Biyemas — cuentas al 30/12/2026

| Cuenta | Deuda | Mayor | Delta |
|---|---:|---:|---:|
| 114020001 CREDITOS POR VENTAS PUBLICIDAD | 0,00 | −688.671,99 | −688.671,99 |
| 114020006 ALQUILERES A DEVENGAR | 0,00 | −1.660.000,00 | −1.660.000,00 |
| 114020008 OTROS CREDITOS | −32.543.046,91 | −20.388.545,53 | 12.154.501,38 |

### Kandiko — cuentas al 30/12/2026

| Cuenta | Id | Deuda | Mayor | Delta |
|---|---:|---:|---:|---:|
| 114020008 OTROS CREDITOS | 148 | −11.932.743,99 | 0,00 | 11.932.743,99 |
| 114020008 OTROS CREDITOS | 1092 | 0,00 | −11.088.943,03 | −11.088.943,03 |

### Rebisco — cuentas al 30/12/2026

| Cuenta | Id | Deuda | Mayor | Delta |
|---|---:|---:|---:|---:|
| 114020008 OTROS CREDITOS | 148 | −32.564.932,02 | 0,00 | 32.564.932,02 |
| 114020008 OTROS CREDITOS | 2027 | 0,00 | −18.321.743,66 | −18.321.743,66 |

Snapshot 30/12 07:55. Ficha 0 en las tres.

---

## Base aceptada 30/12/2026 — Biyemas y Rebisco (compensación Easy Game)

Corte **30/12/2026** · **aceptada como base verdadera**.  
Mail 07:55: Biyemas y Rebisco **ALERTA** (delta **13.543.944,73**). Kandiko **OK**. Ficha cuadrada (0).  
El operador indicó que es la misma compensación de proveedores y pidió aceptar el nuevo delta. No se revierten asientos ni se ajusta la ficha.

| Empresa | Conjunto 29/12 | Conjunto 30/12 | Variación |
|---|---:|---:|---:|
| Biyemas | −3.738.115,34 | 9.805.829,39 | **+13.543.944,73** |
| Kandiko | 843.800,96 | 843.800,96 | 0,00 |
| Rebisco | 699.243,63 | 14.243.188,36 | **+13.543.944,73** |

Solo se movió **114020008**: subió la deuda abierta y el mayor de esa cuenta no cambió.

### Origen

`agodino` facturó el 29/12, después del corte 07:55, cuatro **NDB** de alquiler a **EASY GAME S.A.** (cliente 56) sobre las COM A-3-243/244/245/246. El total por empresa es **13.543.944,73**. La CC de clientes cargó esos totales y siguen abiertos.

| Empresa | Venta | OV | Asiento | Nro | Total CC |
|---|---|---:|---|---:|---:|
| Biyemas | NDB A-19-6 | 25 | 184475 | 373740 | 7.406.748,32 |
| Biyemas | NDB A-19-7 | 24 | 184477 | 373741 | 6.137.196,41 |
| Rebisco | NDB A-2-6 | 50 | 184534 | 241007 | 7.406.748,32 |
| Rebisco | NDB A-2-7 | 49 | 184535 | 241008 | 6.137.196,41 |

Al emitir, el Debe de **114020008** sí estaba. Después se reescribieron los cuatro asientos desde `/ventas/factura/{id}/asiento`: se sacó el Debe de clientes, se invirtió IVA y quedó Proveedores al Debe y Alquileres al Haber por el total. El auditor de proveedores se movió por el neto (**11.193.342,75** en 211010001).

### Lectura

- **No es descuadre de ficha.** Deuda y ficha en cero en las tres empresas.
- El salto de Biyemas y Rebisco es la compensación Easy Game aceptada por el operador.
- Se **aceptan** los conjuntos del **30/12/2026** como base. Snapshot ya grabado a las 07:55. A partir del **31/12** el auditor compara contra estos números.

**Base vigente:** Biyemas **9.805.829,39** · Kandiko **843.800,96** · Rebisco **14.243.188,36** (30/12/2026).

---

## Referencias

- Comando: `php artisan ventas:auditar-deuda-ficha-cliente`
- Support: `App\Support\Ventas\ClienteDeudaMayorDeltaSupport`
- Mail: `resources/views/mails/ventas/cliente_cuentacorriente_deuda_ficha_auditor.blade.php`
- Cron: diario ~07:55 (`ventas.deuda_ficha_auditor`)
- Bitácora proveedores (mismo día): `docs/compras/auditor-deuda-ficha-delta-conjunto-agg.md`
