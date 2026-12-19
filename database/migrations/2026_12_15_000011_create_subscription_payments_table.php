<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('authority_payment_methods')->restrictOnDelete();
            $table->json('method_snapshot')->nullable();
            $table->foreignId('subscription_id')->nullable()->constrained('business_subscriptions')->restrictOnDelete();
            $table->string('reference', 30)->unique();
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->enum('kind', ['manual', 'sslcommerz', 'free']);
            $table->enum('status', ['pending', 'paid', 'review', 'failed', 'cancelled', 'rejected'])->default('pending');
            $table->string('plan_name');
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->enum('billing_cycle', ['Monthly', 'Yearly']);
            $table->unsignedSmallInteger('billing_interval');
            $table->boolean('is_basic_plan')->default(false);
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->enum('requested_actor', ['business_admin', 'authority']);
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->string('payment_reference')->nullable();
            $table->char('method_reference_hash', 64)->nullable()->unique();
            $table->text('payer_note')->nullable();
            $table->text('review_note')->nullable();
            $table->string('payer_name');
            $table->string('payer_email')->nullable();
            $table->string('payer_phone', 40)->nullable();
            $table->text('payer_address')->nullable();
            $table->string('payer_city', 150)->nullable();
            $table->string('payer_country', 100)->nullable();
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            $table->enum('gateway_status', ['not_started', 'starting', 'ready', 'uncertain', 'failed'])->default('not_started');
            $table->text('gateway_credentials')->nullable();
            $table->text('gateway_url')->nullable();
            $table->string('gateway_session_key')->nullable();
            $table->string('gateway_validation_id')->nullable()->unique();
            $table->string('gateway_bank_reference')->nullable();
            $table->decimal('gateway_net_amount', 12, 2)->nullable();
            $table->unsignedTinyInteger('gateway_risk_level')->nullable();
            $table->timestamp('gateway_started_at')->nullable();
            $table->timestamp('gateway_validated_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->erpCommonColumns();
            $table->unique(['business_id', 'request_key']);
            $table->index(['business_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
