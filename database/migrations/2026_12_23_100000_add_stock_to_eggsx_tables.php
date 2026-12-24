<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Only tables of ours are touched here, so the panel waits for nothing. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eggsx_kept', function (Blueprint $table): void {
            // By chance, so that a folder left over from another time is never taken for this one.
            $table->string('folder', 80)->nullable();
            // What was in it when it was put away.
            $table->mediumText('stock')->nullable();
            // Who wants it deleted.
            $table->unsignedInteger('deleted_by')->nullable();
        });
        DB::table('eggsx_kept')->update(['folder' => DB::raw("CONCAT('.games/', id)")]);
        Schema::table('eggsx_changes', function (Blueprint $table): void {
            $table->boolean('moved')->default(false);
        });
        // Five drawings have become others.
        foreach (['islands' => 'harbour', 'stars' => 'station', 'road' => 'stadium', 'desert' => 'cave', 'waves' => 'workshop'] as $was => $is) {
            DB::table('eggsx_games')->where('drawing', $was)->update(['drawing' => $is]);
        }
        DB::table('eggsx_changes')->where('status', 'done')->update(['moved' => true]);
    }

    public function down(): void
    {
        // The tables themselves go with the migration before this one.
    }
};
