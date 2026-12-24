<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The links to servers, eggs and users need a moment in which nobody holds those tables. The whole panel would stand behind a long wait for that,
 * so it is given up after 20 seconds, nothing half made stays, and the installation can be tried again.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->patient(function (): void {
            try {
                $this->make();
            } catch (Throwable $why) {
                $this->drop();
                throw $why;
            }
        });
    }

    public function down(): void
    {
        $this->patient($this->drop(...));
    }

    private function patient(Closure $do): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $do();

            return;
        }
        $before = (int) DB::selectOne('SELECT @@SESSION.lock_wait_timeout AS seconds')->seconds;
        DB::statement('SET SESSION lock_wait_timeout = 20');
        try {
            $do();
        } finally {
            DB::statement("SET SESSION lock_wait_timeout = $before");
        }
    }

    private function make(): void
    {
        // What the owner offers: one egg, dressed for people.
        Schema::create('eggsx_games', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('egg_id')->unique();
            $table->boolean('shown')->default(false);
            $table->string('name', 60)->nullable();
            $table->string('text', 200)->nullable();
            $table->string('kind', 40)->nullable();
            $table->string('drawing', 20)->nullable();
            $table->mediumText('picture')->nullable();
            $table->string('picture_mark', 16)->nullable();
            $table->unsignedInteger('memory')->default(0);
            $table->unsignedInteger('disk')->default(0);
            $table->json('ports');
            $table->json('asked');
            $table->json('hidden');
            $table->json('only');
            $table->timestamps();
            $table->foreign('egg_id')->references('id')->on('eggs')->cascadeOnDelete();
        });

        // The games that are or were on a server.
        Schema::create('eggsx_kept', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('egg_id')->nullable();
            $table->string('name');
            $table->string('state', 10);
            $table->boolean('origin')->default(false);
            $table->text('startup');
            $table->string('image');
            $table->text('variables');
            $table->json('ports');
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('kept_at')->nullable();
            $table->timestamps();
            $table->index(['server_id', 'state']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('egg_id')->references('id')->on('eggs')->nullOnDelete();
        });

        Schema::create('eggsx_changes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('user_name');
            $table->string('kind', 10);
            $table->string('files', 10);
            $table->string('status', 10);
            $table->boolean('undoing')->default(false);
            $table->string('step', 10);
            $table->json('steps');
            $table->unsignedInteger('tick')->default(0);
            $table->string('from_name');
            $table->string('to_name');
            $table->mediumText('data');
            $table->string('note', 20)->nullable();
            $table->boolean('cancel')->default(false);
            $table->timestamps();
            $table->timestamp('finished_at')->nullable();
            $table->index(['server_id', 'status']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    private function drop(): void
    {
        Schema::dropIfExists('eggsx_changes');
        Schema::dropIfExists('eggsx_kept');
        Schema::dropIfExists('eggsx_games');
    }
};
