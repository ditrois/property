<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        // SQLite (used by the test suite) does not support ALTER COLUMN with
        // ENUM redefinition. The next migration in the chain converts the
        // column to a plain string, so on SQLite this step is a no-op.
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE people MODIFY COLUMN category ENUM('Buyer', 'Broker', 'Developer', 'Bank', 'Owner') NOT NULL");
    }

    public function down()
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE people MODIFY COLUMN category ENUM('Buyer', 'Broker', 'Developer', 'Bank') NOT NULL");
    }
};
