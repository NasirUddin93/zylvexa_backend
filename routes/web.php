<?php

use Illuminate\Support\Facades\Route;

// The backend has no public pages: send visitors straight to the admin panel.
Route::redirect('/', '/admin');
