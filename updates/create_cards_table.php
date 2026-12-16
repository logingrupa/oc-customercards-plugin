<?php

declare(strict_types=1);

namespace Logingrupa\CustomerCards\Updates;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use October\Rain\Database\Updates\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('logingrupa_customercards_cards', static function (Blueprint $table): void {
            $table->uuid('serial')->primary();
            $table->string('provider', 80);
            $table->unsignedBigInteger('user_id');
            $table->unique(['provider', 'user_id']);
            $table->string('number', 20)->unique();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('logingrupa_customercards_cards');
    }
};
