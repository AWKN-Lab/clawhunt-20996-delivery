<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('pets', fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('species'),$t->integer('weight_grams'),$t->timestamps()]);
        Schema::create('rooms', fn(Blueprint $t)=>[$t->id(),$t->string('code'),$t->integer('capacity'),$t->integer('nightly_price_cents'),$t->timestamps()]);
        Schema::create('bookings', fn(Blueprint $t)=>[$t->id(),$t->foreignId('pet_id'),$t->foreignId('room_id'),$t->unsignedBigInteger('owner_user_id')->nullable()->index(),$t->date('checkin_date'),$t->date('checkout_date'),$t->string('status'),$t->integer('total_cents')->default(0),$t->timestamps()]);
        Schema::create('feedings', fn(Blueprint $t)=>[$t->id(),$t->foreignId('booking_id'),$t->date('feed_date'),$t->string('meal'),$t->integer('grams'),$t->timestamps()]);
        Schema::create('photo_logs', fn(Blueprint $t)=>[$t->id(),$t->foreignId('booking_id'),$t->string('path'),$t->string('note')->nullable(),$t->timestamps()]);
        Schema::create('app_users', fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('email')->unique(),$t->string('password_hash'),$t->string('role'),$t->timestamps()]);
        Schema::create('api_tokens', fn(Blueprint $t)=>[$t->id(),$t->foreignId('user_id'),$t->string('token_hash')->unique(),$t->timestamp('expires_at')->nullable(),$t->timestamps()]);
        Schema::create('audit_logs', fn(Blueprint $t)=>[$t->id(),$t->string('actor'),$t->string('action'),$t->string('result'),$t->timestamps()]);
    }
    public function down(): void { foreach(['api_tokens','app_users','photo_logs','feedings','bookings','rooms','pets','audit_logs'] as $t) Schema::dropIfExists($t); }
};
