<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('franchise_registration_fee_obligations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('franchise_id')->unique()->constrained('franchises')->restrictOnDelete();
            $table->char('currency', 3)->default('INR');
            $table->unsignedBigInteger('base_fee_paise');
            $table->decimal('gst_rate', 5, 2);
            $table->unsignedBigInteger('gst_amount_paise');
            $table->unsignedBigInteger('total_amount_paise');
            $table->unsignedBigInteger('approved_amount_paise')->default(0);
            $table->string('payment_status', 24)->default('payment_pending');
            $table->date('registration_date');
            $table->timestamp('payment_completed_at')->nullable();
            $table->timestamps();
            $table->index(['payment_status', 'id']);
        });

        Schema::create('franchise_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('franchise_id')->unique()->constrained('franchises')->restrictOnDelete();
            $table->string('status', 24)->default('inactive');
            $table->timestamp('activated_at')->nullable();
            $table->unsignedSmallInteger('validity_duration_months')->default(36);
            $table->date('validity_start_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        Schema::create('franchise_payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('payment_id')->unique();
            $table->foreignId('franchise_id')->constrained('franchises')->restrictOnDelete();
            $table->foreignId('obligation_id')->constrained('franchise_registration_fee_obligations')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paise');
            $table->char('currency', 3)->default('INR');
            $table->string('payment_method', 24);
            $table->string('transaction_reference', 120)->nullable();
            $table->date('payment_date');
            $table->string('proof_path', 500)->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->string('status', 24)->default('pending_approval');
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->string('receipt_number', 64)->nullable()->unique();
            $table->string('idempotency_key', 120)->unique();
            $table->timestamps();
            $table->index(['franchise_id', 'status', 'id']);
            $table->index(['obligation_id', 'status']);
        });

        // Backfill only the financial obligation and inactive membership metadata.
        // No payment or receipt is fabricated for existing accounts.
        DB::table('franchises')->orderBy('id')->each(function (object $franchise): void {
            $obligationId = DB::table('franchise_registration_fee_obligations')->insertGetId([
                'franchise_id' => $franchise->id,
                'currency' => 'INR',
                'base_fee_paise' => 4237288,
                'gst_rate' => 18.00,
                'gst_amount_paise' => 762712,
                'total_amount_paise' => 5000000,
                'approved_amount_paise' => 0,
                'payment_status' => 'payment_pending',
                'registration_date' => $franchise->registration_date,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('franchise_memberships')->insert([
                'franchise_id' => $franchise->id,
                'status' => 'inactive',
                'validity_duration_months' => 36,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            // Keep static analysers aware that the generated key is intentionally unused.
            unset($obligationId);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_payment_transactions');
        Schema::dropIfExists('franchise_memberships');
        Schema::dropIfExists('franchise_registration_fee_obligations');
    }
};
