<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('share_percent', 6, 2)->default(100)->after('commission_balance');
            $table->decimal('company_share_percent', 6, 2)->default(5)->after('share_percent');
            $table->decimal('session_commission_percent', 6, 2)->default(3)->after('company_share_percent');
            $table->string('secure_code', 12)->nullable()->after('session_commission_percent')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['share_percent', 'company_share_percent', 'session_commission_percent', 'secure_code']);
        });
    }
};
