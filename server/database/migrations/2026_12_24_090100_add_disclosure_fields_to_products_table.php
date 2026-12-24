<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->date('mfg_date')->nullable()->after('tax_rate_override');
            $table->date('expiry_date')->nullable()->after('mfg_date');
            $table->text('warning_message')->nullable()->after('expiry_date');
            $table->string('country_of_origin')->nullable()->after('warning_message');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['mfg_date', 'expiry_date', 'warning_message', 'country_of_origin']);
        });
    }
};
