<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('url')->nullable()->after('image_url');
            $table->text('description')->nullable()->after('url');
            $table->decimal('stars', 3, 2)->nullable()->after('description'); // e.g. 0.00 - 5.00
            $table->json('reviews')->nullable()->after('stars'); // was unsignedInteger
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['url', 'description', 'stars', 'reviews']);
        });
    }
};