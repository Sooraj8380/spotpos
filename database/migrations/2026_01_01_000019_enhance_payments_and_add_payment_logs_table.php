<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('token_id')
                ->nullable()
                ->after('order_id')
                ->constrained('tokens')
                ->nullOnDelete();
            $table->string('token_number', 30)->nullable()->after('token_id')->index();
            $table->string('idempotency_key', 64)->nullable()->after('token_number')->unique();

            $table->decimal('fee_amount', 12, 2)->default(0.00)->after('amount');
            $table->decimal('tax_amount', 12, 2)->default(0.00)->after('fee_amount');
            $table->string('gateway_mode', 16)->default('test')->after('currency');

            $table->string('vpa', 120)->nullable()->after('payment_method');
            $table->string('bank', 64)->nullable()->after('vpa');
            $table->string('wallet', 64)->nullable()->after('bank');
            $table->string('card_network', 32)->nullable()->after('wallet');
            $table->string('card_last4', 4)->nullable()->after('card_network');
            $table->string('card_type', 20)->nullable()->after('card_last4');
            $table->string('acquirer_rrn', 64)->nullable()->after('card_type')->index();
            $table->string('acquirer_upi_txn_id', 64)->nullable()->after('acquirer_rrn');
            $table->string('acquirer_auth_code', 64)->nullable()->after('acquirer_upi_txn_id');
            $table->string('payer_email', 150)->nullable()->after('acquirer_auth_code');
            $table->string('payer_contact', 30)->nullable()->after('payer_email');

            $table->string('gateway_status', 30)->nullable()->after('status');
            $table->boolean('captured')->default(false)->after('gateway_status');
            $table->timestamp('captured_at')->nullable()->after('captured');
            $table->timestamp('razorpay_created_at')->nullable()->after('captured_at');

            $table->string('error_code', 80)->nullable()->after('failure_reason');
            $table->string('error_source', 50)->nullable()->after('error_code');
            $table->string('error_step', 50)->nullable()->after('error_source');
            $table->string('error_reason', 120)->nullable()->after('error_step');
        });

        Schema::create('payment_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('source', 40)->index();
            $table->string('event_type', 80)->index();
            $table->string('razorpay_event_id', 100)->nullable()->unique();
            $table->string('razorpay_order_id', 100)->nullable()->index();
            $table->string('razorpay_payment_id', 100)->nullable()->index();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_logs');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['token_id']);
            $table->dropUnique(['idempotency_key']);
            $table->dropIndex(['token_number']);
            $table->dropIndex(['acquirer_rrn']);
            $table->dropColumn([
                'token_id',
                'token_number',
                'idempotency_key',
                'fee_amount',
                'tax_amount',
                'gateway_mode',
                'vpa',
                'bank',
                'wallet',
                'card_network',
                'card_last4',
                'card_type',
                'acquirer_rrn',
                'acquirer_upi_txn_id',
                'acquirer_auth_code',
                'payer_email',
                'payer_contact',
                'gateway_status',
                'captured',
                'captured_at',
                'razorpay_created_at',
                'error_code',
                'error_source',
                'error_step',
                'error_reason',
            ]);
        });
    }
};
