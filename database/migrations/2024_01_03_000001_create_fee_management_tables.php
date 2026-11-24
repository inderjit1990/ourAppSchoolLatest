<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tenant Finance Settings
        Schema::create('tenant_finance_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('currency_code', 3)->default('INR');
            $table->string('currency_symbol', 10)->default('₹');
            $table->unsignedTinyInteger('currency_minor_units')->default(2);
            $table->string('tax_label')->default('Tax');
            $table->string('tax_registration_number')->nullable();
            $table->string('invoice_prefix')->default('INV');
            $table->string('receipt_prefix')->default('RCPT');
            $table->string('credit_note_prefix')->default('CN');
            $table->boolean('auto_apply_advance_credit')->default(true);
            $table->timestamps();
        });

        // 2. Tax Rates
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->integer('rate_bps'); // Basis points: 500 = 5.00%, 1800 = 18.00%
            $table->boolean('is_inclusive')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('tenant_id');
        });

        // 3. Fee Heads
        Schema::create('fee_heads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('code');
            $table->enum('category', ['tuition', 'transport', 'boarding', 'activity', 'deposit', 'other']);
            $table->foreignUuid('tax_rate_id')->nullable()->constrained('tax_rates')->nullOnDelete();
            $table->boolean('is_refundable')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index('tenant_id');
        });

        // 4. Fine Rules
        Schema::create('fine_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->integer('grace_days')->default(0);
            $table->enum('fine_type', ['fixed', 'per_day', 'percentage']);
            $table->bigInteger('fine_value'); // Minor units for fixed/per_day, basis points for percentage
            $table->bigInteger('max_fine_cap')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });

        // 5. Fee Structures
        Schema::create('fee_structures', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('school_class_id')->nullable()->constrained('school_classes')->cascadeOnDelete();
            $table->foreignUuid('fee_head_id')->constrained('fee_heads')->cascadeOnDelete();
            $table->foreignUuid('fine_rule_id')->nullable()->constrained('fine_rules')->nullOnDelete();
            $table->string('name');
            $table->enum('billing_cycle', ['one_time', 'monthly', 'quarterly', 'termly', 'annual']);
            $table->bigInteger('amount'); // In school's selected currency minor units
            $table->date('due_date');
            $table->boolean('is_optional')->default(false);
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'academic_year_id']);
        });

        // 6. Discount Policies
        Schema::create('discount_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->enum('discount_type', ['percentage', 'fixed']);
            $table->bigInteger('value'); // Basis points for percentage, minor units for fixed
            $table->bigInteger('max_discount_cap')->nullable();
            $table->foreignUuid('applicable_fee_head_id')->nullable()->constrained('fee_heads')->nullOnDelete();
            $table->boolean('requires_approval')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('tenant_id');
        });

        // 7. Student Payer Splits
        Schema::create('student_payer_splits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->string('payer_name');
            $table->foreignUuid('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->foreignUuid('fee_head_id')->nullable()->constrained('fee_heads')->nullOnDelete();
            $table->integer('split_percentage_bps')->default(10000); // 10000 = 100.00%
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'student_id']);
        });

        // 8. Student Fee Ledgers
        Schema::create('student_fee_ledgers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('invoice_number');
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUuid('academic_year_id')->constrained('academic_years')->cascadeOnDelete();
            $table->foreignUuid('fee_structure_id')->nullable()->constrained('fee_structures')->nullOnDelete();
            $table->foreignUuid('fee_head_id')->constrained('fee_heads')->cascadeOnDelete();
            $table->foreignUuid('payer_split_id')->nullable()->constrained('student_payer_splits')->nullOnDelete();
            $table->bigInteger('base_amount');
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('tax_amount')->default(0);
            $table->bigInteger('fine_amount')->default(0);
            $table->bigInteger('adjustment_net_amount')->default(0);
            $table->bigInteger('net_payable_amount');
            $table->bigInteger('paid_amount')->default(0);
            $table->date('due_date');
            $table->enum('status', ['unpaid', 'partial', 'paid', 'waived', 'cancelled'])->default('unpaid');
            $table->timestamps();

            $table->unique(['tenant_id', 'invoice_number']);
            $table->index('tenant_id');
            $table->index(['tenant_id', 'student_id']);
            $table->index(['tenant_id', 'status']);
        });

        // 9. Fee Adjustments
        Schema::create('fee_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference_number');
            $table->foreignUuid('student_fee_ledger_id')->constrained('student_fee_ledgers')->cascadeOnDelete();
            $table->enum('adjustment_type', ['discount', 'credit_note', 'debit_note', 'fine_added', 'fine_waived', 'proration_refund']);
            $table->bigInteger('amount'); // Positive minor units
            $table->enum('direction', ['credit', 'debit']);
            $table->text('reason');
            $table->foreignUuid('discount_policy_id')->nullable()->constrained('discount_policies')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'student_fee_ledger_id']);
        });

        // 10. Student Advance Wallets
        Schema::create('student_advance_wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->bigInteger('balance')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'student_id']);
            $table->index('tenant_id');
        });

        // 11. Payments
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('receipt_number');
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUuid('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->foreignUuid('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('payment_mode', ['cash', 'card', 'bank_transfer', 'upi', 'cheque', 'online_gateway', 'advance_wallet']);
            $table->bigInteger('total_amount');
            $table->string('gateway_name')->nullable();
            $table->string('gateway_transaction_id')->nullable();
            $table->string('cheque_number')->nullable();
            $table->enum('cheque_status', ['cleared', 'pending', 'bounced'])->nullable();
            $table->timestamp('paid_at');
            $table->enum('status', ['completed', 'voided', 'refunded'])->default('completed');
            $table->text('void_or_refund_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'receipt_number']);
            $table->index('tenant_id');
            $table->index(['tenant_id', 'student_id']);
        });

        // 12. Payment Allocations
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignUuid('student_fee_ledger_id')->constrained('student_fee_ledgers')->cascadeOnDelete();
            $table->bigInteger('allocated_amount');
            $table->timestamps();

            $table->index(['payment_id', 'student_fee_ledger_id']);
        });

        // 13. Fee Refunds
        Schema::create('fee_refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('refund_number');
            $table->foreignUuid('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignUuid('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignUuid('student_fee_ledger_id')->nullable()->constrained('student_fee_ledgers')->nullOnDelete();
            $table->enum('refund_mode', ['cash', 'bank_transfer', 'gateway_reversal', 'to_advance_wallet']);
            $table->bigInteger('amount');
            $table->text('reason');
            $table->foreignUuid('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('refunded_at');
            $table->timestamps();

            $table->index('tenant_id');
            $table->index(['tenant_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_refunds');
        Schema::dropIfExists('payment_allocations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('student_advance_wallets');
        Schema::dropIfExists('fee_adjustments');
        Schema::dropIfExists('student_fee_ledgers');
        Schema::dropIfExists('student_payer_splits');
        Schema::dropIfExists('discount_policies');
        Schema::dropIfExists('fee_structures');
        Schema::dropIfExists('fine_rules');
        Schema::dropIfExists('fee_heads');
        Schema::dropIfExists('tax_rates');
        Schema::dropIfExists('tenant_finance_settings');
    }
};
