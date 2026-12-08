<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('property_leases', static function (Blueprint $table): void {
            $table->boolean('automatic_rent')->default(true);
            $table->boolean('opening_deposit_known')->default(true);
            $table->date('imported_on')->nullable();
        });
        Schema::table('property_movements', static function (Blueprint $table): void {
            $table->bigInteger('unallocated')->default(0);
        });
        Schema::create('property_legacy_imports', static function (Blueprint $table): void {
            $table->foreignId('user_group_id')->primary()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('revision');
            $table->string('fingerprint', 64);
            $table->longText('snapshot');
            $table->text('result');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_legacy_imports');
        Schema::table('property_movements', static function (Blueprint $table): void {
            $table->dropColumn('unallocated');
        });
        Schema::table('property_leases', static function (Blueprint $table): void {
            $table->dropColumn(['automatic_rent', 'opening_deposit_known', 'imported_on']);
        });
    }
};
