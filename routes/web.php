<?php

use Illuminate\Support\Facades\Route;

// Демо-страница статична, поэтому сессии и cookie ей не нужны.
Route::view('/', 'search')->withoutMiddleware('web');
