{{-- Lleva a Retirar con este $lote marcado y, si ya venció, con su motivo puesto. --}}
<a href="{{ route('salidas.create', ['producto' => $lote->producto_id, 'lote' => $lote->id, 'motivo' => $urgencia === \App\Enums\UrgenciaCaducidad::Vencido ? 'vencido' : null]) }}"
   class="btn btn-outline-primary">Retirar<span class="visually-hidden"> {{ $lote->producto->nombre }}, lote {{ $lote->etiqueta() }}</span></a>
