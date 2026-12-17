<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('film_packages') && !Schema::hasColumn('film_packages', 'payment_method')) {
            Schema::table('film_packages', function (Blueprint $table) {
                $table->string('payment_method', 100)->nullable()->after('TrxID');
            });
        }

        if (Schema::hasTable('packages') && !Schema::hasColumn('packages', 'payment_method')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->string('payment_method', 100)->nullable()->after('trn_id');
            });
        }

        if (Schema::hasTable('nocs') && !Schema::hasColumn('nocs', 'payment_method')) {
            Schema::table('nocs', function (Blueprint $table) {
                $table->string('payment_method', 100)->nullable()->after('trx_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('film_packages') && Schema::hasColumn('film_packages', 'payment_method')) {
            Schema::table('film_packages', function (Blueprint $table) {
                $table->dropColumn('payment_method');
            });
        }

        if (Schema::hasTable('packages') && Schema::hasColumn('packages', 'payment_method')) {
            Schema::table('packages', function (Blueprint $table) {
                $table->dropColumn('payment_method');
            });
        }

        if (Schema::hasTable('nocs') && Schema::hasColumn('nocs', 'payment_method')) {
            Schema::table('nocs', function (Blueprint $table) {
                $table->dropColumn('payment_method');
            });
        }
    }
};
