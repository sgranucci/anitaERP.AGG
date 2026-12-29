(function () {
    var cfg = window.conciliacionManual || {};
    var prefs = cfg.preferencias || {};
    var tolerancia = Number(cfg.tolerancia) || 0.05;
    var estado = { contables: [], banco: [], pares: [], hashes_contables: [], hashes_banco: [] };
    var mapHashesC = {};
    var mapHashesB = {};
    /** @type {Object.<string, boolean>} */
    var selC = {};
    /** @type {Object.<string, boolean>} */
    var selB = {};
    /**
     * Parejas armadas automáticamente al tildar (clic o Ctrl+clic): cada cheque con su contrapartida.
     * @type {Array<{c: string, b: string}>}
     */
    var parejas = [];
    var focoLado = 'c';
    var focoHash = null;
    var tipoChip = '';
    // Los pendientes de meses anteriores llegan al final de la lista: un tope chico los oculta sin avisar.
    var tope = 2000;
    var periodoCierre = { estado: 'sin_ejecucion' };
    /** @type {File[]} */
    var evidenciaPendiente = [];
    /** @type {Array<{id:number,nombre:string,etapa:string,usuario:?string,fecha:?string}>} */
    var evidencias = [];

    function token() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function overlay(mostrar, titulo) {
        var el = document.getElementById('conciliacion-manual-overlay');
        if (!el) return;
        if (titulo) {
            var t = document.getElementById('conciliacion-manual-titulo');
            if (t) t.textContent = titulo;
        }
        el.classList.toggle('d-none', !mostrar);
        el.style.display = mostrar ? 'flex' : '';
        el.setAttribute('aria-hidden', mostrar ? 'false' : 'true');
    }

    function dinero(n) {
        var v = Number(n) || 0;
        return v.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function escapar(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function texto(s) {
        return String(s || '').toLowerCase();
    }

    function parseImporteEscrito(raw) {
        var s = String(raw || '').trim().replace(/\s/g, '').replace(/\$/g, '');
        if (s === '') return null;
        var negativo = s.charAt(0) === '-';
        if (s.charAt(0) === '+' || s.charAt(0) === '-') s = s.slice(1);
        if (s === '') return null;
        var coma = s.lastIndexOf(',');
        var punto = s.lastIndexOf('.');
        if (coma !== -1 && punto !== -1) {
            s = coma > punto ? s.replace(/\./g, '').replace(',', '.') : s.replace(/,/g, '');
        } else if (coma !== -1) {
            s = s.replace(',', '.');
        } else if (punto !== -1) {
            var partes = s.split('.');
            var decimales = partes[partes.length - 1];
            if (partes.length > 2 || decimales.length === 3) {
                s = partes.join('');
            }
        }
        var n = Number(s);
        if (!Number.isFinite(n)) return null;
        return negativo ? -n : n;
    }

    function importeFiltro() {
        var n = parseImporteEscrito(document.getElementById('filtro-importe').value);
        return n === null ? null : Math.abs(n);
    }

    function fechaFiltro() {
        var el = document.getElementById('filtro-fecha');
        return el && el.value ? el.value : '';
    }

    function fechaMov(mov, lado) {
        if (lado === 'c') {
            var f = String(mov.fecha || '');
            if (/^\d{4}-\d{2}-\d{2}/.test(f)) return f.substring(0, 10);
            var fmt = String(mov.fecha_fmt || '');
            var m = fmt.match(/^(\d{2})\/(\d{2})\/(\d{2,4})$/);
            if (m) {
                var yy = m[3].length === 2 ? ('20' + m[3]) : m[3];
                return yy + '-' + m[2] + '-' + m[1];
            }
            return '';
        }
        return String(mov.process_date || '').substring(0, 10);
    }

    function difImporte(mov, imp) {
        return Math.abs(Math.abs(Number(mov.importe) || 0) - imp);
    }

    /** Egreso del mayor (−) solo cruza con débito del banco (−); ingreso con crédito. */
    function mismoSigno(a, b) {
        var ia = Number(a) || 0;
        var ib = Number(b) || 0;
        if (Math.abs(ia) <= tolerancia || Math.abs(ib) <= tolerancia) return true;
        return (ia > 0) === (ib > 0);
    }

    function difImporteFirmado(a, b) {
        return Math.abs((Number(a) || 0) - (Number(b) || 0));
    }

    function blobTipo(mov, lado) {
        if (lado === 'c') {
            var b = texto(mov.tipo_comp + ' ' + mov.descripcion + ' ' + mov.nro_asiento_fmt + ' ' + mov.nro);
            // El mayor graba "ANULA OPP/TRA" o "ANULA EGR|ING … Trf". En pantalla se busca como
            // ACP si anula un cheque y como AOP si anula una transferencia u otro pago sin cheque.
            if (esAnulacionCheque(mov)) {
                b += ' acp';
            } else if (mov.es_anulacion_caja || mov.es_anulacion_pago
                || /\banula\s+(opp|tra)\b/.test(b)
                || (/\banula\s+(egr|ing)\b/.test(b) && /trf|transf|transfer/.test(b))) {
                b += ' aop';
            }
            if (mov.ref_par_anulacion) b += ' ' + texto(mov.ref_par_anulacion);
            return b;
        }
        return texto(mov.code_description_ib + ' ' + mov.code_description_bank + ' ' + mov.voucher_number);
    }

    /** Conceptos típicos de gastos bancarios del extracto (no transferencias ni remuneraciones). */
    function esConceptoGastoBancario(mov) {
        var b = String((mov.code_description_ib || '') + ' ' + (mov.code_description_bank || '')).toUpperCase();
        if (/DBPAGREMU|PAGO REMUN|TRFDATANET|TRF\.DATA|DBAUPGSER|FACSERDAT|DBTARCRED/.test(b)) return false;
        if (esConceptoAcuerdo(mov)) return false;
        return /IVA 21%|IVA PERCEP|IVA BASICO|COM\.TEF|COM\.P\.PROV|COM\.CH\/COB|CO\.CH\.P\.CA|C\.MANT\.CTA|COMMANCTA|IMPUESTO AL DEBITO|IMPUESTO AL CREDITO|IMPDBCRTG|RRSIRCREB|IIBBSIRCRE|RET\.IN\.BRU|IIBB BS AS|PERIBCABA|DEB\.INTERN|DNTCOMITR|RGO\.CONTIG/.test(b);
    }

    /** Intereses / sellos / IVA 10,5% del acuerdo por giro. */
    function esConceptoAcuerdo(mov) {
        var b = String((mov.code_description_ib || '') + ' ' + (mov.code_description_bank || '')).toUpperCase();
        return /INT\.S\/ACUE|INT\.S\/DESC|SELL\.PROV|IVA\.10\.5|IVA 10\.5|10,5%/.test(b);
    }

    function modoLoteContable(mov) {
        var d = texto(mov.descripcion || '');
        if (/acuerdo|giro en descubierto|descubierto/.test(d)) return 'acuerdos';
        if (/gastos?\s+bancari|comisiones?\s+y\s+gtos|biyemas.*gastos|gastos.*macro|gastos.*gerli|gastos.*itau/.test(d)) return 'gastos';
        if (String(mov.tipo_comp || '').toUpperCase() === 'EGR' && /gasto|comision|comisión|iva|iibb|impuesto/.test(d)) return 'gastos';
        return '';
    }

    function mesDeFecha(f) {
        var s = String(f || '');
        if (/^\d{4}-\d{2}/.test(s)) return s.substring(0, 7);
        if (/^\d{8}$/.test(s)) return s.substring(0, 4) + '-' + s.substring(4, 6);
        return '';
    }

    /**
     * Arma el lote de extracto (gastos o acuerdos) cuya suma iguala el EGR seleccionado.
     * @return {object[]|null}
     */
    function buscarLotePorSuma(base, ladoBase) {
        if (ladoBase !== 'c') return null;
        var modo = modoLoteContable(base);
        if (!modo) return null;
        var mesBase = mesDeFecha(fechaMov(base, 'c')) || mesDeFecha(String(base.fecha || ''));
        var usados = mapHashesB;
        var lote = [];
        (estado.banco || []).forEach(function (m) {
            if (usados[m.hash]) return;
            var f = fechaMov(m, 'b');
            if (mesBase && mesDeFecha(f) !== mesBase) return;
            if (modo === 'gastos' && !esConceptoGastoBancario(m)) return;
            if (modo === 'acuerdos' && !esConceptoAcuerdo(m)) return;
            lote.push(m);
        });
        if (!lote.length) return null;
        var suma = lote.reduce(function (acc, m) { return acc + (Number(m.importe) || 0); }, 0);
        if (Math.abs(suma - (Number(base.importe) || 0)) > tolerancia) return null;
        return lote;
    }

    /** Tilda 1 contable + N banco (multi) sin conciliar; Enter confirma. */
    function aplicarLoteSugerido(base, lote) {
        limpiarSugeridos();
        selC = {};
        selB = {};
        parejas = [];
        selC[base.hash] = true;
        base._sugerido = true;
        lote.forEach(function (m) {
            selB[m.hash] = true;
            m._sugerido = true;
        });
        focoLado = 'b';
        focoHash = lote[0] ? lote[0].hash : null;
        pintar();
        document.getElementById('estado-cruce').textContent =
            'Lote listo: 1 contable / ' + lote.length + ' banco (' + dinero(sumaSel('b')) + '). Enter o Conciliar confirma · Esc limpia.';
    }

    function seleccionarVisibles(lado) {
        var lista = listaVisible(lado);
        if (!lista.length) return;
        var mapa = lado === 'c' ? selC : selB;
        lista.forEach(function (m) { mapa[m.hash] = true; });
        focoLado = lado;
        focoHash = lista[0].hash;
        limpiarSugeridos();
        pintar();
        document.getElementById('estado-cruce').textContent =
            'Seleccionados ' + lista.length + ' visibles del ' + (lado === 'c' ? 'ERP' : 'banco') + '. Enter concilia si la diferencia da 0.';
    }

    function pasaTipo(mov, lado) {
        if (!tipoChip) return true;
        var b = blobTipo(mov, lado);
        if (tipoChip === 'cheque') {
            return /\bch\b|cheque|chp|chd|ch dep|ch\/pag/.test(b) || texto(mov.tipo_comp || '').indexOf('ch') !== -1;
        }
        if (tipoChip === 'trf') {
            // Una OPP/OPA con "Ch: N" es un pago con cheque: va en Cheques, no en Transferencias.
            if (lado === 'c') {
                var chRef = refCheque(mov, 'c');
                if (chRef && !/^0+$/.test(chRef)) return false;
            }
            return /trf|transf|transfer/.test(b) || ['OPP', 'OPA', 'TRF'].indexOf(String(mov.tipo_comp || '').toUpperCase()) !== -1;
        }
        if (tipoChip === 'dep') {
            return /\bdep\b|idép|idep|acred|depósito|deposito/.test(b) || String(mov.tipo_comp || '').toUpperCase() === 'ING';
        }
        if (tipoChip === 'gasto') {
            return /deb|gasto|comision|comisión|sell|iva|int\.|manten|egr/.test(b)
                || String(mov.tipo_comp || '').toUpperCase() === 'EGR'
                || String(mov.debit_credit_type || '').toUpperCase() === 'D';
        }
        return true;
    }

    function rebuildHashMaps() {
        mapHashesC = {};
        mapHashesB = {};
        (estado.hashes_contables || []).forEach(function (h) { mapHashesC[h] = true; });
        (estado.hashes_banco || []).forEach(function (h) { mapHashesB[h] = true; });
        (estado.pares || []).forEach(function (p) {
            if (p.hash_contable) mapHashesC[p.hash_contable] = true;
            if (p.hash_banco) mapHashesB[p.hash_banco] = true;
        });
    }

    var chequesAopCache = null;

    /** "acp" = anulaciones de cheques; "aop" = anulaciones de transferencias y pagos sin cheque. */
    function esBusquedaAnulacion(q) {
        return q === 'aop' || q === 'acp';
    }

    var RE_ANULA = /\banula\s+(opp|tra|egr|ing)\b/i;

    function esAnulacion(mov) {
        if (mov && (mov.es_anulacion_caja || mov.es_anulacion_pago)) return true;
        var d = String(mov.descripcion || '');
        return RE_ANULA.test(d);
    }

    function esAnulacionCheque(mov) {
        if (!esAnulacion(mov) || refTransferenciaAnulada(mov)) return false;
        var ch = refCheque(mov, 'c');
        return !!ch && !/^0+$/.test(ch);
    }

    /** "ANULA TRA 4079 …" / "ANULA EGR|ING N Trf …" → 'traN'. Vacío si no es anulación de transferencia. */
    function refTransferenciaAnulada(mov) {
        var d = String(mov.descripcion || '');
        var m = d.match(/\banula\s+tra\s+0*(\d+)\b/i);
        if (m) return 'tra' + m[1];
        m = d.match(/\banula\s+(?:egr|ing)\s+0*(\d+)\b/i);
        if (m && /trf|transf|transfer/i.test(d)) return 'tra' + m[1];
        return '';
    }

    /** "ANULA OPP 126282 …" → 'op126282'. Vacío si no es anulación de orden de pago. */
    function refOrdenPagoAnulada(mov) {
        var d = String(mov.descripcion || '');
        var m = d.match(/\banula\s+op[pa]?\s+0*(\d+)\b/i);
        return m ? 'op' + m[1] : '';
    }

    /** "ANULA EGR 10317 comision" (sin Trf) → 'ie10317'. */
    function refEgresoIngresoAnulado(mov) {
        var d = String(mov.descripcion || '');
        if (/trf|transf|transfer/i.test(d)) return '';
        var m = d.match(/\banula\s+(?:egr|ing)\s+0*(\d+)\b/i);
        return m ? 'ie' + m[1] : '';
    }

    /** Referencia común: vínculo caja/pago (CM:/PP:), cheque, TRA, OPP o EGR/ING + su anulación. */
    function refAnulacion(mov) {
        var refPar = String(mov.ref_par_anulacion || '').trim();
        if (refPar && (/^CM:\d+$/i.test(refPar) || /^PP:\d+$/i.test(refPar))) {
            return refPar.toUpperCase();
        }
        var ch = refCheque(mov, 'c');
        if (ch && !/^0+$/.test(ch)) return ch;
        var anulada = refTransferenciaAnulada(mov);
        if (anulada) return anulada;
        var opAnula = refOrdenPagoAnulada(mov);
        if (opAnula) return opAnula;
        var ieAnula = refEgresoIngresoAnulado(mov);
        if (ieAnula) return ieAnula;
        var tipo = String(mov.tipo_comp || '').toUpperCase();
        var d = String(mov.descripcion || '');
        var esTra = tipo === 'TRA'
            || ((tipo === 'EGR' || tipo === 'ING') && /trf|transf|transfer/i.test(d));
        if (esTra && mov.nro) {
            return 'tra' + String(mov.nro).replace(/^0+/, '');
        }
        if ((tipo === 'OPP' || tipo === 'OPA' || tipo === 'OP') && !RE_ANULA.test(d)) {
            var mOp = d.match(/#\s*(\d{4,10})\b/);
            if (mOp) return 'op' + String(mOp[1]).replace(/^0+/, '');
            mOp = d.match(/\borden de pago\s+nro\.?\s*(\d{4,10})\b/i);
            if (mOp) return 'op' + String(mOp[1]).replace(/^0+/, '');
            // Mayor ERP: nro = anita_nro (OP). Cubre "Orden de pago BANCO…" sin "#N".
            if (mov.nro) {
                var nroOp = String(mov.nro).replace(/\D/g, '').replace(/^0+/, '');
                if (nroOp) return 'op' + nroOp;
            }
            var comp = String(mov.comprobante || '').replace(/\D/g, '');
            if (comp.length >= 6) {
                var cola = comp.slice(-8).replace(/^0+/, '');
                if (cola) return 'op' + cola;
            }
        }
        // EGR/ING común (comisión, gasto): mismo nro que cita "ANULA EGR|ING N".
        if ((tipo === 'EGR' || tipo === 'ING') && !RE_ANULA.test(d) && !/trf|transf|transfer/i.test(d) && mov.nro) {
            var nroIe = String(mov.nro).replace(/\D/g, '').replace(/^0+/, '');
            if (nroIe) return 'ie' + nroIe;
        }
        return '';
    }

    /** Referencias (cheque o TRA) que tienen una anulación en el tablero. Al buscar "acp" o "aop" se muestra también el original. */
    function chequesConAnulacion() {
        if (chequesAopCache) return chequesAopCache;
        var set = {};
        (estado.contables || []).forEach(function (m) {
            if (!esAnulacion(m)) return;
            var ref = refAnulacion(m);
            if (!ref) return;
            set[ref] = esAnulacionCheque(m) ? 'acp' : 'aop';
        });
        chequesAopCache = set;
        return set;
    }

    function esOriginalDeAnulacion(mov) {
        if (esAnulacion(mov)) return false;
        var ref = refAnulacion(mov);
        return !!(ref && chequesConAnulacion()[ref]);
    }

    /** Original de una anulación del tipo buscado: "acp" trae cheques, "aop" transferencias. */
    function esOriginalBuscado(mov, q) {
        return esBusquedaAnulacion(q) && esOriginalDeAnulacion(mov)
            && chequesConAnulacion()[refAnulacion(mov)] === q;
    }

    /** Anulación pendiente cuyo movimiento original (mismo cheque o TRA) ya está en un cruce. */
    function esAnulacionConOriginalConciliado(mov) {
        if (!mov || !esAnulacion(mov) || mapHashesC[mov.hash]) return false;
        var ref = refAnulacion(mov);
        if (!ref) return false;
        return (estado.contables || []).some(function (m) {
            return m.hash !== mov.hash && !esAnulacion(m) && refAnulacion(m) === ref && !!mapHashesC[m.hash];
        });
    }

    var cacheLegajosCanje = null;

    function legajoCanje(mov) {
        return String((mov && mov.canje_legajo) || '');
    }

    /** Legajos llamados por texto, importe o por el movimiento tildado. */
    function legajosCanjeLlamados() {
        var q = texto(document.getElementById('filtro-texto').value);
        var imp = importeFiltro();
        var foco = focoHash ? (focoLado + ':' + focoHash) : '';
        var clave = q + '|' + (imp === null ? '' : String(imp)) + '|' + foco;
        if (cacheLegajosCanje && cacheLegajosCanje.clave === clave) return cacheLegajosCanje.set;
        var set = {};
        function mirar(lista, lado) {
            (lista || []).forEach(function (m) {
                var leg = legajoCanje(m);
                if (!leg) return;
                if (focoHash && m.hash === focoHash && lado === focoLado) set[leg] = true;
                if (q && (blobTipo(m, lado).indexOf(q) !== -1 || leg.indexOf(q) !== -1)) set[leg] = true;
                if (imp !== null && difImporte(m, imp) <= 0.02) set[leg] = true;
            });
        }
        mirar(estado.contables, 'c');
        mirar(estado.banco, 'b');
        cacheLegajosCanje = { clave: clave, set: set };
        return set;
    }

    function enLegajoCanjeLlamado(mov) {
        var leg = legajoCanje(mov);
        return !!(leg && legajosCanjeLlamados()[leg]);
    }

    function pasa(mov, lado, ignorarConciliados) {
        var q = texto(document.getElementById('filtro-texto').value);
        var blob = blobTipo(mov, lado);
        var parejaAop = lado === 'c' && esOriginalBuscado(mov, q);
        var delLegajo = enLegajoCanjeLlamado(mov);
        if (q && blob.indexOf(q) === -1 && !parejaAop && !delLegajo) return false;
        var fFiltro = fechaFiltro();
        // Si el texto encuentra el movimiento (número de cheque, ANULA, ACP, AOP) o es el cheque
        // original de esa anulación, se muestra aunque caiga en otro día.
        // Un importe escrito busca en todo el mes (como Interbanking): la fecha elegida no lo esconde.
        // OP canjeada / canje: el legajo entero (pago, canje y banco) también ignora la fecha.
        var importeManda = importeFiltro() !== null;
        var textoManda = (q !== '' && lado === 'c' && blob.indexOf(q) !== -1) || parejaAop || importeManda || delLegajo;
        if (fFiltro && !textoManda) {
            var fMov = fechaMov(mov, lado);
            // Con "Incluir anteriores": ambos lados muestran el día elegido y los pendientes de días previos
            // (ERP: asientos, cheques; banco: extracto sin conciliar). Solo se corta lo posterior al día.
            if (document.getElementById('incluir-anteriores').checked) {
                if (fMov && fMov > fFiltro) return false;
            } else if (fMov !== fFiltro) {
                return false;
            }
        }
        if (!delLegajo && !pasaTipo(mov, lado)) return false;
        // Buscando "acp", "aop" o "anula" se trae el conjunto completo (anulación + original), conciliado o no:
        // la marca "ya conciliado" avisa cuál está en un cruce.
        // El legajo de un canje también se muestra completo, aunque una pata ya esté conciliada.
        var buscaAnulacion = lado === 'c' && (esBusquedaAnulacion(q) || /\banula\b/.test(q))
            && (esAnulacion(mov) || esOriginalDeAnulacion(mov));
        if (!ignorarConciliados && !parejaAop && !buscaAnulacion && !delLegajo && document.getElementById('solo-pendientes').checked) {
            var usados = lado === 'c' ? mapHashesC : mapHashesB;
            if (usados[mov.hash]) return false;
        }
        return true;
    }

    function porImporte(lista, imp) {
        if (imp === null) return lista;
        var exactos = lista.filter(function (m) { return difImporte(m, imp) <= 0.02; });
        if (exactos.length) return exactos;
        var margen = Math.min(100, Math.max(1, imp * 0.0002));
        return lista.filter(function (m) { return difImporte(m, imp) <= margen; })
            .sort(function (a, b) { return difImporte(a, imp) - difImporte(b, imp); });
    }

    function listaVisible(lado) {
        var fuente = lado === 'c' ? estado.contables : estado.banco;
        var mapa = lado === 'c' ? selC : selB;
        var imp = importeFiltro();
        var lista = porImporte(fuente.filter(function (m) { return pasa(m, lado); }), imp);
        // Seleccionados / sugeridos arriba y visibles aunque el filtro de importe los oculte.
        var pinned = [];
        var rest = [];
        var enLista = {};
        lista.forEach(function (m) {
            enLista[m.hash] = true;
            if (mapa[m.hash] || m._sugerido) pinned.push(m);
            else rest.push(m);
        });
        Object.keys(mapa).forEach(function (h) {
            if (!mapa[h] || enLista[h]) return;
            var m = buscar(fuente, h);
            // El importe no lo esconde; el texto sí. Si no, queda tildado un cheque que ya no se está buscando.
            if (m && pasa(m, lado)) {
                m._sugerido = true;
                pinned.unshift(m);
            }
        });
        var salida = pinned.concat(rest);
        if (lado === 'c' && esBusquedaAnulacion(texto(document.getElementById('filtro-texto').value))) {
            salida = salida.slice().sort(function (a, b) {
                var ra = refAnulacion(a) || '\uffff';
                var rb = refAnulacion(b) || '\uffff';
                if (ra !== rb) return ra < rb ? -1 : 1;
                var aa = esAnulacion(a) ? 1 : 0;
                var bb = esAnulacion(b) ? 1 : 0;
                return aa - bb;
            });
        }
        return salida;
    }

    function buscar(lista, hash) {
        for (var i = 0; i < lista.length; i++) {
            if (lista[i].hash === hash) return lista[i];
        }
        return null;
    }

    function seleccionados(lado) {
        var mapa = lado === 'c' ? selC : selB;
        var fuente = lado === 'c' ? estado.contables : estado.banco;
        var out = [];
        Object.keys(mapa).forEach(function (h) {
            if (!mapa[h]) return;
            var m = buscar(fuente, h);
            if (m) out.push(m);
        });
        return out;
    }

    function sumaSel(lado) {
        return seleccionados(lado).reduce(function (acc, m) {
            return acc + (Number(m.importe) || 0);
        }, 0);
    }

    function countSel(mapa) {
        var n = 0;
        Object.keys(mapa).forEach(function (k) { if (mapa[k]) n++; });
        return n;
    }

    function limpiarSugeridos() {
        estado.contables.forEach(function (m) { m._sugerido = false; });
        estado.banco.forEach(function (m) { m._sugerido = false; });
    }

    function digitosRef(s) {
        return String(s == null ? '' : s).replace(/\D+/g, '');
    }

    function refCheque(mov, lado) {
        if (lado === 'b') {
            return digitosRef(mov.voucher_number);
        }
        // Vigente post-canje (OPP viejo → número del cheque nuevo en extracto).
        var vig = digitosRef(mov.cheque_vigente);
        if (vig && !/^0*$/.test(vig)) return vig;
        var ref = digitosRef(mov.cheque_ref);
        if (ref && !/^0*$/.test(ref)) return ref;
        var d = String(mov.descripcion || '');
        var m = d.match(/\bCh:\s*(\d{5,12})\b/i);
        if (m) return digitosRef(m[1]);
        // Canje: "ch. propio N° 82048538" / "ch. terceros N° …"
        m = d.match(/\bch\.\s*(?:propio|terceros)\s*N[°ºo]?\s*(\d{5,12})\b/i);
        return m ? digitosRef(m[1]) : '';
    }

    /** Misma ref o canje (canje_alias: viejo → nuevo). */
    function refsChequeEquivalentes(a, b) {
        if (!a || !b || /^0*$/.test(a) || /^0*$/.test(b)) return false;
        if (a === b) return true;
        var map = estado.canje_alias || {};
        return map[a] === b || map[b] === a;
    }

    function marcarSugeridosDesdeBase() {
        limpiarSugeridos();
        var basesC = seleccionados('c');
        var basesB = seleccionados('b');
        var base = null;
        var otra = null;
        var usados = null;
        var ladoOtra = null;
        if (basesC.length === 1 && basesB.length === 0) {
            base = basesC[0];
            otra = estado.banco;
            usados = mapHashesB;
            ladoOtra = 'b';
        } else if (basesB.length === 1 && basesC.length === 0) {
            base = basesB[0];
            otra = estado.contables;
            usados = mapHashesC;
            ladoOtra = 'c';
        } else {
            return;
        }
        var ladoBase = ladoOtra === 'b' ? 'c' : 'b';
        var refBase = refCheque(base, ladoBase);
        if (/^0*$/.test(refBase)) refBase = '';
        otra.forEach(function (m) {
            if (usados[m.hash]) return;
            var refM = refCheque(m, ladoOtra);
            if (/^0*$/.test(refM)) refM = '';
            // No sugerir otro cheque distinto solo por importe (salvo canje viejo↔nuevo).
            if (refBase && refM && !refsChequeEquivalentes(refBase, refM)) return;
            if (!mismoSigno(m.importe, base.importe)) return;
            var mismoImp = difImporteFirmado(m.importe, base.importe) <= tolerancia;
            var mismaRef = refBase && refM && refsChequeEquivalentes(refBase, refM);
            if (mismoImp || mismaRef) m._sugerido = true;
        });
    }

    function distanciaDias(a, b) {
        var ta = Date.parse(a);
        var tb = Date.parse(b);
        if (isNaN(ta) || isNaN(tb)) return 1e6;
        return Math.abs(ta - tb) / 86400000;
    }

    /**
     * Busca el mejor candidato del otro lado (prioridad: misma ref de cheque, luego importe).
     * @return {{mejor: object, diff: number, porRef: boolean}|null}
     */
    function buscarMejorPar(base, ladoBase, opciones) {
        opciones = opciones || {};
        var excluir = opciones.excluir || {};
        var otra = ladoBase === 'c' ? estado.banco : estado.contables;
        var usados = ladoBase === 'c' ? mapHashesB : mapHashesC;
        var ladoOtra = ladoBase === 'c' ? 'b' : 'c';
        var refBase = refCheque(base, ladoBase);
        if (/^0*$/.test(refBase)) refBase = '';
        var mejor = null;
        var mejorDiff = 1e12;
        var mejorPorRef = null;
        otra.forEach(function (m) {
            if (usados[m.hash] || excluir[m.hash]) return;
            var refM = refCheque(m, ladoOtra);
            if (/^0*$/.test(refM)) refM = '';
            // Nunca cruzar dos cheques con número distinto (salvo canje viejo↔nuevo).
            if (refBase && refM && !refsChequeEquivalentes(refBase, refM)) return;
            // Un egreso no se sugiere contra un crédito del mismo importe (ni al revés).
            if (!mismoSigno(m.importe, base.importe)) return;
            var d = difImporteFirmado(m.importe, base.importe);
            if (refBase && refM && refsChequeEquivalentes(refBase, refM)) {
                if (!mejorPorRef || d < difImporteFirmado(mejorPorRef.importe, base.importe)) {
                    mejorPorRef = m;
                }
            }
            // Mismo importe y mismo signo (transferencias iguales): gana la de fecha más cercana.
            var empate = mejor && Math.abs(d - mejorDiff) <= 0.005
                && distanciaDias(fechaMov(m, ladoOtra), fechaMov(base, ladoBase))
                    < distanciaDias(fechaMov(mejor, ladoOtra), fechaMov(base, ladoBase));
            if (d < mejorDiff - 0.005 || empate) {
                mejorDiff = d;
                mejor = m;
            }
        });
        if (mejorPorRef) {
            mejor = mejorPorRef;
            mejorDiff = difImporteFirmado(mejor.importe, base.importe);
        }
        if (!mejor || (mejorDiff > 1 && !mejorPorRef)) {
            return null;
        }
        return { mejor: mejor, diff: mejorDiff, porRef: !!mejorPorRef };
    }

    /** Tilda el par 1:1 sin conciliar; Enter / Conciliar confirma. */
    function aplicarParSugerido(base, ladoBase, mejor) {
        limpiarSugeridos();
        base._sugerido = true;
        mejor._sugerido = true;
        parejas = [ladoBase === 'c' ? { c: base.hash, b: mejor.hash } : { c: mejor.hash, b: base.hash }];
        if (ladoBase === 'c') {
            selC = {};
            selC[base.hash] = true;
            selB = {};
            selB[mejor.hash] = true;
            focoLado = 'b';
            focoHash = mejor.hash;
        } else {
            selB = {};
            selB[base.hash] = true;
            selC = {};
            selC[mejor.hash] = true;
            focoLado = 'c';
            focoHash = mejor.hash;
        }
        pintar();
        resaltarParEnListas();
        document.getElementById('estado-cruce').textContent =
            'Par listo (' + dinero(mejor.importe) + '). Enter o Conciliar para confirmar · Esc limpia.';
    }

    /**
     * @param {{silencio?: boolean}} [opciones]
     * @return {boolean}
     */
    function sugerir(opciones) {
        opciones = opciones || {};
        var silencio = !!opciones.silencio;
        var c = seleccionados('c');
        var b = seleccionados('b');
        if (c.length === 1 && b.length === 1) {
            limpiarSugeridos();
            c[0]._sugerido = true;
            b[0]._sugerido = true;
            focoLado = 'c';
            focoHash = c[0].hash;
            pintar();
            resaltarParEnListas();
            document.getElementById('estado-cruce').textContent =
                'Ya hay un par 1:1. Enter o Conciliar para confirmar · Esc limpia.';
            return true;
        }
        var base = null;
        var ladoBase = null;
        if (c.length === 1 && b.length === 0) {
            base = c[0];
            ladoBase = 'c';
        } else if (b.length === 1 && c.length === 0) {
            base = b[0];
            ladoBase = 'b';
        } else if (c.length === 0 && b.length === 0 && focoHash) {
            base = buscar(focoLado === 'c' ? estado.contables : estado.banco, focoHash);
            ladoBase = focoLado;
        }
        if (!base) {
            if (!silencio) alert('Elegí un solo movimiento (de un lado) para buscar el par.');
            return false;
        }
        var hallado = buscarMejorPar(base, ladoBase);
        if (hallado) {
            aplicarParSugerido(base, ladoBase, hallado.mejor);
            return true;
        }
        // EGR de gastos/acuerdos: un asiento vs muchos débitos del extracto que suman igual.
        var lote = buscarLotePorSuma(base, ladoBase);
        if (lote) {
            aplicarLoteSugerido(base, lote);
            return true;
        }
        if (!silencio) alert('No hay un importe cercano entre los pendientes.');
        return false;
    }

    function filaHtml(mov, lado, imp) {
        var mapa = lado === 'c' ? selC : selB;
        var activo = !!mapa[mov.hash];
        var sugerido = mov._sugerido ? ' cm-sugerido' : '';
        var marca = '';
        if (lado === 'c' && esAnulacion(mov)) {
            var badgeAnula = 'AOP';
            if (esAnulacionCheque(mov)) badgeAnula = 'ACP';
            else if (refTransferenciaAnulada(mov)) badgeAnula = 'ANULA TRA';
            else if (refEgresoIngresoAnulado(mov)) badgeAnula = 'ANULA EGR';
            marca += ' <span class="badge badge-danger">' + badgeAnula + '</span>';
        }
        if (lado === 'c' && mov.es_devolucion_retencion && !esAnulacion(mov)) {
            marca += ' <span class="badge badge-info" title="OP de devolución de retenciones: pago propio, se cruza con el débito del banco">DEV RET</span>';
        }
        if (lado === 'c' && esCanjeContable(mov) && !esAnulacion(mov)) {
            marca += ' <span class="badge badge-info" title="Canje: cruzá las dos patas Debe/Haber sin banco">CANJE</span>';
        }
        if (mov.canje_legajo && enLegajoCanjeLlamado(mov)) {
            marca += ' <span class="badge badge-primary" title="Mismo legajo: OP, canje y banco">legajo ' + escapar(mov.canje_legajo) + '</span>';
        }
        if (lado === 'c' && mov.cheque_ref && mov.cheque_vigente
            && digitosRef(mov.cheque_ref) !== digitosRef(mov.cheque_vigente)
            && !/^0*$/.test(digitosRef(mov.cheque_vigente))) {
            marca += ' <span class="badge badge-primary" title="Canjeado: en extracto figura el cheque nuevo">'
                + '→ Ch: ' + digitosRef(mov.cheque_vigente) + '</span>';
        }
        if (lado === 'c' && mapHashesC[mov.hash]) {
            marca += ' <span class="badge badge-dark" title="Ya está en un cruce. Desconcilialo en Conciliados del período para cruzarlo con su anulación.">ya conciliado</span>';
        }
        if (mov.anterior) marca += ' <span class="badge badge-secondary">anterior</span>';
        if (mov.fecha_extra) marca += ' <span class="badge badge-info">día extra</span>';
        if (mov._sugerido) marca += ' <span class="badge badge-warning">sugerido</span>';
        var dif = (imp != null && difImporte(mov, imp) > 0.02)
            ? ' <span class="small text-muted">dif. ' + dinero(difImporte(mov, imp)) + '</span>'
            : '';
        var det = lado === 'c'
            ? escapar((mov.tipo_comp || '') + ' ' + (mov.nro_asiento_fmt || '') + ' ' + (mov.descripcion || ''))
            : escapar((mov.code_description_ib || '') + ' ' + (mov.voucher_number || '') + ' ' + (mov.code_description_bank || ''));
        var fecha = escapar(lado === 'c' ? (mov.fecha_fmt || mov.fecha || '') : String(mov.process_date || '').substring(0, 10));
        var cls = 'px-2 py-1 cm-fila js-fila' + (activo ? ' cm-activo' : '') + sugerido;
        return '<div class="' + cls + '" data-lado="' + lado + '" data-hash="' + mov.hash + '" tabindex="-1">'
            + '<div class="d-flex align-items-start">'
            + '<input type="checkbox" class="cm-check js-check" ' + (activo ? 'checked' : '') + ' tabindex="-1">'
            + '<div class="flex-grow-1" style="min-width:0;">'
            + '<div class="d-flex justify-content-between"><span>' + fecha + marca + '</span><span><strong>' + dinero(mov.importe) + '</strong>' + dif + '</span></div>'
            + '<div class="small text-muted text-truncate">' + det + '</div>'
            + '</div></div></div>';
    }

    function labelModo(modo) {
        if (modo === 'cierre_contaduria') return 'cierre Contaduría';
        if (modo === 'manual_multi') return 'multi';
        if (modo === 'manual') return 'manual';
        if (modo === 'anita') return 'marca Anita';
        if (modo === 'una_pata') return 'una pata';
        return modo || 'auto';
    }

    function filasDetalleMov(mov, lado) {
        if (lado === 'c') {
            var rows = [
                ['Fecha', escapar(mov.fecha_fmt || mov.fecha || '')],
                ['Tipo', escapar(mov.tipo_comp || '')],
                ['Asiento', escapar(mov.nro_asiento_fmt || '')],
                ['Nro', escapar(mov.nro || '')],
                ['Importe', dinero(mov.importe)],
                ['Debe', dinero(mov.debe)],
                ['Haber', dinero(mov.haber)],
                ['Descripción', escapar(mov.descripcion || '')],
            ];
            if (mov.anterior) rows.push(['Origen', 'Pendiente anterior']);
            return rows;
        }
        return [
            ['Fecha', escapar(String(mov.process_date || '').substring(0, 10))],
            ['Concepto IB', escapar(mov.code_description_ib || '')],
            ['Concepto banco', escapar(mov.code_description_bank || '')],
            ['Comprobante', escapar(mov.voucher_number || '')],
            ['D/C', escapar(mov.debit_credit_type || '')],
            ['Importe', dinero(mov.importe)],
            ['Monto extracto', dinero(mov.amount)],
        ];
    }

    function htmlDetalleKv(rows) {
        return '<dl class="cm-detalle-kv mb-0">'
            + rows.map(function (r) {
                return '<dt>' + r[0] + '</dt><dd>' + r[1] + '</dd>';
            }).join('')
            + '</dl>';
    }

    function pintarDetalle() {
        var panel = document.getElementById('panel-detalle');
        var ladoLbl = document.getElementById('detalle-lado');
        var cSel = seleccionados('c');
        var bSel = seleccionados('b');

        if (cSel.length === 1 && bSel.length === 1) {
            var diff = Math.round((cSel[0].importe - bSel[0].importe) * 100) / 100;
            ladoLbl.textContent = 'Par sugerido';
            panel.innerHTML = '<p class="small mb-2 '
                + (Math.abs(diff) <= tolerancia ? 'text-success' : 'text-warning') + '">'
                + (Math.abs(diff) <= tolerancia
                    ? 'Par listo. Tocá el botón verde <strong>Conciliar</strong> o apretá <kbd>Enter</kbd>.'
                    : 'Importes distintos (dif. ' + dinero(diff) + '). Conciliar / Enter pide confirmación.')
                + '</p>'
                + '<div class="cm-par-bloque mb-2"><div class="small font-weight-bold text-muted mb-1">anitaERP</div>'
                + htmlDetalleKv(filasDetalleMov(cSel[0], 'c')) + '</div>'
                + '<div class="cm-par-bloque"><div class="small font-weight-bold text-muted mb-1">Banco</div>'
                + htmlDetalleKv(filasDetalleMov(bSel[0], 'b')) + '</div>';
            return;
        }

        var mov = null;
        var lado = focoLado;
        if (focoHash) {
            mov = buscar(lado === 'c' ? estado.contables : estado.banco, focoHash);
        }
        if (!mov) {
            var sels = cSel.concat(bSel);
            if (sels.length === 1) {
                mov = sels[0];
                lado = cSel.length ? 'c' : 'b';
            }
        }
        if (!mov) {
            ladoLbl.textContent = '';
            panel.innerHTML = '<p class="text-muted small mb-0">Elegí un movimiento para ver el detalle. Clic = selección exclusiva · Ctrl+clic = multi-selección.</p>';
            return;
        }
        ladoLbl.textContent = lado === 'c' ? 'anitaERP' : 'Banco';
        panel.innerHTML = htmlDetalleKv(filasDetalleMov(mov, lado)) + htmlLegajoCanje(mov);
    }

    function htmlLegajoCanje(mov) {
        var leg = legajoCanje(mov);
        if (!leg) return '';
        var filas = [];
        (estado.contables || []).forEach(function (m) {
            if (legajoCanje(m) !== leg) return;
            var estadoTxt = mapHashesC[m.hash] ? 'conciliado' : 'pendiente';
            filas.push('<li>' + escapar((m.fecha_fmt || '') + ' ' + (m.tipo_comp || '') + ' ' + (m.nro || '') + ' ' + dinero(m.importe))
                + ' <span class="text-muted">' + estadoTxt + '</span></li>');
        });
        (estado.banco || []).forEach(function (m) {
            if (legajoCanje(m) !== leg) return;
            var estadoTxt = mapHashesB[m.hash] ? 'conciliado' : 'pendiente';
            filas.push('<li>Banco ' + escapar(String(m.process_date || '').substring(0, 10) + ' ' + (m.code_description_ib || '') + ' ' + dinero(m.importe))
                + ' <span class="text-muted">' + estadoTxt + '</span></li>');
        });
        if (!filas.length) return '';
        return '<div class="mt-2"><div class="small font-weight-bold text-muted mb-1">Legajo del canje ' + escapar(leg) + '</div>'
            + '<ul class="small mb-0 pl-3">' + filas.join('') + '</ul></div>';
    }

    function filaPorHash(lado, hash) {
        return document.querySelector('.js-fila[data-lado="' + lado + '"][data-hash="' + hash + '"]');
    }

    function resaltarParEnListas() {
        ['c', 'b'].forEach(function (lado) {
            var mapa = lado === 'c' ? selC : selB;
            Object.keys(mapa).forEach(function (h) {
                if (!mapa[h]) return;
                var el = filaPorHash(lado, h);
                if (!el) return;
                el.classList.add('cm-flash');
                if (el.scrollIntoView) {
                    el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
                setTimeout(function () { el.classList.remove('cm-flash'); }, 1800);
            });
        });
        if (focoHash) {
            var focoEl = filaPorHash(focoLado, focoHash);
            if (focoEl && typeof focoEl.focus === 'function') focoEl.focus();
        }
    }

    function actualizarTotales() {
        var sumC = sumaSel('c');
        var sumB = sumaSel('b');
        var nC = countSel(selC);
        var nB = countSel(selB);
        var diff = Math.round((sumC - sumB) * 100) / 100;
        var elDiff = document.getElementById('tot-diff');
        document.getElementById('tot-sel-c').textContent = dinero(sumC);
        document.getElementById('tot-sel-b').textContent = dinero(sumB);
        document.getElementById('tot-sel-c-n').textContent = nC ? '(' + nC + ')' : '';
        document.getElementById('tot-sel-b-n').textContent = nB ? '(' + nB + ')' : '';
        elDiff.textContent = dinero(diff);
        elDiff.classList.remove('cm-diff-ok', 'cm-diff-mal');
        if (nC + nB > 0) {
            elDiff.classList.add(Math.abs(diff) <= tolerancia ? 'cm-diff-ok' : 'cm-diff-mal');
        }

        var soloCruces = (estado.pares || []).filter(function (p) { return p.tipo !== 'marca'; });
        var totalConc = soloCruces.reduce(function (acc, p) {
            return acc + (Number(p.importe) || 0);
        }, 0);
        document.getElementById('tot-conciliado').textContent = dinero(totalConc);
        var paresN = document.getElementById('tot-pares-n');
        if (paresN) paresN.textContent = String(soloCruces.length);

        var aviso = document.getElementById('aviso-multimatch');
        var btnConc = document.getElementById('btn-conciliar');
        var listo = nC > 0 && nB > 0 && Math.abs(diff) <= tolerancia;
        // Orden de pago + su "ANULA OPP": dos o más contables que suman cero, sin banco.
        var anulacionOp = nB === 0 && nC >= 2 && Math.abs(sumC) <= tolerancia;
        if (anulacionOp) listo = true;
        // Anulación sola: su original ya está conciliado en otro cruce, no queda nada que compensar.
        var anulacionSola = nB === 0 && nC === 1 && esAnulacionConOriginalConciliado(seleccionados('c')[0]);
        if (anulacionSola) listo = true;
        // Anulación sola sin original conciliado: no se marca como una pata; hay que tildar el original.
        var anulaSinOriginal = nB === 0 && nC === 1 && esAnulacion(seleccionados('c')[0]) && !anulacionSola;
        // Una sola pata: marcar conciliado sin contraparte (gasto sin IB, o extracto sin asiento).
        var unaPata = !anulacionOp && !anulacionSola && !anulaSinOriginal
            && ((nC >= 1 && nB === 0) || (nB >= 1 && nC === 0));
        if (unaPata) listo = true;
        // Varios cheques con su pareja automática: cada pareja se evalúa sola (no la suma total).
        var lotePares = parejas.length > 1 && nC === parejas.length && nB === parejas.length && seleccionSoloParejas();
        if (lotePares) {
            var difMax = 0;
            parejas.forEach(function (p) {
                var mc = buscar(estado.contables, p.c);
                var mb = buscar(estado.banco, p.b);
                if (mc && mb) {
                    difMax = Math.max(difMax, difImporteFirmado(mc.importe, mb.importe));
                }
            });
            listo = difMax <= tolerancia;
        }
        if (btnConc) {
            btnConc.classList.toggle('cm-conciliar-listo', listo);
            btnConc.innerHTML = listo
                ? 'Conciliar <span class="cm-enter-hint">Enter</span>'
                : 'Conciliar';
        }
        if (lotePares) {
            if (listo) {
                aviso.innerHTML = parejas.length + ' pares listos (cada cheque con su contrapartida) — <strong>Conciliar</strong> o <kbd>Enter</kbd> los guarda todos';
                aviso.className = 'small text-success font-weight-bold';
            } else {
                aviso.innerHTML = parejas.length + ' pares con diferencia de importe — <strong>Conciliar</strong> / <kbd>Enter</kbd> pide confirmación.';
                aviso.className = 'small text-warning';
            }
        } else if (nC === 1 && nB === 1) {
            if (Math.abs(diff) <= tolerancia) {
                aviso.innerHTML = 'Par listo — <strong>Conciliar</strong> o <kbd>Enter</kbd>';
                aviso.className = 'small text-success font-weight-bold';
            } else {
                aviso.innerHTML = 'Importes distintos — <strong>Conciliar</strong> / <kbd>Enter</kbd> pide confirmación.';
                aviso.className = 'small text-warning';
            }
        } else if (nC > 0 && nB > 0 && (nC > 1 || nB > 1)) {
            if (Math.abs(diff) <= tolerancia) {
                aviso.innerHTML = 'Sumas iguales (' + nC + ':' + nB + ') — <strong>Conciliar</strong> o <kbd>Enter</kbd>';
                aviso.className = 'small text-success font-weight-bold';
            } else {
                aviso.textContent = 'Multi-selección ' + nC + ':' + nB + ' — diferencia ' + dinero(diff) + '.';
                aviso.className = 'small text-muted';
            }
        } else if (anulacionOp) {
            aviso.innerHTML = 'Movimientos contables que se compensan (' + nC + ' líneas, sin banco: anulación o canje) — <strong>Conciliar</strong> o <kbd>Enter</kbd>';
            aviso.className = 'small text-success font-weight-bold';
        } else if (anulacionSola) {
            aviso.innerHTML = 'Anulación con el original ya conciliado (sin banco) — <strong>Conciliar</strong> o <kbd>Enter</kbd>';
            aviso.className = 'small text-success font-weight-bold';
        } else if (anulaSinOriginal) {
            aviso.textContent = 'Tildá también el original de esa anulación (o esperá a que figure conciliado).';
            aviso.className = 'small text-muted';
        } else if (unaPata) {
            var ladoTxt = nC > 0 ? (nC === 1 ? '1 movimiento ERP' : nC + ' movimientos ERP') : (nB === 1 ? '1 movimiento banco' : nB + ' movimientos banco');
            aviso.innerHTML = 'Marcar ' + ladoTxt + ' sin contraparte (una pata) — <strong>Conciliar</strong> o <kbd>Enter</kbd>';
            aviso.className = 'small text-warning font-weight-bold';
        } else if (nC + nB > 0) {
            aviso.textContent = 'Elegí al menos uno del otro lado.';
            aviso.className = 'small text-muted';
        } else {
            aviso.textContent = '';
            aviso.className = 'small';
        }
        pintarCierre();
    }

    function pintarCierre() {
        var badge = document.getElementById('badge-cierre');
        var btnCerrar = document.getElementById('btn-cerrar-periodo');
        var btnReabrir = document.getElementById('btn-reabrir-periodo');
        var btnAprobar = document.getElementById('btn-aprobar-periodo');
        if (!badge) return;
        var estado = (periodoCierre && periodoCierre.estado) || 'sin_ejecucion';
        if (btnAprobar) btnAprobar.classList.add('d-none');
        if (estado === 'aprobado') {
            badge.textContent = 'Aprobado' + (periodoCierre.aprobado_at ? ' ' + periodoCierre.aprobado_at : '');
            badge.className = 'badge badge-primary ml-1';
            if (btnCerrar) btnCerrar.classList.add('d-none');
            if (btnReabrir) btnReabrir.classList.add('d-none');
        } else if (estado === 'cerrado') {
            badge.textContent = 'Cerrado' + (periodoCierre.cerrado_at ? ' ' + periodoCierre.cerrado_at : '');
            badge.className = 'badge badge-success ml-1';
            if (btnCerrar) btnCerrar.classList.add('d-none');
            if (btnReabrir) btnReabrir.classList.remove('d-none');
            if (btnAprobar && cfg.puedeAprobar) btnAprobar.classList.remove('d-none');
        } else {
            badge.textContent = estado === 'sin_ejecucion' ? 'Sin corrida automática' : 'Período abierto';
            badge.className = 'badge badge-light ml-1';
            if (btnCerrar) btnCerrar.classList.remove('d-none');
            if (btnReabrir) btnReabrir.classList.add('d-none');
        }
        pintarEvidencias();
    }

    function pintarEvidencias() {
        var ul = document.getElementById('lista-evidencias');
        var ayuda = document.getElementById('evidencia-ayuda');
        if (!ul) return;
        var html = '';
        evidencias.forEach(function (a) {
            var href = (cfg.descargarEvidenciaUrl || '') + '/' + a.id;
            html += '<li class="mb-1">'
                + '<a href="' + escapar(href) + '" target="_blank" rel="noopener" class="text-primary">'
                + '<i class="fa fa-file"></i> ' + escapar(a.nombre) + '</a>'
                + ' <span class="badge badge-secondary">' + escapar(a.etapa) + '</span>'
                + (a.fecha ? ' <span class="text-muted">' + escapar(a.fecha) + '</span>' : '')
                + (a.usuario ? ' · ' + escapar(a.usuario) : '')
                + '</li>';
        });
        if (evidenciaPendiente.length) {
            evidenciaPendiente.forEach(function (f) {
                html += '<li class="mb-1 text-info"><i class="fa fa-clock"></i> Pendiente: '
                    + escapar(f.name) + ' <span class="text-muted">(se sube al cerrar/aprobar)</span></li>';
            });
        }
        if (!html) {
            html = '<li class="text-muted">Sin adjuntos todavía.</li>';
        }
        ul.innerHTML = html;
        if (ayuda) {
            var eid = periodoCierre && periodoCierre.ejecucion_id;
            ayuda.textContent = eid
                ? 'Ejecución #' + eid + ' — Adjuntar guarda ya; o sumá archivos y cerrá/aprobá.'
                : 'Elegí archivos y cerrá el período (o Adjuntar tras la primera corrida).';
        }
    }

    function cargarEvidencias() {
        var eid = periodoCierre && periodoCierre.ejecucion_id;
        if (!eid || !cfg.listarEvidenciaUrl) {
            evidencias = [];
            pintarEvidencias();
            return;
        }
        fetch(cfg.listarEvidenciaUrl + '?ejecucion_id=' + eid, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (data && data.ok) {
                evidencias = data.evidencias || [];
            }
            pintarEvidencias();
        }).catch(function () {
            pintarEvidencias();
        });
    }

    function appendEvidenciasAFormData(fd) {
        evidenciaPendiente.forEach(function (f) {
            fd.append('evidencias[]', f);
        });
    }

    function etapaEvidenciaActual() {
        var est = (periodoCierre && periodoCierre.estado) || '';
        if (est === 'cerrado' || est === 'aprobado') return 'aprobacion';
        return 'cierre';
    }

    function adjuntarEvidenciaAhora(files) {
        var eid = periodoCierre && periodoCierre.ejecucion_id;
        if (!eid) {
            Array.prototype.forEach.call(files || [], function (f) {
                evidenciaPendiente.push(f);
            });
            pintarEvidencias();
            return;
        }
        if (!cfg.adjuntarEvidenciaUrl) return;
        overlay(true, 'Adjuntando evidencia…');
        var fd = new FormData();
        fd.append('ejecucion_id', eid);
        fd.append('etapa', etapaEvidenciaActual());
        Array.prototype.forEach.call(files || [], function (f) {
            fd.append('evidencias[]', f);
        });
        fetch(cfg.adjuntarEvidenciaUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo adjuntar');
            evidencias = data.evidencias || evidencias;
            pintarEvidencias();
            overlay(false);
        }).catch(function (e) {
            overlay(false);
            alert(e.message || 'Error');
        });
    }

    function actualizarEstado() {
        var el = document.getElementById('estado-cruce');
        var nC = countSel(selC);
        var nB = countSel(selB);
        if (!nC && !nB) {
            el.textContent = 'Tildá un movimiento: se sugiere el par. Enter confirma · Esc limpia · Ctrl+clic multi.';
            return;
        }
        el.textContent = 'Selección ' + nC + ' contable / ' + nB + ' banco · dif. ' + dinero(sumaSel('c') - sumaSel('b'));
    }

    function soltarSeleccionFueraDeTexto() {
        var q = texto(document.getElementById('filtro-texto').value);
        if (!q) return;
        function fuera(mapa, lado) {
            var fuente = lado === 'c' ? estado.contables : estado.banco;
            Object.keys(mapa).forEach(function (h) {
                if (!mapa[h]) return;
                var m = buscar(fuente, h);
                if (m && (blobTipo(m, lado).indexOf(q) !== -1 || enLegajoCanjeLlamado(m) || (lado === 'c' && esOriginalBuscado(m, q)))) return;
                delete mapa[h];
                parejas.forEach(function (p) {
                    if ((lado === 'c' ? p.c : p.b) !== h) return;
                    if (lado === 'c') delete selB[p.b];
                    else delete selC[p.c];
                });
                parejas = parejas.filter(function (p) { return (lado === 'c' ? p.c : p.b) !== h; });
            });
        }
        fuera(selC, 'c');
        fuera(selB, 'b');
    }

    function pintar() {
        chequesAopCache = null;
        cacheLegajosCanje = null;
        soltarSeleccionFueraDeTexto();
        var imp = importeFiltro();
        var cont = listaVisible('c');
        var ban = listaVisible('b');
        var pendC = estado.contables.filter(function (m) { return !mapHashesC[m.hash]; }).length;
        var pendB = estado.banco.filter(function (m) { return !mapHashesB[m.hash]; }).length;
        document.getElementById('cuenta-contable').textContent = cont.length + ' visibles · ' + pendC + ' pend. / ' + estado.contables.length;
        document.getElementById('cuenta-banco').textContent = ban.length + ' visibles · ' + pendB + ' pend. / ' + estado.banco.length;
        document.getElementById('lista-contable').innerHTML = cont.slice(0, tope).map(function (m) { return filaHtml(m, 'c', imp); }).join('')
            || '<div class="p-3 text-muted">Sin movimientos con este filtro.</div>';
        document.getElementById('lista-banco').innerHTML = ban.slice(0, tope).map(function (m) { return filaHtml(m, 'b', imp); }).join('')
            || '<div class="p-3 text-muted">Sin movimientos con este filtro.</div>';

        var aviso = document.getElementById('estado-cruce');
        var aprox = imp !== null && (cont.concat(ban)).some(function (m) { return difImporte(m, imp) > 0.02; });
        if (imp !== null && cont.length === 0 && ban.length === 0) {
            var ocultos = porImporte(estado.contables.filter(function (m) { return pasa(m, 'c', true); }), imp).length
                || porImporte(estado.banco.filter(function (m) { return pasa(m, 'b', true); }), imp).length;
            aviso.textContent = ocultos
                ? 'Ese importe ya está conciliado (puede ser de otro mes). Destildá Solo pendientes para verlo.'
                : 'No hay movimientos por ' + dinero(imp) + '.';
        } else if (aprox) {
            var mejor = cont.concat(ban).slice().sort(function (a, b) { return difImporte(a, imp) - difImporte(b, imp); })[0];
            aviso.textContent = 'No hay ' + dinero(imp) + ' exacto. El más cercano es ' + dinero(mejor.importe) + ' (diferencia ' + dinero(difImporte(mejor, imp)) + ').';
        } else if (cont.length > tope || ban.length > tope) {
            aviso.textContent = 'Mostrando ' + tope + '. Afiná el filtro para ver el resto.';
        } else {
            actualizarEstado();
        }

        pintarPares();

        actualizarTotales();
        pintarDetalle();
    }

    /** Filtro de «Conciliados del período»: importe (381225,12), parte del importe (13.923) o texto del cruce. */
    function paresFiltrados() {
        var el = document.getElementById('filtro-pares');
        var q = el ? String(el.value || '').trim().toLowerCase() : '';
        if (q === '') return estado.pares;
        var imp = parseImporteEscrito(q);
        var impAbs = imp === null ? null : Math.abs(imp);
        var digitos = q.replace(/[^\d]/g, '');
        return estado.pares.filter(function (p) {
            var valor = Math.abs(Number(p.importe) || 0);
            if (impAbs !== null && Math.abs(valor - impAbs) <= 0.02) return true;
            if (digitos.length >= 3 && valor.toFixed(2).replace(/[^\d]/g, '').indexOf(digitos) !== -1) return true;
            var hay = texto((p.fecha_contable || '') + ' ' + (p.detalle_contable || '') + ' ' + (p.fecha_banco || '') + ' '
                + (p.detalle_banco || '') + ' ' + labelModo(p.modo));
            return hay.indexOf(q) !== -1;
        });
    }

    function pintarPares() {
        var visibles = paresFiltrados();
        var cuenta = document.getElementById('cuenta-pares');
        var nMarcas = estado.pares.filter(function (p) { return p.tipo === 'marca'; }).length;
        var sufijo = nMarcas ? ' (' + (estado.pares.length - nMarcas) + ' cruces + ' + nMarcas + ' marcas)' : '';
        if (cuenta) {
            cuenta.textContent = visibles.length === estado.pares.length
                ? estado.pares.length + ' conciliados' + sufijo
                : visibles.length + ' de ' + estado.pares.length + ' conciliados' + sufijo;
        }
        var pares = visibles.map(function (p) {
            var esGrupo = p.tipo === 'grupo';
            var esMarca = p.tipo === 'marca';
            var badgeMatch = esGrupo
                ? ' <span class="badge badge-info">' + (p.n_contable || '?') + ':' + (p.n_banco || '?') + '</span>'
                : '';
            var dataAttr = esMarca
                ? 'data-marca-id="' + p.marca_id + '"'
                : (esGrupo
                    ? 'data-grupo-id="' + p.grupo_id + '"'
                    : 'data-par-id="' + (p.par_id || p.id) + '"');
            var texto = esMarca
                ? (p.fecha_contable || p.fecha_banco || '') + ' ' + (p.detalle_contable || p.detalle_banco || '')
                    + ' · conciliado el ' + (p.fecha_conciliacion || '')
                    + (p.hash_contable ? ' (ERP' : ' (banco')
                    + (p.modo === 'una_pata' ? ', sin contraparte)' : ')')
                : (p.fecha_contable || '') + ' ' + (p.detalle_contable || '') + ' ↔ ' + (p.fecha_banco || '') + ' ' + (p.detalle_banco || '');
            return '<div class="px-2 py-1 border-bottom d-flex justify-content-between align-items-center">'
                + '<span class="small">' + escapar(texto)
                + ' <span class="badge badge-light">' + escapar(labelModo(p.modo)) + '</span>' + badgeMatch + '</span>'
                + '<span><strong class="mr-2">' + dinero(p.importe) + '</strong>'
                + '<button type="button" class="btn btn-outline-danger btn-sm js-desconciliar" ' + dataAttr + '>'
                + (esMarca ? 'Quitar marca' : 'Desconciliar') + '</button></span></div>';
        }).join('');
        var vacio = estado.pares.length
            ? '<div class="p-2 text-muted">Ningún conciliado coincide con ese filtro.</div>'
            : '<div class="p-2 text-muted">Todavía no hay conciliados en el mes.</div>';
        document.getElementById('lista-pares').innerHTML = pares || vacio;
    }

    /** true si todo lo tildado hasta ahora (ambos lados) pertenece a parejas armadas automáticamente. */
    function seleccionSoloParejas() {
        var enC = {};
        var enB = {};
        parejas.forEach(function (p) { enC[p.c] = true; enB[p.b] = true; });
        var ok = true;
        Object.keys(selC).forEach(function (h) { if (selC[h] && !enC[h]) ok = false; });
        Object.keys(selB).forEach(function (h) { if (selB[h] && !enB[h]) ok = false; });
        return ok;
    }

    /** Busca y tilda la contrapartida del movimiento recién tildado (misma ref de cheque o mismo importe). */
    function autoParear(lado, hash) {
        var base = buscar(lado === 'c' ? estado.contables : estado.banco, hash);
        if (!base) return;
        var mapaOtra = lado === 'c' ? selB : selC;
        var hallado = buscarMejorPar(base, lado, { excluir: mapaOtra, estricto: true });
        if (!hallado) return;
        mapaOtra[hallado.mejor.hash] = true;
        parejas.push(lado === 'c' ? { c: hash, b: hallado.mejor.hash } : { c: hallado.mejor.hash, b: hash });
        base._sugerido = true;
        hallado.mejor._sugerido = true;
    }

    function seleccionar(lado, hash, multi) {
        var mapa = lado === 'c' ? selC : selB;
        var activoAntes = !!mapa[hash];
        if (!multi) {
            // Clic en el tildado → limpia el par entero (no re-sugerir).
            if (activoAntes) {
                selC = {};
                selB = {};
                parejas = [];
                focoLado = lado;
                focoHash = null;
                limpiarSugeridos();
                pintar();
                return;
            }
            // Clic en otra fila: base exclusiva y rearmar par del otro lado.
            selC = {};
            selB = {};
            parejas = [];
            mapa = lado === 'c' ? selC : selB;
            mapa[hash] = true;
        } else if (activoAntes) {
            // Ctrl+clic sobre algo ya tildado: se destilda; si venía de una pareja automática, esa pareja se deshace.
            delete mapa[hash];
            // Si venía de una pareja automática, se destilda también su contrapartida.
            parejas.forEach(function (p) {
                if ((lado === 'c' ? p.c : p.b) === hash) {
                    if (lado === 'c') delete selB[p.b]; else delete selC[p.c];
                }
            });
            parejas = parejas.filter(function (p) { return (lado === 'c' ? p.c : p.b) !== hash; });
            limpiarSugeridos();
        } else {
            // Ctrl+clic: se suma el movimiento y, si todo lo tildado son parejas automáticas, se trae su contrapartida.
            var autoOk = seleccionSoloParejas();
            mapa[hash] = true;
            if (autoOk) autoParear(lado, hash);
        }
        focoLado = lado;
        focoHash = hash;
        // Contable con vínculo CM:/PP:: tilda la otra pata (original ↔ anulación).
        if (lado === 'c' && !activoAntes && mapa[hash]) {
            resaltarParAnulacionVinculo(hash);
            resaltarParCanje(hash);
        }
        if (!activoAntes && mapa[hash]) {
            sugerirLegajoCanje(lado, hash);
        }
        // Solo al tildar (no al destildar): sugiere y tilda el mejor del otro lado. Enter confirma.
        if (!multi && !activoAntes
            && ((countSel(selC) === 1 && countSel(selB) === 0) || (countSel(selB) === 1 && countSel(selC) === 0))) {
            if (sugerir({ silencio: true })) return;
        }
        marcarSugeridosDesdeBase();
        marcarSugeridosParejas();
        pintar();
    }

    /**
     * Misma ref_par_anulacion (CM:/PP:): tilda la otra pata pendiente.
     * Evita cruzar la ANULA con un depósito/OP “rehecho” que solo se parece en el texto.
     */
    function resaltarParAnulacionVinculo(hash) {
        var base = buscar(estado.contables, hash);
        if (!base) return;
        var ref = refAnulacion(base);
        if (!ref || (!/^CM:\d+$/i.test(ref) && !/^PP:\d+$/i.test(ref))) return;
        (estado.contables || []).forEach(function (m) {
            if (m.hash === hash || mapHashesC[m.hash]) return;
            if (refAnulacion(m) !== ref) return;
            m._sugerido = true;
            selC[m.hash] = true;
        });
    }

    /** Al tildar una OP canjeada o un canje, deja a la vista el resto del legajo. */
    function sugerirLegajoCanje(lado, hash) {
        var base = buscar(lado === 'c' ? estado.contables : estado.banco, hash);
        var leg = legajoCanje(base);
        if (!leg) return;
        (estado.contables || []).forEach(function (m) {
            if (legajoCanje(m) === leg && !mapHashesC[m.hash]) m._sugerido = true;
        });
        (estado.banco || []).forEach(function (m) {
            if (legajoCanje(m) === leg && !mapHashesB[m.hash]) m._sugerido = true;
        });
    }

    function esCanjeContable(mov) {
        var tip = String(mov.tipo_comp || '').toUpperCase();
        if (tip === 'CAN' || tip === 'CANJE') return true;
        return /\bCanje\s*:/i.test(String(mov.descripcion || ''));
    }

    /** Canje D+H (mismo ch. propio/terceros): tilda la otra pata que compensa. */
    function resaltarParCanje(hash) {
        var base = buscar(estado.contables, hash);
        if (!base || !esCanjeContable(base)) return;
        var ref = refCheque(base, 'c');
        if (!ref || /^0+$/.test(ref)) return;
        var impBase = Number(base.importe) || 0;
        (estado.contables || []).forEach(function (m) {
            if (m.hash === hash || mapHashesC[m.hash]) return;
            if (!esCanjeContable(m) || refCheque(m, 'c') !== ref) return;
            if (Math.abs((Number(m.importe) || 0) + impBase) > tolerancia) return;
            m._sugerido = true;
            selC[m.hash] = true;
        });
    }

    function marcarSugeridosParejas() {
        parejas.forEach(function (p) {
            var mc = buscar(estado.contables, p.c);
            var mb = buscar(estado.banco, p.b);
            if (mc) mc._sugerido = true;
            if (mb) mb._sugerido = true;
        });
    }

    function limpiarSeleccion() {
        parejas = [];
        selC = {};
        selB = {};
        focoHash = null;
        limpiarSugeridos();
        pintar();
    }

    function queryTablero() {
        return '?empresa_id=' + cfg.empresaId + '&cuentacaja_id=' + cfg.cuentacajaId
            + '&mes=' + cfg.mes + '&anio=' + cfg.anio
            + (document.getElementById('incluir-anteriores').checked ? '&incluir_anteriores=1' : '')
            + (fechaFiltro() ? '&fecha=' + encodeURIComponent(fechaFiltro()) : '');
    }

    function cargar() {
        overlay(true, 'Cargando movimientos…');
        fetch(cfg.tableroUrl + queryTablero(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) throw new Error(data.error || 'No se pudo cargar');
                estado = data;
                estado.hashes_contables = data.hashes_contables || [];
                estado.hashes_banco = data.hashes_banco || [];
                periodoCierre = data.periodo_cierre || { estado: 'sin_ejecucion' };
                rebuildHashMaps();
                selC = {};
                selB = {};
                parejas = [];
                focoHash = null;
                limpiarSugeridos();
                pintar();
                cargarEvidencias();
            })
            .catch(function (e) { alert(e.message || 'Error'); })
            .finally(function () { overlay(false); });
    }

    function traerBanco() {
        var fecha = fechaFiltro();
        if (!fecha) {
            alert('Indicá una fecha para traer movimientos del banco (ej. cheques debitados ese día).');
            return;
        }
        overlay(true, 'Consultando Interbanking…');
        var body = new URLSearchParams();
        body.set('empresa_id', cfg.empresaId);
        body.set('cuentacaja_id', cfg.cuentacajaId);
        body.set('fecha', fecha);
        fetch(cfg.sincronizarUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo sincronizar');
            overlay(true, 'Actualizando tablero…');
            return fetch(cfg.tableroUrl + queryTablero(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (tablero) {
                    if (!tablero.ok) throw new Error(tablero.error || 'No se pudo cargar');
                    estado = tablero;
                    estado.hashes_contables = tablero.hashes_contables || [];
                    estado.hashes_banco = tablero.hashes_banco || [];
                    rebuildHashMaps();
                    selC = {};
                    selB = {};
                    parejas = [];
                    focoHash = null;
                    pintar();
                    document.getElementById('estado-cruce').textContent = 'IB ' + fecha + ': ' + (data.filas || 0) + ' fila(s) sincronizada(s).';
                });
        }).catch(function (e) {
            alert(e.message || 'Error');
        }).finally(function () { overlay(false); });
    }

    function appendMovimiento(body, prefijo, mov, idx) {
        Object.keys(mov).forEach(function (k) {
            if (k.charAt(0) === '_') return;
            body.set(prefijo + '[' + idx + '][' + k + ']', mov[k] == null ? '' : mov[k]);
        });
    }

    /**
     * Anulaciones con vínculo CM:/PP:: deja solo esos pares (original + anula).
     * Saca el “rehecho” que suma cero pero no es el vinculado (p. ej. 240165 vs 240163).
     */
    function resolverSeleccionAnulacionEstructural(seleccion) {
        var anulas = seleccion.filter(function (m) {
            return m && (m.es_anulacion_caja || m.es_anulacion_pago)
                && String(m.ref_par_anulacion || '').trim();
        });
        if (!anulas.length) {
            return { ok: true, contables: seleccion, aviso: '' };
        }
        var porRef = {};
        var faltantes = [];
        anulas.forEach(function (anula) {
            var ref = String(anula.ref_par_anulacion || '').trim().toUpperCase();
            if (!porRef[ref]) porRef[ref] = { anula: anula, original: null };
            else porRef[ref].anula = anula;
            var original = null;
            (estado.contables || []).forEach(function (m) {
                if (!m || m.hash === anula.hash) return;
                if (String(m.ref_par_anulacion || '').trim().toUpperCase() !== ref) return;
                if (m.es_anulacion_caja || m.es_anulacion_pago) return;
                original = m;
            });
            if (original) {
                porRef[ref].original = original;
            } else if (!esAnulacionConOriginalConciliado(anula)) {
                faltantes.push(
                    (anula.nro_asiento_fmt || anula.nro || '')
                    + ' → buscá el movimiento vinculado (mismo canje/anulación de caja), no el comprobante rehecho.'
                );
            }
        });
        if (faltantes.length) {
            return {
                ok: false,
                contables: seleccion,
                aviso: 'Falta el original vinculado de la anulación:\n• ' + faltantes.join('\n• ')
                    + '\n\nEj.: ANULA depósito 09.12 va con el depósito 09.12 (no con el 09.10 rehecho).',
            };
        }
        var out = [];
        var vistos = {};
        var sacados = [];
        Object.keys(porRef).forEach(function (ref) {
            var par = porRef[ref];
            if (par.anula && !vistos[par.anula.hash]) {
                out.push(par.anula);
                vistos[par.anula.hash] = true;
            }
            if (par.original && !vistos[par.original.hash] && !mapHashesC[par.original.hash]) {
                out.push(par.original);
                vistos[par.original.hash] = true;
            }
        });
        seleccion.forEach(function (m) {
            if (vistos[m.hash]) return;
            // Otros contables sin vínculo estructural: se dejan (canje texto, etc.).
            if (!(m.es_anulacion_caja || m.es_anulacion_pago) && !String(m.ref_par_anulacion || '').trim()) {
                out.push(m);
                return;
            }
            sacados.push((m.nro_asiento_fmt || m.nro || '') + ' ' + String(m.descripcion || '').substring(0, 40));
        });
        var aviso = '';
        if (sacados.length) {
            aviso = 'Se omitieron movimientos que no son el original vinculado:\n• '
                + sacados.join('\n• ')
                + '\n\nSe concilian solo anulación + original de caja.';
        }
        return { ok: true, contables: out, aviso: aviso };
    }

    function conciliar(forzar) {
        if (periodoCierre && (periodoCierre.estado === 'cerrado' || periodoCierre.estado === 'aprobado')) {
            alert('El período está ' + periodoCierre.estado + '. Reabrilo para conciliar.');
            return;
        }
        var c = seleccionados('c');
        var b = seleccionados('b');
        if (b.length === 0 && c.length >= 1) {
            var alineado = resolverSeleccionAnulacionEstructural(c);
            if (!alineado.ok) {
                alert(alineado.aviso || 'No se pudo armar el par de anulación.');
                return;
            }
            if (alineado.aviso) {
                if (!confirm(alineado.aviso + '\n\n¿Continuar?')) return;
            }
            c = alineado.contables;
            // Reflejar en tilde lo que realmente se envía.
            selC = {};
            c.forEach(function (m) { selC[m.hash] = true; });
            pintar();
        }
        var sumC = c.reduce(function (acc, m) { return acc + (Number(m.importe) || 0); }, 0);
        var anulacionOp = b.length === 0 && c.length >= 2 && Math.abs(sumC) <= tolerancia;
        var anulacionSola = b.length === 0 && c.length === 1 && esAnulacion(c[0]);
        if (anulacionSola && !esAnulacionConOriginalConciliado(c[0])) {
            // Anulación sola sin original conciliado: no forzar marca una pata; pedir el par.
            var refHint = String(c[0].ref_par_anulacion || '').trim();
            alert('El original vinculado de esa anulación sigue pendiente'
                + (refHint ? ' (' + refHint + ')' : '')
                + '. Tiene que ser el comprobante anulado (no el rehecho). Tildá la anulación y se marca solo el par correcto.');
            return;
        }
        if (anulacionOp || anulacionSola) {
            var yaConciliado = c.filter(function (m) { return mapHashesC[m.hash]; });
            if (yaConciliado.length) {
                alert('Hay ' + yaConciliado.length + ' movimiento(s) ya conciliado(s) en otro cruce (marcados "ya conciliado"). '
                    + 'Desconcilialos primero en "Conciliados del período" y después cruzá la anulación.');
                return;
            }
            overlay(true, 'Guardando la anulación…');
            postConciliar(c, [], false, false).then(function () {
                cargar();
            }).catch(function (e) {
                overlay(false);
                alert(e.message || 'Error');
            });
            return;
        }
        // Una sola pata: marca suelta sin contraparte.
        if ((c.length >= 1 && b.length === 0) || (b.length >= 1 && c.length === 0)) {
            var n = c.length || b.length;
            var lado = c.length ? 'ERP' : 'banco';
            if (!confirm('Vas a marcar ' + n + ' movimiento(s) del ' + lado
                + ' como conciliado(s) sin contraparte en el otro lado (una pata).\n\n¿Continuar?')) {
                return;
            }
            overlay(true, 'Guardando la marca…');
            postConciliar(c, b, false, true).then(function () {
                cargar();
            }).catch(function (e) {
                overlay(false);
                alert(e.message || 'Error');
            });
            return;
        }
        if (c.length === 0 || b.length === 0) {
            alert('Elegí al menos un movimiento contable y uno de banco.');
            return;
        }

        var lote = armarLoteParejas(c, b);
        if (lote === false) return;
        if (lote) {
            conciliarLote(lote, forzar);
            return;
        }

        var diff = Math.abs(sumaSel('c') - sumaSel('b'));
        if (!forzar && diff > tolerancia) {
            if (!confirm('Los importes/sumas difieren en ' + dinero(diff) + ' (' + c.length + ':' + b.length + '). ¿Cruzarlos igual?')) return;
            forzar = true;
        }
        overlay(true, c.length > 1 || b.length > 1 ? 'Guardando el grupo…' : 'Guardando el cruce…');
        postConciliar(c, b, forzar, false).then(function () {
            cargar();
        }).catch(function (e) {
            overlay(false);
            alert(e.message || 'Error');
        });
    }

    function fechaConciliacionActual() {
        var el = document.getElementById('fecha-conciliacion');
        if (el && el.value) return el.value;
        var filtro = document.getElementById('filtro-fecha');
        if (filtro && filtro.value) return filtro.value;
        var hoy = new Date();
        return hoy.getFullYear()
            + '-' + String(hoy.getMonth() + 1).padStart(2, '0')
            + '-' + String(hoy.getDate()).padStart(2, '0');
    }

    function sincronizarFechaConciliacionDesdeFiltro() {
        var filtro = document.getElementById('filtro-fecha');
        var conc = document.getElementById('fecha-conciliacion');
        if (!filtro || !conc) return;
        if (filtro.value) {
            conc.value = filtro.value;
        } else if (!conc.value) {
            var hoy = new Date();
            conc.value = hoy.getFullYear()
                + '-' + String(hoy.getMonth() + 1).padStart(2, '0')
                + '-' + String(hoy.getDate()).padStart(2, '0');
        }
    }

    function postConciliar(c, b, forzar, unaPata) {
        var body = new URLSearchParams();
        body.set('empresa_id', cfg.empresaId);
        body.set('cuentacaja_id', cfg.cuentacajaId);
        body.set('forzar', forzar ? '1' : '0');
        body.set('fecha_conciliacion', fechaConciliacionActual());
        if (unaPata) body.set('una_pata', '1');
        c.forEach(function (mov, i) { appendMovimiento(body, 'contables', mov, i); });
        b.forEach(function (mov, i) { appendMovimiento(body, 'bancos', mov, i); });
        return fetch(cfg.conciliarUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo conciliar');
            return data;
        });
    }

    /**
     * Si hay varias parejas armadas al tildar (cada cheque con su contrapartida), se guardan como
     * cruces 1:1 independientes con un solo Enter. Lo tildado a mano fuera de las parejas se cruza aparte.
     * @return {Array<{c: object[], b: object[]}>|null|false} null = no aplica (flujo normal); false = hay que corregir la selección.
     */
    function armarLoteParejas(c, b) {
        var porHashC = {};
        var porHashB = {};
        c.forEach(function (m) { porHashC[m.hash] = m; });
        b.forEach(function (m) { porHashB[m.hash] = m; });
        var usadasC = {};
        var usadasB = {};
        var tareas = [];
        parejas.forEach(function (p) {
            if (porHashC[p.c] && porHashB[p.b] && !usadasC[p.c] && !usadasB[p.b]) {
                usadasC[p.c] = true;
                usadasB[p.b] = true;
                tareas.push({ c: [porHashC[p.c]], b: [porHashB[p.b]] });
            }
        });
        if (tareas.length === 0) return null;
        var restoC = c.filter(function (m) { return !usadasC[m.hash]; });
        var restoB = b.filter(function (m) { return !usadasB[m.hash]; });
        if (restoC.length === 0 && restoB.length === 0 && tareas.length === 1) return null;
        if ((restoC.length > 0) !== (restoB.length > 0)) {
            alert('Quedan ' + (restoC.length + restoB.length) + ' movimiento(s) tildados sin par del otro lado. '
                + 'Destildalos o elegí su contrapartida antes de conciliar.');
            return false;
        }
        if (restoC.length > 0) tareas.push({ c: restoC, b: restoB });
        return tareas;
    }

    function conciliarLote(tareas, forzar) {
        var conDiferencia = tareas.filter(function (t) {
            var sc = t.c.reduce(function (a, m) { return a + (Number(m.importe) || 0); }, 0);
            var sb = t.b.reduce(function (a, m) { return a + (Number(m.importe) || 0); }, 0);
            return Math.abs(sc - sb) > tolerancia;
        }).length;
        if (!forzar && conDiferencia > 0) {
            if (!confirm(conDiferencia + ' de ' + tareas.length + ' cruces tienen diferencia de importe. ¿Cruzarlos igual?')) return;
            forzar = true;
        }
        var hechos = 0;
        var paso = function () {
            if (hechos >= tareas.length) {
                cargar();
                return null;
            }
            overlay(true, 'Guardando cruce ' + (hechos + 1) + ' de ' + tareas.length + '…');
            var t = tareas[hechos];
            return postConciliar(t.c, t.b, forzar).then(function () {
                hechos++;
                return paso();
            });
        };
        var p = paso();
        if (p) {
            p.catch(function (e) {
                var msg = e.message || 'Error';
                cargar();
                setTimeout(function () {
                    alert('Se guardaron ' + hechos + ' de ' + tareas.length + ' cruces. El siguiente falló: ' + msg);
                }, 600);
            });
        }
    }

    function importarExtracto(file) {
        if (!file || !cfg.importarExtractoUrl) return;
        overlay(true, 'Importando extracto…');
        var fd = new FormData();
        fd.append('empresa_id', cfg.empresaId);
        fd.append('cuentacaja_id', cfg.cuentacajaId);
        fd.append('archivo', file);
        fetch(cfg.importarExtractoUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo importar');
            document.getElementById('estado-cruce').textContent =
                'Import ' + (data.formato || '') + ': ' + (data.filas || 0) + ' fila(s).';
            cargar();
        }).catch(function (e) {
            overlay(false);
            alert(e.message || 'Error');
        });
    }

    function cerrarPeriodo() {
        if (!confirm('¿Cerrar el período ' + String(cfg.mes).padStart(2, '0') + '/' + cfg.anio + ' para esta cuenta?')) return;
        overlay(true, 'Cerrando período…');
        var fd = new FormData();
        fd.append('empresa_id', cfg.empresaId);
        fd.append('cuentacaja_id', cfg.cuentacajaId);
        fd.append('mes', cfg.mes);
        fd.append('anio', cfg.anio);
        appendEvidenciasAFormData(fd);
        fetch(cfg.cerrarPeriodoUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo cerrar');
            evidenciaPendiente = [];
            periodoCierre = {
                estado: data.estado || 'cerrado',
                cerrado_at: data.cerrado_at || null,
                ejecucion_id: data.ejecucion_id || (periodoCierre && periodoCierre.ejecucion_id) || null
            };
            pintarCierre();
            cargarEvidencias();
            overlay(false);
        }).catch(function (e) {
            overlay(false);
            alert(e.message || 'Error');
        });
    }

    function reabrirPeriodo() {
        if (!confirm('¿Reabrir el período?')) return;
        overlay(true, 'Reabriendo…');
        var body = new URLSearchParams();
        body.set('empresa_id', cfg.empresaId);
        body.set('cuentacaja_id', cfg.cuentacajaId);
        body.set('mes', cfg.mes);
        body.set('anio', cfg.anio);
        fetch(cfg.reabrirPeriodoUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo reabrir');
            periodoCierre = {
                estado: data.estado || 'borrador',
                ejecucion_id: data.ejecucion_id || (periodoCierre && periodoCierre.ejecucion_id) || null
            };
            pintarCierre();
            overlay(false);
        }).catch(function (e) {
            overlay(false);
            alert(e.message || 'Error');
        });
    }

    function aprobarPeriodo() {
        if (!cfg.aprobarPeriodoUrl) return;
        if (!confirm('¿Aprobar el cierre del período? Queda listo para auditoría.')) return;
        overlay(true, 'Aprobando…');
        var fd = new FormData();
        fd.append('empresa_id', cfg.empresaId);
        fd.append('cuentacaja_id', cfg.cuentacajaId);
        fd.append('mes', cfg.mes);
        fd.append('anio', cfg.anio);
        appendEvidenciasAFormData(fd);
        fetch(cfg.aprobarPeriodoUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo aprobar');
            evidenciaPendiente = [];
            periodoCierre = {
                estado: data.estado || 'aprobado',
                aprobado_at: data.aprobado_at || null,
                ejecucion_id: data.ejecucion_id || (periodoCierre && periodoCierre.ejecucion_id) || null
            };
            pintarCierre();
            cargarEvidencias();
            overlay(false);
        }).catch(function (e) {
            overlay(false);
            alert(e.message || 'Error');
        });
    }

    function exportar() {
        window.location.href = cfg.exportarUrl + queryTablero();
    }

    function guardarModo() {
        var sel = document.getElementById('select-modo-workspace');
        if (!sel || !cfg.guardarModoUrl) return;
        var body = new URLSearchParams();
        body.set('empresa_id', cfg.empresaId);
        body.set('modo', sel.value);
        fetch(cfg.guardarModoUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo guardar el modo');
            prefs = data.preferencias || prefs;
            cfg.preferencias = prefs;
            var ayuda = document.getElementById('ayuda-modo');
            if (ayuda) ayuda.textContent = prefs.ayuda || '';
            var btnTraer = document.getElementById('btn-traer-banco');
            if (btnTraer) {
                btnTraer.className = 'btn btn-sm ' + (prefs.traer_banco_destacado ? 'btn-primary' : 'btn-outline-primary');
            }
            if (prefs.incluir_anteriores_default) {
                document.getElementById('incluir-anteriores').checked = true;
            }
            if (prefs.fecha_default_hoy && !fechaFiltro()) {
                var hoy = new Date();
                var yyyy = hoy.getFullYear();
                var mm = String(hoy.getMonth() + 1).padStart(2, '0');
                var dd = String(hoy.getDate()).padStart(2, '0');
                document.getElementById('filtro-fecha').value = yyyy + '-' + mm + '-' + dd;
            }
            if (!data.persistido) {
                alert('Modo aplicado en pantalla. Para guardarlo por empresa hace falta correr la migración de config.');
            }
            cargar();
        }).catch(function (e) {
            alert(e.message || 'Error');
        });
    }

    function esCampoFiltro(el) {
        if (!el) return false;
        var id = el.id || '';
        return id === 'filtro-texto' || id === 'filtro-importe' || id === 'filtro-fecha'
            || id === 'fecha-conciliacion'
            || id === 'codigo-banco-manual' || id === 'consultacuentacaja'
            || id === 'select-modo-workspace' || el.tagName === 'INPUT' || el.tagName === 'SELECT' || el.tagName === 'TEXTAREA';
    }

    function modalBancoAbierto() {
        var modal = document.getElementById('consultacuentacajaModal');
        return !!(modal && (modal.classList.contains('show') || modal.getAttribute('aria-hidden') === 'false'));
    }

    var cambiandoBanco = false;
    var timerBusquedaBanco = null;

    function restaurarBancoActual() {
        var input = document.getElementById('codigo-banco-manual');
        var nombre = document.getElementById('nombre-banco-manual');
        if (input) input.value = cfg.cuentacajaCodigo || '';
        if (nombre) nombre.value = cfg.cuentacajaNombre || '';
    }

    function irABanco(id) {
        id = parseInt(id, 10) || 0;
        if (id <= 0 || id === parseInt(cfg.cuentacajaId, 10)) return;
        var params = new URLSearchParams();
        params.set('empresa_id', String(cfg.empresaId));
        params.set('cuentacaja_id', String(id));
        params.set('mes', String(cfg.mes));
        params.set('anio', String(cfg.anio));
        var fecha = fechaFiltro();
        if (fecha) params.set('fecha', fecha);
        var anteriores = document.getElementById('incluir-anteriores');
        if (anteriores && anteriores.checked) params.set('incluir_anteriores', '1');
        window.location.href = cfg.manualUrl + '?' + params.toString();
    }

    function cambiarBancoPorCodigo() {
        if (cambiandoBanco) return;
        var input = document.getElementById('codigo-banco-manual');
        var nombre = document.getElementById('nombre-banco-manual');
        if (!input || !cfg.cuentacajaPorCodigoUrl) return;
        var codigo = String(input.value || '').trim();
        if (codigo === '') {
            restaurarBancoActual();
            return;
        }
        if (codigo === String(cfg.cuentacajaCodigo || '').trim()) return;
        cambiandoBanco = true;
        var url = cfg.cuentacajaPorCodigoUrl.replace('__CODIGO__', encodeURIComponent(codigo));
        var sep = url.indexOf('?') === -1 ? '?' : '&';
        fetch(url + sep + 'empresa_id=' + encodeURIComponent(cfg.empresaId), {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) {
            return r.json().then(function (data) {
                return { ok: r.ok, data: data || {} };
            }).catch(function () {
                return { ok: false, data: {} };
            });
        }).then(function (res) {
            var id = parseInt(res.data && res.data.id, 10) || 0;
            if (!res.ok || id <= 0) {
                throw new Error((res.data && res.data.error) || 'No hay cuenta de caja con Interbanking para ese código.');
            }
            if (nombre) nombre.value = res.data.nombre || '';
            if (res.data.codigo) input.value = res.data.codigo;
            if (id === parseInt(cfg.cuentacajaId, 10)) {
                cfg.cuentacajaCodigo = res.data.codigo || codigo;
                cfg.cuentacajaNombre = res.data.nombre || '';
                cambiandoBanco = false;
                return;
            }
            irABanco(id);
        }).catch(function (e) {
            cambiandoBanco = false;
            alert(e.message || 'No se encontró el banco.');
            restaurarBancoActual();
            input.focus();
            if (typeof input.select === 'function') input.select();
        });
    }

    function buscarBancos(consulta) {
        var tbody = document.getElementById('datoscuentacaja');
        if (!tbody || !cfg.consultaCuentacajaUrl) return;
        tbody.innerHTML = '<tr><td colspan="10" class="text-muted">Buscando…</td></tr>';
        var body = new URLSearchParams();
        body.set('consulta', consulta || '');
        body.set('empresa_id', String(cfg.empresaId || ''));
        body.set('solo_con_interbanking', '1');
        fetch(cfg.consultaCuentacajaUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': token(),
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json',
                'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (data) {
            tbody.innerHTML = (data && data.data) ? data.data : '<tr><td colspan="10">Sin resultados</td></tr>';
        }).catch(function () {
            tbody.innerHTML = '<tr><td colspan="10" class="text-danger">Error al buscar cuentas.</td></tr>';
        });
    }

    function abrirBusquedaBanco() {
        var empresaHidden = document.getElementById('consultaempresacaja_id');
        var inputBuscar = document.getElementById('consultacuentacaja');
        if (empresaHidden) empresaHidden.value = String(cfg.empresaId || '');
        if (inputBuscar) inputBuscar.value = '';
        if (window.jQuery) window.jQuery('#consultacuentacajaModal').modal('show');
        buscarBancos('');
        if (inputBuscar) window.setTimeout(function () { inputBuscar.focus(); }, 300);
    }

    function navegarLista(delta) {
        var visibles = listaVisible(focoLado);
        if (!visibles.length) {
            focoLado = focoLado === 'c' ? 'b' : 'c';
            visibles = listaVisible(focoLado);
        }
        if (!visibles.length) return;
        var idx = -1;
        for (var i = 0; i < visibles.length; i++) {
            if (visibles[i].hash === focoHash) {
                idx = i;
                break;
            }
        }
        idx = Math.max(0, Math.min(visibles.length - 1, idx + delta));
        if (idx < 0) idx = 0;
        focoHash = visibles[idx].hash;
        pintarDetalle();
        var el = document.querySelector('.js-fila[data-lado="' + focoLado + '"][data-hash="' + focoHash + '"]');
        if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
    }

    function toggleFoco() {
        if (!focoHash) {
            var visibles = listaVisible(focoLado);
            if (!visibles.length) return;
            focoHash = visibles[0].hash;
        }
        seleccionar(focoLado, focoHash, true);
    }

    document.addEventListener('click', function (ev) {
        var chip = ev.target.closest('.cm-chip');
        if (chip) {
            tipoChip = chip.getAttribute('data-tipo') || '';
            document.querySelectorAll('.cm-chip').forEach(function (b) {
                var on = (b.getAttribute('data-tipo') || '') === tipoChip;
                b.classList.toggle('btn-primary', on);
                b.classList.toggle('active', on);
                b.classList.toggle('btn-outline-secondary', !on);
            });
            pintar();
            return;
        }
        var fila = ev.target.closest('.js-fila');
        if (fila) {
            // El tilde (checkbox) suma sin Ctrl: sigue trayendo la contrapartida de cada uno (cheques y transferencias).
            var esTilde = !!ev.target.closest('.js-check');
            seleccionar(fila.getAttribute('data-lado'), fila.getAttribute('data-hash'), !!(ev.ctrlKey || ev.metaKey || esTilde));
            return;
        }
        var btn = ev.target.closest('.js-desconciliar');
        if (!btn) return;
        var esQuitarMarca = !!btn.getAttribute('data-marca-id');
        if (!confirm(esQuitarMarca
            ? '¿Quitar la marca de conciliado? El movimiento vuelve a figurar como pendiente.'
            : '¿Desconciliar este cruce?')) return;
        overlay(true, esQuitarMarca ? 'Quitando marca…' : 'Desconciliando…');
        var body = new URLSearchParams();
        body.set('empresa_id', cfg.empresaId);
        body.set('cuentacaja_id', cfg.cuentacajaId);
        if (esQuitarMarca) {
            body.set('marca_id', btn.getAttribute('data-marca-id'));
        } else if (btn.getAttribute('data-grupo-id')) {
            body.set('grupo_id', btn.getAttribute('data-grupo-id'));
        } else {
            body.set('par_id', btn.getAttribute('data-par-id') || btn.getAttribute('data-id'));
        }
        fetch(cfg.desconciliarUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token(), 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        }).then(function (r) { return r.json(); }).then(function (data) {
            if (!data.ok) throw new Error(data.error || 'No se pudo desconciliar');
            cargar();
        }).catch(function (e) {
            overlay(false);
            alert(e.message || 'Error');
        });
    });

    document.getElementById('btn-conciliar').addEventListener('click', function () { conciliar(false); });
    document.getElementById('btn-sugerir').addEventListener('click', sugerir);
    document.getElementById('btn-traer-banco').addEventListener('click', traerBanco);
    document.getElementById('btn-limpiar-sel').addEventListener('click', limpiarSeleccion);
    document.getElementById('btn-cerrar-periodo').addEventListener('click', cerrarPeriodo);
    document.getElementById('btn-reabrir-periodo').addEventListener('click', reabrirPeriodo);
    var btnAprobar = document.getElementById('btn-aprobar-periodo');
    if (btnAprobar) btnAprobar.addEventListener('click', aprobarPeriodo);
    document.getElementById('input-extracto').addEventListener('change', function (ev) {
        var file = ev.target.files && ev.target.files[0];
        ev.target.value = '';
        if (file) importarExtracto(file);
    });
    var inputEvidencia = document.getElementById('input-evidencia');
    if (inputEvidencia) {
        inputEvidencia.addEventListener('change', function (ev) {
            var files = ev.target.files;
            ev.target.value = '';
            if (files && files.length) adjuntarEvidenciaAhora(files);
        });
    }
    document.getElementById('btn-exportar').addEventListener('click', function (ev) {
        ev.preventDefault();
        exportar();
    });
    document.getElementById('select-modo-workspace').addEventListener('change', guardarModo);

    var codigoBanco = document.getElementById('codigo-banco-manual');
    var btnBuscarBanco = document.getElementById('btn-buscar-banco');
    if (codigoBanco) {
        codigoBanco.addEventListener('keydown', function (ev) {
            if (ev.key === 'F1' || ev.code === 'F1' || ev.keyCode === 112) {
                ev.preventDefault();
                ev.stopPropagation();
                abrirBusquedaBanco();
                return;
            }
            if (ev.key === 'Enter') {
                ev.preventDefault();
                ev.stopPropagation();
                cambiarBancoPorCodigo();
            }
        });
        codigoBanco.addEventListener('blur', function (ev) {
            var dest = ev.relatedTarget;
            if (dest && dest.closest && dest.closest('#btn-buscar-banco')) return;
            cambiarBancoPorCodigo();
        });
    }
    if (btnBuscarBanco) {
        btnBuscarBanco.addEventListener('click', function (ev) {
            ev.preventDefault();
            abrirBusquedaBanco();
        });
    }
    var inputBuscarBanco = document.getElementById('consultacuentacaja');
    if (inputBuscarBanco) {
        inputBuscarBanco.addEventListener('keyup', function () {
            var valor = inputBuscarBanco.value;
            window.clearTimeout(timerBusquedaBanco);
            timerBusquedaBanco = window.setTimeout(function () { buscarBancos(valor); }, 250);
        });
        inputBuscarBanco.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                ev.stopPropagation();
            }
        });
    }
    document.addEventListener('click', function (ev) {
        var elegir = ev.target.closest('#consultacuentacajaModal .eligeconsultacuentacaja');
        if (!elegir) return;
        ev.preventDefault();
        var tr = elegir.closest('tr');
        var celda = tr ? tr.querySelector('.cuentacaja_id') : null;
        var id = parseInt(String(celda ? celda.textContent : '').trim(), 10) || 0;
        if (window.jQuery) window.jQuery('#consultacuentacajaModal').modal('hide');
        if (id > 0) irABanco(id);
    });

    ['filtro-texto', 'filtro-importe'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', pintar);
    });
    var filtroPares = document.getElementById('filtro-pares');
    if (filtroPares) {
        filtroPares.addEventListener('input', pintarPares);
        filtroPares.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') {
                ev.stopPropagation();
                filtroPares.value = '';
                pintarPares();
            } else if (ev.key === 'Enter' || ev.key === 'ArrowDown' || ev.key === 'ArrowUp') {
                // Enter no concilia ni las flechas mueven las grillas mientras se busca un cruce.
                ev.stopPropagation();
                if (ev.key === 'Enter') ev.preventDefault();
            }
        });
    }
    document.getElementById('filtro-fecha').addEventListener('change', function () {
        sincronizarFechaConciliacionDesdeFiltro();
        cargar();
    });
    document.getElementById('solo-pendientes').addEventListener('change', pintar);
    document.getElementById('incluir-anteriores').addEventListener('change', cargar);

    document.addEventListener('keydown', function (ev) {
        if (modalBancoAbierto()) return;
        if (esCampoFiltro(ev.target) && ev.key !== 'Escape' && ev.key !== 'Enter') {
            return;
        }
        if (ev.key === 'Escape') {
            limpiarSeleccion();
            return;
        }
        if (ev.key === 'Enter' && !esCampoFiltro(ev.target)) {
            ev.preventDefault();
            conciliar(false);
            return;
        }
        if (ev.key === 'Enter' && (ev.target.id === 'filtro-texto' || ev.target.id === 'filtro-importe')) {
            ev.preventDefault();
            conciliar(false);
            return;
        }
        if (ev.key === 'ArrowDown') {
            ev.preventDefault();
            navegarLista(1);
            return;
        }
        if (ev.key === 'ArrowUp') {
            ev.preventDefault();
            navegarLista(-1);
            return;
        }
        if (ev.key === ' ' && !esCampoFiltro(ev.target)) {
            ev.preventDefault();
            toggleFoco();
            return;
        }
        if ((ev.key === 's' || ev.key === 'S') && !esCampoFiltro(ev.target) && !ev.ctrlKey && !ev.metaKey) {
            ev.preventDefault();
            sugerir();
            return;
        }
        if ((ev.key === 'a' || ev.key === 'A') && (ev.ctrlKey || ev.metaKey) && !esCampoFiltro(ev.target)) {
            ev.preventDefault();
            seleccionarVisibles(focoLado || 'b');
            return;
        }
        if ((ev.key === 'c' || ev.key === 'C') && !esCampoFiltro(ev.target) && !ev.ctrlKey && !ev.metaKey) {
            focoLado = 'c';
            navegarLista(0);
            return;
        }
        if ((ev.key === 'b' || ev.key === 'B') && !esCampoFiltro(ev.target) && !ev.ctrlKey && !ev.metaKey) {
            focoLado = 'b';
            navegarLista(0);
        }
    });

    // Defaults de modo al abrir
    if (prefs.fecha_default_hoy) {
        var hoy = new Date();
        document.getElementById('filtro-fecha').value = hoy.getFullYear()
            + '-' + String(hoy.getMonth() + 1).padStart(2, '0')
            + '-' + String(hoy.getDate()).padStart(2, '0');
    }
    (function restaurarFiltrosAlCambiarBanco() {
        var params = new URLSearchParams(window.location.search);
        var fecha = params.get('fecha') || '';
        if (/^\d{4}-\d{2}-\d{2}$/.test(fecha)) {
            var elFecha = document.getElementById('filtro-fecha');
            if (elFecha) elFecha.value = fecha;
        }
        if (params.get('incluir_anteriores') === '1') {
            var ant = document.getElementById('incluir-anteriores');
            if (ant) ant.checked = true;
        }
    })();
    sincronizarFechaConciliacionDesdeFiltro();

    cargar();
})();
