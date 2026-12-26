<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether the install script of the egg runs on a change to this game. Every game that is there keeps running it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eggsx_games', function (Blueprint $table): void {
            $table->string('install', 10)->default('always');
        });
    }

    public function down(): void
    {
        // The table itself goes with the migration that made it.
    }
};
