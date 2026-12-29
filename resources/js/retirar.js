import { calcularApertura } from './apertura';

// Retirar en una sola pantalla: elegir el lote, poner cuánto y ver antes de guardar qué cajas se abren. Es una ayuda:
// el servidor vuelve a calcular y a comprobar todo. Sin este script quedan a la vista las cantidades de todos los lotes.
const formulario = document.querySelector('[data-retirar]');

const enLista = (partes) => (partes.length > 1 ? `${partes.slice(0, -1).join(', ')} y ${partes.at(-1)}` : partes[0] ?? '');
const numero = (cantidad) => cantidad.toLocaleString('es-EC', { useGrouping: 'always' }).replace(/[\s\u00a0,]/g, '.');
const decir = (cantidad, campo) => `${numero(cantidad)} ${cantidad === 1 ? campo.dataset.singular : campo.dataset.plural}`;

if (formulario) {
    const lotes = [...formulario.querySelectorAll('[data-lote]')];
    const bloques = new Map([...formulario.querySelectorAll('[data-cantidades]')].map((bloque) => [bloque.dataset.cantidades, bloque]));
    const avisos = formulario.querySelector('[data-avisos]');
    const aperturas = formulario.querySelector('[data-aperturas]');
    const boton = formulario.querySelector('[data-retirar-boton]');
    const variosLotes = formulario.querySelector('[data-varios-lotes]');
    const sacarVencido = formulario.querySelector('[data-sacar-vencido]');
    const faltaLote = formulario.querySelector('[data-falta-lote]');
    let varios = lotes.filter((lote) => lote.checked).length > 1;
    let anterior = lotes.find((lote) => lote.checked)?.value ?? null;

    const campos = (loteId) => [...bloques.get(loteId).querySelectorAll('input[type="number"]')];

    const actualizar = () => {
        // Con uno basta un toque para cambiar de lote; con varios se marcan y desmarcan.
        lotes.forEach((lote) => (lote.type = varios ? 'checkbox' : 'radio'));

        const permiteVencidos = ['vencido', 'danado'].includes(formulario.elements.motivo.value);
        lotes.filter((lote) => 'vencido' in lote.dataset).forEach((lote) => {
            lote.disabled = !permiteVencidos;
            lote.checked = lote.checked && permiteVencidos;
        });

        const elegidos = lotes.filter((lote) => lote.checked).map((lote) => lote.value);
        bloques.forEach((bloque, id) => {
            bloque.hidden = !elegidos.includes(id);
            bloque.disabled = bloque.hidden;
            bloque.querySelector('[data-nombre-lote]').hidden = elegidos.length < 2;
        });

        faltaLote.hidden = elegidos.length > 0;
        if (variosLotes) {
            variosLotes.hidden = varios || elegidos.length === 0 || !lotes.some((lote) => !lote.checked && !lote.disabled);
        }
        if (sacarVencido) {
            sacarVencido.hidden = permiteVencidos;
        }

        const abrir = [];
        const totales = new Map();
        const mensajes = [];
        let error = false;

        elegidos.forEach((loteId) => {
            const filas = campos(loteId).map((campo) => ({
                id: Number(campo.dataset.presentacion),
                factor: Number(campo.dataset.factor),
                base: campo.dataset.base === '1',
                saldo: Number(campo.dataset.saldo),
                retiro: Math.max(0, Math.trunc(Number(campo.value)) || 0),
                campo,
            }));
            const base = filas.find((fila) => fila.base);
            const total = filas.reduce((suma, fila) => suma + fila.saldo * fila.factor, 0);
            const pasadas = filas.filter((fila) => !fila.base && fila.retiro > fila.saldo);
            const plan = calcularApertura(filas);
            const cual = elegidos.length > 1 ? `Lote ${bloques.get(loteId).dataset.loteNombre}: ` : '';
            const hayOtro = lotes.some((lote) => !lote.checked && !lote.disabled);

            filas.filter((fila) => fila.retiro > 0).forEach((fila) => {
                const previo = totales.get(fila.id);
                totales.set(fila.id, { campo: fila.campo, factor: fila.factor, cantidad: (previo?.cantidad ?? 0) + fila.retiro });
            });

            if (pasadas.length > 0) {
                error = true;
                mensajes.push(['danger', `${cual}solo hay ${enLista(pasadas.map((fila) => decir(fila.saldo, fila.campo)))}.`]);
            } else if (plan === null) {
                error = true;
                mensajes.push(['danger', `${cual}no alcanza, hay ${decir(total, base.campo)} en total. Baja la cantidad${hayOtro ? ' o saca también de otro lote' : ''}.`]);
            } else if (plan.length > 0) {
                const abiertas = plan.map((apertura) => ({ ...apertura, fila: filas.find((fila) => fila.id === apertura.id) }));
                const quedan = base.saldo + abiertas.reduce((suma, a) => suma + a.cantidad * a.fila.factor, 0) - base.retiro;
                const una = abiertas.length === 1 && abiertas[0].cantidad === 1;
                abrir.push(...abiertas.map((a) => ({ lote_id: loteId, presentacion_id: a.id, cantidad: a.cantidad, campo: a.fila.campo })));
                mensajes.push(['warning', `${cual}se ${una ? 'abrirá' : 'abrirán'} ${enLista(abiertas.map((a) => decir(a.cantidad, a.fila.campo)))}. `
                    + (quedan === 0 ? 'No sobra nada.' : `${quedan === 1 ? 'Quedará' : 'Quedarán'} ${decir(quedan, base.campo)} ${quedan === 1 ? base.campo.dataset.suelta : base.campo.dataset.sueltas}.`)]);
            }
        });

        aperturas.replaceChildren(...abrir.flatMap((apertura, i) => ['lote_id', 'presentacion_id', 'cantidad'].map((campo) => {
            const oculto = document.createElement('input');
            oculto.type = 'hidden';
            oculto.name = `aperturas[${i}][${campo}]`;
            oculto.value = apertura[campo];

            return oculto;
        })));

        const texto = JSON.stringify(mensajes);
        if (avisos.dataset.texto !== texto) {
            avisos.dataset.texto = texto;
            avisos.replaceChildren(...mensajes.map(([tipo, mensaje]) => {
                const aviso = document.createElement('div');
                aviso.className = `alert alert-${tipo}`;
                aviso.textContent = mensaje.charAt(0).toUpperCase() + mensaje.slice(1);

                return aviso;
            }));
        }

        const sacar = enLista([...totales.values()].sort((a, b) => b.factor - a.factor).map((t) => decir(t.cantidad, t.campo)));
        const abiertas = new Map();
        abrir.forEach((a) => abiertas.set(a.presentacion_id, { campo: a.campo, cantidad: (abiertas.get(a.presentacion_id)?.cantidad ?? 0) + a.cantidad }));
        const queAbre = enLista([...abiertas.values()].map((a) => decir(a.cantidad, a.campo)));

        boton.disabled = error || sacar === '';
        boton.textContent = elegidos.length === 0 ? 'Elige el lote'
            : error ? 'No alcanza'
                : sacar === '' ? 'Pon cuánto sacas'
                    : queAbre ? `Abrir ${queAbre} y retirar ${sacar}` : `Retirar ${sacar}`;
    };

    const resumir = () => {
        const motivo = formulario.querySelector('input[name="motivo"]:checked');
        const fecha = formulario.elements.fecha.value;

        formulario.querySelector('[data-resumen-motivo]').textContent = formulario.querySelector(`label[for="${motivo.id}"]`).textContent.trim();
        formulario.querySelector('[data-resumen-fecha]').textContent = fecha === '' ? 'ahora mismo'
            : `el ${fecha.slice(8, 10)}/${fecha.slice(5, 7)}/${fecha.slice(0, 4)} ${fecha.slice(11, 16)}`;
    };

    formulario.addEventListener('change', (evento) => {
        if (evento.target.matches('[data-lote]')) {
            // Al cambiar de lote se conserva lo escrito, si el nuevo tiene esa presentación.
            if (!varios && anterior !== null && anterior !== evento.target.value) {
                const nuevos = campos(evento.target.value);
                campos(anterior).forEach((campo) => {
                    const igual = nuevos.find((nuevo) => nuevo.dataset.presentacion === campo.dataset.presentacion);
                    if (igual) {
                        igual.value = campo.value;
                    }
                });
            }
            anterior = evento.target.value;
        }

        resumir();
        actualizar();
    });
    formulario.addEventListener('input', actualizar);
    // Tocar la casilla selecciona el número: se escribe encima, sin borrar antes el cero.
    formulario.addEventListener('focusin', (evento) => evento.target.matches('input[type="number"]') && evento.target.select());

    variosLotes?.addEventListener('click', () => {
        varios = true;
        actualizar();
        lotes.find((lote) => !lote.checked && !lote.disabled)?.focus();
    });

    sacarVencido?.addEventListener('click', () => {
        const vencidos = lotes.filter((lote) => 'vencido' in lote.dataset);
        formulario.querySelector('input[name="motivo"][value="vencido"]').checked = true;
        lotes.forEach((lote) => (lote.checked = vencidos.length === 1 && lote === vencidos[0]));
        varios = false;
        anterior = vencidos.length === 1 ? vencidos[0].value : null;
        resumir();
        actualizar();
        vencidos[0].focus();
    });

    formulario.addEventListener('submit', () => {
        boton.disabled = true;
        boton.textContent = 'Registrando…';
    });

    // Al volver atrás, el navegador puede restaurar la página con el botón desactivado o con otras casillas marcadas.
    window.addEventListener('pageshow', (evento) => evento.persisted && actualizar());

    resumir();
    actualizar();
}
