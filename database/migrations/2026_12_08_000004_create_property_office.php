<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('property_units', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('address', 500)->nullable();
            $table->timestamps();
            $table->unique(['user_group_id', 'name']);
        });
        Schema::create('property_tenants', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('phone', 40)->nullable();
            $table->timestamps();
        });
        Schema::create('property_leases', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('property_units')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('property_tenants')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('first_due_on');
            $table->unsignedTinyInteger('due_day');
            $table->bigInteger('monthly_rent');
            $table->bigInteger('deposit_due');
            $table->bigInteger('opening_debt')->default(0);
            $table->bigInteger('opening_deposit')->default(0);
            $table->unsignedInteger('bank_id');
            $table->unsignedInteger('rent_account_id');
            $table->unsignedInteger('deposit_account_id');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['unit_id', 'starts_on', 'ends_on']);
        });
        Schema::create('property_checks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained('property_leases')->cascadeOnDelete();
            $table->string('number', 57);
            $table->string('purpose', 12);
            $table->date('due_on');
            $table->bigInteger('amount');
            $table->string('status', 12)->default('pending');
            $table->timestamps();
            $table->unique(['lease_id', 'number']);
        });
        Schema::create('property_movements', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lease_id')->constrained('property_leases')->cascadeOnDelete();
            $table->foreignId('check_id')->nullable()->constrained('property_checks')->nullOnDelete();
            $table->uuid('reference')->unique();
            $table->string('fingerprint', 64);
            $table->string('kind', 12);
            $table->date('occurred_on');
            $table->bigInteger('rent');
            $table->bigInteger('deposit');
            $table->bigInteger('charge');
            $table->unsignedInteger('transaction_group_id')->nullable()->unique();
            $table->boolean('adopted')->default(false);
            $table->string('description', 200);
            $table->unsignedInteger('created_by');
            $table->timestamp('voided_at')->nullable();
            $table->unsignedInteger('voided_by')->nullable();
            $table->string('void_reason', 200)->nullable();
            $table->timestamps();
            $table->index(['lease_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_movements');
        Schema::dropIfExists('property_checks');
        Schema::dropIfExists('property_leases');
        Schema::dropIfExists('property_tenants');
        Schema::dropIfExists('property_units');
    }
};
