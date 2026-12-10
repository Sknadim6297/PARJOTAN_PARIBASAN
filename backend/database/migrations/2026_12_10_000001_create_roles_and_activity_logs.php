<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 32)->unique();
        });
        Schema::create('role_user', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'user_id']);
        });
        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 64);
            $table->timestamp('created_at')->index();
        });
        Schema::create('public_id_sequences', function (Blueprint $table): void {
            $table->string('prefix', 4)->primary();
            $table->unsignedInteger('next_number');
        });
        DB::table('public_id_sequences')->insert(['prefix' => 'PPAD', 'next_number' => 1]);
        DB::table('roles')->insert([
            ['name' => 'admin'],
            ['name' => 'master_franchise'],
            ['name' => 'franchise'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('public_id_sequences');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
    }
};
