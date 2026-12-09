<?php

use App\Http\Controllers\Api\SourceAnalysisController;
use Illuminate\Support\Facades\Route;

Route::post('/sources/analyze', [SourceAnalysisController::class, 'analyze']);
