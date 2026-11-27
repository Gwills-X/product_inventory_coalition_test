<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InventoryController;

// Redirect root to inventory
Route::get('/', fn() => redirect()->route('inventory.index'));

// Inventory routes
Route::get('/inventory',          [InventoryController::class, 'index'])->name('inventory.index');
Route::get('/inventory/data',     [InventoryController::class, 'data'])->name('inventory.data');
Route::post('/inventory',         [InventoryController::class, 'store'])->name('inventory.store');
Route::put('/inventory/{id}',     [InventoryController::class, 'update'])->name('inventory.update');
Route::delete('/inventory/{id}',  [InventoryController::class, 'destroy'])->name('inventory.destroy');
