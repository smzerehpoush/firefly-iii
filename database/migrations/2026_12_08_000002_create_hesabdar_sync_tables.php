<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('hesabdar_property_feeds', static function (Blueprint $table): void {
            $table->unsignedBigInteger('user_group_id');
            $table->uuid('source');
            $table->unsignedBigInteger('revision')->default(0);
            $table->primary(['user_group_id', 'source']);
        });
        Schema::create('hesabdar_property_postings', static function (Blueprint $table): void {
            $table->unsignedBigInteger('user_group_id');
            $table->uuid('source');
            $table->string('payment', 64);
            $table->unsignedBigInteger('transaction_group_id');
            $table->string('fingerprint', 64);
            $table->primary(['user_group_id', 'source', 'payment'], 'hesabdar_property_postings_pk');
            $table->unique(['user_group_id', 'transaction_group_id'], 'hesabdar_property_postings_group_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hesabdar_property_postings');
        Schema::dropIfExists('hesabdar_property_feeds');
    }
};
