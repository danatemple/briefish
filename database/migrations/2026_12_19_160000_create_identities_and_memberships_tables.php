<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_identities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained();
            $table->string('provider', 50);
            $table->string('provider_tenant');
            $table->string('provider_subject');
            $table->timestampsTz();

            $table->unique(['provider', 'provider_tenant', 'provider_subject']);
        });

        Schema::create('memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained();
            $table->foreignUuid('tenant_id')->constrained();
            $table->string('status', 20);
            $table->foreignUuid('invited_by')->nullable()->constrained('users');
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('last_entered_at')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'tenant_id']);
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('user_identities');
    }
};
