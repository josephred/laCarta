{{-- Fuentes, hoja de estilos del sistema de diseño y piezas de interfaz compartidas. Incluir en <head>. --}}
<meta name="theme-color" content="#F7F7F5">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400..600&family=Newsreader:opsz,wght@6..72,500&display=swap" rel="stylesheet">
<link href="{{ asset('css/lacarta.css') }}?v={{ filemtime(public_path('css/lacarta.css')) }}" rel="stylesheet">
<script src="{{ asset('js/lacarta-ui.js') }}?v={{ filemtime(public_path('js/lacarta-ui.js')) }}"></script>
