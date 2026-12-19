<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('impersonation_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('token_hash', 64)->unique();
            $table->foreignUuid('issued_by')->constrained('users');
            $table->foreignUuid('target_user_id')->constrained('users');
            $table->foreignUuid('tenant_id')->constrained();
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('created_at');

            $table->index('tenant_id');
            $table->index('issued_by');
            $table->index('target_user_id');
        });
    }
};
