<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('colour', 7);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('create unique index brands_name_lower_unique on brands (lower(name))');

        Schema::create('brand_member', function (Blueprint $table) {
            $table->foreignUuid('brand_id')->constrained('brands');
            $table->foreignUuid('member_id')->constrained('members');
            $table->foreignUuid('granted_by')->constrained('members');
            $table->timestampTz('created_at');

            $table->primary(['brand_id', 'member_id']);
            $table->index('member_id');
        });
    }
};
