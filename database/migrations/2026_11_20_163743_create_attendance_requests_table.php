<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
    Schema::create('attendance_requests', function (Blueprint $table) {

        $table->id();

        $table->foreignId('attendance_id')
              ->constrained()
              ->onDelete('cascade');

        $table->time('requested_clock_in');

        $table->time('requested_clock_out');

        $table->text('note');

        $table->tinyInteger('status')
              ->default(0);

        $table->timestamps();
    });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_requests');
    }
};
