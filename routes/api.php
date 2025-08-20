<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/statics/sales', [SaleController::class, 'statics']);
    Route::apiResource('products', ProductController::class);

    Route::get('/sales/product/{id}', [SaleController::class, 'salesByProduct']);

    Route::apiResource('sales', SaleController::class);
    Route::apiResource('expenses', ExpenseController::class);
    Route::get('/report', [ReportController::class, 'index']);

    Route::get('/report/products', [ReportController::class, 'downloadProductsReport']);
    Route::get('/report/sales', [ReportController::class, 'downloadSalesReport']);
    Route::get('/report/expenses', [ReportController::class, 'downloadExpensesReport']);
});
