<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!DB::table('transaction_currencies')->where('code', 'IRT')->exists()) {
            DB::table('transaction_currencies')->insert([
                'code' => 'IRT', 'name' => 'تومان', 'symbol' => 'تومان', 'decimal_places' => 0,
                'enabled' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Schema::table('recurrences_repetitions', static function (Blueprint $table): void {
            $table->string('solar_month_day', 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recurrences_repetitions', static function (Blueprint $table): void {
            $table->dropColumn('solar_month_day');
        });
        // Keep currency definitions and historical transactions during a rollback.
    }
};
