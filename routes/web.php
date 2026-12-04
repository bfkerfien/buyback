<?php

use App\Http\Controllers\AppraisalController;
use App\Http\Controllers\AppraisalComparisonController;
use App\Http\Controllers\AdminPricingLookupController;
use App\Http\Controllers\AdminDeploymentController;
use App\Http\Controllers\AppraisalVisibilityController;
use App\Http\Controllers\AdminAppraisalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EveSsoController;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\OreValueController;
use App\Http\Controllers\PayoutRuleController;
use App\Http\Controllers\PiPlannerController;
use App\Http\Controllers\PiLucrativityController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : view('welcome', ['appName' => 'EveBuyback']))->name('home');
Route::get('/ore-values', [OreValueController::class, 'index'])->middleware(['auth', 'active', 'admin'])->name('ore-values.index');
Route::post('/ore-values/pi-taxes', [OreValueController::class, 'updateTaxes'])->middleware(['auth', 'active', 'admin'])->name('ore-values.pi-taxes');
Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'buyback', 'timestamp' => now()->toIso8601String()]))->name('health');
Route::get('/login/eve', [EveSsoController::class, 'redirect'])->name('login.eve');
Route::get('/auth/eve/callback', [EveSsoController::class, 'callback'])->name('auth.eve.callback');
Route::post('/logout', [EveSsoController::class, 'logout'])->middleware('auth')->name('logout');
Route::post('/appraisals', [AppraisalController::class, 'store'])->middleware('throttle:10,1')->name('appraisals.store');
Route::get('/ship-buyback', [AppraisalController::class, 'shipBuyback'])->name('ship-buyback.index');
Route::post('/ship-buyback', [AppraisalController::class, 'storeShipBuyback'])->middleware('throttle:10,1')->name('ship-buyback.store');
Route::get('/q/{token}', [AppraisalController::class, 'show'])->whereAlphaNumeric('token')->name('appraisals.show');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/pi-planner', [PiPlannerController::class, 'index'])->middleware('admin')->name('pi-planner.index');
    Route::post('/pi-planner/p1-buy-rule', [PiPlannerController::class, 'setP1BuyRule'])->middleware('admin')->name('pi-planner.p1-buy-rule');
    Route::get('/admin/pi-lucrativity', [PiLucrativityController::class, 'index'])->middleware('admin')->name('admin.pi-lucrativity.index');
    Route::post('/admin/pi-lucrativity/refresh', [PiLucrativityController::class, 'refresh'])->middleware(['admin', 'throttle:6,1'])->name('admin.pi-lucrativity.refresh');
    Route::get('/admin/pi-lucrativity/runs/{runId}', [PiLucrativityController::class, 'status'])->middleware('admin')->whereNumber('runId')->name('admin.pi-lucrativity.status');
    Route::get('/link-character/eve', [EveSsoController::class, 'linkCharacter'])->name('login.eve.link');
    Route::delete('/appraisals/{quote}', [AppraisalVisibilityController::class, 'destroy'])->whereNumber('quote')->name('appraisals.destroy');
    Route::delete('/appraisals/{quote}/hide', [AppraisalVisibilityController::class, 'hide'])->whereNumber('quote')->name('appraisals.hide');
    Route::post('/admin/banners/{position}', [BannerController::class, 'update'])->middleware('admin')->whereNumber('position')->name('admin.banners.update');
    Route::post('/admin/appraisals/purge', [AdminAppraisalController::class, 'purge'])->middleware('admin')->name('admin.appraisals.purge');
    Route::post('/admin/appraisals/purge-archived', [AdminAppraisalController::class, 'purgeArchived'])->middleware('admin')->name('admin.appraisals.purge-archived');
    Route::post('/admin/deploy', [AdminDeploymentController::class, 'start'])->middleware('admin')->name('admin.deploy.start');
    Route::get('/admin/deploy/status/{runId?}', [AdminDeploymentController::class, 'status'])->middleware(['admin', 'throttle:30,1'])->where('runId', '[0-9]{8}T[0-9]{6}Z-[0-9]+')->name('admin.deploy.status');
    Route::post('/admin/appraisal-comparison', [AppraisalComparisonController::class, 'compare'])->middleware('admin')->name('admin.appraisal-comparison');
    Route::post('/admin/appraisal-comparison/save-item', [AppraisalComparisonController::class, 'saveItemPayout'])->middleware('admin')->name('admin.appraisal-comparison.save-item');
    Route::get('/admin/pricing-lookup/search', [AdminPricingLookupController::class, 'search'])->middleware('admin')->name('admin.pricing-lookup.search');
    Route::get('/admin/pricing-lookup/{typeId}', [AdminPricingLookupController::class, 'show'])->middleware('admin')->whereNumber('typeId')->name('admin.pricing-lookup.show');
    Route::post('/admin/pricing-lookup/{typeId}/depth', [AdminPricingLookupController::class, 'saveDepth'])->middleware('admin')->whereNumber('typeId')->name('admin.pricing-lookup.depth');
    Route::post('/admin/pricing-lookup/{typeId}/payout', [AdminPricingLookupController::class, 'savePayout'])->middleware('admin')->whereNumber('typeId')->name('admin.pricing-lookup.payout');
    Route::post('/admin/appraisals/{quote}/contract', [AppraisalVisibilityController::class, 'markContracted'])->middleware('admin')->whereNumber('quote')->name('admin.appraisals.contract');
    Route::post('/admin/appraisals/{quote}/archive', [AppraisalVisibilityController::class, 'archive'])->middleware('admin')->whereNumber('quote')->name('admin.appraisals.archive');
    Route::post('/admin/appraisals/{quote}/restore', [AppraisalVisibilityController::class, 'restore'])->middleware('admin')->whereNumber('quote')->name('admin.appraisals.restore');
    Route::post('/admin/mineral-pricing', [PayoutRuleController::class, 'storeMineralPricing'])->middleware('admin')->name('admin.mineral-pricing.store');
    Route::post('/admin/ice-pricing', [PayoutRuleController::class, 'storeIcePricing'])->middleware('admin')->name('admin.ice-pricing.store');
    Route::post('/admin/gas-pricing', [PayoutRuleController::class, 'storeGasPricing'])->middleware('admin')->name('admin.gas-pricing.store');
    Route::post('/admin/appraisal-ore-rules', [PayoutRuleController::class, 'storeOre'])->middleware('admin')->name('admin.appraisal-ore-rules.store');
    Route::delete('/admin/appraisal-ore-rules/{typeId}', [PayoutRuleController::class, 'destroyOre'])->middleware('admin')->whereNumber('typeId')->name('admin.appraisal-ore-rules.destroy');
});
