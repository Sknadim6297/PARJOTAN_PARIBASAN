<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('franchises', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('master_franchise_id')->constrained('master_franchises')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('mobile', 24);
            $table->string('address', 500);
            $table->string('city', 100);
            $table->string('state', 100);
            $table->char('pin_code', 6);
            $table->date('registration_date');
            $table->string('status', 24)->default('active');
            $table->timestamps();
            $table->index(['master_franchise_id', 'status']);
            $table->index(['registration_date', 'id']);
        });

        DB::table('public_id_sequences')->insert(['prefix' => 'PPFR', 'next_number' => 100001]);
    }

    public function down(): void
    {
        Schema::dropIfExists('franchises');
        DB::table('public_id_sequences')->where('prefix', 'PPFR')->delete();
    }
};
