<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array<int, string>
     */
    protected $except = [
        'lid_descarga',
        'arba_liq_descarga',
        'anita_aside_menu_id',
        'anita_aside_conteo_hijos',
    ];
}
