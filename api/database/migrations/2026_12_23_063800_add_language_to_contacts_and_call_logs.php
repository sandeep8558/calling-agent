<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('preferred_language', 80)->nullable()->after('company');
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->string('language', 80)->nullable()->after('contact_name');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn('preferred_language');
        });

        Schema::table('call_logs', function (Blueprint $table) {
            $table->dropColumn('language');
        });
    }
};
