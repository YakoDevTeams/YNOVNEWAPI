<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('archive_onecis', function (Blueprint $table) {
            $table->id();
            $table->string('uin')->unique();
            $table->string('first_name');
            $table->string('gender', 20)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('father_first_name')->nullable();
            $table->string('father_last_name')->nullable();
            $table->string('father_birth_date')->nullable();
            $table->string('father_birth_place')->nullable();
            $table->string('mother_first_name')->nullable();
            $table->string('mother_last_name')->nullable();
            $table->date('mother_birth_date')->nullable();
            $table->string('mother_birth_place')->nullable();
            $table->string('residence_adr_1')->nullable();
            $table->string('profession')->nullable();
            $table->unsignedSmallInteger('size')->nullable();
            $table->string('nationality', 10)->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->string('id_card_issue_place')->nullable();
            $table->string('id_card_number')->nullable()->unique();
            $table->date('id_card_expiry_date')->nullable();
            $table->string('birth_town')->nullable();
            $table->string('birth_country', 10)->nullable();
            $table->date('id_card_issue_date')->nullable();
            $table->string('last_name');
            $table->string('spouse_name')->nullable();
            $table->string('residence_town')->nullable();
            $table->string('father_uin')->nullable();
            $table->string('mother_uin')->nullable();
            $table->string('residence_adr_2')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('archive_onecis');
    }
};
