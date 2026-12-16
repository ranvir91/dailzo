<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role');
        });

        // The single old ADMIN role becomes SUPERADMIN (full access, manages
        // other admin/staff accounts) — see User::isSuperAdmin(). New
        // restricted accounts going forward use the new STAFF role instead
        // (see User::isStaff()).
        DB::table('users')->where('role', 'ADMIN')->update(['role' => 'SUPERADMIN']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'SUPERADMIN')->update(['role' => 'ADMIN']);
        DB::table('users')->where('role', 'STAFF')->update(['role' => 'ADMIN']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
