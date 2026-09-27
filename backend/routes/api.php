<?php

use Illuminate\Support\Facades\Route;

// Every production endpoint lives under a version prefix. A future v2 gets its
// own file and group; v1 keeps working unchanged.
Route::prefix('v1')->name('v1.')->group(base_path('routes/api/v1.php'));
