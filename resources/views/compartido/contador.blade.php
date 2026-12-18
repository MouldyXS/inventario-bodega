{{--
    Total de un listado con filtro dinámico (dentro del @fragment 'resultados'): lo lee resources/js/app.js para
    anunciarlo a los lectores de pantalla. El texto es visible pero aria-hidden: el anuncio va en la región viva.
    Uso: @include('compartido.contador', ['total' => $x->total(), 'singular' => 'producto', 'plural' => 'productos'])
--}}
<p class="small text-body-secondary mb-2" data-contador data-total="{{ $total }}" aria-hidden="true">{{ number_format($total, 0, ',', '.') }} {{ $total === 1 ? $singular : $plural }}</p>
