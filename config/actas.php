<?php

/**
 * Datos de la organización que aparecen impresos en el acta.
 * Antes estaban escritos a mano dentro de useActaPdfGenerator.js.
 * Cámbialos aquí y se actualizan todas las actas nuevas y reimpresas.
 */
return [
    'organizacion' => [
        'nombre'    => 'Islas de Paz Perú',
        'ruc'       => '20600630769',
        'tipo'      => 'Organización no Gubernamental',
        'direccion' => 'Jr. Faustino Sánchez Carrión N° 117, Amarilis - Huánuco',
        // Ruta dentro de /public. Si el archivo no existe, se omite el logo.
        'logo'      => 'images/logo.png',
    ],

    'tipos_uso' => [
        'personal'     => 'La entrega - recepción es a título personal/familiar.',
        'comunidad'    => 'La entrega - recepción es para uso de varias familias y/o comunidad.',
        'capacitacion' => 'La entrega - recepción es para la realización de trabajos en promotoría / asesoría / capacitación.',
        'operativo'    => 'La entrega - recepción es para actividades operativas del personal.',
    ],
];
