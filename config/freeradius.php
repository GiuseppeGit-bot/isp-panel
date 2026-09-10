<?php

return [

    /*
    |--------------------------------------------------------------------------
    | FreeRADIUS
    |--------------------------------------------------------------------------
    |
    | Integrazione esclusivamente in lettura.
    | Il gestionale legge le sessioni dalla tabella radacct.
    |
    */

    'enabled' => env('FREERADIUS_ENABLED', false),

    'connection' => 'freeradius',

];
