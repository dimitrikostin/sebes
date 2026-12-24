<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Все прикладные данные лежат в столбцах payload / wrapped_* / sealed_* и зашифрованы.
 * Открытыми остаются только случайные идентификаторы, даты и связь «запись журнала — счёт».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('lookup', 64)->unique();
            $table->text('wrapped_dek');
            $table->text('wrapped_amk')->nullable();
            $table->text('sealed_key');
            $table->text('payload');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->text('payload');
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->text('payload');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('logs', function (Blueprint $table) {
            $table->bigIncrements('seq');
            $table->ulid('id')->unique();
            $table->boolean('is_global')->default(false);
            $table->text('payload');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('log_accounts', function (Blueprint $table) {
            $table->ulid('log_id');
            $table->ulid('account_id')->index();
            $table->primary(['log_id', 'account_id']);
            $table->foreign('log_id')->references('id')->on('logs')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_accounts');
        Schema::dropIfExists('logs');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('users');
    }
};
