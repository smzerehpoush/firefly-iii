<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('recurrences', static function (Blueprint $table): void {
            $table->string('calendar', 12)->default('gregorian');
        });
    }

    public function down(): void
    {
        Schema::table('recurrences', static function (Blueprint $table): void {
            $table->dropColumn('calendar');
        });
    }
};
