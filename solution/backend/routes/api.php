<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DomainController;
// 全部业务端点须登录（Bearer token），角色由服务端账号决定；X-Role 自报头无效。
Route::post('/auth/login',[DomainController::class,'login']);
Route::get('/auth/me',[DomainController::class,'me']);
Route::post('/auth/logout',[DomainController::class,'logout']);
Route::get('/calendar',[DomainController::class,'calendar']);
Route::get('/pets',[DomainController::class,'pets']);
Route::get('/rooms',[DomainController::class,'rooms']);
Route::get('/feedings',[DomainController::class,'feedings']);
Route::get('/bookings',[DomainController::class,'index']);
Route::get('/bookings/{id}',[DomainController::class,'show']);
Route::post('/bookings',[DomainController::class,'store']);
Route::post('/bookings/{id}/checkin',[DomainController::class,'checkin']);
Route::post('/bookings/{id}/cancel',[DomainController::class,'cancel']);
Route::post('/bookings/{id}/feeding',[DomainController::class,'feeding']);
Route::post('/bookings/{id}/photo',[DomainController::class,'photo']);
Route::post('/bookings/{id}/extend',[DomainController::class,'extend']);
Route::post('/bookings/{id}/checkout',[DomainController::class,'checkout']);
