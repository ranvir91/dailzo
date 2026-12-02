<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Products inherit their GST rate from their category by default (see
    // categories.tax_rate). This lets a specific product override that —
    // e.g. a medicated soap taxed at 18% sitting in a category that's
    // normally 5% — without moving it to a different category or changing
    // the rate for every other product in it. Null = no override, inherit
    // as before; see Product::getTaxRateAttribute().
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('tax_rate_override', 5, 2)->nullable()->after('hsn_sac_code');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('tax_rate_override');
        });
    }
};
