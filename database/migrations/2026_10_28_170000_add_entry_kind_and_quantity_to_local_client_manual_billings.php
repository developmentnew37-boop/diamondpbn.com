<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('local_client_manual_billings')) {
            return;
        }

        if (! Schema::hasColumn('local_client_manual_billings', 'entry_kind')) {
            Schema::table('local_client_manual_billings', function (Blueprint $table) {
                $table->string('entry_kind', 16)->default('manual')->after('campaign_no');
            });
        }

        if (! Schema::hasColumn('local_client_manual_billings', 'quantity')) {
            Schema::table('local_client_manual_billings', function (Blueprint $table) {
                $table->unsignedInteger('quantity')->nullable()->after('billing_campaign_type');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('local_client_manual_billings')) {
            return;
        }

        if (Schema::hasColumn('local_client_manual_billings', 'quantity')) {
            Schema::table('local_client_manual_billings', function (Blueprint $table) {
                $table->dropColumn('quantity');
            });
        }

        if (Schema::hasColumn('local_client_manual_billings', 'entry_kind')) {
            Schema::table('local_client_manual_billings', function (Blueprint $table) {
                $table->dropColumn('entry_kind');
            });
        }
    }
};
