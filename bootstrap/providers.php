<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use Native\Desktop\NativeServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    NativeServiceProvider::class,
];
