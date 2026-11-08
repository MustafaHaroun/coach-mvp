<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coaches', function (Blueprint $table) {
            // The coach's check-in form (list of fields). Null = the default form.
            $table->json('check_in_form')->nullable();
        });

        Schema::table('check_ins', function (Blueprint $table) {
            // Copy of the form this check-in was sent with, so later edits never change it.
            // Null on check-ins created before the form builder = the default form.
            $table->json('form')->nullable();
            // Answers to the coach's own fields, keyed by field id. Encrypted.
            $table->text('answers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropColumn(['form', 'answers']);
        });
        Schema::table('coaches', function (Blueprint $table) {
            $table->dropColumn('check_in_form');
        });
    }
};
