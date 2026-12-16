<?php

/*
|--------------------------------------------------------------------------
| Fotos de una solicitud
|--------------------------------------------------------------------------
|
| Una sola fuente para los límites: el controlador
| (App\Http\Controllers\Employee\FotoSolicitudController) los valida y la
| pantalla (Alpine) los usa para avisar antes de enviar.
|
*/

return [

    // Peso máximo por foto, en KB (5 MB).
    'max_kb' => 5120,

    // Formatos permitidos (extensiones).
    'formatos' => ['jpg', 'jpeg', 'png', 'webp'],

    // La solicitud necesita al menos estas fotos: el envío que no la deja en el mínimo se rechaza.
    'min_por_solicitud' => 5,

    // Tope de fotos por solicitud.
    'max_por_solicitud' => 40,

    // Tope por envío. PHP descarta en silencio lo que pasa de max_file_uploads (20 por defecto).
    'max_por_envio' => 20,
];
