<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email');
            $table->string('status', 20);
            $table->string('kind', 20)->default('person');
            $table->boolean('is_freelancer')->default(false);
            $table->decimal('capacity_hours', 4, 2)->nullable();
            $table->date('start_on')->nullable();
            $table->timestampTz('joined_at')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->timestampsTz();

            $table->index('email');
            $table->index('status');
        });
    }
};
