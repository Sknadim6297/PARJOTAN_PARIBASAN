<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tour_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id', 10)->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 255);
            $table->string('destination', 255);
            $table->string('category', 24);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('nights');
            $table->date('departure_date');
            $table->date('return_date');
            $table->unsignedBigInteger('price_per_person_paise');
            $table->decimal('gst_percentage', 5, 2);
            $table->unsignedBigInteger('gst_amount_paise');
            $table->unsignedBigInteger('total_price_paise');
            $table->unsignedInteger('seat_capacity');
            $table->json('facilities')->nullable();
            $table->text('accommodation_details')->nullable();
            $table->text('transportation_details')->nullable();
            $table->text('inclusions')->nullable();
            $table->text('exclusions')->nullable();
            $table->string('status', 24)->default('inactive');
            $table->timestamps();
            $table->index(['category', 'status']);
            $table->index(['departure_date', 'id']);
        });

        Schema::create('tour_package_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tour_package_id')->constrained('tour_packages')->cascadeOnDelete();
            $table->string('path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->boolean('is_cover')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['tour_package_id', 'is_cover']);
        });

        Schema::create('tour_package_itineraries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tour_package_id')->constrained('tour_packages')->cascadeOnDelete();
            $table->unsignedSmallInteger('day_number');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['tour_package_id', 'day_number']);
        });

        DB::table('public_id_sequences')->insert(['prefix' => 'PPTR', 'next_number' => 100001]);
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_package_itineraries');
        Schema::dropIfExists('tour_package_images');
        Schema::dropIfExists('tour_packages');
        DB::table('public_id_sequences')->where('prefix', 'PPTR')->delete();
    }
};
