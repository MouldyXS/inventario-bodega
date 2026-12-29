// Mismo cálculo que App\Services\PlanApertura (que es el que decide): qué cajas se abren para sacar unidades sueltas.
// `filas` son las presentaciones de un lote: { id, factor, base, saldo, retiro }. Devuelve [{ id, cantidad }], o null
// si el lote no alcanza.
export const calcularApertura = (filas) => {
    const base = filas.find((fila) => fila.base);
    const abrir = [];
    let faltan = base.retiro - base.saldo;

    filas
        .filter((fila) => !fila.base)
        .sort((a, b) => a.factor - b.factor || a.id - b.id)
        .forEach((fila) => {
            const disponibles = fila.saldo - fila.retiro;

            if (faltan <= 0 || disponibles <= 0) {
                return;
            }

            const cantidad = Math.min(disponibles, Math.ceil(faltan / fila.factor));
            abrir.push({ id: fila.id, cantidad });
            faltan -= cantidad * fila.factor;
        });

    return faltan > 0 ? null : abrir;
};
